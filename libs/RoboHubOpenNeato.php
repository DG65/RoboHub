<?php

declare(strict_types=1);

require_once __DIR__ . '/RoboHubKartenbild.php';

// ===========================================================================
// RoboHub-Treiber für OpenNeato — freie Software auf einer ESP32-Platine im
// Neato Botvac D3–D7, lokal im Heimnetz, ohne Cloud (Neatos Cloud ist aus).
//
// Quelle: renjfk/OpenNeato (MIT, v0.15): frontend/api/openapi.yaml, die Firmware
// (neato_serial.cpp: Befehle; neato_commands.cpp: Fehlertexte; cleaning_history.cpp:
// Zustände und Fahrtaufzeichnung) und das Frontend (settings.tsx: Schlüssel der
// Einstellungen, history-data.ts: Aufbau der Fahrtdateien).
//
// Weg: HTTP direkt zur Platine (http://<IP>/api/…), JSON, ohne Anmeldung — OpenNeato
// hat keinen Zugangsschutz. Befehle sind POST mit Parametern in der Adresse.
//
// Schwaches WLAN ist hier der Normalfall (winzige Antenne im Roboter): Lesen wird
// einmal wiederholt, Befehle nie. Kommt ein Zusatzwert nicht, entfällt er.
//
// Karte: Der Roboter liefert keinen Grundriss, OpenNeato zeichnet nur den gefahrenen
// Weg auf (alle 2 s x/y in m, Winkel in °). Daraus entsteht die überfahrene Fläche.
// Nicht gebaut: Räume (gibt es nicht), Punktreinigung, Handsteuerung, Zeitplan, Station
// auf der Karte (der Startpunkt ist nicht sicher die Station).
// ===========================================================================

class RoboHubOpenNeato extends RoboHubTreiberBasis implements RoboHubBefehlsumfang, RoboHubFirmwarePruefung
{
    protected const HTTP_ZEIT = 15;
    protected const HTTP_VERBINDEN = 5;

    /** Zusatzwerte nur so lange nachladen, bis der Abruf so viele Sekunden dauert. */
    private const ZUSATZ_BIS_S = 15;

    private const RASTER_MM = 50;
    private const ROBOTER_RADIUS_MM = 165;      // history-data.ts ROBOT_DIAMETER_M = 0.33
    private const SPRUNG_MM = 2000;             // größerer Abstand = neu geortet, keine Linie ziehen
    private const TON_ORTEN = 19;               // SOUND_ALERT

    public const SAUGSTUFEN = [0 => 'Eco', 1 => 'Standard', 2 => 'Intensive'];
    /** navMode der Platine (settings_manager.cpp). Wirkt ab der nächsten Hausreinigung, ohne Neustart. */
    private const FAHRSTILE = [0 => ['Normal', 'Normal'], 1 => ['Gentle', 'Extra careful'], 2 => ['Deep', 'Thorough'], 3 => ['Quick', 'Quick']];
    /**
     * Schalter am Roboter: Feld => [Schlüssel beim Lesen, Schlüssel beim Schreiben, Auswahl, umgekehrt].
     * stealthLed ist umgekehrt: true = Leuchten aus (settings.tsx, neato_commands.cpp).
     */
    private const SCHALTER = [
        'BehaelterVoll'   => ['binFullDetect', 'BinFullDetect', [0 => 'Keep cleaning when full', 1 => 'Do not clean when full'], false],
        'Kantenreinigung' => ['wallEnable', 'WallEnable', [0 => 'Off', 1 => 'On'], false],
        'Tastentoene'     => ['buttonClick', 'ButtonClick', [0 => 'Off', 1 => 'On'], false],
        'Melodien'        => ['melodies', 'Melodies', [0 => 'Off', 1 => 'On'], false],
        'Warntoene'       => ['warnings', 'Warnings', [0 => 'Off', 1 => 'On'], false],
        'StandbyLeds'     => ['stealthLed', 'StealthLED', [0 => 'Off', 1 => 'On'], true],
    ];

    // =================================================================
    // Koppeln
    // =================================================================

    public function koppeln(string $adresse, array $buendel): array
    {
        $host = RoboHubValetudo::host($adresse);
        $platine = $this->hole($host, '/api/firmware/version');
        if ((string)($platine['name'] ?? '') !== 'OpenNeato') {
            throw new RoboHubFehler(RoboHubText::t('The device at %s answers, but not like OpenNeato.', $host));
        }
        $roboter = $this->hole($host, '/api/version');
        // „GPC15419,0123456789ab,P" → eine Kennung ohne Sonderzeichen.
        $id = trim((string)preg_replace('/[^A-Za-z0-9]+/', '-', (string)($roboter['serialNumber'] ?? '')), '-');
        if ($id === '') {
            throw new RoboHubFehler(RoboHubText::t('The OpenNeato board answers, but the robot behind it does not — switched on and wired correctly?'));
        }
        $buendel['marke'] = 'openneato';
        $buendel['roboter'][$id] = [
            'id'       => $id,
            'host'     => $host,
            'name'     => trim((string)($platine['hostname'] ?? '')),
            'modell'   => (string)($roboter['modelName'] ?? ''),
            'software' => (string)($roboter['softwareVersion'] ?? ''),
        ];
        return $buendel;
    }

    public function koppelText(): string
    {
        return RoboHubText::t('✅ Paired. OpenNeato needs neither account nor password — RoboHub only remembers address, name and serial number.');
    }

    public function anmelden(string $konto, string $passwort, string $region): array
    {
        return $this->koppeln($konto, []);
    }

    public function erneuern(array $buendel): array
    {
        if (empty($buendel['roboter'])) {
            $e = new RoboHubFehler(RoboHubText::t('No OpenNeato robot paired yet.'));
            $e->anmeldungNoetig = true;
            throw $e;
        }
        return $buendel;
    }

    // =================================================================
    // Geräte und Zustand
    // =================================================================

    public function geraete(array $buendel): array
    {
        $liste = [];
        foreach ((array)($buendel['roboter'] ?? []) as $r) {
            $modell = self::modellName((string)$r['modell']);
            $liste[] = [
                'id'     => (string)$r['id'],
                'name'   => ((string)$r['name'] !== '' ? (string)$r['name'] : $modell) . ' (OpenNeato)',
                'modell' => 'neato.vacuum.' . (strtolower((string)preg_replace('/[^A-Za-z0-9]+/', '_', (string)$r['modell'])) ?: 'botvac'),
                'klasse' => RoboHubModell::KLASSE_SAUGER,
                'online' => true,
                'roh'    => ['host' => $r['host'], 'modell' => $r['modell']],
            ];
        }
        return $liste;
    }

    /** „BotVacD7Connected" → „Neato Botvac D7 Connected". */
    public static function modellName(string $modell): string
    {
        return preg_match('/^BotVacD(\d)(.*)$/i', $modell, $m) ? trim('Neato Botvac D' . $m[1] . ' ' . $m[2]) : trim('Neato ' . $modell);
    }

    private function roboter(array $buendel, array $geraet): array
    {
        $r = $buendel['roboter'][(string)$geraet['id']] ?? null;
        if (!is_array($r)) {
            throw new RoboHubFehler(RoboHubText::t('This OpenNeato robot is not (or no longer) paired in the account.'));
        }
        return $r;
    }

    public function zustand(array $buendel, array $geraet): array
    {
        $r = $this->roboter($buendel, $geraet);
        $beginn = microtime(true);
        $p = ['software' => (string)($r['software'] ?? '')];
        // Pflicht: ohne diese vier gilt der Abruf als verpasst. Die Einstellungen gehören dazu, weil eine Antwort ohne
        // Auswahlliste die Bedienung von Saugstufe/Behälter bis zum nächsten Abruf abschalten würde.
        foreach (['zustand' => 'state', 'lader' => 'charger', 'fehler' => 'error', 'einstellungen' => 'user-settings'] as $teil => $pfad) {
            $p[$teil] = $this->hole((string)$r['host'], '/api/' . $pfad);
        }
        // Zusatzwerte: beim ersten Aussetzer aufhören, statt den Abruf bei schlechtem WLAN in die Länge zu ziehen.
        foreach (['fahrstil' => 'settings', 'akku' => 'analog', 'laufzeit' => 'warranty', 'platine' => 'system', 'firmware' => 'firmware/version', 'verlauf' => 'history'] as $teil => $pfad) {
            if (microtime(true) - $beginn > self::ZUSATZ_BIS_S) {
                break;
            }
            try {
                $p[$teil] = $this->hole((string)$r['host'], '/api/' . $pfad, 1);
                if ($teil === 'fahrstil') {
                    $p[$teil] = $p[$teil]['navMode'] ?? null;       // der Rest (u. a. ntfy-Thema) gehört nicht in Diagnose und Meldungen
                }
            } catch (RoboHubFehler $e) {
                $this->dbg('Zusatzwerte', $pfad . ': ' . $e->getMessage());
                if ($e->geraetOffline) {
                    break;
                }
            }
        }
        if (isset($p['verlauf'])) {
            $p['verlauf'] = self::letzteReinigung($p['verlauf']);   // nur die letzte Reinigung, nicht die ganze Liste
        }
        $daten = $this->normalisiere((string)($geraet['modell'] ?? ''), $p);
        $daten['online'] = true;
        $daten['bloecke'] = ['ok' => [0], 'fehl' => []];
        $daten['roh'] = ['modell' => $geraet['modell'] ?? null, 'properties' => $p];
        return $daten;
    }

    public function normalisiere(string $modell, array $p): array
    {
        $w = [];
        $optionen = [];
        $ui = (string)($p['zustand']['uiState'] ?? '');
        $lader = (array)($p['lader'] ?? []);
        $fehler = (array)($p['fehler'] ?? []);

        $prozent = $lader['fuelPercent'] ?? null;
        if (is_numeric($prozent) && $prozent >= 0) {        // −1 = unbekannt
            $w['Akku'] = (int)min(100, round((float)$prozent));
        }
        $laedt = (bool)($lader['chargingActive'] ?? false);
        $inStation = (bool)($lader['extPwrPresent'] ?? false);
        $w['Laedt'] = $laedt;

        $meldung = (string)($fehler['displayMessage'] ?? '');
        if ($meldung === '' && !empty($fehler['hasError'])) {
            $meldung = RoboHubText::t('Error %s', (int)($fehler['errorCode'] ?? 0));
        }
        $istFehler = !empty($fehler['hasError']) && (string)($fehler['kind'] ?? '') !== 'warning';
        $w['Fehler'] = $istFehler ? (string)RoboHubText::wert($meldung) : RoboHubText::t('no error');
        // Hinweise (Codes 201–242, z. B. „Filter wechseln") sind kein Fehler.
        $w['Meldung'] = !empty($fehler['hasError']) && !$istFehler ? (string)RoboHubText::wert($meldung) : '';
        $w['Zustand'] = self::zustandAus($ui, $istFehler, $laedt, $inStation);
        $w['ZustandRoh'] = (string)preg_replace('/^UIMGR_STATE_/', '', $ui) . ' / ' . (string)($p['zustand']['robotState'] ?? '');

        $e = (array)($p['einstellungen'] ?? []);
        if (isset($e['ecoMode'], $e['intenseClean'])) {
            $optionen['Saugstufe'] = self::SAUGSTUFEN;
            $w['Saugstufe'] = $e['intenseClean'] ? 2 : ($e['ecoMode'] ? 0 : 1);
        }
        foreach (self::SCHALTER as $feld => [$lesen, , $auswahl, $umgekehrt]) {
            if (isset($e[$lesen])) {
                $optionen[$feld] = $auswahl;
                $w[$feld] = (bool)$e[$lesen] !== $umgekehrt ? 1 : 0;
            }
        }
        // Auswahl immer mitgeben: Fehlt der Zusatzwert in einem Abruf, bliebe die vorhandene Variable sonst unbedienbar.
        $optionen['Fahrstil'] = array_column(self::FAHRSTILE, 1);
        $stil = array_search($p['fahrstil'] ?? null, array_column(self::FAHRSTILE, 0), true);
        if ($stil !== false) {
            $w['Fahrstil'] = (int)$stil;
        }

        $spannung = $p['akku']['batteryVoltageV'] ?? $lader['vBattV'] ?? null;
        if (is_numeric($spannung) && $spannung > 0) {
            $w['AkkuSpannung'] = round((float)$spannung, 2);
        }
        if (is_numeric($p['akku']['batteryTemperatureC'] ?? null)) {
            $w['AkkuTemperatur'] = round((float)$p['akku']['batteryTemperatureC'], 1);
        }
        if (is_numeric($p['laufzeit']['cumulativeBatteryCycles'] ?? null)) {
            $w['Ladezyklen'] = (int)$p['laufzeit']['cumulativeBatteryCycles'];
        }
        if (is_numeric($p['laufzeit']['cumulativeCleaningTimeSeconds'] ?? null)) {
            $w['GesamtDauer'] = (int)round($p['laufzeit']['cumulativeCleaningTimeSeconds'] / 3600);
        }
        if (is_numeric($p['platine']['rssi'] ?? null) && $p['platine']['rssi'] < 0) {
            $w['WlanSignal'] = (int)$p['platine']['rssi'];
        }
        if ((string)($p['firmware']['version'] ?? '') !== '') {
            $w['Firmware'] = 'OpenNeato ' . $p['firmware']['version'] . ((string)($p['software'] ?? '') !== '' ? ' / Neato ' . $p['software'] : '');
        }
        // Fläche und Dauer: letzte abgeschlossene Reinigung — während der Fahrt kennt OpenNeato noch keine Fläche.
        $letzte = (array)($p['verlauf']['summary'] ?? []);
        if (is_numeric($letzte['areaCovered'] ?? null) && is_numeric($letzte['duration'] ?? null)) {
            $w['Flaeche'] = (int)round((float)$letzte['areaCovered']);
            $w['Dauer'] = (int)round($letzte['duration'] / 60);
        }
        return ['werte' => $w, 'optionen' => $optionen, 'schreibbar' => []];
    }

    /** uiState (cleaning_history.cpp, dashboard.tsx) + Ladegerät → RoboHubModell::ZUSTAND_*. */
    private static function zustandAus(string $ui, bool $fehler, bool $laedt, bool $inStation): int
    {
        $hat = function (string $teil) use ($ui): bool {
            return strpos($ui, $teil) !== false;
        };
        if ($hat('CLEANINGRUNNING') || $hat('MANUALCLEANING')) {
            return RoboHubModell::ZUSTAND_REINIGT;
        }
        if ($fehler) {
            return RoboHubModell::ZUSTAND_FEHLER;
        }
        if ($hat('CLEANINGPAUSED')) {
            return RoboHubModell::ZUSTAND_PAUSIERT;
        }
        if ($hat('DOCKING')) {
            return RoboHubModell::ZUSTAND_ZURUECK;
        }
        if ($laedt || $hat('CLEANINGSUSPENDED')) {          // SUSPENDED = lädt zwischendurch und reinigt dann weiter
            return RoboHubModell::ZUSTAND_LAEDT;
        }
        if ($inStation) {
            return RoboHubModell::ZUSTAND_GELADEN;
        }
        return $hat('_IDLE') || $hat('_STANDBY') ? RoboHubModell::ZUSTAND_BEREIT : RoboHubModell::ZUSTAND_UNBEKANNT;
    }

    // =================================================================
    // Karte (überfahrene Fläche aus der Fahrtaufzeichnung)
    // =================================================================

    /** Jüngste abgeschlossene Reinigung (Haus/Punkt) — Fahrten von Hand zählen nicht. */
    public static function letzteReinigung(array $verlauf): ?array
    {
        return self::juengste($verlauf, function (array $f): bool {
            return is_array($f['summary'] ?? null) && in_array(strtolower((string)($f['session']['mode'] ?? '')), ['house', 'spot'], true);
        });
    }

    private static function juengste(array $verlauf, callable $passt): ?array
    {
        $beste = null;
        foreach ($verlauf as $f) {
            if (is_array($f) && $passt($f) && ($beste === null || (int)($f['session']['time'] ?? 0) > (int)($beste['session']['time'] ?? 0))) {
                $beste = $f;
            }
        }
        return $beste;
    }

    public function karte(array $buendel, array $geraet): array
    {
        // Der Weg gehört immer dazu: Er steht in der Aufzeichnung, auch lange nach der Fahrt.
        return $this->fahrtKarte($this->roboter($buendel, $geraet));
    }

    public function liveKarte(array $buendel, array $geraet): array
    {
        return $this->fahrtKarte($this->roboter($buendel, $geraet));
    }

    private function fahrtKarte(array $r): array
    {
        $leer = ['raeume' => [], 'bild' => '', 'marken' => [], 'station' => null];
        $verlauf = $this->hole((string)$r['host'], '/api/history');
        $fahrt = self::juengste($verlauf, function (array $f): bool { return !empty($f['recording']); })
            ?? self::juengste($verlauf, function (array $f): bool { return is_array($f['session'] ?? null); });
        $datei = (string)($fahrt['name'] ?? '');
        if (preg_match('/^[A-Za-z0-9._-]+$/', $datei) !== 1) {
            return $leer;
        }
        $roh = self::kartenRoh($this->lies((string)$r['host'], '/api/history/' . $datei, 2));
        if ($roh === null) {
            return $leer;
        }
        $bild = RoboHubKartenbild::sauger($roh, [], true);
        unset($bild['kodierung']);
        $this->dbg('Karte', $datei . ': ' . $roh['breite'] . '×' . $roh['hoehe'] . ' Punkte.');
        return ['raeume' => []] + $bild;
    }

    /**
     * Fahrtdatei (eine JSON-Zeile je Punkt: x/y in m, t in °) → Rohkarte für RoboHubKartenbild::sauger().
     * Unlesbare Zeilen (OpenNeato selbst rechnet mit einzelnen kaputten Zeichen) werden übergangen.
     */
    public static function kartenRoh(string $text): ?array
    {
        $stuecke = [];
        $zuletzt = null;
        foreach (preg_split('/\r?\n/', $text) as $zeile) {
            $j = json_decode($zeile, true);
            if (!is_array($j) || isset($j['type']) || !is_numeric($j['x'] ?? null) || !is_numeric($j['y'] ?? null)) {
                continue;
            }
            $x = (int)round($j['x'] * 1000);
            $y = (int)round($j['y'] * 1000);
            if (abs($x) > 100000 || abs($y) > 100000) {
                continue;
            }
            if ($zuletzt === null || hypot($x - $zuletzt[0], $y - $zuletzt[1]) > self::SPRUNG_MM) {
                $stuecke[] = [];
            }
            if ($zuletzt === null || $x !== $zuletzt[0] || $y !== $zuletzt[1]) {
                $stuecke[count($stuecke) - 1][] = [$x, $y];
            }
            $zuletzt = [$x, $y, (((int)round((float)($j['t'] ?? 0)) % 360) + 360) % 360];
        }
        if ($zuletzt === null) {
            return null;
        }
        $xs = array_merge(...array_map(function ($s) { return array_column($s, 0); }, $stuecke));
        $ys = array_merge(...array_map(function ($s) { return array_column($s, 1); }, $stuecke));
        $g = self::RASTER_MM;
        $rad = (int)ceil(self::ROBOTER_RADIUS_MM / $g);
        $minX = (int)floor(min($xs) / $g) - $rad;
        $minY = (int)floor(min($ys) / $g) - $rad;
        $b = (int)ceil(max($xs) / $g) + $rad - $minX + 1;
        $h = (int)ceil(max($ys) / $g) + $rad - $minY + 1;
        if ($b * $h > 4000000) {
            return null;
        }
        $stempel = [];
        for ($dy = -$rad; $dy <= $rad; $dy++) {
            for ($dx = -$rad; $dx <= $rad; $dx++) {
                if (hypot($dx, $dy) * $g <= self::ROBOTER_RADIUS_MM) {
                    $stempel[] = [$dx, $dy];
                }
            }
        }
        $pixel = str_repeat("\0", $b * $h);
        $boden = chr(62 << 2);
        $gesehen = [];
        foreach ($stuecke as $s) {
            foreach ($s as $i => [$x, $y]) {
                // Zwischen zwei Punkten (2 s, bis 0,6 m) die Fläche schließen.
                [$x0, $y0] = $i > 0 ? $s[$i - 1] : [$x, $y];
                $schritte = max(1, (int)ceil(hypot($x - $x0, $y - $y0) / $g));
                for ($n = 1; $n <= $schritte; $n++) {
                    $cx = (int)round(($x0 + ($x - $x0) * $n / $schritte) / $g) - $minX;
                    $cy = (int)round(($y0 + ($y - $y0) * $n / $schritte) / $g) - $minY;
                    if (isset($gesehen[$cy * $b + $cx])) {
                        continue;
                    }
                    $gesehen[$cy * $b + $cx] = true;
                    foreach ($stempel as [$dx, $dy]) {
                        $pixel[($cy + $dy) * $b + $cx + $dx] = $boden;
                    }
                }
            }
        }
        return ['breite' => $b, 'hoehe' => $h, 'pixel' => $pixel, 'json' => ['fsm' => 1], 'raster' => $g,
            'links' => $minX * $g, 'oben' => $minY * $g, 'station' => null, 'roboter' => $zuletzt,
            'weg' => array_values(array_filter($stuecke, function ($s) { return count($s) > 1; }))];
    }

    // =================================================================
    // Befehle
    // =================================================================

    public function befehl(array $buendel, array $geraet, string $befehl, array $parameter): string
    {
        $host = (string)$this->roboter($buendel, $geraet)['host'];
        if ($befehl === 'start') {
            // Erst den Zustand lesen: OpenNeato setzt eine pausierte Reinigung nur fort, wenn es den Zustand schon kennt
            // (stateCache) — sonst begänne es von vorn. Läuft die Reinigung schon, nichts senden.
            $ui = (string)($this->hole($host, '/api/state')['uiState'] ?? '');
            if (strpos($ui, 'CLEANINGRUNNING') !== false) {
                return RoboHubText::t('ℹ️ The robot is already cleaning.');
            }
            $this->sende($host, '/api/clean', ['action' => 'house']);
            return RoboHubText::t('Command "%s" sent.', RoboHubText::wert('Start'));
        }
        $grund = ['stopp' => ['stop', 'Stop'], 'pause' => ['pause', 'Pause'], 'station' => ['dock', 'Return to base']];
        if (isset($grund[$befehl])) {
            $this->sende($host, '/api/clean', ['action' => $grund[$befehl][0]]);
            return RoboHubText::t('Command "%s" sent.', RoboHubText::wert($grund[$befehl][1]));
        }
        if ($befehl === 'orten') {
            $this->sende($host, '/api/sound', ['id' => self::TON_ORTEN]);
            return RoboHubText::t('Command "%s" sent.', RoboHubText::wert('Locate'));
        }
        if ($befehl === 'firmware') {
            return $this->firmwareAufspielen($host, !empty($parameter['erneut']));
        }
        if ($befehl === 'setze') {
            $feld = (string)($parameter['feld'] ?? '');
            $wert = (int)($parameter['wert'] ?? -1);
            $auswahl = ['Saugstufe' => self::SAUGSTUFEN, 'Fahrstil' => array_column(self::FAHRSTILE, 1)][$feld] ?? self::SCHALTER[$feld][2] ?? null;
            if ($auswahl === null) {
                throw new RoboHubFehler(RoboHubText::t('This setting cannot be changed on OpenNeato: %s', $feld));
            }
            if (!isset($auswahl[$wert])) {
                throw new RoboHubFehler(RoboHubText::t('Invalid value for %s: %s', RoboHubText::wert(RoboHubModell::FELDER[$feld][0]), $wert));
            }
            if ($feld === 'Fahrstil') {
                // Teiländerung: Die Platine schreibt nur die mitgeschickten Felder.
                $this->sende($host, '/api/settings', [], 'PUT', (string)json_encode(['navMode' => self::FAHRSTILE[$wert][0]]));
            } elseif (isset(self::SCHALTER[$feld])) {
                [, $schluessel, , $umgekehrt] = self::SCHALTER[$feld];
                $this->sende($host, '/api/user-settings', ['key' => $schluessel, 'value' => ($wert === 1) !== $umgekehrt ? 'ON' : 'OFF']);
            } else {
                // Zwei Schalter am Roboter: erst den nicht gewünschten aus, dann den gewünschten an.
                $soll = ['EcoMode' => $wert === 0, 'IntenseClean' => $wert === 2];
                asort($soll);
                foreach ($soll as $schalter => $an) {
                    $this->sende($host, '/api/user-settings', ['key' => $schalter, 'value' => $an ? 'ON' : 'OFF']);
                }
            }
            return RoboHubText::t('Setting sent.');
        }
        throw new RoboHubFehler(RoboHubText::t('RoboHub does not know this command for OpenNeato (yet): %s', $befehl));
    }

    public function befehlsumfang(array $buendel, array $geraet): array
    {
        return RoboHubModell::BEFEHLE_GRUND;
    }

    public function zuruecksetzen(array $buendel, array $geraet, string $teil): string
    {
        throw new RoboHubFehler(RoboHubText::t('OpenNeato does not report any wear counters — nothing to reset.'));
    }

    // =================================================================
    // Firmware der Platine: neueste Veröffentlichung auf GitHub
    // =================================================================

    private const VEROEFFENTLICHUNG = 'https://api.github.com/repos/renjfk/OpenNeato/releases/latest';

    /** „latest" enthält keine Vorabversionen. OpenNeato prüft selbst nur im Browser, solange seine Seite offen ist (update.ts). */
    public function neuesteFirmware(): string
    {
        [$status, $text] = $this->http('GET', self::VEROEFFENTLICHUNG, ['Accept: application/vnd.github+json', 'User-Agent: RoboHub'], null);
        $this->dbg('HTTP', 'OpenNeato-Veröffentlichung → ' . $status);
        $version = $status === 200 ? self::versionKern((string)(json_decode($text, true)['tag_name'] ?? '')) : '';
        if ($version === '') {
            throw new RoboHubFehler(RoboHubText::t('OpenNeato version on GitHub cannot be read (HTTP %s).', $status));
        }
        return $version;
    }

    public function firmwareHinweis(array $daten, string $neueste): ?string
    {
        $jetzt = self::versionKern((string)($daten['roh']['properties']['firmware']['version'] ?? ''));
        if ($jetzt === '' || $jetzt === '0.0' || $neueste === '') {     // 0.0 = selbst gebaut
            return null;
        }
        return version_compare($neueste, $jetzt, '>') ? RoboHubText::t('OpenNeato %s available', $neueste) : RoboHubText::t('up to date');
    }

    private const DATEIEN = 'https://github.com/renjfk/OpenNeato/releases/download/';
    /** Chip laut Platine => [Chip-Nummer im Kopf der Firmware (Byte 12), Datei]. */
    private const CHIPS = [
        'ESP32'    => [0, 'openneato-esp32-firmware.bin'],
        'ESP32-C3' => [5, 'openneato-esp32-c3-firmware.bin'],
        'ESP32-S3' => [9, 'openneato-esp32-s3-firmware.bin'],
    ];
    /** Seeed XIAO meldet auch „ESP32-C3", hat aber andere Anschlüsse voreingestellt (config.h: TX 21, RX 20). */
    private const XIAO = ['openneato-seeed-xiao-esp32c3-firmware.bin', 21, 20];

    /**
     * Neueste Veröffentlichung laden, prüfen (SHA-256 aus checksums.txt, Chip) und wie die OpenNeato-Seite hochladen.
     * Die Platine hat zwei Speicherplätze und schaltet erst nach geprüfter MD5 um: Ein Abbruch lässt die alte Version stehen.
     */
    private function firmwareAufspielen(string $host, bool $erneut): string
    {
        $platine = $this->hole($host, '/api/firmware/version');
        $alt = self::versionKern((string)($platine['version'] ?? ''));
        $neu = $this->neuesteFirmware();
        if (!$erneut && ($alt === '' || version_compare($neu, $alt, '<='))) {
            return RoboHubText::t('ℹ️ OpenNeato %s is already up to date.', $alt !== '' ? $alt : '?');
        }
        $ui = (string)($this->hole($host, '/api/state')['uiState'] ?? '');
        $lader = $this->hole($host, '/api/charger');
        if (empty($lader['extPwrPresent']) || preg_match('/_(IDLE|STANDBY)$/', $ui) !== 1) {
            throw new RoboHubFehler(RoboHubText::t('Firmware update only while the robot stands idle in its dock.'));
        }
        [$chipNr, $datei] = self::CHIPS[(string)($platine['chip'] ?? '')] ?? [null, ''];
        if ($chipNr === null) {
            throw new RoboHubFehler(RoboHubText::t('No OpenNeato firmware known for this board (%s).', (string)($platine['chip'] ?? '?')));
        }
        $e = $this->hole($host, '/api/settings');
        if ($chipNr === 5 && [(int)($e['uartTxPin'] ?? 0), (int)($e['uartRxPin'] ?? 0)] === [self::XIAO[1], self::XIAO[2]]) {
            $datei = self::XIAO[0];
        }
        $summen = $this->ladeDatei(self::DATEIEN . 'v' . $neu . '/checksums.txt');
        $soll = preg_match('/^([0-9a-f]{64})\s+' . preg_quote($datei, '/') . '\s*$/mi', $summen, $m) ? strtolower($m[1]) : '';
        $bin = $this->ladeDatei(self::DATEIEN . 'v' . $neu . '/' . $datei);
        // 0xE9 = Kopf jeder ESP-Firmware.
        if ($soll === '' || !hash_equals($soll, hash('sha256', $bin)) || strlen($bin) < 100000 || $bin[0] !== "\xE9" || ord($bin[12]) !== $chipNr) {
            throw new RoboHubFehler(RoboHubText::t('The downloaded OpenNeato firmware failed the check — nothing was installed.'));
        }
        $this->dbg('Firmware', $datei . ' ' . strlen($bin) . ' Bytes geprüft, wird hochgeladen.');
        [$status, $text] = $this->ladeHoch('http://' . $host . '/api/firmware/update?hash=' . md5($bin), $datei, $bin);
        $this->dbg('Firmware', 'Hochladen → ' . $status . ' ' . substr($text, 0, 200));
        if ($status >= 400) {
            $this->pruefe($status, $text, $host);
        }
        // Auch ohne Antwort (schwaches WLAN) nachsehen: Entscheidend ist, welche Version nach dem Neustart läuft.
        for ($i = 0; $i < 12; $i++) {
            $this->warte(5);
            [$s, $t] = $this->http('GET', 'http://' . $host . '/api/firmware/version', ['Accept: application/json'], null);
            $jetzt = $s === 200 ? self::versionKern((string)(json_decode($t, true)['version'] ?? '')) : '';
            if ($jetzt === $neu && ($status === 200 || $alt !== $neu)) {
                return RoboHubText::t('✅ OpenNeato %s is installed and running.', $neu);
            }
            if ($jetzt !== '' && $status !== 200) {
                break;
            }
        }
        throw new RoboHubFehler($jetzt !== ''
            ? RoboHubText::t('The upload did not get through (Wi-Fi?) — OpenNeato %s is still running. Please try again.', $jetzt)
            : RoboHubText::t('OpenNeato does not answer after the update yet. Please check its page in the browser in a few minutes.'));
    }

    /** Datei von GitHub; folgt der Weiterleitung auf GitHubs Dateiserver, nur über HTTPS. */
    protected function ladeDatei(string $url): string
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 5,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_USERAGENT => 'RoboHub',
            CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_TIMEOUT => 90]);
        $inhalt = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        if ($inhalt === false || $status !== 200) {
            throw new RoboHubFehler(RoboHubText::t('Download from GitHub failed (HTTP %s) — nothing was installed.', $status));
        }
        return (string)$inhalt;
    }

    /** Wie das Dateifeld der OpenNeato-Seite (multipart). Ohne „Expect", das der kleine Webserver nicht beantwortet. */
    protected function ladeHoch(string $url, string $name, string $inhalt): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_HTTPHEADER => ['Expect:'],
            CURLOPT_POSTFIELDS => ['file' => new CURLStringFile($inhalt, $name, 'application/octet-stream')],
            CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_TIMEOUT => 240]);
        $text = curl_exec($ch);
        return $text === false ? [0, curl_error($ch)] : [(int)curl_getinfo($ch, CURLINFO_HTTP_CODE), (string)$text];
    }

    protected function warte(int $sekunden): void
    {
        sleep($sekunden);
    }

    /** „v0.15-pr220.10c2046" → „0.15" (wie update.ts). */
    private static function versionKern(string $version): string
    {
        return preg_match('/^v?(\d+(?:\.\d+)+)(?:-.*)?$/', trim($version), $m) ? $m[1] : '';
    }

    // =================================================================
    // HTTP
    // =================================================================

    /** GET → JSON-Array. */
    private function hole(string $host, string $pfad, int $versuche = 2): array
    {
        $j = json_decode($this->lies($host, $pfad, $versuche), true);
        if (!is_array($j)) {
            throw new RoboHubFehler(RoboHubText::t('OpenNeato sent an unreadable answer (%s).', $pfad));
        }
        return $j;
    }

    private function lies(string $host, string $pfad, int $versuche): string
    {
        do {
            [$status, $text] = $this->http('GET', 'http://' . $host . $pfad, ['Accept: application/json'], null);
            $this->dbg('HTTP', $pfad . ' → ' . $status);
        } while (($status === 0 || $status === 504) && --$versuche > 0);
        $this->pruefe($status, $text, $host);
        return $text;
    }

    /** Befehl: genau ein Versuch — nach einem Zeitablauf ist offen, ob er ankam. */
    private function sende(string $host, string $pfad, array $parameter, string $methode = 'POST', string $inhalt = ''): void
    {
        $adresse = $pfad . ($parameter !== [] ? '?' . http_build_query($parameter) : '');
        $kopf = array_merge(['Accept: application/json'], $inhalt !== '' ? ['Content-Type: application/json'] : []);
        [$status, $text] = $this->http($methode, 'http://' . $host . $adresse, $kopf, $inhalt);
        $this->dbg('HTTP', $methode . ' ' . $adresse . ' ' . $inhalt . ' → ' . $status);
        $this->pruefe($status, $text, $host);
    }

    private function pruefe(int $status, string $text, string $host): void
    {
        if ($status === 0) {
            throw RoboHubFehler::offline(RoboHubText::t('OpenNeato robot at %s not reachable: %s', $host, $text));
        }
        if ($status === 504) {
            throw RoboHubFehler::offline(RoboHubText::t('The OpenNeato board answers, but the robot behind it does not — switched on and wired correctly?'));
        }
        if ($status >= 400) {
            $grund = (string)(json_decode($text, true)['error'] ?? trim(strip_tags($text)));
            throw new RoboHubFehler(RoboHubText::t('OpenNeato rejects the request (HTTP %s): %s', $status, mb_substr($grund, 0, 120)));
        }
    }
}
