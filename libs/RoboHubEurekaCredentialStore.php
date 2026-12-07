<?php

declare(strict_types=1);

require_once __DIR__ . '/RoboHubEurekaMqttProvisioning.php';

/** Verschlüsselter, kontogebundener Store für Eureka-mTLS-Zugangsdaten. */
final class RoboHubEurekaCredentialStore
{
    private string $verzeichnis;
    private string $masterKey;

    public static function ausUmgebung(): self
    {
        $verzeichnis = getenv('ROBOHUB_EUREKA_SECRET_DIR');
        $kodiert = getenv('ROBOHUB_EUREKA_MASTER_KEY');
        $key = is_string($kodiert) ? base64_decode($kodiert, true) : false;
        if (!is_string($verzeichnis) || !str_starts_with($verzeichnis, DIRECTORY_SEPARATOR) || !is_string($key)) {
            throw new RoboHubFehler('Eureka: Geschützter MQTT-Speicher ist nicht konfiguriert.');
        }
        return new self($verzeichnis, $key);
    }

    public function __construct(string $verzeichnis, string $masterKey)
    {
        if (strlen($masterKey) !== SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_KEYBYTES) {
            throw new RoboHubFehler('Eureka: MQTT-Speicherschlüssel ist ungültig.');
        }
        $this->verzeichnis = rtrim($verzeichnis, DIRECTORY_SEPARATOR);
        $this->verzeichnisPruefen();
        $this->masterKey = $masterKey;
    }

    public function speichern(string $bindung, array $zugang, string $deviceId, string $clientId): void
    {
        RoboHubEurekaMqttProvisioning::deviceIdPruefen($deviceId);
        if (!preg_match('/\Arobohub_eureka_[0-9a-f]{32}\z/D', $clientId)) {
            throw new RoboHubFehler('Eureka: MQTT-Client-ID ist ungültig.');
        }
        $profil = $zugang + [
            'deviceId' => $deviceId,
            'clientId' => $clientId,
            'freigabe' => null,
            'serverCa' => null,
            'serverCaFingerprint' => null,
        ];
        $profil['profilFingerprint'] = RoboHubEurekaMqttProvisioning::profilFingerprint($zugang);
        $this->schreiben($bindung, $profil);
    }

    public function laden(string $bindung): ?array
    {
        $pfad = $this->pfad($bindung);
        if (!is_file($pfad)) {
            return null;
        }
        $this->dateiPruefen($pfad);
        $umschlag = file_get_contents($pfad);
        if (!is_string($umschlag) || strlen($umschlag) > 131072) {
            throw new RoboHubFehler('Eureka: MQTT-Speicherdatei ist ungültig.');
        }
        $schluessel = hash_hkdf('sha256', $this->masterKey, 32, 'RoboHub Eureka MQTT', $this->kontobindung($bindung));
        try {
            $h = json_decode($umschlag, true, 4, JSON_THROW_ON_ERROR);
            $nonce = is_string($h['nonce'] ?? null) ? base64_decode($h['nonce'], true) : false;
            $cipher = is_string($h['ciphertext'] ?? null) ? base64_decode($h['ciphertext'], true) : false;
            if (($h['v'] ?? null) !== 1 || !is_string($nonce) ||
                strlen($nonce) !== SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES || !is_string($cipher)) {
                throw new RoboHubFehler('Eureka: MQTT-Speicherdatei ist ungültig.');
            }
            $klar = sodium_crypto_aead_xchacha20poly1305_ietf_decrypt(
                $cipher, $this->kontobindung($bindung), $nonce, $schluessel
            );
            if (!is_string($klar)) {
                throw new RoboHubFehler('Eureka: MQTT-Speicherdatei ist ungültig.');
            }
            try {
                $profil = json_decode($klar, true, 8, JSON_THROW_ON_ERROR);
            } finally {
                sodium_memzero($klar);
            }
            if (!is_array($profil)) {
                throw new RoboHubFehler('Eureka: MQTT-Speicherdatei ist ungültig.');
            }
        } catch (JsonException $e) {
            throw new RoboHubFehler('Eureka: MQTT-Speicherdatei ist ungültig.');
        } finally {
            sodium_memzero($schluessel);
        }
        if (!hash_equals((string)($profil['profilFingerprint'] ?? ''), RoboHubEurekaMqttProvisioning::profilFingerprint($profil))) {
            throw new RoboHubFehler('Eureka: MQTT-Profilbindung ist ungültig.');
        }
        RoboHubEurekaMqttProvisioning::deviceIdPruefen((string)($profil['deviceId'] ?? ''));
        return $profil;
    }

    public function brokerFreigeben(string $bindung, string $serverCa, string $fingerprint, string $bestaetigung): void
    {
        if (!hash_equals(RoboHubEurekaMqttProvisioning::BROKER_FREIGABE, $bestaetigung)) {
            throw new RoboHubFehler('Eureka: MQTT-Brokerfreigabe wurde nicht bestätigt.');
        }
        $profil = $this->laden($bindung);
        if (!is_array($profil)) {
            throw new RoboHubFehler('Eureka: MQTT-Profil fehlt.');
        }
        RoboHubEurekaMqttProvisioning::serverCaPruefen($serverCa, [$fingerprint]);
        $profil['serverCa'] = $serverCa;
        $profil['serverCaFingerprint'] = strtolower($fingerprint);
        $profil['freigabe'] = hash('sha256', $profil['profilFingerprint'] . '|' . strtolower($fingerprint));
        $this->schreiben($bindung, $profil);
    }

    /** Nur vollständig freigegebene Profile verlassen den Store. */
    public function transportProfil(string $bindung): array
    {
        $p = $this->laden($bindung);
        if (!is_array($p) || !is_string($p['serverCa'] ?? null) || !is_string($p['serverCaFingerprint'] ?? null)) {
            throw new RoboHubFehler('Eureka: MQTT-Broker ist nicht freigegeben.');
        }
        RoboHubEurekaMqttProvisioning::serverCaPruefen($p['serverCa'], [$p['serverCaFingerprint']]);
        $freigabe = hash('sha256', $p['profilFingerprint'] . '|' . strtolower($p['serverCaFingerprint']));
        if (!is_string($p['freigabe'] ?? null) || !hash_equals($freigabe, $p['freigabe']) ||
            !is_int($p['gueltigBis'] ?? null) || $p['gueltigBis'] <= time()) {
            throw new RoboHubFehler('Eureka: MQTT-Profil ist nicht mehr freigegeben.');
        }
        return [
            'host' => $p['host'], 'port' => $p['port'], 'ca' => $p['serverCa'],
            'certificate' => $p['certificate'], 'privateKey' => $p['privateKey'],
            'clientId' => $p['clientId'], 'deviceId' => $p['deviceId'],
        ];
    }

    public function status(string $bindung): array
    {
        try {
            $p = $this->laden($bindung);
            if ($p === null) {
                return ['vorhanden' => false, 'freigegeben' => false, 'gueltigBis' => null];
            }
            $freigegeben = false;
            try {
                $this->transportProfil($bindung);
                $freigegeben = true;
            } catch (Throwable $e) {
            }
            return ['vorhanden' => true, 'freigegeben' => $freigegeben,
                'gueltigBis' => is_int($p['gueltigBis'] ?? null) ? $p['gueltigBis'] : null];
        } catch (Throwable $e) {
            return ['vorhanden' => true, 'freigegeben' => false, 'gueltigBis' => null, 'fehler' => 'store-ungueltig'];
        }
    }

    /** Löschung ist erst erfolgreich, wenn das Ziel nachweislich fehlt. */
    public function loeschen(string $bindung): void
    {
        $pfad = $this->pfad($bindung);
        if (is_link($pfad) || (file_exists($pfad) && !is_file($pfad))) {
            throw new RoboHubFehler('Eureka: MQTT-Credential-Widerruf wurde sicherheitshalber gesperrt.');
        }
        if (file_exists($pfad) && !@unlink($pfad)) {
            throw new RoboHubFehler('Eureka: MQTT-Credential konnte nicht gelöscht werden.');
        }
        clearstatcache(true, $pfad);
        if (file_exists($pfad) || is_link($pfad)) {
            throw new RoboHubFehler('Eureka: MQTT-Credential-Widerruf ist unvollständig.');
        }
    }

    private function schreiben(string $bindung, array $profil): void
    {
        $schluessel = hash_hkdf('sha256', $this->masterKey, 32, 'RoboHub Eureka MQTT', $this->kontobindung($bindung));
        try {
            $nonce = random_bytes(SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);
            $klar = json_encode($profil, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
            try {
                $cipher = sodium_crypto_aead_xchacha20poly1305_ietf_encrypt(
                    $klar, $this->kontobindung($bindung), $nonce, $schluessel
                );
            } finally {
                sodium_memzero($klar);
            }
            $umschlag = json_encode(['v' => 1, 'nonce' => base64_encode($nonce),
                'ciphertext' => base64_encode($cipher)], JSON_THROW_ON_ERROR);
        } finally {
            sodium_memzero($schluessel);
        }
        $ziel = $this->pfad($bindung);
        $temp = tempnam($this->verzeichnis, '.robohub-eureka-');
        if ($temp === false) {
            throw new RoboHubFehler('Eureka: MQTT-Profil konnte nicht atomar gespeichert werden.');
        }
        try {
            if (!chmod($temp, 0600) || file_put_contents($temp, $umschlag . "\n", LOCK_EX) === false ||
                !rename($temp, $ziel)) {
                throw new RoboHubFehler('Eureka: MQTT-Profil konnte nicht atomar gespeichert werden.');
            }
            chmod($ziel, 0600);
        } finally {
            if (file_exists($temp)) {
                @unlink($temp);
            }
        }
    }

    private function verzeichnisPruefen(): void
    {
        $real = realpath($this->verzeichnis);
        if ($real === false || $real !== $this->verzeichnis || is_link($this->verzeichnis) || !is_dir($real) ||
            ((fileperms($real) & 0777) !== 0700) || !is_readable($real) || !is_writable($real)) {
            throw new RoboHubFehler('Eureka: MQTT-Speicherverzeichnis muss vorhanden, echt und 0700 sein.');
        }
        if (function_exists('posix_geteuid') && fileowner($real) !== posix_geteuid()) {
            throw new RoboHubFehler('Eureka: MQTT-Speicherverzeichnis gehört nicht dem laufenden Dienst.');
        }
    }

    private function dateiPruefen(string $pfad): void
    {
        clearstatcache(true, $pfad);
        if (is_link($pfad) || !is_file($pfad) || ((fileperms($pfad) & 0777) !== 0600)) {
            throw new RoboHubFehler('Eureka: MQTT-Speicherdatei ist nicht sicher.');
        }
        if (function_exists('posix_geteuid') && fileowner($pfad) !== posix_geteuid()) {
            throw new RoboHubFehler('Eureka: MQTT-Speicherdatei gehört nicht dem laufenden Dienst.');
        }
    }

    private function pfad(string $bindung): string
    {
        return $this->verzeichnis . DIRECTORY_SEPARATOR . hash('sha256', $this->kontobindung($bindung)) . '.json';
    }

    private function kontobindung(string $bindung): string
    {
        if (!preg_match('/\A[a-f0-9]{64}\z/D', $bindung)) {
            throw new RoboHubFehler('Eureka: Kontobindung ist ungültig.');
        }
        return 'eureka:' . $bindung;
    }
}
