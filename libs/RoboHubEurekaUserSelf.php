<?php
declare(strict_types=1);

/** Reine Ergebnisreduktion. Keine Kennung verlässt diese Prüfung. */
final class RoboHubEurekaUserSelf
{
    public const MAX_ANTWORT = 131072;

    /** Nur intern im gebundenen Requestablauf verwenden, niemals loggen/persistieren. */
    public static function kennung(array $antwort): string
    {
        if (!self::auswerten($antwort)['erfolg']) {
            throw new RoboHubFehler('users-self-antwort-abgelehnt');
        }
        return json_decode($antwort['response'], false, 32, JSON_THROW_ON_ERROR)->data->userId;
    }

    public static function bericht(?int $http = null, string $fehler = '', bool $plausibel = false, bool $vorhanden = false): array
    {
        return ['httpStatus' => $http, 'erfolg' => $fehler === '', 'userIdVorhanden' => $vorhanden,
            'antwortstrukturPlausibel' => $plausibel, 'fehler' => $fehler];
    }

    public static function auswerten(array $antwort): array
    {
        $status = $antwort['status'] ?? null;
        $status = is_int($status) && $status >= 100 && $status <= 599 ? $status : null;
        if (($antwort['lesefehler'] ?? false) === true) {
            return self::bericht($status, 'transport-oder-antwortlimit-fehler');
        }
        if ($status !== 200) { return self::bericht($status, $status === null ? 'transport-fehlgeschlagen' : 'http-status-abgelehnt'); }
        $text = $antwort['response'] ?? null;
        if (!is_string($text) || strlen($text) > self::MAX_ANTWORT) {
            return self::bericht($status, 'antwortformat-oder-limit-ungueltig');
        }
        try { $json = json_decode($text, false, 32, JSON_THROW_ON_ERROR); }
        catch (Throwable $e) { return self::bericht($status, 'json-ungueltig'); }
        if (!$json instanceof stdClass || !($json->data ?? null) instanceof stdClass) {
            return self::bericht($status, 'antwortstruktur-ungueltig');
        }
        $id = $json->data->userId ?? null;
        // Hersteller-DTO: String. Keine numerische Umwandlung oder Ersatzkennung.
        $vorhanden = is_string($id) && strlen($id) <= 256 && trim($id) !== '' &&
            trim($id) === $id && !preg_match('/[\x00-\x20\x7f]/', $id);
        if (property_exists($json, 'errorCode') && !in_array($json->errorCode, [0, '0'], true)) {
            return self::bericht($status, 'cloud-fehler', true, $vorhanden);
        }
        return self::bericht($status, $vorhanden ? '' : 'userId-fehlt-oder-ungueltig', true, $vorhanden);
    }
}
