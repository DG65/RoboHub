<?php
/**
 * Netzisolierte Eureka-Regressionen mit ausschließlich künstlichen Fixtures.
 * Aufruf: php .tools/test-eureka.php
 */
declare(strict_types=1);

require_once __DIR__ . '/../libs/RoboHubEureka.php';
require_once __DIR__ . '/../libs/RoboHubEurekaMqtt.php';
require_once __DIR__ . '/../libs/RoboHubEurekaMqttDiagnose.php';
require_once __DIR__ . '/../libs/RoboHubEurekaCredentialStore.php';

$pruefungen = 0;
function eurekaOk(bool $ok, string $name): void
{
    global $pruefungen;
    if (!$ok) {
        throw new RuntimeException('Eureka-Test fehlgeschlagen: ' . $name);
    }
    $pruefungen++;
    echo "  ✅ $name\n";
}
function eurekaFehler(callable $aktion, string $name, ?string $text = null): void
{
    try {
        $aktion();
    } catch (Throwable $e) {
        eurekaOk($text === null || str_contains($e->getMessage(), $text), $name);
        return;
    }
    throw new RuntimeException('Eureka-Test hätte ablehnen müssen: ' . $name);
}
function eurekaJwt(int $exp): string
{
    $b64 = static fn(string $s): string => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
    return $b64('{}') . '.' . $b64(json_encode(['exp' => $exp], JSON_THROW_ON_ERROR)) . '.fixture';
}
function eurekaGeraet(): array
{
    return [
        'id' => 'fixture-device-20', 'modell' => 'E20 Evo Plus', 'klasse' => RoboHubModell::KLASSE_SAUGER,
        'roh' => [
            'deviceId' => 'fixture-device-20', 'connected' => true,
            'product' => [
                'productId' => 'fixture-product-20', 'productModel' => 'E20 Evo Plus',
                'sn8' => '750Y0015', 'protoVersion' => 0, 'platform' => 'robozone',
                'plugin' => ['name' => 'T0xB8_750Y0015.zip', 'versionName' => '2.5.4'],
            ],
        ],
        'verbindungEmpfangen' => 1800000000,
    ];
}
function eurekaPartition(array $ids = [7, 42], string $pixel = "\x07\x2a\x07\x2a", int $breite = 1, array $grenzen = []): array
{
    $eintraege = array_map(static fn(int $id): string => $id . ' ' . ($grenzen[$id] ?? '0 0 1 1'), $ids);
    $text = 'map_zone 0 0 0 0 ' . $breite . ' 1 ' . count($ids) . ' ' . implode(' ', $eintraege) . ' ' .
        base64_encode(gzcompress($pixel));
    $namen = [];
    foreach ($ids as $id) { $namen[(string)$id] = 'Fixture-Raum ' . $id; }
    return ['status' => 200, 'lesefehler' => false, 'response' => json_encode([
        'errorCode' => 0, 'data' => $text, 'roomNameInfo' => json_encode($namen, JSON_THROW_ON_ERROR),
    ], JSON_THROW_ON_ERROR)];
}
function eurekaStatusPayload(int $arbeit, string $produkt = 'fixture-product-20'): string
{
    $bytes = array_fill(0, 48, 0);
    $bytes[0] = 0xAA; $bytes[1] = 47; $bytes[2] = 0xB8; $bytes[9] = 4; $bytes[10] = 0x42;
    $bytes[11] = $arbeit; $bytes[15] = 8; $bytes[16] = 2; $bytes[17] = 12; $bytes[18] = 1;
    $bytes[21] = 77; $bytes[22] = 9; $bytes[31] = 0; $bytes[46] = 0;
    $bytes[47] = (-array_sum(array_slice($bytes, 1, 46))) & 0xFF;
    return (string)json_encode(['version' => 1, 'nonce' => '12345678-1234-4123-8123-123456789abc',
        'productId' => $produkt, 'data' => strtoupper(bin2hex(pack('C*', ...$bytes)))], JSON_THROW_ON_ERROR);
}
function eurekaA3Payload(int $typ = 0x0A): string
{
    $bytes = [0xAA, 13, 0xB8, 0, 0, 0, 0, 0, 0, $typ, 0xA3, 1, 3];
    $bytes[] = (-array_sum(array_slice($bytes, 1))) & 0xFF;
    return (string)json_encode(['data' => strtoupper(bin2hex(pack('C*', ...$bytes))),
        'nonce' => 'fixture'], JSON_THROW_ON_ERROR);
}

final class OfflineEureka extends RoboHubEureka
{
    public array $antworten = [];
    public array $aufrufe = [];
    public array $partitionen = [];
    public int $zeit = 1800000000;

    protected function jetzt(): int { return $this->zeit; }
    protected function http(string $method, string $path, string $token = '', ?array $body = null,
        array $zusatzHeader = [], bool $einmaligerPost = false): array
    {
        $this->aufrufe[] = compact('method', 'path', 'token', 'body', 'zusatzHeader', 'einmaligerPost');
        if ($this->antworten === []) { throw new RuntimeException('Kein Offline-HTTP-Fixture'); }
        $antwort = array_shift($this->antworten);
        if ($antwort instanceof Throwable) { throw $antwort; }
        return $antwort;
    }
    protected function partitionAbrufen(string $deviceId, string $sn8, string $userId): array
    {
        $this->aufrufe[] = ['method' => 'PARTITION', 'deviceId' => $deviceId, 'sn8' => $sn8, 'userId' => $userId];
        if ($this->partitionen === []) { throw new RuntimeException('Kein Offline-Partitions-Fixture'); }
        return array_shift($this->partitionen);
    }
}

echo "\n[Eureka: Anmeldung und Tokenrotation]\n";
$d = new OfflineEureka();
$a1 = eurekaJwt($d->zeit + 3600);
$d->antworten[] = ['status' => 200, 'response' => json_encode(['errorCode' => 0, 'data' => [
    'accessToken' => $a1, 'refreshToken' => 'fixture-refresh-1',
]], JSON_THROW_ON_ERROR)];
$b = $d->anmelden('fixture@example.invalid', 'fixture-password', 'eu');
eurekaOk($b['access_token'] === $a1 && $b['refresh_token'] === 'fixture-refresh-1', 'Anmeldung übernimmt nur Tokenpaar');
eurekaOk($d->aufrufe[0]['path'] === '/auth/login/email-password?clientId=1301', 'Anmeldung nutzt festen EU-Endpunktvertrag');
eurekaFehler(fn() => $d->anmelden('fixture@example.invalid', 'x', 'na'), 'nicht unterstützte Region bleibt gesperrt', 'nur die EU-Region');
$frisch = $d->erneuern($b);
eurekaOk($frisch === $b && count($d->aufrufe) === 1, 'frisches Token wird nicht unnötig rotiert');
$a2 = eurekaJwt($d->zeit + 7200);
$kurz = $b; $kurz['access_token'] = eurekaJwt($d->zeit + 100);
$d->antworten[] = ['status' => 200, 'response' => json_encode(['errorCode' => 0, 'data' => [
    'accessToken' => $a2, 'refreshToken' => 'fixture-refresh-2',
]], JSON_THROW_ON_ERROR)];
$rotiert = $d->erneuern($kurz);
eurekaOk($rotiert['access_token'] === $a2 && $rotiert['refresh_token'] === 'fixture-refresh-2', 'Zugangs- und Rotationstoken rotieren gemeinsam');

echo "\n[Eureka: Geräte-, Status- und Befehlsbindung]\n";
$g = eurekaGeraet();
$d = new OfflineEureka();
$d->antworten[] = ['status' => 200, 'response' => json_encode(['errorCode' => 0, 'data' => [[
    'deviceId' => $g['id'], 'nickname' => 'Fixture E20', 'connected' => true, 'product' => $g['roh']['product'],
]]], JSON_THROW_ON_ERROR)];
$liste = $d->geraete(['access_token' => 'fixture-access']);
eurekaOk(count($liste) === 1 && !isset($liste[0]['nichtSteuerbar']), 'exakte E20-Produktzuordnung wird steuerbar erkannt');
$fremd = $g['roh']['product']; $fremd['sn8'] = 'fixture-other';
$d->antworten[] = ['status' => 200, 'response' => json_encode(['errorCode' => 0, 'data' => [[
    'deviceId' => 'fixture-other-device', 'nickname' => 'Fixture Fremdmodell', 'connected' => true, 'product' => $fremd,
]]], JSON_THROW_ON_ERROR)];
eurekaOk(isset($d->geraete(['access_token' => 'fixture-access'])[0]['nichtSteuerbar']), 'abweichende Produktkennung bleibt nicht steuerbar');
$status = ['deviceId' => $g['id'], 'connected' => true, 'state' => 'cleaning', 'parentState' => 'cleaning',
    'cleanMissionState' => 'have_cleaning_mission', 'batteryLevel' => 73, 'fanLevel' => 3, 'waterLevel' => 2,
    'deviceFault' => []];
$d->antworten[] = ['status' => 200, 'response' => json_encode(['errorCode' => 0, 'data' => $status], JSON_THROW_ON_ERROR)];
$z = $d->zustand(['access_token' => 'fixture-access'], $g);
eurekaOk($z['werte']['Akku'] === 73 && $z['werte']['Zustand'] === RoboHubModell::ZUSTAND_REINIGT && $z['online'], 'Cloudstatus normalisiert Akku, Zustand und Erreichbarkeit');
$rueckfahrt = $d->normalisiere('E20 Evo Plus', ['state' => 'charging_back', 'parentState' => 'charging_back']);
eurekaOk($rueckfahrt['werte']['Zustand'] === RoboHubModell::ZUSTAND_ZURUECK &&
    $rueckfahrt['werte']['ZustandRoh'] === 'Fährt zur Ladestation (charging_back / charging_back)',
    'charging_back hat einen Herstellertext und behält seine allgemeine Zuordnung');
$unvereinbar = RoboHubEurekaZustand::shadow(['state' => 'charging_back', 'parentState' => 'charging']);
eurekaOk(!$unvereinbar['konsistent'] && !isset($unvereinbar['herstellerstatus']), 'Herstellertext gibt keine widersprüchliche Zustandskombination frei');
$ohneConnected = array_diff_key($status, ['connected' => true]);
foreach ([120 => true, 121 => null] as $alter => $erwartet) {
    $d->zeit = $g['verbindungEmpfangen'] + $alter;
    $d->antworten[] = ['status' => 200, 'response' => json_encode(['data' => $ohneConnected], JSON_THROW_ON_ERROR)];
    $ergebnis = $d->zustand(['access_token' => 'fixture-access'], $g);
    eurekaOk($ergebnis['online'] === $erwartet &&
        $ergebnis['erreichbarkeit']['nachweiszeit'] === ($erwartet ? $g['verbindungEmpfangen'] : null),
        "Shadow ohne connected mit Gerätelistenalter von $alter Sekunden");
}
$cloudZeit = $g['verbindungEmpfangen'] + 10;
$offlineListe = array_replace_recursive($g, ['roh' => ['connected' => false]]);
$listenKonflikt = RoboHubEurekaZustand::erreichbarkeit(['connected' => true], $offlineListe, $cloudZeit);
$shadowKonflikt = RoboHubEurekaZustand::erreichbarkeit(['connected' => false], $g, $cloudZeit);
eurekaOk($listenKonflikt['verbindung'] === false && $listenKonflikt['nachweiszeit'] === $g['verbindungEmpfangen'] &&
    $shadowKonflikt['verbindung'] === false && $shadowKonflikt['nachweiszeit'] === $cloudZeit,
    'explizites Cloud-Offline behält den Zeitstempel seiner tatsächlichen Quelle');

$d = new OfflineEureka();
$d->antworten = [
    ['status' => 200, 'response' => json_encode(['errorCode' => 0, 'data' => array_replace($status, [
        'state' => 'stop', 'parentState' => 'stop', 'cleanMissionState' => 'no_cleaning_mission',
    ])], JSON_THROW_ON_ERROR)],
    ['status' => 401, 'response' => '{}'],
];
$rotationen = 0;
$d->beiUnauthorized = static function () use (&$rotationen): array { $rotationen++; return ['access_token' => 'fixture-new']; };
eurekaFehler(fn() => $d->befehl(['access_token' => 'fixture-old'], $g, 'start', [
    'fan' => 2, 'water' => 2, 'mode' => 2,
]), 'abgelehnter Steuerungs-POST wird nicht wiederholt', 'keine Wiederholung');
$posts = array_values(array_filter($d->aufrufe, static fn(array $a): bool => ($a['method'] ?? '') === 'POST'));
eurekaOk(count($posts) === 1 && $posts[0]['einmaligerPost'] === true && $rotationen === 1, '401 rotiert Token, sendet aber genau einen Steuerungs-POST');
foreach ([
    'Transportabbruch' => new RuntimeException('fixture transport ended'),
    'HTTP-Fehler' => ['status' => 503, 'response' => '{}'],
    'ungültige Antwort' => ['status' => 200, 'response' => '{'],
] as $name => $postAntwort) {
    $u = new OfflineEureka();
    $u->antworten = [
        ['status' => 200, 'response' => json_encode(['errorCode' => 0, 'data' => array_replace($status, [
            'state' => 'stop', 'parentState' => 'stop', 'cleanMissionState' => 'no_cleaning_mission',
        ])], JSON_THROW_ON_ERROR)],
        $postAntwort,
    ];
    eurekaFehler(fn() => $u->befehl(['access_token' => 'fixture-access'], $g, 'start', [
        'fan' => 2, 'water' => 2, 'mode' => 2,
    ]), $name . ' bleibt ohne zweiten Steuerungs-POST');
    eurekaOk(count(array_filter($u->aufrufe,
        static fn(array $a): bool => ($a['method'] ?? '') === 'POST')) === 1,
        $name . ': genau ein POST-Versuch');
}
$u = new OfflineEureka();
$u->antworten[] = ['status' => 200, 'response' => json_encode(['errorCode' => 0, 'data' => array_replace($status, [
    'state' => 'stop', 'parentState' => 'stop', 'cleanMissionState' => 'no_cleaning_mission',
])], JSON_THROW_ON_ERROR)];
$u->vorSteuerPost = static function (): void {
    throw new RoboHubFehler('Eureka: Kontositzung änderte sich; kein Versand.');
};
eurekaFehler(fn() => $u->befehl(['access_token' => 'fixture-access'], $g, 'start', [
    'fan' => 2, 'water' => 2, 'mode' => 2,
]), 'veraltete Kontositzung wird unmittelbar vor dem Transport gesperrt', 'Kontositzung änderte sich');
eurekaOk(count(array_filter($u->aufrufe,
    static fn(array $a): bool => ($a['method'] ?? '') === 'POST')) === 0,
    'veraltete Kontositzung erreicht keinen Steuerungs-POST');

$befehlsfaelle = [
    'Start aus Schlafmodus mit deviceFault {}' => [['state' => 'ERP_model', 'parentState' => 'sleep', 'cleanMissionState' => 'no_cleaning_mission', 'deviceFault' => new stdClass()], 'start', ['fan' => 2, 'water' => 2, 'mode' => 2], RoboHubEurekaProtokoll::start(2, 2, 8)],
    'Start an der Ladestation' => [['state' => 'charging', 'parentState' => 'charging', 'cleanMissionState' => 'no_cleaning_mission'], 'start', ['fan' => 2, 'water' => 0, 'mode' => 0], RoboHubEurekaProtokoll::start(2, 0, 8)],
    'Fortsetzen aus Pause' => [['state' => 'pause', 'parentState' => 'cleaning'], 'start', [], RoboHubEurekaProtokoll::fortsetzen()],
    'Fortsetzen aus Schlafpause mit deviceFault {}' => [['state' => 'sleep_pause', 'parentState' => 'sleep', 'cleanMissionState' => 'have_cleaning_mission', 'deviceFault' => new stdClass()], 'start', [], RoboHubEurekaProtokoll::fortsetzen()],
    'Pause' => [['state' => 'cleaning', 'parentState' => 'cleaning', 'cleanMissionState' => 'have_cleaning_mission'], 'pause', [], RoboHubEurekaProtokoll::pause()],
    'Rückkehr zur Station' => [['state' => 'cleaning', 'parentState' => 'cleaning', 'cleanMissionState' => 'have_cleaning_mission'], 'station', [], RoboHubEurekaProtokoll::station()],
];
foreach ($befehlsfaelle as $name => [$zustandsfelder, $befehl, $parameter, $rahmen]) {
    $x = new OfflineEureka();
    $shadow = array_replace($status, $zustandsfelder, ['fanLevel' => '2', 'waterLevel' => '0']);
    unset($shadow['connected']);
    if ($shadow['parentState'] === 'sleep') {
        $aktion = $shadow['state'] === 'ERP_model' ? 'start' : 'resume';
        eurekaOk(RoboHubEurekaZustand::schlafAktion(['roh' => $shadow, 'zeit' => $x->zeit], $x->zeit) === $aktion,
            $name . ' wird durch die Schlafbewertung mit leerem Objekt bestätigt');
    }
    $x->antworten = [
        ['status' => 200, 'response' => json_encode(['errorCode' => 0, 'data' => $shadow], JSON_THROW_ON_ERROR)],
        ['status' => 200, 'response' => json_encode(['errorCode' => 0, 'data' => [$g['roh']]], JSON_THROW_ON_ERROR)],
        ['status' => 200, 'response' => json_encode(['errorCode' => 0, 'data' => ''], JSON_THROW_ON_ERROR)],
    ];
    $x->befehl(['access_token' => 'fixture-access'], $g, $befehl, $parameter);
    $post = array_values(array_filter($x->aufrufe, static fn(array $a): bool => ($a['method'] ?? '') === 'POST'));
    eurekaOk(count($post) === 1 && ($post[0]['body']['data'] ?? null) === $rahmen && $post[0]['einmaligerPost'] &&
        str_starts_with($x->aufrufe[1]['path'], '/app/devices?'), $name . ' nutzt den bestätigten Einzelrahmen nach frischer Geräteliste');
}
$startParameter = ['fan' => 2, 'water' => 0, 'mode' => 0];
$ladeStatus = array_replace($status, ['state' => 'charging', 'parentState' => 'charging',
    'cleanMissionState' => 'no_cleaning_mission']);
$ohneOnline = $ladeStatus;
unset($ohneOnline['connected']);
$ohneFehler = $ladeStatus;
unset($ohneFehler['deviceFault']);
$ohneAkku = $ladeStatus;
unset($ohneAkku['batteryLevel']);
foreach ([
    'fehlender Fehlerbefund' => [$ohneFehler, null, 'Fehlerfreiheit'],
    'nicht leeres JSON-Objekt als Fehlerbefund' => [array_replace($ladeStatus, ['deviceFault' => (object)['unbekannt' => 1]]), null, 'Fehlerfreiheit'],
    'Null als Fehlerbefund' => [array_replace($ladeStatus, ['deviceFault' => null]), null, 'Fehlerfreiheit'],
    'Fehlerzustand trotz leerem JSON-Objekt' => [array_replace($ladeStatus, ['state' => 'fault', 'parentState' => 'fault', 'deviceFault' => new stdClass()]), null, 'Fehlerfreiheit'],
    'aktiver Fehler' => [array_replace($ladeStatus, ['deviceFault' => [1, 3]]), null, 'Fehlerfreiheit'],
    'Fehlerzustand trotz leerer Fehlerliste' => [array_replace($ladeStatus, ['state' => 'fault', 'parentState' => 'fault']), null, 'Fehlerfreiheit'],
    'widersprüchlicher Zustand' => [array_replace($ladeStatus, ['parentState' => 'cleaning']), null, 'widersprüchlich'],
    'explizit offline trotz Online-Cache' => [array_replace($ladeStatus, ['connected' => false]), null, 'Erreichbarkeit'],
    'ungültiger Online-Wert trotz Online-Cache' => [array_replace($ladeStatus, ['connected' => 'true']), null, 'Erreichbarkeit'],
    'aktuelle Geräteliste meldet offline' => [$ohneOnline, [array_replace($g['roh'], ['connected' => false])], 'Erreichbarkeit'],
    'aktuelle Geräteliste ohne Erreichbarkeit' => [$ohneOnline, [array_diff_key($g['roh'], ['connected' => true])], 'Erreichbarkeit'],
    'aktuelle Geräteliste meldet kein Zielgerät' => [$ohneOnline, [], 'nicht eindeutig'],
    'doppeltes Ziel in Geräteliste' => [$ohneOnline, [$g['roh'], $g['roh']], 'nicht eindeutig'],
    'Produktbindung in aktueller Geräteliste geändert' => [$ohneOnline, [array_replace_recursive($g['roh'],
        ['product' => ['productId' => 'fixture-changed']])], 'Gerätebindung'],
    'fehlender Akku' => [$ohneAkku, null, 'Akkustand'],
    'zu niedriger Akku' => [array_replace($ladeStatus, ['batteryLevel' => 15]), null, 'Akkustand'],
    'unbelegter Akku-String' => [array_replace($ladeStatus, ['batteryLevel' => '98']), null, 'Akkustand'],
    'Start während aktiver Reinigung' => [$status, null, 'gesperrt'],
] as $name => [$shadow, $liste, $diagnose]) {
    $x = new OfflineEureka();
    $x->antworten[] = ['status' => 200, 'response' => json_encode(['data' => [$shadow]], JSON_THROW_ON_ERROR)];
    if ($liste !== null) {
        $x->antworten[] = ['status' => 200, 'response' => json_encode(['data' => $liste], JSON_THROW_ON_ERROR)];
    }
    eurekaFehler(fn() => $x->befehl(['access_token' => 'fixture-access'], $g, 'start', $startParameter), $name, $diagnose);
    eurekaOk(!in_array('POST', array_column($x->aufrufe, 'method'), true), $name . ': kein POST');
}
$x = new OfflineEureka();
$x->antworten[] = ['status' => 200, 'response' => json_encode(['data' => $ladeStatus], JSON_THROW_ON_ERROR)];
$x->vorSteuerPost = static function () use ($x): void { $x->zeit += 121; };
eurekaFehler(fn() => $x->befehl(['access_token' => 'fixture-access'], $g, 'start', $startParameter),
    'während der Vorbereitung gealterter Cloud-Status wird abgelehnt', 'nicht mehr aktuell');
eurekaOk(array_column($x->aufrufe, 'method') === ['GET'], 'veralteter Cloud-Status erreicht keinen POST');

foreach ([
    'kleinste Integerwerte' => [1, 0, 1, 0],
    'größte Integerwerte' => [3, 3, 3, 3],
    'beobachtete Cloud-Strings' => ['2', '0', 2, 0],
    'übrige gültige Strings' => ['1', '1', 1, 1],
    'größte Strings' => ['3', '3', 3, 3],
    'Wasserstufe zwei' => [2, '2', 2, 2],
    'ungültige Grenzen' => [0, 4, null, null],
    'nicht kanonische Strings' => ['02', ' 0', null, null],
    'Dezimal- und Exponentenschreibweise' => ['2.0', '0e0', null, null],
    'Fließkommazahl und Wahrheitswert' => [2.0, false, null, null],
    'fehlende Felder' => [null, null, null, null],
] as $name => [$fan, $wasser, $fanSoll, $wasserSoll]) {
    $felder = array_filter(['fanLevel' => $fan, 'waterLevel' => $wasser], static fn($v): bool => $v !== null);
    $werte = $d->normalisiere('E20 Evo Plus', $felder)['werte'];
    eurekaOk($werte['Saugstufe'] === $fanSoll && $werte['Wassermenge'] === $wasserSoll &&
        $werte['Reinigungsmodus'] === ($wasserSoll === null ? null : ($wasserSoll === 0 ? 0 : 2)), $name);
}
eurekaOk(!array_key_exists('Durchgaenge', $werte) && !array_key_exists('Teppichmodus', $werte),
    'Durchgänge und Teppichmodus haben keinen belegten Cloud-Istwert');
$x = new OfflineEureka();
$x->antworten[] = ['status' => 200, 'response' => json_encode(['errorCode' => 0, 'data' => ''], JSON_THROW_ON_ERROR)];
$x->befehl(['access_token' => 'fixture-access'], $g, 'setze', ['feld' => 'Teppichmodus', 'wert' => 1]);
eurekaOk(($x->aufrufe[0]['body']['data'] ?? null) === RoboHubEurekaProtokoll::teppichmodus(1), 'Teppichmodus wird als bestätigter Einzel-POST gesendet');
$unvollstaendig = $d->normalisiere('E20 Evo Plus', ['state' => 'stop', 'parentState' => 'stop', 'connected' => true]);
eurekaOk($unvollstaendig['werte']['Fehler'] === null, 'unvollständiger Fehlerbefund entwarnt nicht und löst keine Meldung aus');
$widerspruch = $d->normalisiere('E20 Evo Plus', array_replace($ladeStatus, ['parentState' => 'cleaning']));
eurekaOk($widerspruch['werte']['Fehler'] === null, 'leere Fehlerliste entwarnt bei widersprüchlichen Zuständen nicht');

$ereignisZeit = 1_800_000_100;
$fehlerStand = RoboHubEurekaFehler::leer($g['id']);
$allgemein = RoboHubEurekaFehler::shadow(['state' => 'error', 'parentState' => 'error',
    'deviceFault' => []], $g['id'], $ereignisZeit);
$warnungMitFehler = RoboHubEurekaFehler::shadow(['state' => 'error', 'deviceFault' => [3, 4]], $g['id'], $ereignisZeit);
eurekaOk($warnungMitFehler['stoerung'] && !$warnungMitFehler['warnung'],
    'ein expliziter Fehlerzustand überstimmt ein reines Warnungspaar');
$fehlerStand = RoboHubEurekaFehler::uebernehmen($fehlerStand, $allgemein, $g['id'], $ereignisZeit);
$fehlerStand = RoboHubEurekaFehler::uebernehmen($fehlerStand,
    RoboHubEurekaFehler::shadow(['state' => 'error', 'parentState' => 'error', 'deviceFault' => []],
        $g['id'], $ereignisZeit + 5), $g['id'], $ereignisZeit + 5);
eurekaOk($fehlerStand['ausgabe']['LetzteStoerungZeitpunkt'] === $ereignisZeit,
    'wiederholter Befund derselben aktiven Störung behält den Beginn');
$fehlerStand = RoboHubEurekaFehler::uebernehmen($fehlerStand,
    RoboHubEurekaFehler::meldung('b8-status', $g['id'], $ereignisZeit + 10, 1, 3),
    $g['id'], $ereignisZeit + 10);
eurekaOk($fehlerStand['ausgabe']['LetzteStoerungZeitpunkt'] === $ereignisZeit,
    'Präzisierung eines laufenden Ereignisses behält den Beginn');
$fehlerStand = RoboHubEurekaFehler::uebernehmen($fehlerStand,
    RoboHubEurekaFehler::meldung('b8-status', $g['id'], $ereignisZeit + 20, 0, 0),
    $g['id'], $ereignisZeit + 20);
$fehlerStand = RoboHubEurekaFehler::uebernehmen($fehlerStand,
    RoboHubEurekaFehler::meldung('b8-status', $g['id'], $ereignisZeit + 30, 1, 3),
    $g['id'], $ereignisZeit + 30);
eurekaOk($fehlerStand['ausgabe']['LetzteStoerungZeitpunkt'] === $ereignisZeit + 30,
    'gleiche Störung nach bestätigter Behebung beginnt ein neues Ereignis');
$neustartStand = RoboHubEurekaFehler::uebernehmen($fehlerStand,
    RoboHubEurekaFehler::meldung('b8-status', $g['id'], $ereignisZeit + 35, 1, 3),
    $g['id'], $ereignisZeit + 35);
eurekaOk($neustartStand['ausgabe']['LetzteStoerungZeitpunkt'] === $ereignisZeit + 30,
    'persistierter aktiver Stand erzeugt nach Neustart kein neues Ereignis');
$fehlendStand = RoboHubEurekaFehler::uebernehmen($neustartStand, null, $g['id'], $ereignisZeit + 36);
eurekaOk($fehlendStand['ausgabe']['StoerungAktiv'] === true,
    'fehlende Daten entwarnen einen frischen aktiven Befund nicht');

echo "\n[Eureka: Räume und dauerhafte Partitionsidentität]\n";
$altAntwort = eurekaPartition();
$rasterAntwort = eurekaPartition([7, 42], "\x2a\x07\x2a\x07");
$alt = RoboHubEurekaRaeume::leseantwortPartitionskontext($altAntwort, $g['id']);
$raster = RoboHubEurekaRaeume::leseantwortPartitionskontext($rasterAntwort, $g['id']);
eurekaOk(RoboHubEurekaRaeume::partitionsidentitaetVergleichen($alt, $raster) === 'nur-raster-abweichend', 'ausschließlich dynamische Rasteränderung wird erkannt');
$statisch = $raster; $statisch['bestandteile']['raumIds'] = str_repeat('0', 64);
eurekaOk(RoboHubEurekaRaeume::partitionsidentitaetVergleichen($alt, $statisch) === 'abweichend', 'geänderte statische Raumidentität wird abgelehnt');

$links = '0 0 0 1';
$rechts = '1 0 1 1';
$lese = static fn(array $antwort): array => RoboHubEurekaRaeume::leseantwortPartitionskontext($antwort, $g['id']);
$bindung = $lese(eurekaPartition(grenzen: [7 => $links, 42 => $rechts]));
$vergleiche = static fn(array $neu): string => RoboHubEurekaRaeume::partitionsidentitaetVergleichen($bindung, $neu);
eurekaOk($vergleiche($bindung) === 'gleich', 'identische Partition wird erkannt');
eurekaOk($vergleiche($lese(eurekaPartition([42, 7], grenzen: [7 => $links, 42 => $rechts]))) === 'gleich',
    'Reihenfolge der Räume verändert ihre Bindung nicht');
eurekaOk($vergleiche($lese(eurekaPartition(grenzen: [7 => $rechts, 42 => $links]))) === 'abweichend',
    'vertauschte Raumgeometrie bei identischer ID-Menge wird abgelehnt');
eurekaOk($vergleiche($lese(eurekaPartition(grenzen: [7 => '0 0 1 1', 42 => $rechts]))) === 'abweichend',
    'verschobene Raumgrenze wird abgelehnt');
eurekaOk($vergleiche($lese(eurekaPartition([8, 42], grenzen: [8 => $links, 42 => $rechts]))) === 'abweichend',
    'geänderte Raum-ID wird abgelehnt');
$umbenannt = eurekaPartition(grenzen: [7 => $links, 42 => $rechts]);
$umbenannt['response'] = str_replace('Fixture-Raum 7', 'Fixture-Raum 8', $umbenannt['response']);
eurekaOk($vergleiche($lese($umbenannt)) === 'abweichend', 'geänderter Raumname erfordert eine erneute Auswahl');
$unvollstaendig = $bindung;
$unvollstaendig['bestandteile']['schema'] = 'eureka-partitionsbestandteile-v1';
eurekaOk($vergleiche($unvollstaendig) === 'nicht-vergleichbar',
    'alter Komponentenfingerprint wird trotz identischen Gesamthashs abgelehnt');
unset($unvollstaendig['bestandteile']);
eurekaOk($vergleiche($unvollstaendig) === 'nicht-vergleichbar',
    'fehlende Komponenten werden trotz identischen Gesamthashs abgelehnt');

$d = new OfflineEureka();
$d->antworten = [
    ['status' => 200, 'response' => json_encode(['errorCode' => 0, 'data' => array_replace($status, [
        'state' => 'charging', 'parentState' => 'sleep', 'cleanMissionState' => 'no_cleaning_mission',
    ])], JSON_THROW_ON_ERROR)],
    ['status' => 200, 'response' => json_encode(['errorCode' => 0, 'data' => ['userId' => 'fixture-user']], JSON_THROW_ON_ERROR)],
    ['status' => 200, 'response' => json_encode(['errorCode' => 0, 'data' => ''], JSON_THROW_ON_ERROR)],
];
$d->partitionen[] = $rasterAntwort;
$antwort = $d->befehl(['access_token' => 'fixture-access'], $g, 'raum', [
    'raeume' => [7, 42], 'durchgaenge' => 3, 'fan' => 3, 'water' => 2, 'mode' => 2,
    'eurekaPartition' => $alt,
]);
$raumPosts = array_values(array_filter($d->aufrufe, static fn(array $a): bool => ($a['method'] ?? '') === 'POST'));
eurekaOk(count($raumPosts) === 1 && str_contains($antwort, 'angenommen'), 'Mehrfachraumstart mit drei Durchgängen nach automatischer Aktualisierung');
eurekaOk(count(array_filter($d->aufrufe, static fn(array $a): bool => ($a['method'] ?? '') === 'PARTITION')) === 1, 'Raumstart liest die Partition unmittelbar neu');

$zehnIds = range(1, 10);
$zehnPixel = pack('C*', ...$zehnIds);
$zehnAntwort = eurekaPartition($zehnIds, $zehnPixel . $zehnPixel, 9);
$zehnParameter = ['raeume' => $zehnIds, 'durchgaenge' => 2, 'fan' => 3, 'water' => 2, 'mode' => 2,
    'eurekaPartition' => $lese($zehnAntwort)];
$d = new OfflineEureka();
$d->antworten = [
    ['status' => 200, 'response' => json_encode(['errorCode' => 0, 'data' => array_replace($status, [
        'state' => 'charging', 'parentState' => 'charging', 'cleanMissionState' => 'no_cleaning_mission',
    ])], JSON_THROW_ON_ERROR)],
    ['status' => 200, 'response' => json_encode(['errorCode' => 0, 'data' => ['userId' => 'fixture-user']], JSON_THROW_ON_ERROR)],
    ['status' => 200, 'response' => json_encode(['errorCode' => 0, 'data' => ''], JSON_THROW_ON_ERROR)],
];
$d->partitionen = [$zehnAntwort];
eurekaFehler(fn() => $d->befehl(['access_token' => 'fixture-access'], $g, 'raum',
    array_replace($zehnParameter, ['raeume' => range(1, 11)])), 'elf Räume werden vor jedem Treiberabruf abgelehnt');
eurekaOk($d->aufrufe === [], 'zu viele Räume verursachen keinen Treiberabruf');
$d->befehl(['access_token' => 'fixture-access'], $g, 'raum', $zehnParameter);
$raumPosts = array_values(array_filter($d->aufrufe, static fn(array $a): bool => ($a['method'] ?? '') === 'POST'));
$rahmen = hex2bin($raumPosts[0]['body']['data'] ?? '');
$erwartetePaare = '';
foreach ($zehnIds as $id) { $erwartetePaare .= pack('CC', $id, 2); }
eurekaOk(count($raumPosts) === 1 && is_string($rahmen) && strlen($rahmen) === 41 &&
    substr($rahmen, 20, 20) === $erwartetePaare, 'zehn Räume und je zwei Durchgänge werden in einem Auftrag übertragen');

echo "\n[Eureka: passives MQTT und Fehlerkonservatismus]\n";
$m = new RoboHubEurekaMqtt();
$m->geraeteBinden([$g['id'] => 'fixture-product-20']);
$connect = $m->beginnen('robohub_eureka_' . str_repeat('a', 32));
eurekaOk(ord($connect[0]) === 0x10 && $m->sitzungszustand() === 'warte-connack', 'genau ein MQTT-CONNECT beginnt eine Sitzung');
eurekaFehler(fn() => $m->beginnen('robohub_eureka_' . str_repeat('b', 32)), 'zweiter CONNECT derselben Sitzung wird gesperrt', 'bereits begonnen');
$r = $m->paket(['typ' => RoboHubMqtt::CONNACK, 'flags' => 0, 'body' => "\0\0"], $d->zeit);
eurekaOk(count($r['ausgehend']) === 1 && $m->sitzungszustand() === 'warte-suback', 'CONNACK erzeugt genau ein gebundenes SUBSCRIBE');
$m->paket(['typ' => RoboHubMqtt::SUBACK, 'flags' => 0, 'body' => pack('nC', 1, 0)], $d->zeit);
eurekaOk($m->sitzungszustand() === 'bereit', 'erst vollständiger SUBACK markiert die Sitzung bereit');
$a3 = json_encode(['data' => 'AA0DB800000000000004A30103AA', 'nonce' => 'fixture'], JSON_THROW_ON_ERROR);
$body = pack('n', strlen(RoboHubEurekaMqtt::empfangTopic($g['id']))) . RoboHubEurekaMqtt::empfangTopic($g['id']) . $a3;
$ignoriert = $m->paket(['typ' => RoboHubMqtt::PUBLISH, 'flags' => 0, 'body' => $body], $d->zeit);
eurekaOk($ignoriert['daten'] === null, 'numerische A3-Daten einschließlich 0A/A3 bleiben ohne Fehlerinterpretation');
$fault = RoboHubEurekaMqtt::statusDaten(['arbeit' => 11, 'schlaf' => 0, 'akku' => 60,
    'saugen' => 2, 'wasser' => 1, 'modus' => 8, 'flaeche' => 12, 'dauer' => 9], (float)$d->zeit);
eurekaOk($fault['werte']['Fehler'] === 'Störung – Ursache unbekannt', 'Echtzeitfehler ohne Beleg erhält keine erfundene Ursache');
$bytes = array_fill(0, 48, 0);
$bytes[0] = 0xAA; $bytes[1] = 47; $bytes[2] = 0xB8; $bytes[9] = 4; $bytes[10] = 0x42;
$bytes[11] = 2; $bytes[15] = 8; $bytes[16] = 3; $bytes[17] = 12; $bytes[18] = 2;
$bytes[21] = 84; $bytes[22] = 9; $bytes[31] = 0; $bytes[46] = 0;
$bytes[47] = (-array_sum(array_slice($bytes, 1, 46))) & 0xFF;
$payload = json_encode(['version' => 1, 'nonce' => '12345678-1234-4123-8123-123456789abc',
    'productId' => 'fixture-product-20', 'data' => strtoupper(bin2hex(pack('C*', ...$bytes)))], JSON_THROW_ON_ERROR);
$live = RoboHubEurekaMqtt::produktiverEchtzeitStatus(
    RoboHubEurekaMqtt::empfangTopic($g['id']), $payload, [$g['id'] => 'fixture-product-20'], $d->zeit
);
eurekaOk($live['akku'] === 84 && $live['flaeche'] === 12 && $live['dauer'] === 9 && $live['arbeit'] === 2,
    'gebundener 04/42-Status übernimmt Akku, Fläche und Dauer');
$keinFehler = RoboHubEurekaMqtt::statusDaten($live, (float)$d->zeit);
eurekaOk($keinFehler['werte']['Fehler'] === null, 'MQTT-Arbeitsstatus ohne Störung löscht keinen Cloud-Fehler');
$topic = RoboHubEurekaMqtt::empfangTopic($g['id']);
$publish = static fn(string $inhalt, string $ziel): array => [
    'typ' => RoboHubMqtt::PUBLISH, 'flags' => 0, 'body' => pack('n', strlen($ziel)) . $ziel . $inhalt,
];
$defekt = json_decode(eurekaStatusPayload(11), true, 4, JSON_THROW_ON_ERROR);
$defekt['data'] = substr($defekt['data'], 0, -2) . sprintf('%02X', hexdec(substr($defekt['data'], -2)) ^ 1);
$defekt = json_encode($defekt, JSON_THROW_ON_ERROR);
$vorher = $m->paket($publish($payload, $topic), $d->zeit);
$verworfen = $m->paket($publish($defekt, $topic), $d->zeit);
$danach = $m->paket($publish(eurekaStatusPayload(4), $topic), $d->zeit);
eurekaOk($vorher['daten']['werte']['Zustand'] === RoboHubModell::ZUSTAND_REINIGT &&
    $verworfen === ['ausgehend' => [], 'daten' => null] && $danach['daten']['werte']['Zustand'] === RoboHubModell::ZUSTAND_LAEDT &&
    $m->sitzungszustand() === 'bereit' && $m->erwarteteSubackId() === null, 'gültig, ungültig, gültig in derselben MQTT-Sitzung');
$unbelegt = json_decode($payload, true, 4, JSON_THROW_ON_ERROR);
$unbelegt['version'] = 2;
eurekaOk($m->paket($publish(json_encode($unbelegt, JSON_THROW_ON_ERROR), $topic), $d->zeit)['daten'] === null &&
    $m->sitzungszustand() === 'bereit', 'unbelegte Hüllenversion des gebundenen Geräts bleibt ohne Statusübernahme');
eurekaFehler(fn() => $m->paket($publish($defekt, 'device/fixture-fremd/up'), $d->zeit),
    'fremdes Topic bleibt auch bei ungültigem Rahmen ein Bindungsfehler', 'Gerätebindung');
eurekaFehler(fn() => $m->paket($publish(eurekaStatusPayload(2, 'fixture-fremd'), $topic), $d->zeit),
    'fremdes Produkt bleibt ein Bindungsfehler', 'Gerätebindung');
eurekaFehler(fn() => $m->paket(['typ' => RoboHubMqtt::PUBLISH, 'flags' => 0, 'body' => "\0\x20"], $d->zeit),
    'ungültiges MQTT-PUBLISH wird als Protokollfehler weitergereicht');

echo "\n[Eureka: zeitlich begrenzte passive MQTT-Diagnose]\n";
$diagZeit = 1_800_001_000;
$diagGeraete = [$g['id'] => 'fixture-product-20'];
$diagTopic = RoboHubEurekaMqtt::empfangTopic($g['id']);
$diag = RoboHubEurekaMqttDiagnose::freigeben(RoboHubEurekaMqttDiagnose::leer(), 300, $diagZeit);
$diag = RoboHubEurekaMqttDiagnose::erfassen($diag, $diagTopic, eurekaStatusPayload(2), $diagGeraete, $diagZeit + 1);
$diag = RoboHubEurekaMqttDiagnose::erfassen($diag, $diagTopic, eurekaA3Payload(), $diagGeraete, $diagZeit + 2);
$diag = RoboHubEurekaMqttDiagnose::erfassen($diag, $diagTopic, eurekaStatusPayload(11), $diagGeraete, $diagZeit + 3);
$diag = RoboHubEurekaMqttDiagnose::erfassen($diag, $diagTopic, eurekaStatusPayload(11), $diagGeraete, $diagZeit + 4);
$diag = RoboHubEurekaMqttDiagnose::erfassen($diag, $diagTopic, eurekaStatusPayload(2), $diagGeraete, $diagZeit + 5);
for ($i = 6; $i < 34; $i++) {
    $diag = RoboHubEurekaMqttDiagnose::erfassen($diag, $diagTopic, eurekaStatusPayload(2), $diagGeraete, $diagZeit + $i);
}
$diagBericht = RoboHubEurekaMqttDiagnose::bericht($diag, $diagZeit + 34);
$ereignisKlassen = array_column($diagBericht['ereignisse'][0]['befunde'], 'telegrammklasse');
eurekaOk(count($diagBericht['normal']) === RoboHubEurekaMqttDiagnose::MAX_NORMAL &&
    count($diagBericht['ereignisse']) === 1 && in_array('0A/A3', $ereignisKlassen, true) &&
    in_array('04/42', $ereignisKlassen, true),
    'separater Ereignisspeicher erhält Vorlauf, Störung und Nachlauf trotz vollem Normalring');
$diagText = (string)json_encode($diagBericht, JSON_THROW_ON_ERROR);
eurekaOk(!str_contains($diagText, $g['id']) && !str_contains($diagText, 'fixture-product-20') &&
    !str_contains($diagText, 'fehlercode') && !str_contains($diagText, 'private'),
    'Diagnoseausgabe enthält keine Kennungen, Rohdaten oder numerischen Fehlercodes');
$diag = RoboHubEurekaMqttDiagnose::erfassen($diag, $diagTopic, eurekaStatusPayload(11), $diagGeraete, $diagZeit + 35);
eurekaOk(count($diag['ereignisse']) === 2 && $diag['ereignisse'][0]['beginn'] !== $diag['ereignisse'][1]['beginn'],
    'erneute bestätigte Störung erhält ein getrenntes Diagnoseereignis');
$abgelaufen = RoboHubEurekaMqttDiagnose::erfassen($diag, $diagTopic, eurekaStatusPayload(2), $diagGeraete, $diagZeit + 300);
eurekaOk(RoboHubEurekaMqttDiagnose::bericht($abgelaufen, $diagZeit + 300)['aktiv'] === false &&
    $abgelaufen['normal'] === $diag['normal'], 'Diagnose endet automatisch und speichert danach nichts');
$diagnoseQuelle = (string)file_get_contents(__DIR__ . '/../libs/RoboHubEurekaMqttDiagnose.php');
eurekaOk(!str_contains($diagnoseQuelle, 'curl_') && !str_contains($diagnoseQuelle, 'SendDataToParent') &&
    !str_contains($diagnoseQuelle, 'mqttSenden'), 'passive Diagnose besitzt keinen Netzwerk- oder MQTT-Sendepfad');

echo "\n[Eureka: kontogebundener Credential-Store]\n";
$tmp = sys_get_temp_dir() . '/robohub-eureka-fixture-' . bin2hex(random_bytes(8));
if (!mkdir($tmp, 0700) || !chmod($tmp, 0700)) { throw new RuntimeException('Fixture-Verzeichnis fehlt'); }
try {
    $store = new RoboHubEurekaCredentialStore($tmp, random_bytes(32));
    $bindungA = hash('sha256', 'fixture-account-a');
    $bindungB = hash('sha256', 'fixture-account-b');
    $profil = ['host' => 'fixture.iot.eu.invalid', 'port' => 8883, 'authType' => 'fixture-mtls',
        'certificate' => 'fixture-certificate', 'privateKey' => 'fixture-private-key',
        'fingerprint' => hash('sha256', 'fixture-cert'), 'gueltigBis' => time() + 3600];
    $store->speichern($bindungA, $profil,
        'robohub-eureka-12345678-1234-4123-8123-123456789abc',
        'robohub_eureka_' . str_repeat('c', 32));
    eurekaOk($store->status($bindungA)['vorhanden'] === true && $store->status($bindungB)['vorhanden'] === false,
        'Credential ist strikt an ein Konto gebunden');
    $dateien = glob($tmp . '/*.json');
    eurekaOk(count($dateien) === 1 && (fileperms($dateien[0]) & 0777) === 0600 &&
        !str_contains((string)file_get_contents($dateien[0]), 'fixture-private-key'),
        'Store-Datei ist 0600 und enthält keinen Klartextschlüssel');
    chmod($tmp, 0500);
    eurekaFehler(fn() => $store->loeschen($bindungA), 'fehlgeschlagene Storelöschung meldet Widerrufsfehler');
    chmod($tmp, 0700);
    $store->loeschen($bindungA);
    eurekaOk($store->status($bindungA)['vorhanden'] === false, 'erfolgreicher Widerruf entfernt das Credential nachweislich');
} finally {
    chmod($tmp, 0700);
    foreach (glob($tmp . '/*') ?: [] as $datei) { @unlink($datei); }
    @rmdir($tmp);
}

echo "\n[Eureka: gemeinsamer Benachrichtigungspfad]\n";
if (!class_exists('IPSModule')) { class IPSModule {} }
require_once __DIR__ . '/../RoboHubGeraet/module.php';
$istFehler = new ReflectionMethod(RoboHubGeraet::class, 'istFehler');
eurekaOk($istFehler->invoke(null, 'kein Fehler') === false,
    'fehlerfreier Eureka-Text löst keine gemeinsame Benachrichtigung aus');
eurekaOk($istFehler->invoke(null, 'Störung – Ursache unbekannt') === true,
    'unbekannte bestätigte Störung nutzt den gemeinsamen Benachrichtigungspfad');

echo "\n$pruefungen Eureka-Prüfungen bestanden.\n";
