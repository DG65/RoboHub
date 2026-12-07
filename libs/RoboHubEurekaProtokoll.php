<?php
declare(strict_types=1);

require_once __DIR__ . '/RoboHubModell.php';

final class RoboHubEurekaNutzdatenfehler extends RuntimeException
{
}

/** Validierung und Erzeugung der für den E20 bestätigten B8-Rahmen. */
final class RoboHubEurekaProtokoll
{
    public const FAMILIE = 'midea-b8-v0';
    public const MAX_RAEUME_PRO_AUFTRAG = 10;
    /** Produktiv bestätigtes E20-Evo-Plus-Profil, ohne installationsspezifische Geräte-ID. */
    public const E20_ZUORDNUNGEN = [[
        'identifikation' => [
            'productModel' => 'E20 Evo Plus',
            'sn8' => '750Y0015',
            'protoVersion' => 0,
            'platform' => 'robozone',
            'plugin' => ['name' => 'T0xB8_750Y0015.zip', 'versionName' => '2.5.4'],
        ],
        'familie' => self::FAMILIE,
        'beleg' => 'Produktiv bestätigtes E20-Evo-Plus-Profil',
    ]];

    /** AA, Länge ohne AA, B8, sechs reservierte Bytes, Typ, Body, Prüfsumme. */
    public static function rahmen(array $body, int $typ): string
    {
        if (!array_is_list($body) || count($body) < 1 || count($body) > 245 ||
            !in_array($typ, [2, 3], true)) {
            throw new RoboHubFehler('Eureka: Ungültige Rahmenparameter.');
        }
        foreach ($body as $byte) {
            if (!is_int($byte) || $byte < 0 || $byte > 255) {
                throw new RoboHubFehler('Eureka: Ungültiges Protokollbyte.');
            }
        }
        $bytes = [0xAA, 10 + count($body), 0xB8, 0, 0, 0, 0, 0, 0, $typ, ...$body];
        $bytes[] = (-array_sum(array_slice($bytes, 1))) & 0xFF;
        return strtoupper(bin2hex(pack('C*', ...$bytes)));
    }

    public static function pruefeRahmen(string $hex): void
    {
        if (strlen($hex) % 2 !== 0 || !ctype_xdigit($hex)) {
            throw new RoboHubFehler('Eureka: Protokollrahmen benötigt vollständige Hexbytes.');
        }
        if (strlen($hex) < 24 || strlen($hex) > 512) {
            throw new RoboHubFehler('Eureka: Rahmenlänge außerhalb 12 bis 256 Bytes.');
        }
        $b = array_values(unpack('C*', hex2bin($hex)));
        // Dieselben Prüfbedingungen, getrennte feste Fehler ohne Rohdaten.
        if ($b[0] !== 0xAA || $b[2] !== 0xB8) {
            throw new RoboHubFehler('Eureka: Rahmenkopf ungültig.');
        }
        if ($b[1] !== count($b) - 1) {
            throw new RoboHubFehler('Eureka: Rahmenlänge ungültig.');
        }
        if (array_slice($b, 3, 6) !== [0, 0, 0, 0, 0, 0]) {
            throw new RoboHubFehler('Eureka: Reservierte Rahmenbytes ungültig.');
        }
        if (!in_array($b[9], [2, 3], true)) {
            throw new RoboHubFehler('Eureka: Rahmentyp ungültig.');
        }
        if ((array_sum(array_slice($b, 1)) & 0xFF) !== 0) {
            throw new RoboHubFehler('Eureka: Rahmenprüfsumme ungültig.');
        }
    }

    /** Getrennte Prüfung eines unaufgeforderten 04-Rahmens; Befehls-/B8-Typen bleiben unverändert. */
    public static function pruefeEchtzeitRahmen(string $hex): void
    {
        if (strlen($hex) % 2 !== 0 || !ctype_xdigit($hex) || strlen($hex) < 24 || strlen($hex) > 512) {
            throw new RoboHubEurekaNutzdatenfehler('Eureka: Echtzeitrahmen ist ungültig.');
        }
        $b = array_values(unpack('C*', hex2bin($hex)));
        if ($b[0] !== 0xAA || $b[2] !== 0xB8 || $b[1] !== count($b) - 1 ||
            array_slice($b, 3, 6) !== [0, 0, 0, 0, 0, 0] || $b[9] !== 4 ||
            (array_sum(array_slice($b, 1)) & 0xFF) !== 0) {
            throw new RoboHubEurekaNutzdatenfehler('Eureka: Echtzeitrahmen ist ungültig.');
        }
    }

    public static function start(int $fan, int $water, int $mode): string
    {
        // Für den E20 sind nur 1/2/3 bestätigt; keine allgemeinen Defaults.
        if (!in_array($fan, [1, 2, 3], true) || $water < 0 || $water > 3 || $mode !== 8) {
            throw new RoboHubFehler('Eureka: Nicht bestätigte Reinigungsparameter.');
        }
        return self::rahmen([0x22, 0x02, 0, 2, 0, $mode, $fan, 0, $water, 0, 0], 2);
    }

    /**
     * Reiner Modus-10-Generator. $raeume ist eine geordnete Liste aus
     * ['id' => int, 'durchgaenge' => int]; die Reihenfolge wird unverändert serialisiert.
     */
    public static function raumstart(int $fan, int $water, array $raeume): string
    {
        if (!in_array($fan, [1, 2, 3], true) || $water < 0 || $water > 3 ||
            !array_is_list($raeume) || count($raeume) < 1 || count($raeume) > self::MAX_RAEUME_PRO_AUFTRAG) {
            throw new RoboHubFehler('Eureka: Ungültige Raumreinigungsparameter.');
        }
        $paare = [];
        $verwendet = [];
        foreach ($raeume as $raum) {
            if (!is_array($raum) || count($raum) !== 2 ||
                !array_key_exists('id', $raum) || !array_key_exists('durchgaenge', $raum) ||
                array_diff(array_keys($raum), ['id', 'durchgaenge']) !== []) {
                throw new RoboHubFehler('Eureka: Ungültiges Raumreinigungspaar.');
            }
            $id = $raum['id'];
            $durchgaenge = $raum['durchgaenge'];
            if (!is_int($id) || $id < 1 || $id > 255 || isset($verwendet[$id]) ||
                !is_int($durchgaenge) || !in_array($durchgaenge, [1, 2, 3], true)) {
                throw new RoboHubFehler('Eureka: Ungültiges Raumreinigungspaar.');
            }
            $verwendet[$id] = true;
            $paare[] = $id;
            $paare[] = $durchgaenge;
        }
        $paare = array_pad($paare, 2 * self::MAX_RAEUME_PRO_AUFTRAG, 0);
        return self::rahmen([0x22, 0x02, 0, 2, 0, 0x0A, $fan, 0, $water, 0, ...$paare], 2);
    }

    /** Bestätigte E20-Werte: aus=0, an=1. */
    public static function teppichmodus(mixed $wert): string
    {
        if (!is_int($wert) || !in_array($wert, [0, 1], true)) {
            throw new RoboHubFehler('Eureka: Nicht belegter Teppichmodus.');
        }
        return self::rahmen([0x22, 0x0C, $wert], 2);
    }

    public static function pause(): string { return self::rahmen([0x22, 0x1B, 0], 2); }
    public static function fortsetzen(): string { return self::rahmen([0x22, 0x1C, 0], 2); }
    public static function station(): string { return self::rahmen([0x22, 0x01, 0], 2); }

    /** Fehlende Werte bleiben fehlend; widersprüchliche Identitäten werden abgewiesen. */
    public static function identifikation(array $geraet): array
    {
        $roh = array_key_exists('roh', $geraet) ? $geraet['roh'] : [];
        if (!is_array($roh) || (array_key_exists('product', $roh) && !is_array($roh['product']))) {
            throw new RoboHubFehler('Eureka: Ungültige Geräteidentifikation.');
        }
        $product = $roh['product'] ?? [];
        $id = $geraet['id'] ?? null;
        $rohId = $roh['deviceId'] ?? null;
        if (!is_string($id) || !preg_match('/\A[A-Za-z0-9_-]{1,128}\z/D', $id) ||
            ((!is_string($rohId) && !is_int($rohId)) || (string)$rohId !== $id)) {
            throw new RoboHubFehler('Eureka: Ungültige oder widersprüchliche Geräte-ID.');
        }
        $ident = [];
        foreach (['productModel', 'sn8', 'protoVersion', 'platform'] as $feld) {
            $werte = [];
            foreach ([$product, $roh] as $quelle) {
                if (array_key_exists($feld, $quelle)) {
                    $wert = $quelle[$feld];
                    if ($feld === 'protoVersion' && ($wert === 0 || $wert === '0')) {
                        $wert = 0;
                    }
                    if (($feld !== 'protoVersion' && (!is_string($wert) || trim($wert) === '')) ||
                        ($feld === 'protoVersion' && !is_int($wert))) {
                        throw new RoboHubFehler('Eureka: Ungültige Protokollidentifikation.');
                    }
                    $werte[] = $wert;
                }
            }
            if (count($werte) === 2 && $werte[0] !== $werte[1]) {
                throw new RoboHubFehler('Eureka: Widersprüchliche Protokollidentifikation.');
            }
            $ident[$feld] = $werte[0] ?? null;
        }
        if (isset($geraet['modell']) && $geraet['modell'] !== $ident['productModel']) {
            throw new RoboHubFehler('Eureka: Widersprüchliches Gerätemodell.');
        }
        $plugins = [];
        foreach ([[$roh, 'panel'], [$product, 'plugin']] as [$quelle, $feld]) {
            if (!array_key_exists($feld, $quelle)) { continue; }
            $plugin = $quelle[$feld];
            if (!is_array($plugin) || !isset($plugin['name'], $plugin['versionName']) ||
                !is_string($plugin['name']) || trim($plugin['name']) === '' ||
                !is_string($plugin['versionName']) || trim($plugin['versionName']) === '') {
                throw new RoboHubFehler('Eureka: Ungültige Steuerplugin-Identifikation.');
            }
            $plugins[] = ['name' => $plugin['name'], 'versionName' => $plugin['versionName']];
        }
        if (count($plugins) === 2 && $plugins[0] !== $plugins[1]) {
            throw new RoboHubFehler('Eureka: Widersprüchliche Steuerplugins.');
        }
        $ident['plugin'] = $plugins[0] ?? null;
        return $ident;
    }

    /** Exakte, separat belegte Zuordnung aller Merkmale; niemals aus Modellnamen raten. */
    public static function pruefeZuordnung(array $geraet, array $zuordnungen): void
    {
        $ident = self::identifikation($geraet);
        if (in_array(null, $ident, true)) {
            throw new RoboHubFehler('Eureka: Geräteidentifikation unvollständig; keine Gerätefreigabe.');
        }
        foreach ($zuordnungen as $zuordnung) {
            if (($zuordnung['identifikation'] ?? null) === $ident &&
                ($zuordnung['familie'] ?? null) === self::FAMILIE &&
                is_string($zuordnung['beleg'] ?? null) && trim($zuordnung['beleg']) !== '') {
                return;
            }
        }
        throw new RoboHubFehler('Eureka: Geräte-Protokollzuordnung nicht bestätigt.');
    }
}
