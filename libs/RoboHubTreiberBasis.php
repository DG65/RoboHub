<?php

declare(strict_types=1);

require_once __DIR__ . '/RoboHubModell.php';

/**
 * Gemeinsame Grundlage der Hersteller-Treiber (0.67.4): Debug-Kanal, HTTP-Aufruf und die Leerfassungen für
 * Fähigkeiten, die viele Treiber nicht haben (keine Karte, keine Echtzeit). Ein Treiber überschreibt nur, was er
 * wirklich kann. Herstellerlogik (Anmeldung, Auswertung, Befehle) bleibt bewusst im jeweiligen Treiber.
 */
abstract class RoboHubTreiberBasis implements RoboHubTreiber
{
    /** HTTP-Zeitgrenzen in Sekunden — je Treiber per Konstante anpassbar. */
    protected const HTTP_ZEIT = 20;
    protected const HTTP_VERBINDEN = 8;

    /** @var callable|null fn(string $thema, string $text) */
    public $debug = null;

    /** Ohne Karte: leere Räume, kein Bild. */
    public function karte(array $buendel, array $geraet): array
    {
        return ['raeume' => [], 'bild' => '', 'marken' => [], 'station' => null];
    }

    /** Ohne Live-Karte: wie karte() ohne Inhalt. */
    public function liveKarte(array $buendel, array $geraet): array
    {
        return ['raeume' => [], 'bild' => '', 'marken' => [], 'station' => null];
    }

    /** Echtzeit über das Konto (MQTT/WebSocket) — Standard: keine. */
    public function echtzeitMoeglich(): bool
    {
        return false;
    }

    /**
     * Beginnt die Zertifikatskette des Echtzeit-Servers vor 1970? Dann lehnt Symcon ab 9.1 (Rust-TLS) sie ab und das Konto
     * schließt die Echtzeit 24 h, statt ewig neu zu verbinden. Standard: nein — Fehler gelten als Störung, das Konto verbindet
     * selbst neu (Forum alsk1 144636/248: Roborock fälschlich gesperrt).
     */
    public function zertifikatVor1970(): bool
    {
        return false;
    }

    public function mqttZiel(array $geraete, array $buendel): array
    {
        return ['', 0];
    }

    public function mqttTopic(array $geraet, array $buendel): string
    {
        return '';
    }

    public function mqttZugang(array $buendel): array
    {
        return ['', ''];
    }

    public function pushLesen(string $payload): array
    {
        return [];
    }

    /**
     * Ein HTTP-Aufruf; Rückgabe [Status, Text] bzw. [0, Fehlertext]. curl statt Sys_GetURLContentEx, weil diese kein
     * POST kann (SUITE.md Stolperstein 11). Zertifikate werden geprüft (curl-Standard, System-Wurzeln). Der Prüfstand
     * ersetzt genau diese Methode. Eigene Zertifikate/Kopfzeilen: Treiber überschreibt sie (Kärcher, STIHL).
     */
    protected function http(string $methode, string $url, array $headers, ?string $body): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST  => $methode,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_TIMEOUT        => static::HTTP_ZEIT,
            CURLOPT_CONNECTTIMEOUT => static::HTTP_VERBINDEN,
            CURLOPT_ENCODING       => '',
        ]);
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }
        $text = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $fehler = curl_error($ch);
        if ($text === false) {
            return [0, $fehler];
        }
        return [$status, (string)$text];
    }

    protected function dbg(string $thema, string $text): void
    {
        if (is_callable($this->debug)) {
            ($this->debug)($thema, $text);
        }
    }
}
