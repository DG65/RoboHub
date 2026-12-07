<?php

declare(strict_types=1);

// ===========================================================================
// Kartenbild für Kachel und IPSView-Seite — ohne GD, ohne fremde Bibliothek.
//
// Sauger: die gespeicherte Karte ist ein Raster aus Bildpunkten (ein Byte je
//   Punkt). Welche Bits Raum, Wand und Teppich tragen, hängt vom Gerät ab
//   (Tasshack map.py, DreameVacuumMapDecoder): drei Varianten, siehe
//   PUNKT_*. RoboHub nimmt die Variante, deren Raumnummern zu den Räumen der
//   Karte (seg_inf) passen, und schreibt ein PNG mit Farbpalette. Zeile 0 der
//   Karte ist das kleinste y — Tasshack zeichnet deshalb von unten nach oben
//   (map.py render: pixel_type[x, height - y - 1]); hier genauso.
// Mäher: Zonen sind Vielecke in Millimetern (mowingAreas/forbiddenAreas,
//   ioBroker main.js getMowerMap) → SVG, y ebenfalls gespiegelt
//   (ioBroker: toY = (y2 - y) * scale).
//
// Beschriftung (Raum-/Zonennamen, Station) liefert RoboHub nicht ins Bild,
// sondern als Prozent-Positionen — die Kachel legt sie als Text darüber, so
// bleibt die Schrift bei jeder Größe scharf.
// ===========================================================================

final class RoboHubKartenbild
{
    // Farben angelehnt an die Hersteller-Apps (helle Pastelltöne je Raum).
    private const RAUMFARBEN = [
        [143, 184, 232], [245, 198, 138], [154, 212, 163], [240, 163, 163],
        [194, 168, 230], [242, 224, 138], [143, 214, 208], [230, 168, 207],
    ];
    private const WAND = [91, 100, 112];
    private const BODEN = [207, 214, 222];
    // Trennlinie zwischen zwei Räumen: weiß wie die Raumfugen der Dreamehome-App.
    private const TRENNLINIE = [255, 255, 255];
    private const TRENN = 3;
    // Teppich: Schachbrett aus dieser Farbe und der Raumfarbe (wie vacuum-map-parser-roborock: (x + y) % 2).
    private const TEPPICH = [118, 126, 138];

    // Klassen im Zwischenraster: 0 außen, 1 Wand, 2 Boden ohne Raum, 100+n Raum n.
    private const AUSSEN = 0;
    private const WANDPUNKT = 1;
    private const BODENPUNKT = 2;

    // Zielgröße der längeren Bildseite in Punkten (ganzzahlig vergrößert, scharf).
    private const ZIEL_PX = 360;

    /**
     * $roh aus RoboHubDreame::dekodiereKarteRoh(), $raeume [ID => Name].
     * Rückgabe ['bild' => data-URI|'', 'marken' => [...], 'station' => [...]|null, 'kodierung' => string].
     */
    /** Raumnummern, die in den Bildpunkten vorkommen (gleiche Kodierungswahl wie sauger()); [] = unbekannt. */
    public static function raeumeImBild(array $roh): array
    {
        $b = (int)($roh['breite'] ?? 0);
        $h = (int)($roh['hoehe'] ?? 0);
        $pixel = (string)($roh['pixel'] ?? '');
        if ($b <= 0 || $h <= 0 || strlen($pixel) < $b * $h) {
            return [];
        }
        $segInf = array_map('intval', array_keys((array)($roh['json']['seg_inf'] ?? [])));
        $kodierung = self::waehleKodierung($pixel, $roh['json'] ?? [], $segInf);
        $ids = [];
        foreach (array_keys(count_chars(substr($pixel, 0, $b * $h), 1)) as $wert) {
            $k = self::klassifiziere($kodierung, $wert);
            if ($k >= 100) {
                $ids[$k - 100] = true;
            }
        }
        return array_keys($ids);
    }

    /**
     * $versteckt: in der App deaktivierte Räume (Kartenfeld „delsr“) — ihre Bildpunkte
     * werden nicht gezeichnet, wie bei Tasshack (map.py hidden_segments).
     * $teppich: Teppichflächen aus $roh['teppich'] (Maske „\1" je Punkt, gleicher Aufbau wie 'pixel')
     * gemustert zeigen — bisher liefert nur Roborock die Maske.
     */
    public static function sauger(array $roh, array $raeume, bool $live = false, array $versteckt = [], bool $teppich = false, array $umrisse = []): array
    {
        $leer = ['bild' => '', 'marken' => [], 'station' => null, 'format' => 1.0, 'kodierung' => ''];
        $b = (int)($roh['breite'] ?? 0);
        $h = (int)($roh['hoehe'] ?? 0);
        $pixel = (string)($roh['pixel'] ?? '');
        if ($b <= 0 || $h <= 0 || strlen($pixel) < $b * $h || $b * $h > 4000000) {
            return $leer;
        }
        // Bekannte Räume: aus der Karte selbst (seg_inf) oder — Live-Rahmen tragen
        // seg_inf nicht immer (Barny r9547a, Live-Befund 12.10.2026) — aus der Raumliste.
        $segInf = array_values(array_unique(array_merge(
            array_map('intval', array_keys((array)($roh['json']['seg_inf'] ?? []))),
            array_map('intval', array_keys($raeume))
        )));
        $kodierung = self::waehleKodierung($pixel, $roh['json'] ?? [], $segInf);

        // Klassen je Punkt + Umriss der belegten Fläche.
        $klasse = [];
        $minX = $b;
        $minY = $h;
        $maxX = -1;
        $maxY = -1;
        $zaehler = count_chars($pixel, 1);
        $tabelle = [];
        $verstecktMenge = array_fill_keys(array_map('intval', $versteckt), true);
        $teppichMaske = $teppich ? (string)($roh['teppich'] ?? '') : '';
        if (strlen($teppichMaske) < $b * $h) {
            $teppichMaske = '';
        }
        $aufTeppich = [];
        $segTabelle = [];
        foreach (array_keys($zaehler) as $wert) {
            $k = self::klassifiziere($kodierung, $wert);
            $seg = self::raumVonPunkt($kodierung, $wert);
            $tabelle[$wert] = ($seg !== null && isset($verstecktMenge[$seg])) ? self::AUSSEN : $k;
            $segTabelle[$wert] = $seg;
        }
        for ($y = 0; $y < $h; $y++) {
            $zeile = $h - 1 - $y;                       // gespiegelt: oben im Bild = größtes y
            $basis = $zeile * $b;
            for ($x = 0; $x < $b; $x++) {
                $k = $tabelle[ord($pixel[$basis + $x])] ?? self::AUSSEN;
                if ($k === self::AUSSEN) {
                    continue;
                }
                $klasse[$y][$x] = $k;
                if ($teppichMaske !== '' && $k !== self::WANDPUNKT && $teppichMaske[$basis + $x] !== "\0") {
                    $aufTeppich[$y][$x] = true;
                }
                $minX = min($minX, $x);
                $maxX = max($maxX, $x);
                $minY = min($minY, $y);
                $maxY = max($maxY, $y);
            }
        }
        if ($maxX < 0) {
            return $leer;
        }
        // Raumumrisse (Dreame „walls_info“): Flächen eines Raums außerhalb seines Umrisses
        // schneidet die App ab (z. B. was der Roboter durch die Terrassentür gesehen hat).
        $umrissInfo = null;
        $eigene = self::raumUmrisse((array)($roh['json'] ?? []));
        $umrisse = $eigene !== [] ? $eigene : $umrisse;
        if ($umrisse !== [] && (int)($roh['raster'] ?? 0) > 0) {
            $umrissInfo = self::umrissZuschnitt($roh, $umrisse, $klasse, $segTabelle, $pixel, $b, $h);
            if ($umrissInfo['entfernt'] > 0) {
                $minX = $b;
                $minY = $h;
                $maxX = -1;
                $maxY = -1;
                foreach ($klasse as $y => $zeileK) {
                    $minY = min($minY, $y);
                    $maxY = max($maxY, $y);
                    $minX = min($minX, min(array_keys($zeileK)));
                    $maxX = max($maxX, max(array_keys($zeileK)));
                }
                if ($maxX < 0) {
                    return $leer;
                }
            }
        }
        $w = $maxX - $minX + 1;
        $hh = $maxY - $minY + 1;

        // Palette: 0 transparent, 1 Wand, 2 Boden, 3 Trennlinie, ab 4 die Räume (feste Farbe je Raum-Reihenfolge).
        // Auch Räume ohne Namen bekommen eine Farbe.
        $imBild = [];
        foreach ($tabelle as $k) {
            if ($k >= 100) {
                $imBild[] = $k - 100;
            }
        }
        $ids = array_values(array_unique(array_merge(array_keys($raeume), $segInf, $imBild)));
        sort($ids);
        $index = [];
        $palette = [[255, 255, 255], self::WAND, self::BODEN, self::TRENNLINIE];
        $teppichIndex = $aufTeppich === [] ? -1 : 4;
        if ($teppichIndex > 0) {
            $palette[] = self::TEPPICH;
        }
        foreach ($ids as $i => $id) {
            if (count($palette) >= 256) {
                break;
            }
            $index[(int)$id] = count($palette);
            $palette[] = self::RAUMFARBEN[$i % count(self::RAUMFARBEN)];
        }

        // Mindestens doppelt vergrößern: die Trennlinie ist ein Bildpunkt des
        // vergrößerten Bildes, also halb so breit wie ein Kartenpunkt (5 cm).
        $f = max(2, min(4, intdiv(self::ZIEL_PX, max($w, $hh))));
        $andererRaum = function (int $k, int $nachbar): bool {
            return $k >= 100 && $nachbar >= 100 && $nachbar !== $k;
        };
        $summe = [];
        $zeilen = '';
        for ($y = $minY; $y <= $maxY; $y++) {
            $z = '';
            $unten = '';                                // letzte Teilzeile: Linie zum Raum darunter
            for ($x = $minX; $x <= $maxX; $x++) {
                $k = $klasse[$y][$x] ?? self::AUSSEN;
                if ($k >= 100) {
                    $seg = $k - 100;
                    $p = $index[$seg] ?? self::BODENPUNKT;
                    $s = &$summe[$seg];
                    $s[0] = ($s[0] ?? 0) + ($x - $minX);
                    $s[1] = ($s[1] ?? 0) + ($y - $minY);
                    $s[2] = ($s[2] ?? 0) + 1;
                    unset($s);
                } else {
                    $p = $k;
                }
                if ($teppichIndex > 0 && isset($aufTeppich[$y][$x]) && (($x + $y) & 1)) {
                    $p = $teppichIndex;
                }
                $rechts = $andererRaum($k, $klasse[$y][$x + 1] ?? self::AUSSEN);
                $teil = str_repeat(chr($p), $f - 1) . chr($rechts ? self::TRENN : $p);
                $z .= $teil;
                $unten .= $andererRaum($k, $klasse[$y + 1][$x] ?? self::AUSSEN) ? str_repeat(chr(self::TRENN), $f) : $teil;
            }
            $zeilen .= str_repeat("\0" . $z, $f - 1) . "\0" . $unten;   // Filter 0 je Zeile
        }

        $marken = [];
        foreach ($summe as $seg => [$sx, $sy, $n]) {
            if (!isset($raeume[$seg]) || $n < 4) {
                continue;
            }
            $marken[] = ['id' => (int)$seg, 'name' => (string)$raeume[$seg], 'x' => self::prozent($sx / $n + 0.5, $w), 'y' => self::prozent($sy / $n + 0.5, $hh)];
        }

        $station = null;
        $raster = (int)($roh['raster'] ?? 0);
        if ($raster > 0 && isset($roh['station'][0], $roh['station'][1])) {
            $px = ((int)$roh['station'][0] - (int)$roh['links']) / $raster;
            $py = $h - 1 - ((int)$roh['station'][1] - (int)$roh['oben']) / $raster;
            if ($px >= $minX - 1 && $px <= $maxX + 1 && $py >= $minY - 1 && $py <= $maxY + 1 && !($roh['station'][0] === 0 && $roh['station'][1] === 0)) {
                $station = ['x' => self::prozent($px - $minX + 0.5, $w), 'y' => self::prozent($py - $minY + 0.5, $hh)];
            }
        }

        // Umrechnung Karten-mm → Bild-%: für Weg und Roboter jetzt und für
        // spätere Echtzeit-Positionen (RoboHubKartenbild::prozentPunkt).
        $geometrie = $raster > 0
            ? ['art' => 'raster', 'links' => (int)$roh['links'], 'oben' => (int)$roh['oben'], 'raster' => $raster, 'hoehe' => $h, 'minX' => $minX, 'minY' => $minY, 'b' => $w, 'h' => $hh]
            : null;
        $ergebnis = [
            'bild'      => 'data:image/png;base64,' . base64_encode(self::png($w * $f, $hh * $f, $palette, $zeilen)),
            'marken'    => $marken,
            'station'   => $station,
            'format'    => round($w / $hh, 3),
            'geometrie' => $geometrie,
            'kodierung' => $kodierung,
        ];
        if ($umrissInfo !== null) {
            $ergebnis['zuschnitt'] = $umrissInfo;
        }
        // Nur in einer Live-Karte sind Roboterposition und Weg aktuell; die
        // gespeicherte Karte trägt den Stand von irgendwann.
        if ($live && $geometrie !== null) {
            // Weg als Text „tr" (Dreame) oder schon gelesen in mm (Roborock: $roh['weg']).
            $stuecke = is_array($roh['weg'] ?? null) ? $roh['weg'] : self::saugerWeg((string)($roh['json']['tr'] ?? ''));
            $ergebnis['weg'] = self::wegNachProzent($stuecke, $geometrie);
            $r = $roh['roboter'] ?? null;
            if (is_array($r) && !self::ungueltig($r[0], $r[1]) && empty($roh['json']['nr'])) {
                $ergebnis['roboter'] = self::prozentPunkt($geometrie, (float)$r[0], (float)$r[1]) + ['winkel' => (int)($r[2] ?? 0)];
            }
        }
        return $ergebnis;
    }

    /** 32767 (bzw. −32768) steht im Kartenkopf für „keine Position". */
    private static function ungueltig($x, $y): bool
    {
        return !is_numeric($x) || !is_numeric($y) || abs((int)$x) >= 32767 || abs((int)$y) >= 32767;
    }

    /**
     * Weg aus dem Kartentext „tr" (Tasshack map.py): Befehle M/W/S/l mit
     * absoluten mm-Koordinaten, L mit relativen. M beginnt ein neues Stück
     * (Fahrt ohne Reinigen wird nicht gezeichnet), alle anderen verlängern es.
     * Rückgabe: Liste von Stücken [[x, y], …] in mm.
     */
    public static function saugerWeg(string $tr): array
    {
        if ($tr === '' || !preg_match_all('/([MWSLl])(-?\d+),(-?\d+)/', $tr, $treffer, PREG_SET_ORDER)) {
            return [];
        }
        $stuecke = [];
        $aktuell = [];
        $x = 0;
        $y = 0;
        foreach ($treffer as [, $op, $a, $b]) {
            if ($op === 'L') {
                $x += (int)$a;
                $y += (int)$b;
            } else {
                $x = (int)$a;
                $y = (int)$b;
            }
            if ($op === 'M') {
                if (count($aktuell) > 1) {
                    $stuecke[] = $aktuell;
                }
                $aktuell = [];
            }
            $aktuell[] = [$x, $y];
        }
        if (count($aktuell) > 1) {
            $stuecke[] = $aktuell;
        }
        return $stuecke;
    }

    /**
     * Mähweg aus M_PATH (ioBroker docs/mower-protocol.md): Liste von [x, y]
     * (zehntel der Kartenkoordinaten → ×10), null oder [32767, −32768] trennt Stücke.
     */
    public static function maeherWeg(array $pfad): array
    {
        $stuecke = [];
        $aktuell = [];
        foreach ($pfad as $p) {
            if (!is_array($p) || !isset($p[0], $p[1]) || ((int)$p[0] === 32767 && (int)$p[1] === -32768)) {
                if (count($aktuell) > 1) {
                    $stuecke[] = $aktuell;
                }
                $aktuell = [];
                continue;
            }
            $aktuell[] = [(float)$p[0] * 10, (float)$p[1] * 10];
        }
        if (count($aktuell) > 1) {
            $stuecke[] = $aktuell;
        }
        return $stuecke;
    }

    // Höchstzahl Wegpunkte für die Kachel — darüber wird gleichmäßig ausgedünnt.
    private const WEG_MAX = 1500;

    /** Stücke in mm → Stücke in % (eine Nachkommastelle), ausgedünnt auf WEG_MAX Punkte. */
    private static function wegNachProzent(array $stuecke, array $geometrie): array
    {
        $gesamt = 0;
        foreach ($stuecke as $s) {
            $gesamt += count($s);
        }
        $schritt = max(1, (int)ceil($gesamt / self::WEG_MAX));
        $aus = [];
        foreach ($stuecke as $s) {
            $neu = [];
            $n = count($s);
            foreach ($s as $i => [$x, $y]) {
                if ($i % $schritt !== 0 && $i !== $n - 1) {
                    continue;                           // Endpunkt jedes Stücks bleibt
                }
                $p = self::prozentPunkt($geometrie, (float)$x, (float)$y);
                $neu[] = [$p['x'], $p['y']];
            }
            if (count($neu) > 1) {
                $aus[] = $neu;
            }
        }
        return $aus;
    }

    /**
     * Karte ohne Grundriss für Roboter, die nur ihre Position melden (iRobot 900er):
     * 1-m-Raster, Station im Ursprung, Weg und Roboter als Überlagerung der Kachel.
     * $stuecke = Wegstücke in mm, $roboter = [x mm, y mm, Winkel °] oder null.
     */
    public static function positionsKarte(array $stuecke, ?array $roboter): array
    {
        $xs = [0.0];
        $ys = [0.0];
        foreach ($stuecke as $s) {
            foreach ($s as [$x, $y]) {
                $xs[] = (float)$x;
                $ys[] = (float)$y;
            }
        }
        if ($roboter !== null) {
            $xs[] = (float)$roboter[0];
            $ys[] = (float)$roboter[1];
        }
        $rand = 400.0;
        $x1 = min($xs) - $rand;
        $x2 = max($xs) + $rand;
        $y1 = min($ys) - $rand;
        $y2 = max($ys) + $rand;
        // Mindestens 2 × 2 m, damit ein Roboter in der Station nicht ein riesiges Raster füllt.
        if ($x2 - $x1 < 2000) {
            [$x1, $x2] = [($x1 + $x2) / 2 - 1000, ($x1 + $x2) / 2 + 1000];
        }
        if ($y2 - $y1 < 2000) {
            [$y1, $y2] = [($y1 + $y2) / 2 - 1000, ($y1 + $y2) / 2 + 1000];
        }
        $b = $x2 - $x1;
        $h = $y2 - $y1;
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . round($b) . ' ' . round($h) . '">'
            . '<rect width="100%" height="100%" rx="' . round(min($b, $h) * 0.03) . '" fill="#8e8e93" fill-opacity="0.12"/>';
        $breiteLinie = max($b, $h) / 400;
        for ($gx = ceil($x1 / 1000) * 1000; $gx <= $x2; $gx += 1000) {
            $svg .= '<line x1="' . round($gx - $x1) . '" y1="0" x2="' . round($gx - $x1) . '" y2="' . round($h) . '" stroke="#8e8e93" stroke-opacity="0.35" stroke-width="' . round($breiteLinie, 1) . '"/>';
        }
        for ($gy = ceil($y1 / 1000) * 1000; $gy <= $y2; $gy += 1000) {
            $svg .= '<line x1="0" y1="' . round($y2 - $gy) . '" x2="' . round($b) . '" y2="' . round($y2 - $gy) . '" stroke="#8e8e93" stroke-opacity="0.35" stroke-width="' . round($breiteLinie, 1) . '"/>';
        }
        $svg .= '</svg>';
        $g = ['art' => 'mm', 'x1' => $x1, 'y2' => $y2, 'b' => $b, 'h' => $h];
        $aus = [
            'raeume'    => [],
            'bild'      => 'data:image/svg+xml;base64,' . base64_encode($svg),
            'marken'    => [],
            'station'   => self::prozentPunkt($g, 0.0, 0.0),
            'format'    => round($b / $h, 3),
            'geometrie' => $g,
            'weg'       => self::wegNachProzent($stuecke, $g),
        ];
        if ($roboter !== null) {
            $aus['roboter'] = self::prozentPunkt($g, (float)$roboter[0], (float)$roboter[1]) + ['winkel' => (int)round((float)$roboter[2])];
        }
        return $aus;
    }

    /**
     * Umkehrung zu prozentPunkt für Sauger-Raster: Meter ab der oberen linken Ecke des Kartenbilds (wie die Variablen
     * „Position X/Y") → Karten-mm des Herstellers. null = keine Rasterkarte.
     */
    public static function mmPunkt(array $g, float $xm, float $ym): ?array
    {
        if (($g['art'] ?? '') !== 'raster' || (int)($g['raster'] ?? 0) <= 0) {
            return null;
        }
        $r = (float)$g['raster'];
        return [
            (int)round($g['links'] + $xm * 1000 + ($g['minX'] - 0.5) * $r),
            (int)round($g['oben'] + ($g['hoehe'] - 0.5 - $g['minY']) * $r - $ym * 1000),
        ];
    }

    /** Karten-mm → Bild-% nach der Geometrie eines Kartenbilds (Sauger-Raster oder Mäher-mm). */
    public static function prozentPunkt(array $g, float $x, float $y): array
    {
        if (($g['art'] ?? '') === 'raster') {
            $px = ($x - $g['links']) / $g['raster'] - $g['minX'];
            $py = $g['hoehe'] - 1 - ($y - $g['oben']) / $g['raster'] - $g['minY'];
            return ['x' => self::prozent($px + 0.5, (float)$g['b']), 'y' => self::prozent($py + 0.5, (float)$g['h'])];
        }
        return ['x' => self::prozent($x - $g['x1'], (float)$g['b']), 'y' => self::prozent($g['y2'] - $y, (float)$g['h'])];
    }

    /**
     * Bildpunkt-Varianten (Tasshack map.py, Rahmen „I"):
     *  standard — Raum = Bits 0–5, Bit 7 = Wand/Raumgrenze (häufigster Fall gespeicherter Karten)
     *  v3       — Raum = Bits 0–4 (31 = Boden ohne Raum), Bits 5–6 = Wand (3 = nicht zeichnen)
     *  rahmen   — Raum = Bits 2–7 (63 Wand, 62 Boden, 61 unbekannt), sonst Bits 0–5: 1/3 Boden, 2 Wand
     */
    /**
     * Raumnummer eines Punkts einschließlich Rand-/Wandpunkten, die bei Dreame die Raumnummer
     * mittragen (Tasshack map.py: Standard „p >> 7" mit Segment → 100 + id, v3 Wand 1/2 → 100 + id).
     * Für das Ausblenden deaktivierter Räume — sonst bleiben deren Ränder stehen (Forum power1625
     * 144636/66). null = Punkt gehört zu keinem Raum (reine Wand, Boden, außen, Live-Rahmen-Wand).
     */
    /**
     * Raumumrisse aus dem Kartenfeld „walls_info“ (Tasshack map.py, MIT: storeys[0].rooms[].walls, je Wand
     * Anfangspunkt beg_pt_x/y bzw. als Liste [Typ, x0, y0, x1, y1, nx, ny, (x0', y0', x1', y1')]; die verschobene
     * Fassung „_beg_pt“/Index 7–8 gilt vor der ursprünglichen). Rückgabe [Raum-ID => [[x, y], …]] in Karten-mm.
     */
    public static function raumUmrisse(array $json): array
    {
        $info = $json['walls_info'] ?? null;
        if (is_string($info)) {
            $info = json_decode($info, true);
        }
        if (is_array($info) && isset($info['walls_info'])) {
            $info = is_string($info['walls_info']) ? json_decode($info['walls_info'], true) : $info['walls_info'];
        }
        $stockwerk = is_array($info) ? ($info['storeys'][0] ?? null) : null;
        if (!is_array($stockwerk)) {
            return [];
        }
        $umrisse = [];
        foreach ((array)($stockwerk['rooms'] ?? $stockwerk['r'] ?? []) as $raum) {
            if (!is_array($raum)) {
                continue;
            }
            $id = (int)($raum['room_id'] ?? $raum['i'] ?? 0);
            $punkte = [];
            foreach ((array)($raum['walls'] ?? $raum['w'] ?? []) as $wand) {
                if (!is_array($wand)) {
                    continue;
                }
                if (array_is_list($wand)) {
                    $x = count($wand) > 8 ? ($wand[7] ?? null) : ($wand[1] ?? null);
                    $y = count($wand) > 8 ? ($wand[8] ?? null) : ($wand[2] ?? null);
                } else {
                    $x = $wand['_beg_pt_x'] ?? $wand['beg_pt_x'] ?? null;
                    $y = $wand['_beg_pt_y'] ?? $wand['beg_pt_y'] ?? null;
                }
                if (is_numeric($x) && is_numeric($y)) {
                    $punkte[] = [(float)$x, (float)$y];
                }
            }
            if ($id > 0 && count($punkte) >= 3) {
                $umrisse[$id] = $punkte;
            }
        }
        return $umrisse;
    }

    /**
     * Raumpunkte außerhalb ihres Umrisses entfernen. Ein Umriss gilt nur, wenn mindestens 60 % der Punkte
     * seines Raums darin liegen (schützt vor falscher Einheit/Lage). Haben alle Räume im Bild einen gültigen
     * Umriss, verschwinden auch Wand-/Bodenpunkte ohne Raum, die mehr als zwei Punkte von jedem Raum entfernt sind.
     */
    private static function umrissZuschnitt(array $roh, array $umrisse, array &$klasse, array $segTabelle, string $pixel, int $b, int $h): array
    {
        $raster = (float)$roh['raster'];
        $links = (float)$roh['links'];
        $oben = (float)$roh['oben'];
        $spannen = [];   // [Raum][Datenzeile] => [[x von, x bis], …] in Bildpunkten
        $innen = function (int $seg, int $zeile, int $x) use (&$spannen, $umrisse, $raster, $links, $oben): bool {
            if (!isset($spannen[$seg][$zeile])) {
                $wy = $oben + ($zeile + 0.5) * $raster;
                $pk = $umrisse[$seg];
                $n = count($pk);
                $xs = [];
                for ($i = 0, $j = $n - 1; $i < $n; $j = $i++) {
                    [$xi, $yi] = $pk[$i];
                    [$xj, $yj] = $pk[$j];
                    if (($yi > $wy) !== ($yj > $wy)) {
                        $xs[] = $xi + ($wy - $yi) * ($xj - $xi) / ($yj - $yi);
                    }
                }
                sort($xs);
                $liste = [];
                for ($i = 0; $i + 1 < count($xs); $i += 2) {
                    $liste[] = [(int)ceil(($xs[$i] - $links) / $raster - 0.5), (int)floor(($xs[$i + 1] - $links) / $raster - 0.5)];
                }
                $spannen[$seg][$zeile] = $liste;
            }
            foreach ($spannen[$seg][$zeile] as [$von, $bis]) {
                if ($x >= $von && $x <= $bis) {
                    return true;
                }
            }
            return false;
        };
        $gesamt = [];
        $drin = [];
        $aussen = [];
        $ohneRaum = [];
        foreach ($klasse as $y => $zeileK) {
            $zeile = $h - 1 - $y;
            foreach ($zeileK as $x => $k) {
                $seg = $segTabelle[ord($pixel[$zeile * $b + $x])] ?? null;
                if ($seg === null) {
                    $ohneRaum[] = [$y, $x];
                    continue;
                }
                $gesamt[$seg] = ($gesamt[$seg] ?? 0) + 1;
                if (!isset($umrisse[$seg])) {
                    continue;
                }
                if ($innen($seg, $zeile, $x)) {
                    $drin[$seg] = ($drin[$seg] ?? 0) + 1;
                } else {
                    $aussen[$seg][] = [$y, $x];
                }
            }
        }
        $gueltig = [];
        foreach ($gesamt as $seg => $n) {
            if (isset($umrisse[$seg]) && ($drin[$seg] ?? 0) >= 0.6 * $n) {
                $gueltig[$seg] = true;
            }
        }
        $entfernt = 0;
        foreach (array_keys($gueltig) as $seg) {
            foreach ($aussen[$seg] ?? [] as [$y, $x]) {
                unset($klasse[$y][$x]);
                $entfernt++;
            }
        }
        $alle = $gesamt !== [] && count($gueltig) === count($gesamt);
        if ($alle && $entfernt > 0) {
            $weg = [];
            foreach ($ohneRaum as [$y, $x]) {
                $nah = false;
                for ($dy = -2; $dy <= 2 && !$nah; $dy++) {
                    for ($dx = -2; $dx <= 2; $dx++) {
                        if (isset($klasse[$y + $dy][$x + $dx])) {
                            $s = $segTabelle[ord($pixel[($h - 1 - $y - $dy) * $b + $x + $dx])] ?? null;
                            if ($s !== null) {
                                $nah = true;
                                break;
                            }
                        }
                    }
                }
                if (!$nah) {
                    $weg[] = [$y, $x];
                }
            }
            foreach ($weg as [$y, $x]) {
                unset($klasse[$y][$x]);
                $entfernt++;
            }
        }
        foreach ($klasse as $y => $zeileK) {
            if ($zeileK === []) {
                unset($klasse[$y]);
            }
        }
        return ['umrisse' => count($umrisse), 'genutzt' => count($gueltig), 'entfernt' => $entfernt];
    }

    private static function raumVonPunkt(string $kodierung, int $p): ?int
    {
        if ($p === 0) {
            return null;
        }
        if ($kodierung === 'rahmen') {
            $seg = $p >> 2;
            return ($seg > 0 && $seg < 61) ? $seg : null;
        }
        if ($kodierung === 'v3') {
            $seg = $p & 0x1F;
            return ($seg === 0 || $seg === 31) ? null : $seg;
        }
        $seg = $p & 0x3F;
        return $seg > 0 ? $seg : null;
    }

    private static function klassifiziere(string $kodierung, int $p): int
    {
        if ($p === 0) {
            return self::AUSSEN;
        }
        if ($kodierung === 'rahmen') {
            $seg = $p >> 2;
            if ($seg > 0 && $seg < 64) {
                return $seg === 63 ? self::WANDPUNKT : ($seg >= 61 ? self::BODENPUNKT : 100 + $seg);
            }
            $seg = $p & 0x3F;
            return $seg === 2 ? self::WANDPUNKT : (($seg === 1 || $seg === 3) ? self::BODENPUNKT : self::AUSSEN);
        }
        if ($kodierung === 'v3') {
            $seg = $p & 0x1F;
            $wand = ($p >> 5) & 0x03;
            if ($seg === 0 || $wand === 3) {
                return self::AUSSEN;
            }
            if ($wand > 0) {
                return self::WANDPUNKT;
            }
            return $seg === 31 ? self::BODENPUNKT : 100 + $seg;
        }
        $seg = $p & 0x3F;
        if ($p >> 7) {
            return self::WANDPUNKT;
        }
        return $seg > 0 ? 100 + $seg : self::AUSSEN;
    }

    /**
     * Variante wählen: die, deren Räume am besten zu seg_inf bzw. der Raumliste passen.
     * „fsm" = Rahmenkarte → Kandidat „rahmen". Karten der zweiten Generation (saveMapId/cover/diff/curtain,
     * Tasshack map.py decode_map_partial → version 3) prüft Tasshack zuerst als v3, auch bei fsm = 1 —
     * Aqua 20 r501ua schickt solche Live-Rahmen (Forum mik 144995/49). Darum bei fsm beide werten.
     */
    private static function waehleKodierung(string $pixel, array $json, array $segInf): string
    {
        $rahmen = (int)($json['fsm'] ?? 0) === 1;
        $zweiteGeneration = isset($json['saveMapId']) || isset($json['cover']) || isset($json['diff']) || isset($json['curtain']);
        if ($rahmen && !$zweiteGeneration) {
            return 'rahmen';
        }
        if ($segInf === []) {
            return $rahmen ? 'v3' : 'standard';
        }
        $zaehler = count_chars($pixel, 1);
        $beste = $rahmen ? 'v3' : 'standard';
        $besterWert = PHP_INT_MIN;
        foreach ($rahmen ? ['v3', 'rahmen'] : ['standard', 'v3'] as $k) {
            $wert = 0;
            foreach ($zaehler as $p => $n) {
                $klasse = self::klassifiziere($k, $p);
                if ($klasse >= 100) {
                    $wert += in_array($klasse - 100, $segInf, true) ? $n : -$n;
                }
            }
            if ($wert > $besterWert) {
                $besterWert = $wert;
                $beste = $k;
            }
        }
        return $beste;
    }

    /**
     * Mäher: Karten-Slot (mowingAreas/forbiddenAreas mit path [{x,y}] in mm) → SVG.
     * Rückgabe ['bild' => data-URI|'', 'marken' => [...], 'station' => null].
     */
    public static function maeher(array $slot, array $zonen, array $weg = []): array
    {
        $leer = ['bild' => '', 'marken' => [], 'station' => null, 'format' => 1.0];
        $flaechen = [];
        foreach (['mowingAreas' => 'zone', 'forbiddenAreas' => 'verbot'] as $schluessel => $art) {
            foreach ((array)($slot[$schluessel]['value'] ?? []) as $eintrag) {
                $pfad = [];
                foreach ((array)($eintrag[1]['path'] ?? []) as $pt) {
                    if (is_array($pt) && isset($pt['x'], $pt['y']) && is_numeric($pt['x']) && is_numeric($pt['y'])) {
                        $pfad[] = [(float)$pt['x'], (float)$pt['y']];
                    }
                }
                if (count($pfad) >= 3) {
                    $flaechen[] = ['art' => $art, 'id' => (int)($eintrag[0] ?? 0), 'pfad' => $pfad];
                }
            }
        }
        if ($flaechen === []) {
            return $leer;
        }
        $xs = [];
        $ys = [];
        foreach ($flaechen as $fl) {
            foreach ($fl['pfad'] as [$x, $y]) {
                $xs[] = $x;
                $ys[] = $y;
            }
        }
        $x1 = min($xs);
        $x2 = max($xs);
        $y1 = min($ys);
        $y2 = max($ys);
        $rand = max($x2 - $x1, $y2 - $y1) * 0.03 + 1;
        $x1 -= $rand;
        $y1 -= $rand;
        $x2 += $rand;
        $y2 += $rand;
        $w = $x2 - $x1;
        $hh = $y2 - $y1;
        $linie = round(max($w, $hh) / 250, 1);

        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . round($w) . ' ' . round($hh) . '">';
        $marken = [];
        foreach ($flaechen as $fl) {
            $punkte = [];
            $sx = 0.0;
            $sy = 0.0;
            foreach ($fl['pfad'] as [$x, $y]) {
                $px = $x - $x1;
                $py = $y2 - $y;                          // gespiegelt wie ioBroker
                $punkte[] = round($px) . ',' . round($py);
                $sx += $px;
                $sy += $py;
            }
            $farbe = $fl['art'] === 'zone' ? 'fill="#7cc47f" fill-opacity=".55" stroke="#3f8f45"' : 'fill="#e57373" fill-opacity=".45" stroke="#c0392b"';
            $svg .= '<polygon points="' . implode(' ', $punkte) . '" ' . $farbe . ' stroke-width="' . $linie . '" stroke-linejoin="round"/>';
            if ($fl['art'] === 'zone' && isset($zonen[$fl['id']])) {
                $n = count($fl['pfad']);
                $marken[] = ['id' => $fl['id'], 'name' => (string)$zonen[$fl['id']], 'x' => self::prozent($sx / $n, $w), 'y' => self::prozent($sy / $n, $hh)];
            }
        }
        $svg .= '</svg>';
        $geometrie = ['art' => 'mm', 'x1' => $x1, 'y2' => $y2, 'b' => $w, 'h' => $hh];
        $ergebnis = ['bild' => 'data:image/svg+xml;base64,' . base64_encode($svg), 'marken' => $marken, 'station' => null, 'format' => round($w / $hh, 3), 'geometrie' => $geometrie];
        if ($weg !== []) {
            $ergebnis['weg'] = self::wegNachProzent($weg, $geometrie);
        }
        return $ergebnis;
    }

    private static function prozent(float $wert, float $gesamt): float
    {
        return $gesamt > 0 ? round(max(0.0, min(100.0, $wert / $gesamt * 100)), 1) : 50.0;
    }

    /** PNG mit Farbpalette (Typ 3, 8 Bit), Eintrag 0 durchsichtig. $zeilen = Rohzeilen mit Filterbyte. */
    private static function png(int $breite, int $hoehe, array $palette, string $zeilen): string
    {
        $plte = '';
        foreach ($palette as [$r, $g, $b]) {
            $plte .= chr($r) . chr($g) . chr($b);
        }
        return "\x89PNG\r\n\x1a\n"
            . self::block('IHDR', pack('NN', $breite, $hoehe) . "\x08\x03\x00\x00\x00")
            . self::block('PLTE', $plte)
            . self::block('tRNS', "\x00")
            . self::block('IDAT', (string)gzcompress($zeilen, 9))
            . self::block('IEND', '');
    }

    private static function block(string $typ, string $daten): string
    {
        return pack('N', strlen($daten)) . $typ . $daten . pack('N', crc32($typ . $daten));
    }

    /**
     * Karte zur Anzeige im Uhrzeigersinn drehen (0/90/180/270°, Forum alsk1 144636/236: ein Roborock legt seine Karte
     * hochkant an, die App dreht nur die Ansicht). Gedreht wird nur die Darstellung: Bild, alle Prozentpunkte (Namen,
     * Station, Roboter, Weg), Seitenverhältnis, Blickrichtung und in der Geometrie Breite/Höhe (für Medienobjekt und
     * „Position X/Y"). Das Attribut „Karte" bleibt ungedreht — Raum-IDs und Hersteller-mm ändern sich nicht.
     * PNG nur mit GD; ohne GD bleibt die Karte ganz ungedreht (Bild und Punkte passen immer zusammen).
     */
    public static function gedreht(array $karte, int $grad): array
    {
        $grad = (($grad % 360) + 360) % 360;
        if (!in_array($grad, [90, 180, 270], true) || (string)($karte['bild'] ?? '') === '') {
            return $karte;
        }
        $bild = self::bildDrehen((string)$karte['bild'], $grad);
        if ($bild === null) {
            return $karte;
        }
        $karte['bild'] = $bild;
        $punkt = static function ($p) use ($grad) {
            if (!is_array($p) || !isset($p['x'], $p['y'])) {
                return $p;
            }
            [$p['x'], $p['y']] = self::prozentDrehen((float)$p['x'], (float)$p['y'], $grad);
            return $p;
        };
        foreach ((array)($karte['marken'] ?? []) as $i => $m) {
            $karte['marken'][$i] = $punkt($m);
        }
        if (isset($karte['station'])) {
            $karte['station'] = $punkt($karte['station']);
        }
        if (is_array($karte['roboter'] ?? null)) {
            $karte['roboter'] = $punkt($karte['roboter']);
            if (isset($karte['roboter']['winkel'])) {
                // Blickrichtung gegen den Uhrzeigersinn, Karte im Uhrzeigersinn gedreht → Winkel nimmt ab.
                $karte['roboter']['winkel'] = ((((int)$karte['roboter']['winkel'] - $grad) % 360) + 360) % 360;
            }
        }
        foreach ((array)($karte['weg'] ?? []) as $i => $stueck) {
            foreach ((array)$stueck as $j => $p) {
                if (is_array($p) && isset($p[0], $p[1])) {
                    [$karte['weg'][$i][$j][0], $karte['weg'][$i][$j][1]] = self::prozentDrehen((float)$p[0], (float)$p[1], $grad);
                }
            }
        }
        if ($grad !== 180) {
            if ((float)($karte['format'] ?? 0) > 0) {
                $karte['format'] = round(1 / (float)$karte['format'], 3);
            }
            if (is_array($karte['geometrie'] ?? null) && isset($karte['geometrie']['b'], $karte['geometrie']['h'])) {
                [$karte['geometrie']['b'], $karte['geometrie']['h']] = [$karte['geometrie']['h'], $karte['geometrie']['b']];
            }
        }
        if (is_array($karte['geometrie'] ?? null)) {
            $karte['geometrie']['drehung'] = $grad;
        }
        return $karte;
    }

    /** Punkt in Bild-% um $grad im Uhrzeigersinn drehen (90: oben links → oben rechts). */
    public static function prozentDrehen(float $x, float $y, int $grad): array
    {
        switch ((($grad % 360) + 360) % 360) {
            case 90:
                return [round(100 - $y, 2), round($x, 2)];
            case 180:
                return [round(100 - $x, 2), round(100 - $y, 2)];
            case 270:
                return [round($y, 2), round(100 - $x, 2)];
            default:
                return [$x, $y];
        }
    }

    /** data-URI (PNG oder SVG) im Uhrzeigersinn drehen; null = geht nicht (kein GD, unlesbar). */
    private static function bildDrehen(string $uri, int $grad): ?string
    {
        if (strncmp($uri, 'data:image/svg+xml;base64,', 26) === 0) {
            $svg = base64_decode(substr($uri, 26), true);
            if (!is_string($svg) || !preg_match('/<svg\b[^>]*viewBox="0 0 ([\d.]+) ([\d.]+)"[^>]*>/', $svg, $t)) {
                return null;
            }
            [$b, $h] = [(float)$t[1], (float)$t[2]];
            // Altes SVG als inneres SVG mit fester Größe (sonst bezögen sich „100%"-Angaben auf die neue Fläche).
            $innen = preg_replace('/<svg\b/', '<svg width="' . $t[1] . '" height="' . $t[2] . '"', $svg, 1);
            $innen = preg_replace('/^<\?xml[^>]*>/', '', (string)$innen);
            $trans = ['90' => 'translate(' . $h . ' 0) rotate(90)', '180' => 'translate(' . $b . ' ' . $h . ') rotate(180)', '270' => 'translate(0 ' . $b . ') rotate(270)'][(string)$grad];
            [$nb, $nh] = $grad === 180 ? [$b, $h] : [$h, $b];
            return 'data:image/svg+xml;base64,' . base64_encode('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $nb . ' ' . $nh . '"><g transform="' . $trans . '">' . $innen . '</g></svg>');
        }
        if (strncmp($uri, 'data:image/png;base64,', 22) !== 0 || !function_exists('imagerotate')) {
            return null;
        }
        $png = base64_decode(substr($uri, 22), true);
        $quelle = is_string($png) ? @imagecreatefromstring($png) : false;
        if ($quelle === false) {
            return null;
        }
        // Palette mit durchsichtigem Eintrag → echtes Alpha, damit außen durchsichtig bleibt.
        imagepalettetotruecolor($quelle);
        imagealphablending($quelle, false);
        imagesavealpha($quelle, true);
        $neu = imagerotate($quelle, 360 - $grad, imagecolorallocatealpha($quelle, 0, 0, 0, 127));
        if ($neu === false) {
            return null;
        }
        imagealphablending($neu, false);
        imagesavealpha($neu, true);
        ob_start();
        imagepng($neu, null, 6);
        $aus = (string)ob_get_clean();
        return $aus !== '' ? 'data:image/png;base64,' . base64_encode($aus) : null;
    }
}
