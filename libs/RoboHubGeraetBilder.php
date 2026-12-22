<?php

declare(strict_types=1);

/**
 * Roboter-Instanz, Teil „Bilder“: Medienobjekte (Karte, Produktbild, Hindernisfoto), Positionsvariablen,
 * Hindernisfotos für die Kachel, Kartendrehung. Gehört zu RoboHubGeraet (Konstanten stehen dort).
 */
trait RoboHubGeraetBilder
{
    /** Medienobjekt der Karte: in 3 s neu zeichnen (sammelt schnelle Folgen); ausgeschaltet → eigenes Objekt entfernen. */
    private function kartenBildPlanen(): void
    {
        $this->positionVariablen();
        if (!$this->ReadPropertyBoolean('KarteMedium')) {
            $this->SetTimerInterval('KarteBild', 0);
            $mid = @IPS_GetObjectIDByIdent('KarteBild', $this->InstanceID);
            if ($mid !== false && IPS_MediaExists((int)$mid)) {
                IPS_DeleteMedia((int)$mid, true);
            }
            return;
        }
        if ($this->GetTimerInterval('KarteBild') === 0) {
            $this->SetTimerInterval('KarteBild', 3000);
        }
    }

    /**
     * Option PositionVariablen: „Position X/Y" in Metern ab der oberen linken Ecke des Kartenbilds (dieselbe Ecke wie
     * im Medienobjekt; × 80 = Bildpunkt bei dessen festem Maßstab) und „Blickrichtung" (0° = rechts, gegen den
     * Uhrzeigersinn, wie in der Kachel). Nur Rasterkarten (Sauger); Werte nur, wenn die Karte einen Roboter trägt.
     */
    private function positionVariablen(): void
    {
        $idents = ['PositionX', 'PositionY', 'Blickrichtung'];
        if (!$this->ReadPropertyBoolean('PositionVariablen')) {
            foreach ($idents as $ident) {
                if ($this->hatVariable($ident)) {
                    $this->MaintainVariable($ident, '', VARIABLETYPE_FLOAT, '', 0, false);
                }
            }
            return;
        }
        $karte = $this->karteAngezeigt();
        $g = $karte['geometrie'] ?? null;
        $rob = $karte['roboter'] ?? null;
        if (!is_array($g) || ($g['art'] ?? '') !== 'raster' || (int)($g['raster'] ?? 0) <= 0 || !is_array($rob) || !isset($rob['x'], $rob['y'])) {
            return;
        }
        $werte = [
            'PositionX'     => round((float)$rob['x'] / 100 * (int)$g['b'] * (int)$g['raster'] / 1000, 2),
            'PositionY'     => round((float)$rob['y'] / 100 * (int)$g['h'] * (int)$g['raster'] / 1000, 2),
            'Blickrichtung' => (((int)($rob['winkel'] ?? 0)) % 360 + 360) % 360,
        ];
        foreach ($werte as $ident => $wert) {
            if (!$this->hatVariable($ident)) {
                $int = $ident === 'Blickrichtung';
                $this->MaintainVariable($ident, RoboHubText::t(['PositionX' => 'Position X', 'PositionY' => 'Position Y', 'Blickrichtung' => 'Heading'][$ident]),
                    $int ? VARIABLETYPE_INTEGER : VARIABLETYPE_FLOAT,
                    ['PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION, 'SUFFIX' => $int ? '°' : ' m', 'DIGITS' => $int ? 0 : 2],
                    ['PositionX' => 43, 'PositionY' => 44, 'Blickrichtung' => 45][$ident], true);
            }
            if ($this->GetValue($ident) !== $wert) {
                $this->SetValue($ident, $wert);
            }
        }
    }

    /**
     * Option BildMedium: Produktbild (eigenes Bild vor Herstellerbild, wie in der Kachel) als Medienobjekt „Produktbild"
     * (Ident ProduktBild) unter dem Roboter — für IPSView-Bildelemente (Forum alsk1 144636/216). Neu laden nur, wenn sich
     * die Adresse ändert oder das Objekt fehlt; nach einem Fehlschlag frühestens nach einer Stunde wieder (Abruf ruft das
     * bei jedem Datensatz auf). Ausgeschaltet → eigenes Objekt entfernen. $sofort: nach Formular-Änderung gleich versuchen.
     */
    private function produktBildPlanen(bool $sofort): void
    {
        $mid = @IPS_GetObjectIDByIdent('ProduktBild', $this->InstanceID);
        $da = $mid !== false && IPS_MediaExists((int)$mid);
        if (!$this->ReadPropertyBoolean('BildMedium')) {
            $this->SetTimerInterval('ProduktBild', 0);
            if ($da) {
                IPS_DeleteMedia((int)$mid, true);
            }
            if ($this->ReadAttributeString('BildMediumQuelle') !== '') {
                $this->WriteAttributeString('BildMediumQuelle', '');
            }
            return;
        }
        $url = $this->kachelBild();
        if ($url === '' || ($da && $url === $this->ReadAttributeString('BildMediumQuelle'))) {
            return;
        }
        if ($sofort) {
            $this->SetBuffer('ProduktBildFehler', '');
        } elseif (time() - (int)$this->GetBuffer('ProduktBildFehler') < 3600) {
            return;
        }
        if ($this->GetTimerInterval('ProduktBild') === 0) {
            $this->SetTimerInterval('ProduktBild', 1000);
        }
    }

    /** Ergebnis des letzten Produktbild-Abrufs als Formularzeile (alsk1 144636/220: „erscheint nicht“ ohne Hinweis). */
    private function produktBildStandText(): string
    {
        $url = $this->kachelBild();
        if ($url === '') {
            return RoboHubText::t('Status: no product image is known for this robot — enter an own image address above.');
        }
        $s = json_decode((string)$this->ReadAttributeString('ProduktBildStand'), true);
        if (!is_array($s) || (string)($s['url'] ?? '') !== $url) {
            return RoboHubText::t('Status: not loaded yet (%s).', $url);
        }
        $wann = date('d.m.Y H:i', (int)($s['t'] ?? 0));
        if (!empty($s['ok'])) {
            return RoboHubText::t('Status: loaded on %s (%s, %s KB).', $wann, strtoupper((string)($s['endung'] ?? '')), (string)($s['kb'] ?? 0));
        }
        $g = (array)($s['grund'] ?? ['', '']);
        return RoboHubText::t('Status: not loaded on %s — %s. Address: %s', $wann, RoboHubText::t((string)($g[0] ?? ''), (string)($g[1] ?? '')), $url);
    }

    private function produktBildSchreiben(): void
    {
        if (!$this->ReadPropertyBoolean('BildMedium')) {
            return;
        }
        $url = $this->kachelBild();
        if ($url === '') {
            return;
        }
        $daten = @Sys_GetURLContentEx($url, ['Timeout' => 10000]);
        $endung = is_string($daten) && strlen($daten) <= self::BILD_MAX_BYTES ? self::bildEndung($daten) : null;
        if ($endung === null) {
            $this->SetBuffer('ProduktBildFehler', (string)time());
            if (!is_string($daten) || $daten === '') {
                $grund = ['No response from the image address', ''];
            } elseif (strlen($daten) > self::BILD_MAX_BYTES) {
                $grund = ['Image larger than 5 MB (%s KB)', (string)round(strlen($daten) / 1024)];
            } else {
                // Anfang der Antwort zeigen (z. B. „<svg", „<html") — macht ein fremdes Format erkennbar.
                $grund = ['Not a PNG, JPEG, GIF or WebP image (starts with "%s")', substr((string)preg_replace('/[^\x20-\x7E]/', '·', substr($daten, 0, 24)), 0, 24)];
            }
            $this->WriteAttributeString('ProduktBildStand', (string)json_encode(['t' => time(), 'ok' => false, 'grund' => $grund, 'url' => $url]));
            $this->SendDebug('Produktbild', 'nicht geladen (' . vsprintf($grund[0], [$grund[1]]) . '): ' . $url, 0);
            return;
        }
        $datei = 'media/robohub-bild-' . $this->InstanceID . '.' . $endung;
        $mid = @IPS_GetObjectIDByIdent('ProduktBild', $this->InstanceID);
        if ($mid === false || !IPS_MediaExists((int)$mid)) {
            $mid = IPS_CreateMedia(MEDIATYPE_IMAGE);
            IPS_SetParent($mid, $this->InstanceID);
            IPS_SetIdent($mid, 'ProduktBild');
            IPS_SetName($mid, RoboHubText::t('Product image'));
            IPS_SetPosition($mid, 91);
            IPS_SetMediaCached($mid, true);
            IPS_SetMediaFile($mid, $datei, false);
            $this->SendDebug('Produktbild', 'Medienobjekt ' . $mid . ' angelegt', 0);
        } elseif ((string)(IPS_GetMedia((int)$mid)['MediaFile'] ?? '') !== $datei) {
            IPS_SetMediaFile((int)$mid, $datei, false);   // anderes Format (z. B. eigenes JPEG statt Hersteller-PNG)
        }
        IPS_SetMediaContent((int)$mid, base64_encode($daten));
        $this->WriteAttributeString('BildMediumQuelle', $url);
        $this->WriteAttributeString('ProduktBildStand', (string)json_encode(['t' => time(), 'ok' => true, 'endung' => $endung, 'kb' => max(1, (int)round(strlen($daten) / 1024)), 'url' => $url]));
        $this->SetBuffer('ProduktBildFehler', '');
        $this->SendDebug('Produktbild', strlen($daten) . ' Bytes (' . $endung . ') aus ' . $url, 0);
    }

    /** Karte als PNG ins eigene Medienobjekt „Karte" (Ident KarteBild) schreiben. */
    private function kartenBildSchreiben(): void
    {
        if (!$this->ReadPropertyBoolean('KarteMedium')) {
            return;
        }
        $karte = $this->karteAngezeigt();
        if ((string)($karte['bild'] ?? '') === '') {
            return;
        }
        foreach ((array)($karte['marken'] ?? []) as $i => $m) {
            $karte['marken'][$i]['name'] = RoboHubText::raum((string)($m['name'] ?? ''));
        }
        $png = RoboHubKartenMedium::bild($karte, $this->ReadPropertyBoolean('KarteNamen'));
        if ($png === null) {
            return;
        }
        $mid = @IPS_GetObjectIDByIdent('KarteBild', $this->InstanceID);
        if ($mid === false || !IPS_MediaExists((int)$mid)) {
            $mid = IPS_CreateMedia(MEDIATYPE_IMAGE);
            IPS_SetParent($mid, $this->InstanceID);
            IPS_SetIdent($mid, 'KarteBild');
            IPS_SetName($mid, RoboHubText::t('Map'));
            IPS_SetPosition($mid, 90);
            IPS_SetMediaCached($mid, true);
            IPS_SetMediaFile($mid, 'media/robohub-karte-' . $this->InstanceID . '.png', false);
            $this->SendDebug('Karte', 'Medienobjekt ' . $mid . ' angelegt', 0);
        }
        IPS_SetMediaContent((int)$mid, base64_encode($png));
        if (!function_exists('imagecreatefromstring')) {
            $this->SendDebug('Karte', 'PHP ohne GD: Medienobjekt zeigt das Kartenbild ohne Weg, Station, Roboter und Namen', 0);
        }
    }

    // =================================================================
    // Hindernisfotos (0.64.0, PN mik 144995/33+38): „Zuletzt erkannt“ in der Kachel, neuestes Foto als Medienobjekt
    // =================================================================

    /**
     * Hindernisliste aus dem Live-Rahmen: neue Einträge (neueste zuerst, höchstens HINDERNISSE_MAX) mit Foto holen,
     * verkleinert ins Attribut „Hindernisse“, Originale in den Puffern „HindernisFoto0…“. Nur, wenn Kachel-Abschnitt oder
     * Medienobjekt eingeschaltet sind. Ein Eintrag, dessen Foto dreimal nicht kam, wird nicht mehr versucht.
     */
    private function hindernisseVerarbeiten(array $liste): void
    {
        if (!$this->ReadPropertyBoolean('KachelHindernisse') && !$this->ReadPropertyBoolean('HindernisMedium')) {
            return;
        }
        $alt = json_decode($this->ReadAttributeString('Hindernisse'), true) ?: [];
        $bekannt = array_column($alt, 'id');
        $fehl = json_decode($this->GetBuffer('HindernisFehl'), true) ?: [];
        $neu = [];
        foreach (array_slice($liste, 0, self::HINDERNISSE_MAX) as $h) {
            $id = (string)($h['id'] ?? '');
            if ($id !== '' && !in_array($id, $bekannt, true) && (int)($fehl[$id] ?? 0) < 3) {
                $neu[] = $h;
            }
        }
        if ($neu === []) {
            return;
        }
        $antwort = $this->frageKonto(['Aktion' => 'hindernisFotos', 'Geraet' => $this->ReadPropertyString('GeraetID'),
            'Liste' => $neu, 'Schluessel' => $this->GetBuffer('FotoSchluessel')]);
        if (!$antwort['ok']) {
            $this->SendDebug('Hindernisfotos', (string)$antwort['fehler'], 0);
            return;
        }
        $d = (array)$antwort['daten'];
        if ((string)($d['schluessel'] ?? '') !== '') {
            $this->SetBuffer('FotoSchluessel', (string)$d['schluessel']);
        }
        $voll = $this->hindernisPufferLesen();
        foreach ($neu as $h) {
            $id = (string)$h['id'];
            $b64 = (string)($d['fotos'][$id] ?? '');
            $jpeg = $b64 !== '' ? (string)base64_decode($b64) : '';
            if ($jpeg === '') {
                $fehl[$id] = (int)($fehl[$id] ?? 0) + 1;
                continue;
            }
            $voll[$id] = $b64;
            $alt[] = ['id' => $id, 'typ' => (int)($h['typ'] ?? 0), 'art' => (string)($h['art'] ?? 'Obstacle'), 'zeit' => (int)($h['zeit'] ?? 0),
                'datei' => (string)($h['datei'] ?? ''), 'schluessel' => (string)($h['schluessel'] ?? ''), 'klein' => self::vorschauBild($jpeg)];
        }
        usort($alt, fn ($a, $b) => [(int)$b['zeit'], (string)$b['id']] <=> [(int)$a['zeit'], (string)$a['id']]);
        $alt = array_slice($alt, 0, self::HINDERNISSE_MAX);
        $voll = array_intersect_key($voll, array_flip(array_column($alt, 'id')));
        $this->WriteAttributeString('Hindernisse', (string)json_encode($alt));
        $this->hindernisPufferSchreiben($voll);
        $this->SetBuffer('HindernisFehl', (string)json_encode(array_slice($fehl, -50, null, true)));
        $this->hindernisMedium($voll);
        $this->kachelAktualisieren();
    }

    /** Gepufferte Originalfotos: id => base64. */
    private function hindernisPufferLesen(): array
    {
        $aus = [];
        for ($i = 0; $i < self::HINDERNISSE_MAX; $i++) {
            $teile = explode('|', $this->GetBuffer('HindernisFoto' . $i), 2);
            if (count($teile) === 2 && $teile[0] !== '') {
                $aus[$teile[0]] = $teile[1];
            }
        }
        return $aus;
    }

    /**
     * Originalfotos puffern, je Foto ein eigener Puffer (Forum power1625 144636/275): Symcon warnt ab 256 kB je Puffer, kürzt ab
     * 512 kB und leert ab 1024 kB je Instanz alles. Größere Fotos werden dafür verkleinert; geht das nicht, bleiben sie ungepuffert
     * und kommen beim Antippen noch einmal vom Roboter.
     */
    private function hindernisPufferSchreiben(array $voll): void
    {
        $gemerkt = array_map('strval', array_column(json_decode($this->ReadAttributeString('Hindernisse'), true) ?: [], 'id'));
        for ($i = 0; $i < self::HINDERNISSE_MAX; $i++) {
            $id = $gemerkt[$i] ?? '';
            $b64 = $id !== '' ? self::fotoFuerPuffer((string)($voll[$id] ?? '')) : '';
            $neu = $b64 !== '' ? $id . '|' . $b64 : '';
            if ($this->GetBuffer('HindernisFoto' . $i) !== $neu) {
                $this->SetBuffer('HindernisFoto' . $i, $neu);
            }
        }
        if ($this->GetBuffer('HindernisVoll') !== '') {
            $this->SetBuffer('HindernisVoll', '');   // bis 0.69.4: alle Fotos in einem Puffer
        }
    }

    /** Hindernisse für Kachel/Seite (ohne Dateiname und Schlüssel). */
    private function kachelHindernisse(): array
    {
        $aus = [];
        foreach (json_decode($this->ReadAttributeString('Hindernisse'), true) ?: [] as $h) {
            $aus[] = ['id' => (string)$h['id'], 'art' => RoboHubText::t((string)$h['art']), 'zeit' => (int)$h['zeit'],
                'klein' => 'data:image/jpeg;base64,' . (string)$h['klein']];
        }
        return $aus;
    }

    /** Originalfoto (data-URI) zu einem gemerkten Hindernis: aus dem Puffer, sonst noch einmal vom Roboter. */
    private function hindernisFotoVoll(string $id): ?string
    {
        $eintrag = null;
        foreach (json_decode($this->ReadAttributeString('Hindernisse'), true) ?: [] as $h) {
            if ((string)$h['id'] === $id) {
                $eintrag = $h;
            }
        }
        if ($eintrag === null) {
            return null;   // nur gemerkte Hindernisse (Positivliste)
        }
        $voll = $this->hindernisPufferLesen();
        $b64 = (string)($voll[$id] ?? '');
        if ($b64 === '') {
            $antwort = $this->frageKonto(['Aktion' => 'hindernisFotos', 'Geraet' => $this->ReadPropertyString('GeraetID'),
                'Liste' => [$eintrag], 'Schluessel' => $this->GetBuffer('FotoSchluessel')]);
            if (!$antwort['ok']) {
                $this->SendDebug('Hindernisfotos', (string)$antwort['fehler'], 0);
                return null;
            }
            $b64 = (string)($antwort['daten']['fotos'][$id] ?? '');
            if ((string)($antwort['daten']['schluessel'] ?? '') !== '') {
                $this->SetBuffer('FotoSchluessel', (string)$antwort['daten']['schluessel']);
            }
            if ($b64 === '') {
                return null;
            }
            $voll[$id] = $b64;
            $this->hindernisPufferSchreiben($voll);
        }
        return 'data:image/jpeg;base64,' . $b64;
    }

    /** Option HindernisMedium: neuestes Hindernisfoto als Medienobjekt „Hindernisfoto“ (Ident HindernisBild); aus → entfernen. */
    private function hindernisMedium(array $frisch = []): void
    {
        $mid = @IPS_GetObjectIDByIdent('HindernisBild', $this->InstanceID);
        $da = $mid !== false && IPS_MediaExists((int)$mid);
        if (!$this->ReadPropertyBoolean('HindernisMedium')) {
            if ($da) {
                IPS_DeleteMedia((int)$mid, true);
            }
            return;
        }
        $liste = json_decode($this->ReadAttributeString('Hindernisse'), true) ?: [];
        $id = (string)($liste[0]['id'] ?? '');
        if ($id === '' || ($da && $this->ReadAttributeString('HindernisMediumId') === $id)) {
            return;
        }
        // Gerade geholtes Original, sonst aus dem Puffer, nach einem Neustart noch einmal vom Roboter.
        $b64 = (string)($frisch[$id] ?? '');
        if ($b64 === '') {
            $uri = $this->hindernisFotoVoll($id);
            if ($uri === null) {
                return;
            }
            $b64 = substr($uri, strlen('data:image/jpeg;base64,'));
        }
        if (!$da) {
            $mid = IPS_CreateMedia(MEDIATYPE_IMAGE);
            IPS_SetParent($mid, $this->InstanceID);
            IPS_SetIdent($mid, 'HindernisBild');
            IPS_SetName($mid, RoboHubText::t('Obstacle photo'));
            IPS_SetPosition($mid, 92);
            IPS_SetMediaCached($mid, true);
            IPS_SetMediaFile($mid, 'media/robohub-hindernis-' . $this->InstanceID . '.jpg', false);
            $this->SendDebug('Hindernisfotos', 'Medienobjekt ' . $mid . ' angelegt', 0);
        }
        IPS_SetMediaContent((int)$mid, $b64);
        $this->WriteAttributeString('HindernisMediumId', $id);
    }

    /** Gewählte Kartendrehung (0/90/180/270° im Uhrzeigersinn). */
    private function karteDrehung(): int
    {
        $grad = $this->ReadPropertyInteger('KarteDrehung');
        return in_array($grad, [90, 180, 270], true) ? $grad : 0;
    }

    /** Attribut „Karte" so, wie es angezeigt wird (gedreht); das Attribut selbst bleibt immer ungedreht. */
    private function karteAngezeigt(): array
    {
        $karte = json_decode((string)$this->ReadAttributeString('Karte'), true);
        return is_array($karte) ? RoboHubKartenbild::gedreht($karte, $this->karteDrehung()) : [];
    }

    private function kachelKarte(): ?array
    {
        if (!$this->ReadPropertyBoolean('KarteZeigen')) {
            return null;
        }
        $karte = $this->karteAngezeigt();
        if ((string)($karte['bild'] ?? '') === '') {
            return null;
        }
        unset($karte['geometrie']);
        foreach ((array)($karte['marken'] ?? []) as $i => $m) {
            $karte['marken'][$i]['name'] = RoboHubText::raum((string)($m['name'] ?? ''));
        }
        return $karte;
    }
}
