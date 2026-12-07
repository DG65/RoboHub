<?php

declare(strict_types=1);

require_once __DIR__ . '/RoboHubModell.php';
require_once __DIR__ . '/RoboHubEurekaProtokoll.php';
require_once __DIR__ . '/RoboHubEurekaZustand.php';
require_once __DIR__ . '/RoboHubEurekaFehler.php';
require_once __DIR__ . '/RoboHubEurekaRaeume.php';
require_once __DIR__ . '/RoboHubEurekaPartition.php';
require_once __DIR__ . '/RoboHubEurekaLesediagnose.php';
require_once __DIR__ . '/RoboHubEurekaGesamtkarte.php';
require_once __DIR__ . '/RoboHubEurekaUserSelf.php';
require_once __DIR__ . '/RoboHubEurekaMqttProvisioning.php';

/** Eureka / MZ-Robo Cloud, bestätigt für den E20 Evo Plus. */
class RoboHubEureka implements RoboHubTreiber, RoboHubBefehlsumfang
{
    private const BASE = 'https://euprod.mzrobo.com';
    private const CLIENT_ID = '1301';
    private const APP_VERSION = '1.2.1.26101001';

    /** Gemeinsamer Treibervertrag. Eureka gibt hier keine Cloud-Nutzdaten aus. */
    public $debug = null;
    /** Liefert nach einem GET-401 das bereits persistierte neue Token-Bündel. */
    public $beiUnauthorized = null;
    /** Letzte lokale Bindungsprüfung unmittelbar vor einem Steuerungs-POST. */
    public $vorSteuerPost = null;
    /** Kontoseitig bestätigte Räume aus der frisch gelesenen Gesamtkarte. */
    public $gesamtkarteAbgleichen = null;
    /** Lokaler Befund nach einem Raum-Steuerungs-POST ohne Zugangsdaten oder Antworttext. */
    public $raumPostBefund = null;

    protected function jetzt(): int
    {
        return time();
    }

    protected function http(string $method, string $path, string $token = '', ?array $body = null,
        array $zusatzHeader = [], bool $einmaligerPost = false): array
    {
        return $this->httpAusfuehren(self::BASE, $method, $path, $token, $body, $zusatzHeader, $einmaligerPost);
    }

    private function httpAusfuehren(string $basis, string $method, string $path, string $token, ?array $body,
        array $zusatzHeader, bool $einmaligerPost): array
    {
        if (!str_starts_with($path, '/') || preg_match('/[\x00-\x20\x7f]/', $path) ||
            ($token !== '' && preg_match('/[\r\n]/', $token))) {
            throw new RoboHubFehler('Eureka: Cloud-Anfrage ist ungültig.');
        }
        $nonce = bin2hex(random_bytes(16));
        $headers = [
            'Accept-Language: en', 'nonce: ' . $nonce,
            'x-platform: Android29', 'x-app-version: ' . self::APP_VERSION,
            'x-app-env: prod', 'x-timezone-id: UTC', 'Content-Type: application/json',
            'User-Agent: RoboHub/Eureka',
        ];
        if ($token !== '') {
            $headers[] = 'Authorization: Bearer ' . $token;
        }
        foreach ($zusatzHeader as $name => $wert) {
            if (!is_string($name) || !is_string($wert) || !preg_match('/\A[a-z0-9-]+\z/D', $name) || preg_match('/[\r\n]/', $wert)) {
                throw new RoboHubFehler('Eureka: Zusätzliche HTTP-Header sind ungültig.');
            }
            $headers[] = $name . ': ' . $wert;
        }
        if ($einmaligerPost) {
            $headers[] = 'Expect:';
        }
        $ch = curl_init($basis . $path);
        if ($ch === false) {
            throw new RoboHubFehler('Eureka: Cloud-Verbindung konnte nicht vorbereitet werden.');
        }
        $text = '';
        try {
            $options = [
                CURLOPT_RETURNTRANSFER => true, CURLOPT_CUSTOMREQUEST => $method,
                CURLOPT_HTTPHEADER => $headers, CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_TIMEOUT => 15,
                CURLOPT_FOLLOWLOCATION => false, CURLOPT_MAXREDIRS => 0,
                CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$text): int {
                    if (strlen($text) + strlen($chunk) > RoboHubEurekaMqttProvisioning::MAX_ANTWORT) {
                        return 0;
                    }
                    $text .= $chunk;
                    return strlen($chunk);
                },
            ];
            if ($body !== null) {
                $options[CURLOPT_POSTFIELDS] = json_encode($body, JSON_THROW_ON_ERROR);
            }
            if ($einmaligerPost) {
                // Keine implizite Wiederholung eines möglicherweise zugestellten Steuerungs-POST.
                $options += [
                    CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
                    CURLOPT_FRESH_CONNECT => true, CURLOPT_FORBID_REUSE => true,
                    CURLOPT_HTTPAUTH => CURLAUTH_NONE, CURLOPT_PROXYAUTH => CURLAUTH_NONE,
                    CURLOPT_PROXY => '',
                ];
            }
            if (curl_setopt_array($ch, $options) !== true) {
                throw new RoboHubFehler('Eureka: Cloud-Verbindung konnte nicht sicher konfiguriert werden.');
            }
            $ok = curl_exec($ch);
            $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            if ($ok === false || ($einmaligerPost && curl_getinfo($ch, CURLINFO_HTTP_VERSION) !== CURL_HTTP_VERSION_1_1)) {
                throw new RoboHubFehler($einmaligerPost
                    ? 'Eureka: Befehlsausgang ungewiss; der Befehl wird nicht wiederholt.'
                    : 'Eureka: Cloud-Verbindung fehlgeschlagen.');
            }
            return ['status' => $status, 'response' => $text, 'requestNonce' => $nonce];
        } finally {
            curl_close($ch);
        }
    }

    private function request(string $method, string $path, string $token = '', ?array $body = null): array
    {
        $antwort = $this->http($method, $path, $token, $body);
        if ($antwort['status'] === 401) {
            $e = new RoboHubFehler('Eureka: Autorisierung abgelehnt.', 401);
            $e->anmeldungNoetig = str_starts_with($path, '/auth/');
            throw $e;
        }
        if ($antwort['status'] !== 200) {
            $e = new RoboHubFehler('Eureka: Cloud-Anfrage fehlgeschlagen (HTTP ' . (int)$antwort['status'] . ').');
            if ($antwort['status'] === 429) {
                $e->warteSekunden = 60;
            }
            throw $e;
        }
        try {
            $json = json_decode($antwort['response'], true, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new RoboHubFehler('Eureka: Ungültige Cloud-Antwort.');
        }
        if (!is_array($json) || (array_key_exists('errorCode', $json) && !in_array($json['errorCode'], [0, '0'], true))) {
            throw new RoboHubFehler('Eureka: Cloud-Anfrage wurde abgelehnt.');
        }
        $daten = array_key_exists('data', $json) ? $json['data'] : $json;
        if (!is_array($daten)) {
            throw new RoboHubFehler('Eureka: Ungültige Cloud-Daten.');
        }
        if (str_starts_with($path, '/shadow/device/state?')) {
            // Assoziatives Decoding bildet sowohl [] als auch {} auf [] ab.
            $objekt = json_decode($antwort['response'], false, 32, JSON_THROW_ON_ERROR);
            $shadow = array_key_exists('data', $json) ? $objekt->data : $objekt;
            foreach (is_array($shadow) ? $shadow : [$shadow] as $i => $eintrag) {
                if (($eintrag->deviceFault ?? null) instanceof stdClass && (array)$eintrag->deviceFault === []) {
                    if (is_array($shadow)) {
                        $daten[$i]['deviceFault'] = $eintrag->deviceFault;
                    } else {
                        $daten['deviceFault'] = $eintrag->deviceFault;
                    }
                }
            }
        }
        return $daten;
    }

    private function datenAbrufen(string $path, array $buendel): array
    {
        $access = (string)($buendel['access_token'] ?? '');
        try {
            return $this->request('GET', $path, $access);
        } catch (RoboHubFehler $e) {
            if ($e->getCode() !== 401 || !is_callable($this->beiUnauthorized)) {
                throw $e;
            }
        }
        $neu = ($this->beiUnauthorized)($access);
        return $this->request('GET', $path, (string)($neu['access_token'] ?? ''));
    }

    private function ablauf(string $access): int
    {
        $teile = explode('.', $access);
        if (count($teile) === 3) {
            $payload = strtr($teile[1], '-_', '+/');
            $payload .= str_repeat('=', (4 - strlen($payload) % 4) % 4);
            $roh = base64_decode($payload, true);
            $daten = is_string($roh) ? json_decode($roh, true) : null;
            if (is_array($daten) && is_int($daten['exp'] ?? null) && $daten['exp'] > 0) {
                return $daten['exp'];
            }
        }
        throw new RoboHubFehler('Eureka: Token-Ablaufzeit ist nicht lesbar.');
    }

    public function anmelden(string $konto, string $passwort, string $region): array
    {
        if ($region !== 'eu') {
            throw new RoboHubFehler('Eureka: Derzeit ist nur die EU-Region unterstützt.');
        }
        $r = $this->request('POST', '/auth/login/email-password?clientId=' . self::CLIENT_ID, '',
            ['email' => $konto, 'password' => $passwort]);
        if (!is_string($r['accessToken'] ?? null) || $r['accessToken'] === '' ||
            !is_string($r['refreshToken'] ?? null) || $r['refreshToken'] === '') {
            throw new RoboHubFehler('Eureka: Anmeldung lieferte kein vollständiges Token-Bündel.');
        }
        return ['region' => 'eu', 'access_token' => $r['accessToken'], 'refresh_token' => $r['refreshToken']];
    }

    public function erneuern(array $buendel, bool $erzwingen = false): array
    {
        $access = (string)($buendel['access_token'] ?? '');
        $refresh = (string)($buendel['refresh_token'] ?? '');
        $ablauf = $access === '' ? 0 : $this->ablauf($access);
        if (!$erzwingen && $ablauf >= $this->jetzt() + 300) {
            return $buendel;
        }
        if ($refresh === '') {
            $e = new RoboHubFehler('Eureka: Token-Erneuerung erfordert eine neue Anmeldung.');
            $e->anmeldungNoetig = $erzwingen || $ablauf <= $this->jetzt();
            throw $e;
        }
        $r = $this->request('GET', '/auth/refresh-token?refreshToken=' . rawurlencode($refresh));
        if (!is_string($r['accessToken'] ?? null) || $r['accessToken'] === '' ||
            $this->ablauf($r['accessToken']) <= $this->jetzt()) {
            throw new RoboHubFehler('Eureka: Token-Erneuerung lieferte keinen gültigen Zugangsschlüssel.');
        }
        if (array_key_exists('refreshToken', $r) && (!is_string($r['refreshToken']) || $r['refreshToken'] === '')) {
            throw new RoboHubFehler('Eureka: Token-Erneuerung lieferte einen ungültigen Rotationstoken.');
        }
        $buendel['access_token'] = $r['accessToken'];
        $buendel['refresh_token'] = $r['refreshToken'] ?? $refresh;
        return $buendel;
    }

    public function geraete(array $buendel): array
    {
        $r = $this->datenAbrufen('/app/devices?version=1&isShared=false', $buendel);
        if (!array_is_list($r)) {
            foreach (['list', 'devices', 'items', 'data'] as $key) {
                if (is_array($r[$key] ?? null)) {
                    $r = $r[$key];
                    break;
                }
            }
        }
        $aus = [];
        foreach ($r as $g) {
            if (!is_array($g) || (!is_string($g['deviceId'] ?? null) && !is_int($g['deviceId'] ?? null))) {
                continue;
            }
            $modell = (string)($g['product']['productModel'] ?? 'Eureka');
            $eintrag = [
                'id' => (string)$g['deviceId'], 'name' => (string)($g['nickname'] ?? 'Eureka'),
                'modell' => $modell, 'klasse' => RoboHubModell::KLASSE_SAUGER,
                'online' => RoboHubEurekaZustand::verbunden($g) === true,
                'roh' => $g, 'verbindungEmpfangen' => $this->jetzt(),
            ];
            try {
                RoboHubEurekaProtokoll::pruefeZuordnung($eintrag, RoboHubEurekaProtokoll::E20_ZUORDNUNGEN);
            } catch (Throwable $e) {
                $eintrag['nichtSteuerbar'] = RoboHubModell::NICHT_STEUERBAR_FEHLT;
            }
            $aus[] = $eintrag;
        }
        return $aus;
    }

    public function zustand(array $buendel, array $geraet): array
    {
        $p = RoboHubEurekaZustand::ziel($this->datenAbrufen(
            '/shadow/device/state?devices=' . rawurlencode((string)$geraet['id']), $buendel
        ), (string)$geraet['id']);
        $daten = $this->normalisiere((string)($geraet['modell'] ?? ''), $p);
        $erreichbarkeit = RoboHubEurekaZustand::erreichbarkeit($p, $geraet, $this->jetzt());
        $daten['online'] = $erreichbarkeit['verbindung'];
        $daten['erreichbarkeit'] = $erreichbarkeit;
        $daten['roh'] = $p;
        return $daten;
    }

    public function normalisiere(string $modell, array $p): array
    {
        $b = RoboHubEurekaZustand::shadow($p);
        $fehler = RoboHubEurekaFehler::shadow($p, 'gebunden', $this->jetzt());
        $fan = match ($p['fanLevel'] ?? null) {
            1, '1' => 1, 2, '2' => 2, 3, '3' => 3, default => null,
        };
        $wasser = match ($p['waterLevel'] ?? null) {
            0, '0' => 0, 1, '1' => 1, 2, '2' => 2, 3, '3' => 3, default => null,
        };
        $fehlerText = match ($fehler['status']) {
            'aktiv' => $fehler['stoerung'] ? $fehler['text'] : null,
            'frei' => $b['konsistent'] ? 'kein Fehler' : null,
            default => null,
        };
        $warnung = $fehler['warnung'] ? $fehler['text'] : ($fehlerText !== null ? '' : null);
        $werte = [
            'Zustand' => $b['zustand'],
            'ZustandRoh' => ($b['herstellerstatus'] ?? 'Unbekannt') . ' (' .
                (is_scalar($p['state'] ?? null) ? (string)$p['state'] : '?') . ' / ' .
                (is_scalar($p['parentState'] ?? null) ? (string)$p['parentState'] : '?') . ')',
            'Akku' => is_int($p['batteryLevel'] ?? null) && $p['batteryLevel'] >= 0 && $p['batteryLevel'] <= 100 ? $p['batteryLevel'] : null,
            'Saugstufe' => $fan, 'Wassermenge' => $wasser,
            'Reinigungsmodus' => $wasser === null ? null : ($wasser === 0 ? 0 : 2),
            // Ein unvollständiger Shadow-Befund darf weder Fehler erfinden noch
            // einen zuvor bestätigten Fehler als behoben melden.
            'Fehler' => $fehlerText,
            'Meldung' => $warnung,
        ];
        $optionen = [
            'Saugstufe' => [-1 => 'Please select', 1 => 'Gentle', 2 => 'Standard', 3 => 'Strong'],
            'Wassermenge' => [-1 => 'Please select', 0 => 'Off', 1 => 'Low', 2 => 'Standard', 3 => 'High'],
            'Reinigungsmodus' => [-1 => 'Please select', 0 => 'Vacuum', 2 => 'Vacuum and mop'],
            'Durchgaenge' => [1 => '1', 2 => '2', 3 => '3'],
            'Teppichmodus' => [-1 => 'Please select', 0 => 'Off', 1 => 'On'],
        ];
        return ['werte' => $werte, 'optionen' => $optionen, 'schreibbar' => [],
            'online' => RoboHubEurekaZustand::verbunden($p)];
    }

    public function karte(array $buendel, array $geraet): array
    {
        $this->geraetPruefen($geraet);
        $token = (string)($buendel['access_token'] ?? '');
        $self = $this->http('GET', '/users/self', $token);
        $self['lesefehler'] = false;
        $userId = RoboHubEurekaUserSelf::kennung($self);
        try {
            $antwort = $this->partitionAbrufen((string)$geraet['id'], '750Y0015', $userId);
        } finally {
            unset($userId);
        }
        $status = $antwort['status'] ?? null;
        if (($antwort['lesefehler'] ?? false) === false && in_array($status, [401, 403], true)) {
            throw new RoboHubFehler(RoboHubText::t('Eureka denied room data access. Check the partition token and its authorization.'));
        }
        if ($status !== 200 || ($antwort['lesefehler'] ?? false) !== false) {
            throw new RoboHubFehler(RoboHubText::t('Could not fetch Eureka room data. Reload the rooms later.'));
        }
        try {
            $karte = RoboHubEurekaRaeume::leseantwortKarte($antwort, (string)$geraet['id']);
        } catch (RoboHubFehler $e) {
            throw new RoboHubFehler(RoboHubText::t('Eureka returned no usable room data. Check the map in the Eureka app.'), 0, $e);
        }
        return $karte + ['bild' => '', 'marken' => [], 'station' => null];
    }

    public function gesamtkarte(array $buendel, array $geraet, bool $vorschau): array
    {
        $this->geraetPruefen($geraet);
        $id = $geraet['id'];
        $token = $buendel['access_token'] ?? null;
        if (!is_string($id) || !preg_match('/\A[A-Za-z0-9_-]{1,128}\z/D', $id) ||
            !is_string($token) || preg_match('/[\x00-\x20\x7f]/', $token) ||
            ($buendel['region'] ?? null) !== 'eu' || $this->ablauf($token) <= $this->jetzt()) {
            throw new RoboHubFehler('Eureka: Gültige EU-Kontositzung für die Gesamtkarte erforderlich.');
        }
        $user = RoboHubEurekaLesediagnose::verlaufBenutzer($this->http('GET', '/users/self', $token));
        $etage = $this->kartenEtage($token, $geraet);
        $antwort = $this->gesamtkarteAbrufen($token, $id, $user);
        $karte = RoboHubEurekaGesamtkarte::lesen($antwort, $id, $etage, $vorschau);
        if ($this->kartenEtage($token, $geraet) !== $etage) {
            throw new RoboHubFehler(RoboHubText::t('Eureka room identity has changed. Reload the rooms and select them again.'),
                RoboHubEurekaGesamtkarte::ETAGENWECHSEL);
        }
        if ($this->ablauf($token) <= $this->jetzt()) {
            throw new RoboHubFehler('Eureka: Kontositzung lief während des Kartenabrufs ab.');
        }
        return $karte;
    }

    private function kartenEtage(string $token, array $geraet): int
    {
        $id = $geraet['id'];
        $produktId = $geraet['roh']['product']['productId'] ?? null;
        $antwort = $this->http('POST', '/devices/commands/' . rawurlencode($id), $token, [
            'data' => RoboHubEurekaProtokoll::rahmen([0x32, 0x08], 3),
            'waitTimeoutInSeconds' => 5,
        ], [], true);
        // Dieser Weg braucht die ERP-Hülle mit bestätigter Geräte-/Produktkennung und Anfrage-Nonce.
        $stand = RoboHubEurekaLesediagnose::b8Antwort($antwort, $id, 8, (string)$produktId, true);
        if (!in_array($stand['multfloor_switch'], [0, 1], true) || $stand['relatedFloor'] < 1 ||
            $stand['floorCount'] < 1) {
            throw new RoboHubFehler('Eureka: Aktive Kartenetage ist nicht eindeutig.');
        }
        return $stand['relatedFloor'];
    }

    protected function gesamtkarteAbrufen(string $token, string $deviceId, string $userId): array
    {
        return $this->kontoLesePost($token, 'map/whole/get', ['deviceId' => $deviceId, 'userId' => $userId, 'index' => 0]);
    }

    /** Ausschließlich manuell aufgerufene Diagnose, ohne Sitzungsrotation oder Raumfreigabe. */
    public function lesediagnose(array $buendel, array $geraet, string $bereich, callable $bindungPruefen): array
    {
        $this->geraetPruefen($geraet);
        $id = $geraet['id'];
        if (!is_string($id) || !preg_match('/\A[A-Za-z0-9_-]{1,128}\z/D', $id)) {
            throw new RoboHubFehler('Eureka: Ungültige Gerätekennung für den Leseabruf.');
        }
        $token = $buendel['access_token'] ?? null;
        if (!is_string($token) || preg_match('/[\x00-\x20\x7f]/', $token) || ($buendel['region'] ?? null) !== 'eu' ||
            $this->ablauf($token) <= $this->jetzt()) {
            throw new RoboHubFehler('Eureka: Gültige bestehende EU-Kontositzung für den Leseabruf erforderlich.');
        }
        $pruefen = function () use ($bindungPruefen, $token): void {
            $bindungPruefen();
            if ($this->ablauf($token) <= $this->jetzt()) {
                throw new RoboHubFehler('Eureka: Kontositzung während des Leseabrufs abgelaufen.');
            }
        };
        if ($bereich === 'B2') {
            $pfad = '/devices/commands/' . rawurlencode($id);
            $produkt = $geraet['roh']['product']['productId'] ?? null;
            $produktId = is_string($produkt) || is_int($produkt) ? (string)$produkt : '';
            $daten = [];
            foreach ([0x06 => 'faehigkeiten', 0x08 => 'etagenstatus'] as $unterbefehl => $feld) {
                $pruefen();
                $antwort = $this->http('POST', $pfad, $token, [
                    'data' => RoboHubEurekaProtokoll::rahmen([0x32, $unterbefehl], 3),
                    'waitTimeoutInSeconds' => 5,
                ], [], true);
                $pruefen();
                $daten[$feld] = RoboHubEurekaLesediagnose::b8Antwort($antwort, $id, $unterbefehl, $produktId);
            }
            return ['bereich' => 'B2', 'empfangenUtc' => gmdate('c', $this->jetzt())] + $daten;
        }
        if ($bereich !== 'Verlauf') {
            throw new RoboHubFehler('Eureka: Unbekannter Diagnosebereich.');
        }
        $pruefen();
        $konto = $this->http('GET', '/users/self', $token);
        $userId = RoboHubEurekaLesediagnose::verlaufBenutzer($konto);
        $pruefen();
        $antwort = $this->verlaufAbrufen($token, [
            'deviceId' => $id, 'userId' => $userId, 'end_month' => gmdate('Y-m-01', $this->jetzt()),
            'record_from' => 1, 'record_to' => RoboHubEurekaLesediagnose::VERLAUF_MAX_EINTRAEGE,
        ]);
        $pruefen();
        return ['bereich' => 'Verlauf', 'empfangenUtc' => gmdate('c', $this->jetzt())] +
            RoboHubEurekaLesediagnose::verlaufAntwort($antwort, $id);
    }

    protected function verlaufAbrufen(string $token, array $body): array
    {
        return $this->kontoLesePost($token, 'clean/record/year/get', $body);
    }

    private function kontoLesePost(string $token, string $pfad, array $body): array
    {
        return $this->httpAusfuehren('https://api-euca.midea.com', 'POST', '/v2/app2pro/m7/' . $pfad,
            '', $body, ['x-token' => $token, 'x-timestamp' => (string)(int)floor(microtime(true) * 1000),
                'x-obm' => 'true', 'x-mz-mfr' => 'meizhi', 'cache-control' => 'no-cache'], true);
    }

    public function liveKarte(array $buendel, array $geraet): array
    {
        return ['raeume' => [], 'bild' => '', 'marken' => [], 'station' => null];
    }

    public function mqttZiel(array $geraete, array $buendel): array { return ['', 0]; }
    public function mqttTopic(array $geraet, array $buendel): string { return ''; }
    public function mqttZugang(array $buendel): array { return ['', '']; }
    public function pushLesen(string $payload): array { return []; }
    public function zuruecksetzen(array $buendel, array $geraet, string $teil): string
    {
        throw new RoboHubFehler('Eureka: Wartungsreset ist nicht unterstützt.');
    }

    public function befehlsumfang(array $buendel, array $geraet): array
    {
        return ['start', 'pause', 'station'];
    }

    public function befehl(array $buendel, array $geraet, string $befehl, array $parameter): string
    {
        $this->geraetPruefen($geraet);
        if ($befehl === 'setze') {
            $feld = (string)($parameter['feld'] ?? '');
            $wert = $parameter['wert'] ?? null;
            if (in_array($feld, ['Saugstufe', 'Wassermenge', 'Reinigungsmodus', 'Durchgaenge'], true)) {
                $erlaubt = ['Saugstufe' => [1, 2, 3], 'Wassermenge' => [0, 1, 2, 3],
                    'Reinigungsmodus' => [0, 2], 'Durchgaenge' => [1, 2, 3]][$feld];
                if (!is_int($wert) || !in_array($wert, $erlaubt, true)) {
                    throw new RoboHubFehler('Eureka: Auswahlwert ist nicht bestätigt.');
                }
                return 'Eureka: Auswahl für den nächsten Auftrag gespeichert.';
            }
            if ($feld === 'Teppichmodus' && is_int($wert) && in_array($wert, [0, 1], true)) {
                return $this->steuerPost($buendel, $geraet, RoboHubEurekaProtokoll::teppichmodus($wert));
            }
            throw new RoboHubFehler('Eureka: Einstellung ist nicht unterstützt.');
        }

        if ($befehl === 'raum') {
            $ids = array_values(array_unique(array_map('intval', (array)($parameter['raeume'] ?? []))));
            if ($ids === [] || count($ids) > RoboHubEurekaProtokoll::MAX_RAEUME_PRO_AUFTRAG) {
                throw new RoboHubFehler(RoboHubText::t('Select between 1 and %s rooms per cleaning job.', RoboHubEurekaProtokoll::MAX_RAEUME_PRO_AUFTRAG));
            }
        }

        $frisch = $this->zustand($buendel, $geraet);
        $roh = $frisch['roh'];
        $standZeit = $frisch['erreichbarkeit']['empfangen'];
        if (!RoboHubEurekaFehler::leererFehlerbefund($roh['deviceFault'] ?? null) ||
            RoboHubEurekaFehler::shadow($roh, $geraet['id'], $standZeit)['status'] !== 'frei') {
            throw new RoboHubFehler('Eureka: Fehlerfreiheit nicht bestätigt; kein Versand.');
        }
        $bewertung = RoboHubEurekaZustand::shadow($roh);
        if (!$bewertung['konsistent']) {
            throw new RoboHubFehler('Eureka: Gerätezustand ist widersprüchlich; kein Versand.');
        }
        $erreichbarkeit = $frisch['erreichbarkeit'];
        if (!array_key_exists('connected', $roh)) {
            // Der Shadow liefert connected nicht für jede Antwort. Für Befehle
            // zählt dann nur die aktuell abgerufene, eindeutig gebundene Liste.
            $eintrag = $this->gebundenerGeraetelisteneintrag($geraet, $this->geraete($buendel));
            $erreichbarkeit = RoboHubEurekaZustand::erreichbarkeit($roh, $eintrag, $this->jetzt());
        }
        if ((array_key_exists('connected', $roh) && RoboHubEurekaZustand::verbunden($roh) === null) ||
            $erreichbarkeit['verbindung'] !== true) {
            throw new RoboHubFehler('Eureka: Aktuelle Erreichbarkeit nicht bestätigt; kein Versand.');
        }
        $state = $roh['state'] ?? null;
        $schlafStart = $state === 'ERP_model' && ($roh['parentState'] ?? null) === 'sleep' &&
            ($roh['cleanMissionState'] ?? null) === 'no_cleaning_mission';
        $schlafPause = $state === 'sleep_pause' && ($roh['parentState'] ?? null) === 'sleep' &&
            ($roh['cleanMissionState'] ?? null) === 'have_cleaning_mission';

        if ($befehl === 'start') {
            if ($state === 'pause' || $schlafPause) {
                if ($schlafPause) {
                    $this->akkuPruefen($roh);
                }
                $frame = RoboHubEurekaProtokoll::fortsetzen();
            } else {
                if (!in_array($state, ['stop', 'charging', 'charging_finish'], true) && !$schlafStart) {
                    throw new RoboHubFehler('Eureka: Neuer Start ist in diesem Zustand gesperrt.');
                }
                $this->akkuPruefen($roh);
                [$fan, $water, $mode] = $this->startParameter($parameter);
                $frame = RoboHubEurekaProtokoll::start($fan, $water, $mode);
            }
        } elseif ($befehl === 'pause' && $state === 'cleaning') {
            $frame = RoboHubEurekaProtokoll::pause();
        } elseif ($befehl === 'station' && in_array($state, ['stop', 'pause', 'cleaning'], true)) {
            $frame = RoboHubEurekaProtokoll::station();
        } elseif ($befehl === 'raum') {
            if (!in_array($state, ['stop', 'charging', 'charging_finish'], true) && !$schlafStart) {
                throw new RoboHubFehler('Eureka: Raumstart ist in diesem Zustand gesperrt.');
            }
            $this->akkuPruefen($roh);
            $alt = $parameter['eurekaPartition'] ?? null;
            if (!is_array($alt)) {
                throw new RoboHubFehler('Eureka: Persistierte Partitionsbindung fehlt; Räume neu laden.');
            }
            if (($alt['schema'] ?? null) === RoboHubEurekaGesamtkarte::SCHEMA) {
                if (!is_callable($this->gesamtkarteAbgleichen)) {
                    throw new RoboHubFehler('Eureka: Betreiberbestätigung fehlt; kein Versand.');
                }
                $aktuell = ($this->gesamtkarteAbgleichen)($this->gesamtkarte($buendel, $geraet, true));
            } else {
                $aktuell = $this->karte($buendel, $geraet);
            }
            $vergleich = RoboHubEurekaRaeume::partitionsidentitaetVergleichen($alt, $aktuell['eurekaPartition']);
            if (!in_array($vergleich, ['gleich', 'nur-raster-abweichend'], true)) {
                throw new RoboHubFehler(($alt['schema'] ?? null) === RoboHubEurekaGesamtkarte::SCHEMA
                    ? RoboHubText::t('Eureka room identity has changed. Select the rooms again.')
                    : RoboHubText::t('Eureka room identity has changed. Reload the rooms and select them again.'));
            }
            foreach ($ids as $id) {
                if ($id <= 0 || !array_key_exists($id, $aktuell['raeume'])) {
                    throw new RoboHubFehler('Eureka: Raum gehört nicht zur aktuellen Partition.');
                }
            }
            [$fan, $water] = $this->startParameter($parameter);
            $durchgaenge = $parameter['durchgaenge'] ?? 1;
            $raeume = array_map(static fn(int $id): array => ['id' => $id, 'durchgaenge' => $durchgaenge], $ids);
            $frame = RoboHubEurekaProtokoll::raumstart($fan, $water, $raeume);
            return $this->steuerPost($buendel, $geraet, $frame, $standZeit, $raeume);
        } else {
            throw new RoboHubFehler('Eureka: Befehl ist für diesen Zustand nicht freigegeben.');
        }
        return $this->steuerPost($buendel, $geraet, $frame, $standZeit);
    }

    /** Stufe A: Clientidentität speichern; Broker/CA bleiben bis zur separaten Freigabe gesperrt. */
    public function mqttProvisionieren(array $buendel, string $countryCode, string $deviceId): array
    {
        $token = (string)($buendel['access_token'] ?? '');
        $self = $this->http('GET', '/users/self', $token);
        $self['lesefehler'] = false;
        $kontext = RoboHubEurekaMqttProvisioning::kontokontext($self, $countryCode, $deviceId);
        $antwort = $this->http('GET', RoboHubEurekaMqttProvisioning::PFAD, $token, null,
            RoboHubEurekaMqttProvisioning::header($kontext));
        return RoboHubEurekaMqttProvisioning::antwortUngeprueftPruefen(
            (int)$antwort['status'], (string)$antwort['response']
        );
    }

    public function echtzeitMoeglich(): bool { return true; }
    public function echtzeitArt(): string { return 'eureka-mqtt'; }

    /** Eigener, im Offline-Test überschreibbarer Rand zum zweiten Cloud-Dienst. */
    protected function partitionAbrufen(string $deviceId, string $sn8, string $userId): array
    {
        return RoboHubEurekaPartition::abrufen($deviceId, $sn8, $userId);
    }

    public function gebundenerGeraetelisteneintrag(array $geraet, array $liste): array
    {
        $treffer = array_values(array_filter($liste, static fn(array $g): bool => $g['id'] === $geraet['id']));
        if (count($treffer) !== 1) {
            throw new RoboHubFehler('Eureka: Gerät in aktueller Geräteliste nicht eindeutig bestätigt; kein Versand.');
        }
        $this->geraetPruefen($treffer[0]);
        if (($treffer[0]['roh']['product']['productId'] ?? null) !== ($geraet['roh']['product']['productId'] ?? null)) {
            throw new RoboHubFehler('Eureka: Gerätebindung in aktueller Geräteliste geändert; kein Versand.');
        }
        return $treffer[0];
    }

    private function geraetPruefen(array $geraet): void
    {
        RoboHubEurekaProtokoll::pruefeZuordnung($geraet, RoboHubEurekaProtokoll::E20_ZUORDNUNGEN);
    }

    private function akkuPruefen(array $roh): void
    {
        if (!is_int($roh['batteryLevel'] ?? null) || $roh['batteryLevel'] <= 15 || $roh['batteryLevel'] > 100) {
            throw new RoboHubFehler('Eureka: Bestätigter Akkustand über 15 Prozent erforderlich; kein Versand.');
        }
    }

    /** @return int[] fan, water, mode */
    private function startParameter(array $p): array
    {
        $fan = $p['fan'] ?? $p['saugstufe'] ?? null;
        $mode = $p['mode'] ?? $p['modus'] ?? null;
        $water = $p['water'] ?? $p['wassermenge'] ?? null;
        if (!is_int($fan) || !in_array($fan, [1, 2, 3], true) || !is_int($mode) || !in_array($mode, [0, 2, 8], true)) {
            throw new RoboHubFehler('Eureka: Explizite, bestätigte Reinigungsparameter fehlen.');
        }
        if ($mode === 0) {
            $water = 0;
        }
        if (!is_int($water) || $water < 0 || $water > 3 || ($mode === 2 && $water === 0)) {
            throw new RoboHubFehler('Eureka: Saug-/Wischparameter sind widersprüchlich.');
        }
        return [$fan, $water, 8];
    }

    private function steuerPost(array $buendel, array $geraet, string $frame, ?int $standZeit = null, array $raeume = []): string
    {
        if (is_callable($this->vorSteuerPost)) {
            ($this->vorSteuerPost)();
        }
        if ($standZeit !== null) {
            $alter = $this->jetzt() - $standZeit;
            if ($standZeit <= 0 || $alter < 0 || $alter > RoboHubEurekaZustand::MAX_STATUSALTER_S) {
                throw new RoboHubFehler('Eureka: Cloud-Status ist nicht mehr aktuell; kein Versand.');
            }
        }
        $status = $errorCode = null;
        $angenommen = false;
        try {
            $antwort = $this->http('POST', '/devices/commands/' . rawurlencode((string)$geraet['id']),
                (string)($buendel['access_token'] ?? ''), ['data' => $frame], [], true);
            $status = $antwort['status'];
            $this->steuerAntwortPruefen($antwort, $buendel, $errorCode);
            $angenommen = true;
        } finally {
            if ($raeume !== [] && is_callable($this->raumPostBefund)) {
                try {
                    ($this->raumPostBefund)(['durchgaenge' => array_column($raeume, 'durchgaenge'), 'httpStatus' => $status,
                        'errorCode' => $errorCode, 'cloudAngenommen' => $angenommen]);
                } catch (Throwable $e) {
                    // Die lokale Protokollierung ändert den Ausgang des bereits versuchten POST nicht.
                }
            }
        }
        return 'Eureka: Befehl von der Cloud angenommen; Ausführung am Gerät nicht bestätigt.';
    }

    private function steuerAntwortPruefen(array $antwort, array $buendel, ?int &$errorCode): void
    {
        if ($antwort['status'] === 401) {
            // Rotation darf stattfinden, der möglicherweise zugestellte POST wird nie wiederholt.
            if (is_callable($this->beiUnauthorized)) {
                try { ($this->beiUnauthorized)((string)($buendel['access_token'] ?? '')); } catch (Throwable $e) {}
            }
            throw new RoboHubFehler('Eureka: Befehlsautorisierung abgelehnt; keine Wiederholung.');
        }
        if ($antwort['status'] === 429) {
            $e = new RoboHubFehler('Eureka: Cloud begrenzt Befehle; keine Wiederholung.');
            $e->warteSekunden = 60;
            throw $e;
        }
        if ($antwort['status'] < 200 || $antwort['status'] > 299) {
            throw new RoboHubFehler('Eureka: Befehlsausgang ungewiss; keine Wiederholung.');
        }
        try {
            $json = json_decode((string)$antwort['response'], true, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new RoboHubFehler('Eureka: Ungültige Befehlsantwort; keine Wiederholung.');
        }
        $code = $json['errorCode'] ?? null;
        if (is_int($code) || (is_string($code) && preg_match('/\A-?[0-9]{1,9}\z/D', $code))) {
            $errorCode = (int)$code;
        }
        if (!is_array($json) || !in_array($code, [0, '0'], true)) {
            throw new RoboHubFehler('Eureka: Cloud-Befehlsfehler; keine Wiederholung.');
        }
        $reply = $json['data'] ?? null;
        if (is_array($reply)) { $reply = $reply['data'] ?? null; }
        if (is_string($reply) && $reply !== '') { RoboHubEurekaProtokoll::pruefeRahmen($reply); }
        elseif ($reply !== null && $reply !== '') { throw new RoboHubFehler('Eureka: Ungültige Befehlsantwort; keine Wiederholung.'); }
    }
}
