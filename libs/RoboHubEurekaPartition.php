<?php

declare(strict_types=1);

require_once __DIR__ . '/RoboHubEurekaRaeume.php';

/** Sicherer, installationsneutraler Lesepfad für die aktive E20-Partition. */
final class RoboHubEurekaPartition
{
    private const URL = 'https://api-euca.midea.com/v2/app2pro/m7/partition/get';
    private const MAX_ANTWORT = 8 * 1024 * 1024;

    public static function istKonfiguriert(): bool
    {
        return self::token() !== null;
    }

    private static function token(): ?string
    {
        $token = getenv('ROBOHUB_EUREKA_PARTITION_TOKEN');
        return is_string($token) && $token !== '' && strlen($token) <= 4096 &&
            !preg_match('/[\x00-\x20\x7f]/', $token) ? $token : null;
    }

    /**
     * Der Interoperabilitäts-Token wird nicht veröffentlicht. Der Betreiber
     * stellt ihn als ROBOHUB_EUREKA_PARTITION_TOKEN bereit.
     */
    public static function abrufen(string $deviceId, string $sn8, string $userId): array
    {
        $token = self::token();
        if ($token === null) {
            throw new RoboHubFehler('Eureka: Der geschützte Raumlisten-Zugang ist nicht konfiguriert.');
        }
        if (!preg_match('/\A[A-Za-z0-9_-]{1,128}\z/D', $deviceId) || $sn8 !== '750Y0015' ||
            $userId === '' || strlen($userId) > 256 || preg_match('/[\x00-\x20\x7f]/', $userId)) {
            throw new RoboHubFehler('Eureka: Raumlisten-Kontext ist ungültig.');
        }
        $ch = curl_init(self::URL);
        if ($ch === false) {
            throw new RoboHubFehler('Eureka: Raumlisten-Verbindung konnte nicht vorbereitet werden.');
        }
        $text = '';
        try {
            $options = [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CUSTOMREQUEST => 'POST',
                CURLOPT_POSTFIELDS => json_encode(['deviceId' => $deviceId, 'userId' => $userId], JSON_THROW_ON_ERROR),
                CURLOPT_HTTPHEADER => [
                    'Content-Type: application/json', 'Cache-Control: no-cache',
                    'X-Token: ' . $token, 'X-Timestamp: ' . (string)(int)floor(microtime(true) * 1000),
                    'nonce: ' . bin2hex(random_bytes(16)), 'x-mz-mfr: meizhi',
                    'X-DEVICE-ID: ' . strtoupper($deviceId), 'X-SN8: ' . $sn8, 'Expect:',
                ],
                CURLOPT_CONNECTTIMEOUT => 8,
                CURLOPT_TIMEOUT => 15,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_MAXREDIRS => 0,
                CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
                CURLOPT_FRESH_CONNECT => true,
                CURLOPT_FORBID_REUSE => true,
                CURLOPT_HTTPAUTH => CURLAUTH_NONE,
                CURLOPT_PROXYAUTH => CURLAUTH_NONE,
                CURLOPT_PROXY => '',
                CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$text): int {
                    if (strlen($text) + strlen($chunk) > self::MAX_ANTWORT) {
                        return 0;
                    }
                    $text .= $chunk;
                    return strlen($chunk);
                },
            ];
            if (curl_setopt_array($ch, $options) !== true) {
                throw new RoboHubFehler('Eureka: Raumlisten-Verbindung konnte nicht sicher konfiguriert werden.');
            }
            $ok = curl_exec($ch);
            return [
                'status' => curl_getinfo($ch, CURLINFO_HTTP_CODE),
                'response' => $text,
                'lesefehler' => $ok === false || curl_getinfo($ch, CURLINFO_HTTP_VERSION) !== CURL_HTTP_VERSION_1_1,
            ];
        } finally {
            curl_close($ch);
        }
    }
}
