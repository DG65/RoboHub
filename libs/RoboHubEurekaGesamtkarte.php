<?php

declare(strict_types=1);

require_once __DIR__ . '/RoboHubKartenbild.php';

final class RoboHubEurekaGesamtkarte
{
    public const SCHEMA = 'eureka-gesamtkarte-v1';
    public const ETAGENWECHSEL = 1;
    private const MAX_PIXEL = 1048576;
    private const PIXELWERTE = "\x00\x01\x02\x03\x04\x05\x06\x07\x08\x09\x0a\x0b\x0c\x0d\x0e\x0f" .
        "\x10\x11\x12\x13\x14\x15\x16\x17\x18\x19\x1a";

    /** E20 info_map, mit AA-Kennung und direkt kodierten Raumlabels. */
    public static function lesen(array $antwort, string $deviceId, int $etage, bool $vorschau): array
    {
        RoboHubEurekaLesediagnose::httpStatusPruefen($antwort);
        $json = RoboHubEurekaLesediagnose::jsonObjekt($antwort, 131072);
        $houseId = $json->houseId ?? null;
        if (!in_array($json->errorCode ?? null, [0, '0'], true) ||
            (property_exists($json, 'code') && !in_array($json->code, [0, '0'], true)) ||
            (property_exists($json, 'deviceId') && $json->deviceId !== $deviceId) ||
            ($houseId !== (string)$etage && $houseId !== $etage) || $etage < 1 ||
            !is_string($json->data ?? null)) {
            throw new RoboHubFehler('Eureka: Gesamtkarte fehlt oder Geräte- und Etagenbindung sind widersprüchlich.');
        }
        $zahl = '(0|-?[1-9][0-9]{0,5})';
        if (!preg_match("~\\Ainfo_map $zahl $zahl $zahl $zahl $zahl ([A-Za-z0-9+/_-]+={0,2})\\z~D", $json->data, $teile)) {
            throw new RoboHubFehler('Eureka: Unbekanntes Format der Gesamtkarte.');
        }
        [, $kopf, $links, $unten, $rechts, $oben, $payload] = $teile;
        $links = (int)$links;
        $unten = (int)$unten;
        $breite = (int)$rechts - $links + 1;
        $hoehe = (int)$oben - $unten + 1;
        if ($breite < 1 || $hoehe < 1 || $breite > 1024 || $hoehe > 1024) {
            throw new RoboHubFehler('Eureka: Ungültige Abmessungen der Gesamtkarte.');
        }
        $komprimiert = base64_decode(strtr($payload, '-_', '+/'), true);
        $raster = $komprimiert === false ? false : @zlib_decode($komprimiert, self::MAX_PIXEL);
        if (!is_string($raster) || strlen($raster) !== $breite * $hoehe ||
            !preg_match('/\A\xaa[\x00-\x1a\x63-\xc7\xff]*\z/D', $raster)) {
            throw new RoboHubFehler('Eureka: Raster der Gesamtkarte enthält kein gültiges E20-Raumformat.');
        }
        $decoder = @inflate_init(str_starts_with($komprimiert, "\x1f\x8b") ? ZLIB_ENCODING_GZIP : ZLIB_ENCODING_DEFLATE);
        if ($decoder === false || @inflate_add($decoder, $komprimiert, ZLIB_FINISH) !== $raster ||
            inflate_get_status($decoder) !== ZLIB_STREAM_END || inflate_get_read_len($decoder) !== strlen($komprimiert)) {
            throw new RoboHubFehler('Eureka: Raster der Gesamtkarte ist unvollständig oder enthält Zusatzdaten.');
        }
        $raster[0] = "\0"; // Formatkennung, kein Kartenpunkt mit Raum-ID.
        $hashes = [];
        $grenzen = [];
        $mitte = [];
        for ($zeile = 0; $zeile < $hoehe; $zeile++) {
            $pixel = substr($raster, $zeile * $breite, $breite);
            preg_match_all('/([\x01-\x1a])\1*/', $pixel, $laeufe, PREG_OFFSET_CAPTURE);
            foreach ($laeufe[0] as [$lauf, $start]) {
                $id = ord($lauf[0]);
                $laenge = strlen($lauf);
                $x = $links + $start;
                $y = $unten + $zeile;
                $hashes[$id] ??= hash_init('sha256');
                hash_update($hashes[$id], pack('NNN', $y, $x, $laenge));
                [$minX, $minY, $maxX] = $grenzen[$id] ?? [$x, $y, $x];
                $grenzen[$id] = [min($minX, $x), $minY, max($maxX, $x + $laenge - 1), $y];
                if ($vorschau) {
                    [$sx, $sy, $n] = $mitte[$id] ?? [0, 0, 0];
                    $mitte[$id] = [$sx + $laenge * ($start + $laenge / 2), $sy + $laenge * ($zeile + 0.5), $n + $laenge];
                }
            }
        }
        if ($hashes === []) {
            throw new RoboHubFehler('Eureka: Die Gesamtkarte enthält keine Raumlabels.');
        }
        ksort($hashes, SORT_NUMERIC);
        $geometrie = array_map('hash_final', $hashes);
        $kennung = [self::SCHEMA, $deviceId, $etage, $kopf];
        $mapId = $json->mapId ?? null;
        if ($mapId !== null && $mapId !== '') {
            if (!is_int($mapId) && (!is_string($mapId) || !self::nameGueltig($mapId))) {
                throw new RoboHubFehler('Eureka: Ungültige Kartenkennung.');
            }
            $kennung[] = (string)$mapId;
        }
        $kontext = hash('sha256', serialize($kennung));
        $name = $json->floorName ?? '';
        $karte = ['kontext' => $kontext, 'houseId' => $etage, 'geometrie' => $geometrie,
            'kartenname' => self::nameGueltig($name) ? $name : '',
            'raster' => preg_replace('/[\x63-\xc7\xff]/', "\0", $raster),
            'ausschnitt' => [$links, $unten, $breite, $hoehe], 'grenzen' => $grenzen,
            'ansicht' => hash('sha256', serialize([$kontext, $geometrie]))];
        return $vorschau ? $karte + self::vorschau($raster, $breite, $hoehe, $mitte) : $karte;
    }

    /** Prüft die aktuelle Karte gegen die gespeicherte Referenz der Raumfreigaben. */
    public static function zuordnung(array $karte, array $stand): array
    {
        $kontextGleich = ($stand['kontext'] ?? null) === $karte['kontext'];
        $alt = $kontextGleich ? ($stand['raeume'] ?? []) : [];
        $referenz = $stand['referenz'] ?? null;
        $exakt = $kontextGleich && ($stand['kartengeometrie'] ?? null) === $karte['ansicht'];
        $stabil = $exakt || ($kontextGleich && is_array($referenz) &&
            self::rasterAenderung($referenz, $karte, $stand['kartengeometrie'] ?? ''));
        if (!$stabil || !is_array($referenz) || ($exakt && ($referenz['geometrie'] ?? null) !== $karte['geometrie'])) {
            $referenz = array_intersect_key($karte, array_flip(['geometrie', 'grenzen', 'ausschnitt']));
            $referenz['raster'] = base64_encode(gzcompress($karte['raster']));
        }
        $raeume = [];
        foreach ($referenz['geometrie'] as $id => $hash) {
            $raum = $alt[$id] ?? [];
            if (($raum['geometrie'] ?? null) === $hash && self::nameGueltig($raum['name'] ?? null) &&
                self::fingerabdruckGueltig($raum['freigabe'] ?? null)) {
                $raeume[$id] = $raum;
            }
        }
        $ansicht = $stabil &&
            self::fingerabdruckGueltig($stand['ansicht'] ?? null) ? $stand['ansicht'] : bin2hex(random_bytes(32));
        return ['kontext' => $karte['kontext'], 'kartengeometrie' => $stabil ? $stand['kartengeometrie'] : $karte['ansicht'],
            'ansicht' => $ansicht, 'raeume' => $raeume, 'referenz' => $referenz];
    }

    public static function bestaetigen(array $karte, array $stand, string $ansicht, int $id, string $name): array
    {
        if (!hash_equals($stand['ansicht'], $ansicht)) {
            throw new RoboHubFehler('Eureka: Kartenansicht hat sich geändert. Räume neu laden und erneut zuordnen.');
        }
        if ($id === 0 && $name === '') {
            $stand['raeume'] = [];
            $stand['ansicht'] = bin2hex(random_bytes(32));
            return $stand;
        }
        if (!isset($karte['geometrie'][$id]) || !self::nameGueltig($name)) {
            throw new RoboHubFehler('Eureka: Wähle eine vorhandene Raum-ID und einen gültigen Namen.');
        }
        foreach ($stand['raeume'] as $andereId => $raum) {
            if ($andereId !== $id && $raum['name'] === $name) {
                throw new RoboHubFehler('Eureka: Dieser Name ist auf der Karte bereits vergeben.');
            }
        }
        $stand['raeume'][$id] = ['geometrie' => $stand['referenz']['geometrie'][$id], 'name' => $name,
            'freigabe' => bin2hex(random_bytes(32))];
        ksort($stand['raeume'], SORT_NUMERIC);
        return $stand;
    }

    public static function auswahl(array $stand): array
    {
        return ['schema' => self::SCHEMA,
            'bindung' => hash('sha256', serialize([$stand['ansicht'], $stand['raeume']]))];
    }

    public static function fingerabdruckGueltig(mixed $wert): bool
    {
        return is_string($wert) && preg_match('/\A[0-9a-f]{64}\z/D', $wert) === 1;
    }

    /**
     * Die bestätigte Referenz bleibt fest. Kartierungsartefakte aus einzelnen
     * isolierten Zellen zählen nicht als Raumteile. Zusammenhängende Flächen
     * müssen sich am selben Ort eindeutig entsprechen.
     */
    private static function rasterAenderung(array $referenz, array $karte, string $fingerabdruck): bool
    {
        $geometrie = $referenz['geometrie'] ?? [];
        if (array_keys($geometrie) !== array_keys($karte['geometrie']) ||
            hash('sha256', serialize([$karte['kontext'], $geometrie])) !== $fingerabdruck) {
            return false;
        }
        $komprimiert = base64_decode($referenz['raster'] ?? '', true);
        $alt = $komprimiert === false ? false : @gzuncompress($komprimiert, self::MAX_PIXEL);
        [$altX, $altY, $altBreite, $altHoehe] = ($referenz['ausschnitt'] ?? []) + [0, 0, 0, 0];
        if ($alt === false || $altBreite < 1 || $altHoehe < 1 || strlen($alt) !== $altBreite * $altHoehe) {
            return false;
        }
        $alt = self::entferneEinzelzellen($alt, $altBreite);
        $neu = self::entferneEinzelzellen($karte['raster'], $karte['ausschnitt'][2]);
        foreach ($geometrie as $id => $hash) {
            if ($hash === $karte['geometrie'][$id]) {
                continue;
            }
            [$x, $y, $rechts, $oben] = $karte['grenzen'][$id];
            [$ax, $ay, $ar, $ao] = $referenz['grenzen'][$id] ?? [0, 0, -1, -1];
            if ($ax > $rechts || $x > $ar || $ay > $oben || $y > $ao ||
                $ax < $altX || $ay < $altY || $ar >= $altX + $altBreite || $ao >= $altY + $altHoehe) {
                return false;
            }
            $label = chr($id);
            $links = min($x, $ax);
            $unten = min($y, $ay);
            $breite = max($rechts, $ar) - $links + 1;
            $hoehe = max($oben, $ao) - $unten + 1;
            $a = self::ausschnitt($alt, $referenz['ausschnitt'], $links, $unten, $breite, $hoehe);
            $b = self::ausschnitt($neu, $karte['ausschnitt'], $links, $unten, $breite, $hoehe);
            for ($i = 0, $n = strlen($a); $i < $n; $i++) {
                if ($a[$i] !== $b[$i] && $a[$i] !== "\0" && $b[$i] !== "\0" &&
                    ($a[$i] === $label || $b[$i] === $label)) {
                    return false;
                }
            }
            $maske = str_repeat("\0", strlen(self::PIXELWERTE));
            $maske[$id] = "\1";
            if (!self::komponentenGleich(strtr($a, self::PIXELWERTE, $maske),
                strtr($b, self::PIXELWERTE, $maske), $breite)) {
                return false;
            }
        }
        return true;
    }

    private static function entferneEinzelzellen(string $raster, int $breite): string
    {
        $gefiltert = $raster;
        $laenge = strlen($raster);
        for ($i = 0; $i < $laenge; $i++) {
            $label = $raster[$i];
            if ($label === "\0") {
                continue;
            }
            $spalte = $i % $breite;
            if (($spalte > 0 && $raster[$i - 1] === $label) ||
                ($spalte + 1 < $breite && $raster[$i + 1] === $label) ||
                ($i >= $breite && $raster[$i - $breite] === $label) ||
                ($i + $breite < $laenge && $raster[$i + $breite] === $label)) {
                continue;
            }
            $gefiltert[$i] = "\0";
        }
        return $gefiltert;
    }

    private static function ausschnitt(string $raster, array $lage, int $x, int $y, int $breite, int $hoehe): string
    {
        [$links, $unten, $rasterBreite, $rasterHoehe] = $lage;
        $start = max($x, $links);
        $ende = min($x + $breite, $links + $rasterBreite);
        $leer = str_repeat("\0", $breite);
        $ausschnitt = '';
        for ($zeile = $y; $zeile < $y + $hoehe; $zeile++) {
            $ausschnitt .= $zeile < $unten || $zeile >= $unten + $rasterHoehe
                ? $leer
                : substr_replace($leer, substr($raster,
                    ($zeile - $unten) * $rasterBreite + $start - $links, $ende - $start), $start - $x, $ende - $start);
        }
        return $ausschnitt;
    }

    /** Jede zusammenhängende Fläche hat genau ein Gegenstück mit überwiegend gemeinsamen Zellen. */
    private static function komponentenGleich(string $alt, string $neu, int $breite): bool
    {
        $schnitt = $alt & $neu;
        $altRest = substr_count($alt, "\1");
        $neuRest = substr_count($neu, "\1");
        $schnittRest = substr_count($schnitt, "\1");
        if ($schnittRest === 0) {
            return false;
        }
        $start = 0;
        while (($start = strpos($schnitt, "\1", $start)) !== false) {
            if ($alt[$start] === "\1" && $neu[$start] === "\1") {
                $altFlaeche = self::komponente($alt, $start, $breite, "\2");
                $neuFlaeche = self::komponente($neu, $start, $breite, "\0");
                $gemeinsam = 0;
                foreach ($neuFlaeche as $pixel) {
                    $gemeinsam += (int)($alt[$pixel] === "\2");
                }
                if (2 * $gemeinsam <= max(count($altFlaeche), count($neuFlaeche))) {
                    return false;
                }
                foreach ($altFlaeche as $pixel) {
                    $alt[$pixel] = "\0";
                }
                $altRest -= count($altFlaeche);
                $neuRest -= count($neuFlaeche);
                $schnittRest -= $gemeinsam;
            }
            $start++;
        }
        return $altRest === 0 && $neuRest === 0 && $schnittRest === 0;
    }

    /** Vierernachbarschaft mit expliziter Begrenzung am Zeilenrand. */
    private static function komponente(string &$maske, int $start, int $breite, string $besucht): array
    {
        $pixel = [$start];
        $maske[$start] = $besucht;
        $laenge = strlen($maske);
        for ($i = 0; $i < count($pixel); $i++) {
            $position = $pixel[$i];
            $spalte = $position % $breite;
            foreach ([$position - $breite, $position + $breite,
                $spalte > 0 ? $position - 1 : -1,
                $spalte + 1 < $breite ? $position + 1 : -1] as $nachbar) {
                if ($nachbar >= 0 && $nachbar < $laenge && $maske[$nachbar] === "\1") {
                    $maske[$nachbar] = $besucht;
                    $pixel[] = $nachbar;
                }
            }
        }
        return $pixel;
    }

    private static function nameGueltig(mixed $name): bool
    {
        return is_string($name) && $name !== '' && strlen($name) <= 100 && trim($name) === $name &&
            preg_match('/\p{C}|\A\p{Z}+\z/u', $name) === 0;
    }

    private static function vorschau(string $raster, int $breite, int $hoehe, array $mitte): array
    {
        $palette = [[255, 255, 255], [53, 63, 76], [255, 255, 255]];
        $ersatz = [chr(0) => chr(0), chr(99) => chr(1), chr(255) => chr(1)];
        for ($pixel = 100; $pixel <= 199; $pixel++) {
            $ersatz[chr($pixel)] = chr(0);
        }
        ksort($mitte, SORT_NUMERIC);
        $marken = [];
        foreach ($mitte as $id => [$x, $y, $n]) {
            $rgb = RoboHubKartenbild::raumFarbe($id - 1);
            $ersatz[chr($id)] = chr(count($palette));
            $palette[] = $rgb;
            $marken[] = ['id' => $id, 'name' => (string)$id,
                'x' => round(100 * $x / ($n * $breite), 1), 'y' => round(100 * (1 - $y / ($n * $hoehe)), 1)];
        }
        $faktor = max(1, min(3, intdiv(720, max($breite, $hoehe))));
        $zeilen = [];
        for ($y = $hoehe - 1; $y >= 0; $y--) {
            $zeile = strtr(substr($raster, $y * $breite, $breite), $ersatz);
            if ($faktor > 1) {
                $zeile = implode('', array_map(static fn(string $p): string => str_repeat($p, $faktor), str_split($zeile)));
            }
            for ($i = 0; $i < $faktor; $i++) {
                $zeilen[] = $zeile;
            }
        }
        $w = $breite * $faktor;
        $h = $hoehe * $faktor;
        $beschriftet = $zeilen;
        foreach ($marken as $marke) {
            self::labelZeichnen($beschriftet, $w, $h, $marke);
        }
        return ['bild' => self::bild($w, $h, $palette, $zeilen),
            'vorschau' => self::bild($w, $h, $palette, $beschriftet),
            'format' => $breite / $hoehe, 'labels' => array_keys($mitte), 'marken' => $marken];
    }

    private static function bild(int $w, int $h, array $palette, array $zeilen): string
    {
        return 'data:image/png;base64,' .
            base64_encode(RoboHubKartenbild::png($w, $h, $palette, "\0" . implode("\0", $zeilen)));
    }

    private static function labelZeichnen(array &$zeilen, int $w, int $h, array $marke): void
    {
        $ziffern = [
            [7, 5, 5, 5, 7], [2, 6, 2, 2, 7], [7, 1, 7, 4, 7], [7, 1, 7, 1, 7], [5, 5, 7, 1, 1],
            [7, 4, 7, 1, 7], [7, 4, 7, 5, 7], [7, 1, 2, 2, 2], [7, 5, 7, 5, 7], [7, 5, 7, 1, 7],
        ];
        $name = $marke['name'];
        $labelBreite = strlen($name) * 8 + 4;
        if ($w < $labelBreite || $h < 14) {
            return;
        }
        $x = min($w - $labelBreite, max(0, (int)round($w * $marke['x'] / 100 - $labelBreite / 2)));
        $y = min($h - 14, max(0, (int)round($h * $marke['y'] / 100) - 7));
        for ($dy = 0; $dy < 14; $dy++) {
            $zeile = str_repeat("\2", $labelBreite);
            if ($dy >= 2 && $dy < 12) {
                foreach (str_split($name) as $index => $ziffer) {
                    $maske = $ziffern[(int)$ziffer][intdiv($dy - 2, 2)];
                    for ($bit = 0; $bit < 3; $bit++) {
                        if ($maske & (4 >> $bit)) {
                            $zeile = substr_replace($zeile, "\1\1", 3 + $index * 8 + $bit * 2, 2);
                        }
                    }
                }
            }
            $zeilen[$y + $dy] = substr_replace($zeilen[$y + $dy], $zeile, $x, $labelBreite);
        }
    }
}
