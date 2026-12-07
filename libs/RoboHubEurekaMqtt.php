<?php

declare(strict_types=1);

require_once __DIR__ . '/RoboHubMqtt.php';
require_once __DIR__ . '/RoboHubEurekaProtokoll.php';
require_once __DIR__ . '/RoboHubEurekaZustand.php';
require_once __DIR__ . '/RoboHubEurekaFehler.php';

/** Ausschließlich passiver Eureka-mTLS-MQTT-Empfang. */
final class RoboHubEurekaMqtt
{
    public const KEEPALIVE = 40;
    public const SUBSCRIBE_ID = 1;

    private array $geraete = [];
    private string $zustand = 'getrennt';
    private ?int $erwarteteSubackId = null;

    public function __construct(private readonly int $subscribeId = self::SUBSCRIBE_ID)
    {
        if ($subscribeId < 1 || $subscribeId > 65535) {
            throw new RoboHubFehler('Eureka: MQTT-Paketkennung ist ungültig.');
        }
    }

    public static function socketKonfiguration(array $profil): array
    {
        foreach (['host', 'port', 'ca', 'certificate', 'privateKey'] as $feld) {
            if (!array_key_exists($feld, $profil)) {
                throw new RoboHubFehler('Eureka: MQTT-Transportprofil ist unvollständig.');
            }
        }
        $host = $profil['host'];
        $port = $profil['port'];
        if (!is_string($host) || !preg_match('/\A(?=.{1,253}\z)(?:[A-Za-z0-9](?:[A-Za-z0-9-]{0,61}[A-Za-z0-9])?\.)+[A-Za-z0-9](?:[A-Za-z0-9-]{0,61}[A-Za-z0-9])?\z/D', $host) ||
            !is_int($port) || $port < 1 || $port > 65535) {
            throw new RoboHubFehler('Eureka: MQTT-Brokerziel ist ungültig.');
        }
        foreach (['ca', 'certificate', 'privateKey'] as $feld) {
            if (!is_string($profil[$feld]) || trim($profil[$feld]) === '' || strlen($profil[$feld]) > 32768) {
                throw new RoboHubFehler('Eureka: MQTT-Zertifikatsprofil ist ungültig.');
            }
        }
        $ca = @openssl_x509_read($profil['ca']);
        $cert = @openssl_x509_read($profil['certificate']);
        $key = @openssl_pkey_get_private($profil['privateKey']);
        if ($ca === false || $cert === false || $key === false || !openssl_x509_check_private_key($cert, $key)) {
            throw new RoboHubFehler('Eureka: MQTT-Zertifikatsprofil ist ungültig.');
        }
        return [
            'Host' => $host, 'Port' => $port, 'Open' => false,
            'UseSSL' => true, 'VerifyPeer' => true, 'VerifyHost' => true,
            'CertificateAuthority' => base64_encode($profil['ca']),
            'UseCertificate' => true, 'Certificate' => base64_encode($profil['certificate']),
            'PrivateKey' => base64_encode($profil['privateKey']),
        ];
    }

    public static function empfangTopic(string $deviceId): string
    {
        self::kennung($deviceId);
        return 'device/' . $deviceId . '/up';
    }

    public static function connectPaket(string $clientId): string
    {
        if (!preg_match('/\Arobohub_eureka_[0-9a-f]{32}\z/D', $clientId)) {
            throw new RoboHubFehler('Eureka: MQTT-Client-ID ist ungültig.');
        }
        return RoboHubMqtt::connectOhneZugang($clientId, self::KEEPALIVE);
    }

    public function geraeteBinden(array $geraete): void
    {
        $neu = [];
        foreach ($geraete as $deviceId => $productId) {
            $deviceId = is_int($deviceId) ? (string)$deviceId : $deviceId;
            self::kennung($deviceId);
            self::kennung($productId);
            if (isset($neu[$deviceId])) {
                throw new RoboHubFehler('Eureka: MQTT-Gerätebindung ist mehrdeutig.');
            }
            $neu[$deviceId] = $productId;
        }
        $this->geraete = $neu;
    }

    public function beginnen(string $clientId): string
    {
        if ($this->zustand !== 'getrennt') {
            throw new RoboHubFehler('Eureka: MQTT-CONNECT ist bereits begonnen.');
        }
        if ($this->geraete === []) {
            throw new RoboHubFehler('Eureka: MQTT-Gerätebindung fehlt.');
        }
        $this->zustand = 'warte-connack';
        return self::connectPaket($clientId);
    }

    public function wiederherstellen(array $geraete, string $zustand, ?int $suback): void
    {
        $this->geraeteBinden($geraete);
        if (!(($zustand === 'warte-connack' && $suback === null) ||
            ($zustand === 'warte-suback' && $suback === $this->subscribeId) ||
            ($zustand === 'bereit' && $suback === null))) {
            throw new RoboHubFehler('Eureka: MQTT-Sitzungszustand ist ungültig.');
        }
        $this->zustand = $zustand;
        $this->erwarteteSubackId = $suback;
    }

    /** @return array{ausgehend: string[], daten: ?array} */
    public function paket(array $paket, int $empfangen): array
    {
        if ($paket['typ'] === RoboHubMqtt::CONNACK) {
            if ($this->zustand !== 'warte-connack' || $paket['flags'] !== 0 ||
                RoboHubMqtt::connackCode($paket['body']) !== 0) {
                throw new RoboHubFehler('Eureka: MQTT-CONNACK wurde abgelehnt.');
            }
            $topics = array_map(static fn($id): string => self::empfangTopic((string)$id), array_keys($this->geraete));
            $this->zustand = 'warte-suback';
            $this->erwarteteSubackId = $this->subscribeId;
            return ['ausgehend' => [RoboHubMqtt::subscribe($this->subscribeId, $topics, 0)], 'daten' => null];
        }
        if ($paket['typ'] === RoboHubMqtt::SUBACK) {
            $s = RoboHubMqtt::subackLesen($paket['body']);
            if ($this->zustand !== 'warte-suback' || $paket['flags'] !== 0 ||
                $s['id'] !== $this->erwarteteSubackId || !$s['erfolg'] ||
                count($s['codes']) !== count($this->geraete)) {
                throw new RoboHubFehler('Eureka: MQTT-Abonnement wurde nicht vollständig bestätigt.');
            }
            $this->zustand = 'bereit';
            $this->erwarteteSubackId = null;
            return ['ausgehend' => [], 'daten' => null];
        }
        if ($paket['typ'] === RoboHubMqtt::PUBLISH) {
            if ($this->zustand !== 'bereit') {
                throw new RoboHubFehler('Eureka: MQTT-Status kam vor dem bestätigten Abonnement.');
            }
            $pub = RoboHubMqtt::publishLesen($paket['flags'], $paket['body']);
            if ($pub['qos'] !== 0) {
                throw new RoboHubFehler('Eureka: MQTT-Statusprofil ist unerwartet.');
            }
            $huelle = self::jsonObjekt($pub['payload']);
            $huellenfelder = array_keys($huelle);
            sort($huellenfelder);
            if ($huellenfelder === ['data', 'nonce']) {
                // Unbelegte A3-/Antwortdaten bleiben vollständig gesperrt und werden nicht als Fehlerquelle gedeutet.
                return ['ausgehend' => [], 'daten' => null];
            }
            try {
                $status = self::produktiverEchtzeitStatus($pub['topic'], $pub['payload'], $this->geraete, $empfangen);
            } catch (RoboHubEurekaNutzdatenfehler $e) {
                return ['ausgehend' => [], 'daten' => null];
            }
            $daten = self::statusDaten($status, (float)$empfangen);
            $daten['geraet'] = $status['deviceId'];
            return ['ausgehend' => [], 'daten' => $daten];
        }
        return ['ausgehend' => [], 'daten' => null];
    }

    public function sitzungszustand(): string
    {
        return $this->zustand;
    }

    public function erwarteteSubackId(): ?int
    {
        return $this->erwarteteSubackId;
    }

    public static function produktiverEchtzeitStatus(string $topic, string $payload, array $geraete, int $empfangen): array
    {
        if ($empfangen <= 0) {
            throw new RoboHubFehler('Eureka: MQTT-Empfangszeit ist ungültig.');
        }
        $o = self::jsonObjekt($payload);
        $keys = array_keys($o);
        sort($keys);
        if (!is_string($o['productId'] ?? null)) {
            throw new RoboHubFehler('Eureka: MQTT-04/42-Produktivformat ist nicht belegt.');
        }
        $deviceId = null;
        foreach ($geraete as $id => $productId) {
            $id = (string)$id;
            if (hash_equals(self::empfangTopic($id), $topic) && hash_equals((string)$productId, $o['productId'])) {
                if ($deviceId !== null) {
                    throw new RoboHubFehler('Eureka: MQTT-Gerätebindung ist mehrdeutig.');
                }
                $deviceId = $id;
            }
        }
        if ($deviceId === null) {
            throw new RoboHubFehler('Eureka: MQTT-Gerätebindung ist ungültig.');
        }
        if ($keys !== ['data', 'nonce', 'productId', 'version'] || $o['version'] !== 1 ||
            !is_string($o['nonce']) || !preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/D', $o['nonce']) ||
            !is_string($o['data']) || !preg_match('/\A[0-9a-fA-F]{24,512}\z/D', $o['data']) || strlen($o['data']) % 2 !== 0) {
            throw new RoboHubEurekaNutzdatenfehler('Eureka: MQTT-04/42-Nutzdaten sind ungültig.');
        }
        $hex = strtoupper($o['data']);
        RoboHubEurekaProtokoll::pruefeEchtzeitRahmen($hex);
        $b = array_values(unpack('C*', hex2bin($hex)));
        if (count($b) < 48 || $b[9] !== 4 || $b[10] !== 0x42 || $b[21] > 100) {
            throw new RoboHubEurekaNutzdatenfehler('Eureka: Kein belegter MQTT-04/42-Status.');
        }
        $erweiterung = $b[31];
        return [
            'deviceId' => $deviceId, 'arbeit' => $b[11], 'modus' => $b[15],
            'saugen' => $b[16], 'wasser' => $b[18], 'akku' => $b[21],
            'schlaf' => $b[46], 'flaeche' => $b[17] + 255 * ($erweiterung & 0x0F),
            'dauer' => $b[22] + 255 * (($erweiterung >> 4) & 0x0F), 'empfangen' => $empfangen,
        ];
    }

    public static function statusDaten(array $s, float $empfangen): array
    {
        $bewertung = RoboHubEurekaZustand::b8((int)$s['arbeit'], (int)$s['schlaf']);
        $zustand = [
            1 => 'Fährt zur Ladestation', 2 => 'Reinigt', 3 => 'Bereit', 4 => 'Lädt',
            5 => 'Auftrag abgeschlossen', 6 => 'Vollständig geladen', 7 => 'Lädt',
            8 => 'Pausiert', 9 => 'Firmware wird aktualisiert', 10 => 'Pausiert',
            11 => 'Störung – Ursache unbekannt', 12 => 'Schläft', 13 => 'Rückfahrt abgebrochen',
            14 => 'Relokalisiert', 15 => 'Wartet', 16 => 'Staubbehälter wird entleert',
            17 => 'Erneute Absaugung', 18 => 'Schläft in der Station',
            22 => 'Dockt zum Absaugen an', 23 => 'Erkundet die Umgebung',
            24 => 'Umgebungserkundung pausiert',
        ][(int)$s['arbeit']] ?? ('Unbekannt (' . (int)$s['arbeit'] . ')');
        return [
            'werte' => [
                'Zustand' => $bewertung['zustand'], 'ZustandRoh' => $zustand,
                'Akku' => (int)$s['akku'],
                'Saugstufe' => [0 => 'Aus', 1 => 'Sanft', 2 => 'Standard', 3 => 'Stark', 4 => 'Niedrig', 5 => 'Maximal'][(int)$s['saugen']] ?? 'Unbekannt',
                'Wassermenge' => [0 => 'Aus', 1 => 'Niedrig', 2 => 'Standard', 3 => 'Hoch'][(int)$s['wasser']] ?? 'Unbekannt',
                'Reinigungsmodus' => [8 => 'Automatische Reinigung', 10 => 'Raumreinigung'][(int)$s['modus']] ?? ('Unbekannt (' . (int)$s['modus'] . ')'),
                'Flaeche' => (int)$s['flaeche'], 'Dauer' => (int)$s['dauer'],
                // Ein allgemeiner Arbeitszustand kann einen Cloud-Fehler
                // bestätigen, aber nicht dessen Behebung beweisen.
                'Fehler' => (int)$s['arbeit'] === 11 ? 'Störung – Ursache unbekannt' : null,
            ],
            'optionen' => [], 'schreibbar' => [], 'online' => true,
            'erreichbarkeit' => ['nachweiszeit' => (int)$empfangen],
            'echtzeit' => ['telegrammklasse' => '04/42-status', 'version' => 1, 'empfangen' => $empfangen],
        ];
    }

    private static function jsonObjekt(string $payload): array
    {
        if (strlen($payload) < 2 || strlen($payload) > 2048) {
            throw new RoboHubFehler('Eureka: MQTT-Echtzeithülle ist ungültig.');
        }
        try {
            $objekt = json_decode($payload, true, 4, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new RoboHubFehler('Eureka: MQTT-Echtzeithülle ist ungültig.');
        }
        if (!is_array($objekt) || array_is_list($objekt) ||
            preg_match_all('/"((?:[^"\\\\]|\\\\.)*)"\s*:/s', $payload, $m) === false) {
            throw new RoboHubFehler('Eureka: MQTT-Echtzeithülle ist ungültig.');
        }
        $gesehen = [];
        foreach ($m[1] as $roh) {
            $name = json_decode('"' . $roh . '"', true, 2, JSON_THROW_ON_ERROR);
            if (isset($gesehen[$name])) {
                throw new RoboHubFehler('Eureka: MQTT-Echtzeithülle ist mehrdeutig.');
            }
            $gesehen[$name] = true;
        }
        return $objekt;
    }

    private static function kennung(mixed $wert): void
    {
        if (!is_string($wert) || !preg_match('/\A[A-Za-z0-9_-]{1,128}\z/D', $wert)) {
            throw new RoboHubFehler('Eureka: MQTT-Gerätekennung ist ungültig.');
        }
    }
}
