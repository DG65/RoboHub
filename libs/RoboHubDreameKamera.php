<?php

declare(strict_types=1);

/**
 * Dreame/MOVA-Treiber, Teil „Kamera“: Kamera-Prüfung (ROBO_KameraPruefen) und Hindernisfotos.
 * Gehört zu RoboHubDreame (Konstanten stehen dort).
 */
trait RoboHubDreameKamera
{
    // =================================================================
    // Kamera (Vorstufe): Kanal + Anmeldung beim Videodienst
    // =================================================================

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
}
