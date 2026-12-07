<?php

declare(strict_types=1);

abschnitt('Eureka: Gesamtkarte, bestätigte Raumgeometrie und native Mehrraumauswahl');

$mapRaster = pack('C*', 170, 1, 1, 100, 2, 2, 0, 1, 99, 102, 2, 2);
$mapAntwort = static function (string $raster, array $felder = [], string $kopf = 'info_map 0 0 0 5 1'): array {
    return ['status' => 200, 'response' => json_encode($felder + [
        'errorCode' => '0', 'houseId' => '3', 'floorName' => 'Fixture-Etage',
        'data' => $kopf . ' ' . base64_encode(gzcompress($raster)),
    ], JSON_THROW_ON_ERROR)];
};
$mapLesen = static fn(array $antwort, int $etage = 3, bool $bild = false): array =>
    RoboHubEurekaGesamtkarte::lesen($antwort, 'fixture-e20', $etage, $bild);
$grundkarte = $mapLesen($mapAntwort($mapRaster), 3, true);
check('AA-Raster identifiziert ausschließlich vorhandene Raumlabels und erzeugt PNG-Vorschauen',
    array_keys($grundkarte['geometrie']) === [1, 2] && $grundkarte['labels'] === [1, 2] &&
    str_starts_with($grundkarte['bild'], 'data:image/png;base64,') &&
    str_starts_with($grundkarte['vorschau'], 'data:image/png;base64,'));
$kosmetik = substr_replace($mapRaster, chr(159), 3, 1);
$kosmetik[8] = chr(255);
$kosmetik[9] = chr(0);
$polster = (substr($mapRaster, 0, 6) . chr(0)) . (substr($mapRaster, 6, 6) . chr(0));
check('Änderungen an Wand, Hintergrund oder äußerem Kartenrand bewahren die absoluten Raumgrenzen',
    $mapLesen($mapAntwort($kosmetik))['ansicht'] === $grundkarte['ansicht'] &&
    $mapLesen($mapAntwort($polster, [], 'info_map 0 0 0 6 1'))['ansicht'] === $grundkarte['ansicht']);
$geteilt = substr_replace($mapRaster, chr(3), 2, 1);
$vereint = str_replace(chr(2), chr(1), $mapRaster);
$verschoben = $mapLesen($mapAntwort($mapRaster, [], 'info_map 0 1 0 6 1'));
$vertauscht = $mapLesen($mapAntwort(strtr($mapRaster, chr(1) . chr(2), chr(2) . chr(1))));
$andereEtage = $mapLesen($mapAntwort($mapRaster, ['houseId' => '4']), 4);
$freigaben = RoboHubEurekaGesamtkarte::zuordnung($grundkarte, []);
foreach ([1 => 'Fixture Nord', 2 => 'Fixture Süd'] as $label => $name) {
    $freigaben = RoboHubEurekaGesamtkarte::bestaetigen($grundkarte, $freigaben, $freigaben['ansicht'], $label, $name);
}
$raeumeNach = static fn(array $karte): array =>
    array_keys(RoboHubEurekaGesamtkarte::zuordnung($karte, $freigaben)['raeume']);
check('Teilung entzieht die geänderte Freigabe und lässt den unveränderten Raum bestehen',
    $raeumeNach($mapLesen($mapAntwort($geteilt))) === [2]);
check('Zusammenführung, wiederverwendete Raum-IDs, versetzte Geometrie und Etagenwechsel entziehen alte Freigaben',
    $raeumeNach($mapLesen($mapAntwort($vereint))) === [] && $raeumeNach($vertauscht) === [] &&
    $raeumeNach($verschoben) === [] && $raeumeNach($andereEtage) === []);
check('Alte Formularbindung, unbekanntes Raumlabel und doppelter Name können keine Freigabe setzen',
    $abgelehnt(fn() => RoboHubEurekaGesamtkarte::bestaetigen($verschoben, $freigaben, str_repeat('0', 64), 1, 'Name')) &&
    $abgelehnt(fn() => RoboHubEurekaGesamtkarte::bestaetigen($grundkarte, $freigaben, $freigaben['ansicht'], 3, 'Name')) &&
    $abgelehnt(fn() => RoboHubEurekaGesamtkarte::bestaetigen($grundkarte, $freigaben, $freigaben['ansicht'], 1, 'Fixture Süd')));
foreach ([
    'fehlende houseId' => $mapAntwort($mapRaster, ['houseId' => null]),
    'andere houseId' => $mapAntwort($mapRaster, ['houseId' => '2']),
    'mehrdeutige houseId' => $mapAntwort($mapRaster, ['houseId' => '03']),
    'fremde Gerätekennung' => $mapAntwort($mapRaster, ['deviceId' => 'fixture-fremd']),
    'Cloud-Ablehnung' => $mapAntwort($mapRaster, ['errorCode' => 3102]),
    'HTTP-Ablehnung' => ['status' => 403, 'response' => ''],
    'doppelte JSON-Schlüssel' => ['status' => 200, 'response' => '{"houseId":3,' . substr($mapAntwort($mapRaster)['response'], 1)],
    'falsche Rasterlänge' => $mapAntwort(substr($mapRaster, 1)),
    'fehlende AA-Kennung' => $mapAntwort(chr(0) . substr($mapRaster, 1)),
    'kein Raumlabel' => $mapAntwort(chr(170) . str_repeat(chr(0), 11)),
    'unbekannte Pixelkodierung' => $mapAntwort(substr_replace($mapRaster, chr(27), 1, 1)),
    'falsches Format' => $mapAntwort($mapRaster, [], 'map_zone 0 0 0 5 1'),
    'ungültige Dimensionen' => $mapAntwort($mapRaster, [], 'info_map 0 0 0 2000 1'),
    'zweiter komprimierter Datenstrom' => $mapAntwort($mapRaster, ['data' => 'info_map 0 0 0 5 1 ' .
        base64_encode(gzcompress($mapRaster) . gzcompress($mapRaster))]),
] as $fall => $fixture) {
    check('Gesamtkarte sperrt ' . $fall, $abgelehnt(fn() => $mapLesen($fixture)));
}

// Synthetische Rechtecke mit getrennten Komponenten, stabilen Grenzen
// und Änderungen entlang einzelner Rasterzeilen.
$breite = 300;
$hoehe = 190;
$setzeZellen = static function (string &$raster, int $x, int $y, int $w, int $h, int $wert) use ($breite): void {
    for ($zeile = $y; $zeile < $y + $h; $zeile++) {
        $raster = substr_replace($raster, str_repeat(chr($wert), $w), $zeile * $breite + $x, $w);
    }
};
$vorReinigung = "\xaa" . str_repeat("\0", $breite * $hoehe - 1);
foreach ([
    [8, 95, 56, 72, 1], [70, 99, 5, 15, 1],
    [85, 60, 96, 90, 2], [185, 75, 12, 24, 2], [190, 62, 3, 2, 2], [98, 155, 1, 1, 2],
    [9, 7, 68, 82, 3], [92, 16, 75, 20, 4], [150, 41, 1, 1, 4], [205, 40, 75, 58, 5],
    [92, 80, 73, 1, 99], [125, 102, 5, 1, 0], [120, 35, 14, 1, 99], [32, 90, 55, 1, 0],
] as $rechteck) {
    $setzeZellen($vorReinigung, ...$rechteck);
}
$nachReinigung = $vorReinigung;
foreach ([
    [92, 80, 73, 1, 2], [125, 102, 5, 1, 2], [105, 117, 7, 1, 99],
    [120, 35, 14, 1, 4], [110, 16, 17, 1, 99], [32, 90, 55, 1, 99],
] as $rechteck) {
    $setzeZellen($nachReinigung, ...$rechteck);
}
$grossAntwort = static fn(string $raster, array $felder = []): array =>
    $mapAntwort($raster, $felder, 'info_map 0 -30 11 269 200');
$altKarte = $mapLesen($grossAntwort($vorReinigung));
$neuKarte = $mapLesen($grossAntwort($nachReinigung));
$stand = RoboHubEurekaGesamtkarte::zuordnung($altKarte, []);
foreach (range(1, 5) as $label) {
    $stand = RoboHubEurekaGesamtkarte::bestaetigen($altKarte, $stand, $stand['ansicht'], $label, "Raum $label");
}
$legacy = $stand;
unset($legacy['referenz']);
$migriert = RoboHubEurekaGesamtkarte::zuordnung($altKarte, $legacy);
$nachAbruf = RoboHubEurekaGesamtkarte::zuordnung($neuKarte, $migriert);
check('Legacy-Raumfreigaben übernehmen die Referenz bei exakter Übereinstimmung ohne Neuauswahl',
    $migriert === $stand && RoboHubEurekaGesamtkarte::auswahl($migriert) === RoboHubEurekaGesamtkarte::auswahl($legacy));
check('Kartenaktualisierung mit örtlich begrenzten Zelländerungen erhält alle fünf Freigaben und die Auswahlbindung',
    $altKarte['geometrie'][2] !== $neuKarte['geometrie'][2] && $altKarte['geometrie'][4] !== $neuKarte['geometrie'][4] &&
    $nachAbruf === $stand && RoboHubEurekaGesamtkarte::zuordnung($altKarte, $nachAbruf) === $stand);
$groessererAusschnitt = implode('', array_map(static fn(string $zeile): string => "\0" . $zeile, str_split($nachReinigung, $breite)));
$groessererAusschnitt[0] = "\xaa";
$groessererAusschnitt[1] = "\0";
check('Geänderter Rasterursprung und breiterer Ausschnitt behalten die absoluten Positionen der Raumzellen',
    RoboHubEurekaGesamtkarte::zuordnung(
        $mapLesen($mapAntwort($groessererAusschnitt, [], 'info_map 0 -31 11 269 200')), $stand
    ) === $stand);
$schnitt = $zusammen = $neuLabel = $idWechsel = $gleichstand = $vorReinigung;
$setzeZellen($schnitt, 139, 60, 1, 90, 99);
$setzeZellen($zusammen, 181, 85, 4, 1, 2);
$setzeZellen($neuLabel, 85, 60, 20, 90, 6);
$setzeZellen($idWechsel, 92, 78, 20, 6, 4);
$setzeZellen($gleichstand, 86, 62, 94, 40, 0);
$setzeZellen($gleichstand, 86, 109, 94, 41, 0);
foreach ([
    'Schnitt durch einen Raum bei gleicher ID' => [$grossAntwort($schnitt), [1, 3, 4, 5]],
    'Verbindung zuvor getrennter Raumteile' => [$grossAntwort($zusammen), [1, 3, 4, 5]],
    'Teilung mit zusätzlicher Raum-ID' => [$grossAntwort($neuLabel), [1, 3, 4, 5]],
    'Zellen wechseln zu einer anderen bestehenden ID' => [$grossAntwort($idWechsel), [1, 3, 5]],
    'Komponente verliert die Mehrheit ihrer Zellen bei gleicher Ausdehnung' => [$grossAntwort($gleichstand), [1, 3, 4, 5]],
    'neue Karten-ID auf derselben Etage' => [$grossAntwort($vorReinigung, ['mapId' => 'ersetzte-karte']), []],
] as $fall => [$antwort, $verbleibend]) {
    $abweichend = RoboHubEurekaGesamtkarte::zuordnung($mapLesen($antwort), $nachAbruf);
    check("$fall entzieht betroffene Freigaben und wechselt die Auswahlbindung",
        array_keys($abweichend['raeume']) === $verbleibend &&
        RoboHubEurekaGesamtkarte::auswahl($abweichend) !== RoboHubEurekaGesamtkarte::auswahl($stand));
}

// Synthetische Komponenten mit mehrheitlicher Überlappung. Zwei Räume
// verlieren isolierte Randpunkte, einer davon wechselt zum angrenzenden Label.
$vorZweitemLauf = str_replace(chr(4), "\0", $nachReinigung);
$setzeZellen($vorZweitemLauf, 204, 43, 1, 1, 2);
$setzeZellen($vorZweitemLauf, 95, 20, 53, 25, 4);
$nachZweitemLauf = $vorZweitemLauf;
$setzeZellen($vorZweitemLauf, 95, 45, 53, 3, 4);
$setzeZellen($vorZweitemLauf, 95, 48, 5, 1, 4);
$setzeZellen($vorZweitemLauf, 169, 35, 1, 1, 4);
$setzeZellen($nachZweitemLauf, 148, 20, 8, 25, 4);
$setzeZellen($nachZweitemLauf, 95, 19, 38, 1, 4);
$setzeZellen($nachZweitemLauf, 204, 43, 1, 1, 5);
$setzeZellen($nachZweitemLauf, 98, 155, 1, 1, 0);
$setzeZellen($nachZweitemLauf, 9, 100, 1, 1, 99);
$zweitAlt = $mapLesen($grossAntwort($vorZweitemLauf));
$zweitNeu = $mapLesen($grossAntwort($nachZweitemLauf));
$zweitStand = RoboHubEurekaGesamtkarte::zuordnung($zweitAlt, []);
foreach (range(1, 5) as $label) {
    $zweitStand = RoboHubEurekaGesamtkarte::bestaetigen($zweitAlt, $zweitStand, $zweitStand['ansicht'], $label, "Raum $label");
}
check('Geänderte Extrema und isolierte Randlabels lassen beim zweiten Lauf alle fünf Raumfreigaben bestehen',
    $zweitAlt['grenzen'][2] !== $zweitNeu['grenzen'][2] && $zweitAlt['grenzen'][4] !== $zweitNeu['grenzen'][4] &&
    RoboHubEurekaGesamtkarte::zuordnung($zweitNeu, $zweitStand) === $zweitStand);
$abgetrennt = $vorZweitemLauf;
$setzeZellen($abgetrennt, 120, 20, 1, 28, 99);
$restNachSchnitt = array_keys(RoboHubEurekaGesamtkarte::zuordnung($mapLesen($grossAntwort($abgetrennt)), $zweitStand)['raeume']);
check('Durchtrennte zusammenhängende Flächen werden auch mit Randartefakten weiterhin erkannt',
    $restNachSchnitt === [1, 2, 3, 5], json_encode($restNachSchnitt));

putenv('ROBOHUB_EUREKA_PARTITION_TOKEN');
$gesamt = new EurekaKontotestGeraet(37627);
$gesamt->Create();
$gesamt->props['Modell'] = 'E20 Evo Plus';
$gesamt->props['GeraetID'] = 'fixture-e20';
$gesamt->props['EurekaGesamtkarte'] = true;
$gesamt->parent = $kontoE;
$gesamt->ApplyChanges();
$kontoE->WriteAttributeString('Buendel', $diagnoseBuendel);
$mapFixture = $mapAntwort($mapRaster);
$mapEtagen = [];
$gesamtCalls = [];
$raumPostAntwort = null;
$mapPosts = $treiberE->steuerPosts;
$partitionsPosts = $treiberE->partitionAbrufe;
$b2Abfragen = 0;
$treiberE->gesamtkarteFixture = static function ($token, $id, $user) use (&$gesamtCalls, &$mapFixture): array {
    $gesamtCalls[] = [$id, $user];
    return $mapFixture;
};
$treiberE->leseFixture = static function ($method, $path, $token, $body, $einmalig)
    use ($treiberE, $leseantwort, $erpAntwort, &$mapEtagen, &$b2Abfragen, &$raumPostAntwort): array {
    if ($path === '/users/self') {
        return $leseantwort(['userId' => 'fixture-user']);
    }
    if ($method === 'GET') {
        return $leseantwort(['deviceId' => 'fixture-e20', 'connected' => true, 'state' => 'charging',
            'batteryLevel' => 73, 'fanLevel' => 3, 'waterLevel' => 2, 'deviceFault' => new stdClass()]);
    }
    $etage = RoboHubEurekaProtokoll::rahmen([0x32, 0x08], 3);
    if (($body['data'] ?? null) === $etage) {
        $b2Abfragen++;
        $aktuell = array_shift($mapEtagen) ?? 3;
        $frame = RoboHubEurekaProtokoll::rahmen([0x32, 0x08, 1, $aktuell, 2, 4, 3], 3);
        return $erpAntwort($frame, str_repeat('f', 32));
    }
    $treiberE->steuerPosts++;
    $treiberE->steuerRahmen[] = $body['data'];
    if ($raumPostAntwort === false) {
        throw new RoboHubFehler('Offline-Fixture: Verbindungsfehler');
    }
    return $raumPostAntwort ?? $leseantwort('');
};
$gesamt->Aktualisieren();
$ansicht = static fn(): string => json_decode($gesamt->ReadAttributeString('EurekaKartenAnsicht'), true)['ansicht'];
check('Automatisches Laden bindet Gesamtkarte und Etage ohne Partition-Token; Formular zeigt die Vorschau',
    $gesamtCalls === [['fixture-e20', 'fixture-user']] && $b2Abfragen === 2 &&
    str_contains($gesamt->GetConfigurationForm(), 'data:image') &&
    $treiberE->partitionAbrufe === $partitionsPosts);
check('Unbestätigtes Raumlabel erscheint weder als Schalter noch als Kachelauswahl und blockiert Skriptstart',
    variable($gesamt->InstanceID, 'EurekaRaumID1') === null &&
    json_decode($kachelFn->invoke($gesamt, false, ''), true)['raeume'] === [] &&
    str_starts_with($gesamt->RaeumeReinigen('1'), '⛔') && $treiberE->steuerPosts === $mapPosts);

$GLOBALS['TEST_ADMIN'] = false;
check('Nur angemeldete Administratoren können einen Namen bestätigen',
    str_contains($gesamt->EurekaRaumBestaetigen(1, 'Fixture Nord', $ansicht()), 'Administrator') && count($gesamtCalls) === 1);
$GLOBALS['TEST_ADMIN'] = true;
$gesamt->EurekaRaumBestaetigen(1, 'Fixture Nord', $ansicht());
$gesamt->EurekaRaumBestaetigen(2, 'Fixture Süd', $ansicht());
$gesamt->RequestAction('Saugstufe', 3);
$gesamt->RequestAction('Wassermenge', 2);
$gesamt->RequestAction('Reinigungsmodus', 2);
$gesamt->RequestAction('Durchgaenge', 2);
$gesamt->RequestAction('EurekaRaumID1', true);
$gesamt->RequestAction('EurekaRaumID2', true);
$mapFixture = $mapAntwort($kosmetik);
check('Bestätigung aktiviert Raumvariable und gemeinsame Kachel',
    variable($gesamt->InstanceID, 'Raum')['action'] && $gesamt->GetValue('EurekaRaumID1') &&
    array_column(json_decode($kachelFn->invoke($gesamt, false, ''), true)['raeume'], 'name') === ['Fixture Nord', 'Fixture Süd']);
$gesamt->RequestAction('EurekaAuswahlReinigen', 1);
check('Native Mehrraumauswahl prüft die aktuelle Karte neu und behält die gemeinsamen Parameter',
    $treiberE->steuerPosts === $mapPosts + 1 &&
    end($treiberE->steuerRahmen) === RoboHubEurekaProtokoll::raumstart(3, 2, [
        ['id' => 1, 'durchgaenge' => 2], ['id' => 2, 'durchgaenge' => 2],
    ]) && !$gesamt->GetValue('EurekaRaumID1') && $treiberE->partitionAbrufe === $partitionsPosts);
$vorherigeAnsicht = $ansicht();
$mapFixture = $mapAntwort($geteilt);
check('Teilung vor dem Start verwirft den Start und entzieht die geänderte Bestätigung bereits im Konto',
    str_starts_with($gesamt->RaeumeReinigen('1'), '⛔') && $treiberE->steuerPosts === $mapPosts + 1);
check('Nach Teilung sind Gerät, Konto, Karte und Status ohne manuellen Abruf aktualisiert',
    $ansicht() === json_decode($kontoE->ReadAttributeString('EurekaKartenFreigaben'), true)[$gesamt->InstanceID]['ansicht'] &&
    array_column(json_decode($gesamt->ReadAttributeString('Karte'), true)['marken'], 'id') === [2] &&
    variable($gesamt->InstanceID, 'EurekaRaumID1') === null && variable($gesamt->InstanceID, 'EurekaRaumID2')['action'] &&
    $gesamt->GetBuffer('EurekaRaumLadefehler') === '' && $gesamt->GetValue('EurekaRaumstatus') ===
        RoboHubText::t('Rooms available for selection.') &&
    str_starts_with($gesamt->EurekaRaumBestaetigen(3, 'Alt', $vorherigeAnsicht), '⛔'));
$gesamt->RequestAction('Raum', 2);
check('Nativer Einzelraumstart verwendet die bestätigte verbleibende ID',
    $treiberE->steuerPosts === $mapPosts + 2 && end($treiberE->steuerRahmen) ===
        RoboHubEurekaProtokoll::raumstart(3, 2, [['id' => 2, 'durchgaenge' => 2]]));
$mapFixture = $mapAntwort($mapRaster, ['houseId' => '4']);
$mapEtagen = [4, 4];
$gesamt->RaeumeLaden();
$mapFixture = $mapAntwort($mapRaster);
$gesamt->RaeumeLaden();
check('Beobachteter Kartenwechsel und Rückkehr reaktivieren alte Raumfreigaben nicht',
    $ansicht() !== $vorherigeAnsicht && variable($gesamt->InstanceID, 'EurekaRaumID2') === null &&
    str_starts_with($gesamt->EurekaRaumBestaetigen(1, 'Alte Karte', $vorherigeAnsicht), '⛔'));
$gesamt->EurekaRaumBestaetigen(1, 'Neu zugeordnet', $ansicht());
$mapEtagen = [3, 4];
check('Etagenwechsel während der Startprüfung blockiert den Versand',
    str_starts_with($gesamt->RaeumeReinigen('1'), '⛔') && $treiberE->steuerPosts === $mapPosts + 2 &&
    json_decode($gesamt->ReadAttributeString('EurekaKartenAnsicht'), true) === [] &&
    json_decode($gesamt->ReadAttributeString('Karte'), true) === [] && variable($gesamt->InstanceID, 'EurekaRaumID1') === null);
$gesamt->RaeumeLaden();
check('Beim Abruf beobachteter Etagenwechsel entzieht frühere Bestätigungen auch nach Rückkehr',
    variable($gesamt->InstanceID, 'EurekaRaumID1') === null);
$gesamt->EurekaRaumBestaetigen(1, 'Nach Rückkehr', $ansicht());
$gesamt->EurekaRaumBestaetigen(0, '', $ansicht());
check('Betreiber kann nach Wiederherstellung alle Namen zurücksetzen, auch bei gleicher Geometrie',
    variable($gesamt->InstanceID, 'EurekaRaumID1') === null && str_starts_with($gesamt->RaeumeReinigen('1'), '⛔'));

$mapFixture = $grossAntwort($vorReinigung);
$gesamt->RaeumeLaden();
foreach (range(1, 5) as $label) {
    $gesamt->EurekaRaumBestaetigen($label, "Raum $label", $ansicht());
}
$alteAuswahl = $ansicht();
$kontoStand = json_decode($kontoE->ReadAttributeString('EurekaKartenFreigaben'), true);
$vorStart = $treiberE->steuerPosts;
$gesamt->RequestAction('EurekaRaumID2', true);
$gesamt->RequestAction('EurekaRaumID4', true);
$mapFixture = $grossAntwort($nachReinigung);
$gesamt->RequestAction('EurekaAuswahlReinigen', 1);
check('Reinigungsbedingte Wandänderungen lassen im normalen Gerätepfad den nächsten Raumstart zu',
    $treiberE->steuerPosts === $vorStart + 1 &&
    end($treiberE->steuerRahmen) === RoboHubEurekaProtokoll::raumstart(3, 2, [
        ['id' => 2, 'durchgaenge' => 2], ['id' => 4, 'durchgaenge' => 2],
    ]) && $ansicht() === $alteAuswahl && json_decode($kontoE->ReadAttributeString('EurekaKartenFreigaben'), true) === $kontoStand);

// Produktiver Legacy-Fehlerstand: Das Konto hat schon zwei Bestätigungen
// entzogen, während die Geräteansicht noch die vorherigen Namen enthält.
$altFreigaben = &$kontoStand[$gesamt->InstanceID];
unset($altFreigaben['referenz'], $altFreigaben['raeume'][2], $altFreigaben['raeume'][4]);
$altFreigaben['ansicht'] = str_repeat('b', 64);
$altFreigaben['kartengeometrie'] = $neuKarte['ansicht'];
unset($altFreigaben);
$kontoE->WriteAttributeString('EurekaKartenFreigaben', json_encode($kontoStand, JSON_THROW_ON_ERROR));
$gesamt->RaeumeLaden();
check('Bereits entzogene Bestätigungen bleiben mit ihren Namen als Vorschläge erhalten und sperren den Start',
    variable($gesamt->InstanceID, 'EurekaRaumID2') === null &&
    str_contains(json_encode(json_decode($gesamt->GetConfigurationForm(), true), JSON_UNESCAPED_UNICODE), '2 · Raum 2 · Bestätigung offen') &&
    str_starts_with($gesamt->RaeumeReinigen('2'), '⛔') && $treiberE->steuerPosts === $vorStart + 1);
foreach ([2, 4] as $label) {
    $gesamt->EurekaRaumBestaetigen($label, '', $ansicht());
}
check('Die Vorschläge lassen sich ohne erneute Namenseingabe auf der aktuellen Karte bestätigen',
    array_column(json_decode($kachelFn->invoke($gesamt, false, ''), true)['raeume'], 'name') ===
        ['Raum 1', 'Raum 2', 'Raum 3', 'Raum 4', 'Raum 5']);

$mapFixture = $grossAntwort($vorZweitemLauf);
$gesamt->RaeumeLaden();
$gesamt->EurekaRaumBestaetigen(0, '', $ansicht());
foreach (range(1, 5) as $label) {
    $gesamt->EurekaRaumBestaetigen($label, "Raum $label", $ansicht());
}
$startAnsicht = json_decode($gesamt->ReadAttributeString('EurekaKartenAnsicht'), true);
$startFreigaben = $kontoE->ReadAttributeString('EurekaKartenFreigaben');
$gesamt->RequestAction('EurekaRaumID4', true);
foreach ([$nachZweitemLauf, $vorZweitemLauf, $nachZweitemLauf] as $index => $raster) {
    $mapFixture = $grossAntwort($raster);
    $gesamt->WriteAttributeInteger('RaeumeStand', 0);
    $gesamt->Aktualisieren();
    $aktuell = json_decode($gesamt->ReadAttributeString('EurekaKartenAnsicht'), true);
    check('Automatischer Kartenabruf ' . ($index + 1) . ' aktualisiert das Bild und erhält Auswahl und fünf Bestätigungen',
        $aktuell['partition'] === $startAnsicht['partition'] &&
        ($aktuell['vorschau'] === $startAnsicht['vorschau']) === ($index === 1) &&
        $gesamt->GetValue('EurekaRaumID4') && $gesamt->GetValue('Erreichbar') &&
        $kontoE->ReadAttributeString('EurekaKartenFreigaben') === $startFreigaben);
}

$raumBefunde = static function (): array {
    $praefix = 'Eureka Raumauftrag ';
    $befunde = [];
    foreach ($GLOBALS['LOG'] as $meldung) {
        if (str_starts_with($meldung, $praefix)) {
            $befunde[] = json_decode(substr($meldung, strlen($praefix)), true, 16, JSON_THROW_ON_ERROR);
        }
    }
    return $befunde;
};
$rahmenStimmt = static function (string $rahmen, array $paare): bool {
    $bytes = array_values(unpack('C*', hex2bin($rahmen)));
    return array_slice($bytes, 0, 20) === [0xAA, 40, 0xB8, 0, 0, 0, 0, 0, 0, 2, 0x22, 2, 0, 2, 0, 10, 3, 0, 2, 0] &&
        array_slice($bytes, 20, 20) === array_pad($paare, 20, 0) &&
        count($bytes) === 41 && (array_sum(array_slice($bytes, 1)) & 0xFF) === 0;
};
foreach ([1, 2, 3] as $anzahl) {
    $vorher = $treiberE->steuerPosts;
    $gesamt->RequestAction('Durchgaenge', $anzahl);
    $gesamt->Aktualisieren();
    check("WebFront hält $anzahl Durchgänge über den Statusabruf ohne Steuer-POST",
        $gesamt->GetValue('Durchgaenge') === $anzahl && $treiberE->steuerPosts === $vorher);

    $mapFixture = $grossAntwort($vorZweitemLauf);
    $gesamt->RequestAction('Raum', 4);
    $befunde = $raumBefunde();
    $einzel = end($befunde);
    check("Nativer Einzelraumstart für Raum 4 kodiert $anzahl Durchgänge",
        $treiberE->steuerPosts === $vorher + 1 &&
        $rahmenStimmt(end($treiberE->steuerRahmen), [4, $anzahl]) &&
        $einzel === ['quelle' => 'Raumvariable', 'durchgaenge' => [$anzahl],
            'httpStatus' => 200, 'errorCode' => 0, 'cloudAngenommen' => true]);

    $mapFixture = $grossAntwort($nachZweitemLauf);
    $gesamt->RequestAction('EurekaRaumID4', true);
    $gesamt->RequestAction('EurekaRaumID5', true);
    $gesamt->RequestAction('EurekaAuswahlReinigen', 1);
    $befunde = $raumBefunde();
    $mehrere = end($befunde);
    check("Nativer Mehrraumstart kodiert $anzahl Durchgänge je Raum und übernimmt die frisch geprüfte Karte",
        $treiberE->steuerPosts === $vorher + 2 && $rahmenStimmt(end($treiberE->steuerRahmen), [4, $anzahl, 5, $anzahl]) &&
        $mehrere['quelle'] === 'Raumschalter' && $mehrere['cloudAngenommen'] &&
        $mehrere['durchgaenge'] === [$anzahl, $anzahl] &&
        !$gesamt->GetValue('EurekaRaumID4') && !$gesamt->GetValue('EurekaRaumID5') &&
        $kontoE->ReadAttributeString('EurekaKartenFreigaben') === $startFreigaben &&
        json_decode($gesamt->ReadAttributeString('EurekaKartenAnsicht'), true)['vorschau'] !== $startAnsicht['vorschau']);
}

$gesamt->RequestAction('Durchgaenge', 2);
$gesamt->RequestAction('Raeume', '4,5@' . $startAnsicht['partition']['bindung']);
$befunde = $raumBefunde();
check('Kachel verwendet dieselben zwei Durchgänge pro Raum wie das WebFront',
    $rahmenStimmt(end($treiberE->steuerRahmen), [4, 2, 5, 2]) && end($befunde)['quelle'] === 'Kachel');
check('Skriptwert minus eins übernimmt die Auswahl, ein expliziter Wert überschreibt sie nur für den Auftrag',
    str_starts_with($gesamt->RaeumeReinigenMit('4', 2, 3, -1), '📤') &&
    $rahmenStimmt(end($treiberE->steuerRahmen), [4, 2]) &&
    str_starts_with($gesamt->RaeumeReinigenMit('4', 2, 3, 3), '📤') &&
    $rahmenStimmt(end($treiberE->steuerRahmen), [4, 3]) && $gesamt->GetValue('Durchgaenge') === 2);

$raumPostAntwort = ['status' => 200, 'response' => '{"errorCode":5613,"msg":"unprotokollierter Antworttext"}'];
$vorher = $treiberE->steuerPosts;
$meldung = $gesamt->RaeumeReinigen('4');
$befunde = $raumBefunde();
$abgelehnterPost = end($befunde);
check('Eureka-Ablehnung protokolliert den Rückgabecode und Durchgänge ohne Rohdaten und ohne Wiederholung',
    str_starts_with($meldung, '⛔') && $treiberE->steuerPosts === $vorher + 1 &&
    $rahmenStimmt(end($treiberE->steuerRahmen), [4, 2]) && $abgelehnterPost['durchgaenge'] === [2] &&
    array_keys($abgelehnterPost) === ['quelle', 'durchgaenge', 'httpStatus', 'errorCode', 'cloudAngenommen'] && $abgelehnterPost['httpStatus'] === 200 &&
    $abgelehnterPost['errorCode'] === 5613 && !$abgelehnterPost['cloudAngenommen'] &&
    !str_contains(json_encode($abgelehnterPost, JSON_THROW_ON_ERROR), 'unprotokollierter Antworttext'));
$raumPostAntwort = false;
$meldung = $gesamt->RaeumeReinigen('4');
$befunde = $raumBefunde();
$offenerPost = end($befunde);
check('Transportabbruch hält den POST-Ausgang ohne Herstellerbestätigung und ohne Wiederholung fest',
    str_starts_with($meldung, '⛔') && $treiberE->steuerPosts === $vorher + 2 &&
    $offenerPost['httpStatus'] === null && $offenerPost['errorCode'] === null && !$offenerPost['cloudAngenommen']);
$raumPostAntwort = null;

$mapFixture = $grossAntwort($abgetrennt);
check('Auch eine abgelehnte Formularbestätigung übernimmt die aktualisierte Raumliste',
    str_starts_with($gesamt->EurekaRaumBestaetigen(4, 'Alter Raum', $startAnsicht['ansicht']), '⛔') &&
    variable($gesamt->InstanceID, 'EurekaRaumID4') === null &&
    $ansicht() === json_decode($kontoE->ReadAttributeString('EurekaKartenFreigaben'), true)[$gesamt->InstanceID]['ansicht'] &&
    $gesamt->GetBuffer('EurekaRaumLadefehler') === '');
$anzahlBefunde = count($raumBefunde());
$gesamt->RaeumeReinigen('4');
check('Ein vor Versand ungültiger Raum erzeugt keinen POST-Befund',
    count($raumBefunde()) === $anzahlBefunde && $treiberE->steuerPosts === $vorher + 2);

$treiberE->leseFixture = null;
$treiberE->gesamtkarteFixture = null;
$kontoE->WriteAttributeString('Buendel', $altesBuendel);
putenv($partitionUmgebung === false ? 'ROBOHUB_EUREKA_PARTITION_TOKEN' : 'ROBOHUB_EUREKA_PARTITION_TOKEN=' . $partitionUmgebung);
