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

class RoboHubDreame extends RoboHubTreiberBasis
{
    use RoboHubDreameEinstellungen, RoboHubDreameKarte, RoboHubDreameKamera;

    protected const HTTP_ZEIT = 15;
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
        // Feuchtigkeit 28.1 ist ein eigener Block. Fehlt sie bei einem Abruf (Aussetzer oder Blocksperre), sähe das Gerät wie ein
        // altes Modell aus und bekäme die wirkungslose „Wassermenge“ geschrieben (Forum AKL 144636/261, P50 Ultra: um 03:40
        // „Wassermenge“ gesetzt). Darum den letzten bekannten Wert aus dem Stand übernehmen.
        $vorher = (array)($geraet['stand'] ?? []);
        if (!isset($p['28.1']) && isset($vorher['28.1']) && $klasse === RoboHubModell::KLASSE_SAUGER) {
            $p['28.1'] = $vorher['28.1'];
        }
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

    /** Dreame/MOVA-Kette beginnt am 31.12.1969 — Symcon ab 9.1 lehnt sie ab (BadDerTime, unter 10.0 BadEncoding). */
    public function zertifikatVor1970(): bool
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
        // Feuchtigkeit beim Wischen (Tasshack WETNESS_LEVEL 28.1, number.py: 1–32 bei Dreame/MOVA; 1–15 nur bei xiaomi.vacuum,
        // die RoboHub nicht über die Dreame-Cloud führt). App-Stufen „leicht trocken / feucht / nass“ = Tasshacks
        // _water_volume_to_wetness 5 / 16 / 27. Forum AKL 144636/254 (P50 Ultra: App 24), Barny r9547a liefert 16.
        if (isset($p['28.1']) && is_numeric($p['28.1'])) {
            $feucht = (int)$p['28.1'];
            $w['Feuchtigkeit'] = $feucht;
            $optionen['Feuchtigkeit'] = self::feuchtigkeitsStufen($feucht);
        }
        if (isset($p['4.23'])) {
            $w['Reinigungsmodus'] = $this->reinigungsmodusLesen((int)$p['4.23'], $p);
            // Englisch lassen: übersetzt wird bei der Anzeige (sonst zweimal — erst hier, dann der deutsche Text noch einmal).
            $optionen['Reinigungsmodus'] = [0 => 'Vacuum', 1 => 'Mop', 2 => 'Vacuum and mop', 3 => 'Vacuum first, then mop'];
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
            // Nur den aktuellen Text übersetzen (Echtzeit-Meldungen: jede Übersetzung kostet, Forum power1625 144636/75).
            $stationText = [0 => 'Ready', 1 => 'Washing', 2 => 'Drying', 3 => 'Robot returning', 4 => 'Paused', 5 => 'Filling water', 6 => 'Filling water', 7 => 'Returning to dry'][(int)$p['4.25']] ?? null;
            $w['Station'] = $stationText !== null ? RoboHubText::wert($stationText) : RoboHubText::t('State %s', (int)$p['4.25']);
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
    // Raum-Termine: Modus/Saugstufe je Raum (ioBroker decodeRoomsWord), „Alle Räume": eigene Modus-Reihenfolge.
    private const TERMIN_MODUS_RAUM = [0 => 'Vacuum', 1 => 'Mop', 2 => 'Vacuum and mop'];
    private const TERMIN_MODUS_ALLE = [1 => 'Vacuum', 2 => 'Vacuum and mop', 3 => 'Mop', 4 => 'Vacuum first, then mop'];
    private const TERMIN_SAUGSTUFE = [0 => 'Quiet', 1 => 'Standard', 2 => 'Strong', 3 => 'Turbo'];
    // Mäher-Zeitpläne (EvotecIT schedule.py / schedule_read_plan.py, MIT): über 2.50 je
    // Kartenplatz (−1 = Standard, 0, 1) erst SCHDIV<n> {"i": Platz} → {"l": Länge, "v": Version}
    // (0xFFFF = leer), dann SCHDDV<n> {"s": Versatz, "l": ≤ 100, "v": Version} → {"d": Text}.
    // Dokumentgeneration 2, sonst 3. Text = {"d": [[Plan-ID, an, Name, Base64-Termine], …]}.
    private const MAEHER_TAGE = [0 => 'Sun', 1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat'];
    private const MAEHER_PLANART = [0 => 'alle', 1 => 'zonen', 2 => 'kante', 3 => 'patrouille'];
    // Ersatzzeiten, wenn das Gerät noch kein Zeitfenster kennt (Tasshack set_dnd_tasks).
    private const DND_VON = '22:00';
    private const DND_BIS = '08:00';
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

    /** Auswahl 1–32; die drei App-Stufen mit Namen (Tasshack 5/16/27). Ein Wert außerhalb bleibt sichtbar. */
    public static function feuchtigkeitsStufen(int $aktuell): array
    {
        // Englisch gespeichert, übersetzt wird bei der Anzeige (Zahlen ohne Übersetzungsaufruf).
        $namen = [5 => '5 (slightly dry)', 16 => '16 (moist)', 27 => '27 (wet)'];
        $aus = [];
        foreach (range(1, self::FEUCHTE_MAX) as $n) {
            $aus[$n] = $namen[$n] ?? (string)$n;
        }
        if (!isset($aus[$aktuell])) {
            $aus[$aktuell] = (string)$aktuell;
        }
        return $aus;
    }

    private function setze(array $buendel, string $did, string $feld, int $wert): string
    {
        if ($feld === 'Feuchtigkeit') {
            if ($wert < 1 || $wert > self::FEUCHTE_MAX) {
                throw new RoboHubFehler(RoboHubText::t('Mop wetness must be between 1 and %s.', self::FEUCHTE_MAX));
            }
            // Tasshack set_wetness_level: set_properties 28.1 = Stufe.
            $this->setzeProperty($buendel, $did, 28, 1, $wert);
            return RoboHubText::t('Mop wetness sent.');
        }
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

    private const FEUCHTE_MAX = 32;

    // Vordefinierte Raumtypen (ioBroker lib/cleanset.js).
    private const RAUMTYPEN = [
        1 => 'Living room', 2 => 'Bedroom', 3 => 'Study', 4 => 'Kitchen', 5 => 'Dining room',
        6 => 'Bathroom', 7 => 'Balcony', 8 => 'Hallway', 9 => 'Utility room', 10 => 'Closet',
        11 => 'Meeting room', 12 => 'Office', 13 => 'Gym', 14 => 'Recreation room', 15 => 'Second bedroom',
    ];
    // Einstellungen je Raum („cleanset" im Kartentext, Tasshack map.py): je Raum-ID eine
    // Liste [Saugstufe, Wasser/Feuchte, Durchgänge, Reihenfolge, Modus, Wisch-Einstellungen, …].
    // Wasser: Tasshack liest 2–4 als Wassermenge (Wert − 1 = Niedrig/Mittel/Hoch), größere
    // Werte als Feuchte-Stufe (Geräte mit 28.1). Modus wie 4.23 — mit Mopp-Anhebung 0↔2
    // getauscht (Live-Befund Barny 12.10.2026: Leitung 2 = App „Saugen").
    private const RAUM_SAUGSTUFE = [0 => 'Quiet', 1 => 'Standard', 2 => 'Strong', 3 => 'Turbo'];
    private const RAUM_WASSER = [1 => 'Low', 2 => 'Medium', 3 => 'High'];
    private const RAUM_MODUS = [0 => 'Vacuum', 1 => 'Mop', 2 => 'Vacuum and mop', 3 => 'Vacuum first, then mop'];
    // Grenzen der änderbaren Raum-Einstellungen (App: 4 Saugstufen, 1–3 Durchgänge, 4 Modi).
    private const RAUM_GRENZEN = ['Saugstufe' => [0, 3, 0], 'Durchgaenge' => [1, 3, 2], 'Modus' => [0, 3, 4]];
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

    /** Anzeigenamen der Hindernisarten (Tasshack types.py ObstacleType, MIT). */
    public const HINDERNIS_ARTEN = [
        128 => 'Base', 129 => 'Scale', 130 => 'Thread', 131 => 'Wire', 132 => 'Toy', 133 => 'Shoes', 134 => 'Sock',
        135 => 'Feces', 136 => 'Trash can', 137 => 'Fabric', 138 => 'Power strip', 139 => 'Liquid stain', 142 => 'Obstacle',
        158 => 'Pet', 163 => 'Cleaning tools', 169 => 'Detected stain', 200 => 'Blocked room', 201 => 'Easy-to-stuck furniture',
        202 => 'Uncleanable stain', 204 => 'Leg', 205 => 'Large particles', 206 => 'Dried stain', 209 => 'Food bowl',
        210 => 'Pet bed', 214 => 'Cleaned stain', 215 => 'Skipped uncleanable stain', 216 => 'Cleaned dried stain',
        217 => 'Cleaned large particles', 225 => 'Hair', 226 => 'Paper', 228 => 'Cleaned hair', 229 => 'Sundry',
    ];
    // Aliyun LinkVisual: öffentliche Kennung der Hersteller-App (kein Nutzer-Geheimnis). Ablauf nach
    // felixsteghofer/dreame-live-camera aliyun.py (MIT, Port von @apocaliss92/nodedreame, MIT).
    private const VIDEO_APP_KEY = '33974273';
    private const VIDEO_APP_SECRET = '65a62f03ae5eda97af962fecc2e3efa6';
    private const VIDEO_REGION = ['eu' => 'eu-central-1', 'de' => 'eu-central-1', 'ru' => 'eu-central-1', 'cn' => 'cn-shanghai', 'tw' => 'cn-shanghai', 'us' => 'us-west-1', 'sg' => 'ap-southeast-1', 'in' => 'ap-southeast-1'];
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
}
