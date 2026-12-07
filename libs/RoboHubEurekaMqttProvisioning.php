<?php
declare(strict_types=1);

require_once __DIR__ . '/RoboHubEurekaUserSelf.php';

/**
 * Offline prüfbarer Vertrag für GET /acl/user. Der Produktivpfad bleibt
 * gesperrt, bis Broker, authType, Server-CA und Schlüsselspeicher belegt sind.
 */
final class RoboHubEurekaMqttProvisioning
{
    public const FREIGABE = 'EUREKA MQTT CREDENTIALS REGULAER PROVISIONIEREN';
    public const BROKER_FREIGABE = 'EUREKA MQTT BROKER EXPLIZIT FREIGEBEN';
    public const PFAD = '/acl/user';
    public const CLIENT_ID = '1301';
    public const HERSTELLER = 'meizhi';
    public const MAX_ANTWORT = 131072;
    private const LAENDERCODES = [
        'AD','AE','AF','AG','AI','AL','AM','AO','AQ','AR','AS','AT','AU','AW','AX','AZ',
        'BA','BB','BD','BE','BF','BG','BH','BI','BJ','BL','BM','BN','BO','BQ','BR','BS','BT','BV','BW','BY','BZ',
        'CA','CC','CD','CF','CG','CH','CI','CK','CL','CM','CN','CO','CR','CU','CV','CW','CX','CY','CZ',
        'DE','DJ','DK','DM','DO','DZ','EC','EE','EG','EH','ER','ES','ET','FI','FJ','FK','FM','FO','FR',
        'GA','GB','GD','GE','GF','GG','GH','GI','GL','GM','GN','GP','GQ','GR','GS','GT','GU','GW','GY',
        'HK','HM','HN','HR','HT','HU','ID','IE','IL','IM','IN','IO','IQ','IR','IS','IT','JE','JM','JO','JP',
        'KE','KG','KH','KI','KM','KN','KP','KR','KW','KY','KZ','LA','LB','LC','LI','LK','LR','LS','LT','LU','LV','LY',
        'MA','MC','MD','ME','MF','MG','MH','MK','ML','MM','MN','MO','MP','MQ','MR','MS','MT','MU','MV','MW','MX','MY','MZ',
        'NA','NC','NE','NF','NG','NI','NL','NO','NP','NR','NU','NZ','OM','PA','PE','PF','PG','PH','PK','PL','PM','PN','PR','PS','PT','PW','PY',
        'QA','RE','RO','RS','RU','RW','SA','SB','SC','SD','SE','SG','SH','SI','SJ','SK','SL','SM','SN','SO','SR','SS','ST','SV','SX','SY','SZ',
        'TC','TD','TF','TG','TH','TJ','TK','TL','TM','TN','TO','TR','TT','TV','TW','TZ','UA','UG','UM','US','UY','UZ',
        'VA','VC','VE','VG','VI','VN','VU','WF','WS','YE','YT','ZA','ZM','ZW',
    ];

    /** Explizite administrative Freigabe für Stufe A. */
    public static function freigabePruefen(bool $angefordert, string $bestaetigung, bool $featureAktiv): void
    {
        if (!$angefordert || !hash_equals(self::FREIGABE, $bestaetigung) || !$featureAktiv) {
            throw new RoboHubFehler('Eureka: MQTT-Credential-Provisioning ist nicht freigegeben.');
        }
        // Stufe A kennt den dynamischen Broker noch nicht. Broker- und
        // authType-Freigaben gehoeren ausschliesslich in die spaetere Stufe B.
    }

    /** Keine Ersatzkennung: userId stammt zwingend aus der validierten /users/self-Antwort. */
    public static function kontokontext(array $userSelfAntwort, string $countryCode, string $deviceId): array
    {
        return ['userId' => RoboHubEurekaUserSelf::kennung($userSelfAntwort),
            'countryCode' => self::landPruefen($countryCode), 'deviceId' => $deviceId];
    }

    public static function landPruefen(string $countryCode): string
    {
        if (!in_array($countryCode, self::LAENDERCODES, true)) {
            throw new RoboHubFehler('Eureka: Kontoländercode fehlt oder ist ungültig.');
        }
        return $countryCode;
    }

    /** Erzeugt eine RoboHub-eigene Installations-ID; der Aufrufer muss sie kontogebunden persistieren. */
    public static function neueDeviceId(): string
    {
        return 'robohub-eureka-' . self::uuid();
    }

    /** Akzeptiert ausschließlich eine bereits persistierbare RoboHub-Installations-ID. */
    public static function deviceIdPruefen(string $deviceId): string
    {
        if (!preg_match('/\Arobohub-eureka-[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/D', $deviceId)) {
            throw new RoboHubFehler('Eureka: Installationskennung ist ungültig.');
        }
        return $deviceId;
    }

    /** Erzeugt keine App-/Telefon-ID, sondern einen eigenen stabil zu speichernden MQTT-Namen. */
    public static function neueMqttClientId(): string
    {
        return 'robohub_eureka_' . bin2hex(random_bytes(16));
    }

    /** Für die Interoperabilität erforderliche Header; Geräte-ID und UID bleiben getrennt. */
    public static function header(array $kontext): array
    {
        $erwartet = ['userId', 'countryCode', 'deviceId'];
        if (array_diff(array_keys($kontext), $erwartet) !== [] ||
            array_diff($erwartet, array_keys($kontext)) !== []) {
            throw new RoboHubFehler('Eureka: MQTT-Kontokontext ist unvollständig.');
        }
        $uid = $kontext['userId'];
        $land = $kontext['countryCode'];
        $device = $kontext['deviceId'];
        if (!is_string($uid) || !preg_match('/\A[A-Za-z0-9._:@-]{1,128}\z/D', $uid) ||
            !is_string($land) || self::landPruefen($land) !== $land ||
            !is_string($device) || self::deviceIdPruefen($device) !== $device ||
            hash_equals($uid, $device)) {
            throw new RoboHubFehler('Eureka: MQTT-Kontokontext ist ungültig.');
        }
        $land = match ($land) { 'CN' => 'HK', 'GE' => 'TR', default => $land };
        return [
            'x-user-id' => $uid,
            'x-client-id' => self::CLIENT_ID,
            'client-id' => self::CLIENT_ID,
            'x-country-code' => $land,
            'x-mz-mfr' => self::HERSTELLER,
            'device-id' => $device,
        ];
    }

    /** Stufe A: kryptographisch gueltig, aber ausdruecklich noch nicht vertrauenswuerdig. */
    public static function antwortUngeprueftPruefen(int $httpStatus, string $roh, ?int $jetzt = null): array
    {
        if ($httpStatus !== 200 || strlen($roh) < 2 || strlen($roh) > self::MAX_ANTWORT) {
            throw new RoboHubFehler('Eureka: MQTT-Bereitstellung wurde abgelehnt.');
        }
        $analyse = self::antwortAnalysieren($roh);
        if ($analyse['kategorie'] !== 'gueltig') {
            throw new RoboHubFehler(match ($analyse['kategorie']) {
                'ungueltiges-json' => 'Eureka: MQTT-Bereitstellungsantwort ist ungültig.',
                'fachliche-ablehnung' => 'Eureka: MQTT-Bereitstellung wurde fachlich abgelehnt.',
                default => 'Eureka: MQTT-Bereitstellungsdaten sind widersprüchlich.',
            });
        }
        $d = $analyse['data'];
        $host = $d['serverAddress'];
        $port = $d['port'];
        $auth = $d['authType'];
        if (!is_string($host) || !self::dnsName($host) ||
            !is_int($port) || $port < 1 || $port > 65535 ||
            (!is_int($auth) && !is_string($auth))) {
            throw new RoboHubFehler('Eureka: MQTT-Verbindungsdaten sind ungültig.');
        }
        if (!is_string($d['certificatePem']) || !is_string($d['privateKey']) ||
            strlen($d['certificatePem']) > 32768 || strlen($d['privateKey']) > 32768) {
            throw new RoboHubFehler('Eureka: MQTT-Clientidentität ist ungültig.');
        }
        $zertifikat = self::clientIdentitaetPruefen($d['certificatePem'], $d['privateKey'], $jetzt ?? time());
        return [
            'host' => strtolower($host), 'port' => $port, 'authType' => $auth,
            'certificate' => $d['certificatePem'], 'privateKey' => $d['privateKey'],
            'fingerprint' => $zertifikat['fingerprint'], 'gueltigBis' => $zertifikat['gueltigBis'],
        ];
    }

    /** Stabile Bindung der Freigabe an jedes sicherheitsrelevante Profilfeld. */
    public static function profilFingerprint(array $profil): string
    {
        $werte = [];
        foreach (['host', 'port', 'authType', 'fingerprint', 'gueltigBis'] as $feld) {
            if (!array_key_exists($feld, $profil)) { throw new RoboHubFehler('Eureka: MQTT-Profil ist unvollständig.'); }
            $werte[$feld] = $profil[$feld];
        }
        return hash('sha256', json_encode($werte, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
    }

    /** Serververtrauen ist bewusst getrennt von der gelieferten Clientidentität. */
    public static function serverCaPruefen(string $pem, array $fingerprintAllowlist, ?int $jetzt = null): string
    {
        if (strlen($pem) > 32768 || trim($pem) === '') {
            throw new RoboHubFehler('Eureka: MQTT-Serververtrauen ist nicht freigegeben.');
        }
        $ca = @openssl_x509_read($pem);
        $info = $ca === false ? false : @openssl_x509_parse($ca, false);
        $fingerprint = $ca === false ? false : @openssl_x509_fingerprint($ca, 'sha256');
        $nun = $jetzt ?? time();
        $bc = is_array($info) ? (string)($info['extensions']['basicConstraints'] ?? '') : '';
        $ku = is_array($info) ? (string)($info['extensions']['keyUsage'] ?? '') : '';
        if ($ca === false || !is_array($info) || !is_string($fingerprint) ||
            !str_contains(strtoupper($bc), 'CA:TRUE') ||
            ($ku !== '' && stripos($ku, 'Certificate Sign') === false) ||
            !isset($info['validFrom_time_t'], $info['validTo_time_t']) ||
            $info['validFrom_time_t'] > $nun || $info['validTo_time_t'] <= $nun ||
            !in_array(strtolower($fingerprint), array_map('strtolower', $fingerprintAllowlist), true)) {
            throw new RoboHubFehler('Eureka: MQTT-Serververtrauen ist nicht freigegeben.');
        }
        return $pem;
    }

    private static function clientIdentitaetPruefen(string $certPem, string $keyPem, int $jetzt): array
    {
        $cert = @openssl_x509_read($certPem);
        $key = @openssl_pkey_get_private($keyPem);
        $info = $cert === false ? false : @openssl_x509_parse($cert, false);
        if ($cert === false || $key === false || !is_array($info) ||
            !@openssl_x509_check_private_key($cert, $key) ||
            !isset($info['validFrom_time_t'], $info['validTo_time_t']) ||
            $info['validFrom_time_t'] > $jetzt || $info['validTo_time_t'] <= $jetzt) {
            throw new RoboHubFehler('Eureka: MQTT-Clientidentität ist ungültig.');
        }
        $ext = (array)($info['extensions'] ?? []);
        $bc = strtoupper((string)($ext['basicConstraints'] ?? ''));
        $ku = (string)($ext['keyUsage'] ?? '');
        $eku = (string)($ext['extendedKeyUsage'] ?? '');
        if (str_contains($bc, 'CA:TRUE') ||
            ($ku !== '' && stripos($ku, 'Digital Signature') === false && stripos($ku, 'Key Agreement') === false) ||
            ($eku !== '' && stripos($eku, 'TLS Web Client Authentication') === false &&
                stripos($eku, 'clientAuth') === false && stripos($eku, '1.3.6.1.5.5.7.3.2') === false)) {
            throw new RoboHubFehler('Eureka: MQTT-Clientidentität ist nicht für mTLS geeignet.');
        }
        $fp = @openssl_x509_fingerprint($cert, 'sha256');
        if (!is_string($fp)) { throw new RoboHubFehler('Eureka: MQTT-Clientidentität ist ungültig.'); }
        return ['fingerprint' => strtolower($fp), 'gueltigBis' => (int)$info['validTo_time_t']];
    }

    private static function keineDoppeltenFelder(string $json): void
    {
        $stapel = [];
        $laenge = strlen($json);
        for ($i = 0; $i < $laenge; $i++) {
            $zeichen = $json[$i];
            if ($zeichen === '{') { $stapel[] = ['objekt' => true, 'felder' => []]; continue; }
            if ($zeichen === '[') { $stapel[] = ['objekt' => false, 'felder' => []]; continue; }
            if ($zeichen === '}' || $zeichen === ']') { array_pop($stapel); continue; }
            if ($zeichen !== '"') { continue; }
            $start = $i;
            for ($i++; $i < $laenge; $i++) {
                if ($json[$i] === '\\') { $i++; continue; }
                if ($json[$i] === '"') { break; }
            }
            if ($i >= $laenge) { return; } // json_decode liefert anschließend die genaue Syntaxablehnung.
            $j = $i + 1;
            while ($j < $laenge && str_contains(" \t\r\n", $json[$j])) { $j++; }
            if ($j >= $laenge || $json[$j] !== ':') { continue; }
            $oben = count($stapel) - 1;
            if ($oben < 0 || !$stapel[$oben]['objekt']) { continue; }
            try { $name = json_decode(substr($json, $start, $i - $start + 1), true, 2, JSON_THROW_ON_ERROR); }
            catch (JsonException $e) { throw new RoboHubFehler('Eureka: MQTT-Bereitstellungsantwort ist ungültig.'); }
            if (array_key_exists($name, $stapel[$oben]['felder'])) {
                throw new RoboHubFehler('Eureka: MQTT-Bereitstellungsantwort ist mehrdeutig.');
            }
            $stapel[$oben]['felder'][$name] = true;
        }
    }

    /** Prüft Antwortstruktur und Feldtypen vor der Kryptoprüfung. */
    private static function antwortAnalysieren(string $roh): array
    {
        try {
            self::keineDoppeltenFelder($roh);
            $h = json_decode($roh, true, 8, JSON_THROW_ON_ERROR);
        } catch (Throwable $e) {
            return ['kategorie' => 'ungueltiges-json', 'zusaetzlicheFelder' => false, 'data' => null];
        }
        if (!is_array($h) || array_is_list($h) || !array_key_exists('errorCode', $h) ||
            !is_string($h['errorCode']) || (array_key_exists('msg', $h) && !is_string($h['msg']) && $h['msg'] !== null)) {
            return ['kategorie' => 'ungueltiger-antwortumschlag', 'zusaetzlicheFelder' => false, 'data' => null];
        }
        $zusatz = array_diff(array_keys($h), ['errorCode', 'data', 'msg']) !== [];
        if ($h['errorCode'] !== '0') {
            return ['kategorie' => 'fachliche-ablehnung', 'zusaetzlicheFelder' => $zusatz, 'data' => null];
        }
        if (!array_key_exists('data', $h) || !is_array($h['data']) || array_is_list($h['data'])) {
            return ['kategorie' => 'data-fehlt-oder-ungueltig', 'zusaetzlicheFelder' => $zusatz, 'data' => null];
        }
        $d = $h['data'];
        $bekannt = ['authType', 'certificatePem', 'clientId', 'port', 'privateKey', 'publicKey', 'serverAddress'];
        $pflicht = ['authType', 'certificatePem', 'port', 'privateKey', 'serverAddress'];
        $zusatz = $zusatz || array_diff(array_keys($d), $bekannt) !== [];
        if (array_diff($pflicht, array_keys($d)) !== []) {
            return ['kategorie' => 'pflichtfelder-fehlen', 'zusaetzlicheFelder' => $zusatz, 'data' => null];
        }
        if (!is_int($d['authType']) || !is_int($d['port']) || !is_string($d['serverAddress']) ||
            !is_string($d['certificatePem']) || !is_string($d['privateKey']) ||
            strlen($d['certificatePem']) > 32768 || strlen($d['privateKey']) > 32768) {
            return ['kategorie' => 'falsche-feldtypen', 'zusaetzlicheFelder' => $zusatz, 'data' => null];
        }
        foreach (['clientId', 'publicKey'] as $optional) {
            if (array_key_exists($optional, $d) && (!is_string($d[$optional]) || strlen($d[$optional]) > 32768)) {
                return ['kategorie' => 'falsche-feldtypen', 'zusaetzlicheFelder' => $zusatz, 'data' => null];
            }
        }
        if (!self::dnsName($d['serverAddress']) || $d['port'] < 1 || $d['port'] > 65535) {
            return ['kategorie' => 'mqtt-verbindungsparameter-ungueltig', 'zusaetzlicheFelder' => $zusatz, 'data' => null];
        }
        return ['kategorie' => 'gueltig', 'zusaetzlicheFelder' => $zusatz, 'data' => $d];
    }

    private static function dnsName(string $host): bool
    {
        return strlen($host) <= 253 && preg_match('/\A(?=.{1,253}\z)(?:[A-Za-z0-9](?:[A-Za-z0-9-]{0,61}[A-Za-z0-9])?\.)+[A-Za-z](?:[A-Za-z0-9-]{0,61}[A-Za-z0-9])?\z/D', $host) === 1;
    }

    private static function uuid(): string
    {
        $b = random_bytes(16); $b[6] = chr((ord($b[6]) & 0x0f) | 0x40); $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
        $h = bin2hex($b);
        return substr($h, 0, 8) . '-' . substr($h, 8, 4) . '-' . substr($h, 12, 4) . '-' . substr($h, 16, 4) . '-' . substr($h, 20);
    }
}
