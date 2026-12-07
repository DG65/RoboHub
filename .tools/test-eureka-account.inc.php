<?php
declare(strict_types=1);

abschnitt('Eureka: Kontositzung, synchrone MQTT-Rückrufe und Widerruf');

function WFC_PushNotification(int $id, string $titel, string $text, string $ton, int $ziel): bool
{
    $GLOBALS['INST'][$id]->gesendet[] = compact('titel', 'text', 'ton', 'ziel');
    return true;
}

class EurekaKontotestKonto extends RoboHubKonto
{
    public bool $diagnoseSpeicherfehler = false;
    public int $diagnoseFehlerzahl = 0;

    public function WriteAttributeString(string $name, string $wert): void
    {
        if ($name === 'EurekaMqttDiagnose' && $this->diagnoseSpeicherfehler) {
            $this->diagnoseFehlerzahl++;
            throw new RuntimeException('Offline-Fixture: Diagnosespeicher ausgefallen');
        }
        parent::WriteAttributeString($name, $wert);
    }
}

class FakeEurekaMqttSocket extends FakeSocket
{
    public ?RoboHubKonto $konto = null;
    public array $pakete = [];
    public array $props;
    public array $socketZustaende = [];
    public ?string $connack = "\x20\x02\x00\x00";
    public bool $sofortAktiv = true;
    public bool $sofortSuback = true;
    public bool $tlsUebernahme = true;

    public function __construct(int $id)
    {
        parent::__construct($id);
        $this->props =& $this->config;
    }

    public function ApplyChanges(): void
    {
        $this->socketZustaende[] = $this->config['Open'];
        if ($this->config['Open'] && !$this->tlsUebernahme) {
            $this->config['VerifyPeer'] = false;
        }
        $this->status = $this->config['Open'] && $this->sofortAktiv ? IS_ACTIVE : 104;
        $this->konto?->MessageSink(time(), $this->InstanceID, IM_CHANGESTATUS, [$this->status]);
    }

    public function ForwardData(string $json): string
    {
        $d = json_decode($json, true);
        $bytes = mb_convert_encoding((string)($d['Buffer'] ?? ''), 'ISO-8859-1', 'UTF-8');
        $puffer = $bytes;
        foreach (RoboHubMqtt::zerlegen($puffer) as $paket) {
            $this->pakete[] = $paket;
            if ($this->konto !== null && $paket['typ'] === RoboHubMqtt::CONNECT && $this->connack !== null) {
                mqttVomServer($this->konto, $this->connack);
            } elseif ($this->konto !== null && $paket['typ'] === RoboHubMqtt::SUBSCRIBE && $this->sofortSuback) {
                $body = $paket['body'];
                $pos = 2; $anzahl = 0;
                while ($pos + 2 <= strlen($body)) {
                    $laenge = unpack('n', substr($body, $pos, 2))[1];
                    $pos += 2 + $laenge + 1; $anzahl++;
                }
                mqttVomServer($this->konto, "\x90" . chr(2 + $anzahl) . substr($body, 0, 2) . str_repeat("\x00", $anzahl));
            }
        }
        return '';
    }
}

class EurekaKontotestTreiber extends RoboHubEureka
{
    public $rotation = null;
    public $login = null;
    public $provisionierung = null;
    public array $geraeteliste = [];
    public array $partitionen = [];
    public int $partitionAbrufe = 0;
    public int $httpAufrufe = 0;
    public int $steuerPosts = 0;
    public array $steuerRahmen = [];
    public ?array $shadowStatus = null;
    public $vorShadowAntwort = null;
    public bool $geraetelisteFehler = false;
    public $vorGeraeteliste = null;
    public $leseFixture = null;
    public $verlaufFixture = null;
    public $gesamtkarteFixture = null;

    public function mqttProvisionieren(array $buendel, string $countryCode, string $deviceId): array
    {
        return ($this->provisionierung)();
    }

    public function erneuern(array $buendel, bool $erzwingen = false): array
    {
        return $this->rotation === null ? $buendel : ($this->rotation)($buendel, $erzwingen);
    }

    public function anmelden(string $konto, string $passwort, string $region): array
    {
        return ($this->login)();
    }

    public function geraete(array $buendel): array
    {
        if ($this->vorGeraeteliste !== null) {
            ($this->vorGeraeteliste)();
        }
        if ($this->geraetelisteFehler) {
            $e = new RoboHubFehler('Offline-Fixture: Anmeldung abgelaufen');
            $e->anmeldungNoetig = true;
            throw $e;
        }
        return $this->geraeteliste;
    }

    protected function http(string $method, string $path, string $token = '', ?array $body = null,
        array $zusatzHeader = [], bool $einmaligerPost = false): array
    {
        $this->httpAufrufe++;
        if ($this->leseFixture !== null) {
            return ($this->leseFixture)($method, $path, $token, $body, $einmaligerPost);
        }
        if ($method === 'POST') {
            $this->steuerPosts++;
            $this->steuerRahmen[] = $body['data'];
            $daten = '';
        } elseif ($path === '/users/self') {
            $daten = ['userId' => 'fixture-user'];
        } else {
            $daten = $this->shadowStatus ?? ['deviceId' => 'fixture-e20', 'connected' => true, 'state' => 'charging',
                'parentState' => 'sleep', 'cleanMissionState' => 'no_cleaning_mission', 'batteryLevel' => 73,
                'fanLevel' => 3, 'waterLevel' => 2, 'deviceFault' => []];
            if ($this->vorShadowAntwort !== null) {
                ($this->vorShadowAntwort)();
            }
        }
        return ['status' => 200, 'response' => json_encode(['errorCode' => 0, 'data' => $daten], JSON_THROW_ON_ERROR)];
    }

    protected function verlaufAbrufen(string $token, array $body): array
    {
        return ($this->verlaufFixture)($token, $body);
    }

    protected function gesamtkarteAbrufen(string $token, string $deviceId, string $userId): array
    {
        return ($this->gesamtkarteFixture)($token, $deviceId, $userId);
    }

    protected function partitionAbrufen(string $deviceId, string $sn8, string $userId): array
    {
        $this->partitionAbrufe++;
        if ($this->partitionen === []) {
            throw new RuntimeException('Offline-Fixture: Partition fehlt');
        }
        return array_shift($this->partitionen);
    }
}

class EurekaKontotestGeraet extends RoboHubGeraet
{
    public $vorBefehl = null;

    public function ReloadForm(): void {}

    protected function frageKonto(array $anfrage): array
    {
        if ($anfrage['Aktion'] === 'befehl' && $this->vorBefehl !== null) {
            ($this->vorBefehl)();
        }
        return parent::frageKonto($anfrage);
    }
}

(static function (): void {
    $eurekaAlt = [];
    foreach (['INST', 'NAMEN', 'SKRIPTE', 'CONNECTS', 'ERZEUGT', 'GELOESCHT'] as $name) {
        $eurekaAlt[$name] = $GLOBALS[$name] ?? [];
    }
    $alteFabrikVorhanden = array_key_exists('robohubTreiberFabrik', $GLOBALS);
    $alteFabrik = $GLOBALS['robohubTreiberFabrik'] ?? null;
    $alterAdmin = $GLOBALS['TEST_ADMIN'] ?? true;
    $alterBenutzer = $GLOBALS['TEST_USER'] ?? '@fixture-admin';
    $treiberE = new EurekaKontotestTreiber();
    $GLOBALS['TEST_SEMAPHORE'] = [];
    $GLOBALS['robohubTreiberFabrik'] = static function (string $marke) use ($alteFabrik, $treiberE) {
        if ($marke === 'eureka') {
            return $treiberE;
        }
        return is_callable($alteFabrik) ? $alteFabrik($marke) : new RoboHubDreame();
    };
    $altesVerzeichnis = getenv('ROBOHUB_EUREKA_SECRET_DIR');
    $alterSchluessel = getenv('ROBOHUB_EUREKA_MASTER_KEY');
    $fixtureVerzeichnis = sys_get_temp_dir() . '/robohub-eureka-account-' . bin2hex(random_bytes(8));

try {
    if (!mkdir($fixtureVerzeichnis, 0700) || !chmod($fixtureVerzeichnis, 0700)) {
        throw new RuntimeException('Eureka-Konto-Fixture-Verzeichnis fehlt');
    }
    putenv('ROBOHUB_EUREKA_SECRET_DIR=' . $fixtureVerzeichnis);
    putenv('ROBOHUB_EUREKA_MASTER_KEY=' . base64_encode(str_repeat("\x5a", 32)));

    $clientKey = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
    $csr = $clientKey === false ? false : openssl_csr_new(['commonName' => 'fixture-client.invalid'], $clientKey, ['digest_alg' => 'sha256']);
    $clientCert = $csr === false ? false : openssl_csr_sign($csr, null, $clientKey, 2, ['digest_alg' => 'sha256']);
    $clientCertPem = ''; $clientKeyPem = '';
    if ($clientCert === false || !openssl_x509_export($clientCert, $clientCertPem) ||
        !openssl_pkey_export($clientKey, $clientKeyPem)) {
        throw new RuntimeException('Eureka-Konto-Fixture-Zertifikat fehlt');
    }
    $clientInfo = openssl_x509_parse($clientCert, false);
    $clientFp = openssl_x509_fingerprint($clientCert, 'sha256');

    $serverCa = null; $serverFp = null;
    $zertifikatOrte = openssl_get_cert_locations();
    $caVerzeichnis = is_string($zertifikatOrte['default_cert_dir'] ?? null)
        ? $zertifikatOrte['default_cert_dir'] : '';
    foreach ($caVerzeichnis !== '' ? (glob($caVerzeichnis . '/*.pem') ?: []) : [] as $caDatei) {
        $pem = file_get_contents($caDatei);
        $fp = is_string($pem) && openssl_x509_read($pem) !== false
            ? openssl_x509_fingerprint($pem, 'sha256') : false;
        if (!is_string($pem) || !is_string($fp)) { continue; }
        try {
            RoboHubEurekaMqttProvisioning::serverCaPruefen($pem, [$fp]);
            $serverCa = $pem; $serverFp = $fp; break;
        } catch (Throwable $e) {}
    }
    if (!is_string($serverCa) || !is_string($serverFp) || !is_array($clientInfo) || !is_string($clientFp)) {
        throw new RuntimeException('Eureka-Konto-Fixture-CA fehlt');
    }

    $kontoName = 'mqtt-fixture@example.invalid';
    $bindung = hash('sha256', 'eureka-account-v1|' . $kontoName);
    $store = RoboHubEurekaCredentialStore::ausUmgebung();
    $store->speichern($bindung, [
        'host' => 'fixture-broker.invalid', 'port' => 8883, 'authType' => 2,
        'certificate' => $clientCertPem, 'privateKey' => $clientKeyPem,
        'fingerprint' => strtolower($clientFp), 'gueltigBis' => (int)$clientInfo['validTo_time_t'],
    ], 'robohub-eureka-12345678-1234-4123-8123-123456789abc', 'robohub_eureka_' . str_repeat('d', 32));
    $store->brokerFreigeben($bindung, $serverCa, $serverFp,
        RoboHubEurekaMqttProvisioning::BROKER_FREIGABE);

    $socket = new FakeEurekaMqttSocket(37620);
    $socket->status = IS_ACTIVE;
    $kontoE = new EurekaKontotestKonto(37621);
    $kontoE->Create();
    $kontoE->props['Hersteller'] = 'eureka';
    $kontoE->props['Region'] = 'eu';
    $kontoE->props['Konto'] = $kontoName;
    $kontoE->props['Echtzeit'] = true;
    $kontoE->parent = $socket;
    $socket->konto = $kontoE;
    $geraet = ['id' => 'fixture-e20', 'modell' => 'E20 Evo Plus', 'klasse' => RoboHubModell::KLASSE_SAUGER,
        'roh' => ['deviceId' => 'fixture-e20', 'product' => [
            'productId' => 'fixture-product', 'productModel' => 'E20 Evo Plus', 'sn8' => '750Y0015',
            'protoVersion' => 0, 'platform' => 'robozone',
            'plugin' => ['name' => 'T0xB8_750Y0015.zip', 'versionName' => '2.5.4'],
        ]]];
    $kontoE->WriteAttributeString('Buendel', json_encode(['region' => 'eu', 'access_token' => 'fixture-access', 'refresh_token' => 'fixture-refresh']));
    $kontoE->WriteAttributeString('BuendelRevision', 'fixture-revision-a');
    $kontoE->WriteAttributeString('EurekaCredentialBindung', $bindung);
    $kontoE->WriteAttributeBoolean('EurekaCredentialVorhanden', true);
    $kontoE->WriteAttributeBoolean('EurekaMqttLokalGesperrt', false);
    $kontoE->WriteAttributeString('Geraete', json_encode([$geraet]));
    $treiberE->geraeteliste = [$geraet];
    $skripteAusfuehren = static function (): void {
        while ($GLOBALS['SKRIPTE'] !== []) {
            $skript = array_shift($GLOBALS['SKRIPTE']);
            eval($skript);
        }
    };
    $GLOBALS['SKRIPTE'] = [];
    $kontoE->ApplyChanges();
    check('asynchroner Socket-Auftrag enthält weder privaten Schlüssel noch Clientzertifikat',
        $GLOBALS['SKRIPTE'] !== [] && !str_contains(implode('', $GLOBALS['SKRIPTE']), base64_encode($clientKeyPem)) &&
        !str_contains(implode('', $GLOBALS['SKRIPTE']), base64_encode($clientCertPem)));
    $kontoE->MessageSink(time(), $socket->InstanceID, IM_CHANGESTATUS, [IS_ACTIVE]);
    $kontoE->VerbindungPruefen();
    check('aktiver Parent vor Konfigurationsübernahme erhält kein CONNECT', $socket->pakete === []);
    $skripteAusfuehren();
    check('Socket-ApplyChanges lässt synchrone Statusmeldung noch nicht senden',
        $socket->pakete === [] && $socket->socketZustaende === [false, true]);
    $kontoE->VerbindungPruefen();

    $typen = array_column($socket->pakete, 'typ');
    $sitzung = json_decode($kontoE->GetBuffer('EurekaMqttSitzung'), true);
    check('synchrones CONNACK/SUBACK: genau ein CONNECT und ein SUBSCRIBE, Sitzung bereit',
        count(array_filter($typen, fn(int $t): bool => $t === RoboHubMqtt::CONNECT)) === 1 &&
        count(array_filter($typen, fn(int $t): bool => $t === RoboHubMqtt::SUBSCRIBE)) === 1 &&
        ($sitzung['zustand'] ?? null) === 'bereit' &&
        preg_match('/\A[a-f0-9]{32}\z/D', (string)($sitzung['generation'] ?? '')) === 1);

    $kontoE->MessageSink(time(), $socket->InstanceID, IM_CHANGESTATUS, [IS_ACTIVE]);
    check('wiederholte Parent-Bereitschaft sendet keinen zweiten CONNECT',
        count(array_filter(array_column($socket->pakete, 'typ'), fn(int $t): bool => $t === RoboHubMqtt::CONNECT)) === 1);

    $generation = $sitzung['generation'];
    $rotationen = 0;
    $parallelGesperrt = false;
    $treiberE->rotation = static function (array $alt, bool $erzwingen) use ($kontoE, &$rotationen, &$parallelGesperrt): array {
        $rotationen++;
        $parallel = $kontoE->ForwardData(json_encode(['Aktion' => 'geraete', 'Neu' => true]));
        $parallelGesperrt = str_contains($parallel, 'belegt');
        return array_replace($alt, ['access_token' => 'fixture-access-rotated', 'refresh_token' => 'fixture-refresh-rotated']);
    };
    $kontoE->Erneuern();
    $treiberE->rotation = null;
    check('Erneuerung serialisiert parallelen Aufruf und speichert das neue Bündel',
        $parallelGesperrt && $rotationen === 1 && str_contains($kontoE->ReadAttributeString('Buendel'), 'fixture-access-rotated'));
    $GLOBALS['TEST_SEMAPHORE']['RoboHubKonto_' . $kontoE->InstanceID] = true;
    $treiberE->rotation = static function () use (&$rotationen): array { $rotationen++; return []; };
    $kontoE->Erneuern();
    unset($GLOBALS['TEST_SEMAPHORE']['RoboHubKonto_' . $kontoE->InstanceID]);
    $treiberE->rotation = null;
    check('fehlgeschlagener Semaphore-Erwerb führt zu keiner Erneuerung', $rotationen === 1);
    $nachRotation = json_decode($kontoE->GetBuffer('EurekaMqttSitzung'), true);
    check('reguläre Cloud-Tokenrotation erhält mTLS-Sitzung und Generation',
        ($nachRotation['generation'] ?? null) === $generation &&
        count(array_filter(array_column($socket->pakete, 'typ'), fn(int $t): bool => $t === RoboHubMqtt::CONNECT)) === 1);

    mqttVomServer($kontoE, "\x20\x02\x00\x00");
    mqttVomServer($kontoE, "\x90\x03\x00\x01\x00");
    $nachVerspaetet = json_decode($kontoE->GetBuffer('EurekaMqttSitzung'), true);
    check('verspätete CONNACK/SUBACK-Rückrufe verändern die fertige Generation nicht',
        ($nachVerspaetet['generation'] ?? null) === $generation &&
        ($nachVerspaetet['zustand'] ?? null) === 'bereit' &&
        count(array_filter(array_column($socket->pakete, 'typ'), fn(int $t): bool => $t === RoboHubMqtt::CONNECT)) === 1);

    $gebundenerBefehl = new ReflectionMethod($kontoE, 'eurekaBefehlGebunden');
    $stale = $geraet; $stale['modell'] = 'Fixture stale model';
    $staleAbgelehnt = false;
    try { $gebundenerBefehl->invoke($kontoE, $stale, ['Befehl' => 'start', 'Parameter' => []]); }
    catch (RoboHubFehler $e) { $staleAbgelehnt = str_contains($e->getMessage(), 'Gerätebindung'); }
    $kontoE->WriteAttributeString('BuendelRevision', '');
    $sitzungAbgelehnt = false;
    try { $gebundenerBefehl->invoke($kontoE, $geraet, ['Befehl' => 'start', 'Parameter' => []]); }
    catch (RoboHubFehler $e) { $sitzungAbgelehnt = str_contains($e->getMessage(), 'Kontositzung'); }
    $kontoE->WriteAttributeString('BuendelRevision', 'fixture-revision-a');
    check('veraltete Gerätebindung und fehlende Sitzungsrevision sperren vor dem Transport',
        $staleAbgelehnt && $sitzungAbgelehnt);

    $GLOBALS['TEST_ADMIN'] = false;
    $adminGesperrt = false;
    try { $kontoE->EurekaMqttDiagnoseAktivieren(60); }
    catch (RoboHubFehler $e) { $adminGesperrt = str_contains($e->getMessage(), 'Administrator'); }
    $GLOBALS['TEST_ADMIN'] = true;
    $GLOBALS['TEST_USER'] = '@fixture-admin';
    $paketeVorDiagnose = count($socket->pakete);
    $aktiviert = json_decode($kontoE->EurekaMqttDiagnoseAktivieren(60), true);
    $statusPayload = static function (int $arbeit, bool $gueltig = true, string $produkt = 'fixture-product'): string {
        $bytes = array_fill(0, 48, 0);
        $bytes[0] = 0xAA; $bytes[1] = 47; $bytes[2] = 0xB8; $bytes[9] = 4; $bytes[10] = 0x42;
        $bytes[11] = $arbeit; $bytes[15] = 8; $bytes[16] = 2; $bytes[17] = 4; $bytes[18] = 1;
        $bytes[21] = 75; $bytes[22] = 3; $bytes[31] = 0; $bytes[46] = 0;
        $bytes[47] = ((-array_sum(array_slice($bytes, 1, 46))) & 0xFF) ^ ($gueltig ? 0 : 1);
        return json_encode(['version' => 1, 'nonce' => '12345678-1234-4123-8123-123456789abc',
            'productId' => $produkt, 'data' => strtoupper(bin2hex(pack('C*', ...$bytes)))], JSON_THROW_ON_ERROR);
    };
    $topic = RoboHubEurekaMqtt::empfangTopic('fixture-e20');
    mqttVomServer($kontoE, RoboHubMqttTest::publish($topic, $statusPayload(2), 0, 0));
    mqttVomServer($kontoE, RoboHubMqttTest::publish($topic, $statusPayload(11), 0, 0));
    mqttVomServer($kontoE, RoboHubMqttTest::publish($topic, $statusPayload(2), 0, 0));
    $diagnose = json_decode($kontoE->EurekaMqttDiagnoseAuslesen(), true);
    $diagnoseText = json_encode($diagnose, JSON_THROW_ON_ERROR);
    check('administrative passive Diagnose sendet nichts und trennt Störungsereignisse vom Normalring',
        $adminGesperrt && ($aktiviert['aktiv'] ?? false) === true &&
        count($socket->pakete) === $paketeVorDiagnose && count($diagnose['ereignisse'] ?? []) === 1 &&
        !str_contains($diagnoseText, 'fixture-e20') && !str_contains($diagnoseText, 'fixture-product'));
    $GLOBALS['TEST_USER'] = '@unknown';
    $auslesenGesperrt = false;
    try { $kontoE->EurekaMqttDiagnoseAuslesen(); }
    catch (RoboHubFehler $e) { $auslesenGesperrt = str_contains($e->getMessage(), 'Administrator'); }
    $GLOBALS['TEST_USER'] = '@fixture-admin';
    check('Diagnoseauslesung ohne nativen Administratorsitzungskontext bleibt gesperrt', $auslesenGesperrt);

    $connects = static fn(): int => count(array_filter(array_column($socket->pakete, 'typ'),
        static fn(int $typ): bool => $typ === RoboHubMqtt::CONNECT));
    $socket->status = 201;
    $kontoE->MessageSink(time(), $socket->InstanceID, IM_CHANGESTATUS, [201]);
    $kontoE->MessageSink(time(), $socket->InstanceID, IM_CHANGESTATUS, [201]);
    check('Transportabbruch verwirft die Sitzung und plant genau einen Neustart',
        $kontoE->GetBuffer('EurekaMqttBereitschaftRetry') === '1' && $kontoE->GetBuffer('EurekaMqttSitzung') === '');
    $socket->sofortAktiv = false;
    $kontoE->VerbindungPruefen();
    $skripteAusfuehren();
    $kontoE->VerbindungPruefen();
    check('vorübergehend nicht aktiver Parent wartet ohne CONNECT', $connects() === 1 &&
        $kontoE->GetBuffer('EurekaMqttBereitschaftRetry') === '2');
    $socket->status = IS_ACTIVE;
    $kontoE->MessageSink(time(), $socket->InstanceID, IM_CHANGESTATUS, [IS_ACTIVE]);
    check('Transportabbruch wird nach erneutem Schließen und Öffnen wieder verbunden',
        $connects() === 2 && $socket->socketZustaende === [false, true, false, true] &&
        $kontoE->GetBuffer('EurekaMqttBereitschaftRetry') === '');

    $socket->sofortAktiv = true;
    $socket->connack = "\x20\x02\x00\x05";
    $kontoE->EchtzeitNeuVersuchen();
    $skripteAusfuehren();
    $kontoE->VerbindungPruefen();
    $vorRetry = $connects();
    $kontoE->MessageSink(time(), $socket->InstanceID, IM_CHANGESTATUS, [IS_ACTIVE]);
    mqttVomServer($kontoE, "\x20\x02\x00\x00");
    check('synchroner Handshake-Fehler lässt keinen zweiten CONNECT auf demselben Transport zu',
        $connects() === $vorRetry && $kontoE->GetBuffer('EurekaMqttSitzung') === '' &&
        $kontoE->GetBuffer('EurekaMqttBereitschaftRetry') === '1');
    for ($i = 0; $i < 3; $i++) {
        $kontoE->VerbindungPruefen();
        $skripteAusfuehren();
        $kontoE->VerbindungPruefen();
    }
    $kontoE->VerbindungPruefen();
    $kontoE->MessageSink(time(), $socket->InstanceID, IM_CHANGESTATUS, [IS_ACTIVE]);
    check('wiederholte Handshake-Fehler beenden die Versuche nach drei Retries',
        $connects() === $vorRetry + 3 && $kontoE->GetBuffer('EurekaMqttBereitschaftRetry') === '4' &&
        ($kontoE->timers['Verbindung'] ?? -1) === 0);

    $socket->connack = "\x20\x02\x00\x00";
    $kontoE->EchtzeitNeuVersuchen();
    $alterAuftrag = json_decode($kontoE->GetBuffer('EurekaMqttTransport'), true)['generation'];
    $kontoE->EchtzeitNeuVersuchen();
    check('Rückmeldung eines ersetzten Socket-Auftrags wird verworfen',
        !$kontoE->EurekaSocketAuftrag($alterAuftrag, 'fertig'));
    $skripteAusfuehren();
    $kontoE->VerbindungPruefen();
    check('bewusster Neustart nach ausgeschöpftem Budget verbindet genau einmal',
        $connects() === $vorRetry + 4 && $kontoE->GetBuffer('EurekaMqttBereitschaftRetry') === '');

    $raum = new EurekaKontotestGeraet(37622);
    $raum->Create();
    $raum->props['Modell'] = 'E20 Evo Plus';
    $raum->props['GeraetID'] = 'fixture-e20';
    $raum->parent = $kontoE;
    $raum->status = IS_ACTIVE;
    $kontoE->status = IS_ACTIVE;
    $alterSnapshot = $kontoE->ReadAttributeString('Schnappschuss');
    $kontoE->WriteAttributeString('Schnappschuss', json_encode([
        'fixture-e20' => ['modell' => 'E20 Evo Plus', 'p' => ['zeit' => 1]],
        'weiteres-geraet' => ['p' => ['fixture' => true]],
    ]));
    $alt = time();
    $antwort = json_decode($kontoE->ForwardData(json_encode(['Aktion' => 'zustand', 'Geraet' => 'fixture-e20'])), true);
    $schnapp = json_decode($kontoE->ReadAttributeString('Schnappschuss'), true);
    $stand = $schnapp['fixture-e20']['p'];
    check('Eureka-Shadow ersetzt alten Direkt-Cache und erhält den Eintrag eines anderen Geräts',
        $antwort['ok'] && $stand['roh'] === $antwort['daten']['roh'] && $stand['zeit'] >= $alt &&
        $stand['deviceId'] === 'fixture-e20' && $stand['online'] === true &&
        $stand['statusquelle']['quelle'] === 'shadow-get' && $schnapp['weiteres-geraet']['p']['fixture'] === true);
    $kontoE->WriteAttributeString('Schnappschuss', $alterSnapshot);

    $altesBuendel = $kontoE->ReadAttributeString('Buendel');
    $base64url = static fn(string $json): string => rtrim(strtr(base64_encode($json), '+/', '-_'), '=');
    $token = $base64url('{"alg":"none"}') . '.' . $base64url(json_encode(['exp' => time() + 600])) . '.fixture';
    $diagnoseBuendel = json_encode(['region' => 'eu', 'access_token' => $token]);
    $kontoE->WriteAttributeString('Buendel', $diagnoseBuendel);
    $abrufe = [];
    $leseantwort = static fn(mixed $daten): array => ['status' => 200, 'response' => json_encode(
        ['errorCode' => 0, 'deviceId' => 'fixture-e20', 'data' => $daten], JSON_THROW_ON_ERROR)];
    $erpAntwort = static function (string $frame, string $nonce, array $aussen = [], array $innen = []): array {
        return ['status' => 200, 'requestNonce' => $nonce, 'response' => json_encode($aussen + [
            'errorCode' => '0', 'msg' => 'success', 'reason' => 'success', 'data' => $innen + [
                'nonce' => str_repeat('Ab+', 21) . '=', 'requestNonce' => $nonce, 'productId' => 'fixture-product',
                'deviceId' => 'fixture-e20', 'data' => $frame, 'version' => 1,
            ],
        ], JSON_THROW_ON_ERROR)];
    };
    $treiberE->leseFixture = static function ($method, $path, $zugang, $body, $einmalig) use (&$abrufe, $leseantwort, $erpAntwort): array {
        $abrufe[] = [$method, $path, $zugang, $body, $einmalig];
        return match ($body['data'] ?? null) {
            'AA0CB800000000000003320601' => $erpAntwort(
                RoboHubEurekaProtokoll::rahmen([0x32, 6, 0x80, 0x20, 0x0A, 0x10], 3), str_repeat('1a', 16)),
            'AA0CB8000000000000033208FF' => $erpAntwort(
                RoboHubEurekaProtokoll::rahmen([0x32, 8, 1, 3, 2, 4, 3, 0], 3), str_repeat('2b', 16)),
            default => $leseantwort(['userId' => 'fixture-user']),
        };
    };
    $report = json_decode($kontoE->EurekaLesediagnose($raum->InstanceID, 'B2', true), true);
    check('B2 nutzt zwei feste ERP-Lese-POSTs und dekodiert Fähigkeiten und Etagenstatus',
        $report['faehigkeiten']['autoSyncFloorName'] && $report['faehigkeiten']['mapsavesupport'] &&
        $report['etagenstatus']['relatedFloor'] === 3 && $report['etagenstatus']['floorCount'] === 2 &&
        $report['etagenstatus']['multfloor_switch'] === 1 && count($abrufe) === 2 &&
        $abrufe[0] === ['POST', '/devices/commands/fixture-e20', $token,
            ['data' => 'AA0CB800000000000003320601', 'waitTimeoutInSeconds' => 5], true] &&
        $abrufe[1] === ['POST', '/devices/commands/fixture-e20', $token,
            ['data' => 'AA0CB8000000000000033208FF', 'waitTimeoutInSeconds' => 5], true]);
    $treiberE->verlaufFixture = static function ($zugang, $body) use (&$abrufe): array {
        $abrufe[] = ['verlauf', $zugang, $body];
        return ['status' => 200, 'response' => json_encode(['errorCode' => '0', 'msg' => 'ok',
            'uri' => '/v2/app2pro/m7/clean/record/year/get', 'data' => [
                'size' => '2', 'totalsize' => '2', 'total' => ['area' => '22', 'count' => '2', 'worktime' => '45'],
                'list' => [
                    ['tid' => 'fixture-order', 'mapUrl' => 'https://fixture.invalid/private',
                        'roomName' => 'fixture-room', 'roomInfo' => 'fixture-info', 'privateField' => 'fixture-private'],
                    ['tid' => 'fixture-order2', 'roomName' => 'fixture-room2'],
                ],
            ]], JSON_THROW_ON_ERROR)];
    };
    $bericht = $kontoE->EurekaLesediagnose($raum->InstanceID, 'Verlauf', true);
    check('Verlauf verwendet zugeordnetes Benutzerkonto und meldet ausschließlich erlaubte Feldnamen',
        $abrufe[2] === ['GET', '/users/self', $token, null, false] &&
        $abrufe[3] === ['verlauf', $token, ['deviceId' => 'fixture-e20', 'userId' => 'fixture-user',
            'end_month' => gmdate('Y-m-01'), 'record_from' => 1, 'record_to' => 2]] &&
        json_decode($bericht, true)['eintraege'] === 2 &&
        json_decode($bericht, true)['erkannteFelder'] === ['tid', 'mapUrl', 'roomName', 'roomInfo'] &&
        !str_contains($bericht, 'fixture-') && $kontoE->ReadAttributeString('Buendel') === $diagnoseBuendel &&
        $kontoE->ReadAttributeString('Schnappschuss') === $alterSnapshot);

    $abgelehnt = static function (callable $aufruf): bool {
        try { $aufruf(); } catch (RoboHubFehler $e) { return true; }
        return false;
    };
    $vorher = count($abrufe);
    $GLOBALS['TEST_ADMIN'] = false;
    $keinAdmin = $abgelehnt(fn() => $kontoE->EurekaLesediagnose($raum->InstanceID, 'B2', true));
    $GLOBALS['TEST_ADMIN'] = true;
    check('Lesediagnose sperrt ohne Administrator, Freigabe und eindeutige Geräteinstanz vor I/O',
        $keinAdmin && $abgelehnt(fn() => $kontoE->EurekaLesediagnose($raum->InstanceID, 'B2', false)) &&
        $abgelehnt(fn() => $kontoE->EurekaLesediagnose($kontoE->InstanceID, 'B2', true)) &&
        count($abrufe) === $vorher);
    $versuche = 0;
    $treiberE->leseFixture = static function () use (&$versuche): array {
        $versuche++;
        return ['status' => 401, 'response' => ''];
    };
    check('401 beendet B2 vor zweitem POST ohne Tokenrotation',
        $abgelehnt(fn() => $kontoE->EurekaLesediagnose($raum->InstanceID, 'B2', true)) &&
        $versuche === 1 && $kontoE->ReadAttributeString('Buendel') === $diagnoseBuendel);
    $frame = RoboHubEurekaProtokoll::rahmen([0x32, 6, 0, 0x20, 2, 0], 3);
    foreach ([
        'fremdes Gerät' => '{"errorCode":0,"deviceId":"anderes","data":"' . $frame . '"}',
        'doppelte Datenfelder' => '{"errorCode":0,"data":"","d\u0061ta":"' . $frame . '"}',
        'falscher Unterbefehl' => $leseantwort(RoboHubEurekaProtokoll::rahmen([0x32, 8, 1, 23, 2, 4, 1], 3))['response'],
        'defekte Prüfsumme' => $leseantwort(substr($frame, 0, -2) . '00')['response'],
        'mehrdeutiger Rahmen' => $leseantwort([$frame, $frame])['response'],
    ] as $fall => $roh) {
        check('B2 verwirft ' . $fall, $abgelehnt(fn() => RoboHubEurekaLesediagnose::b8Antwort(
            ['status' => 200, 'response' => $roh], 'fixture-e20', 6)));
    }
    $nonce = str_repeat('ab', 16);
    $erpLesen = static fn(array $antwort): array => RoboHubEurekaLesediagnose::b8Antwort(
        $antwort, 'fixture-e20', 6, 'fixture-product');
    $doppelt = $erpAntwort($frame, $nonce);
    $doppelt['response'] = str_replace('"requestNonce":', '"request\\u004eonce":null,"requestNonce":', $doppelt['response']);
    foreach ([
        'fremde Anfrage-Nonce' => $erpAntwort($frame, $nonce, [], ['requestNonce' => str_repeat('ac', 16)]),
        'fehlende Transport-Nonce' => array_diff_key($erpAntwort($frame, $nonce), ['requestNonce' => true]),
        'doppelte Anfrage-Nonce' => $doppelt,
        'widersprüchliche Fehlermeldung' => $erpAntwort($frame, $nonce, ['reason' => 'failure']),
        'widersprüchliches Codefeld' => $erpAntwort($frame, $nonce, ['code' => 1]),
        'unerwartete Version' => $erpAntwort($frame, $nonce, [], ['version' => '1']),
        'fremdes Gerät' => $erpAntwort($frame, $nonce, [], ['deviceId' => 'anderes']),
        'fremdes Produkt' => $erpAntwort($frame, $nonce, [], ['productId' => 'anderes']),
        'weiterer Rahmenzweig' => $erpAntwort($frame, $nonce, [], ['result' => $frame]),
        'defekte Prüfsumme' => $erpAntwort(substr($frame, 0, -2) . '00', $nonce),
        'falscher Unterbefehl' => $erpAntwort(RoboHubEurekaProtokoll::rahmen([0x32, 8, 1, 3, 2, 4, 3], 3), $nonce),
    ] as $fall => $roh) {
        check('B2-ERP-Hülle verwirft ' . $fall, $abgelehnt(fn() => $erpLesen($roh)));
    }
    check('B2 behält direkte Hex- und verschachtelte Bytearray-Antworten bei',
        $erpLesen($leseantwort($frame)) === $erpLesen($erpAntwort($frame, $nonce)) &&
        $erpLesen($leseantwort(['data' => array_values(unpack('C*', hex2bin($frame)))])) ===
        $erpLesen($erpAntwort($frame, $nonce)));
    check('Verlauf akzeptiert leere Liste und prüft jeden Eintrag im angeforderten Bereich',
        RoboHubEurekaLesediagnose::verlaufAntwort($leseantwort(['list' => []]), 'fixture-e20')['eintraege'] === 0 &&
        $abgelehnt(fn() => RoboHubEurekaLesediagnose::verlaufAntwort(
            $leseantwort(['list' => [['tid' => 'fixture'], ['deviceId' => 'fremd']]]), 'fixture-e20')) &&
        $abgelehnt(fn() => RoboHubEurekaLesediagnose::verlaufAntwort(
            $leseantwort(['list' => array_fill(0, 3, (object)[])]), 'fixture-e20')));
    $bereichsfehler = '';
    try {
        RoboHubEurekaLesediagnose::verlaufAntwort(['status' => 200, 'response' => json_encode([
            'errorCode' => '1', 'msg' => 'Invalid start number or end number of records', 'nonce' => 'fixture-nonce',
        ], JSON_THROW_ON_ERROR)], 'fixture-e20');
    } catch (RoboHubFehler $e) {
        $bereichsfehler = $e->getMessage();
    }
    check('Verlauf unterscheidet den bestätigten Bereichsfehler von einer allgemeinen Ablehnung',
        $bereichsfehler === 'Eureka: Verlaufsdienst hat den angeforderten Eintragsbereich abgelehnt.');

    $versuche = 0;
    $revision = $kontoE->ReadAttributeString('BuendelRevision');
    $treiberE->leseFixture = static function () use (&$versuche, $kontoE, $leseantwort, $frame): array {
        $versuche++;
        $kontoE->WriteAttributeString('BuendelRevision', 'fixture-wechsel');
        return $leseantwort($frame);
    };
    check('Sitzungswechsel verwirft den ersten B2-Befund und verhindert den zweiten POST',
        $abgelehnt(fn() => $kontoE->EurekaLesediagnose($raum->InstanceID, 'B2', true)) && $versuche === 1);
    $kontoE->WriteAttributeString('BuendelRevision', $revision);
    $treiberE->leseFixture = null;
    $treiberE->verlaufFixture = null;
    $kontoE->WriteAttributeString('Buendel', $altesBuendel);
    $partitionUmgebung = getenv('ROBOHUB_EUREKA_PARTITION_TOKEN');
    putenv('ROBOHUB_EUREKA_PARTITION_TOKEN');
    $raum->ApplyChanges();
    ob_start();
    $raum->RequestAction('EurekaAuswahlReinigen', 1);
    $nativeSperre = ob_get_clean();
    $abrufeVorSperre = $treiberE->httpAufrufe;
    $partitionenVorSperre = $treiberE->partitionAbrufe;
    $raumlisteGesperrt = $raum->RaeumeLaden();
    $raumstartGesperrt = $raum->RaeumeReinigen('7');
    $kachelFn = new ReflectionMethod($raum, 'kachelDaten');
    $gesperrteKachel = json_decode($kachelFn->invoke($raum, false, ''), true);
    check('fehlender Partition-Token: klare Rückmeldung in nativer Aktion, Formular, Variable und Kachel, kein Herstellerversuch',
        str_contains($nativeSperre, 'Partition-Token') && str_contains($raumlisteGesperrt, 'Partition-Token') &&
        str_contains($raumstartGesperrt, 'Partition-Token') && str_contains($raum->GetValue('EurekaRaumstatus'), 'Partition-Token') &&
        str_contains($raum->GetConfigurationForm(), 'Partition-Token') && !str_contains($raum->GetConfigurationForm(), 'ROBO_RaeumeLaden') &&
        $gesperrteKachel['raeume'] === [] && str_contains($gesperrteKachel['raumHinweis'], 'Partition-Token') &&
        $treiberE->httpAufrufe === $abrufeVorSperre && $treiberE->partitionAbrufe === $partitionenVorSperre);
    putenv('ROBOHUB_EUREKA_PARTITION_TOKEN=offline-fixture');
    $raumAntwort = static function (bool $tausch = false, string $raster = "\x07\x2a\x07\x2a"): array {
        $geometrie = $tausch ? '7 1 0 1 1 42 0 0 0 1' : '7 0 0 0 1 42 1 0 1 1';
        $daten = 'map_zone 0 0 0 0 1 1 2 ' . $geometrie . ' ' . base64_encode(gzcompress($raster));
        return ['status' => 200, 'response' => json_encode(['errorCode' => 0, 'data' => $daten,
            'roomNameInfo' => '{"7":"Fixture A","42":"Fixture B"}'], JSON_THROW_ON_ERROR)];
    };
    $treiberE->partitionen = [$raumAntwort()];
    $geladen = $raum->RaeumeLaden();
    $auswahl = $raum->ReadAttributeString('EurekaPartition');
    $kachelBindung = RoboHubEurekaRaeume::auswahlbindung(json_decode($auswahl, true) ?: []);
    check('Gerätemodul lädt und speichert die ursprüngliche Partitionsbindung',
        str_starts_with($geladen, '✅') && $kachelBindung !== '');
    $getAlt = $_GET;
    $raum->props['WebBedienung'] = true;
    $raum->WriteAttributeString('WebSchluessel', 'fixture-hook-key');
    $_GET = ['cmd' => 'RaeumeLaden', 'key' => 'fixture-wrong-key'];
    $treiberE->partitionen = [['status' => 403, 'response' => 'fixture-response-must-stay-private']];
    ob_start();
    $raum->ProcessHookData();
    $abgewiesen = json_decode(ob_get_clean(), true);
    check('Kachel kann Räume nur mit dem gültigen WebHook-Schlüssel neu laden',
        ($abgewiesen['ok'] ?? null) === false && count($treiberE->partitionen) === 1);
    $_GET['key'] = 'fixture-hook-key';
    ob_start();
    $raum->ProcessHookData();
    $abgewiesen = ob_get_clean();
    $fehler = json_decode($abgewiesen, true);
    $_GET = $getAlt;
    check('abgelehnter Partitionszugriff wird verständlich angezeigt und lässt Konto und letzte Raumzuordnung intakt',
        ($fehler['ok'] ?? null) === false && str_contains($fehler['text'], 'Berechtigung') &&
        str_contains($fehler['daten']['raumLadefehler'], 'Partition-Token') && !str_contains($abgewiesen, 'fixture-response-must-stay-private') &&
        $raum->ReadAttributeString('EurekaPartition') === $auswahl && $kontoE->ReadAttributeString('Buendel') !== '' &&
        str_contains($raum->GetValue('EurekaRaumstatus'), 'Berechtigung') && $treiberE->steuerPosts === 0);
    $treiberE->partitionen = [$raumAntwort()];
    $raum->RequestAction('RaeumeLaden', 0);
    $kachelNachLaden = json_decode($kachelFn->invoke($raum, false, ''), true);
    check('Räume in der nativen Kachel neu laden, Fehler zurücksetzen und das Auftragslimit melden',
        $kachelNachLaden['raeumeNeuLaden'] && $kachelNachLaden['raumLimit'] === 10 &&
        $kachelNachLaden['raumLadefehler'] === '' && $raum->ReadAttributeString('EurekaPartition') === $auswahl);

    $treiberE->partitionen = array_fill(0, 4, $raumAntwort(true));
    $partitionsAbrufe = $treiberE->partitionAbrufe;
    $text = $raum->RaeumeReinigenMit('7', 0, 3, 1);
    $einfach = $raum->RaeumeReinigen('7');
    $raum->RequestAction('Raum', 7);
    $raum->RequestAction('Raeume', '7@' . $kachelBindung);
    check('geänderte Geometrie blockiert Skript, Aktionsvariable und Kachel vor jedem Steuerungs-POST',
        str_contains($text, 'Raumidentität hat sich geändert') && str_contains($einfach, 'Raumidentität hat sich geändert') &&
        $treiberE->steuerPosts === 0 && $treiberE->partitionAbrufe === $partitionsAbrufe + 4 && $raum->ReadAttributeString('EurekaPartition') === $auswahl);
    $treiberE->partitionen = [$raumAntwort(true)];
    $abruf = new ReflectionMethod($raum, 'ladeRaeume');
    $abruf->invoke($raum);
    check('automatisches Laden bindet alte Auswahl nicht an geänderte Geometrie',
        $raum->ReadAttributeString('EurekaPartition') === $auswahl);
    $treiberE->partitionen = [$raumAntwort(raster: "\x2a\x07\x2a\x07")];
    $text = $raum->RaeumeReinigenMit('7', 0, 3, 1);
    check('reine Rasteränderung erlaubt im Gerätemodul genau einen Steuerungs-POST',
        str_starts_with($text, '📤') && $treiberE->steuerPosts === 1);
    $treiberE->partitionen = [$raumAntwort(true), $raumAntwort(true)];
    $raum->vorBefehl = static function () use ($raum): void {
        $raum->vorBefehl = null;
        $raum->RaeumeLaden();
    };
    $text = $raum->RaeumeReinigenMit('7', 0, 3, 1);
    check('parallel abgeschlossene Raumaktualisierung ersetzt die begonnene Skriptauswahl nicht',
        str_contains($text, 'Raumidentität hat sich geändert') && $treiberE->steuerPosts === 1 &&
        $raum->ReadAttributeString('EurekaPartition') !== $auswahl);
    $treiberE->partitionen = [$raumAntwort(true)];
    $raum->RaeumeLaden();
    $raum->RequestAction('Raeume', '7@' . $kachelBindung);
    check('alte Kachelauswahl bleibt auch nach manuellem Neuladen gesperrt',
        $treiberE->steuerPosts === 1 && $treiberE->partitionen === []);

    $getAlt = $_GET;
    $raum->props['WebBedienung'] = true;
    $raum->WriteAttributeString('WebSchluessel', 'fixture-hook-key');
    $_GET = ['cmd' => 'Raeume', 'wert' => '7|0|3|1@' . $kachelBindung, 'key' => 'fixture-hook-key'];
    ob_start();
    $raum->ProcessHookData();
    $webAntwort = json_decode(ob_get_clean(), true);
    $_GET = $getAlt;
    check('eigenständige Kachel weist die alte Raumauswahl ebenfalls zurück',
        ($webAntwort['ok'] ?? null) === false && $treiberE->steuerPosts === 1);

    $bedienung = new EurekaKontotestGeraet(37624);
    $bedienung->Create();
    $bedienung->props['Modell'] = 'E20 Evo Plus';
    $bedienung->props['GeraetID'] = 'fixture-e20';
    $bedienung->parent = $kontoE;
    $bedienung->ApplyChanges();
    $bedienung->WriteAttributeInteger('RaeumeStand', time());
    $treiberE->shadowStatus = ['id' => 'fixture-e20', 'state' => 'charging', 'parentState' => 'charging',
        'cleanMissionState' => 'no_cleaning_mission', 'batteryLevel' => 98, 'deviceFault' => new stdClass(),
        'fanLevel' => '2', 'waterLevel' => '0'];
    $treiberE->geraeteliste = [array_replace($geraet, ['verbindungEmpfangen' => time(),
        'roh' => $geraet['roh'] + ['connected' => true]])];
    $mqttSitzung = $kontoE->GetBuffer('EurekaMqttSitzung');
    $mqttTransport = $kontoE->GetBuffer('EurekaMqttTransport');
    $mqttStand = json_decode($kontoE->ReadAttributeString('Mqtt'), true);
    $mqttStand['seit'] -= 60;
    $kontoE->WriteAttributeString('Mqtt', json_encode($mqttStand));
    $paketeVorher = $socket->pakete;
    $socketVorher = $socket->socketZustaende;
    $liste = json_decode($kontoE->ForwardData(json_encode(['Aktion' => 'geraete', 'Neu' => true])), true);
    $kontoE->ApplyChanges();
    $kontoE->VerbindungPruefen();
    $skripteAusfuehren();
    $kontoE->VerbindungPruefen();
    $bedienung->Aktualisieren();
    mqttVomServer($kontoE, RoboHubMqttTest::publish($topic, $statusPayload(2), 0, 0));
    $mqttDanach = json_decode($kontoE->ReadAttributeString('Mqtt'), true);
    check('Gerätelistenmetadaten, ApplyChanges, Timer, Cloud und MQTT lassen die Sitzung bestehen',
        $liste['ok'] && $mqttSitzung === $kontoE->GetBuffer('EurekaMqttSitzung') &&
        $mqttTransport === $kontoE->GetBuffer('EurekaMqttTransport') && $socketVorher === $socket->socketZustaende &&
        $paketeVorher === $socket->pakete && ($mqttDanach['seit'] ?? null) === $mqttStand['seit'] &&
        ($mqttDanach['anzahl'] ?? 0) === $mqttStand['anzahl'] + 1);
    check('frisches Gerät hat gemeinsame Befehle und Bedienparameter mit unbekannter Teppichauswahl',
        json_decode($bedienung->ReadAttributeString('Befehle'), true) ===
            [RoboHubModell::BEFEHL_START, RoboHubModell::BEFEHL_PAUSE, RoboHubModell::BEFEHL_STATION] &&
        (variable($bedienung->InstanceID, 'Befehl')['action'] ?? false) &&
        $bedienung->GetValue('Saugstufe') === 2 && $bedienung->GetValue('Wassermenge') === 0 &&
        $bedienung->GetValue('Reinigungsmodus') === 0 && $bedienung->GetValue('Durchgaenge') === 1 &&
        $bedienung->GetValue('Teppichmodus') === -1);
    $vorRahmenfehler = $GLOBALS['OBJ'];
    mqttVomServer($kontoE, RoboHubMqttTest::publish($topic, $statusPayload(11, false), 0, 0));
    check('abgelehnter Fehlerrahmen verändert keine Gerätevariable und erhöht den Statuszähler nicht',
        $vorRahmenfehler === $GLOBALS['OBJ'] &&
        json_decode($kontoE->ReadAttributeString('Mqtt'), true)['anzahl'] === $mqttDanach['anzahl']);
    $kontoE->VerbindungPruefen();
    $skripteAusfuehren();
    $kontoE->VerbindungPruefen();
    $kontoE->diagnoseSpeicherfehler = true;
    mqttVomServer($kontoE, RoboHubMqttTest::publish($topic, $statusPayload(4), 0, 0));
    $kontoE->diagnoseSpeicherfehler = false;
    check('nach Rahmen- und Diagnosefehler wird gültiger Status ohne CONNECT, SUBSCRIBE oder Socket-Neustart übernommen',
        $kontoE->diagnoseFehlerzahl === 1 && $socket->pakete === $paketeVorher && $socket->socketZustaende === $socketVorher &&
        $kontoE->GetBuffer('EurekaMqttSitzung') === $mqttSitzung &&
        $kontoE->GetBuffer('EurekaMqttTransport') === $mqttTransport &&
        $bedienung->GetValue('Zustand') === RoboHubModell::ZUSTAND_LAEDT &&
        json_decode($kontoE->ReadAttributeString('Mqtt'), true)['anzahl'] === $mqttDanach['anzahl'] + 1);
    $onlineListe = $treiberE->geraeteliste;
    $treiberE->geraeteliste[0]['verbindungEmpfangen'] = time() - RoboHubEurekaZustand::MAX_STATUSALTER_S - 1;
    $kontoE->ForwardData(json_encode(['Aktion' => 'geraete', 'Neu' => true]));
    $bedienung->Aktualisieren();
    $kachelOnline = static function (RoboHubGeraet $geraet): ?bool {
        return json_decode(end($geraet->visu), true, 32, JSON_THROW_ON_ERROR)['erreichbar'];
    };
    check('Shadow ohne connected und veraltete Geräteliste behalten frischen MQTT-Online-Nachweis',
        $bedienung->GetValue('Erreichbar') === true && $kachelOnline($bedienung) === true &&
        $bedienung->GetTimerInterval('EurekaErreichbarkeit') > 0);
    $postsVorErreichbarkeit = $treiberE->steuerPosts;
    $treiberE->geraeteliste[0]['roh']['connected'] = false;
    $treiberE->geraeteliste[0]['verbindungEmpfangen'] = time();
    $antwort = $bedienung->Starten();
    check('Online-Anzeige per MQTT erteilt keine Befehlsfreigabe bei aktueller Offline-Geräteliste',
        str_contains($antwort, 'Erreichbarkeit nicht bestätigt') && $bedienung->GetValue('Erreichbar') === true &&
        $treiberE->steuerPosts === $postsVorErreichbarkeit);
    $treiberE->shadowStatus['connected'] = false;
    $bedienung->Aktualisieren();
    check('explizit offline im Shadow hat Vorrang vor früherem oder gleichzeitigem MQTT-Status',
        $bedienung->GetValue('Erreichbar') === false && $kachelOnline($bedienung) === false);
    unset($treiberE->shadowStatus['connected']);
    $bedienung->Aktualisieren();
    check('Shadow ohne Online-Angabe verdrängt einen gültigen Offline-Nachweis nicht',
        $kachelOnline($bedienung) === false);
    $nachweis = json_decode($bedienung->GetBuffer('EurekaErreichbarkeit'), true, 8, JSON_THROW_ON_ERROR);
    $nachweis['zeit'] -= 2;
    $nachweis['bis'] -= 2;
    $bedienung->SetBuffer('EurekaErreichbarkeit', json_encode($nachweis, JSON_THROW_ON_ERROR));
    mqttVomServer($kontoE, RoboHubMqttTest::publish($topic, $statusPayload(2), 0, 0));
    $bedienung->Aktualisieren();
    check('neuerer gültiger MQTT-Status bestätigt Erreichbarkeit erneut',
        $bedienung->GetValue('Erreichbar') === true && $kachelOnline($bedienung) === true);
    $nachweis = json_decode($bedienung->GetBuffer('EurekaErreichbarkeit'), true, 8, JSON_THROW_ON_ERROR);
    $nachweis['zeit'] -= RoboHubEurekaZustand::MAX_STATUSALTER_S + 1;
    $nachweis['bis'] = time() - 1;
    $bedienung->SetBuffer('EurekaErreichbarkeit', json_encode($nachweis, JSON_THROW_ON_ERROR));
    $bedienung->RequestAction('EurekaErreichbarkeit', 0);
    $bedienung->Aktualisieren();
    check('abgelaufener Online-Nachweis wird ohne neue Meldung unbekannt, auch bei weiterlaufendem Cloud-Abruf',
        $bedienung->GetValue('Erreichbar') === false && $kachelOnline($bedienung) === null &&
        $bedienung->GetTimerInterval('EurekaErreichbarkeit') === 0 &&
        json_decode($bedienung->GetActivity(), true)['validUntil'] === 0);
    // Produktion im Schlaf: MQTT-Status etwa alle zehn Minuten, Shadow ohne connected,
    // persistierte Geräteliste älter als das 120-s-Fenster.
    $treiberE->geraeteliste = $onlineListe;
    $kontoE->WriteAttributeInteger('GeraeteStand', time() - 7 * 86400);
    $shadowVorher = $treiberE->shadowStatus;
    $treiberE->shadowStatus = array_replace($shadowVorher, ['state' => 'ERP_model', 'parentState' => 'sleep',
        'cleanMissionState' => 'no_cleaning_mission', 'batteryLevel' => 100]);
    $listenAbrufe = 0;
    $treiberE->vorGeraeteliste = static function () use (&$listenAbrufe, $treiberE): void {
        $listenAbrufe++;
        $treiberE->geraeteliste[0]['verbindungEmpfangen'] = time() - 2;
    };
    $bedienung->Aktualisieren();
    $nachweis = json_decode($bedienung->GetBuffer('EurekaErreichbarkeit'), true, 8, JSON_THROW_ON_ERROR);
    $bedienung->Aktualisieren();
    $mqttAktuell = json_decode($kontoE->ReadAttributeString('Mqtt'), true);
    check('Eureka-Snapshot bleibt für lokale Diagnose erhalten, ohne Rohdaten im automatischen Debug',
        str_contains($bedienung->Rohdaten(), 'batteryLevel') &&
        !array_filter($bedienung->debug, static fn(string $zeile): bool => str_starts_with($zeile, 'Rohdaten:')));
    check('regulärer Shadow-Abruf erneuert die alte Geräteliste einmal und bestätigt den schlafenden E20',
        $listenAbrufe === 1 && $bedienung->GetValue('Akku') === 100 && $kachelOnline($bedienung) === true &&
        $nachweis['zeit'] === $treiberE->geraeteliste[0]['verbindungEmpfangen'] &&
        $mqttAktuell['anzahl'] === $mqttDanach['anzahl'] + 2 && $treiberE->steuerPosts === $postsVorErreichbarkeit &&
        $kontoE->GetBuffer('EurekaMqttSitzung') === $mqttSitzung);
    $kontoE->WriteAttributeInteger('GeraeteStand', time() - RoboHubEurekaZustand::MAX_STATUSALTER_S);
    $treiberE->shadowStatus['connected'] = false;
    $bedienung->Aktualisieren();
    check('explizit offline im Shadow braucht keine Liste und bleibt offline',
        $listenAbrufe === 1 && $kachelOnline($bedienung) === false);
    unset($treiberE->shadowStatus['connected']);
    $treiberE->geraeteliste[0]['roh']['connected'] = false;
    $bedienung->Aktualisieren();
    check('eine aufgefrischte Offline-Geräteliste erzeugt keinen Online-Nachweis',
        $listenAbrufe === 2 && $bedienung->GetValue('Erreichbar') === false);
    $treiberE->vorGeraeteliste = null;
    $treiberE->shadowStatus = $shadowVorher;
    $treiberE->geraeteliste = $onlineListe;
    $kontoE->ForwardData(json_encode(['Aktion' => 'geraete', 'Neu' => true]));

    $meldeziel = new FakeSocket(37625);
    $meldeziel->modul = '{3565B1F2-8F7B-4311-A4B6-1BF1D868F39E}'; // WebFront
    $bedienung->props['Meldeziele'] = json_encode([['Ziel' => $meldeziel->InstanceID]]);
    $bedienung->Aktualisieren();
    check('bestätigt fehlerfreier Shadow löst keine Benachrichtigung aus', $meldeziel->gesendet === []);
    $treiberE->shadowStatus['deviceFault'] = [3, 4];
    $bedienung->Aktualisieren();
    check('Herstellerwarnung erscheint als Meldung und belegt keinen Störungsversand',
        $bedienung->GetValue('Meldung') === 'Wassertank leer' && $meldeziel->gesendet === []);
    mqttVomServer($kontoE, RoboHubMqttTest::publish($topic, $statusPayload(11), 0, 0));
    $ersteStoerung = $bedienung->GetValue('LetzteStoerungZeitpunkt');
    check('MQTT-Störung erzeugt eine gemeinsame WebFront-Meldung und einen historischen Zeitpunkt',
        count($meldeziel->gesendet) === 1 && $meldeziel->gesendet[0]['ziel'] === $bedienung->InstanceID &&
        str_contains($meldeziel->gesendet[0]['text'], 'Ursache unbekannt') && $ersteStoerung > 0);
    $treiberE->shadowStatus['deviceFault'] = [1, 3];
    $bedienung->Aktualisieren();
    $fehlertext = $bedienung->GetValue('LetzteStoerung');
    check('Cloud-Präzisierung erhält den historischen Beginn und meldet dieselbe laufende Störung nicht erneut',
        count($meldeziel->gesendet) === 1 && $fehlertext !== '' && !str_contains($fehlertext, 'Ursache unbekannt') &&
        $bedienung->GetValue('LetzteStoerungZeitpunkt') === $ersteStoerung &&
        $bedienung->GetValue('Meldung') === '');
    $treiberE->shadowStatus['deviceFault'] = [3, 4];
    $bedienung->Aktualisieren();
    check('Warnung nach Störung ist keine Entwarnung und überschreibt die letzte Störung nicht',
        count($meldeziel->gesendet) === 1 && $bedienung->GetValue('Fehler') === $fehlertext);
    $treiberE->shadowStatus['deviceFault'] = [1, 3];

    // Neustart: nur Properties und Attribute übernehmen, flüchtige Puffer neu anlegen.
    $neustart = new EurekaKontotestGeraet($bedienung->InstanceID);
    $neustart->props = $bedienung->props;
    $neustart->attrs = $bedienung->attrs;
    $neustart->parent = $kontoE;
    $neustart->Create();
    $ersterBeginn = $ersteStoerung - 10;
    $neustart->WriteAttributeInteger('LetzteStoerungZeitpunkt', $ersterBeginn);
    $neustart->ApplyChanges();
    $neustart->Aktualisieren();
    check('Geräteneustart stellt Historie wieder her und meldet die laufende Störung nicht erneut',
        $neustart->GetValue('LetzteStoerungZeitpunkt') === $ersterBeginn &&
        $neustart->GetValue('LetzteStoerung') === $fehlertext && count($meldeziel->gesendet) === 1);
    unset($treiberE->shadowStatus['deviceFault']);
    $neustart->Aktualisieren();
    mqttVomServer($kontoE, RoboHubMqttTest::publish($topic, $statusPayload(2), 0, 0));
    check('fehlender Cloud-Fehlerbefund und normaler MQTT-Arbeitsstatus entwarnen nicht',
        $neustart->ReadAttributeString('GemeldeterFehler') === $fehlertext && count($meldeziel->gesendet) === 1);
    $treiberE->shadowStatus['deviceFault'] = new stdClass();
    $neustart->Aktualisieren();
    check('bestätigte Entwarnung erhält die Historie und löst keine Meldung aus',
        $neustart->ReadAttributeString('GemeldeterFehler') === '' &&
        $neustart->GetValue('LetzteStoerungZeitpunkt') === $ersterBeginn && count($meldeziel->gesendet) === 1);
    mqttVomServer($kontoE, RoboHubMqttTest::publish($topic, $statusPayload(11), 0, 0));
    check('dieselbe Störung nach Entwarnung meldet erneut mit neuem Zeitpunkt',
        count($meldeziel->gesendet) === 2 && $neustart->GetValue('LetzteStoerungZeitpunkt') > $ersterBeginn);
    $bedienung = $neustart;

    $postsVorher = $treiberE->steuerPosts;
    $auswahl = ['Saugstufe' => 3, 'Wassermenge' => 2, 'Reinigungsmodus' => 2, 'Durchgaenge' => 3, 'Teppichmodus' => 1];
    foreach ($auswahl as $ident => $wert) {
        $bedienung->RequestAction($ident, $wert);
    }
    $treiberE->shadowStatus['fanLevel'] = '1';
    for ($i = 0; $i < 2; $i++) {
        $bedienung->Aktualisieren();
        mqttVomServer($kontoE, RoboHubMqttTest::publish($topic, $statusPayload(2), 0, 0));
    }
    $erhalten = true;
    foreach ($auswahl as $ident => $wert) {
        $erhalten = $erhalten && $bedienung->GetValue($ident) === $wert &&
            (variable($bedienung->InstanceID, $ident)['action'] ?? false);
    }
    check('wiederholte Cloud- und MQTT-Abrufe erhalten Sollwerte und gemeinsame Aktionen',
        $erhalten && $treiberE->steuerPosts === $postsVorher + 1 &&
        end($treiberE->steuerRahmen) === RoboHubEurekaProtokoll::teppichmodus(1) &&
        $bedienung->GetValue('Akku') === 75 && $bedienung->GetValue('Erreichbar') === true);
    $postsVorher = $treiberE->steuerPosts;
    foreach ([
        ['charging', 'charging', 'no_cleaning_mission', RoboHubModell::BEFEHL_START, RoboHubEurekaProtokoll::start(3, 2, 8)],
        ['ERP_model', 'sleep', 'no_cleaning_mission', RoboHubModell::BEFEHL_START, RoboHubEurekaProtokoll::start(3, 2, 8)],
        ['cleaning', 'cleaning', 'have_cleaning_mission', RoboHubModell::BEFEHL_PAUSE, RoboHubEurekaProtokoll::pause()],
        ['pause', 'cleaning', 'have_cleaning_mission', RoboHubModell::BEFEHL_START, RoboHubEurekaProtokoll::fortsetzen()],
        ['sleep_pause', 'sleep', 'have_cleaning_mission', RoboHubModell::BEFEHL_START, RoboHubEurekaProtokoll::fortsetzen()],
        ['cleaning', 'cleaning', 'have_cleaning_mission', RoboHubModell::BEFEHL_STATION, RoboHubEurekaProtokoll::station()],
    ] as $i => [$state, $parentState, $cleanMissionState, $befehl, $rahmen]) {
        $treiberE->shadowStatus = array_replace($treiberE->shadowStatus, compact('state', 'parentState', 'cleanMissionState'));
        $bedienung->RequestAction('Befehl', $befehl);
        check('gemeinsame Befehl-Variable: ' . RoboHubModell::BEFEHLSNAMEN[$befehl] . ' bei ' . $state,
            $treiberE->steuerPosts === $postsVorher + $i + 1 && end($treiberE->steuerRahmen) === $rahmen);
    }
    $revision = $kontoE->ReadAttributeString('BuendelRevision');
    $treiberE->vorShadowAntwort = static function () use ($kontoE): void {
        $kontoE->WriteAttributeString('BuendelRevision', 'fixture-abgeloest');
    };
    $abgeloest = $bedienung->Anhalten();
    check('während des Shadow-Abrufs abgelöste Revision blockiert den Steuerungs-POST',
        str_contains($abgeloest, 'Kontositzung wurde geändert') && $treiberE->steuerPosts === $postsVorher + 6);
    $kontoE->WriteAttributeString('BuendelRevision', $revision);
    $treiberE->vorShadowAntwort = null;
    $treiberE->shadowStatus = array_replace($treiberE->shadowStatus, ['state' => 'charging', 'parentState' => 'charging',
        'cleanMissionState' => 'no_cleaning_mission']);
    $treiberE->partitionen = [$raumAntwort(), $raumAntwort()];
    $raumliste = $bedienung->RaeumeLaden();
    $raumstart = $bedienung->RaeumeReinigen('7');
    check('gemeinsame Raumreinigung verwendet die erhaltenen Parameter einschließlich Durchgängen',
        str_starts_with($raumliste, '✅') && str_starts_with($raumstart, '📤') &&
        $treiberE->steuerPosts === $postsVorher + 7 &&
        end($treiberE->steuerRahmen) === RoboHubEurekaProtokoll::raumstart(3, 2, [['id' => 7, 'durchgaenge' => 3]]));
    $kachel = json_decode($kachelFn->invoke($bedienung, false, ''), true);
    check('Kachel führt jeden der fünf Eureka-Parameter einmal auf und gibt Räume zur Auswahl frei',
        array_column($kachel['einstellungen'], 'id') === ['Reinigungsmodus', 'Saugstufe', 'Wassermenge', 'Durchgaenge', 'Teppichmodus'] &&
        $kachel['eureka'] && $kachel['raumHinweis'] === '' && count($kachel['raeume']) === 2);

    $nativeAntwort = static function (array $namen): array {
        $geometrie = [];
        foreach (array_keys($namen) as $position => $id) {
            $geometrie[] = "$id $position 0 $position 1";
        }
        $raster = pack('C*', ...array_keys($namen));
        $daten = 'map_zone 0 0 0 0 ' . (count($namen) - 1) . ' 1 ' . count($namen) .
            ' ' . implode(' ', $geometrie) . ' ' . base64_encode(gzcompress($raster . $raster));
        return ['status' => 200, 'response' => json_encode(['errorCode' => 0, 'data' => $daten,
            'roomNameInfo' => json_encode((object)$namen, JSON_THROW_ON_ERROR)], JSON_THROW_ON_ERROR)];
    };
    $namen = [];
    foreach (range(1, 11) as $id) {
        $namen[$id] = 'Fixture-Raum ' . (12 - $id);
    }
    $bedienung->WriteAttributeInteger('RaeumeStand', 0);
    $treiberE->partitionen = [$raumAntwort()];
    $bedienung->Aktualisieren();
    check('regulärer Geräteabruf lädt fällige Räume automatisch und stellt native Schalter bereit',
        $treiberE->partitionen === [] && variable($bedienung->InstanceID, 'EurekaRaumID42')['name'] === 'Fixture B');

    $treiberE->partitionen = [$nativeAntwort($namen), $nativeAntwort($namen)];
    ob_start();
    $bedienung->RequestAction('EurekaRaeumeAktualisieren', 1);
    $nativeListe = ob_get_clean();
    $schalterId = IPS_GetObjectIDByIdent('EurekaRaumID1', $bedienung->InstanceID);
    check('native Aktualisierung übernimmt alle Raumvariablen und entfernt weggefallene IDs',
        str_starts_with($nativeListe, '✅') && $schalterId !== false &&
        IPS_GetName($schalterId) === $namen[1] && variable($bedienung->InstanceID, 'EurekaRaumID11')['action'] &&
        variable($bedienung->InstanceID, 'EurekaRaumID42') === null &&
        variable($bedienung->InstanceID, 'EurekaRaumDurchgaenge') === null);
    foreach (['Flaeche', 'Dauer'] as $ident) {
        [$name, $typ, , , $pos] = RoboHubModell::FELDER[$ident];
        $bedienung->MaintainVariable($ident, $name, $typ, '', $pos, true);
    }
    $raumfolge = ['Raum', 'EurekaRaumstatus', 'Durchgaenge', 'EurekaRaeumeAktualisieren'];
    foreach (range(1, 11) as $id) {
        $raumfolge[] = 'EurekaRaumID' . $id;
    }
    $raumfolge[] = 'EurekaAuswahlReinigen';
    foreach ($raumfolge as $ident) {
        IPS_SetPosition(IPS_GetObjectIDByIdent($ident, $bedienung->InstanceID), 40);
    }
    array_unshift($treiberE->partitionen, $nativeAntwort($namen));
    $bedienung->RaeumeLaden();
    $objekte = array_filter($GLOBALS['OBJ'], static fn(array $o): bool => ($o['parent'] ?? 0) === $bedienung->InstanceID);
    $pos = array_column($objekte, 'pos', 'ident');
    asort($pos, SORT_NUMERIC);
    check('WebFront gruppiert den gesamten Raumbereich ohne Statusvariablen und sortiert IDs numerisch',
        array_slice(array_keys($pos), -count($raumfolge)) === $raumfolge &&
        array_values(array_intersect_key($pos, array_flip($raumfolge))) === range($pos['Raum'], $pos['EurekaAuswahlReinigen']) &&
        $pos['Flaeche'] === RoboHubModell::FELDER['Flaeche'][4] &&
        $pos['Dauer'] === RoboHubModell::FELDER['Dauer'][4]);
    $postsVorAuswahl = $treiberE->steuerPosts;
    foreach (range(1, 10) as $id) {
        $bedienung->RequestAction('EurekaRaumID' . $id, true);
    }
    ob_start();
    $bedienung->RequestAction('EurekaRaumID11', true);
    $zuViele = ob_get_clean();
    $bedienung->RequestAction('EurekaRaumID10', false);
    $bedienung->RequestAction('EurekaRaumID11', true);
    check('native Schalter wählen lokal bis zu zehn Räume und lassen sich wieder abwählen',
        str_starts_with($zuViele, '⛔') && !$bedienung->GetValue('EurekaRaumID10') && $bedienung->GetValue('EurekaRaumID11') &&
        $treiberE->steuerPosts === $postsVorAuswahl && count($treiberE->partitionen) === 1);
    $bedienung->RequestAction('EurekaAuswahlReinigen', 1);
    ob_start();
    $bedienung->RequestAction('EurekaAuswahlReinigen', 1);
    $leer = ob_get_clean();
    $zehnRaeume = array_map(static fn(int $id): array => ['id' => $id, 'durchgaenge' => 3], [...range(1, 9), 11]);
    check('native Auswahl startet zehn Räume genau einmal mit den gemeinsamen Parametern',
        $treiberE->steuerPosts === $postsVorAuswahl + 1 && $treiberE->partitionen === [] &&
        end($treiberE->steuerRahmen) === RoboHubEurekaProtokoll::raumstart(3, 2, $zehnRaeume) &&
        str_starts_with($leer, '⛔') && !$bedienung->GetValue('EurekaRaumID1') && !$bedienung->GetValue('EurekaRaumID11'));

    $bedienung->RequestAction('EurekaRaumID1', true);
    $bedienung->RequestAction('EurekaRaumID11', true);
    $namen[1] = 'Fixture umbenannt';
    unset($namen[11]);
    $treiberE->partitionen = [$nativeAntwort($namen)];
    ob_start();
    $bedienung->RequestAction('EurekaAuswahlReinigen', 1);
    $alteZuordnung = ob_get_clean();
    check('native Mehrraumauswahl sendet bei geänderter Partition keinen Steuerungs-POST',
        str_contains($alteZuordnung, 'Raumidentität hat sich geändert') && $treiberE->steuerPosts === $postsVorAuswahl + 1);
    $bedienung->RequestAction('EurekaRaumID1', true);
    $treiberE->partitionen = [$nativeAntwort($namen)];
    $bedienung->RaeumeLaden();
    check('neue Partition verwirft die native Auswahl, benennt bestehende Objekte um und entfernt alte Schalter',
        !$bedienung->GetValue('EurekaRaumID1') && IPS_GetName($schalterId) === $namen[1] &&
        IPS_GetObjectIDByIdent('EurekaRaumID1', $bedienung->InstanceID) === $schalterId &&
        variable($bedienung->InstanceID, 'EurekaRaumID11') === null);
    putenv($partitionUmgebung === false ? 'ROBOHUB_EUREKA_PARTITION_TOKEN' : 'ROBOHUB_EUREKA_PARTITION_TOKEN=' . $partitionUmgebung);
    $treiberE->shadowStatus = null;

    require __DIR__ . '/test-eureka-gesamtkarte.inc.php';

    $altesAbo = json_decode($kontoE->GetBuffer('EurekaMqttSitzung'), true)['subscribeId'];
    $socket->sofortSuback = false;
    $kontoE->EchtzeitNeuVersuchen();
    $skripteAusfuehren();
    $kontoE->VerbindungPruefen();
    $wartet = $kontoE->GetBuffer('EurekaMqttSitzung');
    $neuesAbo = json_decode($wartet, true)['subscribeId'];
    mqttVomServer($kontoE, "\x90\x03" . pack('nC', $altesAbo, 0));
    $altesIgnoriert = $wartet === $kontoE->GetBuffer('EurekaMqttSitzung');
    mqttVomServer($kontoE, "\x90\x03" . pack('nC', $neuesAbo, 0));
    check('SUBACK eines früheren Abonnements verändert die wartende neue Sitzung nicht',
        $altesAbo !== $neuesAbo && $altesIgnoriert &&
        json_decode($kontoE->GetBuffer('EurekaMqttSitzung'), true)['zustand'] === 'bereit');
    $socket->sofortSuback = true;

    $zustandVorBindungsfehler = $bedienung->GetValue('Zustand');
    mqttVomServer($kontoE, RoboHubMqttTest::publish($topic, $statusPayload(11, false, 'fixture-fremd'), 0, 0));
    check('abweichende Produktbindung bleibt auch bei defektem Rahmen ein Sitzungsfehler',
        $zustandVorBindungsfehler === $bedienung->GetValue('Zustand') &&
        $kontoE->GetBuffer('EurekaMqttSitzung') === '' &&
        json_decode($kontoE->GetBuffer('EurekaMqttTransport'), true)['phase'] === 'neustart');

    $socket->connack = null;
    $kontoE->EchtzeitNeuVersuchen();
    $skripteAusfuehren();
    $kontoE->VerbindungPruefen();
    $vorTimeout = $connects();
    $kontoE->VerbindungPruefen();
    $handshake = json_decode($kontoE->GetBuffer('EurekaMqttTransport'), true);
    $handshake['handshakeBis'] = microtime(true) - 1;
    $kontoE->SetBuffer('EurekaMqttTransport', json_encode($handshake));
    $kontoE->VerbindungPruefen();
    check('fehlender CONNACK wartet bis zum Handshake-Timeout und plant einen Neustart',
        $vorTimeout === $connects() && $kontoE->GetBuffer('EurekaMqttSitzung') === '' &&
        $kontoE->GetBuffer('EurekaMqttBereitschaftRetry') === '1');

    $socket->tlsUebernahme = false;
    $kontoE->EchtzeitNeuVersuchen();
    $skripteAusfuehren();
    $kontoE->MessageSink(time(), $socket->InstanceID, IM_CHANGESTATUS, [IS_ACTIVE]);
    check('aktiver Socket mit abweichender TLS-Konfiguration erhält kein CONNECT',
        $connects() === $vorTimeout && $kontoE->GetBuffer('EurekaMqttSitzung') === '' &&
        $kontoE->GetBuffer('EurekaMqttBereitschaftRetry') === '1');

    $kontoE->props['Echtzeit'] = false;
    $kontoE->ApplyChanges();
    $skripteAusfuehren();
    check('geschlossener Eureka-Socket gibt Zertifikat und privaten Schlüssel frei',
        !$socket->config['Open'] && !$socket->config['UseCertificate'] && $socket->config['Certificate'] === '' &&
        $socket->config['PrivateKey'] === '' && json_decode($kontoE->GetConfigurationForParent(), true) === ['Open' => false]);

    $kontoE->props['Echtzeit'] = true;
    $socket->tlsUebernahme = true;
    $kontoE->EchtzeitNeuVersuchen();
    $skripteAusfuehren();
    check('Eureka-Socket erhält bei gültiger Freigabe erneut seine Clientidentität',
        $socket->config['PrivateKey'] === base64_encode($clientKeyPem));
    $kontoE->props['Hersteller'] = 'dreame';
    $kontoE->ApplyChanges();
    $skripteAusfuehren();
    check('Herstellerwechsel widerruft Credential, trennt die Kontositzung und leert die Clientidentität',
        $store->status($bindung)['vorhanden'] === false && $socket->config['PrivateKey'] === '' &&
        $socket->config['Certificate'] === '' && !$socket->config['UseCertificate'] &&
        $kontoE->ReadAttributeString('Buendel') === '' &&
        $kontoE->GetBuffer('EurekaMqttSitzung') === '');
    $lebenszyklus = new RoboHubKonto(37623);
    $lebenszyklus->Create();
    $lebenszyklus->props['Hersteller'] = 'eureka';
    $lebenszyklus->props['Konto'] = 'life-fixture@example.invalid';
    $lebenszyklus->props['Echtzeit'] = false;
    $lebenszyklus->ApplyChanges();
    $sitzungSetzen = static function (string $token) use ($lebenszyklus): void {
        $lebenszyklus->WriteAttributeString('Buendel', json_encode(['access_token' => $token, 'refresh_token' => 'fixture-refresh']));
        $lebenszyklus->WriteAttributeString('BuendelRevision', $token);
        $lebenszyklus->WriteAttributeString('EurekaCredentialBindung',
            hash('sha256', 'eureka-account-v1|' . $lebenszyklus->props['Konto']));
    };
    $sitzungSetzen('fixture-provisioning');
    $fixtureZugang = ['host' => 'fixture-broker.invalid', 'port' => 8883, 'authType' => 2,
        'certificate' => $clientCertPem, 'privateKey' => $clientKeyPem,
        'fingerprint' => strtolower($clientFp), 'gueltigBis' => (int)$clientInfo['validTo_time_t']];
    $bestaetigung = RoboHubEurekaMqttProvisioning::FREIGABE;
    $fixtureBindung = $lebenszyklus->ReadAttributeString('EurekaCredentialBindung');
    $GLOBALS['TEST_ADMIN'] = false;
    $abgewiesen = $lebenszyklus->EurekaMqttProvisionieren(true, $bestaetigung);
    check('MQTT-Provisionierung, Brokerfreigabe und Widerruf erfordern eine Administratorsitzung',
        str_contains($abgewiesen, 'angemeldeten Administrator') &&
        str_contains($lebenszyklus->EurekaMqttBrokerFreigeben($serverCa, $serverFp, RoboHubEurekaMqttProvisioning::BROKER_FREIGABE), 'angemeldeten Administrator') &&
        str_contains($lebenszyklus->EurekaMqttWiderrufen(), 'angemeldeten Administrator'));
    $GLOBALS['TEST_ADMIN'] = true;
    $treiberE->provisionierung = static function () use ($lebenszyklus, $fixtureZugang): array {
        $lebenszyklus->EurekaMqttWiderrufen();
        return $fixtureZugang;
    };
    $verspaetet = $lebenszyklus->EurekaMqttProvisionieren(true, $bestaetigung);
    check('Widerruf während Provisionierung bleibt bei verspäteter Antwort wirksam',
        str_contains($verspaetet, 'widerrufen oder ersetzt') && !$store->status($fixtureBindung)['vorhanden'] &&
        $lebenszyklus->ReadAttributeBoolean('EurekaMqttLokalGesperrt'));
    $treiberE->provisionierung = static fn(): array => $fixtureZugang;
    $provisioniert = $lebenszyklus->EurekaMqttProvisionieren(true, $bestaetigung);
    check('Provisionierung legt erst nach gültiger Kontoprüfung ein gesperrtes Profil ab',
        str_starts_with($provisioniert, '✅') && $store->status($fixtureBindung)['vorhanden'] &&
        !$store->status($fixtureBindung)['freigegeben']);
    $freigabe = $lebenszyklus->EurekaMqttBrokerFreigeben($serverCa, $serverFp, RoboHubEurekaMqttProvisioning::BROKER_FREIGABE);
    check('bestätigte Brokerfreigabe aktiviert nur das Profil des gebundenen Kontos',
        str_starts_with($freigabe, '✅') && $store->status($fixtureBindung)['freigegeben']);
    $lebenszyklus->EurekaMqttWiderrufen();

    $sitzungSetzen('fixture-logout');
    $treiberE->rotation = static function (array $alt) use ($lebenszyklus): array {
        $lebenszyklus->Abmelden();
        return array_replace($alt, ['access_token' => 'fixture-discard']);
    };
    $lebenszyklus->Erneuern();
    check('Logout während Timer-Erneuerung verwirft das verspätete Ergebnis', $lebenszyklus->ReadAttributeString('Buendel') === '');

    $sitzungSetzen('fixture-before-lock');
    $GLOBALS['TEST_SEMAPHORE_VOR_ENTER'] = static function (string $name) use ($lebenszyklus): void {
        if ($name === 'RoboHubKonto_' . $lebenszyklus->InstanceID) {
            unset($GLOBALS['TEST_SEMAPHORE_VOR_ENTER']);
            $lebenszyklus->Abmelden();
        }
    };
    $rotationenNachLoeschung = 0;
    $treiberE->rotation = static function (array $alt) use (&$rotationenNachLoeschung): array {
        $rotationenNachLoeschung++;
        return $alt;
    };
    $lebenszyklus->Erneuern();
    check('vor Sperrerwerb gelöschtes Bündel wird nicht als Fallback benutzt',
        $rotationenNachLoeschung === 0 && $lebenszyklus->ReadAttributeString('Buendel') === '');

    $sitzungSetzen('fixture-old-account');
    $bei401 = (new ReflectionMethod($lebenszyklus, 'treiber'))->invoke($lebenszyklus)->beiUnauthorized;
    $erzwungen = false;
    $treiberE->rotation = static function (array $alt, bool $erzwingen) use ($lebenszyklus, &$erzwungen): array {
        $erzwungen = $erzwingen;
        $lebenszyklus->props['Konto'] = 'life-other@example.invalid';
        $lebenszyklus->ApplyChanges();
        return array_replace($alt, ['access_token' => 'fixture-discard-401']);
    };
    $verworfen = false;
    try { $bei401('fixture-old-account'); }
    catch (RoboHubFehler $e) { $verworfen = str_contains($e->getMessage(), 'geändert'); }
    check('Kontowechsel während GET-401-Rotation verwirft das verspätete Ergebnis',
        $erzwungen && $verworfen && $lebenszyklus->ReadAttributeString('Buendel') === '');

    $treiberE->rotation = null;
    $lebenszyklus->props['Passwort'] = 'fixture-login';
    $treiberE->login = static function () use ($treiberE, $lebenszyklus): array {
        $treiberE->login = static fn(): array => ['access_token' => 'fixture-new-login', 'refresh_token' => 'fixture-new-refresh'];
        $lebenszyklus->Anmelden();
        return ['access_token' => 'fixture-old-login', 'refresh_token' => 'fixture-old-refresh'];
    };
    $altLogin = $lebenszyklus->Anmelden();
    check('verspäteter Abschluss der älteren Anmeldung überschreibt die neuere Sitzung nicht',
        str_contains($altLogin, 'abgelöst') && str_contains($lebenszyklus->ReadAttributeString('Buendel'), 'fixture-new-login'));

    $lebenszyklus->props['Passwort'] = 'fixture-login';
    $treiberE->login = static function () use ($treiberE, $lebenszyklus): array {
        $treiberE->login = static fn(): array => ['access_token' => 'fixture-newer-login', 'refresh_token' => 'fixture-refresh'];
        $lebenszyklus->Anmelden();
        throw new RoboHubFehler('Offline-Fixture: alte Anmeldung fehlgeschlagen');
    };
    $altLogin = $lebenszyklus->Anmelden();
    check('verspäteter Fehler einer älteren Anmeldung ändert die neuere Sitzung nicht',
        str_contains($altLogin, 'abgelöst') && str_contains($lebenszyklus->ReadAttributeString('Buendel'), 'fixture-newer-login') &&
        $lebenszyklus->ReadAttributeString('LetzterFehler') === '');

    $treiberE->login = static function () use ($lebenszyklus): array {
        $lebenszyklus->Abmelden();
        return ['access_token' => 'fixture-late-login'];
    };
    $lebenszyklus->props['Passwort'] = 'fixture-login';
    $altLogin = $lebenszyklus->Anmelden();
    check('Logout während Anmeldung bleibt nach verspätetem Anmeldeergebnis wirksam',
        str_contains($altLogin, 'abgelöst') && $lebenszyklus->ReadAttributeString('Buendel') === '');

    $sitzungSetzen('fixture-old-read');
    $treiberE->vorGeraeteliste = static function () use ($treiberE, $sitzungSetzen): void {
        $treiberE->vorGeraeteliste = null;
        $sitzungSetzen('fixture-current-session');
        $treiberE->geraetelisteFehler = true;
    };
    $alteAntwort = $lebenszyklus->ForwardData(json_encode(['Aktion' => 'geraete', 'Neu' => true]));
    check('verspäteter Geräteabruf-Fehler mit Anmeldepflicht erhält die gültige neuere Sitzung',
        str_contains($alteAntwort, 'abgelaufen') &&
        str_contains($lebenszyklus->ReadAttributeString('Buendel'), 'fixture-current-session') &&
        $lebenszyklus->ReadAttributeString('LetzterFehler') === '');

    $treiberE->rotation = static function () use ($sitzungSetzen): array {
        $sitzungSetzen('fixture-new-after-refresh');
        $e = new RoboHubFehler('Offline-Fixture: alte Rotation abgelaufen');
        $e->anmeldungNoetig = true;
        throw $e;
    };
    $lebenszyklus->Erneuern();
    check('verspäteter Rotationsfehler verwirft die neuere Sitzung nicht',
        str_contains($lebenszyklus->ReadAttributeString('Buendel'), 'fixture-new-after-refresh') &&
        $lebenszyklus->ReadAttributeString('LetzterFehler') === '');

    $frisch = new RoboHubKonto(37625);
    $frisch->Create();
    $frisch->props['Hersteller'] = 'eureka';
    $frisch->props['Konto'] = 'install-fixture@example.invalid';
    $frisch->props['Passwort'] = 'fixture-login';
    $frisch->props['Region'] = 'eu';
    $frisch->ApplyChanges();
    $treiberE->rotation = null;
    $treiberE->login = static fn(): array => ['region' => 'eu', 'access_token' => 'fixture-fresh-access', 'refresh_token' => 'fixture-fresh-refresh'];
    $treiberE->geraetelisteFehler = false;
    $treiberE->geraeteliste = [array_replace($geraet, ['id' => 'fixture-new-e20'])];
    $anmeldung = $frisch->Anmelden();
    $konfigurator = new RoboHubKonfigurator(37626);
    $konfigurator->Create();
    $konfigurator->ApplyChanges();
    $formular = json_decode(konsole($konfigurator->GetConfigurationForm()), true);
    $neuesGeraet = null;
    foreach ($formular['elements'] as $element) {
        foreach ($element['items'] ?? [] as $item) {
            if (($item['type'] ?? '') === 'Configurator') {
                foreach ($item['values'] as $zeile) {
                    $konfig = $zeile['create'][0]['configuration'] ?? [];
                    if (($konfig['GeraetID'] ?? '') === 'fixture-new-e20') { $neuesGeraet = $konfig; }
                }
            }
        }
    }
    check('frische Eureka-Instanz meldet sich an und erstellt den Geräteeintrag ohne provisioniertes MQTT',
        str_starts_with($anmeldung, '✅') && $frisch->props['Passwort'] === '' &&
        json_decode($frisch->GetConfigurationForParent(), true) === ['Open' => false] &&
        ($neuesGeraet['Modell'] ?? '') === 'E20 Evo Plus');
    $vorUpdate = $frisch->ReadAttributeString('Buendel');
    $frisch->ApplyChanges();
    check('erneutes Übernehmen erhält Eureka-Anmeldung, Gerätezuordnung und Konfigurations-Identitäten',
        $vorUpdate !== '' && $frisch->ReadAttributeString('Buendel') === $vorUpdate &&
        str_contains($frisch->GeraeteListe(), 'fixture-new-e20') && $frisch->props['Hersteller'] === 'eureka');

} finally {
    unset($GLOBALS['TEST_SEMAPHORE'], $GLOBALS['TEST_SEMAPHORE_VOR_ENTER']);
    putenv('ROBOHUB_EUREKA_SECRET_DIR' . ($altesVerzeichnis === false ? '' : '=' . $altesVerzeichnis));
    putenv('ROBOHUB_EUREKA_MASTER_KEY' . ($alterSchluessel === false ? '' : '=' . $alterSchluessel));
    @chmod($fixtureVerzeichnis, 0700);
    foreach (glob($fixtureVerzeichnis . '/*') ?: [] as $datei) { @unlink($datei); }
    @rmdir($fixtureVerzeichnis);
    foreach ($eurekaAlt as $name => $wert) { $GLOBALS[$name] = $wert; }
    if ($alteFabrikVorhanden) {
        $GLOBALS['robohubTreiberFabrik'] = $alteFabrik;
    } else {
        unset($GLOBALS['robohubTreiberFabrik']);
    }
    $GLOBALS['TEST_ADMIN'] = $alterAdmin;
    $GLOBALS['TEST_USER'] = $alterBenutzer;
}
})();
