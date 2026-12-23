<?php

declare(strict_types=1);

/**
 * Roboter-Instanz, Teil „Kachel“: Daten für die Kachel (module.html), eigenständige Seite für IPSView (WebHook)
 * samt Hook-Verwaltung. Öffentliche Methoden (GetVisualizationTile, ProcessHookData, Destroy, NeuerWebSchluessel)
 * bleiben in module.php. Gehört zu RoboHubGeraet (Konstanten stehen dort).
 */
trait RoboHubGeraetKachel
{
    // -----------------------------------------------------------------
    // Kachel (Kachel-Visualisierung) und eigenständige Seite (IPSView)
    // -----------------------------------------------------------------

    private function hookPfad(): string
    {
        return '/hook/robohub' . $this->InstanceID;
    }

    private function kachelAktualisieren(string $rueckmeldung = ''): void
    {
        // Ohne Texte: die Kachel hat sie aus GetVisualizationTile und behält sie (module.html handleMessage).
        $this->UpdateVisualizationValue($this->kachelDaten(false, '', $rueckmeldung, false));
    }

    private function kopf(string $typ): void
    {
        if (!headers_sent()) {
            header('Content-Type: ' . $typ . '; charset=utf-8');
        }
    }

    /**
     * Raumknöpfe ordnen (PN mik 144995/33): 0 wie vom Roboter geliefert, 1 nach der Reinigungsreihenfolge
     * aus der App (Räume ohne Angabe dahinter, bisher nur Dreame/MOVA), 2 alphabetisch.
     */
    private static function raeumeSortieren(array $raeume, int $art, array $einstellungen): array
    {
        if ($art === 2) {
            usort($raeume, function (array $a, array $b): int {
                return strnatcasecmp((string)$a['name'], (string)$b['name']);
            });
        } elseif ($art === 1) {
            $pos = array_flip(array_map(function (array $r): int { return (int)$r['id']; }, $raeume));
            usort($raeume, function (array $a, array $b) use ($einstellungen, $pos): int {
                $ra = (int)($einstellungen[$a['id']]['reihenfolge'] ?? 0) ?: 999;
                $rb = (int)($einstellungen[$b['id']]['reihenfolge'] ?? 0) ?: 999;
                return $ra <=> $rb ?: ($pos[$a['id']] <=> $pos[$b['id']]);
            });
        }
        return $raeume;
    }

    /** Farbwert des Formulars (SelectColor) als #rrggbb, '' für „Standard" (−1). */
    private static function farbeHex(int $farbe): string
    {
        return $farbe < 0 ? '' : sprintf('#%06x', $farbe & 0xFFFFFF);
    }

    /** Daten für Kachel und eigenständige Seite (JSON). */
    private function kachelDaten(bool $eigen, string $key, string $rueckmeldung = '', bool $mitTexten = true): string
    {
        $klasse = $this->klasse();
        $zustand = $this->wert('Zustand');
        $zustand = $zustand === null ? RoboHubModell::ZUSTAND_UNBEKANNT : (int)$zustand;
        $zid = @IPS_GetObjectIDByIdent('Zustand', $this->InstanceID);
        $seit = ($zid !== false && $zustand !== RoboHubModell::ZUSTAND_UNBEKANNT) ? $this->zustandSeit($zid) : 0;
        $roh = (string)($this->wert('ZustandRoh') ?? '');
        $unter = [];
        // „Lädt (8)" bei 100 % zeigt RoboHub als „In der Station" — dann nicht „Lädt" darunter (lugge 144636/222).
        $vollRoh = $zustand === RoboHubModell::ZUSTAND_GELADEN && strpos($roh, RoboHubModell::zustandsName(RoboHubModell::ZUSTAND_LAEDT, $klasse)) === 0;
        if ($roh !== '' && !$vollRoh && strpos($roh, RoboHubModell::zustandsName($zustand, $klasse)) !== 0) {
            $unter[] = preg_replace('/\s*\(\d+\)$/', '', $roh);
        }
        if ($seit > 0) {
            $unter[] = RoboHubText::t('since %s', date(date('Ymd', $seit) === date('Ymd') ? 'H:i' : 'd.m. H:i', $seit));
        }

        $teile = [];
        foreach (self::TEILE as [$pIdent, $hIdent, $name]) {
            $name = RoboHubText::wert($name);
            $p = $this->wert($pIdent);
            if ($p === null) {
                continue;
            }
            $h = $this->wert($hIdent);
            $w = $this->wert($pIdent . 'Waeschen');
            $teil = ['id' => $pIdent, 'name' => $name, 'prozent' => (int)$p, 'stunden' => $h === null ? null : round((float)$h, 1)];
            if ($w !== null) {
                $teil['waeschen'] = (int)$w;
            }
            $teile[] = $teil;
        }

        $hinweise = [];
        foreach (['Frischwasser' => '🚰', 'Schmutzwasser' => '🪣', 'Staubbeutel' => '🗑️', 'Reinigungsmittel' => '🧴'] as $ident => $symbol) {
            $v = $this->wert($ident);
            if ($v !== null && $v !== '' && $v !== RoboHubText::t('OK') && $v !== 'In Ordnung') {
                $hinweise[] = $symbol . ' ' . RoboHubText::wert(RoboHubModell::FELDER[$ident][0]) . ': ' . $v;
            }
        }
        $sf = $this->stationsfehler();
        if ($sf !== '') {
            $hinweise[] = '⚠️ ' . RoboHubText::wert(RoboHubModell::FELDER['Stationsfehler'][0]) . ': ' . $sf;
        }
        $update = $this->wert('FirmwareUpdate');
        if (is_string($update) && $update !== '' && $update !== RoboHubText::t('up to date')) {
            $hinweise[] = '⬆️ ' . RoboHubText::wert(RoboHubModell::FELDER['FirmwareUpdate'][0]) . ': ' . $update;
        }
        $meldung = $this->wert('Meldung');
        if (is_string($meldung) && $meldung !== '') {
            $hinweise[] = 'ℹ️ ' . $meldung;
        }

        $info = [];
        $einst = $this->ReadPropertyBoolean('EinstellungenZeigen');
        // Einstellungen mit Auswahlliste: in der Kachel als Auswahlfeld (Forum hbraun 144636/121), die Kachel
        // zeigt sie ohne Bedienung als Text. Ohne Auswahlliste (nur Text) wie bisher im Überblick.
        $optionenAlle = json_decode((string)$this->ReadAttributeString('Optionen'), true) ?: [];
        $einstellungen = [];
        foreach ($einst ? self::KACHEL_EINSTELLUNGEN : [] as $ident) {
            $t = $this->auswahlText($ident);
            if ($t === null) {
                continue;
            }
            $name = RoboHubText::wert(RoboHubModell::FELDER[$ident][0]);
            if (is_array($optionenAlle[$ident] ?? null) && $this->hatAktion($ident)) {
                $liste = [];
                foreach ($optionenAlle[$ident] as $wert => $caption) {
                    $liste[] = [(int)$wert, (string)RoboHubText::wert((string)$caption)];
                }
                $einstellungen[] = ['id' => $ident, 'name' => $name, 'wert' => (int)$this->wert($ident), 'text' => $t, 'optionen' => $liste];
                continue;
            }
            // Mit Namen davor — „Hoch" oder „An" allein sagt in der Kachel nichts (Forum Thilo 24.10.2026).
            $info[] = $ident === 'Reinigungsmodus' ? $t : $name . ': ' . $t;
        }
        if ($einst && $this->wert('NichtStoeren') !== null) {
            $info[] = $this->wert('NichtStoeren')
                ? RoboHubText::t('🌙 Do not disturb %s–%s', $this->wert('NichtStoerenVon'), $this->wert('NichtStoerenBis'))
                : RoboHubText::t('🔔 Do not disturb off');
        }
        if ($einst && $this->wert('Lautstaerke') !== null) {
            $info[] = ((int)$this->wert('Lautstaerke') === 0 ? '🔇 ' : '🔊 ') . (int)$this->wert('Lautstaerke') . ' %';
        }
        if ($this->wert('Regensensor') !== null) {
            $info[] = $this->wert('Regensensor') ? RoboHubText::t('🌧️ Rain detected') : RoboHubText::t('☀️ no rain');
        }
        $flaeche = $this->wert('Flaeche');
        if ($flaeche !== null && in_array($zustand, [RoboHubModell::ZUSTAND_REINIGT, RoboHubModell::ZUSTAND_PAUSIERT], true)) {
            // Fläche erst zeigen, wenn der Roboter eine meldet (der 980 meldet sie wohl erst am Ende).
            $info[] = RoboHubText::t('🧹 so far %s%s min', (int)$flaeche > 0 ? $flaeche . ' m² · ' : '', (int)$this->wert('Dauer'));
        }

        // Station (0.68.0, Umfrage 144636/202): Einstellungen und Teile der Station wandern in den eigenen Abschnitt.
        $stationEinst = array_values(array_filter($einstellungen, function (array $e): bool { return in_array($e['id'], self::STATION_EINSTELLUNGEN, true); }));
        $einstellungen = array_values(array_filter($einstellungen, function (array $e): bool { return !in_array($e['id'], self::STATION_EINSTELLUNGEN, true); }));
        $stationInfo = [];
        foreach ($einst ? self::STATION_EINSTELLUNGEN : [] as $ident) {
            $t = $this->auswahlText($ident);
            if ($t !== null && !in_array($ident, array_column($stationEinst, 'id'), true)) {
                $name = RoboHubText::wert(RoboHubModell::FELDER[$ident][0]);
                $info = array_values(array_diff($info, [$name . ': ' . $t]));
                $stationInfo[] = $name . ': ' . $t;
            }
        }
        $stationTeile = $klasse === 'maeher' ? [] : array_values(array_filter($teile, function (array $t): bool { return in_array($t['id'], self::STATION_TEILE, true); }));
        if ($stationTeile !== []) {
            $teile = array_values(array_filter($teile, function (array $t): bool { return !in_array($t['id'], self::STATION_TEILE, true); }));
        }
        $station = $this->kachelStation($stationEinst, $stationInfo, $stationTeile);

        $raeume = [];
        $einst = $this->raumEinstellungenZeilen();
        foreach ($this->raumNamen() as $id => $name) {
            $raeume[] = ['id' => (int)$id, 'name' => (string)$name, 'info' => isset($einst[(int)$id]) ? (string)preg_replace('/^(\d+\. )?' . preg_quote((string)$name, '/') . ': /u', '', $einst[(int)$id]) : ''];
        }
        $raeume = self::raeumeSortieren($raeume, $this->ReadPropertyInteger('RaumReihenfolge'), (array)((json_decode((string)$this->ReadAttributeString('RaumEinstellungen'), true) ?: [])['raeume'] ?? []));
        $fehler = (string)($this->wert('Fehler') ?? '');
        $abruf = $this->ReadAttributeInteger('LetzterAbruf');

        return (string)json_encode([
            'klasse'      => $klasse,
            'bild'        => $this->kachelBild(),
            'zustand'     => $zustand,
            'zustandText' => RoboHubModell::zustandsName($zustand, $klasse),
            'unterzeile'  => implode(' · ', $unter),
            'akku'        => $this->wert('Akku') === null ? null : (int)$this->wert('Akku'),
            'laedt'       => (bool)$this->wert('Laedt'),
            'erreichbar'  => $this->wert('Erreichbar') !== false,
            'fehler'      => self::istFehler($fehler) ? $fehler : '',
            'hinweise'    => $hinweise,
            'info'        => $info,
            'einstellungen' => $einstellungen,
            'details'     => $this->kachelDetails($klasse),
            'raeume'      => $raeume,
            'programme'   => $this->kachelProgramme(),
            'karte'       => $this->kachelKarte(),
            // Auswahl für „Raum reinigen mit Wahl" aus den Treiber-Optionen (herstellerneutral).
            'startWahl'   => $this->startWahl(),
            'zeitplaene'  => array_map(function (array $t): array {
                // Mäh-Pläne nur aus der Tabellenform schaltbar (dort ist der Schaltweg belegt).
                return ['id' => (int)$t['id'], 'an' => (bool)$t['an'], 'text' => $this->zeitplanText($t), 'schaltbar' => $this->zeitplanSchaltbar($t)];
            }, json_decode((string)$this->ReadAttributeString('Zeitplaene'), true) ?: []),
            'teile'       => $teile,
            'station'     => $station,
            'stand'       => $abruf > 0 ? date('H:i:s', $abruf) : '',
            'rueck'       => $rueckmeldung,
            'eigen'       => $eigen,
            'farbschema'  => $this->ReadPropertyInteger('Farbschema'),
            'kartenNamen' => $this->ReadPropertyBoolean('KarteNamen'),
            'id'          => $this->InstanceID,
            'symbole'     => $this->ReadPropertyInteger('Symbole'),
            'ansicht'     => $this->ReadPropertyInteger('KachelAnsicht'),
            'umfrage'     => self::robohubUmfrage(),
            'kurzBefehle' => $this->ReadPropertyBoolean('KurzBefehle'),
            'kurzBild'    => $this->ReadPropertyBoolean('KurzBild'),
            'kurzRaeume'  => $this->ReadPropertyBoolean('KurzRaeume'),
            'laufend'     => $this->laufendeRaeumePruefen($zustand),
            'akzent'      => self::farbeHex($this->ReadPropertyInteger('KachelFarbe')),
            'teileOffen'  => $this->ReadPropertyBoolean('TeileOffen'),
            'detailsOffen' => $this->ReadPropertyBoolean('DetailsOffen'),
            // Eigene Seite ist ohne Anmeldung erreichbar → Kameraadresse nur mit freigegebener Bedienung und gültigem Schlüssel.
            'kamera'      => (!$eigen || $key !== '') ? $this->kachelKamera() : null,
            // Hindernisfotos zeigen die Wohnung → auf der eigenen Seite ebenso nur mit Schlüssel.
            'hindernisse' => (!$eigen || $key !== '') ? $this->kachelHindernisse() : [],
            'zeigen'      => array_combine(array_values(self::KACHEL_ABSCHNITTE), array_map(function (string $p): bool { return $this->ReadPropertyBoolean($p); }, array_keys(self::KACHEL_ABSCHNITTE))),
            // Hervorgehobener Knopf: der, der gerade naheliegt (bei Fehlern keiner).
            'befehle'     => $this->bekannteBefehle(),
            'hauptknopf'  => $zustand === RoboHubModell::ZUSTAND_REINIGT ? 2 : ($zustand === RoboHubModell::ZUSTAND_FEHLER ? 0 : 1),
            'bedienung'   => $eigen && $key !== '',
            'key'         => $key,
            'hook'        => $this->hookPfad(),
            'texte'       => $mitTexten ? array_combine(self::KACHEL_TEXTE, array_map([RoboHubText::class, 't'], self::KACHEL_TEXTE)) : null,
        ], JSON_UNESCAPED_UNICODE);
    }

    /** Fehler der Station als Text, '' ohne Fehler (oder ohne Variable). */
    private function stationsfehler(): string
    {
        $v = $this->wert('Stationsfehler');
        return (is_string($v) && self::istFehler($v)) ? $v : '';
    }

    /**
     * Abschnitt „Station“ der Kachel (0.68.0, Umfrage 144636/202): Zustand (beim Trocknen mit Restzeit), Behälter mit Ampel,
     * Fehler, Einstellungen und Teile der Station. null, wenn der Roboter nichts davon meldet (Gerät ohne Station).
     */
    private function kachelStation(array $einstellungen, array $info, array $teile): ?array
    {
        $behaelter = [];
        foreach (['Frischwasser' => ['faucet', '🚰'], 'Schmutzwasser' => ['bucket', '🪣'], 'Staubbeutel' => ['trash-can', '🗑️'], 'Reinigungsmittel' => ['spray-can', '🧴']] as $ident => [$icon, $emoji]) {
            $v = $this->wert($ident);
            if ($v === null || $v === '') {
                continue;
            }
            $ok = $v === RoboHubText::t('OK') || $v === 'In Ordnung' || $v === 'OK';
            $behaelter[] = ['name' => RoboHubText::wert(RoboHubModell::FELDER[$ident][0]), 'text' => (string)$v, 'ok' => $ok, 'icon' => $icon, 'emoji' => $emoji];
        }
        $zustand = (string)($this->wert('Station') ?? '');
        $rest = $this->wert('TrocknenRest');
        $fehler = $this->stationsfehler();
        if ($zustand === '' && $behaelter === [] && $fehler === '' && $einstellungen === [] && $info === [] && $teile === [] && $this->wert('Stationsfehler') === null) {
            return null;
        }
        return [
            'zustand'       => $zustand,
            'trocknenRest'  => ($rest !== null && (int)$rest > 0) ? (int)$rest : null,
            'behaelter'     => $behaelter,
            'fehler'        => $fehler,
            'einstellungen' => $einstellungen,
            'info'          => $info,
            'teile'         => $teile,
        ];
    }

    /** Kamerabild der Kachel (Formular „Kamerabild“): nur http(s)-Adressen, sonst null. */
    private function kachelKamera(): ?array
    {
        $url = trim($this->ReadPropertyString('KameraAdresse'));
        if (!self::bildAdresseGueltig($url)) {
            return null;
        }
        return ['url' => $url, 'art' => $this->ReadPropertyInteger('KameraArt') === 1 ? 1 : 0, 'takt' => max(0, min(3600, $this->ReadPropertyInteger('KameraTakt')))];
    }

    /** Produktbild der Kachel: eigenes Bild (Formular) vor dem Bild des Herstellers; nur http(s)-Adressen. */
    private function kachelBild(): string
    {
        $eigen = trim($this->ReadPropertyString('EigenesBild'));
        return self::bildAdresseGueltig($eigen) ? $eigen : $this->ReadAttributeString('Bild');
    }

    private static function bildAdresseGueltig(string $url): bool
    {
        return $url !== '' && preg_match('#^https?://[^\s"\'<>]+$#i', $url) === 1;
    }

    /** Auswahllisten für den Start mit Wahl: [['wert', 'text'], …] je Modus/Saugstufe; leer = keine Auswahl. */
    private function startWahl(): array
    {
        $optionen = json_decode((string)$this->ReadAttributeString('Optionen'), true) ?: [];
        $liste = function (string $ident) use ($optionen): array {
            $aus = [];
            foreach ((array)($optionen[$ident] ?? []) as $wert => $text) {
                $aus[] = [(int)$wert, (string)RoboHubText::wert((string)$text)];
            }
            return $aus;
        };
        return ['modus' => $liste('Reinigungsmodus'), 'saug' => $liste('Saugstufe')];
    }

    /** Wert einer eigenen Variable oder null, wenn es sie (noch) nicht gibt. */
    private function wert(string $ident)
    {
        $id = @IPS_GetObjectIDByIdent($ident, $this->InstanceID);
        return $id === false ? null : GetValue($id);
    }

    /** Klartext einer Auswahl-Variable (aus ihrer Aufzählung). */
    private function auswahlText(string $ident): ?string
    {
        $wert = $this->wert($ident);
        $optionen = json_decode((string)$this->ReadAttributeString('Optionen'), true) ?: [];
        if ($wert === null || !isset($optionen[$ident])) {
            return null;
        }
        return (string)RoboHubText::wert($optionen[$ident][(int)$wert] ?? $optionen[$ident][(string)(int)$wert] ?? $wert);
    }

    /** Entfernt nur den Eintrag, der auf diese Instanz zeigt (nicht „UnregisterHook“ — Kernfunktion ab Symcon 8.2). */
    private function hookAustragen(): void
    {
        $ids = IPS_GetInstanceListByModuleID(self::WEBHOOK_GUID);
        if (count($ids) === 0) {
            return;
        }
        $hooks = json_decode((string)IPS_GetProperty($ids[0], 'Hooks'), true);
        if (!is_array($hooks)) {
            return;
        }
        $behalten = [];
        foreach ($hooks as $hook) {
            if (($hook['Hook'] ?? '') === $this->hookPfad() && (int)($hook['TargetID'] ?? 0) === $this->InstanceID) {
                continue;
            }
            $behalten[] = $hook;
        }
        if (count($behalten) === count($hooks)) {
            return;
        }
        IPS_SetProperty($ids[0], 'Hooks', json_encode($behalten));
        IPS_ApplyChanges($ids[0]);
    }

    /** WebHook beim WebHook-Control eintragen (Verbund-Muster, z. B. NRGDashboard). */
    private function registriereHook(): void
    {
        $ids = IPS_GetInstanceListByModuleID(self::WEBHOOK_GUID);
        if (count($ids) === 0) {
            return;
        }
        $hooks = json_decode((string)IPS_GetProperty($ids[0], 'Hooks'), true);
        if (!is_array($hooks)) {
            $hooks = [];
        }
        foreach ($hooks as $i => $hook) {
            if (($hook['Hook'] ?? '') === $this->hookPfad()) {
                if ((int)$hook['TargetID'] === $this->InstanceID) {
                    return;
                }
                $hooks[$i]['TargetID'] = $this->InstanceID;
                IPS_SetProperty($ids[0], 'Hooks', json_encode($hooks));
                IPS_ApplyChanges($ids[0]);
                return;
            }
        }
        $hooks[] = ['Hook' => $this->hookPfad(), 'TargetID' => $this->InstanceID];
        IPS_SetProperty($ids[0], 'Hooks', json_encode($hooks));
        IPS_ApplyChanges($ids[0]);
    }

    /**
     * Volle Adresse der eigenständigen Seite zum Kopieren. Die IP ist geraten: private IPv4 (ohne Docker-/VM-Brücken,
     * 172.16–31, 127.x) mit dem meisten Verkehr; ohne Treffer bleibt der Platzhalter <Symcon-IP>.
     */
    private function webAdresse(bool $mitSchluessel): string
    {
        $ip = '<Symcon-IP>';
        $best = -1;
        foreach (function_exists('Sys_GetNetworkInfo') ? (array)@Sys_GetNetworkInfo() : [] as $nic) {
            $a = (string)($nic['IP'] ?? '');
            $name = (string)($nic['Description'] ?? '');
            if (!preg_match('/^(192\.168\.|10\.)\d+\.\d+(\.\d+)?$/', $a) || preg_match('/^(docker|br-|virbr|veth)/', $name)) {
                continue;
            }
            $verkehr = (int)($nic['InTotal'] ?? 0) + (int)($nic['OutTotal'] ?? 0);
            if ($verkehr > $best) {
                $best = $verkehr;
                $ip = $a;
            }
        }
        return 'http://' . $ip . ':3777' . $this->hookPfad() . ($mitSchluessel ? '?key=' . $this->ReadAttributeString('WebSchluessel') : '');
    }
}
