<?php

declare(strict_types=1);

/**
 * Anmelde-Assistent des RoboHub-Kontos (ab Symcon 9.1: PopupAlert mit mehreren Seiten).
 *
 * Regeln aus SUITE.md „Einrichtungsassistent" und 9l:
 * - Passwörter und Codes gehen nur als Parameter an die Anmeldefunktion, nie in Eigenschaft, Attribut, Puffer oder Protokoll.
 * - Hersteller, Region und Konto schreibt der Assistent NICHT in die Eigenschaften (die gehören dem Nutzer), sondern in
 *   das Attribut „Anmeldeangaben"; gelesen werden sie überall über angabe().
 * - Feste Seitenfolge; der Zwischenstand liegt im Puffer „Assistent", jede Seite baut sich beim Anzeigen daraus auf.
 * - Seitenskripte nutzen nur Felder der eigenen Seite (isset) und schreiben alle Parameter aus.
 *
 * Die ROBOHUB_UI…-Funktionen sind fürs Formular da, kein Vertrag für eigene Skripte.
 */
trait RoboHubAssistent
{
    /** Angaben des laufenden Anmeldeversuchs, nur während eines Aufrufs: ['Hersteller', 'Region', 'Konto'] oder null. */
    private $anmeldeEntwurf = null;
    /** Meldet der laufende Versuch einen anderen Hersteller an als bisher? */
    private $anmeldeWechsel = false;

    // Voreinstellung der Region/des Landes je Hersteller (nur Hersteller mit Regionswahl).
    private static $ASSISTENT_REGION = ['dreame' => 'eu', 'mova' => 'eu', 'xiaomi' => 'auto', 'ecovacs' => 'DE', 'miele' => 'de-DE', 'kaercher' => 'eu'];

    /** Mehrseitige Popups gibt es ab Symcon 9.1; darunter bleibt das bisherige Formular. */
    protected function mitAssistent(): bool
    {
        return RoboHubModell::mitAssistent();
    }

    // -----------------------------------------------------------------
    // Hersteller, Region, Konto: Assistent oder Eigenschaft
    // -----------------------------------------------------------------

    /**
     * Wirksamer Wert von „Hersteller", „Region" oder „Konto". Die Angaben des Assistenten gelten, solange keine der drei
     * Eigenschaften seither geändert wurde — wer sie danach von Hand oder per Skript setzt, meint die Eigenschaften.
     */
    private function angabe(string $name): string
    {
        if ($this->anmeldeEntwurf !== null) {
            return (string)($this->anmeldeEntwurf[$name] ?? '');
        }
        $a = json_decode((string)$this->ReadAttributeString('Anmeldeangaben'), true);
        if (is_array($a) && ($a['eigenschaften'] ?? null) === $this->anmeldeEigenschaften()) {
            return (string)($a['werte'][$name] ?? '');
        }
        return (string)$this->ReadPropertyString($name);
    }

    private function anmeldeEigenschaften(): array
    {
        return ['Hersteller' => $this->ReadPropertyString('Hersteller'), 'Region' => $this->ReadPropertyString('Region'), 'Konto' => $this->ReadPropertyString('Konto')];
    }

    /** Vor dem Speichern eines Zugangsschlüssels aus dem Assistenten: zu wem er gehört. */
    private function angabenMerken(): void
    {
        if ($this->anmeldeEntwurf !== null) {
            if ($this->anmeldeWechsel) {
                // Geräteliste und Rohstände des bisherigen Herstellers passen nicht zum neuen Treiber.
                $this->WriteAttributeString('Geraete', '[]');
                $this->WriteAttributeInteger('GeraeteStand', 0);
                $this->WriteAttributeString('Schnappschuss', '{}');
                $this->WriteAttributeString('BlockSperre', '{}');
            }
            $this->WriteAttributeString('Anmeldeangaben', (string)json_encode(['werte' => $this->anmeldeEntwurf, 'eigenschaften' => $this->anmeldeEigenschaften()]));
        }
    }

    // -----------------------------------------------------------------
    // Aufbau
    // -----------------------------------------------------------------

    /** PopupAlert mit allen Seiten. Öffnet sich von selbst, solange das Konto nicht angemeldet ist. */
    private function assistentFormular(): array
    {
        $auswahl = [['caption' => '— please choose —', 'value' => '']];
        foreach (self::HERSTELLER as $wert => [$text]) {
            $auswahl[] = ['caption' => $text, 'value' => $wert];
        }
        $text = function (string $feld): string {
            return '(isset($' . $feld . ') ? (string)$' . $feld . ' : "")';
        };
        $regionen = [];
        foreach (array_keys(self::$ASSISTENT_REGION) as $h) {
            $regionen[] = '"' . $h . '" => ' . $text('WizRegion_' . $h);
        }
        $werte = 'json_encode(["konto" => ' . $text('WizKonto') . ', "passwort" => ' . $text('WizPasswort') . ', "adresse" => ' . $text('WizAdresse')
            . ', "clientId" => ' . $text('WizClientId') . ', "clientSecret" => ' . $text('WizClientSecret') . ', "ip" => ' . $text('WizIP')
            . ', "zugangName" => ' . $text('WizZugangName') . ', "zugangPasswort" => ' . $text('WizZugangPasswort')
            . ', "weg" => ' . $text('WizWeg') . ', "region" => [' . implode(', ', $regionen) . ']])';
        $angemeldet = $this->ReadAttributeString('Buendel') !== '';
        $seiten = [
            [
                'name' => 'hersteller', 'caption' => 'Step 1 · Vendor',
                'items' => [
                    ['type' => 'Label', 'caption' => 'This assistant connects RoboHub with your robots. Which vendor or app do you use?'],
                    ['type' => 'Select', 'name' => 'WizHersteller', 'caption' => 'Vendor / app', 'options' => $auswahl, 'value' => $angemeldet ? $this->angabe('Hersteller') : '', 'width' => '700px'],
                    ['type' => 'Label', 'caption' => 'Several accounts: create one RoboHub account instance per account.'],
                ],
                'validate' => 'return ROBOHUB_UIAssistentHersteller($id, ' . $text('WizHersteller') . ');',
            ],
            [
                'name' => 'zugang', 'caption' => 'Step 2 · Access',
                'items' => 'return ROBOHUB_UIAssistentSeite($id, "zugang");',
                'validate' => 'return ROBOHUB_UIAssistentAnmelden($id, ' . $werte . ');',
            ],
            [
                'name' => 'bestaetigung', 'caption' => 'Step 3 · Sign-in',
                'items' => 'return ROBOHUB_UIAssistentSeite($id, "bestaetigung");',
                'validate' => 'return ROBOHUB_UIAssistentBestaetigen($id, ' . $text('WizCode') . ');',
                // Zustand der Seite davor (SUITE.md Regel 5); ohne nötige Bestätigung ist hier Schluss.
                'nextPage' => 'return ROBOHUB_UIAssistentBestaetigung($id) ? "fertig" : -1;',
            ],
            [
                'name' => 'fertig', 'caption' => 'Step 4 · Done',
                'items' => 'return ROBOHUB_UIAssistentSeite($id, "fertig");',
                'nextPage' => -1,
            ],
        ];
        return [
            'type' => 'PopupAlert', 'name' => 'AnmeldeAssistent', 'visible' => !$angemeldet,
            'popup' => ['caption' => 'Sign-in assistant', 'width' => '800px', 'closeCaption' => 'Close', 'initialPage' => 'hersteller', 'pages' => $seiten],
        ];
    }

    /** Konto-Bereich ab Symcon 9.1: Stand, Assistent, Abmelden. Die Eingabefelder stehen im Assistenten. */
    private function assistentKontoItems(string $zeile): array
    {
        $versteckt = function (string $name): array {
            // Nicht weglassen: gespeicherte Werte bleiben so beim „Übernehmen" erhalten.
            return ['type' => 'ValidationTextBox', 'name' => $name, 'visible' => false, 'caption' => $name];
        };
        $altesPasswort = $this->ReadPropertyString('Passwort') !== '';
        $altesSecret = $this->ReadPropertyString('ClientSecret') !== '';
        $angemeldet = $this->ReadAttributeString('Buendel') !== '';
        $h = $this->angabe('Hersteller');
        return [
            ['type' => 'Label', 'visible' => $angemeldet, 'caption' => RoboHubText::t('Vendor: %s', RoboHubText::wert(self::HERSTELLER[$h][0] ?? $h))],
            ['type' => 'Label', 'name' => 'Ergebnis', 'caption' => $zeile],
            ['type' => 'RowLayout', 'items' => [
                ['type' => 'Button', 'caption' => '🔑 Open sign-in assistant', 'onClick' => 'ROBOHUB_UIAssistentOeffnen($id);'],
                ['type' => 'Button', 'caption' => '⏏️ Sign out', 'onClick' => 'echo ROBOHUB_Abmelden($id);'],
            ]],
            ['type' => 'Label', 'caption' => 'Use the assistant for the first sign-in, to sign in again and to add another robot in your home network. Password and codes are only used for the sign-in and are not saved in the configuration.'],
            ['type' => 'CheckBox', 'name' => 'FirmwarePruefen', 'visible' => $h === 'openneato', 'caption' => 'Check once a day on GitHub whether a newer OpenNeato version is available (installed only by a click in the robot form)'],
            $versteckt('Hersteller'), $versteckt('Region'), $versteckt('Konto'), $versteckt('MaeherIP'), $versteckt('ClientId'),
            ['type' => 'PasswordTextBox', 'name' => 'Passwort', 'visible' => $altesPasswort, 'caption' => 'Old saved password (no longer needed: delete it and click "Apply")'],
            ['type' => 'PasswordTextBox', 'name' => 'ClientSecret', 'visible' => $altesSecret, 'caption' => 'Old saved client secret (no longer needed: delete it and click "Apply")'],
        ];
    }

    // -----------------------------------------------------------------
    // Zwischenstand
    // -----------------------------------------------------------------

    /** ['hersteller', 'region', 'konto', 'art' => ''|'code'|'qr'|'home', 'fertig' => bool, 'text', 'fehler'] — nie ein Passwort. */
    private function assistentStand(): array
    {
        return json_decode((string)$this->GetBuffer('Assistent'), true) ?: [];
    }

    private function assistentMerken(array $neu): void
    {
        $this->SetBuffer('Assistent', (string)json_encode($neu + $this->assistentStand()));
    }

    /** Welche Eingaben die Seite „Zugang" für diesen Hersteller hat. */
    private static function assistentFelder(string $h): array
    {
        switch ($h) {
            case 'irobot':
            case 'narwal':
            case 'openneato':
            case 'roborock':
            case 'vorwerk':
                return ['konto'];
            case 'valetudo':
                // Eigene Namen: dieses Passwort bleibt gespeichert, da darf keines aus einem anderen Feld hineinrutschen.
                return ['konto', 'zugangName', 'zugangPasswort'];
            case 'navimow':
            case 'indego':
                return ['adresse'];
            case 'alko':
            case 'miele':
                return ['clientId', 'clientSecret', 'konto', 'passwort'];
            case 'eufymaeher':
                return ['ip', 'konto', 'passwort'];
        }
        return ['konto', 'passwort'];
    }

    private static function assistentRegionen(string $h): array
    {
        switch ($h) {
            case 'miele':
                return array_map(function ($wert, $text) { return ['caption' => $text, 'value' => $wert]; }, array_keys(RoboHubMiele::LAENDER), RoboHubMiele::LAENDER);
            case 'ecovacs':
                return RoboHubEcovacs::regionen();
            case 'kaercher':
                return RoboHubKaercher::regionen();
            case 'xiaomi':
                return RoboHubXiaomi::regionen();
        }
        return RoboHubDreame::regionen();
    }

    /** Gewählte Region, sonst die bisherige desselben Herstellers, sonst die Voreinstellung. */
    private function assistentRegion(string $h, string $gewaehlt): string
    {
        if (!isset(self::$ASSISTENT_REGION[$h])) {
            return $this->angabe('Region');
        }
        $erlaubt = array_map('strval', array_column(self::assistentRegionen($h), 'value'));
        foreach ([$gewaehlt, $this->angabe('Hersteller') === $h ? $this->angabe('Region') : ''] as $wert) {
            if (in_array($wert, $erlaubt, true)) {
                return $wert;
            }
        }
        return self::$ASSISTENT_REGION[$h];
    }

    // -----------------------------------------------------------------
    // Funktionen für die Seiten
    // -----------------------------------------------------------------

    /** Knopf im Formular: Assistent öffnen, immer ab Seite 1. */
    public function UIAssistentOeffnen(): void
    {
        $this->SetBuffer('Assistent', '');
        $this->UpdateFormField('AnmeldeAssistent', 'popup.initialPage', 'hersteller');
        $this->UpdateFormField('AnmeldeAssistent', 'visible', true);
    }

    /** Seite 1 „Weiter": Hersteller merken. Rückgabe '' = weiter, sonst die Meldung. */
    public function UIAssistentHersteller(string $hersteller): string
    {
        if (!isset(self::HERSTELLER[$hersteller])) {
            return RoboHubText::t('Please choose the vendor.');
        }
        $this->SetBuffer('Assistent', (string)json_encode(['hersteller' => $hersteller]));
        return '';
    }

    /** Seite 2 „Weiter": anmelden bzw. Code, QR-Code oder Roboter holen. Rückgabe '' = weiter, sonst der Grund. */
    public function UIAssistentAnmelden(string $werte): string
    {
        $h = (string)($this->assistentStand()['hersteller'] ?? '');
        if (!isset(self::HERSTELLER[$h])) {
            return RoboHubText::t('Please go back and choose the vendor.');
        }
        $w = json_decode($werte, true) ?: [];
        $felder = self::assistentFelder($h);
        $wert = function (string $name) use ($w, $felder): string {
            // Nur Felder dieser Seite: Eingaben eines vorher gewählten Herstellers zählen nicht.
            return in_array($name, $felder, true) ? (string)($w[$name] ?? '') : '';
        };
        $konto = trim($wert('konto'));
        $pass = in_array('adresse', $felder, true) ? trim($wert('adresse')) : $wert('passwort');
        $perQr = $h === 'xiaomi' && ($w['weg'] ?? '') !== 'passwort';
        $region = $this->assistentRegion($h, (string)($w['region'][$h] ?? ''));
        if (!$perQr) {
            foreach ($felder as $feld) {
                if ($h === 'valetudo' && $feld !== 'konto') {
                    continue;   // Zugangsschutz ist freiwillig
                }
                if (trim($wert($feld)) === '') {
                    return RoboHubText::t('Please fill in: %s', $this->assistentFeldName($h, $feld));
                }
            }
        }
        // Neuer Versuch: Reste eines abgebrochenen Durchgangs verwerfen.
        $this->SetTimerInterval('QrWarten', 0);
        $this->SetBuffer('Qr', '');
        $this->SetBuffer('QrBild', '');
        $this->WriteAttributeString('AnmeldeVorstufe', '');
        $angaben = ['Hersteller' => $h, 'Region' => $region, 'Konto' => $perQr ? '' : $konto];
        $this->SetBuffer('Assistent', (string)json_encode(['hersteller' => $h, 'region' => $region, 'konto' => $angaben['Konto'], 'art' => '', 'fertig' => false]));

        return $this->assistentVersuch($angaben, function (RoboHubTreiber $treiber, array $bestand) use ($h, $konto, $pass, $region, $perQr, $wert, $angaben): void {
            if ($perQr) {
                $qr = $treiber->qrStarten();
                $this->SetBuffer('QrBild', (string)$qr['bild']);
                $this->SetBuffer('Qr', (string)json_encode(array_diff_key($qr, ['bild' => 1]) + ['angaben' => $angaben]));
                $this->SetTimerInterval('QrWarten', 3000);
                $this->assistentMerken(['art' => 'qr']);
                return;
            }
            if ($h === 'irobot') {
                $this->assistentMerken(['art' => 'home', 'text' => RoboHubText::t('✅ Robot found: %s', $treiber->vorKoppeln($konto))]);
                return;
            }
            if (method_exists($treiber, 'koppeln')) {
                $this->assistentFertig($this->koppelnAusfuehren($treiber, $konto, $bestand, ['benutzer' => trim($wert('zugangName')), 'passwort' => $wert('zugangPasswort')]));
                return;
            }
            if (self::HERSTELLER[$h][2]) {
                $this->assistentMerken(['art' => 'code', 'text' => '📧 ' . $treiber->codeAnfordern($konto, [])]);
                return;
            }
            if (property_exists($treiber, 'zusatz')) {
                $treiber->zusatz = ['clientId' => trim($wert('clientId')), 'clientSecret' => trim($wert('clientSecret')), 'ip' => trim($wert('ip'))];
            }
            try {
                $buendel = $treiber->anmelden($konto, $pass, $region);
            } catch (RoboHubFehler $e) {
                if ($e->vorstufe === []) {
                    throw $e;
                }
                // Zweite Stufe nötig. Xiaomi hat den Code schon verschickt, Ecovacs erst auf Anforderung.
                $text = $h === 'ecovacs' ? $treiber->codeAnfordern($konto, $e->vorstufe) : RoboHubText::t('Xiaomi has sent a code to your e-mail.');
                $this->WriteAttributeString('AnmeldeVorstufe', (string)json_encode($e->vorstufe));
                $this->assistentMerken(['art' => 'code', 'text' => '📧 ' . $text]);
                return;
            }
            $this->assistentFertig($this->anmeldungAbschliessen($buendel, $treiber));
        });
    }

    /** Seite 3 „Weiter": Code prüfen, HOME-Taste auswerten oder auf den QR-Code warten. Rückgabe '' = weiter. */
    public function UIAssistentBestaetigen(string $code): string
    {
        $s = $this->assistentStand();
        $art = (string)($s['art'] ?? '');
        if ($art === '' || !empty($s['fertig'])) {
            return '';
        }
        if ($art === 'qr') {
            if (($s['fehler'] ?? '') !== '') {
                return (string)$s['fehler'];
            }
            return $this->GetBuffer('Qr') === ''
                ? RoboHubText::t('The QR code has expired. Go back and click "Next" again for a new one.')
                : RoboHubText::t('Not confirmed yet. Scan the QR code, confirm in the Mi Home app, wait a few seconds and click "Next" again.');
        }
        $code = trim($code);
        if ($art === 'code' && !preg_match('/^[0-9A-Za-z]{4,8}$/', $code)) {
            return RoboHubText::t('Please enter the code from the e-mail.');
        }
        $angaben = ['Hersteller' => (string)$s['hersteller'], 'Region' => (string)$s['region'], 'Konto' => (string)$s['konto']];
        return $this->assistentVersuch($angaben, function (RoboHubTreiber $treiber, array $bestand) use ($art, $code, $angaben): void {
            if ($art === 'home') {
                $this->assistentFertig($this->koppelnAusfuehren($treiber, $angaben['Konto'], $bestand, []));
                return;
            }
            $vorstufe = json_decode((string)$this->ReadAttributeString('AnmeldeVorstufe'), true) ?: [];
            $buendel = $vorstufe !== [] ? $treiber->anmeldenMitCode($angaben['Konto'], $code, $vorstufe)
                : $treiber->anmelden($angaben['Konto'], $code, $angaben['Region']);
            $this->assistentFertig($this->anmeldungAbschliessen($buendel, $treiber));
        });
    }

    /** Braucht dieser Durchgang eine Bestätigung (Code, QR-Code, HOME-Taste)? Bleibt wahr, auch wenn sie da ist. */
    public function UIAssistentBestaetigung(): bool
    {
        return ($this->assistentStand()['art'] ?? '') !== '';
    }

    /** Hersteller-Anmeldeseite (Navimow, Indego) des im Assistenten gewählten Herstellers. */
    public function UIAssistentLink(): string
    {
        $this->anmeldeEntwurf = ['Hersteller' => (string)($this->assistentStand()['hersteller'] ?? ''), 'Region' => '', 'Konto' => ''];
        try {
            $treiber = $this->treiberNeu();
            return method_exists($treiber, 'anmeldeLink') ? $treiber->anmeldeLink() : '';
        } finally {
            $this->anmeldeEntwurf = null;
        }
    }

    /** Formularfelder einer Seite, beim Anzeigen gebaut. Ab hier fertig übersetzt: Was ein Seitenskript liefert, übersetzt die Konsole nicht sicher selbst. */
    public function UIAssistentSeite(string $seite): array
    {
        $s = $this->assistentStand();
        $h = (string)($s['hersteller'] ?? '');
        if (!isset(self::HERSTELLER[$h])) {
            return [self::assistentText(RoboHubText::t('Please go back and choose the vendor.'))];
        }
        if ($seite === 'zugang') {
            return $this->assistentSeiteZugang($h);
        }
        if ($seite === 'bestaetigung' && ($s['art'] ?? '') !== '' && empty($s['fertig'])) {
            return $this->assistentSeiteBestaetigung((string)$s['art'], (string)($s['text'] ?? ''));
        }
        return [self::assistentText((string)($s['text'] ?? ''))];
    }

    // -----------------------------------------------------------------
    // Intern
    // -----------------------------------------------------------------

    /** Führt einen Schritt mit den Angaben des Assistenten aus; Rückgabe '' oder der Grund des Scheiterns. */
    private function assistentVersuch(array $angaben, callable $schritt): string
    {
        // Roboter im Heimnetz sammeln sich im selben Konto — aber nur beim selben Hersteller.
        $this->anmeldeWechsel = $this->angabe('Hersteller') !== $angaben['Hersteller'];
        $bestand = $this->anmeldeWechsel ? [] : (json_decode((string)$this->ReadAttributeString('Buendel'), true) ?: []);
        $this->anmeldeEntwurf = $angaben;
        try {
            $schritt($this->treiberNeu(), $bestand);
        } catch (Throwable $e) {
            // Ein bestehender Zugang bleibt unangetastet: nur melden, nichts verwerfen.
            $this->protokolliere(RoboHubText::t('Sign-in failed: %s', $e->getMessage()), KL_WARNING);
            return $e->getMessage() !== '' ? $e->getMessage() : RoboHubText::t('Sign-in failed.');
        } finally {
            $this->anmeldeEntwurf = null;
        }
        return '';
    }

    /** Angemeldet: Ergebnis für die Seiten merken, Eingaben leeren, Verbindung und Status nachziehen. */
    private function assistentFertig(string $text): void
    {
        $this->assistentMerken(['fertig' => true, 'text' => $text, 'fehler' => '']);
        $this->UpdateFormField('WizPasswort', 'value', '');
        $this->UpdateFormField('WizClientSecret', 'value', '');
        $this->UpdateFormField('WizZugangPasswort', 'value', '');
        $this->UpdateFormField('Ergebnis', 'caption', $text);
        // Bisher erledigte das ApplyChanges() nach dem Leeren des Passworts.
        $this->aktualisiereStatus();
        $this->verbindungAnpassen();
        $this->echtzeitKonfigurieren(false);
    }

    private static function assistentText(string $text): array
    {
        return ['type' => 'Label', 'caption' => $text];
    }

    private function assistentFeldName(string $h, string $feld): string
    {
        $lokal = in_array($h, ['irobot', 'narwal', 'valetudo', 'openneato'], true);
        $husqvarna = in_array($h, ['husqvarna', 'gardena'], true);
        switch ($feld) {
            case 'konto':
                return $lokal ? RoboHubText::t('IP address of the robot') : ($husqvarna ? RoboHubText::t('Application key') : RoboHubText::t('E-mail of the account'));
            case 'passwort':
                return $husqvarna ? RoboHubText::t('Application secret') : RoboHubText::t('Password');
            case 'zugangPasswort':
                return RoboHubText::t('Password (optional)');
            case 'zugangName':
                return RoboHubText::t('User name (optional)');
            case 'clientId':
                return RoboHubText::t('Client ID');
            case 'clientSecret':
                return RoboHubText::t('Client secret');
            case 'ip':
                return RoboHubText::t('IP address of the mower');
        }
        return RoboHubText::t('Address from the browser');
    }

    private function assistentSeiteZugang(string $h): array
    {
        $felder = self::assistentFelder($h);
        $bisher = $this->angabe('Hersteller');
        $angemeldet = $this->ReadAttributeString('Buendel') !== '';
        $items = [self::assistentText(RoboHubText::wert(self::HERSTELLER[$h][0]))];
        if ($angemeldet && $bisher !== $h) {
            $items[] = self::assistentText(RoboHubText::t('⚠️ This instance is signed in at %s. A successful sign-in replaces that access and its robots stop working. For an additional account, cancel here and create another RoboHub account instance.', RoboHubText::wert(self::HERSTELLER[$bisher][1] ?? $bisher)));
        }
        foreach ($this->assistentHinweise($h) as $hinweis) {
            $items[] = self::assistentText($hinweis);
        }
        if (isset(self::$ASSISTENT_REGION[$h])) {
            // Eigener Name je Hersteller: gleichnamige Felder teilen sich sonst beim Zurückgehen einen unpassenden Wert.
            $items[] = ['type' => 'Select', 'name' => 'WizRegion_' . $h, 'caption' => in_array($h, ['ecovacs', 'miele'], true) ? RoboHubText::t('Country of the account (as in the app)') : RoboHubText::t('Region of the account'),
                'options' => array_map(function (array $o): array { return ['caption' => RoboHubText::t((string)$o['caption']), 'value' => $o['value']]; }, self::assistentRegionen($h)),
                'value' => $this->assistentRegion($h, '')];
        }
        if ($h === 'xiaomi') {
            $items[] = ['type' => 'Select', 'name' => 'WizWeg', 'caption' => RoboHubText::t('Sign in with'), 'value' => 'qr', 'options' => [
                ['caption' => RoboHubText::t('QR code (recommended)'), 'value' => 'qr'], ['caption' => RoboHubText::t('E-mail and password'), 'value' => 'passwort']]];
            $items[] = self::assistentText(RoboHubText::t('With the QR code leave both fields below empty.'));
        }
        if (in_array('adresse', $felder, true)) {
            $items[] = ['type' => 'Button', 'caption' => RoboHubText::t('🔗 Open sign-in page'), 'onClick' => 'echo ROBOHUB_UIAssistentLink($id);', 'link' => true];
        }
        $namen = ['konto' => 'WizKonto', 'passwort' => 'WizPasswort', 'adresse' => 'WizAdresse', 'clientId' => 'WizClientId', 'clientSecret' => 'WizClientSecret', 'ip' => 'WizIP',
            'zugangName' => 'WizZugangName', 'zugangPasswort' => 'WizZugangPasswort'];
        foreach ($felder as $feld) {
            $items[] = ['type' => in_array($feld, ['passwort', 'clientSecret', 'zugangPasswort'], true) ? 'PasswordTextBox' : 'ValidationTextBox', 'name' => $namen[$feld],
                'caption' => $this->assistentFeldName($h, $feld), 'value' => $feld === 'konto' && $bisher === $h ? $this->angabe('Konto') : '', 'width' => '500px'];
        }
        return $items;
    }

    /** Kurzanleitung je Hersteller für die Seite „Zugang". */
    private function assistentHinweise(string $h): array
    {
        $fluechtig = RoboHubText::t('The password is only used for this sign-in and is not stored.');
        switch ($h) {
            case 'roborock':
            case 'vorwerk':
                $t = [RoboHubText::t('No password needed: enter the e-mail of the account. With "Next" you receive a code by e-mail, which you enter on the next page.')];
                if ($h === 'vorwerk') {
                    $t[] = RoboHubText::t('Supported are Kobold VR200 and VR300. If a robot is added later, simply sign in again.');
                }
                return $t;
            case 'xiaomi':
                return [RoboHubText::t('With the QR code you confirm the sign-in in the Mi Home app, without a password. Supported are the Roborock models in Mi Home; Symcon and robot must be in the same network.'), $fluechtig];
            case 'ecovacs':
                return [RoboHubText::t('E-mail and password of the app. Ecovacs may additionally ask for a code by e-mail, which you enter on the next page.'),
                    RoboHubText::t('Ecovacs has no refresh token: RoboHub keeps a hash of the password (not the password itself) to renew the access every 7 days.')];
            case 'irobot':
                return [RoboHubText::t('Put the robot on its base and enter its IP address (ideally fixed in your router). Do not press any button on the robot yet: "Next" first searches for the robot.')];
            case 'narwal':
                return [RoboHubText::t('Runs locally, without cloud and without password. The robot must be switched on; enter its IP address (ideally fixed in your router).'),
                    RoboHubText::t('Works with Flow, Flow 2, Freo Z10 Ultra/Pro, Freo X10 Pro, Freo 20/20 Edge and JX; Freo X Ultra, X Plus, J1/J4 and T10 have no local interface.')];
            case 'valetudo':
                return [RoboHubText::t('Runs locally, without cloud. Enter the robot\'s IP address (ideally fixed in your router).'),
                    RoboHubText::t('User name and password only if you switched on access protection in Valetudo. RoboHub has to keep both because Valetudo asks for them with every request.')];
            case 'openneato':
                return [RoboHubText::t('Runs locally, without cloud and without password. Enter the IP address of the ESP32 board in the robot (ideally fixed in your router).'),
                    RoboHubText::t('Please note: OpenNeato has no access protection — anyone in your home network can control the robot. Do not make the board reachable from the internet.')];
            case 'husqvarna':
            case 'gardena':
                return [RoboHubText::t('Uses the official API: sign in on developer.husqvarnagroup.cloud with your account, "Create application" (any redirect URL, e.g. http://localhost) and connect the APIs "Authentication API" and "%s". Enter application key and application secret here.', $h === 'gardena' ? 'GARDENA smart system API' : 'Automower Connect API'),
                    RoboHubText::t('Key and secret stay stored in the account because the access can only be renewed with them. Signing out deletes them.')];
            case 'navimow':
                return [RoboHubText::t('Open the sign-in page and sign in there with your Navimow account. The browser then lands on a page that does not load (http://localhost:1/callback?code=…) — that is intended. Copy this address from the address bar and enter it below. The code is only valid for a few minutes.'),
                    RoboHubText::t('To be clear: Segway does not issue separate access for smart home systems. Like ioBroker, RoboHub therefore uses the smart home ID "homeassistant" published by Segway. That\'s why the sign-in page says "Home Assistant" — it means this interface, not your Home Assistant.')];
            case 'indego':
                return [RoboHubText::t('Best in Chrome, Edge or Firefox: first open the developer console (F12, on a Mac Option + Command + I), then open the sign-in page and sign in with the Bosch SingleKey ID. Afterwards nothing seems to happen, but the console shows a failed redirect to "com.bosch.indegoconnect://login?…code=…". Enter this address (or the whole console line) below. The code is only valid for a few minutes.')];
            case 'alko':
                return [RoboHubText::t('Uses the official API: apply once for client ID and client secret at alko-garden.de/iot-api-zugang-anfordern. E-mail and password are those of the inTOUCH app.'),
                    $fluechtig, RoboHubText::t('Client ID and secret stay stored in the account because the access can only be renewed with them.')];
            case 'miele':
                return [RoboHubText::t('Uses the official API: create client ID and client secret once on developer.miele.com. E-mail and password are those of the Miele app. Remote control must be allowed on the robot.'),
                    $fluechtig, RoboHubText::t('Client ID and secret stay stored in the account because the access can only be renewed with them.')];
            case 'eufymaeher':
                return [RoboHubText::t('Runs locally in your home network. The Eufy account is only needed this one time to fetch the device key. The mower allows only one local connection, so do not run a second integration in parallel.'), $fluechtig];
            case 'eufy':
                return [RoboHubText::t('E-mail and password of the app. Supported are robots with Eufy\'s new cloud connection; older models with the pure Tuya protocol (e.g. RoboVac 11S, 30C, G30) not yet.'), $fluechtig];
        }
        return [RoboHubText::t('E-mail and password of the app.'), $fluechtig];
    }

    private function assistentSeiteBestaetigung(string $art, string $text): array
    {
        if ($art === 'qr') {
            return [
                self::assistentText(RoboHubText::t('Scan the QR code with the Mi Home app (profile → scan icon) and confirm the sign-in there. RoboHub notices it by itself after a few seconds; then click "Next".')),
                ['type' => 'Image', 'name' => 'WizQrBild', 'image' => $this->GetBuffer('QrBild'), 'center' => true],
                ['type' => 'Label', 'name' => 'WizQrStatus', 'caption' => RoboHubText::t('⏳ Waiting for the confirmation …')],
            ];
        }
        if ($art === 'home') {
            return [
                self::assistentText($text),
                self::assistentText(RoboHubText::t('Now hold the HOME button on the robot for about 2 seconds until it plays tones, and then click "Next" immediately.')),
            ];
        }
        return [
            self::assistentText($text),
            ['type' => 'ValidationTextBox', 'name' => 'WizCode', 'caption' => RoboHubText::t('Code from the e-mail'), 'value' => ''],
            self::assistentText(RoboHubText::t('No e-mail? Check the spam folder. Going back and clicking "Next" again requests a new code.')),
        ];
    }
}
