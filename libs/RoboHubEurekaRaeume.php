<?php
declare(strict_types=1);

require_once __DIR__ . '/RoboHubEurekaProtokoll.php';
require_once __DIR__ . '/RoboHubEurekaGesamtkarte.php';

/**
 * Strenger Parser für die unmittelbar kontogebunden gelesene E20-Partition.
 */
final class RoboHubEurekaRaeume
{
    private const MAX_TEXT = 8388608;
    private const MAX_PIXEL = 4194304;

    public static function leseantwortRaeume(array $antwort, string $deviceId): array
    {
        return self::leseantwortAuswerten($antwort, $deviceId)['raeume'];
    }

    /**
     * Vollständig geprüfter Kontext der tatsächlich gelieferten
     * unsuffigierten Partition. Das ist ausdrücklich keine vom Hersteller
     * bestätigte Karten-ID und der Rasterbestandteil ist nicht statisch.
     */
    public static function leseantwortPartitionskontext(array $antwort, string $deviceId): array
    {
        return self::leseantwortKarte($antwort, $deviceId)['eurekaPartition'];
    }

    public static function leseantwortKarte(array $antwort, string $deviceId): array
    {
        $auswertung = self::leseantwortAuswerten($antwort, $deviceId);
        $partition = [
            'schema' => 'eureka-unsuffigierte-partition-v1',
            'abrufvariante' => 'm7/partition/get-ohne-kartenkennung',
            'fingerprint' => $auswertung['fingerprint'],
            // Nur getrennte SHA-256-Werte, keine Karten-, Raum- oder Rasterdaten.
            // Das optionale Feld erweitert vorhandene Schema-2-Listen ohne
            // Migration und erlaubt nach dem nächsten bestätigten Abruf einen
            // datensparsamen Komponentenvergleich.
            'bestandteile' => $auswertung['bestandteile'],
        ];
        return ['raeume' => $auswertung['raeume'], 'eurekaPartition' => $partition];
    }

    /** Sanitierter Vergleich; gibt weder Fingerprints noch Herstellerdaten aus. */
    public static function partitionskontextVergleichen(array $alt, array $neu): array
    {
        $ergebnis = [
            'abrufvariante' => ($alt['abrufvariante'] ?? null) === ($neu['abrufvariante'] ?? null)
                ? 'gleich' : 'abweichend',
        ];
        $felder = ['kopfmetadaten', 'kartengrenzen', 'raumIds', 'raumgeometrie', 'raumnamen', 'raster'];
        $altTeile = $alt['bestandteile'] ?? null;
        $neuTeile = $neu['bestandteile'] ?? null;
        $vergleichbar = self::bestandteileGueltig($altTeile) && self::bestandteileGueltig($neuTeile);
        foreach ($felder as $feld) {
            $ergebnis[$feld] = $vergleichbar
                ? (hash_equals($altTeile[$feld], $neuTeile[$feld]) ? 'gleich' : 'abweichend')
                : 'nicht-vergleichbar';
        }
        $ergebnis['gesamt'] = is_string($alt['fingerprint'] ?? null) &&
            is_string($neu['fingerprint'] ?? null) &&
            hash_equals($alt['fingerprint'], $neu['fingerprint']) ? 'gleich' : 'abweichend';
        return $ergebnis;
    }

    /** Vergleicht die statische Bindung der Raum-IDs und das dynamische Raster. */
    public static function partitionsidentitaetVergleichen(array $alt, array $neu): string
    {
        if (($alt['schema'] ?? null) === RoboHubEurekaGesamtkarte::SCHEMA ||
            ($neu['schema'] ?? null) === RoboHubEurekaGesamtkarte::SCHEMA) {
            $bindung = self::auswahlbindung($alt);
            return ($alt['schema'] ?? null) === ($neu['schema'] ?? null) &&
                $bindung !== '' && hash_equals($bindung, self::auswahlbindung($neu)) ? 'gleich' : 'abweichend';
        }
        if (($alt['schema'] ?? null) !== 'eureka-unsuffigierte-partition-v1' ||
            ($neu['schema'] ?? null) !== 'eureka-unsuffigierte-partition-v1' ||
            ($alt['abrufvariante'] ?? null) !== 'm7/partition/get-ohne-kartenkennung' ||
            ($neu['abrufvariante'] ?? null) !== 'm7/partition/get-ohne-kartenkennung' ||
            !self::fingerprintGueltig($alt['fingerprint'] ?? null) ||
            !self::fingerprintGueltig($neu['fingerprint'] ?? null)) {
            return 'abweichend';
        }

        $altVollstaendig = self::bestandteileGueltig($alt['bestandteile'] ?? null);
        $neuVollstaendig = self::bestandteileGueltig($neu['bestandteile'] ?? null);
        if (!$altVollstaendig || !$neuVollstaendig) {
            return 'nicht-vergleichbar';
        }

        foreach (['kopfmetadaten', 'kartengrenzen', 'raumIds', 'raumgeometrie', 'raumnamen'] as $feld) {
            if (!hash_equals($alt['bestandteile'][$feld], $neu['bestandteile'][$feld])) {
                return 'abweichend';
            }
        }
        return hash_equals($alt['bestandteile']['raster'], $neu['bestandteile']['raster'])
            ? 'gleich' : 'nur-raster-abweichend';
    }

    public static function auswahlbindung(mixed $partition): string
    {
        if (is_array($partition) && ($partition['schema'] ?? null) === RoboHubEurekaGesamtkarte::SCHEMA) {
            $bindung = $partition['bindung'] ?? null;
            return self::fingerprintGueltig($bindung) ? $bindung : '';
        }
        $teile = is_array($partition) ? ($partition['bestandteile'] ?? null) : null;
        if (!self::bestandteileGueltig($teile)) {
            return '';
        }
        unset($teile['raster']);
        return hash('sha256', json_encode($teile, JSON_THROW_ON_ERROR));
    }

    private static function fingerprintGueltig(mixed $fingerprint): bool
    {
        return is_string($fingerprint) && preg_match('/\A[a-f0-9]{64}\z/D', $fingerprint) === 1;
    }

    private static function bestandteileGueltig(mixed $bestandteile): bool
    {
        if (!is_array($bestandteile) || array_keys($bestandteile) !== [
            'schema', 'kopfmetadaten', 'kartengrenzen', 'raumIds', 'raumgeometrie', 'raumnamen', 'raster',
        ] || ($bestandteile['schema'] ?? null) !== 'eureka-partitionsbestandteile-v2') {
            return false;
        }
        foreach (['kopfmetadaten', 'kartengrenzen', 'raumIds', 'raumgeometrie', 'raumnamen', 'raster'] as $feld) {
            if (!is_string($bestandteile[$feld]) ||
                !preg_match('/\A[a-f0-9]{64}\z/D', $bestandteile[$feld])) {
                return false;
            }
        }
        return true;
    }

    private static function leseantwortAuswerten(array $antwort, string $deviceId): array
    {
        if (($antwort['status'] ?? null) !== 200 || ($antwort['lesefehler'] ?? false) !== false ||
            !is_string($antwort['response'] ?? null) || strlen($antwort['response']) > self::MAX_TEXT) {
            throw new RoboHubFehler('partition-http-oder-limit-fehler');
        }
        try { $a = json_decode($antwort['response'], false, 16, JSON_THROW_ON_ERROR); }
        catch (Throwable $e) { throw new RoboHubFehler('partition-json-ungueltig'); }
        if (!$a instanceof stdClass || !in_array($a->errorCode ?? null, [0, '0'], true) ||
            !is_string($a->data ?? null) || !is_string($a->roomNameInfo ?? null)) {
            throw new RoboHubFehler('partition-antwortschema-abgelehnt');
        }
        if (property_exists($a, 'deviceId') && $a->deviceId !== $deviceId) {
            throw new RoboHubFehler('partition-geraet-widerspruechlich');
        }
        return self::partitionAuswerten($a->data, $a->roomNameInfo);
    }

    /** Interne ID → Name-Zuordnung; niemals unmittelbar ausgeben/loggen. */
    public static function partitionPruefen(string $text, string $roomNameInfo): array
    {
        return self::partitionAuswerten($text, $roomNameInfo)['raeume'];
    }

    private static function partitionAuswerten(string $text, string $roomNameInfo): array
    {
        if (strlen($text) > self::MAX_TEXT || !preg_match('/\Amap_zone (?:-?[0-9]+ ){7}/D', $text)) {
            throw new RoboHubFehler('partition-format-unbekannt');
        }
        $teile = explode(' ', trim($text));
        $kopf = [];
        for ($i = 1; $i <= 7; $i++) { $kopf[] = self::zahl($teile[$i]); }
        // Die ersten zwei Felder haben hier keine belegte Identitätssemantik.
        [, , $links, $unten, $rechts, $oben, $anzahl] = $kopf;
        $breite = $rechts - $links + 1;
        $hoehe = $oben - $unten + 1;
        if ($breite <= 0 || $hoehe <= 0 || $breite * $hoehe > self::MAX_PIXEL ||
            $anzahl < 1 || $anzahl > 1024 || count($teile) !== 9 + 5 * $anzahl) {
            throw new RoboHubFehler('partition-laenge-oder-grenzen-ungueltig');
        }
        $namen = self::objektLesen($roomNameInfo, 131072);
        $raeume = [];
        $raumgeometrie = [];
        $vergebeneNamen = [];
        for ($i = 0; $i < $anzahl; $i++) {
            $offset = 8 + 5 * $i;
            // Im Partitiontext stehen die Werte als id, left, bottom, right, top.
            [$id, $l, $u, $r, $o] = array_map([self::class, 'zahl'], array_slice($teile, $offset, 5));
            if ($id <= 0 || isset($raeume[$id])) {
                throw new RoboHubFehler('raum-id-ungueltig-oder-doppelt');
            }
            $geometriefehler = [];
            if ($l < $links) { $geometriefehler[] = 'raum-links-ausserhalb-karte'; }
            if ($r > $rechts) { $geometriefehler[] = 'raum-rechts-ausserhalb-karte'; }
            if ($u < $unten) { $geometriefehler[] = 'raum-unten-ausserhalb-karte'; }
            if ($o > $oben) { $geometriefehler[] = 'raum-oben-ausserhalb-karte'; }
            if ($l > $r) { $geometriefehler[] = 'raum-links-groesser-rechts'; }
            if ($u > $o) { $geometriefehler[] = 'raum-unten-groesser-oben'; }
            if ($geometriefehler !== []) {
                $fehler = new RoboHubFehler('raum-geometrie-widerspruechlich');
                $fehler->diagnosecodes = $geometriefehler;
                throw $fehler;
            }
            $name = $namen[$id] ?? null;
            if (!is_string($name) || $name === '' || trim($name) !== $name || strlen($name) > 256 ||
                preg_match('/\p{C}/u', $name) !== 0 || preg_match('/\A[\s\p{Z}]*\z/u', $name) !== 0 ||
                in_array($name, $vergebeneNamen, true)) {
                throw new RoboHubFehler('raumname-fehlt-oder-widerspruechlich');
            }
            $raeume[$id] = $name;
            $raumgeometrie[$id] = [$l, $u, $r, $o];
            $vergebeneNamen[] = $name;
        }
        // Raster: Base64 (auch URL-Alphabet), danach DEFLATE/GZIP.
        // Geometrie und Raster werden geprüft und nur als Fingerprint gebunden;
        // daraus wird keine eigenständige Kartenkennung abgeleitet.
        $raster = $teile[8 + 5 * $anzahl];
        if (!preg_match('/\A[A-Za-z0-9+\/_-]+={0,2}\z/D', $raster) || strlen($raster) % 4 !== 0) {
            throw new RoboHubFehler('partition-raster-ungueltig');
        }
        $komprimiert = base64_decode(strtr($raster, '-_', '+/'), true);
        $pixel = $komprimiert === false ? false : @zlib_decode($komprimiert, self::MAX_PIXEL);
        if ($pixel === false || strlen($pixel) !== $breite * $hoehe) {
            throw new RoboHubFehler('partition-raster-ungueltig');
        }
        $decoder = @inflate_init(str_starts_with($komprimiert, "\x1f\x8b") ? ZLIB_ENCODING_GZIP : ZLIB_ENCODING_DEFLATE);
        if ($decoder === false || @inflate_add($decoder, $komprimiert, ZLIB_FINISH) !== $pixel ||
            inflate_get_status($decoder) !== ZLIB_STREAM_END || inflate_get_read_len($decoder) !== strlen($komprimiert)) {
            throw new RoboHubFehler('partition-raster-ungueltig');
        }
        ksort($raumgeometrie, SORT_NUMERIC);
        $raumIds = array_keys($raumgeometrie);
        $teilhash = static fn(string $art, mixed $wert): string => hash('sha256', json_encode([
            'eureka-partitionsbestandteil-v2', $art, $wert,
        ], JSON_THROW_ON_ERROR));
        return [
            'raeume' => $raeume,
            'fingerprint' => hash('sha256', json_encode([
                'eureka-unsuffigierte-partition-v1',
                'grenzen' => [$links, $unten, $rechts, $oben],
                'raeume' => $raumgeometrie,
                'raster' => hash('sha256', $pixel),
            ], JSON_THROW_ON_ERROR)),
            'bestandteile' => [
                'schema' => 'eureka-partitionsbestandteile-v2',
                // Die Semantik der ersten beiden Herstellerfelder ist nicht
                // belegt. Sie waren und bleiben außerhalb des Gesamthashs.
                'kopfmetadaten' => $teilhash('kopfmetadaten', [$kopf[0], $kopf[1]]),
                'kartengrenzen' => $teilhash('kartengrenzen', [$links, $unten, $rechts, $oben]),
                'raumIds' => $teilhash('raumIds', $raumIds),
                'raumgeometrie' => $teilhash('raumgeometrie', $raumgeometrie),
                'raumnamen' => $teilhash('raumnamen', array_map(static fn(int $id): string => $raeume[$id], $raumIds)),
                'raster' => $teilhash('raster', hash('sha256', $pixel)),
            ],
        ];
    }

    private static function zahl(string $wert): int
    {
        if (!preg_match('/\A(?:0|-?[1-9][0-9]{0,8})\z/D', $wert)) {
            throw new RoboHubFehler('partition-zahl-ungueltig');
        }
        return (int)$wert;
    }

    /** Flaches JSON-Objekt; JSON-Duplikate auch mit escaped Schlüsseln ablehnen. */
    private static function objektLesen(string $json, int $limit): array
    {
        if (strlen($json) > $limit) { throw new RoboHubFehler('json-groessenlimit'); }
        try { $objekt = json_decode($json, false, 8, JSON_THROW_ON_ERROR); }
        catch (Throwable $e) { throw new RoboHubFehler('json-ungueltig'); }
        if (!$objekt instanceof stdClass) { throw new RoboHubFehler('json-objekt-erforderlich'); }
        $string = '"(?:[^"\\\\\x00-\x1f]|\\\\(?:["\\\\/bfnrt]|u[0-9a-fA-F]{4}))*"';
        $paar = '~\G\s*(' . $string . ')\s*:\s*(' . $string . '|-?(?:0|[1-9][0-9]*))\s*~';
        $rest = trim($json);
        $rest = substr($rest, 1, -1);
        $offset = 0;
        $werte = [];
        if (trim($rest) === '') { return []; }
        while ($offset < strlen($rest)) {
            if (!preg_match($paar, $rest, $m, 0, $offset)) {
                throw new RoboHubFehler('json-feldformat-unbekannt');
            }
            $key = json_decode($m[1], true, 8, JSON_THROW_ON_ERROR);
            if (array_key_exists($key, $werte)) { throw new RoboHubFehler('json-schluessel-doppelt'); }
            $werte[$key] = json_decode($m[2], true, 8, JSON_THROW_ON_ERROR);
            $offset += strlen($m[0]);
            if ($offset === strlen($rest)) { break; }
            if ($rest[$offset++] !== ',' || $offset === strlen($rest)) {
                throw new RoboHubFehler('json-ungueltig');
            }
        }
        return $werte;
    }

}
