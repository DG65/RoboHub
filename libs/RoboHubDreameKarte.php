<?php

declare(strict_types=1);

/**
 * Dreame/MOVA-Treiber, Teil „Karte“: Räume und gespeicherte Karte, Raum-Einstellungen (cleanset), Live-Karte
 * und Mähzonen. Gehört zu RoboHubDreame (Konstanten stehen dort).
 */
trait RoboHubDreameKarte
{
    // =================================================================
    // Räume (Sauger) — aus der gespeicherten Karte, ohne Bild auszuwerten
    // =================================================================

    /** Raum-ID => Name; leeres Array, wenn keine Karte vorhanden/lesbar. */
    public function karte(array $buendel, array $geraet): array
    {
        $leer = ['raeume' => [], 'bild' => '', 'marken' => [], 'station' => null, 'format' => 1.0];
        if (self::klasseVon((string)($geraet['modell'] ?? '')) === RoboHubModell::KLASSE_MAEHER) {
            $ergebnis = $this->maehKarte($buendel, (string)$geraet['id']) + $leer;
            // Zeitpläne nur mit der (seltenen) Kartenabfrage — das sind mehrere Anfragen.
            [$ergebnis['zeitplaene'], $ergebnis['zeitplanRoh']] = $this->maeherZeitplaene($buendel, (string)$geraet['id']);
            return $ergebnis;
        }
        $did = (string)$geraet['id'];
        $p = $this->leseProperties($buendel, $did, [[6, 8]]);
        $objekt = json_decode((string)($p['6.8'] ?? ''), true);
        $datei = is_array($objekt) ? (string)($objekt['object_name'] ?? '') : '';
        if ($datei === '') {
            $this->dbg('Karte', 'Keine gespeicherte Karte (6.8 leer).');
            return $leer;
        }
        $url = $this->api($buendel, '/dreame-user-iot/iotfile/getDownloadUrl', [
            'did' => $did, 'model' => (string)($geraet['modell'] ?? ''), 'filename' => $datei, 'region' => (string)($buendel['region'] ?? 'eu'),
        ])['data'] ?? '';
        if (!is_string($url) || $url === '') {
            return $leer;
        }
        [$status, $text] = $this->http('GET', $url, ['Accept: */*'], null);
        $inhalt = json_decode($text, true);
        if ($status !== 200 || !is_array($inhalt)) {
            $this->dbg('Karte', 'Kartendatei nicht ladbar (HTTP ' . $status . ').');
            return $leer;
        }
        $karten = (array)($inhalt['mapstr'] ?? []);
        // Aufbau der Kartendatei für die Fehlersuche (Felder und Größen, keine Inhalte).
        $aufbau = [];
        foreach ($inhalt as $k => $v) {
            $aufbau[$k] = is_array($v) ? 'Liste(' . count($v) . ')' : gettype($v) . '(' . strlen((string)json_encode($v)) . ')';
        }
        foreach ($karten as $i => $k) {
            foreach ((array)$k as $f => $v) {
                $aufbau['mapstr[' . $i . '].' . $f] = gettype($v) . '(' . strlen((string)json_encode($v)) . ')';
            }
        }
        $erste = self::aktuelleKarte($karten, $inhalt['curr_id'] ?? null, (string)($geraet['modell'] ?? ''), $aufbau);
        // Vollständige Karte („map") wie Tasshack; „thb" ist eine Vorschau ohne Raum-Einstellungen
        // (Live-Befund Barny 12.10.2026) und nur noch Rückfall.
        $kartenText = is_array($erste) ? (string)($erste['map'] ?? $erste['thb'] ?? '') : '';
        $roh = self::dekodiereKarteRoh($kartenText, (string)($geraet['modell'] ?? ''));
        if ($roh === null) {
            $this->dbg('Karte', 'Karte nicht dekodierbar (verschlüsselt mit unbekanntem Schlüssel oder anderes Format).');
            return $leer;
        }
        $versteckt = self::versteckteRaeume($roh['json'] ?? []);
        $raeume = self::raeumeAusSegmenten((array)($roh['json']['seg_inf'] ?? []), RoboHubKartenbild::raeumeImBild($roh), $versteckt);
        $bild = RoboHubKartenbild::sauger($roh, $raeume, false, $versteckt);
        // Raumumrisse merkt sich der Roboter für die Live-Karte (Live-Rahmen tragen sie womöglich nicht).
        $bild['umrisse'] = RoboHubKartenbild::raumUmrisse((array)($roh['json'] ?? []));
        $this->umrissDebug('Karte', $roh, $bild);
        // Raum-Einstellungen mit dem Stand der App stehen im Kartenobjekt hinter 6.3 (ioBroker
        // mapController _loadCleansetFromObject); die Karte selbst trägt keine.
        $this->dbg('Karte', self::kartenKennung($roh));
        // Raumnamen so, wie sie in der Karte stehen (Forum AKL 144636/254: „Esszimmer“ kam als „Dining rnom“ an).
        $this->dbg('Karte', 'Räume in der Karte: ' . self::segmenteText((array)($roh['json']['seg_inf'] ?? [])));
        $info = 'Kartendatei ' . json_encode($aufbau) . ' | ' . self::kartenKennung($roh) . ' | ';
        // Fehlersuche: Gerätedaten der Cloud (beim Mäher stehen dort Karte und Pläne) —
        // Felder, Größen und kurze Inhalte, um den Ablageort der App-Raumeinstellungen zu finden.
        try {
            $gd = $this->api($buendel, '/dreame-user-iot/iotuserdata/getDeviceData', ['did' => $did])['data'] ?? null;
            $felder = [];
            foreach ((array)$gd as $k => $v) {
                $s = is_string($v) ? $v : (string)json_encode($v);
                $felder[$k] = strlen($s) <= 80 ? $s : strlen($s) . ' Zeichen: ' . substr($s, 0, 60);
            }
            $info .= 'Gerätedaten ' . json_encode($felder, JSON_UNESCAPED_UNICODE) . ' | ';
        } catch (RoboHubFehler $e) {
            if ($e->anmeldungNoetig || $e->warteSekunden > 0) {
                throw $e;
            }
            $info .= 'Gerätedaten: ' . $e->getMessage() . ' | ';
        }
        $objekt = $this->kartenObjekt($buendel, $geraet, $info);
        $bild += self::raumEinstellungenAus($objekt ?? $roh['json'], $this->hatMoppAnhebung((array)($geraet['stand'] ?? [])));
        $bild['kartenobjektInfo'] = $info;
        if ($objekt !== null) {
            $bild['raumEinstellungenQuelle'] = 'kartenobjekt';
        }
        if ($bild['bild'] === '') {
            $this->dbg('Karte', 'Räume gelesen, aber kein Kartenbild erzeugbar (' . $roh['breite'] . '×' . $roh['hoehe'] . ').');
        } else {
            $this->dbg('Karte', 'Kartenbild ' . $roh['breite'] . '×' . $roh['hoehe'] . ', Kodierung „' . $bild['kodierung'] . '", ' . strlen($bild['bild']) . ' Zeichen.');
        }
        unset($bild['kodierung']);
        return ['raeume' => $raeume] + $bild;
    }

    /**
     * Dekodiert einen Kartenstring bis zum JSON-Anhang (ioBroker
     * lib/dreame.js decodeMultiMapData): URL-sicheres Base64, optional
     * AES-256-CBC (Schlüssel = erste 32 Hex-Zeichen von sha256(Teil nach dem
     * Komma), IV modellabhängig, sonst leer), zlib, 27-Byte-Kopf, Bild,
     * dann JSON. Das Bild selbst wird nicht ausgewertet.
     */
    public static function dekodiereKarte(string $kartenText, string $modell): ?array
    {
        $roh = self::dekodiereKarteRoh($kartenText, $modell);
        return $roh === null ? null : $roh['json'];
    }

    /**
     * Karte vollständig: Kopf (Tasshack map.py, 27 Byte, Little Endian:
     * 0 mapId, 2 frameId, 4 frameType, 5/7/9 Roboter x/y/Winkel, 11/13/15
     * Station x/y/Winkel, 17 Rastergröße mm, 19 Breite, 21 Höhe, 23 links,
     * 25 oben), Bildpunkte (Breite × Höhe Byte, Zeile 0 = kleinstes y) und
     * JSON-Anhang. „origin" im JSON ersetzt links/oben (wie Tasshack).
     */
    public static function dekodiereKarteRoh(string $kartenText, string $modell): ?array
    {
        $roh = self::karteEntpacken($kartenText, $modell);
        if ($roh === null) {
            return null;
        }
        $k = unpack('vmapId/vframeId/cframe/vrx/vry/vrw/vsx/vsy/vsw/vraster/vbreite/vhoehe/vlinks/voben', $roh);
        if ((int)$k['frame'] !== 73) {
            return null;
        }
        return self::karteZerlegen($roh, $k);
    }

    /**
     * Nur die Roboterposition aus einem beliebigen Kartenrahmen (auch „P",
     * die Teilrahmen der Echtzeit-Meldung 6.1): [x mm, y mm, Winkel] oder null.
     */
    public static function kopfPosition(string $kartenText): ?array
    {
        $roh = self::karteEntpacken($kartenText, '');
        if ($roh === null) {
            return null;
        }
        $k = unpack('x5/vrx/vry/vrw', $roh);
        $vz = function (int $v): int { return $v >= 0x8000 ? $v - 0x10000 : $v; };
        $x = $vz((int)$k['rx']);
        $y = $vz((int)$k['ry']);
        if (abs($x) >= 32767 || abs($y) >= 32767 || $vz((int)$k['rw']) === 32767) {
            return null;
        }
        return [$x, $y, $vz((int)$k['rw'])];
    }

    /**
     * Die aktuelle Karte aus der Kartenliste („mapstr"): die, deren Kartennummer im Kopf
     * (mapId, Byte 0) gleich „curr_id" der Kartendatei ist — so wählt Tasshack (map.py,
     * MAP_PARAMETER_CURR_ID). Nach Neukartierung kann die Liste die alte Karte noch vorn
     * führen (Forum mik 144995/30, Aqua 20). Ohne Treffer wie bisher: Eintrag mit
     * first/id = 0, sonst der erste.
     */
    public static function aktuelleKarte(array $karten, $currId, string $modell, array &$aufbau = []): ?array
    {
        $nummern = [];
        if (is_numeric($currId)) {
            foreach ($karten as $i => $k) {
                $roh = is_array($k) ? self::karteEntpacken((string)($k['map'] ?? $k['thb'] ?? ''), $modell) : null;
                $nummern[$i] = $roh === null ? null : (int)unpack('v', $roh)[1];
            }
            $aufbau['kartennummern'] = json_encode($nummern) . ' curr_id ' . (int)$currId;
            foreach ($nummern as $i => $n) {
                // Kopfnummer, sonst das „id"-Feld des Eintrags (Live Privat 04.12.: Einträge tragen id, kein first).
                if ($n === (int)$currId || ($n === null && is_array($karten[$i]) && isset($karten[$i]['id']) && (int)$karten[$i]['id'] === (int)$currId)) {
                    $aufbau['gewaehlt'] = 'mapstr[' . $i . '] (curr_id)';
                    return $karten[$i];
                }
            }
        }
        $erste = $karten[0] ?? null;
        foreach ($karten as $k) {
            if (is_array($k) && ((int)($k['first'] ?? -1) === 0 || (int)($k['id'] ?? -1) === 0)) {
                $erste = $k;
            }
        }
        $aufbau['gewaehlt'] = 'Rückfall first/id/erster';
        return is_array($erste) ? $erste : null;
    }

    /** Kartentext („Base64[,Schlüssel]") → entschlüsselte, entpackte Bytes (mind. 27 Byte Kopf) oder null. */
    private static function karteEntpacken(string $kartenText, string $modell): ?string
    {
        if ($kartenText === '') {
            return null;
        }
        $schluessel = '';
        if (strpos($kartenText, ',') !== false) {
            [$kartenText, $suffix] = explode(',', $kartenText, 2);
            $schluessel = substr(hash('sha256', $suffix), 0, 32);
        }
        $bin = base64_decode(strtr($kartenText, '-_', '+/'), true);
        if ($bin === false || $bin === '') {
            return null;
        }
        if ($schluessel !== '') {
            // Bekannte IVs (ioBroker MODEL_IV_TABLE); sonst leerer IV = 16 Nullbytes.
            $iv = stripos($modell, 'dreame.vacuum.r2253') === 0 ? 'NRwnBj5FsNPgBNbT' : str_repeat("\0", 16);
            $bin = openssl_decrypt($bin, 'aes-256-cbc', $schluessel, OPENSSL_RAW_DATA, $iv);
            if ($bin === false) {
                return null;
            }
        }
        $roh = @zlib_decode($bin);
        if ($roh === false || strlen($roh) < 27) {
            return null;
        }
        return $roh;
    }

    private static function karteZerlegen(string $roh, array $k): ?array
    {
        $vz = function (int $v): int { return $v >= 0x8000 ? $v - 0x10000 : $v; };
        $breite = (int)$k['breite'];
        $hoehe = (int)$k['hoehe'];
        $anhang = substr($roh, 27 + $breite * $hoehe);
        $json = json_decode((string)$anhang, true);
        if (!is_array($json)) {
            return null;
        }
        $links = $vz((int)$k['links']);
        $oben = $vz((int)$k['oben']);
        if (isset($json['origin'][0], $json['origin'][1]) && is_numeric($json['origin'][0]) && is_numeric($json['origin'][1])) {
            $links = (int)$json['origin'][0];
            $oben = (int)$json['origin'][1];
        }
        return [
            'json'    => $json,
            'breite'  => $breite,
            'hoehe'   => $hoehe,
            'raster'  => $vz((int)$k['raster']),
            'links'   => $links,
            'oben'    => $oben,
            'station' => [$vz((int)$k['sx']), $vz((int)$k['sy'])],
            'roboter' => [$vz((int)$k['rx']), $vz((int)$k['ry']), $vz((int)$k['rw'])],
            'pixel'   => (string)substr($roh, 27, $breite * $hoehe),
            'nummer'  => (int)$k['mapId'],
            'rahmenNr' => (int)$k['frameId'],
        ];
    }

    /**
     * Kartenobjekt hinter 6.3 (object_name): Text in der Cloud, Base64 (URL-sicher) + zlib,
     * entpackt JSON ab dem ersten „{" mit u. a. „cleanset" (ioBroker mapController). Name
     * ggf. „Name,Schlüssel" bzw. als JSON-Liste. null, wenn nicht lesbar oder ohne cleanset.
     */
    private function kartenObjekt(array $buendel, array $geraet, string &$info = '', ?string $name = null): ?array
    {
        $did = (string)$geraet['id'];
        if ($name === null) {
            try {
                $p = $this->leseProperties($buendel, $did, [[6, 3]]);
            } catch (RoboHubFehler $e) {
                if ($e->anmeldungNoetig || $e->warteSekunden > 0) {
                    throw $e;
                }
                $info .= '6.3 nicht lesbar: ' . $e->getMessage();
                return null;
            }
            $name = $p['6.3'] ?? '';
        }
        $info .= '6.3 = ' . substr((string)json_encode($name), 0, 200);
        if (is_string($name) && strpos($name, '[') === 0) {
            $name = (string)((json_decode($name, true) ?: [''])[0] ?? '');
        }
        if (!is_string($name) || $name === '') {
            $this->dbg('Kartenobjekt', '6.3 leer.');
            return null;
        }
        [$datei, $schluessel] = array_pad(explode(',', $name, 2), 2, '');
        $url = $this->api($buendel, '/dreame-user-iot/iotfile/getDownloadUrl', [
            'did' => $did, 'model' => (string)($geraet['modell'] ?? ''), 'filename' => $datei, 'region' => (string)($buendel['region'] ?? 'eu'),
        ])['data'] ?? '';
        if (!is_string($url) || $url === '') {
            $info .= ' | keine Download-Adresse';
            return null;
        }
        [$status, $inhalt] = $this->http('GET', $url, ['Accept: */*'], null);
        if ($status !== 200 || $inhalt === '') {
            $info .= ' | Download HTTP ' . $status;
            return null;
        }
        $json = self::kartenObjektLesen(trim($inhalt), $schluessel);
        $info .= ' | ' . strlen($inhalt) . ' Zeichen, Anfang ' . json_encode(substr($inhalt, 0, 12)) . ' | ' . ($json === null ? 'nicht lesbar' : 'Schlüssel ' . implode(', ', array_keys($json)));
        if ($json !== null) {
            $info .= ' | ' . self::kartenKennung(['json' => $json]);
        }
        $this->dbg('Kartenobjekt', $datei . ': ' . $info);
        return ($json !== null && isset($json['cleanset'])) ? $json : null;
    }

    /**
     * Raum-Einstellungen aus einem gemeldeten Kartenobjekt (6.3 per Echtzeit — so meldet der
     * Roboter eine Änderung in der App; ioBroker _cleansetNachladenPruefen).
     */
    public function raumEinstellungenAusObjekt(array $buendel, array $geraet, string $name): array
    {
        $info = '';
        $json = $this->kartenObjekt($buendel, $geraet, $info, $name);
        $aus = $json === null ? [] : self::raumEinstellungenAus($json, $this->hatMoppAnhebung((array)($geraet['stand'] ?? [])));
        return $aus + ['kartenobjektInfo' => 'Echtzeit ' . $info];
    }

    /** Inhalt des Kartenobjekts → JSON (mit oder ohne 27-Byte-Kartenkopf, ggf. verschlüsselt). */
    public static function kartenObjektLesen(string $text, string $schluessel = ''): ?array
    {
        $bin = base64_decode(strtr(explode(',', $text, 2)[0], '-_', '+/'), true);
        if ($bin === false || $bin === '') {
            return null;
        }
        $roh = @zlib_decode($bin);
        if ($roh === false && $schluessel !== '') {
            $klar = openssl_decrypt($bin, 'aes-256-cbc', substr(hash('sha256', $schluessel), 0, 32), OPENSSL_RAW_DATA, str_repeat("\0", 16));
            $roh = $klar === false ? false : @zlib_decode($klar);
        }
        if ($roh === false) {
            return null;
        }
        $start = strpos($roh, '{');
        if ($start === false) {
            return null;
        }
        $json = json_decode(substr($roh, $start), true);
        return is_array($json) ? $json : null;
    }

    /**
     * Eine Raum-Einstellung ändern wie Tasshack set_cleanset: cleanset frisch aus dem
     * Live-Rahmen, einen Wert ändern, für ALLE Räume senden — action 6.2, piid 4 =
     * {"customeClean": [[Raum, Saugstufe, Wasser, Durchgänge, Modus, Rest …], …]}
     * (Lese-Liste ohne Index 3 = Reihenfolge, die geht über „cleanOrder"). Nur ruhend.
     */
    private function raumEinstellungSetzen(array $buendel, array $geraet, int $raum, string $feld, int $wert): string
    {
        if (!isset(self::RAUM_GRENZEN[$feld])) {
            throw new RoboHubFehler(RoboHubText::t('This room setting cannot be changed: %s', $feld));
        }
        [$min, $max, $index] = self::RAUM_GRENZEN[$feld];
        if ($wert < $min || $wert > $max) {
            throw new RoboHubFehler(RoboHubText::t('%s must be between %s and %s.', $feld, $min, $max));
        }
        $did = (string)$geraet['id'];
        $p = $this->leseProperties($buendel, $did, [[2, 1], [4, 25], [27, 3]]);
        $zustand = $this->normalisiereSauger($p)['werte']['Zustand'] ?? RoboHubModell::ZUSTAND_UNBEKANNT;
        if (!in_array($zustand, [RoboHubModell::ZUSTAND_BEREIT, RoboHubModell::ZUSTAND_LAEDT, RoboHubModell::ZUSTAND_GELADEN, RoboHubModell::ZUSTAND_STATIONSARBEIT, RoboHubModell::ZUSTAND_SCHLAF], true)) {
            throw new RoboHubFehler(RoboHubText::t('Room settings can only be changed while the robot is not cleaning.'));
        }
        $roh = $this->liveRahmen($buendel, $geraet);
        $cs = $roh['json']['cleanset'] ?? null;
        if (is_string($cs)) {
            $cs = json_decode($cs, true);
        }
        if (!is_array($cs) || !isset($cs[(string)$raum]) || !is_array($cs[(string)$raum]) || count($cs[(string)$raum]) <= $index) {
            throw new RoboHubFehler(RoboHubText::t('Room settings for this room cannot be read — nothing changed.'));
        }
        if ($feld === 'Modus') {
            // App-Wert → Leitungswert (bei Mopp-Anhebung 0↔2 getauscht, Live-Befund Barny).
            $wert = self::tauscheModus($wert, $this->hatMoppAnhebung($p + (array)($geraet['stand'] ?? [])));
        }
        $cs[(string)$raum][$index] = $wert;
        $liste = [];
        foreach ($cs as $id => $w) {
            if (!is_numeric($id) || !is_array($w) || count($w) < 3) {
                continue;
            }
            $w = array_values($w);
            $liste[] = array_merge([(int)$id, (int)$w[0], (int)$w[1], (int)$w[2]], array_map('intval', array_slice($w, 4)));
        }
        $this->aktion($buendel, $did, 6, 2, [['piid' => 4, 'value' => (string)json_encode(['customeClean' => $liste], JSON_UNESCAPED_SLASHES)]]);
        return RoboHubText::t('Room setting sent.');
    }

    /**
     * Rückgabe ['raumEinstellungen' => [ID => [...]], 'raumEinstellungenAn' => bool|null,
     * 'raumEinstellungenRoh' => cleanset] — leer, wenn der Kartentext kein cleanset trägt.
     */
    public static function raumEinstellungenAus(array $json, bool $moppAnhebung = false): array
    {
        $cs = $json['cleanset'] ?? null;
        if (is_string($cs)) {
            $cs = json_decode($cs, true);
        }
        if (!is_array($cs) || $cs === []) {
            return [];
        }
        $aus = [];
        foreach ($cs as $id => $w) {
            if (!is_numeric($id) || !is_array($w) || count($w) < 3) {
                continue;
            }
            $wasser = (int)$w[1];
            $e = [
                'saugstufeWert' => (int)$w[0],
                'saugstufe'   => self::RAUM_SAUGSTUFE[(int)$w[0]] ?? 'Level ' . (int)$w[0],
                'wasser'      => ($wasser >= 2 && $wasser <= 4) ? self::RAUM_WASSER[$wasser - 1] : 'Moisture ' . $wasser,
                'durchgaenge' => (int)$w[2],
                'reihenfolge' => isset($w[3]) ? (int)$w[3] : null,
            ];
            if (isset($w[4])) {
                $m = self::tauscheModus((int)$w[4], $moppAnhebung);
                $e['modusWert'] = $m;
                $e['modus'] = self::RAUM_MODUS[$m] ?? 'Mode ' . (int)$w[4];
            }
            $aus[(int)$id] = $e;
        }
        ksort($aus);
        $an = isset($json['customeClean']) ? (int)$json['customeClean'] === 1 : null;
        return ['raumEinstellungen' => $aus, 'raumEinstellungenAn' => $an, 'raumEinstellungenRoh' => $cs];
    }

    /**
     * Raumnamen wie Tasshack (types.py Segment.set_name): eigener Name vor Typname (auch bei gesetztem Typ —
     * Forum power1625 12.11.2026: „Garderobe" erschien als „Abstellraum"), sonst Typ + Index, sonst „Room n".
     * Typnamen sprachneutral (englisch), übersetzt wird erst bei der Anzeige (RoboHubText::raum).
     * $imBild: Raumnummern, die in der Karte Bildpunkte haben — Einträge ohne (gelöschte/deaktivierte
     * Räume, Forum: „Raum 6 und 11 gibt es nicht mehr") fallen weg wie bei Tasshack (map.py is_unmmaped).
     */
    /** Kurzfassung von seg_inf für den Debug: „id: Typ t/Index i, Name „…“ (roh …)“ je Raum. */
    public static function segmenteText(array $segmente): string
    {
        $aus = [];
        foreach ($segmente as $id => $seg) {
            if (!is_array($seg)) {
                continue;
            }
            $roh = (string)($seg['name'] ?? '');
            $name = $roh !== '' ? (string)base64_decode($roh, true) : '';
            $aus[] = $id . ': Typ ' . (int)($seg['type'] ?? 0) . '/Index ' . (int)($seg['index'] ?? 0)
                . ($roh !== '' ? ', Name „' . $name . '“ (roh ' . $roh . ')' : ', ohne Namen');
        }
        return $aus === [] ? 'keine' : implode('; ', $aus);
    }

    public static function raeumeAusSegmenten(array $segmente, ?array $imBild = null, array $versteckt = []): array
    {
        $raeume = [];
        $versteckt = array_map('intval', $versteckt);
        foreach ($segmente as $id => $seg) {
            if (!is_array($seg) || !is_numeric($id) || in_array((int)$id, $versteckt, true)) {
                continue;
            }
            if ($imBild !== null && $imBild !== [] && !in_array((int)$id, $imBild, true)) {
                continue;
            }
            $typ = (int)($seg['type'] ?? 0);
            $name = !empty($seg['name']) ? trim((string)base64_decode((string)$seg['name'], true)) : '';
            if ($name === '' && $typ !== 0 && isset(self::RAUMTYPEN[$typ])) {
                $name = self::RAUMTYPEN[$typ] . ((int)($seg['index'] ?? 0) > 0 ? ' ' . ((int)$seg['index'] + 1) : '');
            }
            $raeume[(int)$id] = $name !== '' ? $name : 'Room ' . (int)$id;
        }
        ksort($raeume);
        return $raeume;
    }

    // =================================================================
    // Live-Karte
    // =================================================================

    public function liveKarte(array $buendel, array $geraet): array
    {
        $did = (string)$geraet['id'];
        if (self::klasseVon((string)($geraet['modell'] ?? '')) === RoboHubModell::KLASSE_MAEHER) {
            return $this->maehKarte($buendel, $did, true) + ['raeume' => [], 'bild' => '', 'marken' => [], 'station' => null, 'format' => 1.0];
        }
        $roh = $this->liveRahmen($buendel, $geraet);
        $versteckt = self::versteckteRaeume($roh['json'] ?? [], array_keys((array)($geraet['raeume'] ?? [])), RoboHubKartenbild::raeumeImBild($roh));
        $raeume = self::raeumeAusSegmenten((array)($roh['json']['seg_inf'] ?? []), RoboHubKartenbild::raeumeImBild($roh), $versteckt);
        return $this->liveKarteAus($roh, $raeume, $geraet, $versteckt);
    }

    /**
     * In der App deaktivierte Räume: Kartenfeld „delsr“ (Tasshack map.py hidden_segments).
     * Trägt ein Live-Rahmen das Feld nicht, gilt wie bei Tasshack der Stand der gespeicherten
     * Karte — deren Raumliste ($bekannt) enthält deaktivierte Räume schon nicht mehr.
     * Forum power1625 12.11.2026: deaktivierte Räume 6 und 11 haben weiter Fläche in der Karte.
     */
    public static function versteckteRaeume(array $json, ?array $bekannt = null, array $imBild = []): array
    {
        if (isset($json['delsr']) && is_array($json['delsr'])) {
            return array_values(array_map('intval', array_filter($json['delsr'], 'is_numeric')));
        }
        if ($bekannt === null || $bekannt === []) {
            return [];
        }
        $bekannt = array_map('intval', $bekannt);
        $ids = array_unique(array_merge(array_map('intval', array_keys((array)($json['seg_inf'] ?? []))), array_map('intval', $imBild)));
        return array_values(array_filter($ids, fn ($id) => !in_array($id, $bekannt, true)));
    }

    /** Aktuellen Vollrahmen holen und dekodieren (für Live-Karte und Raum-Einstellungen). */
    private function liveRahmen(array $buendel, array $geraet): array
    {
        $did = (string)$geraet['id'];
        $modell = (string)($geraet['modell'] ?? '');
        // Aktuellen Vollrahmen („I") anfordern wie Tasshack _request_i_map:
        // action 6.1 mit 6.2 = {"req_type":1,"frame_type":"I","force_type":1}.
        // Antwort: 6.3 = Dateiname in der Cloud (ggf. „Name,Schlüssel"),
        // 6.1 = Kartentext direkt, 6.13 = alte Form „0,Text" bzw. „1,Name[,Schlüssel]".
        $erg = $this->aktion($buendel, $did, 6, 1, [['piid' => 2, 'value' => '{"req_type":1,"frame_type":"I","force_type":1}']]);
        $datei = '';
        $text = '';
        foreach ((array)($erg['out'] ?? []) as $p) {
            $wert = (string)($p['value'] ?? '');
            if ($wert === '') {
                continue;
            }
            $piid = (int)($p['piid'] ?? 0);
            if ($piid === 3) {
                $datei = $wert;
            } elseif ($piid === 1) {
                $text = $wert;
            } elseif ($piid === 13 && $datei === '' && $text === '') {
                $teile = explode(',', $wert, 2);
                if ($teile[0] === '0') {
                    $text = (string)($teile[1] ?? '');
                } else {
                    $datei = (string)($teile[1] ?? '');
                }
            }
        }
        if ($text === '' && $datei !== '') {
            [$name, $schluessel] = array_pad(explode(',', $datei, 2), 2, '');
            $url = $this->api($buendel, '/dreame-user-iot/iotfile/getDownloadUrl', [
                'did' => $did, 'model' => $modell, 'filename' => $name, 'region' => (string)($buendel['region'] ?? 'eu'),
            ])['data'] ?? '';
            if (is_string($url) && $url !== '') {
                [$status, $inhalt] = $this->http('GET', $url, ['Accept: */*'], null);
                if ($status === 200 && $inhalt !== '') {
                    $text = trim($inhalt) . ($schluessel !== '' && strpos($inhalt, ',') === false ? ',' . $schluessel : '');
                }
            }
        }
        $roh = self::dekodiereKarteRoh($text, $modell);
        if ($roh === null) {
            $this->dbg('Live-Karte', 'Kein aktueller Kartenrahmen (Antwort: ' . json_encode($erg['out'] ?? []) . ').');
            throw new RoboHubFehler(RoboHubText::t('The robot did not deliver a current map.'));
        }
        return $roh;
    }

    private function liveKarteAus(array $roh, array $raeume, array $geraet, array $versteckt = []): array
    {
        if ($raeume === []) {
            // Live-Rahmen ohne seg_inf: Namen aus der gespeicherten Karte (vom Roboter mitgegeben).
            foreach ((array)($geraet['raeume'] ?? []) as $id => $name) {
                $raeume[(int)$id] = (string)$name;
            }
        }
        $bild = RoboHubKartenbild::sauger($roh, $raeume, true, $versteckt, false, (array)($geraet['umrisse'] ?? []));
        $this->umrissDebug('Live-Karte', $roh, $bild);
        $bild += self::raumEinstellungenAus($roh['json'], $this->hatMoppAnhebung((array)($geraet['stand'] ?? [])));
        $this->dbg('Live-Karte', self::kartenKennung($roh));
        $this->dbg('Live-Karte', $roh['breite'] . '×' . $roh['hoehe'] . ', Kodierung „' . $bild['kodierung'] . '", Weg ' . count($bild['weg'] ?? []) . ' Stücke, Roboter ' . json_encode($bild['roboter'] ?? null));
        unset($bild['kodierung']);
        return ['raeume' => $raeume] + $bild + ['hindernisse' => self::hindernisseAus((array)($roh['json'] ?? []))];
    }

    /**
     * Welche Karte ein Rahmen zeigt: Kartennummer (Kopf Byte 0), Rahmennummer, saveMapId/curid aus dem JSON
     * (Tasshack map.py: saveMapId = gespeicherte Karte, auf der der Roboter gerade fährt). Forum mik 144995/44:
     * beim Reinigen erscheint eine ältere Karte.
     */
    public static function kartenKennung(array $roh): string
    {
        $j = (array)($roh['json'] ?? []);
        $wert = fn ($k) => array_key_exists($k, $j) ? (is_scalar($j[$k]) ? (string)$j[$k] : json_encode($j[$k])) : '–';
        return 'Kartennummer ' . (isset($roh['nummer']) ? (int)$roh['nummer'] : '–') . ', Rahmen ' . (isset($roh['rahmenNr']) ? (int)$roh['rahmenNr'] : '–')
            . ', saveMapId ' . $wert('saveMapId') . ', curid ' . $wert('curid');
    }

    /** Debug zum Zuschnitt an den Raumumrissen (walls_info) — ob die Karte sie trägt und was abgeschnitten wurde. */
    private function umrissDebug(string $thema, array $roh, array &$bild): void
    {
        $z = $bild['zuschnitt'] ?? null;
        unset($bild['zuschnitt']);
        $this->dbg($thema, 'Raumumrisse: ' . (isset($roh['json']['walls_info']) ? 'walls_info vorhanden' : 'kein walls_info')
            . (is_array($z) ? ', ' . $z['umrisse'] . ' Umrisse, ' . $z['genutzt'] . ' genutzt, ' . $z['entfernt'] . ' Punkte abgeschnitten' : ', nichts abgeschnitten'));
    }

    /**
     * Hindernisse mit Foto aus dem Kartenfeld „ai_obstacle“ (0.64.0): [x, y, Typ, Wahrscheinlichkeit, id, Dateiname,
     * Schlüssel, …, 11 Bildstatus (2 = Bild da), …, 18 ignoriert]. Zeit = erste 10 Ziffern der id (Unix-Sekunden, live Barny).
     * Rückgabe neueste zuerst: [['id','typ','art','zeit','datei','schluessel'], …].
     */
    public static function hindernisseAus(array $json): array
    {
        $aus = [];
        foreach ((array)($json['ai_obstacle'] ?? []) as $h) {
            $h = array_values((array)$h);
            if (count($h) < 7 || strlen((string)$h[5]) <= 1 || (count($h) >= 13 && (int)$h[11] !== 2)
                || (count($h) >= 19 && (int)$h[18] === 4)) {
                continue;   // ohne Foto oder in der App ausgeblendet (ObstacleIgnoreStatus 4)
            }
            $id = (string)$h[4];
            $sek = (int)substr((string)preg_replace('/\D/', '', $id), 0, 10);
            $typ = (int)$h[2];
            $aus[] = ['id' => $id, 'typ' => $typ, 'art' => self::HINDERNIS_ARTEN[$typ] ?? 'Obstacle',
                'zeit' => ($sek > 1500000000 && $sek < 4100000000) ? $sek : 0,
                'datei' => (string)$h[5], 'schluessel' => (string)$h[6]];
        }
        usort($aus, fn ($a, $b) => [$b['zeit'], $b['id']] <=> [$a['zeit'], $a['id']]);
        return $aus;
    }

    /**
     * Fotos zu Hindernissen holen (0.64.0). Weg A: Datei vom Roboter über die Cloud-Brücke, Schlüssel per Aktion 14.1
     * (höchstens einmal je Aufruf, gemerkter Schlüssel zuerst); Weg B: Cloud-Speicher (getOss1dDownloadUrl, AES-128-ECB).
     * Rückgabe ['fotos' => [id => JPEG base64], 'schluessel' => Ressourcen-Schlüssel, 'fehler' => [id => Text]].
     */
    public function hindernisFotos(array $buendel, array $geraet, array $liste, string $schluessel = ''): array
    {
        $did = (string)$geraet['id'];
        $fotos = [];
        $fehler = [];
        $neuGeholt = false;
        foreach (array_slice($liste, 0, 5) as $h) {
            $id = (string)($h['id'] ?? '');
            $datei = (string)($h['datei'] ?? '');
            if ($id === '' || $datei === '') {
                continue;
            }
            $bild = null;
            try {
                $bin = $this->geraeteDatei($buendel, $did, $datei, 'obstacle');
                if ($bin !== '') {
                    if ($schluessel !== '') {
                        $bild = self::nurBild(self::geraeteFoto($bin, $schluessel));
                    }
                    if ($bild === null && !$neuGeholt) {
                        $neuGeholt = true;
                        $schluessel = $this->ressourcenSchluessel($buendel, $did);
                        $bild = $schluessel !== '' ? self::nurBild(self::geraeteFoto($bin, $schluessel)) : null;
                    }
                }
            } catch (Throwable $e) {
                $fehler[$id] = $e->getMessage();
            }
            if ($bild === null && (string)($h['schluessel'] ?? '') !== '') {
                try {
                    $url = $this->api($buendel, '/dreame-user-iot/iotfile/getOss1dDownloadUrl', [
                        'did' => $did, 'uid' => (string)($buendel['uid'] ?? ''), 'model' => (string)($geraet['modell'] ?? ''),
                        'filename' => substr($datei . '-' . $id, 1), 'region' => (string)($buendel['region'] ?? 'eu'),
                    ])['data'] ?? '';
                    if (is_string($url) && $url !== '') {
                        [$status, $bin] = $this->http('GET', $url, ['Accept: */*'], null);
                        if ($status === 200 && $bin !== '') {
                            $bild = self::nurBild(self::hindernisFoto($bin, (string)$h['schluessel']));
                        }
                    }
                } catch (Throwable $e) {
                    $fehler[$id] = trim(($fehler[$id] ?? '') . ' / ' . $e->getMessage(), ' /');
                }
            }
            if ($bild !== null) {
                $fotos[$id] = base64_encode($bild);
                unset($fehler[$id]);
            } elseif (!isset($fehler[$id])) {
                $fehler[$id] = 'kein Bild';
            }
        }
        $this->dbg('Hindernisfotos', count($fotos) . ' Foto(s)' . ($fehler !== [] ? ', ohne: ' . json_encode($fehler, JSON_UNESCAPED_UNICODE) : '') . ($neuGeholt ? ', Schlüssel neu geholt' : ''));
        return ['fotos' => $fotos, 'schluessel' => $schluessel, 'fehler' => $fehler];
    }

    /** Nur echte JPEG-/PNG-Daten durchlassen (ein falscher Schlüssel ergibt sonst Datenmüll). */
    public static function nurBild(?string $klar): ?string
    {
        if ($klar === null || (strncmp($klar, "\xFF\xD8", 2) !== 0 && strncmp($klar, "\x89PNG", 4) !== 0)) {
            return null;
        }
        return $klar;
    }

    // =================================================================
    // Mäh-Zonen (ioBroker main.js getMowerMap, docs/mower-protocol.md)
    // =================================================================

    /**
     * Zonen aus den Gerätedaten der Cloud: getDeviceData liefert die Karte
     * in Stücken (MAP.0, MAP.1 …, Gesamtlänge in MAP.info). Zusammengesetzt
     * ist das eine JSON-Liste von Karten-Slots (Eintrag als Objekt oder als
     * JSON-Text) mit mowingAreas.value = [[id, {name, …}], …].
     * Mehrere Karten: der erste Slot zählt (ioBroker kennt keinen Zeiger auf
     * die aktive Karte; der Zonen-Start nimmt nur IDs). Rückgabe [id => Name].
     */
    private function maehKarte(array $buendel, string $did, bool $mitWeg = false): array
    {
        $daten = $this->api($buendel, '/dreame-user-iot/iotuserdata/getDeviceData', ['did' => $did])['data'] ?? null;
        if (!is_array($daten)) {
            $this->dbg('Karte', 'Keine Gerätedaten (getDeviceData leer).');
            return ['raeume' => []];
        }
        $text = self::stueckeZusammensetzen($daten, 'MAP');
        $slots = json_decode($text, true);
        if (!is_array($slots) || $slots === []) {
            $this->dbg('Karte', 'Keine Mäh-Karte in den Gerätedaten (Schlüssel: ' . implode(', ', array_keys($daten)) . ').');
            return ['raeume' => []];
        }
        if (count($slots) > 1) {
            $this->dbg('Karte', count($slots) . ' Karten gespeichert — Zonen aus der ersten.');
        }
        $slot = reset($slots);
        if (is_string($slot)) {
            $slot = json_decode($slot, true);
        }
        $zonen = [];
        foreach ((array)($slot['mowingAreas']['value'] ?? []) as $eintrag) {
            if (!is_array($eintrag) || !isset($eintrag[0]) || !is_numeric($eintrag[0]) || (int)$eintrag[0] <= 0) {
                continue;
            }
            $id = (int)$eintrag[0];
            $name = trim((string)($eintrag[1]['name'] ?? ''));
            $zonen[$id] = $name !== '' ? $name : RoboHubText::t('Zone %s', $id);
        }
        ksort($zonen);
        $weg = [];
        if ($mitWeg) {
            $pfad = json_decode(self::stueckeZusammensetzen($daten, 'M_PATH'), true);
            $weg = is_array($pfad) ? RoboHubKartenbild::maeherWeg($pfad) : [];
            $this->dbg('Live-Karte', 'Mähweg: ' . count($weg) . ' Stücke.');
        }
        return ['raeume' => $zonen] + RoboHubKartenbild::maeher(is_array($slot) ? $slot : [], $zonen, $weg);
    }

    /** Setzt PREFIX.0, PREFIX.1 … zusammen, gekürzt auf PREFIX.info Zeichen (ioBroker reassembleChunks). */
    private static function stueckeZusammensetzen(array $daten, string $prefix): string
    {
        $gesamt = (int)($daten[$prefix . '.info'] ?? 0);
        if ($gesamt <= 0) {
            return '';
        }
        $text = '';
        for ($i = 0; isset($daten[$prefix . '.' . $i]); $i++) {
            $text .= (string)$daten[$prefix . '.' . $i];
            if (strlen($text) >= $gesamt) {
                break;
            }
        }
        return substr($text, 0, $gesamt);
    }
}
