<?php
/**
 * OpenNeato-Teil des Prüfstands (von test-robohub.php eingebunden).
 * Antwortformen nach OpenNeato v0.15 (renjfk/OpenNeato, MIT) und einem echten Botvac D7 (22.12.2026), Seriennummer erfunden.
 */

declare(strict_types=1);

/** Nachgebaute OpenNeato-Platine im Speicher: ersetzt nur http(). */
class FakeOpenNeato extends RoboHubOpenNeato
{
    public static $anfragen = [];       // [methode, pfad mit Parametern, inhalt]
    public static $antworten = [];      // Pfad => Array (JSON) oder Text
    public static $status = [];         // Pfad => Liste der nächsten Statuswerte (0 = keine Verbindung)

    protected function http(string $methode, string $url, array $headers, ?string $body): array
    {
        $pfad = (string)parse_url($url, PHP_URL_PATH);
        $frage = (string)parse_url($url, PHP_URL_QUERY);
        self::$anfragen[] = [$methode, $pfad . ($frage !== '' ? '?' . $frage : ''), $body];
        $status = isset(self::$status[$pfad]) && self::$status[$pfad] !== [] ? array_shift(self::$status[$pfad]) : 200;
        if ($status !== 200) {
            return [$status, $status === 0 ? 'Operation timed out' : '{"error":"robot busy"}'];
        }
        if ($methode === 'POST' || $methode === 'PUT') {
            return [200, '{"ok":true}'];
        }
        if (!array_key_exists($pfad, self::$antworten)) {
            return [404, 'Not found'];
        }
        $a = self::$antworten[$pfad];
        return [200, is_string($a) ? $a : (string)json_encode($a)];
    }

    public static $dateien = [];        // Dateiname => Inhalt auf „GitHub"
    public static $hoch = [];           // [Adresse, Name, Inhalt]
    public static $hochStatus = 200;
    public static $hochVersion = null;  // Version nach dem Hochladen

    protected function ladeDatei(string $url): string
    {
        self::$anfragen[] = ['LADEN', $url, null];
        return self::$dateien[basename($url)] ?? '';
    }

    protected function ladeHoch(string $url, string $name, string $inhalt): array
    {
        self::$hoch[] = [$url, $name, $inhalt];
        if (self::$hochVersion !== null) {
            self::$antworten['/api/firmware/version']['version'] = self::$hochVersion;
        }
        return [self::$hochStatus, self::$hochStatus === 200 ? 'OK' : '{"error":"MD5 mismatch"}'];
    }

    protected function warte(int $sekunden): void {}

    /** Gesendete Befehle (POST) seit dem letzten Leeren. */
    public static function befehle(): array
    {
        return array_values(array_map(function ($a) { return $a[0] === 'PUT' ? 'PUT ' . $a[1] . ' ' . $a[2] : $a[1]; }, array_filter(self::$anfragen, function ($a) { return $a[0] !== 'GET'; })));
    }

    public static function gelesen(string $pfad): int
    {
        return count(array_filter(self::$anfragen, function ($a) use ($pfad) { return $a[0] === 'GET' && $a[1] === $pfad; }));
    }
}

function openneatoAntworten(): array
{
    return [
        '/api/firmware/version' => ['name' => 'OpenNeato', 'version' => '0.15', 'chip' => 'ESP32-C3', 'model' => 'BotVacD7Connected', 'hostname' => 'Testneato', 'supported' => true, 'identifying' => false],
        '/api/version' => ['modelName' => 'BotVacD7Connected', 'serialNumber' => 'GPC00000,0123456789ab,P', 'softwareVersion' => '4.5.3.189.0', 'ldsVersion' => 'V2.7.4', 'ldsSerial' => 'X', 'mainBoardVersion' => '5'],
        '/api/state' => ['uiState' => 'UIMGR_STATE_IDLE', 'robotState' => 'ST_C_Standby'],
        '/api/error' => ['hasError' => false, 'kind' => '', 'errorCode' => 200, 'errorMessage' => '', 'displayMessage' => ''],
        '/api/charger' => ['fuelPercent' => 83, 'chargingActive' => true, 'chargingEnabled' => true, 'extPwrPresent' => true, 'vBattV' => 16.77, 'vExtV' => 18.73],
        '/api/user-settings' => ['buttonClick' => true, 'melodies' => false, 'warnings' => true, 'ecoMode' => false, 'intenseClean' => false, 'binFullDetect' => true,
            'wallEnable' => true, 'wifi' => true, 'stealthLed' => false, 'filterChange' => 43200],
        '/api/settings' => ['hostname' => 'Testneato', 'navMode' => 'Deep', 'ntfyTopic' => 'geheimes-thema', 'vacuumSpeed' => 80],
        '/api/analog' => ['batteryVoltageV' => 16.776, 'batteryCurrentMA' => 89, 'batteryTemperatureC' => 26.4, 'externalVoltageV' => 18.8],
        '/api/warranty' => ['cumulativeCleaningTimeSeconds' => 2061738, 'cumulativeBatteryCycles' => 22, 'validationCode' => 'x'],
        '/api/system' => ['rssi' => -84, 'uptime' => 1542726, 'time' => 1797980737],
        '/api/history' => [
            ['name' => '1797900000.jsonl.hs', 'recording' => false, 'session' => ['type' => 'session', 'mode' => 'house', 'time' => 1797900000, 'battery' => 100],
                'summary' => ['type' => 'summary', 'time' => 1797902700, 'duration' => 2700, 'mode' => 'house', 'areaCovered' => 41.6]],
            ['name' => '1797978839.jsonl.hs', 'recording' => false, 'session' => ['type' => 'session', 'mode' => 'manual', 'time' => 1797978839, 'battery' => 100],
                'summary' => ['type' => 'summary', 'time' => 1797978987, 'duration' => 148, 'mode' => 'manual', 'areaCovered' => 1.5]],
        ],
        '/api/history/1797900000.jsonl.hs' => openneatoFahrt(),
        '/api/history/1797978839.jsonl.hs' => openneatoFahrt(),
    ];
}

/** 1 m nach rechts, dann 0,5 m nach oben, Blick nach oben; eine kaputte Zeile dazwischen. */
function openneatoFahrt(): string
{
    return '{"type":"session","mode":"house","time":1797900000,"battery":100}' . "\n"
        . '{"x":0.000,"y":0.000,"t":0.2,"ts":408.4}' . "\n" . '{"x":0.500,"y":0.000,"t":0.0,"ts":410.4}' . "\n"
        . '{"x":0:700,"y":0.000,"t":0.0,"ts":411.4}' . "\n"
        . '{"x":1.000,"y":0.000,"t":0.0,"ts":412.4}' . "\n" . '{"x":1.000,"y":0.500,"t":90.0,"ts":414.4}' . "\n"
        . '{"type":"summary","duration":148}' . "\n";
}

// ===========================================================================
abschnitt('OpenNeato: Karte');
$ok = RoboHubOpenNeato::kartenRoh(openneatoFahrt());
$okPunkt = function (int $x, int $y) use ($ok): bool {
    $cx = intdiv($x - $ok['links'], $ok['raster']);
    $cy = intdiv($y - $ok['oben'], $ok['raster']);
    return $cx >= 0 && $cx < $ok['breite'] && $cy >= 0 && $cy < $ok['hoehe'] && $ok['pixel'][$cy * $ok['breite'] + $cx] !== "\0";
};
check('Fahrt: ein Wegstück mit 4 Punkten in mm, kaputte Zeile übergangen, Roboter am Ende mit Blick 90°', is_array($ok)
    && $ok['weg'] === [[[0, 0], [500, 0], [1000, 0], [1000, 500]]] && $ok['roboter'] === [1000, 500, 90], json_encode($ok === null ? null : array_diff_key($ok, ['pixel' => 1])));
check('Fläche: auch zwischen den Punkten geschlossen, in Roboterbreite, daneben leer', $okPunkt(250, 0) && $okPunkt(750, 100) && $okPunkt(1000, 250) && !$okPunkt(250, 300) && !$okPunkt(500, 500));
$okB = RoboHubKartenbild::sauger($ok, [], true);
check('Kartenbild: PNG mit Weg und Roboter (oben rechts), ohne Station', strpos($okB['bild'], 'data:image/png;base64,') === 0 && count($okB['weg']) === 1
    && $okB['roboter']['x'] > 70 && $okB['roboter']['y'] < 40 && $okB['roboter']['winkel'] === 90 && $okB['station'] === null, json_encode(array_diff_key($okB, ['bild' => 1])));
$okS = RoboHubOpenNeato::kartenRoh('{"x":0,"y":0,"t":0}' . "\n" . '{"x":0.4,"y":0,"t":0}' . "\n" . '{"x":4,"y":0,"t":0}' . "\n" . '{"x":4.4,"y":0,"t":-90}');
check('Sprung über 2 m (neu geortet): zwei Wegstücke, keine Fläche dazwischen; Winkel −90° → 270°', count($okS['weg']) === 2 && $okS['roboter'][2] === 270
    && $okS['pixel'][intdiv(0 - $okS['oben'], 50) * $okS['breite'] + intdiv(2000 - $okS['links'], 50)] === "\0");
check('leere Datei, nur Kopfzeile, Unsinnswerte → keine Karte', RoboHubOpenNeato::kartenRoh('') === null && RoboHubOpenNeato::kartenRoh('{"type":"session"}') === null
    && RoboHubOpenNeato::kartenRoh('{"x":999999,"y":0,"t":0}') === null);

// ===========================================================================
abschnitt('OpenNeato: Koppeln, Zustand, Befehle');
$fabrikOn = $GLOBALS['robohubTreiberFabrik'];
$GLOBALS['robohubTreiberFabrik'] = function (string $marke) use ($fabrikOn) {
    return $marke === 'openneato' ? new FakeOpenNeato() : $fabrikOn($marke);
};
FakeOpenNeato::$antworten = openneatoAntworten();
$onk = new RoboHubKonto(12900);
$onk->props['Hersteller'] = 'openneato';
$onk->Create();
$onk->ApplyChanges();
$onSichtbar = [];
$onSuche = function ($k) use (&$onSuche, &$onSichtbar) {
    if (!is_array($k)) {
        return;
    }
    if (isset($k['caption']) && is_string($k['caption']) && ($k['visible'] ?? true) !== false) {
        $onSichtbar[] = $k['caption'] . (isset($k['name']) ? ' [' . $k['name'] . ']' : '');
    }
    foreach ($k as $wert) {
        $onSuche($wert);
    }
};
$onSuche(json_decode(konsole($onk->GetConfigurationForm()), true));
$onText = implode("\n", $onSichtbar);
check('Formular: OpenNeato-Anleitung mit Hinweis auf fehlenden Zugangsschutz, IP-Feld, kein Passwort, keine fremde Anleitung',
    strpos($onText, 'OpenNeato läuft lokal, ohne Cloud') !== false && strpos($onText, 'keinen Zugangsschutz') !== false && strpos($onText, 'IP-Adresse des Roboters [Konto]') !== false
    && strpos($onText, '[Passwort]') === false && strpos($onText, '[ClientId]') === false && strpos($onText, 'HOME-Taste') === false
    && strpos($onText, 'Narwal läuft lokal') === false && strpos($onText, 'Valetudo läuft lokal') === false, $onText);

$onk->props['Konto'] = '192.168.1.79';
FakeOpenNeato::$status['/api/firmware/version'] = [0, 0];
$t = $onk->Anmelden();
check('nicht erreichbar: verständlicher Fehler', strpos($t, 'nicht erreichbar') !== false, $t);
FakeOpenNeato::$antworten['/api/firmware/version'] = ['name' => 'Anderes'];
$t = $onk->Anmelden();
check('anderes Gerät unter der Adresse: abgelehnt', strpos($t, 'nicht wie OpenNeato') !== false && $onk->ReadAttributeString('Buendel') === '', $t);
FakeOpenNeato::$antworten = openneatoAntworten();
FakeOpenNeato::$status['/api/version'] = [504, 504];
$t = $onk->Anmelden();
check('Platine da, Roboter antwortet nicht: Hinweis auf Verkabelung', strpos($t, 'richtig verkabelt') !== false, $t);
FakeOpenNeato::$status = ['/api/firmware/version' => [0]];
$t = $onk->Anmelden();
$ong = json_decode($onk->ReadAttributeString('Geraete'), true);
check('gekoppelt (trotz eines Aussetzers): Kennung aus der Seriennummer, Name der Platine, Modell', strpos($t, 'Gekoppelt') !== false && count($ong) === 1
    && $ong[0]['id'] === 'GPC00000-0123456789ab-P' && $ong[0]['name'] === 'Testneato (OpenNeato)' && $ong[0]['modell'] === 'neato.vacuum.botvacd7connected', $t . json_encode($ong));
check('Modellname lesbar', RoboHubOpenNeato::modellName('BotVacD7Connected') === 'Neato Botvac D7 Connected' && RoboHubOpenNeato::modellName('BotVacD5') === 'Neato Botvac D5');

$onr = new RoboHubGeraet(12950);
$onr->props = ['GeraetID' => 'GPC00000-0123456789ab-P', 'Modell' => 'neato.vacuum.botvacd7connected', 'Klasse' => 'sauger', 'Intervall' => 60];
$onr->Create();
$onr->parent = $onk;
$onr->ApplyChanges();
$onr->Aktualisieren();
$ov = function (string $ident) { return variable(12950, $ident)['value'] ?? null; };
check('in der Station, lädt 83 %, kein Fehler', $ov('Zustand') === RoboHubModell::ZUSTAND_LAEDT && $ov('Akku') === 83 && $ov('Laedt') === true && $ov('Fehler') === 'kein Fehler'
    && $ov('ZustandRoh') === 'IDLE / ST_C_Standby', json_encode([$ov('Zustand'), $ov('ZustandRoh')]));
check('Akku 16,78 V / 26,4 °C, 22 Zyklen, 573 h gesamt, WLAN −84 dBm, Firmware', $ov('AkkuSpannung') === 16.78 && $ov('AkkuTemperatur') === 26.4 && $ov('Ladezyklen') === 22
    && $ov('GesamtDauer') === 573 && $ov('WlanSignal') === -84 && $ov('Firmware') === 'OpenNeato 0.15 / Neato 4.5.3.189.0', json_encode([$ov('AkkuSpannung'), $ov('GesamtDauer'), $ov('Firmware')]));
check('letzte Reinigung 42 m² / 45 min — die jüngere Handfahrt zählt nicht', $ov('Flaeche') === 42 && $ov('Dauer') === 45, json_encode([$ov('Flaeche'), $ov('Dauer')]));
$onOpt = function (string $ident) { return array_column(json_decode((string)variable(12950, $ident)['pres']['OPTIONS'], true), 'Caption', 'Value'); };
check('Saugstufe Standard mit Auswahl Eco/Standard/Intensiv, Behälter voll = nicht reinigen, beide schaltbar', $ov('Saugstufe') === 1 && $onOpt('Saugstufe') === [0 => 'Eco', 1 => 'Standard', 2 => 'Intensiv']
    && $ov('BehaelterVoll') === 1 && variable(12950, 'Saugstufe')['action'] === true && variable(12950, 'BehaelterVoll')['action'] === true, json_encode($onOpt('Saugstufe'), JSON_UNESCAPED_UNICODE));
check('keine erfundenen Variablen (Räume, Verbrauchsteile, Station, Wasser)', variable(12950, 'Raum') === null && variable(12950, 'Filter') === null && variable(12950, 'Station') === null
    && variable(12950, 'Wassermenge') === null && variable(12950, 'Meldung') === null);

$onZ = function (string $ui, array $lader = [], array $fehler = []) use ($onr, $ov): int {
    FakeOpenNeato::$antworten = array_replace_recursive(openneatoAntworten(), ['/api/state' => ['uiState' => $ui, 'robotState' => 'x'],
        '/api/charger' => $lader + ['chargingActive' => false, 'extPwrPresent' => false], '/api/error' => $fehler]);
    $onr->Aktualisieren();
    return $ov('Zustand');
};
check('reinigt (Haus/Punkt/von Hand), pausiert, fährt zurück', $onZ('UIMGR_STATE_HOUSECLEANINGRUNNING') === RoboHubModell::ZUSTAND_REINIGT && $onZ('UIMGR_STATE_SPOTCLEANINGRUNNING') === RoboHubModell::ZUSTAND_REINIGT
    && $onZ('UIMGR_STATE_MANUALCLEANING') === RoboHubModell::ZUSTAND_REINIGT && $onZ('UIMGR_STATE_HOUSECLEANINGPAUSED') === RoboHubModell::ZUSTAND_PAUSIERT
    && $onZ('UIMGR_STATE_DOCKING') === RoboHubModell::ZUSTAND_ZURUECK);
check('lädt zwischendurch, in der Station fertig, steht frei, unbekannt', $onZ('UIMGR_STATE_HOUSECLEANINGSUSPENDED') === RoboHubModell::ZUSTAND_LAEDT
    && $onZ('UIMGR_STATE_IDLE', ['extPwrPresent' => true]) === RoboHubModell::ZUSTAND_GELADEN && $onZ('UIMGR_STATE_STANDBY') === RoboHubModell::ZUSTAND_BEREIT
    && $onZ('UIMGR_STATE_TESTMODE') === RoboHubModell::ZUSTAND_UNBEKANNT);
$onFehler = ['hasError' => true, 'kind' => 'error', 'errorCode' => 253, 'errorMessage' => 'UI_ERROR_BRUSH_STUCK', 'displayMessage' => 'Main brush is stuck'];
check('Fehler: Zustand „Fehler" mit deutschem Text', $onZ('UIMGR_STATE_HOUSECLEANINGPAUSED', [], $onFehler) === RoboHubModell::ZUSTAND_FEHLER && $ov('Fehler') === 'Hauptbürste blockiert', (string)$ov('Fehler'));
check('Hinweis (Code 201–242): kein Fehler, steht unter „Letzte Meldung"', $onZ('UIMGR_STATE_IDLE', [], ['hasError' => true, 'kind' => 'warning', 'errorCode' => 230, 'displayMessage' => 'Time to replace the filter']) === RoboHubModell::ZUSTAND_BEREIT
    && $ov('Fehler') === 'kein Fehler' && $ov('Meldung') === 'Zeit für einen neuen Filter', (string)$ov('Meldung'));
check('Fehler ohne Text: Nummer statt leer', $onZ('UIMGR_STATE_IDLE', [], ['displayMessage' => ''] + $onFehler) === RoboHubModell::ZUSTAND_FEHLER && $ov('Fehler') === 'Fehler 253', (string)$ov('Fehler'));
$onZ('UIMGR_STATE_IDLE', ['fuelPercent' => -1]);
check('Akku unbekannt (−1): alter Wert bleibt, keine −1 und keine 0', $ov('Akku') === 83);

// ---- schwaches WLAN ----
FakeOpenNeato::$antworten = openneatoAntworten();
FakeOpenNeato::$antworten['/api/charger']['fuelPercent'] = 90;
FakeOpenNeato::$status = ['/api/state' => [0], '/api/charger' => [504], '/api/analog' => [0]];
FakeOpenNeato::$anfragen = [];
$onr->Aktualisieren();
check('ein Aussetzer je Pflichtwert wird wiederholt, Zusatzwerte enden beim ersten Aussetzer', $ov('Akku') === 90 && $ov('Erreichbar') === true && FakeOpenNeato::gelesen('/api/state') === 2
    && FakeOpenNeato::gelesen('/api/analog') === 1 && FakeOpenNeato::gelesen('/api/history') === 0 && $ov('Ladezyklen') === 22 && $ov('Saugstufe') === 1);
FakeOpenNeato::$status = ['/api/warranty' => [500]];
FakeOpenNeato::$anfragen = [];
$onr->Aktualisieren();
check('ein abgelehnter Zusatzwert hält die übrigen nicht auf', FakeOpenNeato::gelesen('/api/history') === 1 && $ov('Erreichbar') === true);
FakeOpenNeato::$status = ['/api/state' => [0, 0, 0, 0]];
$onr->Aktualisieren();
$onr->Aktualisieren();
check('Platine aus: nach zwei Abrufen „nicht erreichbar", Konto bleibt gekoppelt', $ov('Erreichbar') === false && $onk->ReadAttributeString('Buendel') !== '');
FakeOpenNeato::$status = [];
$onr->Aktualisieren();

// ---- Befehle ----
$onTut = function (callable $f): array {
    FakeOpenNeato::$anfragen = [];
    $f();
    return FakeOpenNeato::befehle();
};
check('Start = POST /api/clean?action=house, vorher Zustand gelesen (sonst setzt OpenNeato eine Pause nicht fort)', $onTut(function () use ($onr) { $onr->Starten(); }) === ['/api/clean?action=house']
    && FakeOpenNeato::$anfragen[0][1] === '/api/state' && FakeOpenNeato::$anfragen[1][2] === '', json_encode(array_slice(FakeOpenNeato::$anfragen, 0, 2)));
check('Pause, Stopp, Station', $onTut(function () use ($onr) {
    $onr->RequestAction('Befehl', RoboHubModell::BEFEHL_PAUSE);
    $onr->RequestAction('Befehl', RoboHubModell::BEFEHL_STOPP);
    $onr->ZurStation();
}) === ['/api/clean?action=pause', '/api/clean?action=stop', '/api/clean?action=dock']);
check('Orten = Ton 19', $onTut(function () use ($onr) { $onr->RequestAction('Befehl', RoboHubModell::BEFEHL_ORTEN); }) === ['/api/sound?id=19']);
check('Befehlsumfang: genau die fünf Grundbefehle', array_column(json_decode((string)variable(12950, 'Befehl')['pres']['OPTIONS'], true), 'Value') === [1, 2, 3, 4, 5]);
$onZ('UIMGR_STATE_HOUSECLEANINGRUNNING');
check('Start bei laufender Reinigung: nichts gesendet, Hinweis', $onTut(function () use ($onr, &$t) { $t = $onr->Starten(); }) === [] && strpos($t, 'reinigt bereits') !== false, $t);
FakeOpenNeato::$antworten = openneatoAntworten();
check('Saugstufe Intensiv: erst Eco aus, dann Intensiv an', $onTut(function () use ($onr) { $onr->RequestAction('Saugstufe', 2); })
    === ['/api/user-settings?key=EcoMode&value=OFF', '/api/user-settings?key=IntenseClean&value=ON']);
check('Saugstufe Eco: erst Intensiv aus, dann Eco an', $onTut(function () use ($onr) { $onr->RequestAction('Saugstufe', 0); })
    === ['/api/user-settings?key=IntenseClean&value=OFF', '/api/user-settings?key=EcoMode&value=ON']);
check('Saugstufe Standard: beide aus', $onTut(function () use ($onr) { $onr->RequestAction('Saugstufe', 1); })
    === ['/api/user-settings?key=EcoMode&value=OFF', '/api/user-settings?key=IntenseClean&value=OFF']);
check('Behälter voll: weiter reinigen', $onTut(function () use ($onr) { $onr->RequestAction('BehaelterVoll', 0); }) === ['/api/user-settings?key=BinFullDetect&value=OFF']);
check('Fahrstil, Kanten, Töne und Leuchten gelesen, alle bedienbar (Leuchten umgekehrt zu stealthLed)', $ov('Fahrstil') === 2 && $ov('Kantenreinigung') === 1 && $ov('Tastentoene') === 1
    && $ov('Melodien') === 0 && $ov('Warntoene') === 1 && $ov('StandbyLeds') === 1 && $onOpt('Fahrstil') === [0 => 'Normal', 1 => 'Besonders vorsichtig', 2 => 'Gründlich', 3 => 'Schnell']
    && array_filter(['Fahrstil', 'Kantenreinigung', 'Tastentoene', 'Melodien', 'Warntoene', 'StandbyLeds'], function ($i) { return variable(12950, $i)['action'] !== true; }) === [], json_encode([$ov('Fahrstil'), $ov('Melodien'), $ov('StandbyLeds')]));
check('Fahrstil: PUT nur mit navMode', $onTut(function () use ($onr) { $onr->RequestAction('Fahrstil', 1); }) === ['PUT /api/settings {"navMode":"Gentle"}'], json_encode(FakeOpenNeato::befehle()));
check('Schalter: Kanten, Tastentöne, Melodien, Warntöne; Leuchten aus = StealthLED ON', $onTut(function () use ($onr) {
    foreach (['Kantenreinigung' => 0, 'Tastentoene' => 0, 'Melodien' => 1, 'Warntoene' => 0, 'StandbyLeds' => 0] as $i => $x) {
        $onr->RequestAction($i, $x);
    }
}) === array_map(function ($x) { return '/api/user-settings?key=' . $x; }, ['WallEnable&value=OFF', 'ButtonClick&value=OFF', 'Melodies&value=ON', 'Warnings&value=OFF', 'StealthLED&value=ON']), json_encode(FakeOpenNeato::befehle()));
$onDirekt = (new FakeOpenNeato())->zustand(json_decode($onk->ReadAttributeString('Buendel'), true), $ong[0]);
check('ntfy-Thema der Platine steht weder in den Werten noch in den Rohdaten', $onDirekt['roh']['properties']['fahrstil'] === 'Deep' && strpos((string)json_encode($onDirekt), 'geheimes-thema') === false);
FakeOpenNeato::$status = ['/api/settings' => [500]];
$onr->Aktualisieren();
check('Fahrstil einmal nicht lesbar: Wert bleibt und lässt sich weiter umstellen', $ov('Fahrstil') === 1
    && $onTut(function () use ($onr) { $onr->RequestAction('Fahrstil', 3); }) === ['PUT /api/settings {"navMode":"Quick"}']);
FakeOpenNeato::$status = [];
$onKachel = json_encode((function () { return array_column(json_decode($this->kachelDaten(false, ''), true)['einstellungen'] ?? [], 'id'); })->call($onr));
check('Kachel: Reinigungseinstellungen ja, Töne und Leuchten nein', strpos($onKachel, 'Fahrstil') !== false && strpos($onKachel, 'Kantenreinigung') !== false && strpos($onKachel, 'Melodien') === false, $onKachel);
// ---- Firmware der Platine ----
$onGit = '/repos/renjfk/OpenNeato/releases/latest';
$onHinweise = function () use ($onr): string { return (string)json_encode((function () { return json_decode($this->kachelDaten(false, ''), true)['hinweise']; })->call($onr), JSON_UNESCAPED_UNICODE); };
$onNeuPruefen = function () use ($onk): void { $onk->WriteAttributeString('FirmwareStand', '{}'); };
check('Firmware: GitHub nicht lesbar → keine Variable, Roboter bleibt erreichbar, nächster Versuch in 6 h', variable(12950, 'FirmwareUpdate') === null && $ov('Erreichbar') === true
    && abs(json_decode($onk->ReadAttributeString('FirmwareStand'), true)['naechste'] - time() - 21600) < 60);
$onNeuPruefen();
FakeOpenNeato::$antworten[$onGit] = ['tag_name' => 'v0.15'];
FakeOpenNeato::$anfragen = [];
$onr->Aktualisieren();
$onr->Aktualisieren();
check('Firmware: aktuell, nur eine Anfrage am Tag, kein Hinweis in der Kachel', $ov('FirmwareUpdate') === 'aktuell' && FakeOpenNeato::gelesen($onGit) === 1 && strpos($onHinweise(), 'Firmware') === false, (string)$ov('FirmwareUpdate'));
$onNeuPruefen();
FakeOpenNeato::$antworten[$onGit] = ['tag_name' => 'v0.100'];
$onr->Aktualisieren();
check('Firmware: neuere Version (0.100 > 0.15) in Variable und Kachel', $ov('FirmwareUpdate') === 'OpenNeato 0.100 verfügbar' && strpos($onHinweise(), 'Firmware-Update: OpenNeato 0.100 verfügbar') !== false, $onHinweise());
FakeOpenNeato::$antworten['/api/firmware/version']['version'] = '0.100-pr3.abc';
$onr->Aktualisieren();
check('Firmware: nach dem Aufspielen sofort „aktuell", ohne neue Anfrage', $ov('FirmwareUpdate') === 'aktuell');
$onk->WriteAttributeString('FirmwareStand', (string)json_encode(['hersteller' => 'openneato', 'version' => '0.200', 'naechste' => 0]));
FakeOpenNeato::$status[$onGit] = [403];
$onr->Aktualisieren();
check('Firmware: GitHub-Ausfall behält den letzten Stand', $ov('FirmwareUpdate') === 'OpenNeato 0.200 verfügbar', (string)$ov('FirmwareUpdate'));
// ---- Firmware aufspielen ----
$onBin = "\xE9" . str_repeat('a', 11) . chr(5) . str_repeat('b', 200000);
$onXiao = $onBin . 'x';
$onFrisch = function (array $platine = [], array $mehr = []) use ($onGit, $onBin, $onXiao): void {
    FakeOpenNeato::$antworten = array_replace_recursive(openneatoAntworten(), $mehr, ['/api/firmware/version' => $platine]);
    FakeOpenNeato::$antworten[$onGit] = ['tag_name' => 'v0.16'];
    FakeOpenNeato::$dateien = ['openneato-esp32-c3-firmware.bin' => $onBin, 'openneato-seeed-xiao-esp32c3-firmware.bin' => $onXiao,
        'checksums.txt' => hash('sha256', $onBin) . "  openneato-esp32-c3-firmware.bin\n" . hash('sha256', $onXiao) . "  openneato-seeed-xiao-esp32c3-firmware.bin\n"];
    FakeOpenNeato::$hoch = [];
    FakeOpenNeato::$hochStatus = 200;
    FakeOpenNeato::$hochVersion = '0.16';
};
$onFrisch();
$t = $onr->FirmwareAktualisieren();
check('Aufspielen: geprüfte Datei der Bauart, MD5 in der Adresse, neue Version bestätigt', count(FakeOpenNeato::$hoch) === 1 && FakeOpenNeato::$hoch[0] === ['http://192.168.1.79/api/firmware/update?hash=' . md5($onBin), 'openneato-esp32-c3-firmware.bin', $onBin]
    && strpos($t, 'OpenNeato 0.16 ist aufgespielt') !== false, $t);
$t = $onr->FirmwareAktualisieren();
check('Aufspielen: schon aktuell → nichts geladen, nichts gesendet', count(FakeOpenNeato::$hoch) === 1 && strpos($t, 'bereits aktuell') !== false, $t);
$onFrisch([], ['/api/settings' => ['uartTxPin' => 21, 'uartRxPin' => 20]]);
$onr->FirmwareAktualisieren();
check('Aufspielen: Seeed XIAO bekommt seine eigene Datei', (FakeOpenNeato::$hoch[0][1] ?? '') === 'openneato-seeed-xiao-esp32c3-firmware.bin');
foreach (['fährt' => [[], ['/api/state' => ['uiState' => 'UIMGR_STATE_HOUSECLEANINGRUNNING']]], 'nicht in der Station' => [[], ['/api/charger' => ['extPwrPresent' => false]]], 'unbekannter Chip' => [['chip' => 'ESP32-C6'], []]] as $fall => $x) {
    $onFrisch(...$x);
    $t = $onr->FirmwareAktualisieren();
    check('Aufspielen verweigert: ' . $fall, FakeOpenNeato::$hoch === [] && strpos($t, '⛔') === 0, $t);
}
foreach (['veränderte Datei' => ['openneato-esp32-c3-firmware.bin' => $onBin . '!'], 'keine Prüfsumme' => ['checksums.txt' => 'nichts'],
    'falscher Chip im Kopf' => ['openneato-esp32-c3-firmware.bin' => ($onFalsch = "\xE9" . str_repeat('a', 11) . chr(9) . str_repeat('b', 200000)), 'checksums.txt' => hash('sha256', $onFalsch) . '  openneato-esp32-c3-firmware.bin']] as $fall => $x) {
    $onFrisch();
    FakeOpenNeato::$dateien = $x + FakeOpenNeato::$dateien;
    $t = $onr->FirmwareAktualisieren();
    check('Aufspielen verweigert: ' . $fall, FakeOpenNeato::$hoch === [] && strpos($t, 'Prüfung nicht bestanden') !== false, $t);
}
$onFrisch();
FakeOpenNeato::$hochStatus = 0;
FakeOpenNeato::$hochVersion = null;
$t = $onr->FirmwareAktualisieren();
check('Hochladen abgerissen: alte Version läuft, nur ein Versuch, klare Meldung', count(FakeOpenNeato::$hoch) === 1 && strpos($t, 'OpenNeato 0.15 läuft weiter') !== false, $t);
$onFrisch();
FakeOpenNeato::$hochStatus = 0;
$t = $onr->FirmwareAktualisieren();
check('Antwort verloren, neue Version läuft trotzdem: Erfolg', strpos($t, 'ist aufgespielt') !== false, $t);
$onFrisch();
FakeOpenNeato::$hochStatus = 400;
FakeOpenNeato::$hochVersion = null;
$t = $onr->FirmwareAktualisieren();
check('Platine lehnt ab: Grund gemeldet', strpos($t, 'MD5 mismatch') !== false, $t);
$onFrisch();
$onNeuPruefen();
$onr->Aktualisieren();
check('Formular: Firmware-Bereich mit freigegebenem Knopf und Rückfrage', preg_match('/"enabled":true[^}]*FirmwareAktualisieren/', konsole($onr->GetConfigurationForm())) === 1);
$onk->props['FirmwarePruefen'] = false;
$onNeuPruefen();
FakeOpenNeato::$anfragen = [];
$onr->Aktualisieren();
check('Firmware: Prüfung abgeschaltet → keine Anfrage, Variable leer', FakeOpenNeato::gelesen($onGit) === 0 && $ov('FirmwareUpdate') === '' && strpos($onHinweise(), 'Firmware') === false);
$onk->props['FirmwarePruefen'] = true;
FakeOpenNeato::$antworten = openneatoAntworten();
FakeOpenNeato::$status = ['/api/clean' => [0]];
check('Befehl ohne Antwort: nur einmal gesendet, als Fehler gemeldet', $onTut(function () use ($onr, &$t) { $t = $onr->ZurStation(); }) === ['/api/clean?action=dock'] && strpos($t, '⛔') === 0, $t);
FakeOpenNeato::$status = ['/api/clean' => [503]];
$t = $onr->ZurStation();
check('Ablehnung mit Grund gemeldet', strpos($t, 'HTTP 503') !== false && strpos($t, 'robot busy') !== false, $t);
FakeOpenNeato::$status = [];

// ---- Karte über den Roboter ----
FakeOpenNeato::$anfragen = [];
$onLive = (new FakeOpenNeato())->liveKarte(json_decode($onk->ReadAttributeString('Buendel'), true), $ong[0]);
check('Karte: ohne laufende Aufzeichnung die jüngste Fahrt', FakeOpenNeato::gelesen('/api/history/1797978839.jsonl.hs') === 1 && $onLive['bild'] !== '' && isset($onLive['roboter']));
$onr->Aktualisieren();                  // Fahrt zu Ende, sonst gilt die Live-Karte
$onr->WriteAttributeString('Karte', '');
$onr->RaeumeLaden();
$onKarte = json_decode($onr->ReadAttributeString('Karte'), true);
check('Karte normal geladen (ohne laufende Fahrt): Fläche, gefahrener Weg und Roboter sind da', $onr->ReadAttributeBoolean('LiveAktiv') === false && ($onKarte['bild'] ?? '') !== '' && count($onKarte['weg'] ?? []) === 1 && isset($onKarte['roboter']['x']), json_encode(array_diff_key((array)$onKarte, ['bild' => 1])));
// Lange Fahrt (42 min, alle 2 s ein Punkt): Bahnen im Abstand 25 cm.
$onLang = '';
$onN = 0;
for ($bahn = 0; $bahn < 40; $bahn++) {
    for ($i = 0; $i <= 31; $i++) {
        $onLang .= json_encode(['x' => round(($bahn % 2 ? 31 - $i : $i) * 0.22, 3), 'y' => round($bahn * 0.25, 3), 't' => $bahn % 2 ? 180 : 0, 'ts' => 2 * $onN++]) . "\n";
    }
}
$onStart = microtime(true);
$onGross = RoboHubKartenbild::sauger(RoboHubOpenNeato::kartenRoh($onLang), [], true);
check('lange Fahrt mit ' . $onN . ' Punkten: alle Wegpunkte erhalten, unter 60 kB und unter 2 s', array_sum(array_map('count', $onGross['weg'])) === $onN
    && strlen((string)json_encode($onGross)) < 60000 && microtime(true) - $onStart < 2, strlen((string)json_encode($onGross)) . ' B, ' . round(microtime(true) - $onStart, 2) . ' s');
FakeOpenNeato::$antworten['/api/history'][0]['recording'] = true;
FakeOpenNeato::$anfragen = [];
(new FakeOpenNeato())->liveKarte(json_decode($onk->ReadAttributeString('Buendel'), true), $ong[0]);
check('Karte: laufende Aufzeichnung hat Vorrang', FakeOpenNeato::gelesen('/api/history/1797900000.jsonl.hs') === 1);
FakeOpenNeato::$antworten['/api/history'] = [];
$onLeer = (new FakeOpenNeato())->karte(json_decode($onk->ReadAttributeString('Buendel'), true), $ong[0]);
check('noch keine Fahrt aufgezeichnet: leere Karte, kein Fehler', $onLeer['bild'] === '' && $onLeer['raeume'] === []);
FakeOpenNeato::$antworten = openneatoAntworten();
$GLOBALS['robohubTreiberFabrik'] = $fabrikOn;
