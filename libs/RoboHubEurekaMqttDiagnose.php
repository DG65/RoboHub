<?php

declare(strict_types=1);

require_once __DIR__ . '/RoboHubEurekaMqtt.php';

/**
 * Zeitlich begrenzte, rein passive Diagnose bereits empfangener Eureka-PUBLISHs.
 * Gespeichert werden nur validierte Strukturmerkmale; niemals Topic, Payload,
 * Nonce, Produkt-, Konto- oder Gerätekennungen.
 */
final class RoboHubEurekaMqttDiagnose
{
    public const MIN_DAUER = 60;
    public const MAX_DAUER = 86400;
    public const MAX_NORMAL = 20;
    public const MAX_EREIGNISSE = 8;
    public const MAX_JE_EREIGNIS = 40;
    private const VORLAUF = 8;
    private const NACHLAUF = 8;
    private const MAX_ZAEHLER = 16;

    public static function leer(): array
    {
        return [
            'version' => 1, 'aktivBis' => 0, 'normal' => [], 'ereignisse' => [],
            'vorlauf' => [], 'stoerungAktiv' => false, 'nachlaufRest' => 0,
            'telegrammzaehler' => [],
        ];
    }

    public static function zustand(mixed $roh): array
    {
        if (!is_array($roh) || ($roh['version'] ?? null) !== 1 ||
            !is_int($roh['aktivBis'] ?? null) || $roh['aktivBis'] < 0) {
            return self::leer();
        }
        $z = self::leer();
        $z['aktivBis'] = $roh['aktivBis'];
        $z['normal'] = self::befundListe($roh['normal'] ?? [], self::MAX_NORMAL);
        $z['vorlauf'] = self::befundListe($roh['vorlauf'] ?? [], self::VORLAUF);
        $z['stoerungAktiv'] = ($roh['stoerungAktiv'] ?? false) === true;
        $z['nachlaufRest'] = is_int($roh['nachlaufRest'] ?? null)
            ? max(0, min(self::NACHLAUF, $roh['nachlaufRest'])) : 0;
        foreach (array_slice(is_array($roh['ereignisse'] ?? null) ? $roh['ereignisse'] : [], 0,
            self::MAX_EREIGNISSE) as $ereignis) {
            if (!is_array($ereignis) || !self::zeitGueltig($ereignis['beginn'] ?? null)) { continue; }
            $z['ereignisse'][] = [
                'beginn' => $ereignis['beginn'],
                'ende' => self::zeitGueltig($ereignis['ende'] ?? null) ? $ereignis['ende'] : null,
                'befunde' => self::befundListe($ereignis['befunde'] ?? [], self::MAX_JE_EREIGNIS),
            ];
        }
        if (is_array($roh['telegrammzaehler'] ?? null)) {
            foreach (array_slice($roh['telegrammzaehler'], 0, self::MAX_ZAEHLER, true) as $klasse => $anzahl) {
                if (is_string($klasse) && preg_match('/\A(?:[0-9A-F]{2}\/[0-9A-F]{2}|nicht-bestimmbar)\z/D', $klasse) &&
                    is_int($anzahl) && $anzahl >= 0) {
                    $z['telegrammzaehler'][$klasse] = $anzahl;
                }
            }
        }
        return $z;
    }

    public static function freigeben(array $zustand, int $dauer, int $jetzt): array
    {
        if ($jetzt <= 0) { throw new RoboHubFehler('Eureka: Diagnoseuhr ist ungültig.'); }
        if ($dauer === 0) {
            $zustand = self::zustand($zustand);
            $zustand['aktivBis'] = 0;
            return $zustand;
        }
        if ($dauer < self::MIN_DAUER || $dauer > self::MAX_DAUER) {
            throw new RoboHubFehler('Eureka: MQTT-Diagnose muss auf 60 bis 86400 Sekunden begrenzt sein.');
        }
        $zustand = self::leer();
        $zustand['aktivBis'] = $jetzt + $dauer;
        return $zustand;
    }

    public static function bericht(array $zustand, int $jetzt): array
    {
        $z = self::zustand($zustand);
        $aktiv = $z['aktivBis'] > $jetzt;
        return [
            'aktiv' => $aktiv,
            'aktivBis' => $aktiv ? gmdate('c', $z['aktivBis']) : null,
            'restSekunden' => $aktiv ? $z['aktivBis'] - $jetzt : 0,
            'grenzen' => ['normal' => self::MAX_NORMAL, 'ereignisse' => self::MAX_EREIGNISSE,
                'jeEreignis' => self::MAX_JE_EREIGNIS],
            'telegrammzaehler' => $z['telegrammzaehler'],
            'normal' => $z['normal'], 'ereignisse' => $z['ereignisse'],
        ];
    }

    public static function erfassen(
        array $zustand, string $topic, string $payload, array $geraete, int $empfangen
    ): array {
        $z = self::zustand($zustand);
        if ($empfangen <= 0 || $z['aktivBis'] <= $empfangen) {
            if ($z['aktivBis'] > 0 && $z['aktivBis'] <= $empfangen) { $z['aktivBis'] = 0; }
            return $z;
        }
        $befund = self::befund($topic, $payload, $geraete, $empfangen);
        $vorher = array_reverse(array_slice($z['normal'], 0, self::VORLAUF));
        array_unshift($z['normal'], $befund);
        $z['normal'] = array_slice($z['normal'], 0, self::MAX_NORMAL);
        $z['vorlauf'] = array_slice($z['normal'], 0, self::VORLAUF);

        $klasse = $befund['telegrammklasse'];
        if (isset($z['telegrammzaehler'][$klasse]) || count($z['telegrammzaehler']) < self::MAX_ZAEHLER) {
            $z['telegrammzaehler'][$klasse] = ($z['telegrammzaehler'][$klasse] ?? 0) + 1;
        }

        if ($befund['stoerungBestaetigt'] === true) {
            if (!$z['stoerungAktiv']) {
                array_unshift($z['ereignisse'], ['beginn' => $befund['empfangszeit'], 'ende' => null,
                    'befunde' => array_slice(array_merge($vorher, [$befund]), -self::MAX_JE_EREIGNIS)]);
                $z['ereignisse'] = array_slice($z['ereignisse'], 0, self::MAX_EREIGNISSE);
                $z['stoerungAktiv'] = true;
                $z['nachlaufRest'] = 0;
            } else {
                self::ereignisAnhaengen($z, $befund);
            }
        } elseif ($befund['stoerungBestaetigt'] === false) {
            if ($z['stoerungAktiv']) {
                self::ereignisAnhaengen($z, $befund);
                $z['stoerungAktiv'] = false;
                $z['nachlaufRest'] = self::NACHLAUF;
                if (isset($z['ereignisse'][0])) { $z['ereignisse'][0]['ende'] = $befund['empfangszeit']; }
            } elseif ($z['nachlaufRest'] > 0) {
                self::ereignisAnhaengen($z, $befund);
                $z['nachlaufRest']--;
            }
        } elseif ($z['stoerungAktiv'] || $z['nachlaufRest'] > 0) {
            self::ereignisAnhaengen($z, $befund);
            if (!$z['stoerungAktiv']) { $z['nachlaufRest']--; }
        }
        return $z;
    }

    /** Ausschließlich sanitierte Struktur- und Bindungsmerkmale. */
    public static function befund(string $topic, string $payload, array $geraete, int $empfangen): array
    {
        $gebunden = false;
        foreach ($geraete as $id => $produkt) {
            if ((!is_string($id) && !is_int($id)) || !is_string($produkt)) { continue; }
            try {
                if (hash_equals(RoboHubEurekaMqtt::empfangTopic((string)$id), $topic)) {
                    $gebunden = true;
                    break;
                }
            } catch (Throwable $e) {}
        }
        $befund = [
            'empfangszeit' => gmdate('c', $empfangen), 'telegrammklasse' => 'nicht-bestimmbar',
            'geraetebindungBestaetigt' => $gebunden, 'huelleGueltig' => false,
            'rahmenlaenge' => null, 'rahmenGueltig' => false,
            'decoderStatus' => 'nicht-ausgewertet', 'stoerungBestaetigt' => null,
        ];
        if (strlen($payload) < 2 || strlen($payload) > 2048) { return $befund; }
        try { $objekt = json_decode($payload, true, 4, JSON_THROW_ON_ERROR); }
        catch (Throwable $e) { return $befund; }
        if (!is_array($objekt) || array_is_list($objekt)) { return $befund; }
        $schluessel = array_keys($objekt); sort($schluessel);
        $befund['huelleGueltig'] = in_array($schluessel,
            [['data', 'nonce'], ['data', 'nonce', 'productId', 'version']], true);
        $hex = $objekt['data'] ?? null;
        if (!is_string($hex) || strlen($hex) < 24 || strlen($hex) > 512 ||
            strlen($hex) % 2 !== 0 || !ctype_xdigit($hex)) {
            return $befund;
        }
        $bytes = array_values(unpack('C*', hex2bin($hex)));
        $befund['rahmenlaenge'] = count($bytes);
        if (count($bytes) > 10) {
            $befund['telegrammklasse'] = sprintf('%02X/%02X', $bytes[9], $bytes[10]);
        }
        $befund['rahmenGueltig'] = count($bytes) > 10 && $bytes[0] === 0xAA && $bytes[2] === 0xB8 &&
            $bytes[1] === count($bytes) - 1 && array_slice($bytes, 3, 6) === [0, 0, 0, 0, 0, 0] &&
            (array_sum(array_slice($bytes, 1)) & 0xFF) === 0;
        if (!$befund['rahmenGueltig']) { return $befund; }
        if ($bytes[9] === 4 && $bytes[10] === 0x42) {
            try {
                $status = RoboHubEurekaMqtt::produktiverEchtzeitStatus($topic, $payload, $geraete, $empfangen);
                $befund['decoderStatus'] = 'produktiv-validiert';
                $befund['stoerungBestaetigt'] = ($status['arbeit'] ?? null) === 11;
            } catch (Throwable $e) {
                $befund['decoderStatus'] = 'abgelehnt';
            }
        }
        // A3 bleibt absichtlich reine Telegrammklasse. Es werden weder Bytes
        // als Fehlercodes gelesen noch Ursachen oder Entwarnungen abgeleitet.
        return $befund;
    }

    private static function befundListe(mixed $liste, int $max): array
    {
        if (!is_array($liste) || !array_is_list($liste)) { return []; }
        $aus = [];
        foreach (array_slice($liste, 0, $max) as $b) {
            if (!is_array($b)) { continue; }
            $klasse = $b['telegrammklasse'] ?? null;
            $decoder = $b['decoderStatus'] ?? null;
            if (!self::zeitGueltig($b['empfangszeit'] ?? null) ||
                !is_string($klasse) ||
                !preg_match('/\A(?:[0-9A-F]{2}\/[0-9A-F]{2}|nicht-bestimmbar)\z/D', $klasse) ||
                !in_array($decoder, ['nicht-ausgewertet', 'produktiv-validiert', 'abgelehnt'], true)) {
                continue;
            }
            $laenge = $b['rahmenlaenge'] ?? null;
            $stoerung = $b['stoerungBestaetigt'] ?? null;
            $aus[] = [
                'empfangszeit' => $b['empfangszeit'],
                'telegrammklasse' => $klasse,
                'geraetebindungBestaetigt' => ($b['geraetebindungBestaetigt'] ?? false) === true,
                'huelleGueltig' => ($b['huelleGueltig'] ?? false) === true,
                'rahmenlaenge' => is_int($laenge) && $laenge >= 0 && $laenge <= 256 ? $laenge : null,
                'rahmenGueltig' => ($b['rahmenGueltig'] ?? false) === true,
                'decoderStatus' => $decoder,
                'stoerungBestaetigt' => is_bool($stoerung) ? $stoerung : null,
            ];
        }
        return $aus;
    }

    private static function zeitGueltig(mixed $wert): bool
    {
        return is_string($wert) && preg_match(
            '/\A\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:Z|[+-]\d{2}:\d{2})\z/D', $wert
        ) === 1;
    }

    private static function ereignisAnhaengen(array &$zustand, array $befund): void
    {
        if (!isset($zustand['ereignisse'][0])) { return; }
        $liste = $zustand['ereignisse'][0]['befunde'];
        $liste[] = $befund;
        if (count($liste) > self::MAX_JE_EREIGNIS) {
            $anfang = array_slice($liste, 0, self::VORLAUF + 1);
            $liste = array_merge($anfang, array_slice($liste,
                -(self::MAX_JE_EREIGNIS - count($anfang))));
        }
        $zustand['ereignisse'][0]['befunde'] = $liste;
    }
}
