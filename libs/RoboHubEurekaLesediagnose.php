<?php

declare(strict_types=1);

/** Dekodiert die beiden E20-B2-Antworten und reduziert den Verlauf auf Strukturmerkmale. */
final class RoboHubEurekaLesediagnose
{
    public const VERLAUF_MAX_EINTRAEGE = 2;

    public static function httpStatusPruefen(array $antwort): void
    {
        $status = $antwort['status'] ?? null;
        if ($status !== 200 || ($antwort['lesefehler'] ?? false) !== false) {
            $fehler = new RoboHubFehler('Eureka: HTTP-Leseabruf abgelehnt' .
                (is_int($status) && $status >= 100 && $status <= 599 ? ' (HTTP ' . $status . ').' : '.'));
            if ($status === 429) {
                $fehler->warteSekunden = 60;
            }
            throw $fehler;
        }
    }

    /** B2-Hüllen können data verschachteln oder den Frame als Bytearray enthalten. */
    public static function b8Antwort(array $antwort, string $deviceId, int $unterbefehl, string $produktId = '',
        bool $erpErforderlich = false): array
    {
        self::httpStatusPruefen($antwort);
        $wert = self::jsonObjekt($antwort, 65536);
        if (!in_array($wert->errorCode ?? null, [0, '0'], true)) {
            throw new RoboHubFehler('Eureka: Cloud-Erfolg für B2 fehlt.');
        }
        if ($erpErforderlich || property_exists($wert, 'msg') || property_exists($wert, 'reason')) {
            $wert = self::erpB2Daten($wert, $deviceId, $produktId, $antwort['requestNonce'] ?? null);
        }
        while ($wert instanceof stdClass) {
            self::antwortGeraetPruefen($wert, $deviceId);
            if (array_diff(array_keys(get_object_vars($wert)), ['data', 'deviceId', 'errorCode', 'message']) ||
                (property_exists($wert, 'errorCode') && !in_array($wert->errorCode, [0, '0'], true)) ||
                (property_exists($wert, 'message') && !is_string($wert->message))) {
                throw new RoboHubFehler('Eureka: Unbekannte oder widersprüchliche B2-Antworthülle.');
            }
            $wert = $wert->data ?? null;
        }
        if (is_array($wert) && $wert !== [] && count($wert) <= 256 &&
            count(array_filter($wert, 'is_int')) === count($wert) && min($wert) >= 0 && max($wert) <= 255) {
            $hex = bin2hex(pack('C*', ...$wert));
        } elseif (is_string($wert) && preg_match('/\A(?:0x)?([0-9a-f]{24,512})\z/iD', trim($wert), $m)) {
            $hex = $m[1];
        } else {
            throw new RoboHubFehler('Eureka: B2-Antwort enthält keinen eindeutigen Rahmen.');
        }
        RoboHubEurekaProtokoll::pruefeRahmen($hex);
        $b = array_values(unpack('C*', hex2bin($hex)));
        if (!in_array($unterbefehl, [6, 8], true) || count($b) < ($unterbefehl === 6 ? 17 : 18) ||
            array_slice($b, 9, 3) !== [3, 0x32, $unterbefehl]) {
            throw new RoboHubFehler('Eureka: B2-Rahmen passt nicht zur Leseabfrage.');
        }
        if ($unterbefehl === 6) {
            return [
                'multfloorsupport' => (bool)($b[12] & 0x80),
                'mapsavesupport' => (bool)($b[13] & 0x20),
                'autoSyncFloorName' => (bool)($b[14] & 0x02),
                'supportMapBackUp' => (bool)($b[14] & 0x08),
                'supportMapBackUpV2' => (bool)($b[15] & 0x10),
            ];
        }
        return ['multfloor_switch' => $b[12], 'relatedFloor' => $b[13], 'floorCount' => $b[14],
            'maxfloorRoh' => $b[15], 'floorset1' => $b[16]];
    }

    private static function erpB2Daten(stdClass $h, string $deviceId, string $produktId, mixed $requestNonce): string
    {
        $daten = $h->data ?? null;
        if (array_diff(array_keys(get_object_vars($h)), ['errorCode', 'msg', 'reason', 'data']) ||
            ($h->msg ?? null) !== 'success' || ($h->reason ?? null) !== 'success' ||
            !$daten instanceof stdClass ||
            array_diff(array_keys(get_object_vars($daten)), ['nonce', 'requestNonce', 'productId', 'deviceId', 'data', 'version']) ||
            ($daten->version ?? null) !== 1 || !is_string($daten->data ?? null) ||
            !is_string($daten->nonce ?? null) || !preg_match('~\A[A-Za-z0-9+/=_-]{64}\z~D', $daten->nonce)) {
            throw new RoboHubFehler('Eureka: Unbekannte oder widersprüchliche B2-Antworthülle.');
        }
        if (($daten->deviceId ?? null) !== $deviceId || $produktId === '' || ($daten->productId ?? null) !== $produktId) {
            throw new RoboHubFehler('Eureka: Lesedaten beziehen sich auf ein anderes Gerät oder Produkt.');
        }
        if (!is_string($requestNonce) || !preg_match('/\A[0-9a-f]{32}\z/D', $requestNonce) ||
            ($daten->requestNonce ?? null) !== $requestNonce) {
            throw new RoboHubFehler('Eureka: B2-Antwort gehört nicht zur aktuellen Anfrage.');
        }
        return $daten->data;
    }

    public static function verlaufAntwort(array $antwort, string $deviceId): array
    {
        self::httpStatusPruefen($antwort);
        $json = self::jsonObjekt($antwort, 131072);
        foreach (['code', 'errorCode'] as $feld) {
            if (property_exists($json, $feld) && !in_array($json->$feld, [0, '0'], true)) {
                if ($feld === 'errorCode' && in_array($json->$feld, [1, '1'], true) &&
                    ($json->msg ?? null) === 'Invalid start number or end number of records') {
                    throw new RoboHubFehler('Eureka: Verlaufsdienst hat den angeforderten Eintragsbereich abgelehnt.');
                }
                throw new RoboHubFehler('Eureka: Verlaufsdienst hat den Leseabruf abgelehnt.');
            }
        }
        if (!($json->data ?? null) instanceof stdClass || !is_array($json->data->list ?? null) ||
            count($json->data->list) > self::VERLAUF_MAX_EINTRAEGE) {
            throw new RoboHubFehler('Eureka: Verlaufsantwort passt nicht zum angeforderten Eintragsbereich.');
        }
        self::antwortGeraetPruefen($json, $deviceId);
        self::antwortGeraetPruefen($json->data, $deviceId);
        foreach ($json->data->list as $eintrag) {
            if (!$eintrag instanceof stdClass) {
                throw new RoboHubFehler('Eureka: Verlaufseintrag ist ungültig.');
            }
            self::antwortGeraetPruefen($eintrag, $deviceId);
        }
        $felder = [];
        $erster = $json->data->list[0] ?? null;
        if ($erster !== null) {
            $erlaubt = ['tid', 'start_stamp', 'cleanModeCode', 'area', 'worktime', 'mapUrl', 'trackUrl',
                'mapId', 'houseId', 'relatedFloor', 'mapVersion', 'mapRevision', 'room', 'roomId',
                'roomIds', 'roomIdList', 'roomName', 'roomNames', 'roomNameInfo', 'roomInfo'];
            $felder = array_values(array_intersect($erlaubt, array_keys(get_object_vars($erster))));
        }
        return ['eintraege' => count($json->data->list), 'erkannteFelder' => $felder];
    }

    public static function verlaufBenutzer(array $antwort): string
    {
        self::httpStatusPruefen($antwort);
        $json = self::jsonObjekt($antwort, RoboHubEurekaUserSelf::MAX_ANTWORT);
        if (property_exists($json, 'code') && !in_array($json->code, [0, '0'], true)) {
            throw new RoboHubFehler('Eureka: Kontolesung für den Verlauf abgelehnt.');
        }
        return RoboHubEurekaUserSelf::kennung($antwort);
    }

    private static function antwortGeraetPruefen(stdClass $objekt, string $deviceId): void
    {
        if (property_exists($objekt, 'deviceId') && $objekt->deviceId !== $deviceId) {
            throw new RoboHubFehler('Eureka: Lesedaten beziehen sich auf ein anderes Gerät.');
        }
    }

    /** Nach erfolgreichem Dekodieren zusätzlich doppelte JSON-Schlüssel ablehnen. */
    public static function jsonObjekt(array $antwort, int $limit): stdClass
    {
        $text = $antwort['response'] ?? null;
        if (!is_string($text) || strlen($text) > $limit) {
            throw new RoboHubFehler('Eureka: Leseantwort fehlt oder überschreitet das Antwortlimit.');
        }
        try {
            $objekt = json_decode($text, false, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new RoboHubFehler('Eureka: Leseantwort enthält ungültiges JSON.');
        }
        if (!$objekt instanceof stdClass ||
            preg_match_all('/"(?:[^"\\\\]|\\\\.)*"|[{}\[\]:,]|[^\s{}\[\]:,]+/s', $text, $treffer) === false) {
            throw new RoboHubFehler('Eureka: Leseantwort enthält kein JSON-Objekt.');
        }
        $stack = [];
        $tokens = $treffer[0];
        foreach ($tokens as $i => $token) {
            if ($token === '{' || $token === '[') {
                $stack[] = [];
            } elseif ($token === '}' || $token === ']') {
                array_pop($stack);
            } elseif (str_starts_with($token, '"') && ($tokens[$i + 1] ?? null) === ':') {
                $schluessel = json_decode($token, true, 2, JSON_THROW_ON_ERROR);
                $ebene = count($stack) - 1;
                if (isset($stack[$ebene][$schluessel])) {
                    throw new RoboHubFehler('Eureka: Leseantwort enthält doppelte JSON-Schlüssel.');
                }
                $stack[$ebene][$schluessel] = true;
            }
        }
        return $objekt;
    }
}
