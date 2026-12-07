<?php
declare(strict_types=1);

/**
 * Konservative E20-Fehlerauswertung. Die kurzen Texte sind eigenständig und
 * beschreiben nur die für die Interoperabilität beobachtete Bedeutung.
 */
final class RoboHubEurekaFehler
{
    public const MAX_ALTER = 180;

    /** Beobachtete, lokal behebbare Fehler. */
    private const LOESBAR = [
        1 => ['loesbar-1', 'Staubbehälter prüfen'],
        2 => ['loesbar-2', 'Räder ohne Bodenkontakt'],
        3 => ['loesbar-3', 'Antriebsräder blockiert'],
        4 => ['loesbar-4', 'Seitenbürste blockiert'],
        5 => ['loesbar-5', 'Hauptbürste blockiert'],
        6 => ['loesbar-6', 'Saugmotor überlastet'],
        7 => ['loesbar-7', 'Stoßfänger prüfen'],
        8 => ['loesbar-8', 'LiDAR-Sensor prüfen'],
        9 => ['loesbar-9', 'Absturzsensoren prüfen'],
        10 => ['loesbar-10', 'Akkuladung zu niedrig'],
        11 => ['loesbar-11', 'Roboter steht schräg'],
        12 => ['loesbar-12', 'LiDAR-Sensor blockiert'],
        13 => ['loesbar-13', 'Kantensensor prüfen'],
        14 => ['loesbar-14', 'Startposition liegt in einem gesperrten Bereich'],
        15 => ['loesbar-15', 'Starkes Magnetfeld erkannt'],
        16 => ['loesbar-16', 'LiDAR-Sensor blockiert'],
        17 => ['loesbar-17', 'Wischpad prüfen'],
        18 => ['loesbar-18', 'Räder rutschen'],
        19 => ['loesbar-19', 'Laden nicht möglich'],
        21 => ['loesbar-21', 'Wischmodul prüfen'],
        23 => ['loesbar-23', 'Staubabsaugung prüfen'],
        24 => ['loesbar-24', 'Staubbehälter leeren'],
        25 => ['loesbar-25', 'Verbindung zur Absaugstation gestört'],
        26 => ['loesbar-26', 'Roboter steht schräg'],
        160 => ['loesbar-160', 'Luftkanal prüfen'],
        161 => ['loesbar-161', 'Bluetooth-Verbindung gestört'],
    ];

    /** Beobachtete Systemfehler. */
    private const NEUSTART = [
        1 => ['system-1', 'LiDAR-Kommunikation gestört'],
        2 => ['system-2', 'Interne Kommunikation gestört'],
        3 => ['system-3', 'Interner Systemfehler'],
    ];

    /** Beobachtete Warnungen. */
    private const WARNUNG = [
        1 => ['warnung-1', 'Neue Umgebung erkannt'],
        2 => ['warnung-2', 'Akkuladung niedrig'],
        3 => ['warnung-3', 'Staubbehälter prüfen'],
        4 => ['warnung-4', 'Wassertank leer'],
        5 => ['warnung-5', 'Laden nicht möglich'],
        6 => ['warnung-6', 'Absturzsensoren reinigen'],
        7 => ['warnung-7', 'Akkutemperatur außerhalb des Betriebsbereichs'],
        8 => ['warnung-8', 'Moppanhebung prüfen'],
        9 => ['warnung-9', 'Selbstentleerung unterbrochen'],
        10 => ['warnung-10', 'Staubkanal prüfen'],
        11 => ['warnung-11', 'Deckel der Absaugstation geöffnet'],
        12 => ['warnung-12', 'Staubbeutel prüfen'],
        13 => ['warnung-13', 'Staubbehälter leeren'],
        14 => ['warnung-14', 'Räder rutschen'],
        15 => ['warnung-15', 'Bluetooth-Verbindung gestört'],
        16 => ['warnung-16', 'Kindersicherung aktiv'],
        17 => ['warnung-17', 'Akkutemperatur außerhalb des Betriebsbereichs'],
    ];

    public static function anzahlJeKlasse(): array
    {
        return [1 => count(self::LOESBAR), 2 => count(self::NEUSTART), 3 => count(self::WARNUNG)];
    }

    /** Beobachtete Cloud-Sonderfälle; nicht für numerische MQTT-Daten verwenden. */
    public static function dekodieren(int $klasse, int $code, bool $echtzeit = false): array
    {
        $basis = ['klasse' => $klasse, 'code' => $code, 'echtzeit' => $echtzeit,
            'aktiv' => false, 'stoerung' => false, 'warnung' => false,
            'bekannt' => false, 'ignoriert' => false, 'schluessel' => null,
            'text' => 'kein Fehler'];
        if ($klasse === 0) {
            return $basis;
        }
        // Diese beobachteten Kombinationen sind keine Fehleranzeige.
        if (($code === 0 && in_array($klasse, [1, 2, 3], true)) ||
            ($klasse === 1 && $code === 10) || ($klasse === 3 && $code === 3 && $echtzeit)) {
            $basis['ignoriert'] = $klasse !== 0 && $code !== 0;
            return $basis;
        }
        $tabelle = match ($klasse) { 1 => self::LOESBAR, 2 => self::NEUSTART, 3 => self::WARNUNG, default => [] };
        $eintrag = $tabelle[$code] ?? null;
        $basis['aktiv'] = true;
        $basis['warnung'] = $klasse === 3;
        $basis['stoerung'] = $klasse !== 3;
        if ($eintrag !== null) {
            [$basis['schluessel'], $basis['text']] = $eintrag;
            $basis['bekannt'] = true;
        } else {
            // Unbekannte Werte niemals als Entwarnung behandeln.
            $art = $klasse === 3 ? 'Warnung' : 'Störung';
            $basis['text'] = sprintf('Unbekannte %s (Fehlerklasse %d, Fehlercode %d)', $art, $klasse, $code);
        }
        return $basis;
    }

    /** Fehlerbefund aus einer validierten B8-Cloud-Statusantwort. */
    public static function meldung(
        string $quelle, string $geraet, int $empfangen, int $klasse, int $code, bool $echtzeit = false
    ): array {
        if ($quelle !== 'b8-status' || $geraet === '' || $empfangen <= 0) {
            throw new InvalidArgumentException('Eureka: Fehlerquellenbindung ist ungültig.');
        }
        $d = self::dekodieren($klasse, $code, $echtzeit);
        return $d + ['quelle' => $quelle, 'geraet' => $geraet, 'empfangen' => $empfangen,
            'status' => $d['ignoriert'] ? 'ignoriert' : ($d['aktiv'] ? 'aktiv' : 'frei')];
    }

    /**
     * Allgemeiner, aber belegter Arbeitszustand aus MQTT 04/42. Der Zustand
     * fault bestätigt eine Störung, enthält jedoch ausdrücklich keinen
     * Fehlercode und darf deshalb keine konkrete Ursache vortäuschen.
     */
    public static function arbeitszustand(string $geraet, int $empfangen, bool $fault): array
    {
        if ($geraet === '' || $empfangen <= 0) {
            throw new InvalidArgumentException('Eureka: MQTT-Arbeitszustandsbindung ist ungültig.');
        }
        return ['quelle' => 'mqtt-04/42', 'geraet' => $geraet, 'empfangen' => $empfangen,
            'klasse' => -1, 'code' => -1, 'echtzeit' => true, 'bekannt' => false,
            'ignoriert' => false, 'schluessel' => null, 'warnung' => false,
            'status' => $fault ? 'aktiv' : 'frei', 'aktiv' => $fault,
            'stoerung' => $fault,
            'text' => $fault ? 'Störung – Ursache unbekannt' : 'kein Fehler'];
    }

    /**
     * Shadow-deviceFault ist nicht vollständig dokumentiert. Eindeutige
     * Klassen-/Codeobjekte werden dekodiert; alles andere bleibt sichtbar.
     */
    public static function leererFehlerbefund(mixed $wert): bool
    {
        return $wert === [] ||
            ($wert instanceof stdClass && (array)$wert === []);
    }

    public static function shadow(array $p, string $geraet, int $empfangen): array
    {
        $fehlerzustand = in_array($p['state'] ?? null, ['error', 'fault'], true) ||
            in_array($p['parentState'] ?? null, ['error', 'fault'], true);
        $basis = ['quelle' => 'shadow-get', 'geraet' => $geraet, 'empfangen' => $empfangen,
            'klasse' => -1, 'code' => -1, 'echtzeit' => false, 'bekannt' => false,
            'ignoriert' => false, 'schluessel' => null, 'warnung' => false];
        if (!array_key_exists('deviceFault', $p)) {
            return $fehlerzustand
                ? $basis + ['status' => 'aktiv', 'aktiv' => true, 'stoerung' => true,
                    'text' => 'Störung – Ursache unbekannt']
                : $basis + ['status' => 'unbekannt', 'aktiv' => false, 'stoerung' => false,
                    'text' => 'Unbekannt'];
        }
        if (self::leererFehlerbefund($p['deviceFault'])) {
            return $fehlerzustand
                ? $basis + ['status' => 'aktiv', 'aktiv' => true, 'stoerung' => true,
                    'text' => 'Störung – Ursache unbekannt']
                : $basis + ['status' => 'frei', 'aktiv' => false, 'stoerung' => false,
                    'text' => 'kein Fehler'];
        }
        $paar = self::fehlerpaar($p['deviceFault']);
        if ($paar !== null) {
            $d = self::dekodieren($paar[0], $paar[1], false);
            // Ein expliziter Fehlerzustand hat Vorrang vor Warnungen und
            // unterdrückten Fehlerpaaren, deren Ursache keine Störung erklärt.
            if ($fehlerzustand && !$d['stoerung']) {
                return $basis + ['klasse' => $paar[0], 'code' => $paar[1],
                    'status' => 'aktiv', 'aktiv' => true, 'stoerung' => true,
                    'text' => 'Störung – Ursache unbekannt'];
            }
            // Ein unterdrückter deviceFault ist keine belastbare Entwarnung.
            if ($d['ignoriert']) {
                return $basis + ['klasse' => $paar[0], 'code' => $paar[1], 'status' => 'unbekannt',
                    'aktiv' => false, 'stoerung' => false, 'text' => 'Unbekannt'];
            }
            return $d + ['quelle' => 'shadow-get', 'geraet' => $geraet,
                'empfangen' => $empfangen, 'status' => $d['aktiv'] ? 'aktiv' : 'frei'];
        }
        return $basis + ['status' => 'aktiv', 'aktiv' => true, 'stoerung' => true,
            'text' => 'Unbekannte Störung (deviceFault nicht numerisch zuordenbar)'];
    }

    /** Liefert nur eine vollständig eindeutige numerische Klasse-/Code-Kombination. */
    private static function fehlerpaar(mixed $wert): ?array
    {
        if (!is_array($wert)) { return null; }
        if (array_is_list($wert)) {
            if (count($wert) === 2 && self::ganzzahl($wert[0]) !== null && self::ganzzahl($wert[1]) !== null) {
                return [self::ganzzahl($wert[0]), self::ganzzahl($wert[1])];
            }
            if (count($wert) === 1) { return self::fehlerpaar($wert[0]); }
            return null;
        }
        foreach ([['class', 'code'], ['faultClass', 'faultCode'], ['faultType', 'faultCode'],
            ['fehlerklasse', 'fehlercode']] as [$k, $c]) {
            if (array_key_exists($k, $wert) && array_key_exists($c, $wert)) {
                $klasse = self::klasse($wert[$k]);
                $code = self::ganzzahl($wert[$c]);
                return $klasse !== null && $code !== null ? [$klasse, $code] : null;
            }
        }
        return null;
    }

    private static function klasse(mixed $wert): ?int
    {
        if (is_string($wert)) {
            $name = ['solvable' => 1, 'restart' => 2, 'warning' => 3][strtolower($wert)] ?? null;
            if ($name !== null) { return $name; }
        }
        return self::ganzzahl($wert);
    }

    private static function ganzzahl(mixed $wert): ?int
    {
        if (is_int($wert)) { return $wert; }
        return is_string($wert) && preg_match('/\A(?:0|[1-9][0-9]*)\z/D', $wert) ? (int)$wert : null;
    }

    /** Leerer, persistierbarer Gerätestand. */
    public static function leer(string $geraet): array
    {
        return ['version' => 1, 'geraet' => $geraet, 'quellen' => [], 'letzte' => null];
    }

    /**
     * Führt Quellen zeit- und bindungsbewusst zusammen. Eine Shadow-Entwarnung
     * darf einen B8-Fehler nicht löschen; eine gleichwertige neuere Quelle darf es.
     */
    public static function uebernehmen(array $stand, ?array $meldung, string $geraet, int $jetzt): array
    {
        if (($stand['version'] ?? null) !== 1 || ($stand['geraet'] ?? null) !== $geraet ||
            !is_array($stand['quellen'] ?? null)) {
            $stand = self::leer($geraet);
        }
        $vorher = self::bewerten($stand, $jetzt);
        $angenommen = false;
        if ($meldung !== null && self::meldungGueltig($meldung) &&
            hash_equals($geraet, $meldung['geraet']) && $meldung['empfangen'] <= $jetzt &&
            $jetzt - $meldung['empfangen'] <= self::MAX_ALTER) {
            $quelle = $meldung['quelle'];
            $alt = $stand['quellen'][$quelle] ?? null;
            if (!is_array($alt) || ($alt['empfangen'] ?? 0) <= $meldung['empfangen']) {
                if ($meldung['status'] !== 'ignoriert') {
                    $stand['quellen'][$quelle] = $meldung;
                    $angenommen = true;
                    if ($meldung['status'] === 'frei') {
                        foreach ($stand['quellen'] as $name => $ereignis) {
                            if (($ereignis['status'] ?? null) === 'aktiv' &&
                                self::rang((string)$name) <= self::rang($quelle) &&
                                ($ereignis['empfangen'] ?? PHP_INT_MAX) <= $meldung['empfangen']) {
                                unset($stand['quellen'][$name]);
                            }
                        }
                    }
                }
            }
        }
        $bewertung = self::bewerten($stand, $jetzt);
        if ($angenommen && $bewertung['StoerungAktiv'] &&
            $meldung !== null && $meldung['status'] === 'aktiv' &&
            $bewertung['Fehler'] === $meldung['text'] &&
            $bewertung['Fehlerklasse'] === $meldung['klasse'] &&
            $bewertung['Fehlercode'] === $meldung['code']) {
            $signatur = implode(':', [$meldung['klasse'], $meldung['code'], (int)$meldung['warnung'], $meldung['text']]);
            // Die Signatur bleibt als letzter historischer Befund auch nach
            // einer Entwarnung erhalten. Deshalb ist dieselbe Signatur allein
            // kein Beweis für dasselbe Ereignis: War unmittelbar vorher keine
            // Störung aktiv, beginnt ein neues Ereignis mit neuer Zeit.
            if (($stand['letzte']['signatur'] ?? null) !== $signatur || !$vorher['StoerungAktiv']) {
                // Ein fortlaufendes Ereignis kann später genauer bezeichnet
                // werden. Text/Signatur werden aktualisiert, der Beginn bleibt.
                $laufendesEreignis = $vorher['StoerungAktiv'] &&
                    is_int($stand['letzte']['zeit'] ?? null) && $stand['letzte']['zeit'] > 0;
                $stand['letzte'] = ['signatur' => $signatur, 'text' => $meldung['text'],
                    'zeit' => $laufendesEreignis ? (int)$stand['letzte']['zeit'] : $meldung['empfangen'],
                    'bekannt' => $meldung['bekannt']];
            }
        }
        $stand['ausgabe'] = self::bewerten($stand, $jetzt);
        $stand['angenommen'] = $angenommen;
        return $stand;
    }

    private static function bewerten(array $stand, int $jetzt): array
    {
        $frisch = [];
        $veraltetAktiv = [];
        foreach ($stand['quellen'] as $quelle => $m) {
            if (!self::meldungGueltig($m) || $m['empfangen'] > $jetzt) { continue; }
            if ($jetzt - $m['empfangen'] <= self::MAX_ALTER) { $frisch[$quelle] = $m; }
            elseif ($m['status'] === 'aktiv') { $veraltetAktiv[$quelle] = $m; }
        }
        $aktive = array_filter($frisch, static fn(array $m): bool => $m['status'] === 'aktiv');
        if ($aktive !== []) {
            uasort($aktive, static function (array $a, array $b): int {
                return [(int)$b['stoerung'], self::rang($b['quelle']), $b['empfangen']]
                    <=> [(int)$a['stoerung'], self::rang($a['quelle']), $a['empfangen']];
            });
            $m = reset($aktive);
            return self::ausgabe($m, true, $stand['letzte'] ?? null);
        }
        $freie = array_filter($frisch, static fn(array $m): bool => $m['status'] === 'frei');
        if ($freie !== []) {
            uasort($freie, static fn(array $a, array $b): int =>
                [self::rang($b['quelle']), $b['empfangen']] <=> [self::rang($a['quelle']), $a['empfangen']]);
            $frei = reset($freie);
            foreach ($veraltetAktiv as $quelle => $m) {
                if (self::rang((string)$quelle) > self::rang($frei['quelle'])) {
                    return self::ausgabe(null, false, $stand['letzte'] ?? null);
                }
            }
            return self::ausgabe($frei, true, $stand['letzte'] ?? null);
        }
        return self::ausgabe(null, false, $stand['letzte'] ?? null);
    }

    private static function ausgabe(?array $m, bool $aktuell, ?array $letzte): array
    {
        return ['Fehler' => $m['text'] ?? 'Unbekannt',
            'StoerungAktiv' => ($m['stoerung'] ?? false) && ($m['aktiv'] ?? false),
            'WarnungAktiv' => ($m['warnung'] ?? false) && ($m['aktiv'] ?? false),
            'Fehlerklasse' => $m['aktiv'] ?? false ? $m['klasse'] : -1,
            'Fehlercode' => $m['aktiv'] ?? false ? $m['code'] : -1,
            'LetzteStoerung' => (string)($letzte['text'] ?? ''),
            'LetzteStoerungZeitpunkt' => (int)($letzte['zeit'] ?? 0),
            'FehlerstatusAktuell' => $aktuell];
    }

    private static function rang(string $quelle): int
    {
        return match ($quelle) {
            'b8-status' => 2,
            'shadow-get', 'mqtt-04/42' => 1,
            default => 0,
        };
    }

    private static function meldungGueltig(mixed $m): bool
    {
        return is_array($m) && in_array($m['quelle'] ?? null,
            ['shadow-get', 'b8-status', 'mqtt-04/42'], true) &&
            is_string($m['geraet'] ?? null) && $m['geraet'] !== '' && is_int($m['empfangen'] ?? null) &&
            in_array($m['status'] ?? null, ['aktiv', 'frei', 'unbekannt', 'ignoriert'], true) &&
            is_int($m['klasse'] ?? null) && is_int($m['code'] ?? null) && is_string($m['text'] ?? null) &&
            is_bool($m['aktiv'] ?? null) && is_bool($m['stoerung'] ?? null) && is_bool($m['warnung'] ?? null);
    }
}
