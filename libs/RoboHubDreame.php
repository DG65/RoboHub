<?php

declare(strict_types=1);

require_once __DIR__ . '/RoboHubModell.php';
require_once __DIR__ . '/RoboHubKartenbild.php';

// ===========================================================================
// RoboHub-Treiber für die Dreame- und MOVA-Cloud (Dreamehome-/MOVAhome-App).
//
// Quellen (MIT-lizenziert, am Quellcode gegengelesen am 11.10.2026, nicht aus
// Zusammenfassungen):
//   • github.com/TA2k/ioBroker.dreame 0.4.12 (main.js, lib/dreame.js,
//     lib/specs/*, docs/mower-protocol.md) — Login, Endpunkte, Mäher
//   • github.com/Tasshack/dreame-vacuum 2.0.1 (dreame/types.py, device.py,
//     protocol.py) — Property-Zuordnung, Zustands- und Fehlerwerte
//
// Grundsätze:
//   • Passwort nur für die Erstanmeldung; danach trägt der (rotierende)
//     Refresh-Token. Läuft er ab, meldet der Treiber „Anmeldung nötig".
//   • Abfrage per HTTP (kein MQTT in Version 0.1). Einige neuere Sauger —
//     belegt für dreame.vacuum.r95475 (Aqua10 Ultra Roller Complete) —
//     liefern Zustand und Akku NICHT per get_properties, sondern nur per
//     MQTT-Push. Beides steht aber in der Geräteliste (latestStatus/battery);
//     dieselbe Lösung nutzt ioBroker (_bridgeStatusSummary).
//   • Unbekannte/fehlende Werte bleiben null, nie 0.
// ===========================================================================

class RoboHubDreame implements RoboHubTreiber
{
    private const MARKEN = [
        'dreame' => [
            'domain'  => 'iot.dreame.tech',
            'tenant'  => '000000',
            'basic'   => 'ZHJlYW1lX2FwcHYxOkFQXmR2QHpAU1FZVnhOODg=',
            'rlc'     => 'EETjszu*XI5znHsI',
            'prefix'  => '10000',
        ],
        'mova' => [
            'domain'  => 'iot.mova-tech.com',
            'tenant'  => '000002',
            'basic'   => 'bW92YV9hcHA6VjdLb0NoTFc4dkhBQ3FHYg==',
            'rlc'     => 'gigxlmqwZ]7oWZUF',
            'prefix'  => '20000',
        ],
    ];

    // Salt für den Passwort-Hash, in beiden Referenzprojekten identisch.
    private const SALT = 'RAylYC%fmSKp7%Tq';
    private const PORT = 13267;

    // Erneuern, wenn der Zugangsschlüssel in weniger als 10 min abläuft.
    private const ERNEUERN_VORLAUF_S = 600;

    /** Optionaler Debug-Kanal: function(string $thema, string $text). */
    public $debug = null;

    private $marke;

    public function __construct(string $marke)
    {
        $this->marke = isset(self::MARKEN[$marke]) ? $marke : 'dreame';
    }

    /** Regionen fürs Formular. Nur „Europa" ist an echten Konten belegt. */
    public static function regionen(): array
    {
        return [
            ['caption' => 'Europe (also DE/AT/CH)', 'value' => 'eu'],
            ['caption' => 'North America (untested)', 'value' => 'us'],
            ['caption' => 'Singapore/Asia (untested)', 'value' => 'sg'],
            ['caption' => 'Russia (untested)', 'value' => 'ru'],
            ['caption' => 'South Korea (untested)', 'value' => 'kr'],
            ['caption' => 'China (untested)', 'value' => 'cn'],
        ];
    }

    // =================================================================
    // Anmeldung
    // =================================================================

    public function anmelden(string $konto, string $passwort, string $region): array
    {
        $region = $this->pruefeRegion($region);
        $body = http_build_query([
            'grant_type' => 'password',
            'scope'      => 'all',
            'platform'   => 'IOS',
            'type'       => 'account',
            'username'   => $konto,
            'password'   => md5($passwort . self::SALT),
            'country'    => 'DE',
            'lang'       => 'de',
        ]);
        $antwort = $this->tokenAnfrage($region, $body, true);
        return $this->buendelAus($antwort, $region);
    }

    public function erneuern(array $buendel): array
    {
        if (empty($buendel['refresh_token'])) {
            $f = new RoboHubFehler(RoboHubText::t('No refresh token available — please sign in again.'));
            $f->anmeldungNoetig = true;
            throw $f;
        }
        if ((int)($buendel['expires_at'] ?? 0) - time() > self::ERNEUERN_VORLAUF_S) {
            return $buendel;
        }
        $region = (string)($buendel['region'] ?? 'eu');
        $body = http_build_query([
            'grant_type'    => 'refresh_token',
            'scope'         => 'all',
            'platform'      => 'IOS',
            'type'          => 'account',
            'refresh_token' => (string)$buendel['refresh_token'],
        ]);
        $antwort = $this->tokenAnfrage($region, $body, false);
        return $this->buendelAus($antwort, $region);
    }

    private function tokenAnfrage(string $region, string $body, bool $erstanmeldung): array
    {
        $headers = $this->basisHeader($region, 'DE');
        $headers[] = 'Content-Type: application/x-www-form-urlencoded';
        $headers[] = 'Dreame-Auth: bearer';
        [$status, $text] = $this->http('POST', $this->basisUrl($region) . '/dreame-auth/oauth/token', $headers, $body);
        $json = json_decode($text, true);

        if ($status >= 400 && $status < 500 && $status !== 429) {
            $grund = is_array($json) ? (string)($json['error_description'] ?? $json['msg'] ?? $json['error'] ?? '') : '';
            $f = new RoboHubFehler($erstanmeldung
                ? RoboHubText::t('Sign-in rejected (HTTP %s%s). Check e-mail, password, vendor and region.', $status, ($grund !== '' ? ': ' . $grund : ''))
                : RoboHubText::t('The access token was rejected (HTTP %s) — please sign in again in the account instance.', $status));
            $f->anmeldungNoetig = !$erstanmeldung;
            throw $f;
        }
        if ($status === 429 || $status >= 500 || $status === 0) {
            $f = new RoboHubFehler($status === 0
                ? RoboHubText::t('Vendor cloud not reachable (%s).', $text)
                : RoboHubText::t('Vendor cloud responds with HTTP %s — try again later.', $status));
            $f->warteSekunden = $status === 0 ? 120 : 300;
            throw $f;
        }
        if (!is_array($json) || empty($json['access_token'])) {
            throw new RoboHubFehler(RoboHubText::t('Unexpected response at sign-in (no access token).'));
        }
        return $json;
    }

    private function buendelAus(array $antwort, string $region): array
    {
        return [
            'marke'         => $this->marke,
            'region'        => preg_match('/^[a-z]{2}$/', (string)($antwort['region'] ?? '')) ? (string)$antwort['region'] : $region,
            'country'       => (string)($antwort['country'] ?? 'DE'),
            'access_token'  => (string)$antwort['access_token'],
            // Der Refresh-Token rotiert — immer den neuen übernehmen.
            'refresh_token' => (string)($antwort['refresh_token'] ?? ''),
            'expires_at'    => time() + max(300, (int)($antwort['expires_in'] ?? 3600)),
            'uid'           => (string)($antwort['uid'] ?? ''),
            'tenant_id'     => (string)($antwort['tenant_id'] ?? self::MARKEN[$this->marke]['tenant']),
        ];
    }

    // =================================================================
    // Geräte
    // =================================================================

    public function geraete(array $buendel): array
    {
        $out = [];
        foreach ($this->geraeteRoh($buendel) as $r) {
            $did = (string)($r['did'] ?? '');
            if ($did === '') {
                continue;
            }
            $modell = (string)($r['model'] ?? '');
            $name = (string)($r['customName'] ?? '');
            if ($name === '') {
                $name = (string)($r['deviceInfo']['displayName'] ?? $modell);
            }
            $out[] = [
                'id'     => $did,
                'name'   => $name,
                'modell' => $modell,
                'klasse' => self::klasseVon($modell),
                'online' => !empty($r['online']),
                'roh'    => ['bindDomain' => $r['bindDomain'] ?? null, 'ver' => $r['ver'] ?? null, 'masterUid' => $r['masterUid'] ?? null],
            ];
        }
        return $out;
    }

    /**
     * Offizielles Produktbild aus der Geräteliste (deviceInfo.mainImage,
     * ersatzweise overlook/icon — Feldnamen aus ioBroker main.js, Beispiel-
     * datensatz). Nur https-Adressen; das Bild wird nicht kopiert, sondern
     * von der Kachel direkt beim Hersteller geladen (wie in der App).
     */
    public static function bildVon(array $record): string
    {
        foreach (['mainImage', 'overlook', 'icon', 'popup', 'sideImage'] as $feld) {
            $url = self::adresseKodieren((string)($record['deviceInfo'][$feld]['imageUrl'] ?? ''));
            if (self::istBildUrl($url)) {
                return $url;
            }
        }
        // Manche Modelle führen nur eine Bilderliste (Objekte mit imageUrl oder Adressen).
        foreach ((array)($record['deviceInfo']['images'] ?? []) as $bild) {
            $url = self::adresseKodieren((string)(is_array($bild) ? ($bild['imageUrl'] ?? '') : $bild));
            if (self::istBildUrl($url)) {
                return $url;
            }
        }
        // Sicherheitsnetz für Modelle, die das Bild an anderer Stelle führen.
        // (Live 11.10.2026: Dreame r9547a und MOVA g2529c liefern mainImage.)
        $treffer = self::bildPfade($record);
        return $treffer ? (string)reset($treffer) : '';
    }

    /**
     * Rohdaten: Inhalt der Bildfelder aus deviceInfo, gekürzt — damit sichtbar
     * wird, wo ein Modell sein Bild führt, wenn bildVon() nichts findet.
     */
    public static function bildFelder(array $record): array
    {
        $out = [];
        foreach (['mainImage', 'overlook', 'icon', 'popup', 'sideImage', 'images'] as $feld) {
            if (!array_key_exists($feld, (array)($record['deviceInfo'] ?? []))) {
                continue;
            }
            $wert = $record['deviceInfo'][$feld];
            $out[$feld] = is_array($wert) || is_string($wert)
                ? self::kuerzen($wert)
                : $wert;
        }
        return $out;
    }

    private static function kuerzen($wert, int $tiefe = 0)
    {
        if (is_string($wert)) {
            return mb_strlen($wert) > 200 ? mb_substr($wert, 0, 200) . '…' : $wert;
        }
        if (!is_array($wert)) {
            return $wert;
        }
        if ($tiefe >= 3) {
            return '[' . count($wert) . ' Einträge]';
        }
        $out = [];
        foreach (array_slice($wert, 0, 10, true) as $k => $v) {
            $out[$k] = self::kuerzen($v, $tiefe + 1);
        }
        return $out;
    }

    /**
     * Dreame führt neuere Bilder mit Leer- und Sonderzeichen im Dateinamen
     * (live 03.12.2026, Aqua 20 Ultra r501ua: „…Complete 欧C 岩纹白.png“).
     * Leerzeichen, Steuer- und Nicht-ASCII-Zeichen sowie " ' < > werden
     * prozentkodiert, vorhandene %-Kodierungen bleiben. Nur für https-Adressen.
     */
    public static function adresseKodieren(string $url): string
    {
        $url = trim($url);
        if (stripos($url, 'https://') !== 0) {
            return $url;
        }
        return (string)preg_replace_callback('/[^\x21-\x7E]|["\'<>]/u', fn ($m) => rawurlencode($m[0]), $url);
    }

    private static function istBildUrl(string $url): bool
    {
        return (bool)preg_match('#^https://[^\s"\'<>]+$#', $url);
    }

    /** Alle https-Bildadressen im Datensatz: [Pfad => URL] (für Rohdaten/Fehlersuche). */
    public static function bildPfade(array $daten, string $pfad = ''): array
    {
        $out = [];
        foreach ($daten as $k => $v) {
            $p = $pfad === '' ? (string)$k : $pfad . '.' . $k;
            if (is_array($v)) {
                $out += self::bildPfade($v, $p);
            } elseif (is_string($v) && self::istBildUrl($u = self::adresseKodieren($v)) && preg_match('#\.(png|jpe?g|webp|gif)(\?|$)#i', $u)) {
                $out[$p] = $u;
            }
        }
        return $out;
    }

    /** Sauger oder Mäher — ioBroker erkennt Mäher ebenfalls am Modellnamen. */
    public static function klasseVon(string $modell): string
    {
        return stripos($modell, 'mower') !== false ? RoboHubModell::KLASSE_MAEHER : RoboHubModell::KLASSE_SAUGER;
    }

    private function geraeteRoh(array $buendel): array
    {
        $antwort = $this->api($buendel, '/dreame-user-iot/iotuserbind/device/listV2', [
            'sharedStatus' => 1, 'current' => 1, 'size' => 100, 'lang' => 'de', 'timestamp' => (int)round(microtime(true) * 1000),
        ]);
        $records = $antwort['data']['page']['records'] ?? null;
        if (!is_array($records)) {
            throw new RoboHubFehler(RoboHubText::t('Unexpected response of the device list.'));
        }
        return $records;
    }

    // =================================================================
    // Zustand
    // =================================================================

    // Abfrageblöcke je Klasse. Klein gehalten, weil ein Block mit einer
    // nicht unterstützten SIID als Ganzes scheitern kann (ioBroker-Befund).
    private const BLOECKE_SAUGER = [
        [[2, 1], [2, 2], [3, 1], [3, 2]],
        [[4, 1], [4, 2], [4, 3], [4, 4], [4, 5], [4, 6], [4, 7], [4, 23], [4, 25], [4, 63]],
        [[9, 2], [10, 2], [11, 1], [16, 1], [18, 1], [35, 2]],
        [[27, 1], [27, 2], [27, 3], [27, 4]],
        [[28, 1]],
        [[12, 2], [12, 3], [12, 4]],
        // Reststunden (ioBroker lib/specs/consumables.js, Einheit h). Eigener
        // Block AM ENDE: die Blocksperre (0.2.1) merkt sich Block-Indizes,
        // neue Blöcke dürfen die bestehenden Indizes nicht verschieben.
        [[9, 1], [10, 1], [11, 2], [16, 2], [18, 2]],
        // Schmutzwasserbehälter am Roboter (Tasshack: 26.1 h, 26.2 %;
        // ioBroker consumables.js andersherum, war bis 0.60 übernommen) und Stunden des Abwasserauslassfilters (Tasshack: 35.1 h,
        // 35.2 % steht schon in Block 2). Ebenfalls am Ende (Blocksperre).
        [[26, 1], [26, 2], [35, 1]],
        // Nicht stören (5.1 an/aus, 5.2/5.3 Zeiten; neuere Geräte stattdessen
        // 5.4 = JSON-Liste von Zeitfenstern) und Lautstärke 7.1 — Tasshack
        // types.py + ioBroker main.js. Getrennte Blöcke, weil nicht jedes
        // Modell alle kennt. Am Ende (Blocksperre, siehe oben).
        [[5, 1], [5, 2], [5, 3], [5, 4]],
        [[7, 1]],
        // Zeitpläne 8.2 (Tasshack SCHEDULE, ioBroker lib/schedule.js). Am Ende (Blocksperre).
        [[8, 2]],
        // Schalter-Einstellungen 4.50 (Tasshack AUTO_SWITCH_SETTINGS: JSON-Liste [{"k","v"}]), daraus die
        // Reinigungsroute „CleanRoute“ (0.53.0, Tester mik). Eigener Block am Ende (Blocksperre).
        [[4, 50]],
    ];
    private const BLOECKE_MAEHER = [
        [[2, 1], [2, 2], [3, 1], [3, 2]],
        [[4, 1], [4, 2], [4, 3], [4, 7]],
    ];

    public function zustand(array $buendel, array $geraet): array
    {
        $did = (string)$geraet['id'];
        $modell = (string)($geraet['modell'] ?? '');
        $klasse = self::klasseVon($modell);

        // 1) Zusammenfassung aus der Geräteliste (online, latestStatus, battery).
        $eintrag = null;
        foreach ($this->geraeteRoh($buendel) as $r) {
            if ((string)($r['did'] ?? '') === $did) {
                $eintrag = $r;
                break;
            }
        }
        if ($eintrag === null) {
            throw new RoboHubFehler(RoboHubText::t('Device %s is no longer in the account.', $did));
        }
        $online = !empty($eintrag['online']);

        // 2) Properties blockweise. Ein Offline-Gerät nicht weiter befragen.
        // Blöcke, auf die dieses Gerät nachweislich nicht antwortet, gibt das
        // Konto in 'ueberspringen' mit (Indizes) — jede unbeantwortete Abfrage
        // kostet sonst einige Sekunden Wartezeit (Live-Befund LiDAX, Block 4.x).
        $ueberspringen = array_map('intval', (array)($geraet['ueberspringen'] ?? []));
        $p = [];
        $fehl = [];
        $ok = [];
        if ($online) {
            foreach ($klasse === RoboHubModell::KLASSE_MAEHER ? self::BLOECKE_MAEHER : self::BLOECKE_SAUGER as $i => $block) {
                if (in_array($i, $ueberspringen, true)) {
                    continue;
                }
                try {
                    $p += $this->leseProperties($buendel, $did, $block);
                    $ok[] = $i;
                } catch (RoboHubFehler $e) {
                    if ($e->anmeldungNoetig || $e->warteSekunden > 0) {
                        throw $e;
                    }
                    $fehl[] = $i;
                }
            }
        }
        $fehlBloecke = count($fehl);
        // Zusammenfassung als Grundwert, echte Abfrage gewinnt (Reihenfolge wie ioBroker).
        if (!isset($p['2.1']) && isset($eintrag['latestStatus']) && $klasse === RoboHubModell::KLASSE_SAUGER) {
            $p['2.1'] = (int)$eintrag['latestStatus'];
        }
        if (!isset($p['3.1']) && isset($eintrag['battery'])) {
            $p['3.1'] = (int)$eintrag['battery'];
        }

        $daten = $this->normalisiere($modell, $p);
        if ($klasse === RoboHubModell::KLASSE_MAEHER && $online) {
            $daten['werte'] += $this->maeherVerschleiss($buendel, $did);
            $einstellungen = $this->maeherEinstellungen($buendel, $did);
            $daten['werte'] += $einstellungen;
            $daten['schreibbar'] = array_keys($einstellungen);
        }
        $daten['online'] = $online;
        $daten['bild'] = self::bildVon($eintrag);
        $daten['bloecke'] = ['ok' => $ok, 'fehl' => $fehl];
        $daten['roh'] = [
            'modell'        => $modell,
            'firmware'      => $eintrag['ver'] ?? null,
            'liste'         => ['online' => $eintrag['online'] ?? null, 'latestStatus' => $eintrag['latestStatus'] ?? null, 'battery' => $eintrag['battery'] ?? null,
                                'felder' => array_keys($eintrag), 'deviceInfo' => array_keys((array)($eintrag['deviceInfo'] ?? [])), 'bilder' => self::bildPfade($eintrag),
                                'bildfelder' => self::bildFelder($eintrag)],
            'properties'    => $p,
            'fehlendeBloecke' => $fehlBloecke,
            'uebersprungeneBloecke' => $ueberspringen,
        ];
        return $daten;
    }

    /**
     * Rohwerte ['siid.piid' => Wert] → normalisierter Zustand (werte/optionen).
     * Ohne Netz — wird auch für Echtzeit-Meldungen (MQTT) genutzt, dort mit
     * dem letzten vollständigen Stand plus den geänderten Werten, damit
     * abgeleitete Werte (z. B. Reinigungsmodus-Tausch) korrekt bleiben.
     */
    public function echtzeitMoeglich(): bool
    {
        return true;
    }

    public function normalisiere(string $modell, array $p): array
    {
        return self::klasseVon($modell) === RoboHubModell::KLASSE_MAEHER
            ? $this->normalisiereMaeher($p, $modell)
            : $this->normalisiereSauger($p);
    }

    // =================================================================
    // Echtzeit (MQTT) — Werte aus ioBroker main.js connectMqtt()
    // =================================================================

    private const MQTT_ERSATZ = ['dreame' => ['app.mt.%s.iot.dreame.tech', 19973], 'mova' => ['app.mt.%s.iot.mova-tech.com', 19974]];

    /**
     * Private Wurzel-CA der Dreame/MOVA-MQTT-Server (nennt sich „GlobalSign
     * Root CA", ist aber eine eigene Stelle — mit öffentlichen CAs schlägt die
     * Prüfung fehl). Am 11.10.2026 von 10000.mt.eu.iot.dreame.tech:19973 und
     * app.mt.eu.iot.mova-tech.com:19974 gelesen, beide identisch, gültig bis
     * 2969, SHA-256 6D:B9:EA:84:C7:E4:C9:AE:C6:92:CD:54:0F:F5:23:81:F5:E3:7D:
     * AE:47:DF:8E:BE:B9:48:A4:46:1A:EA:E4:25. Damit prüft RoboHub Zertifikat
     * UND Hostnamen, statt die Prüfung (wie ioBroker) abzuschalten.
     */
    public const MQTT_WURZEL = <<<PEM
-----BEGIN CERTIFICATE-----
MIIDDzCCAfegAwIBAgIJAPvMK3fFXUEgMA0GCSqGSIb3DQEBCwUAMB0xGzAZBgNV
BAMMEkdsb2JhbFNpZ24gUm9vdCBDQTAgFw02OTEyMzExNjAwMDBaGA8yOTY5MDUw
MjE2MDAwMFowHTEbMBkGA1UEAwwSR2xvYmFsU2lnbiBSb290IENBMIIBIjANBgkq
hkiG9w0BAQEFAAOCAQ8AMIIBCgKCAQEAtdVI+1rZpIpB8YlmnzWFnvJyGzlBbxEh
RwgSanox6OypwX27htEFFJzMxz5YGv9nABm3b3SUB+0zcAkJYw/Q9lZoT1w0m9Cr
5KJMxofpD8JjsZWFE5hvJ5NIyRS4tOgimGsIfvHGMzihZ9sLnq7kBtX7u5hIv/A5
eSvifaroS2NombTFMQrV6ZNIvpFALbMUbp02+mexm7P59c7OzJVupQAWJSFOepIu
UwhyYLe1oR/HTiKcIuzDSp49QxhSNYuLpSUOYo/YU4GTMoKEhXD7u+AyeOzuHrnV
H7+/U7TlXFtMkyt+ZwQw+s8+/jzi4v9jG5XL82uVbr2FN0EC0PEhrwIDAQABo1Aw
TjAdBgNVHQ4EFgQUQXiLQz2aun8vl2Hy1RCja8nZ4qMwHwYDVR0jBBgwFoAUQXiL
Qz2aun8vl2Hy1RCja8nZ4qMwDAYDVR0TBAUwAwEB/zANBgkqhkiG9w0BAQsFAAOC
AQEAaAuVj1RNRRXfV7wk2VtLr6aKPoi7mlG9OSijHxAbmwV1KMyGR6gUpqToBpe/
xQN+AjJK1Unex0hkN7+RZhpe8ajWqtniZ+oq9Xd+be0JW2KqZmA18r5arJj4DiCt
Asa557/RNxuiIMc/uwvPtVq2C9uPX562esS02e2bRODH+l+aKcFzeCKotccJGej7
NrfwypYpmoqrwko/4pe9cMBc3O1CLl2ZYy+YreHMFitmL6xGnC4a6HuTcZgK/ntj
zewB8u+e2dMQwnBclahtLtb8oMmCHCWlgMTVU1MrjlWldvULalpMnIE5gsHKNXeC
z0PJitlGIfun4TuQQhVCf5B2aA==
-----END CERTIFICATE-----
PEM;

    /** [Host, Port] des MQTT-Servers: bindDomain des ersten Geräts, sonst Ersatz je Marke/Region. */
    public function mqttZiel(array $geraete, array $buendel): array
    {
        foreach ($geraete as $g) {
            $bind = (string)($g['roh']['bindDomain'] ?? '');
            if (preg_match('/^([a-z0-9.-]+):(\d{2,5})$/i', $bind, $m)) {
                return [$m[1], (int)$m[2]];
            }
        }
        [$muster, $port] = self::MQTT_ERSATZ[$this->marke];
        return [sprintf($muster, $this->pruefeRegion((string)($buendel['region'] ?? 'eu'))), $port];
    }

    /** Topic je Gerät: /status/<did>/<uid>/<model>/<region>/ (bei geteilten Geräten die uid des Besitzers). */
    public function mqttTopic(array $geraet, array $buendel): string
    {
        $uid = (string)($geraet['roh']['masterUid'] ?? '');
        if ($uid === '') {
            $uid = (string)($buendel['uid'] ?? '');
        }
        return '/status/' . $geraet['id'] . '/' . $uid . '/' . ($geraet['modell'] ?? '') . '/' . ($buendel['region'] ?? 'eu') . '/';
    }

    /** [Benutzer, Passwort] für CONNECT: uid + Zugangsschlüssel. */
    public function mqttZugang(array $buendel): array
    {
        return [(string)($buendel['uid'] ?? ''), (string)($buendel['access_token'] ?? '')];
    }

    /**
     * Zerlegt eine MQTT-Nachricht (properties_changed) in ['did' => ['siid.piid' => Wert]].
     * Karten (6.x) und binäre Mäher-Telemetrie (1.x) werden übergangen.
     */
    public function pushLesen(string $payload): array
    {
        $j = json_decode($payload, true);
        if (!is_array($j) || ($j['data']['method'] ?? '') !== 'properties_changed') {
            return [];
        }
        $out = [];
        $did = (string)($j['did'] ?? $j['data']['did'] ?? '');
        foreach ((array)($j['data']['params'] ?? []) as $e) {
            if (!is_array($e) || !array_key_exists('value', $e)) {
                continue;
            }
            $siid = (int)($e['siid'] ?? 0);
            $piid = (int)($e['piid'] ?? 0);
            $ziel = (string)($e['did'] ?? $did);
            // Positionen: Sauger-Kartenrahmen 6.1 (Kopf), Mäher-Telemetrie 1.4.
            // Alles andere aus 1.x/6.x (Karte, Rohtelemetrie) bleibt draußen.
            $position = null;
            if ($siid === 6 && $piid === 1 && is_string($e['value'])) {
                $position = self::kopfPosition($e['value']);
            } elseif ($siid === 1 && $piid === 4 && is_array($e['value'])) {
                $position = self::maeherPosition($e['value']);
            }
            if ($position !== null) {
                $out[$ziel]['_position'] = $position;
            }
            if ($siid === 6 && $piid === 3 && is_string($e['value']) && $e['value'] !== '') {
                $out[$ziel]['_objekt'] = $e['value'];      // neues Kartenobjekt (z. B. App-Änderung)
            }
            if (in_array($siid, [1, 6], true) || $siid <= 0) {
                continue;
            }
            $out[$ziel][$siid . '.' . $piid] = $e['value'];
        }
        return $out;
    }

    /**
     * Mäher-Telemetrie 1.4 (Bytefolge, beginnt mit 0xCE; ioBroker main.js):
     * x = 20 Bit aus Byte 1–3, y = 20 Bit aus Byte 3–5, beide mit Vorzeichen,
     * Einheit 1 cm (×10 = mm wie die Karte), Byte 6 = Winkel (0–255 → 0–360°).
     */
    public static function maeherPosition(array $b): ?array
    {
        if (count($b) < 7 || (int)$b[0] !== 0xCE) {
            return null;
        }
        $b = array_map(function ($v) { return ((int)$v) & 0xFF; }, $b);
        $s32 = function (int $v): int {
            $v &= 0xFFFFFFFF;
            return $v >= 0x80000000 ? $v - 0x100000000 : $v;
        };
        $x = $s32(($b[3] << 28) | ($b[2] << 20) | ($b[1] << 12)) >> 12;
        $y = $s32(($b[5] << 24) | ($b[4] << 16) | ($b[3] << 8)) >> 12;
        return [$x * 10, $y * 10, (int)round($b[6] / 255 * 360)];
    }

    /** get_properties für einen Block; Rückgabe ['siid.piid' => Wert] (nur gelieferte Werte). */
    private function leseProperties(array $buendel, string $did, array $block): array
    {
        $params = [];
        foreach ($block as [$siid, $piid]) {
            $params[] = ['did' => $did, 'siid' => $siid, 'piid' => $piid];
        }
        $ergebnis = $this->sendCommand($buendel, $did, 'get_properties', $params);
        $out = [];
        foreach ((array)$ergebnis as $e) {
            if (!is_array($e) || (int)($e['code'] ?? 0) !== 0 || !array_key_exists('value', $e)) {
                continue;
            }
            $out[(int)$e['siid'] . '.' . (int)$e['piid']] = $e['value'];
        }
        return $out;
    }

    // Zustand 2.1, neue Belegung (Tasshack DreameVacuumState, Fähigkeit NEW_STATE).
    private const SAUGER_ZUSTAND = [
        1 => ['Vacuuming', RoboHubModell::ZUSTAND_REINIGT],
        2 => ['Idle', RoboHubModell::ZUSTAND_BEREIT],
        3 => ['Paused', RoboHubModell::ZUSTAND_PAUSIERT],
        4 => ['Error', RoboHubModell::ZUSTAND_FEHLER],
        5 => ['Returning to base', RoboHubModell::ZUSTAND_ZURUECK],
        6 => ['Charging', RoboHubModell::ZUSTAND_LAEDT],
        7 => ['Mopping', RoboHubModell::ZUSTAND_REINIGT],
        8 => ['Drying mop', RoboHubModell::ZUSTAND_STATIONSARBEIT],
        9 => ['Washing mop', RoboHubModell::ZUSTAND_STATIONSARBEIT],
        10 => ['Going to wash mop', RoboHubModell::ZUSTAND_ZURUECK],
        11 => ['Mapping', RoboHubModell::ZUSTAND_KARTIERUNG],
        12 => ['Vacuuming and mopping', RoboHubModell::ZUSTAND_REINIGT],
        13 => ['Charged', RoboHubModell::ZUSTAND_GELADEN],
        14 => ['Firmware update', RoboHubModell::ZUSTAND_AKTUALISIERUNG],
        15 => ['Cleaning on call', RoboHubModell::ZUSTAND_REINIGT],
        16 => ['Self-repair', RoboHubModell::ZUSTAND_STATIONSARBEIT],
        17 => ['Going to attach mop', RoboHubModell::ZUSTAND_ZURUECK],
        18 => ['Going to remove mop', RoboHubModell::ZUSTAND_ZURUECK],
        19 => ['Water test', RoboHubModell::ZUSTAND_STATIONSARBEIT],
        20 => ['Refilling water', RoboHubModell::ZUSTAND_STATIONSARBEIT],
        21 => ['Washing paused', RoboHubModell::ZUSTAND_PAUSIERT],
        22 => ['Emptying dust', RoboHubModell::ZUSTAND_STATIONSARBEIT],
        23 => ['Remote control', RoboHubModell::ZUSTAND_REINIGT],
        24 => ['Smart charging', RoboHubModell::ZUSTAND_LAEDT],
        25 => ['Second cleaning', RoboHubModell::ZUSTAND_REINIGT],
        27 => ['Spot cleaning', RoboHubModell::ZUSTAND_REINIGT],
        28 => ['Going to empty', RoboHubModell::ZUSTAND_ZURUECK],
        29 => ['Waiting for task', RoboHubModell::ZUSTAND_BEREIT],
        30 => ['Station cleaning', RoboHubModell::ZUSTAND_STATIONSARBEIT],
        31 => ['Emptying', RoboHubModell::ZUSTAND_STATIONSARBEIT],
        32 => ['Emptying', RoboHubModell::ZUSTAND_STATIONSARBEIT],
        34 => ['Emptying tank', RoboHubModell::ZUSTAND_STATIONSARBEIT],
        35 => ['Drying dust bag', RoboHubModell::ZUSTAND_STATIONSARBEIT],
        36 => ['Drying dust bag', RoboHubModell::ZUSTAND_STATIONSARBEIT],
        37 => ['Extra cleaning', RoboHubModell::ZUSTAND_REINIGT],
        38 => ['Extra cleaning', RoboHubModell::ZUSTAND_REINIGT],
        97 => ['Shortcut running', RoboHubModell::ZUSTAND_REINIGT],
        101 => ['Initial deep cleaning', RoboHubModell::ZUSTAND_REINIGT],
        102 => ['Initial deep cleaning', RoboHubModell::ZUSTAND_REINIGT],
        103 => ['Disinfection', RoboHubModell::ZUSTAND_STATIONSARBEIT],
        104 => ['Disinfection', RoboHubModell::ZUSTAND_STATIONSARBEIT],
        105 => ['Mop change', RoboHubModell::ZUSTAND_STATIONSARBEIT],
        106 => ['Mop change', RoboHubModell::ZUSTAND_STATIONSARBEIT],
        116 => ['Attaching mop', RoboHubModell::ZUSTAND_STATIONSARBEIT],
        117 => ['Removing mop', RoboHubModell::ZUSTAND_STATIONSARBEIT],
        121 => ['Entering the station', RoboHubModell::ZUSTAND_STATIONSARBEIT],
        122 => ['Leaving the station', RoboHubModell::ZUSTAND_STATIONSARBEIT],
    ];

    // Fehler 2.2 (Auszug, Tasshack DreameVacuumErrorCode). Unbekannte Codes
    // erscheinen als „Fehlercode N" — nie still verschluckt.
    private const SAUGER_FEHLER = [
        1 => 'Robot tipped over/lifted', 2 => 'Cliff sensor triggered', 3 => 'Bumper stuck',
        4 => 'Wheel blocked', 5 => 'Wheel lifted', 6 => 'Wheel blocked', 7 => 'Laser distance sensor blocked',
        8 => 'Dust bin missing', 9 => 'Filter missing', 10 => 'Filter clogged', 11 => 'Dust bin full',
        12 => 'Main brush blocked', 13 => 'Side brush blocked', 14 => 'Fan error',
        15 => 'Water tank missing', 20 => 'Battery low', 21 => 'Charging error', 22 => 'Battery error',
        24 => 'Mop pad missing', 47 => 'Robot stuck', 101 => 'Dirty water tank missing',
        102 => 'Dirty water tank full', 103 => 'Clean water empty', 104 => 'Clean water tank missing',
        105 => 'Water tray missing', 106 => 'Dust bag full', 107 => 'Water tray dirty',
        117 => 'Dust bag missing', 210 => 'Mop roller blocked', 218 => 'Check mop roller',
        222 => 'Agitator roller blocked', 225 => 'Check mop roller', 1000 => 'Return to base failed',
    ];

    // Codes, die Tasshack als Warnung statt Fehler führt (types.py WARNING_ERROR_CODE) und die
    // die App gar nicht zeigt — 68 „Mopp abnehmen“ (Forum power1625 12.11.2026: steht dauerhaft
    // an, auch in der Station), 70 „Mopp abgenommen“. Wie in der App: kein Fehler, keine Meldung
    // (0.37.3 schrieb sie noch in „Letzte Meldung“ — wird geleert). Nur im Debug. Bewusst eng gehalten.
    private const SAUGER_WARNUNGEN = [68 => 'Remove mop', 70 => 'Mop removed'];
    // Warn-Codes (Tasshack WARNING_ERROR_CODE), die die App als Hinweis in ihrer Meldungsliste zeigt — kein Fehler, kein
    // Fehlerzustand, sondern „Letzte Meldung“, solange der Roboter den Code meldet. 114 = CLEAN_MOP_PAD, App: „Die
    // Reinigungsaufgabe ist abgeschlossen, bitte reinigen Sie das Waschbrett des Wischmopps.“ (Forum power1625 144636/86,
    // L10s Pro Ultra Heat, zeigte bis 0.38.0 „Fehlercode 114“ rot). Nur Codes aufnehmen, die eine App so zeigt.
    private const SAUGER_HINWEISE = [114 => 'Please clean the mop washboard'];

    private function normalisiereSauger(array $p): array
    {
        $w = [];
        $optionen = [];
        if (isset($p['2.1'])) {
            $roh = (int)$p['2.1'];
            [$text, $zustand] = self::SAUGER_ZUSTAND[$roh] ?? [RoboHubText::t('State %s', $roh), RoboHubModell::ZUSTAND_UNBEKANNT];
            $text = RoboHubText::wert($text);
            $w['Zustand'] = $zustand;
            $w['ZustandRoh'] = $text . ' (' . $roh . ')';
        }
        if (isset($p['2.2'])) {
            $code = (int)$p['2.2'];
            // Sauger führen keine „Letzte Meldung" — die aus 0.37.3 stehengebliebene leeren, auch
            // wenn der Roboter 68 nicht mehr meldet (Forum power1625 144636/68: „die Meldung bleibt").
            $w['Meldung'] = '';
            if (isset(self::SAUGER_WARNUNGEN[$code])) {
                $this->dbg('Fehler', 'Hinweis-Code ' . $code . ' (' . self::SAUGER_WARNUNGEN[$code] . ') — wie in der App nicht angezeigt.');
                $code = 0;
            } elseif (isset(self::SAUGER_HINWEISE[$code])) {
                $this->dbg('Fehler', 'Hinweis-Code ' . $code . ' (' . self::SAUGER_HINWEISE[$code] . ') — als Meldung, nicht als Fehler.');
                $w['Meldung'] = RoboHubText::wert(self::SAUGER_HINWEISE[$code]);
                $code = 0;
            }
            $w['Fehler'] = $code === 0 ? RoboHubText::t('no error') : (RoboHubText::wert(self::SAUGER_FEHLER[$code] ?? null) ?? RoboHubText::t('Error code %s', $code)) . ' (' . $code . ')';
            if ($code !== 0 && ($w['Zustand'] ?? null) === null) {
                $w['Zustand'] = RoboHubModell::ZUSTAND_FEHLER;
            }
        }
        $w['Akku'] = isset($p['3.1']) ? (int)$p['3.1'] : null;
        $w['Laedt'] = isset($p['3.2']) ? in_array((int)$p['3.2'], [1], true) : null;
        $w['Dauer'] = isset($p['4.2']) ? (int)$p['4.2'] : null;
        $w['Flaeche'] = isset($p['4.3']) ? (int)$p['4.3'] : null;

        if (isset($p['4.4'])) {
            $w['Saugstufe'] = (int)$p['4.4'];
            $optionen['Saugstufe'] = [0 => 'Quiet', 1 => 'Standard', 2 => 'Strong', 3 => 'Turbo'];
        }
        // Wassermenge: neuere Modelle (Feuchte-Stufen 28.1) melden 4.5 nicht
        // oder ohne Wirkung — dann bleibt die Variable weg statt falsch zu sein.
        if (isset($p['4.5']) && !isset($p['28.1'])) {
            $w['Wassermenge'] = (int)$p['4.5'];
            $optionen['Wassermenge'] = [1 => 'Low', 2 => 'Medium', 3 => 'High'];
        }
        if (isset($p['4.23'])) {
            $w['Reinigungsmodus'] = $this->reinigungsmodusLesen((int)$p['4.23'], $p);
            $optionen['Reinigungsmodus'] = [0 => 'Vacuum', 1 => 'Mop', 2 => RoboHubText::t('Vacuum and mop'), 3 => RoboHubText::t('Vacuum first, then mop')];
        }
        $route = self::schalterLesen($p['4.50'] ?? null)['CleanRoute'] ?? null;
        if (is_numeric($route) && (int)$route > 0) {
            // Tasshack DreameVacuumCleaningRoute 1–4; beim Saugen und bei Saugen+Wischen bietet die App (Geräte ohne
            // cleaning_route_v2) nur Standard und Schnell an. Ein anderer aktueller Wert bleibt sichtbar statt falsch benannt.
            $w['Reinigungsroute'] = (int)$route;
            $alle = [1 => 'Standard', 2 => 'Intensive', 3 => 'Deep', 4 => 'Quick'];
            $nurSaugen = in_array($w['Reinigungsmodus'] ?? null, [0, 2], true);
            $optionen['Reinigungsroute'] = $nurSaugen ? array_intersect_key($alle, [1 => 1, 4 => 1, (int)$route => 1]) : $alle;
            if (!isset($optionen['Reinigungsroute'][(int)$route])) {
                $optionen['Reinigungsroute'][(int)$route] = RoboHubText::t('Route %s', (int)$route);
            }
        }

        $w['Hauptbuerste']  = isset($p['9.2']) ? (int)$p['9.2'] : null;
        $w['Seitenbuerste'] = isset($p['10.2']) ? (int)$p['10.2'] : null;
        $w['Filter']        = isset($p['11.1']) ? (int)$p['11.1'] : null;   // Filter: % an piid 1 (Belegung so belegt)
        $w['Sensoren']      = isset($p['16.1']) ? (int)$p['16.1'] : null;
        $w['Mopp']          = isset($p['18.1']) ? (int)$p['18.1'] : null;
        $w['HauptbuersteRest']  = isset($p['9.1']) ? (float)$p['9.1'] : null;
        $w['SeitenbuersteRest'] = isset($p['10.1']) ? (float)$p['10.1'] : null;
        $w['FilterRest']        = isset($p['11.2']) ? (float)$p['11.2'] : null;   // Filter: Stunden an piid 2
        $w['SensorenRest']      = isset($p['16.2']) ? (float)$p['16.2'] : null;
        $w['MoppRest']          = isset($p['18.2']) ? (float)$p['18.2'] : null;
        // Reihenfolge %/h bei 35 nur aus Tasshack; an Dietmars Gerät beide 0,
        // also live nicht unterscheidbar (siehe CLAUDE.md).
        $w['Abwasserfilter']             = isset($p['35.2']) ? (int)$p['35.2'] : null;
        $w['AbwasserfilterRest']         = isset($p['35.1']) ? (float)$p['35.1'] : null;
        // 26 wie 35: Tasshack types.py ONBOARD_DIRTY_WATER_TANK_TIME_LEFT 26.1, _LEFT 26.2. Bis 0.60 andersherum
        // (ioBroker) — nach dem Zurücksetzen zeigte der Behälter dann die Reststunden als „30 %" (PN mik 144995/34).
        $w['Schmutzwasserbehaelter']     = isset($p['26.2']) ? (int)$p['26.2'] : null;
        $w['SchmutzwasserbehaelterRest'] = isset($p['26.1']) ? (float)$p['26.1'] : null;

        if (isset($p['4.25'])) {
            $w['Station'] = [0 => 'Ready', 1 => RoboHubText::t('Washing'), 2 => 'Drying', 3 => RoboHubText::t('Robot returning'), 4 => 'Paused', 5 => RoboHubText::t('Filling water'), 6 => RoboHubText::t('Filling water'), 7 => RoboHubText::t('Returning to dry')][(int)$p['4.25']] ?? RoboHubText::t('State %s', (int)$p['4.25']);
        }
        if (isset($p['27.1'])) {
            // 3 = CHECKING (Tasshack DreameVacuumCleanWaterTankStatus): Station prüft gerade — kein Hinweis.
            // Bis 0.49.0 als „Prüfen" gezeigt; L20 Ultra meldet das dauerhaft (Tester mik, 20.11.2026).
            $w['Frischwasser'] = [0 => RoboHubText::t('OK'), 1 => RoboHubText::t('Tank missing'), 2 => RoboHubText::t('Low water'), 3 => RoboHubText::t('OK')][(int)$p['27.1']] ?? RoboHubText::t('State %s', (int)$p['27.1']);
        }
        if (isset($p['27.2'])) {
            $w['Schmutzwasser'] = (int)$p['27.2'] === 0 ? RoboHubText::t('OK') : RoboHubText::t('Missing or full');
        }
        if (isset($p['27.3'])) {
            $w['Staubbeutel'] = [0 => RoboHubText::t('OK'), 1 => 'Missing', 2 => RoboHubText::t('Check')][(int)$p['27.3']] ?? RoboHubText::t('State %s', (int)$p['27.3']);
        }
        if (isset($p['27.4'])) {
            $w['Reinigungsmittel'] = [0 => RoboHubText::t('OK'), 1 => 'Turned off', 2 => 'Running low'][(int)$p['27.4']] ?? RoboHubText::t('State %s', (int)$p['27.4']);
        }
        $w['GesamtDauer']  = isset($p['12.2']) ? (int)round((int)$p['12.2'] / 60) : null;
        $w['GesamtAnzahl'] = isset($p['12.3']) ? (int)$p['12.3'] : null;
        $w['GesamtFlaeche'] = isset($p['12.4']) ? (int)$p['12.4'] : null;

        $schreibbar = [];
        $dnd = self::nichtStoerenLesen($p);
        if ($dnd !== null) {
            [$w['NichtStoeren'], $w['NichtStoerenVon'], $w['NichtStoerenBis']] = $dnd;
            array_push($schreibbar, 'NichtStoeren', 'NichtStoerenVon', 'NichtStoerenBis');
        }
        if (isset($p['7.1']) && is_numeric($p['7.1'])) {
            $w['Lautstaerke'] = (int)$p['7.1'];
            $schreibbar[] = 'Lautstaerke';
        }

        $daten = ['werte' => $w, 'optionen' => $optionen, 'schreibbar' => $schreibbar];
        if (array_key_exists('8.2', $p) && is_string($p['8.2'])) {
            $daten['zeitplaene'] = self::zeitplaeneLesen($p['8.2']);
        }
        return $daten;
    }

    /**
     * Reinigungsmodus 4.23 ist gepackt (Bits 0–1 Modus). Geräte mit
     * anhebbarem Mopp tauschen 0 und 2 auf der Leitung (ioBroker
     * lib/specs/cleaning.js, Tasshack device.py). ioBroker erkennt sie an
     * „Waschstation + Absaugstation"; hier: Waschstation-Zustand (4.25) UND
     * Staubbeutel-Zustand (27.3) werden geliefert.
     */
    private function hatMoppAnhebung(array $p): bool
    {
        return isset($p['4.25']) && isset($p['27.3']);
    }

    private function reinigungsmodusLesen(int $roh, array $p): int
    {
        return self::tauscheModus($roh & 3, $this->hatMoppAnhebung($p));
    }

    private static function tauscheModus(int $modus, bool $anhebung): int
    {
        if (!$anhebung) {
            return $modus;
        }
        return $modus === 2 ? 0 : ($modus === 0 ? 2 : $modus);
    }

    // Mäher 2.1. Wo sich die Quellen widersprechen, gelten die Beschriftungen
    // der Hersteller-App (EvotecIT app_protocol.py MOWER_STATE_LABELS, en+zh,
    // mit LiDAX-Rückmeldungen; deckt sich mit dem ioBroker-README):
    // 3 = Pause, 4 = Pause wegen Fehler, 15/16 = Laden pausiert (Temperatur).
    // ioBrokers Code nennt dort 3 = Mähen, 4 = Pause, 15/16 = Ortung/Anfahrt.
    // Werte nur aus ioBroker (7–12) ohne Widerspruch übernommen.
    private const MAEHER_ZUSTAND = [
        1 => ['Mowing', RoboHubModell::ZUSTAND_REINIGT],
        2 => ['Ready', RoboHubModell::ZUSTAND_BEREIT],
        3 => ['Paused', RoboHubModell::ZUSTAND_PAUSIERT],
        4 => ['Paused due to error', RoboHubModell::ZUSTAND_FEHLER],
        5 => ['Returning to base', RoboHubModell::ZUSTAND_ZURUECK],
        6 => ['Charging', RoboHubModell::ZUSTAND_LAEDT],
        7 => ['Error', RoboHubModell::ZUSTAND_FEHLER],
        8 => ['Rain pause', RoboHubModell::ZUSTAND_WETTERPAUSE],
        9 => ['Starting', RoboHubModell::ZUSTAND_BEREIT],
        10 => ['Leaving the station', RoboHubModell::ZUSTAND_REINIGT],
        11 => ['Mapping', RoboHubModell::ZUSTAND_KARTIERUNG],
        12 => ['Mowing edges', RoboHubModell::ZUSTAND_REINIGT],
        13 => ['Charged', RoboHubModell::ZUSTAND_GELADEN],
        14 => ['Firmware update', RoboHubModell::ZUSTAND_AKTUALISIERUNG],
        15 => ['Charging paused — battery too hot', RoboHubModell::ZUSTAND_LAEDT],
        16 => ['Charging paused — battery too cold', RoboHubModell::ZUSTAND_LAEDT],
        // 19 kennt keine Referenz (ioBroker, EvotecIT, mova-lidax-ha, Homey-App).
        // Live beobachtet am MOVA LiDAX Ultra 1000 (g2529c, FW 4.3.6_0529) direkt
        // nach „Start", Akku sinkend, Besitzer bestätigt: mäht (11.10.2026).
        19 => ['Mowing', RoboHubModell::ZUSTAND_REINIGT],
        75 => ['Paused at maintenance point', RoboHubModell::ZUSTAND_PAUSIERT],
    ];

    // Mäher-Gerätecode 2.2: gemeinsames Register aller Dreame/MOVA-Mäher
    // (EvotecIT/homeassistant-dreamelawnmower, device_code_semantics.py, MIT,
    // gelesen 11.10.2026). 'f' = Fehler/Warnung/Wartung, 'i' = reine Info.
    private const MAEHER_CODES = [
        0 => ['i', ''],
        1 => ['f', 'Robot tilted'], 2 => ['f', 'Robot stuck'], 3 => ['f', 'Path to the station too narrow'],
        4 => ['f', 'Left drive wheel fault'], 5 => ['f', 'Right drive wheel fault'], 6 => ['f', 'Cutting height motor fault'],
        7 => ['f', 'Blade disc blocked'], 8 => ['f', 'Blade disc side motor fault'], 9 => ['f', 'Bumper fault'],
        10 => ['f', 'Charging error'], 11 => ['f', 'Battery too hot'], 12 => ['f', 'Lidar blocked'],
        13 => ['f', 'Lidar too hot (without map)'], 14 => ['f', 'Lidar too hot (with map)'], 15 => ['f', 'Lidar too hot'],
        16 => ['f', 'Lidar dirty'], 17 => ['f', 'Lidar fault'], 18 => ['f', 'Positioning signal weak'],
        19 => ['f', 'Position lost'], 20 => ['f', 'Sensor fault'], 21 => ['f', 'Mower in no-go zone'],
        22 => ['f', 'Mower outside the map'], 23 => ['f', 'Emergency stop pressed'], 24 => ['f', 'Battery critically low'],
        25 => ['f', 'Map file damaged'], 26 => ['f', 'Mower too far from the map'], 27 => ['f', 'Person detected'],
        37 => ['f', 'Path blocked'], 73 => ['f', 'Cover open'],
        28 => ['f', 'Blades worn'], 29 => ['f', 'Station brush worn'], 30 => ['f', 'Maintenance due'],
        31 => ['f', 'Return to base failed'], 32 => ['f', 'Docking failed'],
        33 => ['f', 'Positioning failed (with map)'], 34 => ['f', 'Positioning failed (without map)'],
        35 => ['f', 'Positioning error'], 36 => ['f', 'Task could not start'], 38 => ['f', 'Lidar dirty'],
        39 => ['f', 'Camera dirty'], 40 => ['f', 'Camera fault'], 41 => ['f', 'Camera covered'],
        42 => ['f', 'Charging paused — battery too hot'], 43 => ['f', 'Charging paused — battery too cold'],
        44 => ['f', 'Automatic edge detection stopped'], 45 => ['f', 'Automatic edge detection (side) stopped'],
        46 => ['i', 'Edge detection finished'], 47 => ['i', 'New map created'], 48 => ['i', 'Mowing task finished'],
        49 => ['i', 'Some zones not reachable'], 50 => ['i', 'Mowing task started'], 51 => ['i', 'Patrol started'],
        52 => ['i', 'Navigation to target started'], 53 => ['i', 'Scheduled mowing started'], 54 => ['i', 'Battery low — returning'],
        55 => ['i', 'Scheduled mowing skipped — battery low'], 56 => ['i', 'Bad weather protection active'],
        57 => ['i', 'Scheduled mowing interrupted due to rain'], 58 => ['i', 'Scheduled mowing skipped due to rain'],
        59 => ['i', 'Frost protection — returning'], 60 => ['i', 'Scheduled mowing skipped due to frost'],
        61 => ['i', 'Quiet time — returning'], 62 => ['i', 'Scheduled mowing skipped due to quiet time'],
        63 => ['i', 'Scheduled mowing skipped — mower busy'], 64 => ['i', 'Scheduled mowing skipped due to remote control'],
        65 => ['i', 'Scheduled mowing skipped due to emergency stop'], 66 => ['i', 'Scheduled mowing skipped — cover open'],
        67 => ['i', 'Scheduled mowing skipped due to a fault'], 68 => ['i', 'Scheduled mowing: time expired'],
        69 => ['i', 'Station not connected to the mowing area'], 70 => ['i', 'Resuming interrupted task'],
        71 => ['i', 'Idle too long — returning'], 72 => ['i', 'Paused too long — returning'],
    ];

    // LiDAX Ultra 1000/2000 und 2000 AWD belegen 0 und 55 anders (dort mit
    // echten Geräten erfasst; ältere MOVA-Modelle bewusst NICHT einbezogen).
    private const MAEHER_CODES_LIDAX = [
        0 => ['f', 'Robot lifted'],
        55 => ['f', 'Cannot start — battery too low'],
    ];
    private const LIDAX_MODELLE = ['mova.mower.g2529c', 'mova.mower.g2529f', 'mova.mower.g2584a'];

    private function normalisiereMaeher(array $p, string $modell): array
    {
        $w = [];
        if (isset($p['2.1'])) {
            $roh = (int)$p['2.1'];
            [$text, $zustand] = self::MAEHER_ZUSTAND[$roh] ?? [RoboHubText::t('State %s', $roh), RoboHubModell::ZUSTAND_UNBEKANNT];
            $text = RoboHubText::wert($text);
            $w['Zustand'] = $zustand;
            $w['ZustandRoh'] = $text . ' (' . $roh . ')';
            $w['Regensensor'] = $roh === 8;
        }
        // 2.2 ist beim Mäher ein Gerätecode: Fehler/Wartung → „Fehler",
        // reine Infos (Auftrag fertig, Regenschutz …) → „Letzte Meldung".
        if (isset($p['2.2'])) {
            $code = (int)$p['2.2'];
            $codes = self::MAEHER_CODES;
            if (in_array(strtolower($modell), self::LIDAX_MODELLE, true)) {
                $codes = self::MAEHER_CODES_LIDAX + $codes;
            }
            [$art, $text] = $codes[$code] ?? ['f', RoboHubText::t('Device code %s', $code)];
            $text = RoboHubText::wert($text);
            if ($art === 'f') {
                $w['Fehler'] = $text . ' (' . $code . ')';
            } else {
                $w['Fehler'] = RoboHubText::t('no error');
                if ($text !== '') {
                    $w['Meldung'] = $text . ' (' . $code . ')';
                }
            }
        }
        $w['Akku'] = isset($p['3.1']) ? (int)$p['3.1'] : null;
        $w['Laedt'] = isset($p['3.2']) ? (int)$p['3.2'] === 1 : null;
        $w['Dauer'] = isset($p['4.2']) ? (int)$p['4.2'] : null;
        $w['Flaeche'] = isset($p['4.3']) ? (int)$p['4.3'] : null;
        return ['werte' => $w, 'optionen' => []];
    }

    /** Messer-Verschleiß über den Mäher-Konfigurationskanal (action 2.50, CMS). */
    private function maeherVerschleiss(array $buendel, string $did): array
    {
        try {
            $out = $this->sendCommand($buendel, $did, 'action', ['did' => $did, 'siid' => 2, 'aiid' => 50, 'in' => [['m' => 'g', 't' => 'CMS']]]);
        } catch (RoboHubFehler $e) {
            if ($e->anmeldungNoetig || $e->warteSekunden > 0) {
                throw $e;
            }
            return [];
        }
        $erstes = $out['out'][0] ?? null;
        if (is_string($erstes)) {
            $erstes = json_decode($erstes, true);
        }
        $werte = $erstes['d']['value'] ?? null;
        if (!is_array($werte) || !isset($werte[0])) {
            return [];
        }
        // Gesund in % = (1 − Minuten / Max) × 100; Max je Teil laut
        // docs/mower-protocol.md: Klingen 6000, Reinigungsbürste 30000,
        // Roboter-Wartung 3600 min. Alle drei am LiDAX Ultra 1000 gegen die
        // MOVAhome-App bestätigt (34 % / 87 % / 72 %, 11.10.2026).
        $prozent = function (int $index, int $max) use ($werte): ?int {
            return isset($werte[$index]) && is_numeric($werte[$index])
                ? max(0, min(100, (int)round((1 - (float)$werte[$index] / $max) * 100)))
                : null;
        };
        // Reststunden = (Max − verbrauchte Minuten) / 60, wie die App (z. B. 33,7 h).
        $rest = function (int $index, int $max) use ($werte): ?float {
            return isset($werte[$index]) && is_numeric($werte[$index])
                ? max(0.0, round(($max - (float)$werte[$index]) / 60, 1))
                : null;
        };
        return array_filter([
            'Messer'                => $prozent(0, 6000),
            'Reinigungsbuerste'     => $prozent(1, 30000),
            'Wartung'               => $prozent(2, 3600),
            'MesserRest'            => $rest(0, 6000),
            'ReinigungsbuersteRest' => $rest(1, 30000),
            'WartungRest'           => $rest(2, 3600),
        ], function ($v) { return $v !== null; });
    }

    // -----------------------------------------------------------------
    // Zeitpläne (Sauger 8.2)
    // -----------------------------------------------------------------

    // Raum-Termine: Modus/Saugstufe je Raum (ioBroker decodeRoomsWord), „Alle Räume": eigene Modus-Reihenfolge.
    private const TERMIN_MODUS_RAUM = [0 => 'Vacuum', 1 => 'Mop', 2 => 'Vacuum and mop'];
    private const TERMIN_MODUS_ALLE = [1 => 'Vacuum', 2 => 'Vacuum and mop', 3 => 'Mop', 4 => 'Vacuum first, then mop'];
    private const TERMIN_SAUGSTUFE = [0 => 'Quiet', 1 => 'Standard', 2 => 'Strong', 3 => 'Turbo'];

    /**
     * 8.2 → Liste der Termine. Format je Termin (durch „;" getrennt, Felder durch „-"):
     * 0 ID, 1 Zustand (0 aus, 1/2 an, 3 ungültig — Tasshack), 2 Uhrzeit, 3 Wochentage
     * (7 Zeichen, Index 0 = Sonntag — ioBroker), 4 „0" = einmalig (Tasshack), 5 Karte,
     * 6–8 je nach Art (ioBroker detectScheduleType): Räume (Feld 8 = Wörter je Raum,
     * Bits 0–7 Raum, 8–11 Durchgänge, 16–19 Saugstufe, 20–23 Modus), Alle Räume
     * (Feld 7: Bits 4–7 Modus, 24–27 Saugstufe, 28–31 Durchgänge), Kurzbefehl (Feld 7 / 256).
     */
    public static function zeitplaeneLesen(string $text): array
    {
        $termine = [];
        foreach (explode(';', $text) as $teil) {
            $f = explode('-', trim($teil));
            if (count($f) < 9 || !ctype_digit($f[0]) || !preg_match('/^\d{1,2}:\d{2}$/', $f[2])) {
                continue;
            }
            $maske = str_pad($f[3], 7, '0', STR_PAD_LEFT);
            $tage = [];
            foreach ([1 => 'Mo', 2 => 'Di', 3 => 'Mi', 4 => 'Do', 5 => 'Fr', 6 => 'Sa', 0 => 'So'] as $i => $tag) {
                if (($maske[$i] ?? '0') === '1') {
                    $tage[] = $tag;
                }
            }
            $t = [
                'id'        => (int)$f[0],
                'an'        => in_array($f[1], ['1', '2'], true),
                'ungueltig' => $f[1] === '3',
                'zeit'      => $f[2],
                'tage'      => $tage,
                'einmalig'  => $f[4] === '0',
                'art'       => 'unbekannt',
            ];
            if ($f[7] === '0' && $f[8] !== '0') {
                $t['art'] = 'raeume';
                $t['raeume'] = [];
                foreach (explode(',', $f[8]) as $wort) {
                    $w = (int)$wort;
                    $t['raeume'][] = ['id' => $w & 0xFF, 'durchgaenge' => ($w >> 8) & 0xF,
                        'saugstufe' => self::TERMIN_SAUGSTUFE[($w >> 16) & 0xF] ?? null, 'modus' => self::TERMIN_MODUS_RAUM[($w >> 20) & 0xF] ?? null];
                }
            } elseif ($f[7] !== '0' && $f[8] === '0' && $f[6] === '0') {
                $t['art'] = 'kurzbefehl';
                $t['kurzbefehl'] = ((int)$f[7]) >> 8;
            } elseif ($f[7] !== '0' && $f[8] === '0') {
                $w = (int)$f[7];
                $t['art'] = 'alle';
                $t['modus'] = self::TERMIN_MODUS_ALLE[($w >> 4) & 0xF] ?? null;
                $t['saugstufe'] = self::TERMIN_SAUGSTUFE[($w >> 24) & 0xF] ?? null;
                $t['durchgaenge'] = ($w >> 28) & 0xF;
            }
            $termine[] = $t;
        }
        usort($termine, function (array $a, array $b): int {
            return strcmp(str_pad($a['zeit'], 5, '0', STR_PAD_LEFT), str_pad($b['zeit'], 5, '0', STR_PAD_LEFT)) ?: ($a['id'] <=> $b['id']);
        });
        return $termine;
    }

    // Mäher-Zeitpläne (EvotecIT schedule.py / schedule_read_plan.py, MIT): über 2.50 je
    // Kartenplatz (−1 = Standard, 0, 1) erst SCHDIV<n> {"i": Platz} → {"l": Länge, "v": Version}
    // (0xFFFF = leer), dann SCHDDV<n> {"s": Versatz, "l": ≤ 100, "v": Version} → {"d": Text}.
    // Dokumentgeneration 2, sonst 3. Text = {"d": [[Plan-ID, an, Name, Base64-Termine], …]}.
    private const MAEHER_TAGE = [0 => 'Sun', 1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat'];
    private const MAEHER_PLANART = [0 => 'alle', 1 => 'zonen', 2 => 'kante', 3 => 'patrouille'];

    /** Rückgabe [Termine, Rohtext]; Fehler einzelner Plätze werden übergangen. */
    private function maeherZeitplaene(array $buendel, string $did): array
    {
        $termine = [];
        $roh = [];
        $protokoll = [];      // je Platz/Generation die Antwort — für „📋 Rohdaten", falls nichts gefunden wird
        foreach ([-1, 0, 1] as $platz) {
            // MOVA (LiDAX, Live-Befund 12.10.2026: SCHDIV2/3 → r 3) nutzt Tabellen:
            // SCHDI je Kartenplatz, dann SCHDC je Termin (EvotecIT read_tables).
            if ($platz >= 0) {
                try {
                    $termine = array_merge($termine, $this->maeherPlanTabellen($buendel, $did, $platz, $roh));
                    $protokoll[] = 'Platz ' . $platz . ' Tabellen: gelesen';
                    continue;
                } catch (RoboHubFehler $e) {
                    if ($e->anmeldungNoetig || $e->warteSekunden > 0) {
                        throw $e;
                    }
                    $protokoll[] = 'Platz ' . $platz . ' Tabellen: ' . $e->getMessage();
                }
            }
            foreach ([2, 3] as $gen) {
                try {
                    $info = $this->maeherKanal($buendel, $did, ['m' => 'g', 't' => 'SCHDIV' . $gen, 'd' => ['i' => $platz]]);
                } catch (RoboHubFehler $e) {
                    if ($e->anmeldungNoetig || $e->warteSekunden > 0) {
                        throw $e;
                    }
                    $protokoll[] = 'Platz ' . $platz . ' V' . $gen . ': ' . $e->getMessage();
                    continue;
                }
                $protokoll[] = 'Platz ' . $platz . ' V' . $gen . ': ' . substr((string)json_encode($info), 0, 200);
                if (!is_array($info) || !isset($info['l'], $info['v'])) {
                    continue;
                }
                $laenge = (int)$info['l'];
                $version = (int)$info['v'];
                if ($laenge <= 0 || $version === 0xFFFF) {
                    break;                                  // Platz leer
                }
                $text = '';
                for ($versatz = 0, $runde = 0; strlen($text) < $laenge && $runde < 60; $runde++) {
                    $stueck = $this->maeherKanal($buendel, $did, ['m' => 'g', 't' => 'SCHDDV' . $gen, 'd' => ['s' => strlen($text), 'l' => min(100, $laenge - strlen($text)), 'v' => $version]]);
                    $teil = is_array($stueck) ? (string)($stueck['d'] ?? '') : '';
                    if ($teil === '') {
                        break;
                    }
                    $text .= $teil;
                }
                if (strlen($text) !== $laenge) {
                    $this->dbg('Zeitpläne', 'Platz ' . $platz . ' unvollständig (' . strlen($text) . '/' . $laenge . ').');
                    break;
                }
                $roh[] = $text;
                foreach (self::maeherPlaeneLesen($text) as $t) {
                    $t['platz'] = $platz;
                    $termine[] = $t;
                }
                break;
            }
        }
        return [$termine, $roh !== [] ? implode("\n", $roh) : implode("\n", $protokoll)];
    }

    /**
     * Tabellenform (EvotecIT schedule_tables.py): SCHDI [2·Platz, 2·Platz+1] →
     * [[Tabellen-ID, an, ?, Name, [[Termin-ID, Version], …]], …]; je Termin
     * SCHDC [Tabellen-ID, Termin-ID] → [Termin-ID, an, Art, Start-Minute, [Tage 0=So], [Zonen]].
     * Nur Startzeit, kein Ende. Ausgeschaltete Termine lässt EvotecIT weg — hier auch.
     */
    private function maeherPlanTabellen(array $buendel, string $did, int $platz, array &$roh): array
    {
        $tabellen = $this->maeherKanal($buendel, $did, ['m' => 'g', 't' => 'SCHDI', 'd' => [2 * $platz, 2 * $platz + 1]]);
        if (!is_array($tabellen)) {
            throw new RoboHubFehler(RoboHubText::t('Mowing plan table without list.'));
        }
        $roh[] = 'SCHDI ' . $platz . ': ' . json_encode($tabellen, JSON_UNESCAPED_UNICODE);
        $termine = [];
        foreach ($tabellen as $t) {
            if (!is_array($t) || count($t) < 5 || !is_array($t[4])) {
                continue;
            }
            // Leere Platzhalter (kein Name, keine Termine) stehen in jeder Tabelle — LiDAX
            // meldet 4 Tabellen, belegt ist eine (Live-Befund 12.10.2026). Nicht anzeigen.
            if ($t[4] === [] && trim((string)$t[3]) === '') {
                continue;
            }
            $eintraege = [];
            foreach ($t[4] as $ref) {
                if (!is_array($ref) || !isset($ref[0])) {
                    continue;
                }
                try {
                    $termin = $this->maeherKanal($buendel, $did, ['m' => 'g', 't' => 'SCHDC', 'd' => [(int)$t[0], (int)$ref[0]]]);
                } catch (RoboHubFehler $e) {
                    if ($e->anmeldungNoetig || $e->warteSekunden > 0) {
                        throw $e;
                    }
                    continue;
                }
                $roh[] = 'SCHDC ' . (int)$t[0] . '/' . (int)$ref[0] . ': ' . json_encode($termin);
                $eintraege = array_merge($eintraege, self::maeherTabellenTermin($termin));
            }
            usort($eintraege, function (array $a, array $b): int {
                return (($a['tagNr'] + 6) % 7) <=> (($b['tagNr'] + 6) % 7) ?: strcmp($a['von'], $b['von']);
            });
            $tage = [];
            foreach ($eintraege as $e) {
                $tage[$e['tag']] = true;
            }
            $termine[] = [
                // id = Tabellennummer (eindeutig über alle Karten), nummer = Plan auf dieser Karte.
                'id' => (int)$t[0], 'nummer' => (int)$t[0] - 2 * $platz, 'an' => (int)$t[1] === 1, 'ungueltig' => false,
                'name' => (string)$t[3], 'art' => 'maeher', 'tage' => array_keys($tage), 'einmalig' => false,
                'zeit' => $eintraege[0]['von'] ?? '', 'eintraege' => $eintraege, 'platz' => $platz, 'tabelle' => (int)$t[0],
            ];
        }
        return $termine;
    }

    /**
     * Mäh-Plan (Tabelle) ein-/ausschalten wie EvotecIT plan_table_enabled:
     * nur bei ruhendem Mäher (Station/bereit — EvotecIT schedule_write_block_reason),
     * Einschalten nur mit mindestens einem aktiven Termin, Befehl
     * {"m":"s","t":"SCHDS","d":[Tabelle, 1/0]}, danach die Schalter beider Tabellen des
     * Kartenplatzes neu lesen — Einschalten kann den Nachbarplan ausschalten.
     */
    private function maehPlanSchalten(array $buendel, string $did, string $modell, int $tabelle, bool $an): string
    {
        if ($tabelle < 0) {
            throw new RoboHubFehler(RoboHubText::t('Unknown mowing plan.'));
        }
        $p = $this->leseProperties($buendel, $did, [[2, 1]]);
        $zustand = $this->normalisiereMaeher($p, $modell)['werte']['Zustand'] ?? RoboHubModell::ZUSTAND_UNBEKANNT;
        if (!in_array($zustand, [RoboHubModell::ZUSTAND_BEREIT, RoboHubModell::ZUSTAND_LAEDT, RoboHubModell::ZUSTAND_GELADEN], true)) {
            throw new RoboHubFehler(RoboHubText::t('Mowing plans can only be switched while the mower is idle (in the station or ready) — please finish the running task first.'));
        }
        $platz = intdiv($tabelle, 2);
        $vorher = $this->maeherKanal($buendel, $did, ['m' => 'g', 't' => 'SCHDI', 'd' => [2 * $platz, 2 * $platz + 1]]);
        $ziel = null;
        foreach ((array)$vorher as $t) {
            if (is_array($t) && (int)($t[0] ?? -1) === $tabelle) {
                $ziel = $t;
            }
        }
        if ($ziel === null) {
            throw new RoboHubFehler(RoboHubText::t('The mower does not report this mowing plan (anymore).'));
        }
        if ($an) {
            $aktiv = false;
            foreach ((array)($ziel[4] ?? []) as $ref) {
                $termin = $this->maeherKanal($buendel, $did, ['m' => 'g', 't' => 'SCHDC', 'd' => [$tabelle, (int)($ref[0] ?? -1)]]);
                if (self::maeherTabellenTermin($termin) !== []) {
                    $aktiv = true;
                    break;
                }
            }
            if (!$aktiv) {
                throw new RoboHubFehler(RoboHubText::t('A mowing plan without an active appointment cannot be switched on.'));
            }
        }
        $this->maeherKanal($buendel, $did, ['m' => 's', 't' => 'SCHDS', 'd' => [$tabelle, $an ? 1 : 0]]);
        $nachher = $this->maeherKanal($buendel, $did, ['m' => 'g', 't' => 'SCHDI', 'd' => [2 * $platz, 2 * $platz + 1]]);
        foreach ((array)$nachher as $t) {
            if (is_array($t) && (int)($t[0] ?? -1) === $tabelle && (int)($t[1] ?? -1) === ($an ? 1 : 0)) {
                return RoboHubText::t('Mowing plan %s.', ($an ? RoboHubText::t('switched on') : RoboHubText::t('switched off')));
            }
        }
        throw new RoboHubFehler(RoboHubText::t('The mower did not confirm the switch — please check in the app.'));
    }

    /** SCHDC-Antwort → Einträge je Wochentag (leer, wenn der Termin aus ist). */
    public static function maeherTabellenTermin($v): array
    {
        if (!is_array($v) || count($v) < 6 || (int)$v[1] !== 1 || !is_array($v[4]) || !is_array($v[5])) {
            return [];
        }
        $art = ((int)$v[2]) % 8;
        $start = (int)$v[3];
        if ($start < 0 || $start >= 1440) {
            return [];
        }
        $aus = [];
        foreach ($v[4] as $tag) {
            $tag = (int)$tag;
            if (!isset(self::MAEHER_TAGE[$tag])) {
                continue;
            }
            $aus[] = ['tagNr' => $tag, 'tag' => RoboHubText::wert(self::MAEHER_TAGE[$tag]), 'art' => self::MAEHER_PLANART[$art] ?? 'unbekannt',
                'von' => sprintf('%02d:%02d', intdiv($start, 60), $start % 60), 'bis' => null,
                'zonen' => $art === 1 ? array_map('intval', $v[5]) : []];
        }
        return $aus;
    }

    /** Antwort-„d" einer Konfigurationskanal-Abfrage (2.50), r ≠ 0 = Fehler. */
    private function maeherKanal(array $buendel, string $did, array $anfrage)
    {
        $out = $this->aktion($buendel, $did, 2, 50, [$anfrage]);
        $erstes = $out['out'][0] ?? null;
        if (is_string($erstes)) {
            $erstes = json_decode($erstes, true);
        }
        if (!is_array($erstes) || (isset($erstes['r']) && (int)$erstes['r'] !== 0)) {
            throw new RoboHubFehler(RoboHubText::t('Mower rejects %s (%s).', $anfrage['t'], substr((string)json_encode($out['out'] ?? $out), 0, 160)));
        }
        return $erstes['d'] ?? null;
    }

    /** Zeitplan-Dokument → Termine (je Plan einer, mit Einträgen je Wochentag). */
    public static function maeherPlaeneLesen(string $text): array
    {
        $j = json_decode($text, true);
        $termine = [];
        foreach ((array)($j['d'] ?? []) as $plan) {
            if (!is_array($plan) || !isset($plan[0])) {
                continue;
            }
            $eintraege = [];
            $b64 = (string)($plan[3] ?? '');
            $daten = $b64 === '' ? '' : base64_decode($b64, true);
            if (is_string($daten) && $daten !== '') {
                $eintraege = self::maeherTermineLesen(array_values(unpack('C*', $daten)));
            }
            $tage = [];
            foreach ([1, 2, 3, 4, 5, 6, 0] as $i) {
                foreach ($eintraege as $e) {
                    if ($e['tagNr'] === $i) {
                        $tage[] = RoboHubText::wert(self::MAEHER_TAGE[$i]);
                        break;
                    }
                }
            }
            $termine[] = [
                'id' => (int)$plan[0], 'an' => (int)($plan[1] ?? 0) === 1, 'ungueltig' => false,
                'name' => (string)($plan[2] ?? ''), 'art' => 'maeher', 'tage' => $tage, 'einmalig' => false,
                'zeit' => $eintraege[0]['von'] ?? '', 'eintraege' => $eintraege,
            ];
        }
        return $termine;
    }

    /**
     * Termin-Bytes (EvotecIT _decode_schedule_task_data): je Termin 7 Byte Kopf —
     * Byte 0 hohe 4 Bit Wochentag (0 = So), niedrige Art (≥ 8 = wiederkehrend, Rest
     * mod 8: 0 alles, 1 Zonen, 2 Kante, 3 Patrouille); Start 12 Bit (Byte 1 + untere 4 von 2),
     * Ende 12 Bit (obere 4 von 2 + Byte 3), tatsächliches Ende 12 Bit (Byte 4/5),
     * Anzahl Zonen-Bytes 12 Bit (obere 4 von 5 + Byte 6), dann die Zonen.
     * Gerahmte Form (beginnt mit 0xAA, endet je Termin mit 0xED): nur Start.
     */
    private static function maeherTermineLesen(array $b): array
    {
        $aus = [];
        $minuten = function (int $m): string { return sprintf('%02d:%02d', intdiv($m, 60), $m % 60); };
        $i = 0;
        $n = count($b);
        if ($n > 0 && $b[0] === 0xAA) {
            while ($i + 7 <= $n && $b[$i] === 0xAA) {
                $laenge = $b[$i + 1];
                if ($laenge < 7 || $i + $laenge > $n) {
                    break;
                }
                $tag = $b[$i + 2] >> 4;
                $art = ($b[$i + 2] & 0x0F) % 8;
                $start = (($b[$i + 4] & 0x0F) << 8) | $b[$i + 3];
                $aus[] = ['tagNr' => $tag, 'tag' => RoboHubText::wert(self::MAEHER_TAGE[$tag] ?? '?'), 'art' => self::MAEHER_PLANART[$art] ?? 'unbekannt',
                    'von' => $minuten($start), 'bis' => null, 'zonen' => $art === 1 ? array_slice($b, $i + 6, $laenge - 7) : []];
                $i += $laenge;
            }
            return $aus;
        }
        while ($i + 7 <= $n) {
            $tag = $b[$i] >> 4;
            $art = ($b[$i] & 0x0F) % 8;
            $start = (($b[$i + 2] & 0x0F) << 8) | $b[$i + 1];
            $ende = ($b[$i + 3] << 4) | ($b[$i + 2] >> 4);
            $anzahl = ($b[$i + 6] << 4) | ($b[$i + 5] >> 4);
            if ($i + 7 + $anzahl > $n || $start >= 1440 || $ende >= 1440 || !isset(self::MAEHER_TAGE[$tag])) {
                break;
            }
            $aus[] = ['tagNr' => $tag, 'tag' => RoboHubText::wert(self::MAEHER_TAGE[$tag]), 'art' => self::MAEHER_PLANART[$art] ?? 'unbekannt',
                'von' => $minuten($start), 'bis' => $minuten($ende), 'zonen' => $art === 1 ? array_slice($b, $i + 7, $anzahl) : []];
            $i += 7 + $anzahl;
        }
        return $aus;
    }

    /** Termin ein-/ausschalten: 8.2 frisch lesen, nur Feld 1 dieses Termins ändern (ioBroker-Toggle). */
    private function zeitplanSchalten(array $buendel, string $did, int $id, bool $an): string
    {
        $p = $this->leseProperties($buendel, $did, [[8, 2]]);
        if (!isset($p['8.2']) || !is_string($p['8.2'])) {
            throw new RoboHubFehler(RoboHubText::t('The robot\'s schedules cannot be read — nothing changed.'));
        }
        $teile = explode(';', $p['8.2']);
        $gefunden = false;
        foreach ($teile as $i => $teil) {
            $f = explode('-', $teil);
            if (count($f) < 9 || $f[0] !== (string)$id) {
                continue;
            }
            if ($f[1] === '3') {
                throw new RoboHubFehler(RoboHubText::t('This schedule is invalid (e.g. map changed) — please check in the vendor app.'));
            }
            $f[1] = $an ? '1' : '0';
            $teile[$i] = implode('-', $f);
            $gefunden = true;
        }
        if (!$gefunden) {
            throw new RoboHubFehler(RoboHubText::t('Schedule %s does not exist (anymore) on the robot.', $id));
        }
        $this->setzeProperty($buendel, $did, 8, 2, implode(';', $teile));
        return RoboHubText::t('Schedule %s.', ($an ? RoboHubText::t('switched on') : RoboHubText::t('switched off')));
    }

    // -----------------------------------------------------------------
    // Nicht stören / Lautstärke
    // -----------------------------------------------------------------

    // Ersatzzeiten, wenn das Gerät noch kein Zeitfenster kennt (Tasshack set_dnd_tasks).
    private const DND_VON = '22:00';
    private const DND_BIS = '08:00';

    /**
     * Sauger: [an, von, bis] oder null. Neuere Geräte (Tasshack-Fähigkeit
     * „dnd_task") führen Zeitfenster als JSON-Liste in 5.4
     * ([{"id","en","st","et","wk","ss"}]); maßgeblich ist wie bei Tasshack
     * das erste Fenster nach Startzeit. Ältere Geräte: 5.1/5.2/5.3.
     */
    private static function nichtStoerenLesen(array $p): ?array
    {
        if (array_key_exists('5.4', $p) && is_string($p['5.4'])) {
            $fenster = self::dndFenster($p['5.4']);
            if ($fenster === []) {
                return [false, self::DND_VON, self::DND_BIS];
            }
            $f = $fenster[0];
            return [!empty($f['en']), (string)($f['st'] ?? self::DND_VON), (string)($f['et'] ?? self::DND_BIS)];
        }
        if (!isset($p['5.1'])) {
            return null;
        }
        return [(bool)$p['5.1'], is_string($p['5.2'] ?? null) ? $p['5.2'] : self::DND_VON, is_string($p['5.3'] ?? null) ? $p['5.3'] : self::DND_BIS];
    }

    /** 5.4 → Liste der Zeitfenster, sortiert wie Tasshack (Startzeit, bei Gleichstand höhere id zuerst). */
    private static function dndFenster(string $json): array
    {
        $liste = json_decode($json, true);
        if (!is_array($liste)) {
            return [];
        }
        $liste = array_values(array_filter($liste, 'is_array'));
        usort($liste, function (array $a, array $b): int {
            $sa = (int)str_replace(':', '', (string)($a['st'] ?? '0'));
            $sb = (int)str_replace(':', '', (string)($b['st'] ?? '0'));
            return $sa <=> $sb ?: ((int)($b['id'] ?? 0) <=> (int)($a['id'] ?? 0));
        });
        return $liste;
    }

    private static function minutenZuUhrzeit($min): string
    {
        $m = ((int)$min % 1440 + 1440) % 1440;
        return sprintf('%02d:%02d', intdiv($m, 60), $m % 60);
    }

    private static function uhrzeitZuMinuten(string $t): int
    {
        [$h, $m] = array_map('intval', explode(':', $t));
        return $h * 60 + $m;
    }

    /**
     * Mäher-Einstellungen über den Konfigurationskanal (2.50, {"m":"g","t":"CFG"},
     * ioBroker docs/mower-protocol.md): DND = [an, Start-Minute, End-Minute],
     * VOL = Lautstärke 0–100.
     */
    private function maeherKonfiguration(array $buendel, string $did): array
    {
        $out = $this->aktion($buendel, $did, 2, 50, [['m' => 'g', 't' => 'CFG']]);
        $erstes = $out['out'][0] ?? null;
        if (is_string($erstes)) {
            $erstes = json_decode($erstes, true);
        }
        return is_array($erstes['d'] ?? null) ? $erstes['d'] : [];
    }

    private function maeherEinstellungen(array $buendel, string $did): array
    {
        try {
            $cfg = $this->maeherKonfiguration($buendel, $did);
        } catch (RoboHubFehler $e) {
            if ($e->anmeldungNoetig || $e->warteSekunden > 0) {
                throw $e;
            }
            return [];
        }
        $w = [];
        if (is_array($cfg['DND'] ?? null) && count($cfg['DND']) >= 3) {
            $w['NichtStoeren'] = !empty($cfg['DND'][0]);
            $w['NichtStoerenVon'] = self::minutenZuUhrzeit($cfg['DND'][1]);
            $w['NichtStoerenBis'] = self::minutenZuUhrzeit($cfg['DND'][2]);
        }
        if (isset($cfg['VOL']) && is_numeric($cfg['VOL'])) {
            $w['Lautstaerke'] = (int)$cfg['VOL'];
        }
        return $w;
    }

    /** Neue Einstellung prüfen: Uhrzeit „HH:MM", Lautstärke 0–100, Nicht stören bool. */
    private static function pruefeEinstellung(string $feld, $wert)
    {
        if ($feld === 'Lautstaerke') {
            if (!is_numeric($wert) || (int)$wert < 0 || (int)$wert > 100) {
                throw new RoboHubFehler(RoboHubText::t('Volume must be between 0 and 100 %.'));
            }
            return (int)$wert;
        }
        if ($feld === 'NichtStoeren') {
            return (bool)$wert;
        }
        if ($feld === 'NichtStoerenVon' || $feld === 'NichtStoerenBis') {
            $t = trim((string)$wert);
            if (!RoboHubModell::istUhrzeit($t)) {
                throw new RoboHubFehler(RoboHubText::t('Please enter the time as HH:MM (e.g. 22:00), not "%s".', $t));
            }
            return $t;
        }
        throw new RoboHubFehler(RoboHubText::t('Setting "%s" is not writable.', $feld));
    }

    /** Setzt NichtStoeren/NichtStoerenVon/NichtStoerenBis/Lautstaerke. */
    private function einstellung(array $buendel, string $did, bool $maeher, string $feld, $wert): string
    {
        $wert = self::pruefeEinstellung($feld, $wert);
        if ($feld === 'Lautstaerke') {
            if ($maeher) {
                $this->aktion($buendel, $did, 2, 50, [['m' => 's', 't' => 'VOL', 'd' => ['value' => $wert]]]);
            } else {
                $this->setzeProperty($buendel, $did, 7, 1, $wert);
            }
            return RoboHubText::t('Volume sent.');
        }

        // Nicht stören: aktuellen Stand lesen, nur das eine Feld ändern, alles zurückschreiben.
        if ($maeher) {
            $cfg = $this->maeherKonfiguration($buendel, $did);
            if (!is_array($cfg['DND'] ?? null) || count($cfg['DND']) < 3) {
                throw new RoboHubFehler(RoboHubText::t('The mower\'s do-not-disturb setting cannot be read — nothing changed.'));
            }
            $an = !empty($cfg['DND'][0]);
            $von = self::minutenZuUhrzeit($cfg['DND'][1]);
            $bis = self::minutenZuUhrzeit($cfg['DND'][2]);
        } else {
            $p = $this->leseProperties($buendel, $did, [[5, 1], [5, 2], [5, 3], [5, 4]]);
            $stand = self::nichtStoerenLesen($p);
            if ($stand === null) {
                throw new RoboHubFehler(RoboHubText::t('The robot\'s do-not-disturb setting cannot be read — nothing changed.'));
            }
            [$an, $von, $bis] = $stand;
        }
        if ($feld === 'NichtStoeren') {
            $an = $wert;
        } elseif ($feld === 'NichtStoerenVon') {
            $von = $wert;
        } else {
            $bis = $wert;
        }
        if ($von === $bis) {
            throw new RoboHubFehler(RoboHubText::t('Start and end of "Do not disturb" must not be the same.'));
        }

        if ($maeher) {
            $this->aktion($buendel, $did, 2, 50, [['m' => 's', 't' => 'DND', 'd' => ['value' => $an ? 1 : 0, 'time' => [self::uhrzeitZuMinuten($von), self::uhrzeitZuMinuten($bis)]]]]);
        } elseif (array_key_exists('5.4', $p) && is_string($p['5.4'])) {
            // Wie Tasshack set_dnd_tasks: erstes Fenster ändern (oder anlegen),
            // weitere Fenster unverändert mitschicken.
            $fenster = self::dndFenster($p['5.4']);
            if ($fenster === []) {
                $fenster[] = ['id' => 1, 'en' => $an, 'st' => $von, 'et' => $bis, 'wk' => 127, 'ss' => 0];
            } else {
                $fenster[0]['en'] = $an;
                $fenster[0]['st'] = $von;
                $fenster[0]['et'] = $bis;
            }
            $this->setzeProperty($buendel, $did, 5, 4, (string)json_encode($fenster, JSON_UNESCAPED_SLASHES));
        } elseif ($feld === 'NichtStoeren') {
            $this->setzeProperty($buendel, $did, 5, 1, $an);
        } else {
            $this->setzeProperty($buendel, $did, 5, $feld === 'NichtStoerenVon' ? 2 : 3, $wert);
        }
        return RoboHubText::t('"Do not disturb" sent.');
    }

    // =================================================================
    // Befehle
    // =================================================================

    public function befehl(array $buendel, array $geraet, string $befehl, array $parameter): string
    {
        $did = (string)$geraet['id'];
        $maeher = self::klasseVon((string)($geraet['modell'] ?? '')) === RoboHubModell::KLASSE_MAEHER;

        // Mäher: die Quellen widersprechen sich. EvotecIT (const.py, mit
        // LiDAX-Ultra-1000-Rückmeldung „commands") nutzt Start 5.1, Stopp
        // 5.2, Station 5.3, Pause 5.4; ioBrokers Code nutzt 2.1/2.2/2.4
        // (beschriftet sie aber selbst mit „5-1/5-2/5-4"). Zur Station ist in
        // beiden 5.3 (3.1 wirkt beim Mäher nicht, ioBroker Issue #49).
        // Deshalb: 5.x zuerst, bei Ablehnung einmal der ioBroker-Weg.
        $aktionen = $maeher
            ? ['start' => [[5, 1], [2, 1]], 'stopp' => [[5, 2], [2, 2]], 'pause' => [[5, 4], [2, 4]], 'station' => [[5, 3]]]
            : ['start' => [[2, 1]], 'pause' => [[2, 2]], 'station' => [[3, 1]], 'stopp' => [[4, 2]], 'orten' => [[7, 1]]];

        if (isset($aktionen[$befehl])) {
            $letzterFehler = null;
            foreach ($aktionen[$befehl] as [$siid, $aiid]) {
                try {
                    $this->aktion($buendel, $did, $siid, $aiid, []);
                    $this->dbg('Befehl', self::befehlName($befehl) . ' über ' . $siid . '.' . $aiid . ' angenommen.');
                    return RoboHubText::t('Command "%s" sent.', RoboHubText::wert(self::befehlName($befehl)));
                } catch (RoboHubFehler $e) {
                    if ($e->anmeldungNoetig || $e->warteSekunden > 0) {
                        throw $e;
                    }
                    $this->dbg('Befehl', self::befehlName($befehl) . ' über ' . $siid . '.' . $aiid . ' abgelehnt: ' . $e->getMessage());
                    $letzterFehler = $e;
                }
            }
            throw $letzterFehler;
        }
        if ($befehl === 'orten' && $maeher) {
            // Mäher „Finden" über den Konfigurationskanal (o 9).
            $this->aktion($buendel, $did, 2, 50, [['m' => 'a', 'p' => 0, 'o' => 9]]);
            return RoboHubText::t('Command "Locate" sent.');
        }
        if ($befehl === 'raum' && !$maeher) {
            return $this->raumReinigung($buendel, $did, array_map('intval', (array)($parameter['raeume'] ?? [])),
                (int)($parameter['modus'] ?? -1), (int)($parameter['saugstufe'] ?? -1), (int)($parameter['durchgaenge'] ?? -1));
        }
        if ($befehl === 'raum' && $maeher) {
            // Zonenmähen: Konfigurationskanal, Operation 102 mit {"region":[IDs]}
            // (ioBroker main.js mowAction o 102, docs/mower-protocol.md „zoneMower").
            $zonen = array_values(array_unique(array_filter(array_map('intval', (array)($parameter['raeume'] ?? [])), function (int $z): bool { return $z > 0; })));
            if (count($zonen) === 0) {
                throw new RoboHubFehler(RoboHubText::t('No zone given.'));
            }
            $this->aktion($buendel, $did, 2, 50, [['m' => 'a', 'p' => 0, 'o' => 102, 'd' => ['region' => $zonen]]]);
            return RoboHubText::t('Mowing %s sent.', (count($zonen) === 1 ? RoboHubText::t('of the zone') : RoboHubText::t('of %s zones', count($zonen))));
        }
        if ($befehl === 'raumeinstellung' && !$maeher) {
            return $this->raumEinstellungSetzen($buendel, $geraet, (int)($parameter['raum'] ?? -1), (string)($parameter['feld'] ?? ''), (int)($parameter['wert'] ?? -1));
        }
        if ($befehl === 'zeitplan' && $maeher) {
            return $this->maehPlanSchalten($buendel, $did, (string)($geraet['modell'] ?? ''), (int)($parameter['tabelle'] ?? -1), !empty($parameter['an']));
        }
        if ($befehl === 'zeitplan' && !$maeher) {
            return $this->zeitplanSchalten($buendel, $did, (int)($parameter['id'] ?? 0), !empty($parameter['an']));
        }
        if ($befehl === 'einstellung') {
            return $this->einstellung($buendel, $did, $maeher, (string)($parameter['feld'] ?? ''), $parameter['wert'] ?? null);
        }
        if ($befehl === 'setze' && !$maeher) {
            return $this->setze($buendel, $did, (string)($parameter['feld'] ?? ''), (int)($parameter['wert'] ?? 0));
        }
        throw new RoboHubFehler(RoboHubText::t('This command is not supported for %s yet: %s', ($maeher ? RoboHubText::t('robot mower') : RoboHubText::t('robot vacuum')), $befehl));
    }

    // Verbrauchsteile zurücksetzen. Sauger: eigene Aktion je Teil (Tasshack
    // types.py ACTION_MAPPING, für 9/10/11/16 identisch mit ioBroker main.js).
    private const RUECKSETZEN_SAUGER = [
        'Hauptbuerste' => [9, 1], 'Seitenbuerste' => [10, 1], 'Filter' => [11, 1], 'Sensoren' => [16, 1],
        'Mopp' => [18, 1], 'Schmutzwasserbehaelter' => [26, 1], 'Abwasserfilter' => [35, 1],
    ];
    // Mäher: Index im CMS-Minutenzähler (ioBroker main.js resetIndex, docs/mower-protocol.md).
    private const RUECKSETZEN_MAEHER = ['Messer' => 0, 'Reinigungsbuerste' => 1, 'Wartung' => 2];

    public function zuruecksetzen(array $buendel, array $geraet, string $teil): string
    {
        $did = (string)$geraet['id'];
        if (self::klasseVon((string)($geraet['modell'] ?? '')) === RoboHubModell::KLASSE_MAEHER) {
            if (!isset(self::RUECKSETZEN_MAEHER[$teil])) {
                throw new RoboHubFehler(RoboHubText::t('This part cannot be reset on the mower: %s', $teil));
            }
            // Read-Modify-Write wie ioBroker: alle drei Zähler lesen, nur den
            // gewünschten auf 0 setzen, alle zurückschreiben — sonst gingen die
            // anderen beiden verloren.
            $out = $this->aktion($buendel, $did, 2, 50, [['m' => 'g', 't' => 'CMS']]);
            $erstes = $out['out'][0] ?? null;
            if (is_string($erstes)) {
                $erstes = json_decode($erstes, true);
            }
            $cms = $erstes['d']['value'] ?? null;
            if (!is_array($cms) || count($cms) < 3) {
                throw new RoboHubFehler(RoboHubText::t('The mower\'s wear counters cannot be read — nothing reset.'));
            }
            $cms = array_values($cms);
            $cms[self::RUECKSETZEN_MAEHER[$teil]] = 0;
            $this->aktion($buendel, $did, 2, 50, [['m' => 's', 't' => 'CMS', 'd' => ['value' => $cms]]]);
            return RoboHubText::t('Reset sent.');
        }
        if (!isset(self::RUECKSETZEN_SAUGER[$teil])) {
            throw new RoboHubFehler(RoboHubText::t('This part cannot be reset: %s', $teil));
        }
        [$siid, $aiid] = self::RUECKSETZEN_SAUGER[$teil];
        $this->aktion($buendel, $did, $siid, $aiid, []);
        return RoboHubText::t('Reset sent.');
    }

    private static function befehlName(string $befehl): string
    {
        return ['start' => 'Start', 'pause' => 'Pause', 'stopp' => 'Stop', 'station' => RoboHubText::t('Return to base'), 'orten' => 'Locate'][$befehl] ?? $befehl;
    }

    /**
     * Raumreinigung wie das Startfenster der App („benutzerdefiniert"): optional Modus,
     * Saugstufe, Durchgänge nur für diesen Start (−1 = wie eingestellt). Der Modus wird —
     * wie in der App — vorher als Reinigungsmodus gesetzt (4.23, Read-Modify-Write),
     * Saugstufe und Durchgänge stehen im Startbefehl (selects [Raum, Durchgänge, Saugstufe, Wasser, Reihenfolge bzw. 1]).
     */
    private function raumReinigung(array $buendel, string $did, array $raeume, int $modus = -1, int $saugstufe = -1, int $durchgaenge = -1): string
    {
        if (count($raeume) === 0) {
            throw new RoboHubFehler(RoboHubText::t('No room given.'));
        }
        if ($modus > 3 || $saugstufe > 3 || $durchgaenge > 3 || $durchgaenge === 0) {
            throw new RoboHubFehler(RoboHubText::t('Invalid start values (mode 0–3, suction level 0–3, passes 1–3).'));
        }
        if ($modus >= 0) {
            $this->setze($buendel, $did, 'Reinigungsmodus', $modus);
        }
        // Sonst aktuelle Saugstufe/Wassermenge übernehmen (wie ioBroker). 4.26 nur als Fähigkeitsprobe.
        $p = $this->leseProperties($buendel, $did, [[4, 4], [4, 5], [4, 26]]);
        // Gewählte Saugstufe zusätzlich vorher als Saugstufe des Roboters setzen (4.4): Der L20 Ultra (r2253w) übergeht die
        // Saugstufe aus den selects und saugt mit 4.4, obwohl 4.26 = 0 (Tester mik, 22.11.2026: selects [[1,1,0,2,1]] →
        // „Standard" statt „Leise"). Barny (r9547a) übernimmt die selects und stellt 4.4 danach selbst auf denselben Wert —
        // der Endstand ist also bei beiden gleich, wie beim Modus (4.23) vorher.
        if ($saugstufe >= 0 && (!isset($p['4.4']) || (int)$p['4.4'] !== $saugstufe)) {
            $this->setzeProperty($buendel, $did, 4, 4, $saugstufe);
            $this->dbg('Befehl', 'Saugstufe vor dem Raumstart gesetzt: 4.4 = ' . $saugstufe);
        }
        $saug = $saugstufe >= 0 ? $saugstufe : (isset($p['4.4']) ? (int)$p['4.4'] : 1);
        $wasser = isset($p['4.5']) ? (int)$p['4.5'] : 2;
        $wiederholungen = $durchgaenge >= 1 ? $durchgaenge : 1;
        // Fünftes Feld = Reihenfolge, außer bei Geräten mit „customized cleaning" (4.26 beantwortet): dort fest 1,
        // sonst bricht Gen 5 nach dem ersten Raum ab. Tasshack device.py clean_segment:
        // `1 if self.capability.customized_cleaning else index` (Fähigkeit = 4.26 vorhanden, types.py).
        // Bis 0.44.0 immer 1 — Forum power1625 144636/126: zweiter Durchgang nur im letzten Raum.
        $mitReihenfolge = !array_key_exists('4.26', $p);
        $selects = [];
        foreach (array_values($raeume) as $i => $seg) {
            $selects[] = [$seg, $wiederholungen, $saug, $wasser, $mitReihenfolge ? $i + 1 : 1];
        }
        // 4.26 im Debug zeigen. Vermutung vom 20.11. („4.26 = 1 → Roboter übergeht die selects") bei mik widerlegt: L20 mit
        // 4.26 = 0 übergeht die Saugstufe trotzdem (22.11.2026) → seit 0.52.1 vorher 4.4 setzen (oben).
        $this->dbg('Befehl', 'Raumreinigung selects ' . json_encode($selects) . ' (4.26 ' . ($mitReihenfolge ? 'nicht beantwortet → Reihenfolge' : '= ' . json_encode($p['4.26']) . ' → fest 1') . ')');
        $this->aktion($buendel, $did, 4, 1, [['piid' => 1, 'value' => 18], ['piid' => 10, 'value' => json_encode(['selects' => $selects])]]);
        return RoboHubText::t('Room cleaning for %s room(s) sent.', count($raeume));
    }

    /** Schalter-Einstellungen 4.50 (JSON-Liste [{"k","v"}] oder ein Einzelobjekt) → [k => v]. */
    public static function schalterLesen($roh): array
    {
        $j = is_string($roh) ? json_decode($roh, true) : null;
        if (!is_array($j)) {
            return [];
        }
        $aus = [];
        foreach (isset($j['k']) ? [$j] : $j as $e) {
            if (is_array($e) && isset($e['k']) && array_key_exists('v', $e)) {
                $aus[(string)$e['k']] = $e['v'];
            }
        }
        return $aus;
    }

    private function setze(array $buendel, string $did, string $feld, int $wert): string
    {
        if ($feld === 'Reinigungsroute') {
            if ($wert < 1 || $wert > 4) {
                throw new RoboHubFehler(RoboHubText::t('Setting "%s" is not writable.', $feld));
            }
            // Tasshack set_auto_switch_property: set_properties 4.50 = '{"k":"CleanRoute","v":n}' (ohne Leerzeichen).
            $this->setzeProperty($buendel, $did, 4, 50, (string)json_encode(['k' => 'CleanRoute', 'v' => $wert]));
            return RoboHubText::t('Cleaning route sent.');
        }
        if ($feld === 'Saugstufe') {
            $this->setzeProperty($buendel, $did, 4, 4, $wert);
            return RoboHubText::t('Suction level sent.');
        }
        if ($feld === 'Wassermenge') {
            $this->setzeProperty($buendel, $did, 4, 5, $wert);
            return RoboHubText::t('Water level sent.');
        }
        if ($feld === 'Reinigungsmodus') {
            // Read-Modify-Write: nur Bits 0–1 ändern, Feuchte/Selbstreinigungsfläche erhalten.
            $p = $this->leseProperties($buendel, $did, [[4, 23], [4, 25], [27, 3]]);
            if (!isset($p['4.23'])) {
                throw new RoboHubFehler(RoboHubText::t('Cleaning mode could not be read — nothing changed.'));
            }
            $roh = (int)$p['4.23'];
            $neu = ($roh & ~3) | (self::tauscheModus($wert & 3, $this->hatMoppAnhebung($p)) & 3);
            $this->setzeProperty($buendel, $did, 4, 23, $neu);
            return RoboHubText::t('Cleaning mode sent.');
        }
        throw new RoboHubFehler(RoboHubText::t('Setting "%s" is not writable.', $feld));
    }

    /** action siid.aiid; wirft, wenn das Gerät die Aktion ablehnt (result.code ≠ 0). */
    private function aktion(array $buendel, string $did, int $siid, int $aiid, array $in): array
    {
        $erg = $this->sendCommand($buendel, $did, 'action', ['did' => $did, 'siid' => $siid, 'aiid' => $aiid, 'in' => $in]);
        $code = is_array($erg) ? (int)($erg['code'] ?? 0) : 0;
        if ($code !== 0) {
            throw new RoboHubFehler(RoboHubText::t('The robot rejected the command (code %s).', $code));
        }
        return is_array($erg) ? $erg : [];
    }

    private function setzeProperty(array $buendel, string $did, int $siid, int $piid, $wert): void
    {
        $erg = $this->sendCommand($buendel, $did, 'set_properties', [['did' => $did, 'siid' => $siid, 'piid' => $piid, 'value' => $wert]]);
        $code = (int)($erg[0]['code'] ?? 0);
        if ($code !== 0) {
            throw new RoboHubFehler(RoboHubText::t('The robot rejected the setting (code %s).', $code));
        }
    }

    // =================================================================
    // Räume (Sauger) — aus der gespeicherten Karte, ohne Bild auszuwerten
    // =================================================================

    // Vordefinierte Raumtypen (ioBroker lib/cleanset.js).
    private const RAUMTYPEN = [
        1 => 'Living room', 2 => 'Bedroom', 3 => 'Study', 4 => 'Kitchen', 5 => 'Dining room',
        6 => 'Bathroom', 7 => 'Balcony', 8 => 'Hallway', 9 => 'Utility room', 10 => 'Closet',
        11 => 'Meeting room', 12 => 'Office', 13 => 'Gym', 14 => 'Recreation room', 15 => 'Second bedroom',
    ];

    /** Raum-ID => Name; leeres Array, wenn keine Karte vorhanden/lesbar. */
    public function karte(array $buendel, array $geraet): array
    {
        $leer = ['raeume' => [], 'bild' => '', 'marken' => [], 'station' => null, 'format' => 1.0];
        if (self::klasseVon((string)($geraet['modell'] ?? '')) === RoboHubModell::KLASSE_MAEHER) {
            $ergebnis = $this->maehKarte($buendel, (string)$geraet['id']) + $leer;
            // Zeitpläne nur mit der (seltenen) Kartenabfrage — das sind mehrere Anfragen.
            [$ergebnis['zeitplaene'], $ergebnis['zeitplanRoh']] = $this->maeherZeitplaene($buendel, (string)$geraet['id']);
            return $ergebnis;
        }
        $did = (string)$geraet['id'];
        $p = $this->leseProperties($buendel, $did, [[6, 8]]);
        $objekt = json_decode((string)($p['6.8'] ?? ''), true);
        $datei = is_array($objekt) ? (string)($objekt['object_name'] ?? '') : '';
        if ($datei === '') {
            $this->dbg('Karte', 'Keine gespeicherte Karte (6.8 leer).');
            return $leer;
        }
        $url = $this->api($buendel, '/dreame-user-iot/iotfile/getDownloadUrl', [
            'did' => $did, 'model' => (string)($geraet['modell'] ?? ''), 'filename' => $datei, 'region' => (string)($buendel['region'] ?? 'eu'),
        ])['data'] ?? '';
        if (!is_string($url) || $url === '') {
            return $leer;
        }
        [$status, $text] = $this->http('GET', $url, ['Accept: */*'], null);
        $inhalt = json_decode($text, true);
        if ($status !== 200 || !is_array($inhalt)) {
            $this->dbg('Karte', 'Kartendatei nicht ladbar (HTTP ' . $status . ').');
            return $leer;
        }
        $karten = (array)($inhalt['mapstr'] ?? []);
        // Aufbau der Kartendatei für die Fehlersuche (Felder und Größen, keine Inhalte).
        $aufbau = [];
        foreach ($inhalt as $k => $v) {
            $aufbau[$k] = is_array($v) ? 'Liste(' . count($v) . ')' : gettype($v) . '(' . strlen((string)json_encode($v)) . ')';
        }
        foreach ($karten as $i => $k) {
            foreach ((array)$k as $f => $v) {
                $aufbau['mapstr[' . $i . '].' . $f] = gettype($v) . '(' . strlen((string)json_encode($v)) . ')';
            }
        }
        $erste = self::aktuelleKarte($karten, $inhalt['curr_id'] ?? null, (string)($geraet['modell'] ?? ''), $aufbau);
        // Vollständige Karte („map") wie Tasshack; „thb" ist eine Vorschau ohne Raum-Einstellungen
        // (Live-Befund Barny 12.10.2026) und nur noch Rückfall.
        $kartenText = is_array($erste) ? (string)($erste['map'] ?? $erste['thb'] ?? '') : '';
        $roh = self::dekodiereKarteRoh($kartenText, (string)($geraet['modell'] ?? ''));
        if ($roh === null) {
            $this->dbg('Karte', 'Karte nicht dekodierbar (verschlüsselt mit unbekanntem Schlüssel oder anderes Format).');
            return $leer;
        }
        $versteckt = self::versteckteRaeume($roh['json'] ?? []);
        $raeume = self::raeumeAusSegmenten((array)($roh['json']['seg_inf'] ?? []), RoboHubKartenbild::raeumeImBild($roh), $versteckt);
        $bild = RoboHubKartenbild::sauger($roh, $raeume, false, $versteckt);
        // Raumumrisse merkt sich der Roboter für die Live-Karte (Live-Rahmen tragen sie womöglich nicht).
        $bild['umrisse'] = RoboHubKartenbild::raumUmrisse((array)($roh['json'] ?? []));
        $this->umrissDebug('Karte', $roh, $bild);
        // Raum-Einstellungen mit dem Stand der App stehen im Kartenobjekt hinter 6.3 (ioBroker
        // mapController _loadCleansetFromObject); die Karte selbst trägt keine.
        $this->dbg('Karte', self::kartenKennung($roh));
        $info = 'Kartendatei ' . json_encode($aufbau) . ' | ' . self::kartenKennung($roh) . ' | ';
        // Fehlersuche: Gerätedaten der Cloud (beim Mäher stehen dort Karte und Pläne) —
        // Felder, Größen und kurze Inhalte, um den Ablageort der App-Raumeinstellungen zu finden.
        try {
            $gd = $this->api($buendel, '/dreame-user-iot/iotuserdata/getDeviceData', ['did' => $did])['data'] ?? null;
            $felder = [];
            foreach ((array)$gd as $k => $v) {
                $s = is_string($v) ? $v : (string)json_encode($v);
                $felder[$k] = strlen($s) <= 80 ? $s : strlen($s) . ' Zeichen: ' . substr($s, 0, 60);
            }
            $info .= 'Gerätedaten ' . json_encode($felder, JSON_UNESCAPED_UNICODE) . ' | ';
        } catch (RoboHubFehler $e) {
            if ($e->anmeldungNoetig || $e->warteSekunden > 0) {
                throw $e;
            }
            $info .= 'Gerätedaten: ' . $e->getMessage() . ' | ';
        }
        $objekt = $this->kartenObjekt($buendel, $geraet, $info);
        $bild += self::raumEinstellungenAus($objekt ?? $roh['json'], $this->hatMoppAnhebung((array)($geraet['stand'] ?? [])));
        $bild['kartenobjektInfo'] = $info;
        if ($objekt !== null) {
            $bild['raumEinstellungenQuelle'] = 'kartenobjekt';
        }
        if ($bild['bild'] === '') {
            $this->dbg('Karte', 'Räume gelesen, aber kein Kartenbild erzeugbar (' . $roh['breite'] . '×' . $roh['hoehe'] . ').');
        } else {
            $this->dbg('Karte', 'Kartenbild ' . $roh['breite'] . '×' . $roh['hoehe'] . ', Kodierung „' . $bild['kodierung'] . '", ' . strlen($bild['bild']) . ' Zeichen.');
        }
        unset($bild['kodierung']);
        return ['raeume' => $raeume] + $bild;
    }

    /**
     * Dekodiert einen Kartenstring bis zum JSON-Anhang (ioBroker
     * lib/dreame.js decodeMultiMapData): URL-sicheres Base64, optional
     * AES-256-CBC (Schlüssel = erste 32 Hex-Zeichen von sha256(Teil nach dem
     * Komma), IV modellabhängig, sonst leer), zlib, 27-Byte-Kopf, Bild,
     * dann JSON. Das Bild selbst wird nicht ausgewertet.
     */
    public static function dekodiereKarte(string $kartenText, string $modell): ?array
    {
        $roh = self::dekodiereKarteRoh($kartenText, $modell);
        return $roh === null ? null : $roh['json'];
    }

    /**
     * Karte vollständig: Kopf (Tasshack map.py, 27 Byte, Little Endian:
     * 0 mapId, 2 frameId, 4 frameType, 5/7/9 Roboter x/y/Winkel, 11/13/15
     * Station x/y/Winkel, 17 Rastergröße mm, 19 Breite, 21 Höhe, 23 links,
     * 25 oben), Bildpunkte (Breite × Höhe Byte, Zeile 0 = kleinstes y) und
     * JSON-Anhang. „origin" im JSON ersetzt links/oben (wie Tasshack).
     */
    public static function dekodiereKarteRoh(string $kartenText, string $modell): ?array
    {
        $roh = self::karteEntpacken($kartenText, $modell);
        if ($roh === null) {
            return null;
        }
        $k = unpack('vmapId/vframeId/cframe/vrx/vry/vrw/vsx/vsy/vsw/vraster/vbreite/vhoehe/vlinks/voben', $roh);
        if ((int)$k['frame'] !== 73) {
            return null;
        }
        return self::karteZerlegen($roh, $k);
    }

    /**
     * Nur die Roboterposition aus einem beliebigen Kartenrahmen (auch „P",
     * die Teilrahmen der Echtzeit-Meldung 6.1): [x mm, y mm, Winkel] oder null.
     */
    public static function kopfPosition(string $kartenText): ?array
    {
        $roh = self::karteEntpacken($kartenText, '');
        if ($roh === null) {
            return null;
        }
        $k = unpack('x5/vrx/vry/vrw', $roh);
        $vz = function (int $v): int { return $v >= 0x8000 ? $v - 0x10000 : $v; };
        $x = $vz((int)$k['rx']);
        $y = $vz((int)$k['ry']);
        if (abs($x) >= 32767 || abs($y) >= 32767 || $vz((int)$k['rw']) === 32767) {
            return null;
        }
        return [$x, $y, $vz((int)$k['rw'])];
    }

    /**
     * Die aktuelle Karte aus der Kartenliste („mapstr"): die, deren Kartennummer im Kopf
     * (mapId, Byte 0) gleich „curr_id" der Kartendatei ist — so wählt Tasshack (map.py,
     * MAP_PARAMETER_CURR_ID). Nach Neukartierung kann die Liste die alte Karte noch vorn
     * führen (Forum mik 144995/30, Aqua 20). Ohne Treffer wie bisher: Eintrag mit
     * first/id = 0, sonst der erste.
     */
    public static function aktuelleKarte(array $karten, $currId, string $modell, array &$aufbau = []): ?array
    {
        $nummern = [];
        if (is_numeric($currId)) {
            foreach ($karten as $i => $k) {
                $roh = is_array($k) ? self::karteEntpacken((string)($k['map'] ?? $k['thb'] ?? ''), $modell) : null;
                $nummern[$i] = $roh === null ? null : (int)unpack('v', $roh)[1];
            }
            $aufbau['kartennummern'] = json_encode($nummern) . ' curr_id ' . (int)$currId;
            foreach ($nummern as $i => $n) {
                // Kopfnummer, sonst das „id"-Feld des Eintrags (Live Privat 04.12.: Einträge tragen id, kein first).
                if ($n === (int)$currId || ($n === null && is_array($karten[$i]) && isset($karten[$i]['id']) && (int)$karten[$i]['id'] === (int)$currId)) {
                    $aufbau['gewaehlt'] = 'mapstr[' . $i . '] (curr_id)';
                    return $karten[$i];
                }
            }
        }
        $erste = $karten[0] ?? null;
        foreach ($karten as $k) {
            if (is_array($k) && ((int)($k['first'] ?? -1) === 0 || (int)($k['id'] ?? -1) === 0)) {
                $erste = $k;
            }
        }
        $aufbau['gewaehlt'] = 'Rückfall first/id/erster';
        return is_array($erste) ? $erste : null;
    }

    /** Kartentext („Base64[,Schlüssel]") → entschlüsselte, entpackte Bytes (mind. 27 Byte Kopf) oder null. */
    private static function karteEntpacken(string $kartenText, string $modell): ?string
    {
        if ($kartenText === '') {
            return null;
        }
        $schluessel = '';
        if (strpos($kartenText, ',') !== false) {
            [$kartenText, $suffix] = explode(',', $kartenText, 2);
            $schluessel = substr(hash('sha256', $suffix), 0, 32);
        }
        $bin = base64_decode(strtr($kartenText, '-_', '+/'), true);
        if ($bin === false || $bin === '') {
            return null;
        }
        if ($schluessel !== '') {
            // Bekannte IVs (ioBroker MODEL_IV_TABLE); sonst leerer IV = 16 Nullbytes.
            $iv = stripos($modell, 'dreame.vacuum.r2253') === 0 ? 'NRwnBj5FsNPgBNbT' : str_repeat("\0", 16);
            $bin = openssl_decrypt($bin, 'aes-256-cbc', $schluessel, OPENSSL_RAW_DATA, $iv);
            if ($bin === false) {
                return null;
            }
        }
        $roh = @zlib_decode($bin);
        if ($roh === false || strlen($roh) < 27) {
            return null;
        }
        return $roh;
    }

    private static function karteZerlegen(string $roh, array $k): ?array
    {
        $vz = function (int $v): int { return $v >= 0x8000 ? $v - 0x10000 : $v; };
        $breite = (int)$k['breite'];
        $hoehe = (int)$k['hoehe'];
        $anhang = substr($roh, 27 + $breite * $hoehe);
        $json = json_decode((string)$anhang, true);
        if (!is_array($json)) {
            return null;
        }
        $links = $vz((int)$k['links']);
        $oben = $vz((int)$k['oben']);
        if (isset($json['origin'][0], $json['origin'][1]) && is_numeric($json['origin'][0]) && is_numeric($json['origin'][1])) {
            $links = (int)$json['origin'][0];
            $oben = (int)$json['origin'][1];
        }
        return [
            'json'    => $json,
            'breite'  => $breite,
            'hoehe'   => $hoehe,
            'raster'  => $vz((int)$k['raster']),
            'links'   => $links,
            'oben'    => $oben,
            'station' => [$vz((int)$k['sx']), $vz((int)$k['sy'])],
            'roboter' => [$vz((int)$k['rx']), $vz((int)$k['ry']), $vz((int)$k['rw'])],
            'pixel'   => (string)substr($roh, 27, $breite * $hoehe),
            'nummer'  => (int)$k['mapId'],
            'rahmenNr' => (int)$k['frameId'],
        ];
    }

    // Einstellungen je Raum („cleanset" im Kartentext, Tasshack map.py): je Raum-ID eine
    // Liste [Saugstufe, Wasser/Feuchte, Durchgänge, Reihenfolge, Modus, Wisch-Einstellungen, …].
    // Wasser: Tasshack liest 2–4 als Wassermenge (Wert − 1 = Niedrig/Mittel/Hoch), größere
    // Werte als Feuchte-Stufe (Geräte mit 28.1). Modus wie 4.23 — mit Mopp-Anhebung 0↔2
    // getauscht (Live-Befund Barny 12.10.2026: Leitung 2 = App „Saugen").
    private const RAUM_SAUGSTUFE = [0 => 'Quiet', 1 => 'Standard', 2 => 'Strong', 3 => 'Turbo'];
    private const RAUM_WASSER = [1 => 'Low', 2 => 'Medium', 3 => 'High'];
    private const RAUM_MODUS = [0 => 'Vacuum', 1 => 'Mop', 2 => 'Vacuum and mop', 3 => 'Vacuum first, then mop'];

    /**
     * Kartenobjekt hinter 6.3 (object_name): Text in der Cloud, Base64 (URL-sicher) + zlib,
     * entpackt JSON ab dem ersten „{" mit u. a. „cleanset" (ioBroker mapController). Name
     * ggf. „Name,Schlüssel" bzw. als JSON-Liste. null, wenn nicht lesbar oder ohne cleanset.
     */
    private function kartenObjekt(array $buendel, array $geraet, string &$info = '', ?string $name = null): ?array
    {
        $did = (string)$geraet['id'];
        if ($name === null) {
            try {
                $p = $this->leseProperties($buendel, $did, [[6, 3]]);
            } catch (RoboHubFehler $e) {
                if ($e->anmeldungNoetig || $e->warteSekunden > 0) {
                    throw $e;
                }
                $info .= '6.3 nicht lesbar: ' . $e->getMessage();
                return null;
            }
            $name = $p['6.3'] ?? '';
        }
        $info .= '6.3 = ' . substr((string)json_encode($name), 0, 200);
        if (is_string($name) && strpos($name, '[') === 0) {
            $name = (string)((json_decode($name, true) ?: [''])[0] ?? '');
        }
        if (!is_string($name) || $name === '') {
            $this->dbg('Kartenobjekt', '6.3 leer.');
            return null;
        }
        [$datei, $schluessel] = array_pad(explode(',', $name, 2), 2, '');
        $url = $this->api($buendel, '/dreame-user-iot/iotfile/getDownloadUrl', [
            'did' => $did, 'model' => (string)($geraet['modell'] ?? ''), 'filename' => $datei, 'region' => (string)($buendel['region'] ?? 'eu'),
        ])['data'] ?? '';
        if (!is_string($url) || $url === '') {
            $info .= ' | keine Download-Adresse';
            return null;
        }
        [$status, $inhalt] = $this->http('GET', $url, ['Accept: */*'], null);
        if ($status !== 200 || $inhalt === '') {
            $info .= ' | Download HTTP ' . $status;
            return null;
        }
        $json = self::kartenObjektLesen(trim($inhalt), $schluessel);
        $info .= ' | ' . strlen($inhalt) . ' Zeichen, Anfang ' . json_encode(substr($inhalt, 0, 12)) . ' | ' . ($json === null ? 'nicht lesbar' : 'Schlüssel ' . implode(', ', array_keys($json)));
        if ($json !== null) {
            $info .= ' | ' . self::kartenKennung(['json' => $json]);
        }
        $this->dbg('Kartenobjekt', $datei . ': ' . $info);
        return ($json !== null && isset($json['cleanset'])) ? $json : null;
    }

    /**
     * Raum-Einstellungen aus einem gemeldeten Kartenobjekt (6.3 per Echtzeit — so meldet der
     * Roboter eine Änderung in der App; ioBroker _cleansetNachladenPruefen).
     */
    public function raumEinstellungenAusObjekt(array $buendel, array $geraet, string $name): array
    {
        $info = '';
        $json = $this->kartenObjekt($buendel, $geraet, $info, $name);
        $aus = $json === null ? [] : self::raumEinstellungenAus($json, $this->hatMoppAnhebung((array)($geraet['stand'] ?? [])));
        return $aus + ['kartenobjektInfo' => 'Echtzeit ' . $info];
    }

    /** Inhalt des Kartenobjekts → JSON (mit oder ohne 27-Byte-Kartenkopf, ggf. verschlüsselt). */
    public static function kartenObjektLesen(string $text, string $schluessel = ''): ?array
    {
        $bin = base64_decode(strtr(explode(',', $text, 2)[0], '-_', '+/'), true);
        if ($bin === false || $bin === '') {
            return null;
        }
        $roh = @zlib_decode($bin);
        if ($roh === false && $schluessel !== '') {
            $klar = openssl_decrypt($bin, 'aes-256-cbc', substr(hash('sha256', $schluessel), 0, 32), OPENSSL_RAW_DATA, str_repeat("\0", 16));
            $roh = $klar === false ? false : @zlib_decode($klar);
        }
        if ($roh === false) {
            return null;
        }
        $start = strpos($roh, '{');
        if ($start === false) {
            return null;
        }
        $json = json_decode(substr($roh, $start), true);
        return is_array($json) ? $json : null;
    }

    // Grenzen der änderbaren Raum-Einstellungen (App: 4 Saugstufen, 1–3 Durchgänge, 4 Modi).
    private const RAUM_GRENZEN = ['Saugstufe' => [0, 3, 0], 'Durchgaenge' => [1, 3, 2], 'Modus' => [0, 3, 4]];

    /**
     * Eine Raum-Einstellung ändern wie Tasshack set_cleanset: cleanset frisch aus dem
     * Live-Rahmen, einen Wert ändern, für ALLE Räume senden — action 6.2, piid 4 =
     * {"customeClean": [[Raum, Saugstufe, Wasser, Durchgänge, Modus, Rest …], …]}
     * (Lese-Liste ohne Index 3 = Reihenfolge, die geht über „cleanOrder"). Nur ruhend.
     */
    private function raumEinstellungSetzen(array $buendel, array $geraet, int $raum, string $feld, int $wert): string
    {
        if (!isset(self::RAUM_GRENZEN[$feld])) {
            throw new RoboHubFehler(RoboHubText::t('This room setting cannot be changed: %s', $feld));
        }
        [$min, $max, $index] = self::RAUM_GRENZEN[$feld];
        if ($wert < $min || $wert > $max) {
            throw new RoboHubFehler(RoboHubText::t('%s must be between %s and %s.', $feld, $min, $max));
        }
        $did = (string)$geraet['id'];
        $p = $this->leseProperties($buendel, $did, [[2, 1], [4, 25], [27, 3]]);
        $zustand = $this->normalisiereSauger($p)['werte']['Zustand'] ?? RoboHubModell::ZUSTAND_UNBEKANNT;
        if (!in_array($zustand, [RoboHubModell::ZUSTAND_BEREIT, RoboHubModell::ZUSTAND_LAEDT, RoboHubModell::ZUSTAND_GELADEN, RoboHubModell::ZUSTAND_STATIONSARBEIT, RoboHubModell::ZUSTAND_SCHLAF], true)) {
            throw new RoboHubFehler(RoboHubText::t('Room settings can only be changed while the robot is not cleaning.'));
        }
        $roh = $this->liveRahmen($buendel, $geraet);
        $cs = $roh['json']['cleanset'] ?? null;
        if (is_string($cs)) {
            $cs = json_decode($cs, true);
        }
        if (!is_array($cs) || !isset($cs[(string)$raum]) || !is_array($cs[(string)$raum]) || count($cs[(string)$raum]) <= $index) {
            throw new RoboHubFehler(RoboHubText::t('Room settings for this room cannot be read — nothing changed.'));
        }
        if ($feld === 'Modus') {
            // App-Wert → Leitungswert (bei Mopp-Anhebung 0↔2 getauscht, Live-Befund Barny).
            $wert = self::tauscheModus($wert, $this->hatMoppAnhebung($p + (array)($geraet['stand'] ?? [])));
        }
        $cs[(string)$raum][$index] = $wert;
        $liste = [];
        foreach ($cs as $id => $w) {
            if (!is_numeric($id) || !is_array($w) || count($w) < 3) {
                continue;
            }
            $w = array_values($w);
            $liste[] = array_merge([(int)$id, (int)$w[0], (int)$w[1], (int)$w[2]], array_map('intval', array_slice($w, 4)));
        }
        $this->aktion($buendel, $did, 6, 2, [['piid' => 4, 'value' => (string)json_encode(['customeClean' => $liste], JSON_UNESCAPED_SLASHES)]]);
        return RoboHubText::t('Room setting sent.');
    }

    /**
     * Rückgabe ['raumEinstellungen' => [ID => [...]], 'raumEinstellungenAn' => bool|null,
     * 'raumEinstellungenRoh' => cleanset] — leer, wenn der Kartentext kein cleanset trägt.
     */
    public static function raumEinstellungenAus(array $json, bool $moppAnhebung = false): array
    {
        $cs = $json['cleanset'] ?? null;
        if (is_string($cs)) {
            $cs = json_decode($cs, true);
        }
        if (!is_array($cs) || $cs === []) {
            return [];
        }
        $aus = [];
        foreach ($cs as $id => $w) {
            if (!is_numeric($id) || !is_array($w) || count($w) < 3) {
                continue;
            }
            $wasser = (int)$w[1];
            $e = [
                'saugstufeWert' => (int)$w[0],
                'saugstufe'   => self::RAUM_SAUGSTUFE[(int)$w[0]] ?? 'Level ' . (int)$w[0],
                'wasser'      => ($wasser >= 2 && $wasser <= 4) ? self::RAUM_WASSER[$wasser - 1] : 'Moisture ' . $wasser,
                'durchgaenge' => (int)$w[2],
                'reihenfolge' => isset($w[3]) ? (int)$w[3] : null,
            ];
            if (isset($w[4])) {
                $m = self::tauscheModus((int)$w[4], $moppAnhebung);
                $e['modusWert'] = $m;
                $e['modus'] = self::RAUM_MODUS[$m] ?? 'Mode ' . (int)$w[4];
            }
            $aus[(int)$id] = $e;
        }
        ksort($aus);
        $an = isset($json['customeClean']) ? (int)$json['customeClean'] === 1 : null;
        return ['raumEinstellungen' => $aus, 'raumEinstellungenAn' => $an, 'raumEinstellungenRoh' => $cs];
    }

    /**
     * Raumnamen wie Tasshack (types.py Segment.set_name): eigener Name vor Typname (auch bei gesetztem Typ —
     * Forum power1625 12.11.2026: „Garderobe" erschien als „Abstellraum"), sonst Typ + Index, sonst „Room n".
     * Typnamen sprachneutral (englisch), übersetzt wird erst bei der Anzeige (RoboHubText::raum).
     * $imBild: Raumnummern, die in der Karte Bildpunkte haben — Einträge ohne (gelöschte/deaktivierte
     * Räume, Forum: „Raum 6 und 11 gibt es nicht mehr") fallen weg wie bei Tasshack (map.py is_unmmaped).
     */
    public static function raeumeAusSegmenten(array $segmente, ?array $imBild = null, array $versteckt = []): array
    {
        $raeume = [];
        $versteckt = array_map('intval', $versteckt);
        foreach ($segmente as $id => $seg) {
            if (!is_array($seg) || !is_numeric($id) || in_array((int)$id, $versteckt, true)) {
                continue;
            }
            if ($imBild !== null && $imBild !== [] && !in_array((int)$id, $imBild, true)) {
                continue;
            }
            $typ = (int)($seg['type'] ?? 0);
            $name = !empty($seg['name']) ? trim((string)base64_decode((string)$seg['name'], true)) : '';
            if ($name === '' && $typ !== 0 && isset(self::RAUMTYPEN[$typ])) {
                $name = self::RAUMTYPEN[$typ] . ((int)($seg['index'] ?? 0) > 0 ? ' ' . ((int)$seg['index'] + 1) : '');
            }
            $raeume[(int)$id] = $name !== '' ? $name : 'Room ' . (int)$id;
        }
        ksort($raeume);
        return $raeume;
    }

    // =================================================================
    // HTTP
    // =================================================================

    private function basisUrl(string $region): string
    {
        return 'https://' . $region . '.' . self::MARKEN[$this->marke]['domain'] . ':' . self::PORT;
    }

    private function basisHeader(string $region, string $land): array
    {
        $m = self::MARKEN[$this->marke];
        $rlc = bin2hex((string)openssl_encrypt($region . '|en|' . $land, 'aes-128-ecb', $m['rlc'], OPENSSL_RAW_DATA));
        return [
            'User-Agent: Dart/3.2 (dart:io)',
            'Dreame-Meta: cv=i_829',
            'Dreame-Rlc: ' . $rlc,
            'Tenant-Id: ' . $m['tenant'],
            'Authorization: Basic ' . $m['basic'],
        ];
    }

    // =================================================================
    // Live-Karte
    // =================================================================

    public function liveKarte(array $buendel, array $geraet): array
    {
        $did = (string)$geraet['id'];
        if (self::klasseVon((string)($geraet['modell'] ?? '')) === RoboHubModell::KLASSE_MAEHER) {
            return $this->maehKarte($buendel, $did, true) + ['raeume' => [], 'bild' => '', 'marken' => [], 'station' => null, 'format' => 1.0];
        }
        $roh = $this->liveRahmen($buendel, $geraet);
        $versteckt = self::versteckteRaeume($roh['json'] ?? [], array_keys((array)($geraet['raeume'] ?? [])), RoboHubKartenbild::raeumeImBild($roh));
        $raeume = self::raeumeAusSegmenten((array)($roh['json']['seg_inf'] ?? []), RoboHubKartenbild::raeumeImBild($roh), $versteckt);
        return $this->liveKarteAus($roh, $raeume, $geraet, $versteckt);
    }

    /**
     * In der App deaktivierte Räume: Kartenfeld „delsr“ (Tasshack map.py hidden_segments).
     * Trägt ein Live-Rahmen das Feld nicht, gilt wie bei Tasshack der Stand der gespeicherten
     * Karte — deren Raumliste ($bekannt) enthält deaktivierte Räume schon nicht mehr.
     * Forum power1625 12.11.2026: deaktivierte Räume 6 und 11 haben weiter Fläche in der Karte.
     */
    public static function versteckteRaeume(array $json, ?array $bekannt = null, array $imBild = []): array
    {
        if (isset($json['delsr']) && is_array($json['delsr'])) {
            return array_values(array_map('intval', array_filter($json['delsr'], 'is_numeric')));
        }
        if ($bekannt === null || $bekannt === []) {
            return [];
        }
        $bekannt = array_map('intval', $bekannt);
        $ids = array_unique(array_merge(array_map('intval', array_keys((array)($json['seg_inf'] ?? []))), array_map('intval', $imBild)));
        return array_values(array_filter($ids, fn ($id) => !in_array($id, $bekannt, true)));
    }

    /** Aktuellen Vollrahmen holen und dekodieren (für Live-Karte und Raum-Einstellungen). */
    private function liveRahmen(array $buendel, array $geraet): array
    {
        $did = (string)$geraet['id'];
        $modell = (string)($geraet['modell'] ?? '');
        // Aktuellen Vollrahmen („I") anfordern wie Tasshack _request_i_map:
        // action 6.1 mit 6.2 = {"req_type":1,"frame_type":"I","force_type":1}.
        // Antwort: 6.3 = Dateiname in der Cloud (ggf. „Name,Schlüssel"),
        // 6.1 = Kartentext direkt, 6.13 = alte Form „0,Text" bzw. „1,Name[,Schlüssel]".
        $erg = $this->aktion($buendel, $did, 6, 1, [['piid' => 2, 'value' => '{"req_type":1,"frame_type":"I","force_type":1}']]);
        $datei = '';
        $text = '';
        foreach ((array)($erg['out'] ?? []) as $p) {
            $wert = (string)($p['value'] ?? '');
            if ($wert === '') {
                continue;
            }
            $piid = (int)($p['piid'] ?? 0);
            if ($piid === 3) {
                $datei = $wert;
            } elseif ($piid === 1) {
                $text = $wert;
            } elseif ($piid === 13 && $datei === '' && $text === '') {
                $teile = explode(',', $wert, 2);
                if ($teile[0] === '0') {
                    $text = (string)($teile[1] ?? '');
                } else {
                    $datei = (string)($teile[1] ?? '');
                }
            }
        }
        if ($text === '' && $datei !== '') {
            [$name, $schluessel] = array_pad(explode(',', $datei, 2), 2, '');
            $url = $this->api($buendel, '/dreame-user-iot/iotfile/getDownloadUrl', [
                'did' => $did, 'model' => $modell, 'filename' => $name, 'region' => (string)($buendel['region'] ?? 'eu'),
            ])['data'] ?? '';
            if (is_string($url) && $url !== '') {
                [$status, $inhalt] = $this->http('GET', $url, ['Accept: */*'], null);
                if ($status === 200 && $inhalt !== '') {
                    $text = trim($inhalt) . ($schluessel !== '' && strpos($inhalt, ',') === false ? ',' . $schluessel : '');
                }
            }
        }
        $roh = self::dekodiereKarteRoh($text, $modell);
        if ($roh === null) {
            $this->dbg('Live-Karte', 'Kein aktueller Kartenrahmen (Antwort: ' . json_encode($erg['out'] ?? []) . ').');
            throw new RoboHubFehler(RoboHubText::t('The robot did not deliver a current map.'));
        }
        return $roh;
    }

    private function liveKarteAus(array $roh, array $raeume, array $geraet, array $versteckt = []): array
    {
        if ($raeume === []) {
            // Live-Rahmen ohne seg_inf: Namen aus der gespeicherten Karte (vom Roboter mitgegeben).
            foreach ((array)($geraet['raeume'] ?? []) as $id => $name) {
                $raeume[(int)$id] = (string)$name;
            }
        }
        $bild = RoboHubKartenbild::sauger($roh, $raeume, true, $versteckt, false, (array)($geraet['umrisse'] ?? []));
        $this->umrissDebug('Live-Karte', $roh, $bild);
        $bild += self::raumEinstellungenAus($roh['json'], $this->hatMoppAnhebung((array)($geraet['stand'] ?? [])));
        $this->dbg('Live-Karte', self::kartenKennung($roh));
        $this->dbg('Live-Karte', $roh['breite'] . '×' . $roh['hoehe'] . ', Kodierung „' . $bild['kodierung'] . '", Weg ' . count($bild['weg'] ?? []) . ' Stücke, Roboter ' . json_encode($bild['roboter'] ?? null));
        unset($bild['kodierung']);
        return ['raeume' => $raeume] + $bild + ['hindernisse' => self::hindernisseAus((array)($roh['json'] ?? []))];
    }

    /**
     * Welche Karte ein Rahmen zeigt: Kartennummer (Kopf Byte 0), Rahmennummer, saveMapId/curid aus dem JSON
     * (Tasshack map.py: saveMapId = gespeicherte Karte, auf der der Roboter gerade fährt). Forum mik 144995/44:
     * beim Reinigen erscheint eine ältere Karte.
     */
    public static function kartenKennung(array $roh): string
    {
        $j = (array)($roh['json'] ?? []);
        $wert = fn ($k) => array_key_exists($k, $j) ? (is_scalar($j[$k]) ? (string)$j[$k] : json_encode($j[$k])) : '–';
        return 'Kartennummer ' . (isset($roh['nummer']) ? (int)$roh['nummer'] : '–') . ', Rahmen ' . (isset($roh['rahmenNr']) ? (int)$roh['rahmenNr'] : '–')
            . ', saveMapId ' . $wert('saveMapId') . ', curid ' . $wert('curid');
    }

    /** Debug zum Zuschnitt an den Raumumrissen (walls_info) — ob die Karte sie trägt und was abgeschnitten wurde. */
    private function umrissDebug(string $thema, array $roh, array &$bild): void
    {
        $z = $bild['zuschnitt'] ?? null;
        unset($bild['zuschnitt']);
        $this->dbg($thema, 'Raumumrisse: ' . (isset($roh['json']['walls_info']) ? 'walls_info vorhanden' : 'kein walls_info')
            . (is_array($z) ? ', ' . $z['umrisse'] . ' Umrisse, ' . $z['genutzt'] . ' genutzt, ' . $z['entfernt'] . ' Punkte abgeschnitten' : ', nichts abgeschnitten'));
    }

    /** Anzeigenamen der Hindernisarten (Tasshack types.py ObstacleType, MIT). */
    public const HINDERNIS_ARTEN = [
        128 => 'Base', 129 => 'Scale', 130 => 'Thread', 131 => 'Wire', 132 => 'Toy', 133 => 'Shoes', 134 => 'Sock',
        135 => 'Feces', 136 => 'Trash can', 137 => 'Fabric', 138 => 'Power strip', 139 => 'Liquid stain', 142 => 'Obstacle',
        158 => 'Pet', 163 => 'Cleaning tools', 169 => 'Detected stain', 200 => 'Blocked room', 201 => 'Easy-to-stuck furniture',
        202 => 'Uncleanable stain', 204 => 'Leg', 205 => 'Large particles', 206 => 'Dried stain', 209 => 'Food bowl',
        210 => 'Pet bed', 214 => 'Cleaned stain', 215 => 'Skipped uncleanable stain', 216 => 'Cleaned dried stain',
        217 => 'Cleaned large particles', 225 => 'Hair', 226 => 'Paper', 228 => 'Cleaned hair', 229 => 'Sundry',
    ];

    /**
     * Hindernisse mit Foto aus dem Kartenfeld „ai_obstacle“ (0.64.0): [x, y, Typ, Wahrscheinlichkeit, id, Dateiname,
     * Schlüssel, …, 11 Bildstatus (2 = Bild da), …, 18 ignoriert]. Zeit = erste 10 Ziffern der id (Unix-Sekunden, live Barny).
     * Rückgabe neueste zuerst: [['id','typ','art','zeit','datei','schluessel'], …].
     */
    public static function hindernisseAus(array $json): array
    {
        $aus = [];
        foreach ((array)($json['ai_obstacle'] ?? []) as $h) {
            $h = array_values((array)$h);
            if (count($h) < 7 || strlen((string)$h[5]) <= 1 || (count($h) >= 13 && (int)$h[11] !== 2)
                || (count($h) >= 19 && (int)$h[18] === 4)) {
                continue;   // ohne Foto oder in der App ausgeblendet (ObstacleIgnoreStatus 4)
            }
            $id = (string)$h[4];
            $sek = (int)substr((string)preg_replace('/\D/', '', $id), 0, 10);
            $typ = (int)$h[2];
            $aus[] = ['id' => $id, 'typ' => $typ, 'art' => self::HINDERNIS_ARTEN[$typ] ?? 'Obstacle',
                'zeit' => ($sek > 1500000000 && $sek < 4100000000) ? $sek : 0,
                'datei' => (string)$h[5], 'schluessel' => (string)$h[6]];
        }
        usort($aus, fn ($a, $b) => [$b['zeit'], $b['id']] <=> [$a['zeit'], $a['id']]);
        return $aus;
    }

    /**
     * Fotos zu Hindernissen holen (0.64.0). Weg A: Datei vom Roboter über die Cloud-Brücke, Schlüssel per Aktion 14.1
     * (höchstens einmal je Aufruf, gemerkter Schlüssel zuerst); Weg B: Cloud-Speicher (getOss1dDownloadUrl, AES-128-ECB).
     * Rückgabe ['fotos' => [id => JPEG base64], 'schluessel' => Ressourcen-Schlüssel, 'fehler' => [id => Text]].
     */
    public function hindernisFotos(array $buendel, array $geraet, array $liste, string $schluessel = ''): array
    {
        $did = (string)$geraet['id'];
        $fotos = [];
        $fehler = [];
        $neuGeholt = false;
        foreach (array_slice($liste, 0, 5) as $h) {
            $id = (string)($h['id'] ?? '');
            $datei = (string)($h['datei'] ?? '');
            if ($id === '' || $datei === '') {
                continue;
            }
            $bild = null;
            try {
                $bin = $this->geraeteDatei($buendel, $did, $datei, 'obstacle');
                if ($bin !== '') {
                    if ($schluessel !== '') {
                        $bild = self::nurBild(self::geraeteFoto($bin, $schluessel));
                    }
                    if ($bild === null && !$neuGeholt) {
                        $neuGeholt = true;
                        $schluessel = $this->ressourcenSchluessel($buendel, $did);
                        $bild = $schluessel !== '' ? self::nurBild(self::geraeteFoto($bin, $schluessel)) : null;
                    }
                }
            } catch (Throwable $e) {
                $fehler[$id] = $e->getMessage();
            }
            if ($bild === null && (string)($h['schluessel'] ?? '') !== '') {
                try {
                    $url = $this->api($buendel, '/dreame-user-iot/iotfile/getOss1dDownloadUrl', [
                        'did' => $did, 'uid' => (string)($buendel['uid'] ?? ''), 'model' => (string)($geraet['modell'] ?? ''),
                        'filename' => substr($datei . '-' . $id, 1), 'region' => (string)($buendel['region'] ?? 'eu'),
                    ])['data'] ?? '';
                    if (is_string($url) && $url !== '') {
                        [$status, $bin] = $this->http('GET', $url, ['Accept: */*'], null);
                        if ($status === 200 && $bin !== '') {
                            $bild = self::nurBild(self::hindernisFoto($bin, (string)$h['schluessel']));
                        }
                    }
                } catch (Throwable $e) {
                    $fehler[$id] = trim(($fehler[$id] ?? '') . ' / ' . $e->getMessage(), ' /');
                }
            }
            if ($bild !== null) {
                $fotos[$id] = base64_encode($bild);
                unset($fehler[$id]);
            } elseif (!isset($fehler[$id])) {
                $fehler[$id] = 'kein Bild';
            }
        }
        $this->dbg('Hindernisfotos', count($fotos) . ' Foto(s)' . ($fehler !== [] ? ', ohne: ' . json_encode($fehler, JSON_UNESCAPED_UNICODE) : '') . ($neuGeholt ? ', Schlüssel neu geholt' : ''));
        return ['fotos' => $fotos, 'schluessel' => $schluessel, 'fehler' => $fehler];
    }

    /** Nur echte JPEG-/PNG-Daten durchlassen (ein falscher Schlüssel ergibt sonst Datenmüll). */
    public static function nurBild(?string $klar): ?string
    {
        if ($klar === null || (strncmp($klar, "\xFF\xD8", 2) !== 0 && strncmp($klar, "\x89PNG", 4) !== 0)) {
            return null;
        }
        return $klar;
    }

    // =================================================================
    // Mäh-Zonen (ioBroker main.js getMowerMap, docs/mower-protocol.md)
    // =================================================================

    /**
     * Zonen aus den Gerätedaten der Cloud: getDeviceData liefert die Karte
     * in Stücken (MAP.0, MAP.1 …, Gesamtlänge in MAP.info). Zusammengesetzt
     * ist das eine JSON-Liste von Karten-Slots (Eintrag als Objekt oder als
     * JSON-Text) mit mowingAreas.value = [[id, {name, …}], …].
     * Mehrere Karten: der erste Slot zählt (ioBroker kennt keinen Zeiger auf
     * die aktive Karte; der Zonen-Start nimmt nur IDs). Rückgabe [id => Name].
     */
    private function maehKarte(array $buendel, string $did, bool $mitWeg = false): array
    {
        $daten = $this->api($buendel, '/dreame-user-iot/iotuserdata/getDeviceData', ['did' => $did])['data'] ?? null;
        if (!is_array($daten)) {
            $this->dbg('Karte', 'Keine Gerätedaten (getDeviceData leer).');
            return ['raeume' => []];
        }
        $text = self::stueckeZusammensetzen($daten, 'MAP');
        $slots = json_decode($text, true);
        if (!is_array($slots) || $slots === []) {
            $this->dbg('Karte', 'Keine Mäh-Karte in den Gerätedaten (Schlüssel: ' . implode(', ', array_keys($daten)) . ').');
            return ['raeume' => []];
        }
        if (count($slots) > 1) {
            $this->dbg('Karte', count($slots) . ' Karten gespeichert — Zonen aus der ersten.');
        }
        $slot = reset($slots);
        if (is_string($slot)) {
            $slot = json_decode($slot, true);
        }
        $zonen = [];
        foreach ((array)($slot['mowingAreas']['value'] ?? []) as $eintrag) {
            if (!is_array($eintrag) || !isset($eintrag[0]) || !is_numeric($eintrag[0]) || (int)$eintrag[0] <= 0) {
                continue;
            }
            $id = (int)$eintrag[0];
            $name = trim((string)($eintrag[1]['name'] ?? ''));
            $zonen[$id] = $name !== '' ? $name : RoboHubText::t('Zone %s', $id);
        }
        ksort($zonen);
        $weg = [];
        if ($mitWeg) {
            $pfad = json_decode(self::stueckeZusammensetzen($daten, 'M_PATH'), true);
            $weg = is_array($pfad) ? RoboHubKartenbild::maeherWeg($pfad) : [];
            $this->dbg('Live-Karte', 'Mähweg: ' . count($weg) . ' Stücke.');
        }
        return ['raeume' => $zonen] + RoboHubKartenbild::maeher(is_array($slot) ? $slot : [], $zonen, $weg);
    }

    /** Setzt PREFIX.0, PREFIX.1 … zusammen, gekürzt auf PREFIX.info Zeichen (ioBroker reassembleChunks). */
    private static function stueckeZusammensetzen(array $daten, string $prefix): string
    {
        $gesamt = (int)($daten[$prefix . '.info'] ?? 0);
        if ($gesamt <= 0) {
            return '';
        }
        $text = '';
        for ($i = 0; isset($daten[$prefix . '.' . $i]); $i++) {
            $text .= (string)$daten[$prefix . '.' . $i];
            if (strlen($text) >= $gesamt) {
                break;
            }
        }
        return substr($text, 0, $gesamt);
    }

    // =================================================================
    // Kamera (Vorstufe): Kanal + Anmeldung beim Videodienst
    // =================================================================

    // Aliyun LinkVisual: öffentliche Kennung der Hersteller-App (kein Nutzer-Geheimnis). Ablauf nach
    // felixsteghofer/dreame-live-camera aliyun.py (MIT, Port von @apocaliss92/nodedreame, MIT).
    private const VIDEO_APP_KEY = '33974273';
    private const VIDEO_APP_SECRET = '65a62f03ae5eda97af962fecc2e3efa6';
    private const VIDEO_REGION = ['eu' => 'eu-central-1', 'de' => 'eu-central-1', 'ru' => 'eu-central-1', 'cn' => 'cn-shanghai', 'tw' => 'cn-shanghai', 'us' => 'us-west-1', 'sg' => 'ap-southeast-1', 'in' => 'ap-southeast-1'];

    /**
     * Prüft Schritt für Schritt, ob der Weg zum Kamerabild offen ist — ohne die Kamera einzuschalten:
     * 1. Kamera-Kanal (iotId im Feld „property" der Geräteliste, Tasshack protocol.py _stream_key),
     * 2. Freigabe-Code der Dreame-Cloud (getAuthCodeV3), 3. Anmeldung bei Aliyun (OA-Sitzung, iotToken).
     * Keine Schlüssel/Token in der Antwort, nur ob es sie gibt.
     */
    public function kameraPruefen(array $buendel, array $geraet): array
    {
        $did = (string)$geraet['id'];
        $erg = ['modell' => (string)($geraet['modell'] ?? ''), 'region' => (string)($buendel['region'] ?? '')];
        // 0.63.1: Hindernisfotos über die Dreame-Cloud (ohne Videodienst) — nur lesen.
        try {
            $erg += $this->hindernisPruefen($buendel, $geraet);
        } catch (Throwable $e) {
            $erg['0_hindernisse'] = 'Fehler: ' . $e->getMessage();
        }
        try {
            // Wie Tasshack get_device_info: Einzelabfrage device/info, Feld property → iotId. Die Geräteliste (listV2) trägt in
            // property bei Barny II nur lwt/mac (live 05.12.2026) — sie bleibt nur Rückfall.
            $info = $this->api($buendel, '/dreame-user-iot/iotuserbind/device/info', ['did' => $did])['data'] ?? null;
            $quellen = ['info' => is_array($info) ? ($info['property'] ?? null) : null];
            foreach ($this->geraeteRoh($buendel) as $r) {
                if ((string)($r['did'] ?? '') === $did) {
                    $quellen['liste'] = $r['property'] ?? null;
                }
            }
            $iot = '';
            foreach ($quellen as $name => $roh) {
                $prop = is_string($roh) && $roh !== '' ? json_decode($roh, true) : $roh;
                $erg['1_felder_' . $name] = is_array($prop) ? array_keys($prop) : gettype($roh);
                if ($iot === '' && is_array($prop) && (string)($prop['iotId'] ?? '') !== '') {
                    $iot = (string)$prop['iotId'];
                    $erg['1_quelle'] = $name;
                }
            }
            $erg['1_info_felder'] = is_array($info) ? array_keys($info) : gettype($info);
            // Hinweise auf den Videoweg (live 0.62.1: Barny II ohne iotId, also nicht Aliyun/LinkVisual). Nur Felder mit
            // Video-/Kamera-/P2P-Bezug samt Wert (gekürzt), alles nach Schlüssel/Token/Geheimnis klingende maskiert.
            $erg['1_video'] = is_array($info) ? self::videoHinweise($info) : [];
            // Kamera-Dienst 10001 lesen (Tasshack: 1 Stream-Status, 7 Fehler, 11 Anbieter, 99 Eigenschaften, 1104 Zugriff,
            // 1100 Code). Barny II meldet deviceInfo.videoDynamicVendor = true (live 0.62.2) → Anbieter steht vermutlich in 11.
            // Nur get_properties, nichts wird geschaltet; 1100 (Code/PIN-Bezug) nur als Länge.
            try {
                $werte = $this->leseProperties($buendel, $did, [[10001, 1], [10001, 7], [10001, 11], [10001, 99], [10001, 1100], [10001, 1104]]);
                $kam = [];
                foreach ($werte as $k => $v) {
                    $text = is_scalar($v) ? (is_bool($v) ? ($v ? 'true' : 'false') : (string)$v) : (string)json_encode($v, JSON_UNESCAPED_SLASHES);
                    $kam[$k] = $k === '10001.1100' ? ($text === '' ? '' : '*** (' . strlen($text) . ' Zeichen)') : mb_substr($text, 0, 300);
                }
                $erg['1_dienst_10001'] = $kam ?: 'keine Antwort';
            } catch (Throwable $e) {
                $erg['1_dienst_10001'] = 'Fehler: ' . $e->getMessage();
            }
            $erg['1_kanal'] = $iot !== '' ? 'ja (' . substr($iot, 0, 4) . '…, ' . strlen($iot) . ' Zeichen)' : 'nein';
        } catch (Throwable $e) {
            $erg['1_kanal'] = 'Fehler: ' . $e->getMessage();
            return $erg;
        }
        try {
            $code = $this->api($buendel, '/dreame-smarthome/aliIot/getAuthCodeV3', ['os' => 'android'])['data'] ?? null;
            $erg['2_freigabe'] = is_string($code) && $code !== '' ? 'ja' : 'leer (' . gettype($code) . ')';
        } catch (Throwable $e) {
            $erg['2_freigabe'] = 'Fehler: ' . $e->getMessage();
            return $erg;
        }
        if (!is_string($code) || $code === '') {
            return $erg;
        }
        $region = self::VIDEO_REGION[strtolower((string)($buendel['region'] ?? 'eu'))] ?? 'eu-central-1';
        $erg['3_videoregion'] = $region;
        try {
            $risk = ['createIfNotExist' => 'true', 'sdkVersion' => '3.4.0.27', 'openaccountVersion' => '3.4.0.27', 'platformName' => 'iOS', 'netType' => 'wifi', 'brand' => 'Apple',
                'USE_H5_NC' => 'true', 'deviceId' => self::uuid4(), 'locale' => 'en-US', 'platformVersion' => '26.5.2', 'platform' => 'iPhone', 'appKey' => self::VIDEO_APP_KEY,
                'USE_OA_PWD_ENCRYPT' => 'true', 'model' => 'iPhone16,2', 'utdid' => substr(bin2hex(random_bytes(16)), 0, 20), 'appVersion' => '1895'];
            $wert = json_encode(['riskControlInfo' => $risk, 'oauthPlateform' => 23, 'oauthAppKey' => self::VIDEO_APP_KEY, 'authCode' => $code], JSON_UNESCAPED_SLASHES);
            $oa = $this->videoPost('living-account.' . $region . '.aliyuncs.com', '/api/prd/loginbyoauth.json', null, ['loginByOauthRequest' => $wert]);
            $sid = $oa['data']['data']['loginSuccessResult']['sid'] ?? null;
            $erg['3_aliyun_login'] = is_string($sid) && $sid !== '' ? 'ja' : 'nein (' . (string)($oa['data']['message'] ?? $oa['message'] ?? json_encode(array_keys($oa))) . ')';
            if (!is_string($sid) || $sid === '') {
                return $erg;
            }
            $s = $this->videoPost($region . '.api-iot.aliyuncs.com', '/account/createSessionByAuthCode', ['id' => strtoupper(self::uuid4()),
                'params' => ['request' => ['appKey' => self::VIDEO_APP_KEY, 'authCode' => $sid, 'accountType' => 'OA_SESSION']],
                'request' => ['apiVer' => '1.0.4', 'language' => 'en-US', 'appKey' => self::VIDEO_APP_KEY], 'version' => '1.0.0'], null);
            $erg['3_iot_sitzung'] = isset($s['data']['iotToken']) ? 'ja' : 'nein (Code ' . json_encode($s['code'] ?? null) . ', ' . (string)($s['message'] ?? '') . ')';
        } catch (Throwable $e) {
            $erg['3_fehler'] = $e->getMessage();
        }
        return $erg;
    }

    /**
     * Lese-Test Hindernisfotos (Tasshack map.py get_obstacle_image, Weg ohne local_storage; MIT):
     * Kartenfeld „ai_obstacle“ [x, y, Typ, Wahrscheinlichkeit, id, Dateiname, Schlüssel, …, 11 Bildstatus (2 = Bild da)].
     * Foto: iotfile/getOss1dDownloadUrl mit filename = (Dateiname-id) ohne erstes Zeichen → Datei → AES-128-ECB,
     * Schlüssel = md5(Schlüssel) als Bytes, PKCS7. Nichts wird geschaltet; Schlüssel nur als Länge ausgegeben.
     */
    private function hindernisPruefen(array $buendel, array $geraet): array
    {
        $did = (string)$geraet['id'];
        $modell = (string)($geraet['modell'] ?? '');
        $erg = [];
        $quellen = [];
        // Gespeicherte Karte (wie karte()).
        $p = $this->leseProperties($buendel, $did, [[6, 8]]);
        $objekt = json_decode((string)($p['6.8'] ?? ''), true);
        $datei = is_array($objekt) ? (string)($objekt['object_name'] ?? '') : '';
        if ($datei !== '') {
            $url = $this->api($buendel, '/dreame-user-iot/iotfile/getDownloadUrl', [
                'did' => $did, 'model' => $modell, 'filename' => $datei, 'region' => (string)($buendel['region'] ?? 'eu'),
            ])['data'] ?? '';
            if (is_string($url) && $url !== '') {
                [$status, $text] = $this->http('GET', $url, ['Accept: */*'], null);
                $inhalt = json_decode($text, true);
                if ($status === 200 && is_array($inhalt)) {
                    $erste = self::aktuelleKarte((array)($inhalt['mapstr'] ?? []), $inhalt['curr_id'] ?? null, $modell);
                    $roh = is_array($erste) ? self::dekodiereKarteRoh((string)($erste['map'] ?? $erste['thb'] ?? ''), $modell) : null;
                    $quellen['karte'] = $roh['json'] ?? null;
                }
            }
        }
        // Aktueller Rahmen (dieselbe Anforderung wie die Live-Karte).
        try {
            $quellen['live'] = $this->liveRahmen($buendel, $geraet)['json'] ?? null;
        } catch (Throwable $e) {
            $erg['0_live'] = 'Fehler: ' . $e->getMessage();
        }
        $kandidaten = [];
        foreach ($quellen as $name => $json) {
            if (!is_array($json)) {
                $erg['0_hindernisse_' . $name] = 'keine Karte';
                continue;
            }
            $liste = (array)($json['ai_obstacle'] ?? []);
            $zeilen = [];
            foreach ($liste as $h) {
                $h = array_values((array)$h);
                $zeilen[] = self::hindernisZeile($h);
                if (count($h) >= 7 && strlen((string)$h[5]) > 1 && strlen((string)$h[6]) > 1
                    && (count($h) < 13 || (int)$h[11] === 2)) {
                    $kandidaten[] = $h;
                }
            }
            $erg['0_hindernisse_' . $name] = array_key_exists('ai_obstacle', $json)
                ? ['anzahl' => count($liste), 'eintraege' => array_slice($zeilen, 0, 10)]
                : 'Feld ai_obstacle fehlt (Felder: ' . implode(',', array_slice(array_keys($json), 0, 40)) . ')';
        }
        if ($kandidaten === []) {
            $erg['0_foto'] = 'kein Hindernis mit Foto';
            return $erg;
        }
        $h = $kandidaten[0];
        $erg['0_datei_muster'] = preg_replace('/[0-9]/', '9', (string)$h[5]);
        // Weg A (Tasshack: Fähigkeit local_storage, r9547a hat sie): Datei liegt auf dem Roboter, Abruf über die
        // Cloud-Brücke; Schlüssel per Aktion 14.1 (RSA-Austausch, ändert nichts am Roboter).
        try {
            $bin = $this->geraeteDatei($buendel, $did, (string)$h[5], 'obstacle');
            $erg['0_foto_geraet'] = strlen($bin) . ' Byte, Anfang ' . bin2hex(substr($bin, 0, 8));
            if ($bin !== '') {
                $schluessel = $this->ressourcenSchluessel($buendel, $did);
                $erg['0_schluessel'] = $schluessel === '' ? 'keiner' : 'ja (' . strlen($schluessel) . ' Zeichen)';
                if ($schluessel !== '') {
                    $erg['0_foto'] = self::fotoBeschreiben(self::geraeteFoto($bin, $schluessel), $bin);
                    return $erg;
                }
            }
        } catch (Throwable $e) {
            $erg['0_foto_geraet'] = 'Fehler: ' . $e->getMessage();
        }
        // Weg B (ohne local_storage): Cloud-Speicher.
        $name = (string)$h[5] . ((string)$h[4] !== '' ? '-' . (string)$h[4] : '');
        $url = $this->api($buendel, '/dreame-user-iot/iotfile/getOss1dDownloadUrl', [
            'did' => $did, 'uid' => (string)($buendel['uid'] ?? ''), 'model' => $modell,
            'filename' => substr($name, 1), 'region' => (string)($buendel['region'] ?? 'eu'),
        ])['data'] ?? '';
        if (!is_string($url) || $url === '') {
            $erg['0_foto'] = 'keine Download-Adresse (' . gettype($url) . ')';
            return $erg;
        }
        [$status, $bin] = $this->http('GET', $url, ['Accept: */*'], null);
        if ($status !== 200 || $bin === '') {
            $erg['0_foto'] = 'Cloud-Speicher: Datei nicht ladbar (HTTP ' . $status . ')';
            return $erg;
        }
        $erg['0_foto'] = self::fotoBeschreiben(self::hindernisFoto($bin, (string)$h[6]), $bin);
        return $erg;
    }

    /**
     * Datei vom Roboter über die Cloud-Brücke (Tasshack protocol.py get_device_file): signierter Rumpf
     * {did, uid, fileinfo, sign, timestamp}, sign = md5(signierText + ms + rlc-Schlüssel der Marke). Antwort = Rohdatei.
     */
    private function geraeteDatei(array $buendel, string $did, string $datei, string $art): string
    {
        $region = (string)($buendel['region'] ?? 'eu');
        $ms = (int)round(microtime(true) * 1000);
        $rumpf = self::signiert(['did' => $did, 'uid' => (string)($buendel['uid'] ?? ''),
            'fileinfo' => json_encode(['filename' => $datei, 'type' => $art], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)],
            $ms, self::MARKEN[$this->marke]['rlc']);
        $headers = $this->basisHeader($region, (string)($buendel['country'] ?? 'DE'));
        $headers[] = 'Content-Type: application/json';
        $headers[] = 'Dreame-Auth: bearer ' . (string)($buendel['access_token'] ?? '');
        [$status, $text] = $this->http('POST', $this->basisUrl($region) . '/file-bridge/user/getDeiviceFile', $headers,
            (string)json_encode($rumpf, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        if ($status !== 200) {
            throw new RoboHubFehler('Cloud-Brücke HTTP ' . $status . ': ' . mb_substr((string)$text, 0, 200));
        }
        $json = json_decode((string)$text, true);
        if (is_array($json) && isset($json['code'])) {
            throw new RoboHubFehler('Cloud-Brücke meldet ' . mb_substr((string)$text, 0, 200));
        }
        return (string)$text;
    }

    /** Signierter Rumpf wie Tasshack _signed/_spliced (nur flache Werte; Texte oben ohne JSON-Anführung). */
    public static function signiert(array $werte, int $ms, string $cid): array
    {
        ksort($werte, SORT_STRING);
        $teile = [];
        foreach ($werte as $k => $v) {
            $teile[] = $k . '=' . (is_bool($v) ? ($v ? 'true' : 'false') : ($v === null ? 'null' : (string)$v));
        }
        $werte['sign'] = md5(implode('&', $teile) . $ms . $cid);
        $werte['timestamp'] = $ms;
        return $werte;
    }

    /** AES-Schlüssel für Geräte-Ressourcen (Tasshack map.py get_aes_key): Aktion 14.1, piid 5 = öffentlicher RSA-Schlüssel. */
    private function ressourcenSchluessel(array $buendel, string $did): string
    {
        $rsa = self::rsaSchluessel();
        $pem = (string)(openssl_pkey_get_details($rsa)['key'] ?? '');
        $der = preg_replace('/-----[^-]+-----|\s+/', '', $pem);
        $erg = $this->aktion($buendel, $did, 14, 1, [['piid' => 5, 'value' => $der]]);
        $wert = (string)($erg['out'][0]['value'] ?? '');
        if ($wert === '') {
            return '';
        }
        return self::schluesselEntpacken($wert, $rsa);
    }

    /**
     * RSA-1024-Schlüsselpaar. Symcons OpenSSL (Linux, live Privat 05.12.2026) findet keine openssl.cnf → openssl_pkey_new
     * scheitert; dann einmal mit einer leeren Konfigurationsdatei im Temp-Ordner (sofort wieder gelöscht).
     */
    private static function rsaSchluessel()
    {
        $art = ['private_key_bits' => 1024, 'private_key_type' => OPENSSL_KEYTYPE_RSA];
        $rsa = @openssl_pkey_new($art);
        if ($rsa === false) {
            $cnf = sys_get_temp_dir() . '/robohub-openssl-' . bin2hex(random_bytes(4)) . '.cnf';
            if (@file_put_contents($cnf, "# RoboHub\n") !== false) {
                $rsa = @openssl_pkey_new($art + ['config' => $cnf]);
                @unlink($cnf);
            }
        }
        while (openssl_error_string() !== false) {
        }
        if ($rsa === false) {
            throw new RoboHubFehler('RSA-Schlüssel nicht erzeugbar');
        }
        return $rsa;
    }

    /** Antwort von 14.1 → Schlüsseltext (URL-sicheres Base64 → RSA-OAEP-SHA1). */
    public static function schluesselEntpacken(string $wert, $rsa): string
    {
        $bin = base64_decode(strtr($wert, '-_', '+/') . str_repeat('=', (4 - strlen($wert) % 4) % 4), true);
        if ($bin === false || !openssl_private_decrypt($bin, $klar, $rsa, OPENSSL_PKCS1_OAEP_PADDING)) {
            return '';
        }
        return (string)$klar;
    }

    /** Geräte-Foto entschlüsseln (Tasshack: AES-CBC, Schlüssel = md5-Hex des Schlüsseltexts, IV resources_aes_iv). */
    public static function geraeteFoto(string $bin, string $schluessel): ?string
    {
        $klar = openssl_decrypt($bin, 'aes-256-cbc', md5($schluessel), OPENSSL_RAW_DATA, (string)base64_decode('YWViZjhjNTJlMjZhNDc2Nw=='));
        return $klar === false || $klar === '' ? null : $klar;
    }

    /** Ein ai_obstacle-Eintrag lesbar, Schlüssel nur als Länge. */
    public static function hindernisZeile(array $h): string
    {
        $teile = ['Typ ' . ($h[2] ?? '?'), 'p ' . ($h[3] ?? '?'), 'id ' . ($h[4] ?? '')];
        $teile[] = 'Datei ' . (isset($h[5]) && (string)$h[5] !== '' ? strlen((string)$h[5]) . ' Zeichen' : '–');
        $teile[] = 'Schlüssel ' . (isset($h[6]) && (string)$h[6] !== '' ? strlen((string)$h[6]) . ' Zeichen' : '–');
        if (count($h) >= 13) {
            $teile[] = 'Bild ' . $h[11];
        }
        $teile[] = count($h) . ' Felder';
        return implode(', ', $teile);
    }

    /** Hindernisfoto entschlüsseln (AES-128-ECB, Schlüssel md5(Schlüssel) als Bytes, PKCS7) oder null. */
    public static function hindernisFoto(string $bin, string $schluessel): ?string
    {
        $klar = openssl_decrypt($bin, 'aes-128-ecb', (string)hex2bin(md5($schluessel)), OPENSSL_RAW_DATA);
        return $klar === false || $klar === '' ? null : $klar;
    }

    private static function fotoBeschreiben(?string $klar, string $bin): string
    {
        if ($klar === null) {
            return 'Entschlüsselung gescheitert (' . strlen($bin) . ' Byte, Anfang ' . bin2hex(substr($bin, 0, 8)) . ')';
        }
        $groesse = @getimagesizefromstring($klar);
        if (is_array($groesse)) {
            return 'ja: ' . $groesse['mime'] . ' ' . $groesse[0] . '×' . $groesse[1] . ', ' . strlen($klar) . ' Byte';
        }
        return 'entschlüsselt, aber kein Bild (' . strlen($klar) . ' Byte, Anfang ' . bin2hex(substr($klar, 0, 8)) . ')';
    }

    /** Kopfzeilen + Rumpf für videoPost;Nonce/Zeit von außen, damit der Prüfstand gegen die Vorlage rechnen kann. */
    public static function videoKopf(string $pfad, ?array $json, ?array $form, string $nonce, string $zeit, string $datum): array
    {
        $istJson = $json !== null;
        $typ = $istJson ? 'application/json; charset=UTF-8' : 'application/x-www-form-urlencoded; charset=UTF-8';
        $body = $istJson ? (string)json_encode($json, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : http_build_query((array)$form, '', '&', PHP_QUERY_RFC1738);
        $md5 = $istJson ? base64_encode(md5($body, true)) : '';
        $h = ['X-Ca-Key' => self::VIDEO_APP_KEY, 'X-Ca-Nonce' => $nonce, 'X-Ca-Timestamp' => $zeit, 'X-Ca-Version' => '1'];
        if ($istJson) {
            $h['X-Ca-Stage'] = 'RELEASE';
        }
        $namen = array_keys($h);
        usort($namen, function (string $a, string $b): int { return strcmp(strtolower($a), strtolower($b)); });
        $ressource = $pfad;
        if ($form) {
            $k = array_keys($form);
            sort($k);
            $ressource .= '?' . implode('&', array_map(function ($n) use ($form): string { return $n . '=' . $form[$n]; }, $k));
        }
        $signiert = "POST\napplication/json; charset=UTF-8\n" . $md5 . "\n" . $typ . "\n" . $datum . "\n";
        foreach ($namen as $n) {
            $signiert .= $n . ':' . $h[$n] . "\n";
        }
        $signiert .= $ressource;
        $kopf = [];
        foreach ($h as $n => $v) {
            $kopf[] = $n . ': ' . $v;
        }
        $kopf[] = 'Content-Type: ' . $typ;
        $kopf[] = 'Accept: application/json; charset=UTF-8';
        $kopf[] = 'Date: ' . $datum;
        $kopf[] = 'X-Ca-Signature: ' . base64_encode(hash_hmac('sha1', $signiert, self::VIDEO_APP_SECRET, true));
        $kopf[] = 'X-Ca-Signature-Method: HmacSHA1';
        $kopf[] = 'X-Ca-Signature-Headers: ' . implode(',', $namen);
        if ($md5 !== '') {
            $kopf[] = 'Content-MD5: ' . $md5;
        }
        return [$kopf, $body];
    }

    /** Signierter POST an Aliyun (API-Gateway, HmacSHA1 wie aliyun.py signed()). */
    /** Felder mit Video-Bezug aus den Gerätedetails (rekursiv), Werte gekürzt, Geheimnisse maskiert. */
    private static function videoHinweise(array $daten, string $pfad = '', bool $erbt = false): array
    {
        $aus = [];
        foreach ($daten as $k => $v) {
            $name = $pfad === '' ? (string)$k : $pfad . '.' . $k;
            if (is_string($v) && ($v[0] ?? '') === '{') {
                $j = json_decode($v, true);
                $v = is_array($j) ? $j : $v;
            }
            $passt = $erbt || (bool)preg_match('/video|camera|cam|stream|p2p|tencent|ali|iot|monitor|feature|permit/i', (string)$k);
            if (is_array($v)) {
                $aus += self::videoHinweise($v, $name, $passt);
                continue;
            }
            if (!$passt) {
                continue;
            }
            $text = is_bool($v) ? ($v ? 'true' : 'false') : (string)$v;
            if (preg_match('/key|token|secret|psk|password|pwd|sign/i', (string)$k)) {
                $text = $text === '' ? '' : '*** (' . strlen($text) . ' Zeichen)';
            }
            $aus[$name] = mb_substr($text, 0, 300);
        }
        return $aus;
    }

    private function videoPost(string $host, string $pfad, ?array $json, ?array $form): array
    {
        [$kopf, $body] = self::videoKopf($pfad, $json, $form, strtoupper(self::uuid4()), (string)(int)round(microtime(true) * 1000), gmdate('D, d M Y H:i:s') . ' GMT');
        [$status, $text] = $this->http('POST', 'https://' . $host . $pfad, $kopf, $body);
        if ($status !== 200) {
            throw new RoboHubFehler(RoboHubText::t('Video service responds with HTTP %s.', $status));
        }
        $j = json_decode((string)$text, true);
        if (!is_array($j)) {
            throw new RoboHubFehler(RoboHubText::t('Incomprehensible response from the video service.'));
        }
        return $j;
    }

    private static function uuid4(): string
    {
        $b = random_bytes(16);
        $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
        $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
    }

    /** POST mit JSON an die Cloud-API, prüft code == 0. */
    private function api(array $buendel, string $pfad, array $daten): array
    {
        $region = (string)($buendel['region'] ?? 'eu');
        $headers = $this->basisHeader($region, (string)($buendel['country'] ?? 'DE'));
        $headers[] = 'Content-Type: application/json';
        $headers[] = 'Dreame-Auth: bearer ' . (string)($buendel['access_token'] ?? '');
        [$status, $text] = $this->http('POST', $this->basisUrl($region) . $pfad, $headers, (string)json_encode($daten));

        if ($status === 401) {
            $f = new RoboHubFehler(RoboHubText::t('Access token expired or invalid — please sign in again.'));
            $f->anmeldungNoetig = true;
            throw $f;
        }
        if ($status === 429 || $status >= 500 || $status === 0) {
            $f = new RoboHubFehler($status === 0 ? RoboHubText::t('Vendor cloud not reachable (%s).', $text) : RoboHubText::t('Vendor cloud responds with HTTP %s.', $status));
            $f->warteSekunden = $status === 429 ? 600 : 120;
            throw $f;
        }
        $json = json_decode($text, true);
        if (!is_array($json)) {
            throw new RoboHubFehler(RoboHubText::t('Incomprehensible response from the vendor cloud (HTTP %s).', $status));
        }
        if ((int)($json['code'] ?? -1) !== 0) {
            $code = (int)($json['code'] ?? -1);
            if (in_array($code, [-8, 80001], true)) {
                throw RoboHubFehler::offline(RoboHubText::t('Robot does not respond (offline or sleeping).'));
            }
            throw new RoboHubFehler(RoboHubText::t('Vendor cloud reports error %s%s.', $code, ((string)($json['msg'] ?? '') !== '' ? ': ' . $json['msg'] : '')));
        }
        return $json;
    }

    /** Befehl an ein Gerät; Rückgabe data.result. */
    private function sendCommand(array $buendel, string $did, string $methode, array $params)
    {
        $id = random_int(1000, 9999);
        $prefix = self::MARKEN[$this->marke]['prefix'];
        $antwort = $this->api($buendel, '/dreame-iot-com-' . $prefix . '/device/sendCommand', [
            'did'  => $did,
            'id'   => $id,
            'data' => ['did' => $did, 'id' => $id, 'method' => $methode, 'params' => $params],
        ]);
        $this->dbg('sendCommand ' . $methode, (string)json_encode(['params' => $params, 'antwort' => $antwort['data'] ?? null], JSON_UNESCAPED_UNICODE));
        return $antwort['data']['result'] ?? [];
    }

    private function pruefeRegion(string $region): string
    {
        return preg_match('/^[a-z]{2}$/', $region) ? $region : 'eu';
    }

    private function dbg(string $thema, string $text): void
    {
        if (is_callable($this->debug)) {
            ($this->debug)($thema, $text);
        }
    }

    /**
     * Ein HTTP-Aufruf; Rückgabe [Statuscode, Text] — Status 0 bei
     * Verbindungsfehler (Text = Fehlermeldung). Eigene Methode, damit der
     * Prüfstand sie ersetzen kann. curl statt Sys_GetURLContentEx, weil
     * diese kein POST kann (SUITE.md Stolperstein 11).
     */
    protected function http(string $methode, string $url, array $headers, ?string $body): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST  => $methode,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_CONNECTTIMEOUT => 8,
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
}
