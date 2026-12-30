<?php

declare(strict_types=1);

require_once __DIR__ . '/RoboHubText.php';

// Treiber und Hilfsklassen erst laden, wenn sie gebraucht werden: Ein Konto braucht nur den Treiber seines
// Herstellers, nicht alle 20 (~800 KB Code bei jedem Takt, jeder Echtzeitmeldung und jeder Roboter-Anfrage).
// Klasse RoboHubXyz → libs/RoboHubXyz.php; Nebenklassen (z. B. RoboHubNarwalVerbindung) kommen mit ihrer Hauptdatei.
if (!defined('ROBOHUB_LADER')) {
    define('ROBOHUB_LADER', true);
    spl_autoload_register(static function (string $klasse): void {
        if (strncmp($klasse, 'RoboHub', 7) === 0 && preg_match('/^RoboHub[A-Za-z0-9]+$/', $klasse) === 1) {
            $datei = __DIR__ . '/' . $klasse . '.php';
            if (is_file($datei)) {
                require_once $datei;
            }
        }
    });
}

// ===========================================================================
// Herstellerneutrales Datenmodell von RoboHub.
//
// Jeder Hersteller-Treiber (heute Dreame/MOVA, später z. B. Roborock,
// Ecovacs) übersetzt seine Rohwerte auf genau diese Werte. Die
// Roboter-Instanz kennt nur dieses Modell — Variablen, Bedienung und
// Formular sind dadurch für alle Hersteller gleich.
//
// Grundregel (SUITE.md Stolperstein 15): Was die Quelle nicht liefert, ist
// null — nie 0 oder ein „harmlos wirkender" Platzhalter.
// ===========================================================================

final class RoboHubModell
{
    /** Anmelde-Assistent (mehrseitiges Popup) statt Formularfelder: ab Symcon 9.1. */
    public static function mitAssistent(): bool
    {
        return version_compare(IPS_GetKernelVersion(), '9.1', '>=');
    }

    // Geräteklassen. Der Treiber meldet sie je Gerät; die Roboter-Instanz
    // legt nur die Variablen an, die zur Klasse passen.
    public const KLASSE_SAUGER = 'sauger';   // Saug-/Wischroboter
    public const KLASSE_MAEHER = 'maeher';   // Rasenmähroboter
    public const KLASSE_FENSTER = 'fenster'; // Fensterputzroboter — nur angezeigt, nicht anlegbar (0.52.3)

    // Grund, warum ein Gerät aus der Kontoliste nicht angelegt werden kann (Feld „nichtSteuerbar“).
    public const NICHT_STEUERBAR_BLUETOOTH = 'bluetooth';   // App steuert es nur per Bluetooth, die Cloud kennt keinen Weg
    public const NICHT_STEUERBAR_FEHLT = 'fehlt';           // Geräteart noch nicht unterstützt

    /** Text für die Anzeige (Konto-Zusammenfassung, Konfigurator). */
    public static function nichtSteuerbarText(string $grund): string
    {
        return $grund === self::NICHT_STEUERBAR_BLUETOOTH
            ? RoboHubText::t('only Bluetooth — not controllable via the cloud')
            : RoboHubText::t('not supported yet');
    }

    public static function klasseText(string $klasse): string
    {
        if ($klasse === self::KLASSE_MAEHER) {
            return RoboHubText::t('robotic lawn mower');
        }
        return $klasse === self::KLASSE_FENSTER ? RoboHubText::t('window-cleaning robot') : RoboHubText::t('robot vacuum/mop');
    }

    // Normalisierter Betriebszustand (Variable „Zustand").
    // „Reinigt" heißt beim Mäher „Mäht" (Beschriftung je Klasse, siehe
    // zustandsName()), der Zahlenwert bleibt gleich — Skripte und Ereignisse
    // funktionieren dadurch klassenübergreifend.
    public const ZUSTAND_UNBEKANNT      = -1;
    public const ZUSTAND_BEREIT         = 0;  // steht, nicht in der Station
    public const ZUSTAND_REINIGT        = 1;
    public const ZUSTAND_PAUSIERT       = 2;
    public const ZUSTAND_ZURUECK        = 3;  // fährt zur Station
    public const ZUSTAND_LAEDT          = 4;
    public const ZUSTAND_GELADEN        = 5;  // in der Station, voll
    public const ZUSTAND_STATIONSARBEIT = 6;  // Mopp waschen, trocknen, Staub absaugen …
    public const ZUSTAND_FEHLER         = 7;
    public const ZUSTAND_SCHLAF         = 8;
    public const ZUSTAND_KARTIERUNG     = 9;
    public const ZUSTAND_AKTUALISIERUNG = 10; // Firmware-Update
    public const ZUSTAND_WETTERPAUSE    = 11; // Mäher: Regen/Frost-Pause

    public const ZUSTAENDE = [
        self::ZUSTAND_UNBEKANNT      => ['Unknown', 'question'],
        self::ZUSTAND_BEREIT         => ['Ready', 'robot'],
        self::ZUSTAND_REINIGT        => ['Cleaning', 'broom'],
        self::ZUSTAND_PAUSIERT       => ['Paused', 'pause'],
        self::ZUSTAND_ZURUECK        => ['Returning to base', 'house'],
        self::ZUSTAND_LAEDT          => ['Charging', 'battery-bolt'],
        self::ZUSTAND_GELADEN        => ['Docked', 'battery-full'],
        self::ZUSTAND_STATIONSARBEIT => ['Station busy', 'droplet'],
        self::ZUSTAND_FEHLER         => ['Error', 'triangle-exclamation'],
        self::ZUSTAND_SCHLAF         => ['Sleeping', 'moon'],
        self::ZUSTAND_KARTIERUNG     => ['Mapping', 'map'],
        self::ZUSTAND_AKTUALISIERUNG => ['Updating firmware', 'download'],
        self::ZUSTAND_WETTERPAUSE    => ['Weather pause', 'cloud-rain'],
    ];

    /** Beschriftung eines Zustands passend zur Geräteklasse. */
    public static function zustandsName(int $zustand, string $klasse): string
    {
        if ($klasse === self::KLASSE_MAEHER && $zustand === self::ZUSTAND_REINIGT) {
            return RoboHubText::t('Mowing');
        }
        return RoboHubText::wert(self::ZUSTAENDE[$zustand][0] ?? self::ZUSTAENDE[self::ZUSTAND_UNBEKANNT][0]);
    }

    // Befehle (Variable „Befehl", Aktionsvariable).
    public const BEFEHL_START   = 1;
    public const BEFEHL_PAUSE   = 2;
    public const BEFEHL_STOPP   = 3;
    public const BEFEHL_STATION = 4;
    public const BEFEHL_ORTEN   = 5;
    // Stationsaufgaben (0.52.0, Forum tobitobsen 144636/171). Nur Treiber, die sie in befehlsumfang() melden, bekommen sie
    // angeboten — Treiber ohne RoboHubBefehlsumfang kennen nur BEFEHLE_GRUND.
    public const BEFEHL_ABSAUGEN       = 6;
    public const BEFEHL_MOPP_WASCHEN   = 7;
    public const BEFEHL_MOPP_TROCKNEN  = 8;
    public const BEFEHL_STATION_STOPP  = 9;
    /** Stationsfehler quittieren wie „Erledigt“ in der App (0.68.0, Roborock). */
    public const BEFEHL_STATION_FEHLER = 10;

    /** Die fünf Grundbefehle (vor 0.52.0 die ganze Liste) — Vorgabe für Treiber ohne eigenen Befehlsumfang. */
    public const BEFEHLE_GRUND = ['start', 'pause', 'stopp', 'station', 'orten'];

    public const BEFEHLE = [
        self::BEFEHL_START   => ['Start / resume', 'play'],
        self::BEFEHL_PAUSE   => ['Pause', 'pause'],
        self::BEFEHL_STOPP   => ['Stop', 'stop'],
        self::BEFEHL_STATION => ['Return to base', 'house'],
        self::BEFEHL_ORTEN   => ['Locate', 'location-dot'],
        self::BEFEHL_ABSAUGEN      => ['Empty dustbin', 'trash-can'],
        self::BEFEHL_MOPP_WASCHEN  => ['Wash mop', 'faucet'],
        self::BEFEHL_MOPP_TROCKNEN => ['Dry mop', 'sun'],
        self::BEFEHL_STATION_STOPP => ['Stop station task', 'circle-xmark'],
        self::BEFEHL_STATION_FEHLER => ['Clear station error', 'circle-check'],
    ];

    /** Befehlswert → Befehlsname, wie ihn die Treiber in befehl() erwarten. */
    public const BEFEHLSNAMEN = [
        self::BEFEHL_START   => 'start',
        self::BEFEHL_PAUSE   => 'pause',
        self::BEFEHL_STOPP   => 'stopp',
        self::BEFEHL_STATION => 'station',
        self::BEFEHL_ORTEN   => 'orten',
        self::BEFEHL_ABSAUGEN      => 'absaugen',
        self::BEFEHL_MOPP_WASCHEN  => 'moppWaschen',
        self::BEFEHL_MOPP_TROCKNEN => 'moppTrocknen',
        self::BEFEHL_STATION_STOPP => 'stationStopp',
        self::BEFEHL_STATION_FEHLER => 'stationFehlerBeheben',
    ];

    /**
     * Felder, die ein Treiber in zustand() liefern darf (alle optional —
     * angelegt wird eine Variable erst, wenn der Treiber einen Wert liefert,
     * so bekommt ein Mäher nie eine „Staubbeutel"-Variable).
     * ident => [Name, Variablentyp, Einheit/Suffix, Nachkommastellen, Position]
     */
    public const FELDER = [
        'Messer'             => ['Blades', 1, ' %', 0, 55],
        'Reinigungsbuerste'  => ['Cleaning brush', 1, ' %', 0, 56],
        'Wartung'            => ['Robot maintenance', 1, ' %', 0, 57],
        // Reststunden wie in den Hersteller-Apps. Sauger: vom Gerät geliefert
        // (ganze Stunden), Mäher: aus den Minutenzählern gerechnet (0,1 h).
        'HauptbuersteRest'      => ['Main brush hours left', 2, ' h', 0, 80],
        'SeitenbuersteRest'     => ['Side brush hours left', 2, ' h', 0, 81],
        'FilterRest'            => ['Filter hours left', 2, ' h', 0, 82],
        'MoppRest'              => ['Mop/roller hours left', 2, ' h', 0, 83],
        'SensorenRest'          => ['Sensors hours left', 2, ' h', 0, 84],
        'AbwasserfilterRest'    => ['Waste water outlet filter hours left', 2, ' h', 0, 88],
        'SchmutzwasserbehaelterRest' => ['Dirty water tank hours left', 2, ' h', 0, 89],
        'MesserRest'            => ['Blades hours left', 2, ' h', 1, 85],
        'ReinigungsbuersteRest' => ['Cleaning brush hours left', 2, ' h', 1, 86],
        'WartungRest'           => ['Robot maintenance in', 2, ' h', 1, 87],
        'Regensensor'        => ['Rain detected', 0, '', 0, 65],
        'Zustand'            => ['State', 1, '', 0, 10],
        'ZustandRoh'         => ['State (vendor)', 3, '', 0, 11],
        'Fehler'             => ['Error', 3, '', 0, 12],
        'Meldung'            => ['Last message', 3, '', 0, 13],
        'Akku'               => ['Battery', 1, ' %', 0, 20],
        'Laedt'              => ['Charging', 0, '', 0, 21],
        'AkkuTemperatur'     => ['Battery temperature', 2, ' °C', 1, 22],
        'AkkuSpannung'       => ['Battery voltage', 2, ' V', 2, 23],
        'Ladezyklen'         => ['Charge cycles', 1, '', 0, 24],
        'WlanSignal'         => ['WLAN-Signal', 1, ' dBm', 0, 25],
        'Reinigungsmodus'    => ['Cleaning mode', 3, '', 0, 30],
        'Saugstufe'          => ['Suction level', 3, '', 0, 31],
        'Wassermenge'        => ['Water level', 3, '', 0, 32],
        'Durchgaenge'        => ['Cleaning passes', 3, '', 0, 33],
        'Kantenreinigung'    => ['Edge cleaning', 3, '', 0, 34],
        'BehaelterVoll'      => ['When the bin is full', 3, '', 0, 35],
        'Schnitthoehe'       => ['Cutting height', 3, '', 0, 36],
        'Scheinwerfer'       => ['Headlights', 3, '', 0, 37],
        'Maehzeiten'         => ['Mowing times (schedule)', 3, '', 0, 38],
        'Regenverzoegerung'  => ['Rain delay', 3, '', 0, 39],
        'Zeitzuschlag'       => ['Zeitzuschlag', 3, '', 0, 46],
        'Reinigungsroute'    => ['Cleaning route', 3, '', 0, 47],
        // 0.68.0 (Forum AKL 144636/254, MOVA P50 Ultra): Feuchtigkeit beim Wischen 1–32 (Dreame/MOVA 28.1).
        'Feuchtigkeit'       => ['Mop wetness', 3, '', 0, 48],
        'Fahrstil'           => ['Driving style', 3, '', 0, 49],
        'Flaeche'            => ['Cleaned area', 1, ' m²', 0, 40],
        'Dauer'              => ['Cleaning time', 1, ' min', 0, 41],
        'Fortschritt'        => ['Progress', 1, ' %', 0, 42],
        'Hauptbuerste'       => ['Main brush', 1, ' %', 0, 50],
        'Seitenbuerste'      => ['Side brush', 1, ' %', 0, 51],
        'Filter'             => ['Filter', 1, ' %', 0, 52],
        'Mopp'               => ['Mop/roller', 1, ' %', 0, 53],
        'Sensoren'           => ['Sensors', 1, ' %', 0, 54],
        'Abwasserfilter'     => ['Waste water outlet filter', 1, ' %', 0, 58],
        'Schmutzwasserbehaelter' => ['Dirty water tank (robot)', 1, ' %', 0, 59],
        'Waschwanne'         => ['Wash tray', 1, ' %', 0, 66],
        // Roborock zählt die Waschwanne in Moppwäschen (150), nicht in Stunden (Forum alsk1 144636/214).
        'WaschwanneWaeschen' => ['Wash tray: mop washes left', 1, '', 0, 67],
        'Station'            => ['Station', 3, '', 0, 60],
        'Frischwasser'       => ['Clean water', 3, '', 0, 61],
        'Schmutzwasser'      => ['Dirty water', 3, '', 0, 62],
        'Staubbeutel'        => ['Dust bag', 3, '', 0, 63],
        'Reinigungsmittel'   => ['Detergent', 3, '', 0, 64],
        // 0.68.0 (Umfrage 144636/202): Fehler der Station und Restzeit beim Trocknen (Roborock).
        'Stationsfehler'     => ['Station error', 3, '', 0, 68],
        'TrocknenRest'       => ['Mop drying time left', 1, ' min', 0, 69],
        'GesamtFlaeche'      => ['Cleaned area total', 1, ' m²', 0, 70],
        'GesamtDauer'        => ['Cleaning time total', 1, ' h', 0, 71],
        'GesamtAnzahl'       => ['Cleanings total', 1, '', 0, 72],
        'GesamtStrecke'      => ['Distance total', 2, ' km', 1, 73],
        'Messerlaufzeit'     => ['Blade run time total', 2, ' h', 1, 74],
        'Firmware'           => ['Firmware', 3, '', 0, 79],
        'FirmwareUpdate'     => ['Firmware update', 3, '', 0, 78],
        // Einstellungen, die der Treiber unter 'schreibbar' als änderbar meldet.
        'NichtStoeren'       => ['Do not disturb', 0, '', 0, 90],
        'NichtStoerenVon'    => ['Do not disturb from', 3, '', 0, 91],
        'NichtStoerenBis'    => ['Do not disturb until', 3, '', 0, 92],
        'Lautstaerke'        => ['Volume', 1, ' %', 0, 93],
        // Station (0.52.0, Valetudo): Auswahl mit Aktion, sobald der Treiber Optionen liefert.
        'AbsaugIntervall'    => ['Auto-empty interval', 3, '', 0, 94],
        'AbsaugDauer'        => ['Auto-empty duration', 3, '', 0, 95],
        'MoppTrocknenAuto'   => ['Dry mop automatically', 3, '', 0, 96],
        'Trockendauer'       => ['Mop drying time', 3, '', 0, 97],
        'Waschtemperatur'    => ['Mop wash temperature', 3, '', 0, 98],
        // Töne und Leuchten am Roboter (OpenNeato).
        'Tastentoene'        => ['Button sounds', 3, '', 0, 99],
        'Melodien'           => ['Melodies', 3, '', 0, 100],
        'Warntoene'          => ['Warning sounds', 3, '', 0, 101],
        'StandbyLeds'        => ['Standby lights', 3, '', 0, 102],
    ];

    /** Zeitangabe „HH:MM" (00:00–23:59) für Nicht-stören-Zeiten. */
    public static function istUhrzeit(string $t): bool
    {
        return (bool)preg_match('/^([01][0-9]|2[0-3]):[0-5][0-9]$/', $t);
    }
}

/**
 * Schnittstelle jedes Hersteller-Treibers.
 *
 * Alle Methoden werfen bei Fehlschlag RoboHubFehler (mit Klartext für den
 * Nutzer). Ein Token-Bündel ist ein beliebiges Array, das der Treiber
 * selbst versteht — die Konto-Instanz speichert es nur (Attribut, nie
 * Property).
 */
interface RoboHubTreiber
{
    /** Erstanmeldung mit Passwort. Rückgabe: Token-Bündel (ohne Passwort!). */
    public function anmelden(string $konto, string $passwort, string $region): array;

    /** Erneuert das Bündel, falls nötig. Rückgabe: (ggf. neues) Bündel. */
    public function erneuern(array $buendel): array;

    /** Liste der Geräte: [['id' => .., 'name' => .., 'modell' => .., 'klasse' => sauger|maeher, 'online' => bool, 'roh' => [...]], ...] */
    public function geraete(array $buendel): array;

    /** Aktueller Zustand eines Geräts, normalisiert nach RoboHubModell::FELDER plus 'roh'. */
    public function zustand(array $buendel, array $geraet): array;

    /**
     * Räume bzw. Zonen und Kartenbild des Geräts:
     * ['raeume' => [ID => Name], 'bild' => data-URI ('' = keins),
     *  'marken' => [['name', 'x' %, 'y' %], …], 'station' => ['x' %, 'y' %] | null].
     * Leere Liste/leeres Bild, wenn (noch) keine Karte.
     */
    public function karte(array $buendel, array $geraet): array;

    /**
     * Aktuelle Karte während der Arbeit: wie karte(), dazu 'weg' (Stücke in %)
     * und 'roboter' (['x' %, 'y' %, 'winkel']) sowie 'geometrie' für spätere
     * Echtzeit-Positionen.
     */
    public function liveKarte(array $buendel, array $geraet): array;

    /** Normalisiert Rohwerte ohne Netz (für Echtzeit-Meldungen). */
    public function normalisiere(string $modell, array $p): array;

    /** [Host, Port] des Echtzeit-Servers. */
    public function mqttZiel(array $geraete, array $buendel): array;

    /** Topic, auf dem die Cloud Änderungen dieses Geräts meldet. */
    public function mqttTopic(array $geraet, array $buendel): string;

    /** [Benutzer, Passwort] für die Echtzeit-Anmeldung. */
    public function mqttZugang(array $buendel): array;

    /**
     * Echtzeit-Nachricht → ['Geräte-ID' => ['siid.piid' => Wert]] (nur relevante Werte).
     * Eine Roboterposition steht unter dem Schlüssel '_position' als [x mm, y mm, Winkel].
     */
    public function pushLesen(string $payload): array;

    /** Setzt den Verschleißzähler eines Teils zurück (Ident wie in FELDER, z. B. „Filter"). */
    public function zuruecksetzen(array $buendel, array $geraet, string $teil): string;

    /** Führt einen Befehl aus; Rückgabe: Klartext („gesendet …"). */
    public function befehl(array $buendel, array $geraet, string $befehl, array $parameter): string;
}

/**
 * Optional für Treiber, deren Geräte nicht alle fünf Grundbefehle kennen
 * (z. B. Mäher ohne „Stopp" oder ohne „Orten"). Die Befehl-Variable und
 * die Kachel bieten dann nur diese an; ohne die Schnittstelle gelten alle.
 */
interface RoboHubBefehlsumfang
{
    /** Befehlsnamen aus RoboHubModell::BEFEHLSNAMEN, die dieses Gerät kennt. */
    public function befehlsumfang(array $buendel, array $geraet): array;
}

/** Optional für Treiber, deren Software keinen eigenen Update-Hinweis liefert: neueste veröffentlichte Fassung nachsehen. */
interface RoboHubFirmwarePruefung
{
    /** Neueste veröffentlichte Version, z. B. „0.15". */
    public function neuesteFirmware(): string;

    /** Text für die Variable „Firmware-Update"; null, wenn sich nichts vergleichen lässt. */
    public function firmwareHinweis(array $daten, string $neueste): ?string;
}

final class RoboHubFehler extends Exception
{
    /** Sekunden, die der Treiber laut Gegenstelle warten soll (0 = unbekannt). */
    public $warteSekunden = 0;
    /**
     * true = der Roboter selbst antwortet nicht (schläft, aus, kein WLAN) — Cloud und Anmeldung sind in Ordnung.
     * Beim Abruf keine Warnung, der Roboter gilt nur als „nicht erreichbar" (Forum lugge 144636/92).
     */
    public $geraetOffline = false;

    /** Fehler „Roboter antwortet nicht" (siehe $geraetOffline). */
    public static function offline(string $text, int $code = 0): self
    {
        $f = new self($text, $code);
        $f->geraetOffline = true;
        return $f;
    }
    /** true = Zugangsschlüssel ungültig, neue Anmeldung nötig. */
    public $anmeldungNoetig = false;
    /**
     * Zwischenstand einer zweistufigen Anmeldung (z. B. Ecovacs verlangt eine
     * Bestätigung per E-Mail-Code). Leer = keine zweite Stufe.
     */
    public $vorstufe = [];
}
