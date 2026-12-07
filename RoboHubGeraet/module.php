<?php

declare(strict_types=1);

require_once __DIR__ . '/../libs/RoboHubModell.php';
require_once __DIR__ . '/../libs/RoboHubFormular.php';
require_once __DIR__ . '/../libs/RoboHubKartenbild.php';
require_once __DIR__ . '/../libs/RoboHubKartenMedium.php';
require_once __DIR__ . '/../libs/RoboHubEurekaRaeume.php';
require_once __DIR__ . '/../libs/RoboHubEurekaGesamtkarte.php';
require_once __DIR__ . '/../libs/RoboHubEurekaPartition.php';
require_once __DIR__ . '/../libs/RoboHubEurekaZustand.php';

// ===========================================================================
// RoboHub Roboter — eine Instanz je Saug-/Wisch- oder Mähroboter.
//
// Herstellerneutral: fragt den Zustand zyklisch über die übergeordnete
// Konto-Instanz ab (die den Hersteller-Treiber kennt) und pflegt daraus die
// Variablen nach RoboHubModell. Eine Variable entsteht erst, wenn der Treiber
// für dieses Gerät tatsächlich einen Wert liefert — ein Mäher bekommt so nie
// eine „Staubbeutel"-Variable, ein Sauger nie „Messer".
//
// Bedienung über Aktionsvariablen (WebFront, Kachel, Skript per
// IPS_RequestAction, Ereignisse): „Befehl", „Raum reinigen" und alle
// Einstellungen, für die der Treiber eine Auswahlliste liefert.
// ===========================================================================

class RoboHubGeraet extends IPSModule
{
    use RoboHubFormular;

    public function __construct($InstanceID)
    {
        parent::__construct($InstanceID);
        // Treiber, Modell und Kachel übersetzen über RoboHubText (englische Quelltexte, Deutsch in locale.json).
        RoboHubText::setzen(function (string $text): string {
            return $this->Translate($text);
        });
    }

    private const DATA_ZUM_KONTO = '{CFA82D8B-B9F1-4CAF-BFB7-E898E3690581}';

    // Während einer Reinigung schneller nachsehen als im Ruhezustand.
    private const TAKT_AKTIV_S = 30;
    private const ZUSTAND_KURZ_S = 120;   // kürzer gilt ein Zustand nur als Abstecher („seit" bleibt, lugge 144636/222)

    // Raumliste ändert sich selten (Karte), deshalb nur alle 6 h neu laden.
    private const RAEUME_ALTER_S = 6 * 3600;
    // Zusammenhängender WebFront-Bereich hinter den gemeinsamen Statusvariablen (bis Position 99).
    private const EUREKA_POS_RAUM = 100;
    private const EUREKA_POS_RAUMSTATUS = 101;
    private const EUREKA_POS_DURCHGAENGE = 102;
    private const EUREKA_POS_RAEUME_LADEN = 103;
    private const EUREKA_POS_RAUMSCHALTER = 104;

    private const EUREKA_RAUM_SEMAPHOR = 'RoboHubEureka_Raeume_';

    public function Create()
    {
        parent::Create();

        $this->RegisterPropertyString('GeraetID', '');
        $this->RegisterPropertyString('FormLayout', '[]');   // „Formular: Aufbau" (SUITE.md 3a)
        $this->RegisterPropertyString('Modell', '');
        $this->RegisterPropertyString('Klasse', RoboHubModell::KLASSE_SAUGER);
        $this->RegisterPropertyInteger('Intervall', 120);
        // Eigenständige Seite (IPSView/Browser): Bedienen nur, wenn ausdrücklich
        // erlaubt — die Seite ist ohne Symcon-Anmeldung erreichbar.
        $this->RegisterPropertyBoolean('WebBedienung', false);
        $this->RegisterPropertyBoolean('EurekaGesamtkarte', false);
        $this->RegisterAttributeString('WebSchluessel', '');

        $this->RegisterAttributeString('Raeume', '{}');
        // Eureka: dauerhafte Partitionsidentität; Rasteränderungen sind separat gehasht.
        $this->RegisterAttributeString('EurekaPartition', '');
        $this->RegisterAttributeString('EurekaKartenAnsicht', '{}');
        $this->RegisterAttributeString('EurekaRaumVariablen', '[]');
        $this->RegisterAttributeString('Programme', '{}');   // App-Routinen (ID => Name), bisher nur Roborock
        // Kartenbild für Kachel/Seite: {"bild": data-URI, "marken": [...], "station": {...}|null, "format": b/h}.
        $this->RegisterAttributeString('Karte', '{}');
        $this->RegisterPropertyBoolean('KarteZeigen', true);
        // Raumnamen über dem Kartenbild (Forum power1625 144636/68: in der kleinen Karte sehr dominant).
        $this->RegisterPropertyBoolean('KarteNamen', true);
        // Karte zur Anzeige drehen, 0/90/180/270° im Uhrzeigersinn (Forum alsk1 144636/236: Karte hochkant angelegt).
        $this->RegisterPropertyInteger('KarteDrehung', 0);
        // Karte zusätzlich als Medienobjekt (PNG) — für IPSView-Bildelemente ohne WebView (Forum alsk1 144636/105).
        $this->RegisterPropertyBoolean('KarteMedium', false);
        // Teppichflächen gemustert in der Karte (Forum alsk1 144636/115; liefert bisher nur Roborock).
        $this->RegisterPropertyBoolean('KarteTeppich', false);
        // Roboterposition als Variablen, z. B. für ein Symbol über dem eigenen Grundriss in IPSView (Forum alsk1 144636/134).
        $this->RegisterPropertyBoolean('PositionVariablen', false);
        $this->RegisterAttributeBoolean('TeppichGeladen', false);
        // Verbrauchsteile über eine Variable zurücksetzen, z. B. aus IPSView (Forum alsk1 144636/116).
        $this->RegisterPropertyBoolean('TeilVariable', false);
        $this->RegisterPropertyInteger('Farbschema', 0);   // 0 automatisch, 1 hell, 2 dunkel
        // Fehlermeldungen an Visualisierungen (0.52.0, Forum tobitobsen 144636/171): Liste mit Spalte „Ziel", Ton wie FrigateHub.
        $this->RegisterPropertyString('Meldeziele', '[]');
        $this->RegisterPropertyString('MeldeTon', 'alarm');
        $this->RegisterAttributeString('GemeldeterFehler', '');
        $this->RegisterAttributeString('LetzteStoerung', '');
        $this->RegisterAttributeInteger('LetzteStoerungZeitpunkt', 0);
        $this->RegisterAttributeString('Meldestatus', '');
        $this->RegisterPropertyInteger('Symbole', 0);      // 0 Symcon-Symbole (icons.js), 1 Emojis (Forum Thilo 26.10.2026)
        $this->RegisterPropertyBoolean('EinstellungenZeigen', true);
        // 0.58.0 (Forum mik 144636): Kurzansicht für kleine Kacheln und Abschnitte einzeln ausblendbar.
        // 0.59.4 (PN mik 144995/21): eigenes Produktbild, wenn der Hersteller keins liefert (Dreame Aqua 20 Ultra).
        $this->RegisterPropertyString('EigenesBild', '');
        $this->RegisterPropertyInteger('KachelAnsicht', 0);   // 0 automatisch nach Größe, 1 immer vollständig, 2 immer kurz
        $this->RegisterPropertyBoolean('KurzBefehle', true);
        // 0.60.0 (PN mik 144995/28): Kurzansicht mit Produktbild und Räumen; (Forum alsk1 144636/216) Produktbild als Medienobjekt.
        $this->RegisterPropertyBoolean('KurzBild', false);
        $this->RegisterPropertyBoolean('KurzRaeume', false);
        $this->RegisterPropertyBoolean('BildMedium', false);
        // 0.64.0 (PN mik 144995/38): neuestes Hindernisfoto als Medienobjekt; Liste mit Vorschaubildern für die Kachel.
        $this->RegisterPropertyBoolean('HindernisMedium', false);
        $this->RegisterAttributeString('Hindernisse', '[]');
        $this->RegisterAttributeString('HindernisMediumId', '');
        $this->RegisterAttributeString('BildMediumQuelle', '');
        $this->RegisterAttributeString('ProduktBildStand', '');   // letzter Abruf fürs Formular (alsk1 144636/220)
        // 0.61.0 (PN mik 144995/33): Raumreihenfolge, Knopffarbe, Verbrauchsteile/Details offen, laufende Räume markiert.
        $this->RegisterPropertyInteger('RaumReihenfolge', 0);   // 0 wie vom Roboter, 1 Reinigungsreihenfolge der App, 2 alphabetisch
        $this->RegisterPropertyInteger('KachelFarbe', -1);      // −1 Standardblau
        $this->RegisterPropertyBoolean('TeileOffen', false);
        $this->RegisterPropertyBoolean('DetailsOffen', false);
        $this->RegisterAttributeString('LaufendeRaeume', '');
        // 0.63.0 (PN mik 144995/33, Kamerastream): Kamerabild von außen (z. B. go2rtc vor einem Tencent-/Aliyun-Werkzeug).
        // RoboHub holt kein Video selbst — Dreames Tencent-Weg braucht Tencents native Bibliothek (live 05.12.: Barny II vendor tx).
        $this->RegisterPropertyString('KameraAdresse', '');
        $this->RegisterPropertyInteger('KameraArt', 0);    // 0 Bild/MJPEG, 1 Webseite (iframe)
        $this->RegisterPropertyInteger('KameraTakt', 0);   // Bild alle n s neu laden (0 = nicht, z. B. MJPEG-Strom)
        foreach (self::KACHEL_ABSCHNITTE as $prop => $teil) {
            $this->RegisterPropertyBoolean($prop, true);
        }
        $this->RegisterPropertyBoolean('Deaktiviert', false);
        // Live-Karte: während der Arbeit aktuelle Karte mit Weg und Roboter holen.
        $this->RegisterPropertyBoolean('LiveKarte', true);
        $this->RegisterAttributeBoolean('LiveAktiv', false);
        $this->RegisterAttributeString('Bild', '');
        $this->RegisterAttributeInteger('LetzteEchtzeit', 0);
        $this->RegisterAttributeString('EchtzeitVerlauf', '[]');
        $this->RegisterAttributeInteger('RaeumeStand', 0);
        $this->RegisterAttributeString('Optionen', '{}');
        $this->RegisterAttributeString('Befehle', '');   // Befehlswerte, die das Gerät kennt ('' = alle)
        $this->RegisterAttributeBoolean('EinstellungenFreigegeben', false);
        $this->RegisterAttributeString('Zeitplaene', '[]');
        $this->RegisterAttributeString('ZeitplanRoh', '');
        $this->RegisterAttributeString('RaumEinstellungen', '{}');
        $this->RegisterAttributeString('RaumEinstellungenQuellen', '{}');
        $this->RegisterAttributeString('Schreibbar', '[]');
        $this->RegisterAttributeInteger('LetzterAbruf', 0);
        $this->RegisterAttributeString('LetzterFehler', '');
        $this->RegisterAttributeInteger('OfflineSeit', 0);          // erster Abruf ohne Antwort des Roboters (0 = antwortet)
        $this->RegisterAttributeBoolean('OfflineGemeldet', false);  // Warnung „seit 24 h nicht erreichbar" schon geschrieben
        $this->RegisterAttributeString('LetzteRohdaten', '');
        $this->RegisterAttributeString('ZustandSeit', '');           // seit wann der Zustand gilt, kurze Abstecher ausgenommen
        $this->registerFormAttributes();

        $this->RegisterTimer('Abruf', 0, 'ROBO_Aktualisieren($_IPS[\'TARGET\']);');
        $this->RegisterTimer('EurekaErreichbarkeit', 0, 'IPS_RequestAction($_IPS[\'TARGET\'], \'EurekaErreichbarkeit\', 0);');
        $this->RegisterTimer('LiveKarte', 0, 'ROBO_LiveKarteLaden($_IPS[\'TARGET\']);');
        $this->RegisterTimer('Zuordnen', 0, 'IPS_RequestAction($_IPS[\'TARGET\'], \'Zuordnen\', 0);');
        // Kachel nach schnellen Echtzeit-Folgen nachziehen (höchstens alle 2 s neu bauen, Forum 144636/75).
        $this->RegisterTimer('Kachel', 0, 'IPS_RequestAction($_IPS[\'TARGET\'], \'KachelNach\', 0);');
        // Kartenbild gesammelt neu zeichnen (Echtzeit-Positionen kommen im Sekundentakt).
        $this->RegisterTimer('KarteBild', 0, 'IPS_RequestAction($_IPS[\'TARGET\'], \'KarteBild\', 0);');
        $this->RegisterTimer('ProduktBild', 0, 'IPS_RequestAction($_IPS[\'TARGET\'], \'ProduktBild\', 0);');
    }

    public function ApplyChanges()
    {
        parent::ApplyChanges();

        $klasse = $this->klasse();
        $this->MaintainVariable('Erreichbar', RoboHubText::t('Reachable'), VARIABLETYPE_BOOLEAN, ['PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION], 1, true);
        if ($this->istEurekaE20()) {
            $this->eurekaErreichbarkeitAktualisieren();
            $this->eurekaRaumstatusAktualisieren();
            $sem = self::EUREKA_RAUM_SEMAPHOR . $this->InstanceID;
            if (IPS_SemaphoreEnter($sem, 1)) {
                try {
                    $this->SetBuffer('EurekaNativeRaumbindung', '');
                    $this->eurekaNativeRaeumeAktualisieren();
                } finally {
                    IPS_SemaphoreLeave($sem);
                }
            }
            if ($this->eurekaRaumquelleVerfuegbar()) {
                $this->WriteAttributeInteger('RaeumeStand', 0);
            }
        } else {
            $this->SetTimerInterval('EurekaErreichbarkeit', 0);
            $this->SetBuffer('EurekaErreichbarkeit', '');
        }
        // Nur Anzeige → Wertanzeige mit Optionen. Die Aufzählung verlangt eine Variablenaktion; ohne sie
        // lässt sich die Variable in der Konsole nicht mehr bearbeiten, z. B. Archiv einschalten (Forum Thilo 25.10.2026).
        $this->MaintainVariable('Zustand', RoboHubText::t('State'), VARIABLETYPE_INTEGER, $this->presAnzeige($this->zustandsOptionen($klasse)), 10, true);
        $this->MaintainVariable('Befehl', RoboHubText::t('Command'), VARIABLETYPE_INTEGER, $this->presEnum($this->befehlsOptionen($klasse)), 5, true);
        $this->EnableAction('Befehl');
        if ($this->istEurekaE20() && $this->ReadAttributeInteger('LetzteStoerungZeitpunkt') > 0) {
            $this->stoerungAnzeigen($this->ReadAttributeString('LetzteStoerung'),
                $this->ReadAttributeInteger('LetzteStoerungZeitpunkt'));
        }
        $this->SetVisualizationType(1);
        if ($this->ReadAttributeString('WebSchluessel') === '') {
            $this->WriteAttributeString('WebSchluessel', bin2hex(random_bytes(12)));
        }

        if (IPS_GetKernelRunlevel() !== KR_READY) {
            $this->RegisterMessage(0, IPS_KERNELMESSAGE);
            return;
        }
        if ($this->ReadPropertyString('GeraetID') === '') {
            $this->SetTimerInterval('Abruf', 0);
            $this->SetStatus(104);
            return;
        }
        // Einzelnen Roboter abschalten, ohne das Konto (und damit alle anderen) mitzunehmen —
        // Muster OCPPHub-Ladepunkt „Diesen Ladepunkt deaktivieren" (Forum Thilo 25.10.2026).
        if ($this->ReadPropertyBoolean('Deaktiviert')) {
            foreach (['Abruf', 'LiveKarte', 'Zuordnen'] as $takt) {
                $this->SetTimerInterval($takt, 0);
            }
            $this->SetStatus(104);
            return;
        }
        // Ohne Konto erst kurz warten: Beim Anlegen über den Konfigurator verbindet Symcon den
        // Roboter selbst NACH ApplyChanges. Wer vorher schon verbunden ist, lässt Symcon 9.1
        // scheitern („hat bereits ein übergeordnetes Objekt") und den Konfigurator alles
        // zurückrollen (Forum Thilo, 20.10.2026). Falsch verbundene korrigiert sofort.
        if ((int)(IPS_GetInstance($this->InstanceID)['ConnectionID'] ?? 0) === 0) {
            $this->SetTimerInterval('Zuordnen', 15000);
        } else {
            $this->SetTimerInterval('Zuordnen', 0);
            $this->ordneKontoZu();
        }
        $this->registriereHook();
        $this->einstellungenFreigeben();
        // Text der Raum-Einstellungen in der aktuellen Sprache neu aufbauen (Update, Sprachwechsel) —
        // sonst bliebe er bis zum nächsten Live-Rahmen des Roboters im alten Wortlaut stehen.
        $this->raumEinstellungenVariable();
        $this->kartenBildPlanen();
        $this->produktBildPlanen(true);
        $this->hindernisMedium();
        $this->teilVariable();
        // Teppich-Option geändert → Karte beim nächsten Abruf neu holen (das Bild entsteht im Konto).
        if ($this->ReadPropertyBoolean('KarteTeppich') !== $this->ReadAttributeBoolean('TeppichGeladen')) {
            $this->WriteAttributeInteger('RaeumeStand', 0);
        }
        $this->SetStatus(102);
        $this->SetTimerInterval('Abruf', $this->taktSekunden() * 1000);
        $this->kachelAktualisieren();   // z. B. geänderte Kartendrehung gleich zeigen, nicht erst beim nächsten Abruf
    }

    public function MessageSink($TimeStamp, $SenderID, $Message, $Data)
    {
        if ($Message === IPS_KERNELMESSAGE && ($Data[0] ?? null) === KR_READY) {
            $this->ApplyChanges();
        }
    }

    public function RequestAction($Ident, $Value)
    {
        if ($Ident === 'EurekaKartenFormularLaden' && $this->istEurekaE20() && $this->ReadPropertyBoolean('EurekaGesamtkarte')) {
            echo $this->RaeumeLaden();
            $this->ReloadForm();
            return;
        }
        if ($this->istEurekaE20() && $Ident === 'EurekaRaeumeAktualisieren') {
            if ($Value === 1) {
                echo $this->RaeumeLaden();
            }
            return;
        }
        if ($this->istEurekaE20() && ($Ident === 'EurekaAuswahlReinigen' ||
            preg_match('/\AEurekaRaumID[1-9][0-9]*\z/', (string)$Ident))) {
            $this->eurekaNativeRaumaktion((string)$Ident, $Value);
            return;
        }
        if ($this->istEurekaE20() && $this->hatVariable((string)$Ident) &&
            in_array($Ident, ['EurekaRaumDurchgaenge',
                'EurekaReinigungsart', 'EurekaStartSaugstufe', 'EurekaStartWasserstufe',
                'EurekaTeppichmodus', 'EurekaTeppichAnwenden'], true)) {
            echo RoboHubText::t('This Eureka control has been replaced. Use the shared RoboHub controls.');
            return;
        }
        switch ($Ident) {
            case 'Befehl':
                $this->fuehreAus($this->befehlsName((int)$Value), []);
                // Befehl ist ein Taster, kein Zustand: bleibt nicht stehen.
                return;
            case 'Zuordnen':
                $this->SetTimerInterval('Zuordnen', 0);
                $this->ordneKontoZu();
                return;
            case 'KarteBild':
                $this->SetTimerInterval('KarteBild', 0);
                $this->kartenBildSchreiben();
                return;
            case 'ProduktBild':
                $this->SetTimerInterval('ProduktBild', 0);
                $this->produktBildSchreiben();
                return;
            case 'HindernisFoto':
                // Kachel tippt ein Vorschaubild an → Original nur an die Kachel(n), Daten bleiben unverändert.
                $bild = $this->hindernisFotoVoll((string)$Value);
                $this->UpdateVisualizationValue((string)json_encode(['foto' => ['id' => (string)$Value, 'bild' => $bild]]));
                return;
            case 'KachelNach':
                $this->SetTimerInterval('Kachel', 0);
                $this->SetBuffer('KachelStand', (string)microtime(true));
                $this->kachelAktualisieren();
                return;
            case 'EurekaErreichbarkeit':
                if ($this->istEurekaE20()) {
                    $this->eurekaErreichbarkeitAktualisieren();
                    $this->kachelAktualisieren();
                }
                return;
            case 'Raum':
                $this->fuehreAus('raum', ['raeume' => [(int)$Value]], 'Raumvariable');
                return;
            case 'Programm':
                // Taster wie „Raum reinigen": Wert bleibt nicht stehen.
                $this->ProgrammStarten((int)$Value);   // zeigt die Rückmeldung selbst in der Kachel
                return;
            case 'Zuruecksetzen':
                $this->kachelAktualisieren($this->VerbrauchsteilZuruecksetzen((string)$Value));
                return;
            case 'TeilZuruecksetzen':
                // Variable „Verbrauchsteil zurücksetzen": Wert = Position in TEILE (ab 1), bleibt nicht stehen.
                $teil = self::TEILE[(int)$Value - 1][0] ?? '';
                $this->kachelAktualisieren($this->VerbrauchsteilZuruecksetzen($teil));
                return;
            case 'Zeitplan':
                // Aus der Kachel: „ID:1" bzw. „ID:0".
                [$tid, $an] = array_pad(explode(':', (string)$Value, 2), 2, '0');
                $this->kachelAktualisieren($this->ZeitplanSchalten((int)$tid, $an === '1'));
                return;
            case 'RaeumeLaden':
                if ($this->istEurekaE20()) {
                    $this->RaeumeLaden();
                }
                return;
            case 'Raeume':
                // Aus der Kachel: „3,5" oder mit Startwerten „3,5|0|1|2" (Modus|Saugstufe|Durchgänge, −1 = wie eingestellt).
                $start = self::raumStart((string)$Value);
                if ($this->istEurekaE20()) { $start['raumauswahl'] ??= ''; }
                $this->fuehreAus('raum', $start, 'Kachel');
                return;
            default:
                if ($this->istEurekaE20() && in_array($Ident, self::EUREKA_EINSTELLUNGEN, true) &&
                    $this->hatVariable($Ident)) {
                    $text = $this->eurekaEinstellungSetzen($Ident, $Value);
                    $this->kachelAktualisieren($text);
                    if (strpos($text, '⛔') === 0) {
                        echo $text;
                    }
                    return;
                }
                if (in_array($Ident, $this->schreibbar(), true)) {
                    $wert = $this->einstellungPruefen($Ident, $Value);
                    if ($wert !== null && $this->fuehreAus('einstellung', ['feld' => $Ident, 'wert' => $wert])) {
                        $this->SetValue($Ident, $wert);
                        $this->kachelAktualisieren();   // neuen Wert gleich in der Kachel (Auswahlfeld)
                    }
                    return;
                }
                $optionen = json_decode((string)$this->ReadAttributeString('Optionen'), true) ?: [];
                if (isset($optionen[$Ident])) {
                    if ($this->fuehreAus('setze', ['feld' => $Ident, 'wert' => (int)$Value])) {
                        $this->SetValue($Ident, (int)$Value);
                        $this->kachelAktualisieren();
                    }
                    return;
                }
        }
        throw new Exception(RoboHubText::t('Unknown action: %s', $Ident));
    }

    // -----------------------------------------------------------------
    // Öffentliche Aktionen (Skripte, Formular)
    // -----------------------------------------------------------------

    /**
     * Echtzeit-Meldung von der Konto-Instanz (MQTT): bereits übersetzter
     * Zustand mit den geänderten Werten. Nur für dieses Gerät übernehmen.
     */
    public function ReceiveData($JSONString)
    {
        $d = json_decode((string)$JSONString, true);
        if ($this->ReadPropertyBoolean('Deaktiviert') || !is_array($d) || (string)($d['Geraet'] ?? '') !== $this->ReadPropertyString('GeraetID') || !is_array($d['Daten'] ?? null)) {
            return '';
        }
        if (is_array($d['Daten']['karte'] ?? null) && count($d['Daten']) === 1) {
            // Vom Roboter selbst geschickte Live-Karte (Roborock Q7 beim Reinigen) — kein Gerätestand.
            $this->pushKarteUebernehmen($d['Daten']['karte']);
            return '';
        }
        $this->uebernimm($d['Daten']);
        $this->WriteAttributeInteger('LetzteEchtzeit', time());
        // Verlauf der letzten 20 Meldungen (Rohwerte) — zur Fehlersuche in „📋 Rohdaten".
        // Reine Positionsmeldungen (Kartenrahmen, alle paar Sekunden) nicht.
        $delta = (array)($d['Daten']['echtzeit'] ?? []);
        if ($delta !== []) {
            $verlauf = json_decode((string)$this->ReadAttributeString('EchtzeitVerlauf'), true) ?: [];
            array_unshift($verlauf, ['zeit' => date('d.m.Y H:i:s'), 'werte' => $delta]);
            $this->WriteAttributeString('EchtzeitVerlauf', (string)json_encode(array_slice($verlauf, 0, 20)));
            $this->SendDebug('Echtzeit', json_encode($delta), 0);
        }
        if (is_array($d['Daten']['position'] ?? null)) {
            $this->positionUebernehmen($d['Daten']['position']);
        }
        if (is_string($d['Daten']['kartenobjekt'] ?? null) && $this->klasse() === RoboHubModell::KLASSE_SAUGER) {
            $this->kartenobjektNachladen($d['Daten']['kartenobjekt']);
        }
        $this->liveSteuern();
        $this->kachelGedrosselt();
        return '';
    }

    /**
     * Kachel bei Echtzeit-Meldungen höchstens alle 2 s neu bauen: Dreame meldet beim Reinigen alle
     * paar Sekunden (Position, Fläche, Zeit). Liegt der letzte Aufbau < 2 s zurück, zieht der Timer
     * „Kachel" nach — der neueste Stand kommt also spätestens 2 s später an, nie verschluckt.
     */
    private function kachelGedrosselt(): void
    {
        $zuletzt = (float)$this->GetBuffer('KachelStand');
        if (microtime(true) - $zuletzt >= 2.0) {
            $this->SetBuffer('KachelStand', (string)microtime(true));
            $this->kachelAktualisieren();
            return;
        }
        $this->SetTimerInterval('Kachel', 2000);
    }

    /** ROBO_Aktualisieren($id): string — Zustand sofort abrufen. */
    public function Aktualisieren(): string
    {
        if ($this->ReadPropertyBoolean('Deaktiviert')) {
            return RoboHubText::t('🔌 This robot is deactivated.');
        }
        if (!$this->kontoAktiv()) {
            $this->ordneKontoZu();
        }
        $antwort = $this->frageKonto(['Aktion' => 'zustand', 'Geraet' => $this->ReadPropertyString('GeraetID')]);
        if (!$antwort['ok']) {
            if ($this->istEurekaE20()) {
                $this->eurekaErreichbarkeitAktualisieren(!empty($antwort['offline'])
                    ? ['online' => false, 'erreichbarkeit' => ['nachweiszeit' => time()]] : []);
            } else {
                $this->SetValue('Erreichbar', false);
            }
            $this->WriteAttributeString('LetzterFehler', (string)$antwort['fehler']);
            if (!empty($antwort['offline'])) {
                // Roboter schläft oder ist aus: Instanz bleibt in Ordnung, Warnung erst nach 24 h am Stück.
                $this->offlineMerken();
                $this->SetStatus(102);
                $this->kachelAktualisieren();
                return '💤 ' . $antwort['fehler'];
            }
            $this->SetStatus(empty($antwort['anmeldungNoetig']) ? 202 : 201);
            return '⛔ ' . $antwort['fehler'];
        }
        $this->WriteAttributeString('LetzterFehler', '');
        $this->SetStatus(102);
        $this->uebernimm((array)$antwort['daten']);
        $this->WriteAttributeInteger('LetzterAbruf', time());
        $this->liveSteuern();
        if (time() - $this->ReadAttributeInteger('RaeumeStand') > self::RAEUME_ALTER_S) {
            $this->ladeRaeume();
        }
        $this->kachelAktualisieren();
        $this->SetTimerInterval('Abruf', $this->taktSekunden() * 1000);
        return RoboHubText::t('✅ State fetched: %s%s.', RoboHubModell::zustandsName((int)$this->GetValue('Zustand'), $this->klasse()), ($this->hatVariable('Akku') ? RoboHubText::t(', battery %s %%', $this->GetValue('Akku')) : ''));
    }

    /** ROBO_Starten($id): string */
    public function Starten(): string
    {
        return $this->befehlMitKachel('start', []);
    }

    /** ROBO_Anhalten($id): string */
    public function Anhalten(): string
    {
        return $this->befehlMitKachel('pause', []);
    }

    /** ROBO_Stoppen($id): string */
    public function Stoppen(): string
    {
        return $this->befehlMitKachel('stopp', []);
    }

    /** ROBO_ZurStation($id): string */
    public function ZurStation(): string
    {
        return $this->befehlMitKachel('station', []);
    }

    /** ROBO_Orten($id): string */
    public function Orten(): string
    {
        return $this->befehlMitKachel('orten', []);
    }

    /** ROBO_Absaugen($id): string — Station saugt den Staubbehälter ab (nur, wenn der Roboter es kann). */
    public function Absaugen(): string
    {
        return $this->befehlMitKachel('absaugen', []);
    }

    /** ROBO_MoppWaschen($id): string — Station wäscht den Mopp. */
    public function MoppWaschen(): string
    {
        return $this->befehlMitKachel('moppWaschen', []);
    }

    /** ROBO_MoppTrocknen($id): string — Station trocknet den Mopp. */
    public function MoppTrocknen(): string
    {
        return $this->befehlMitKachel('moppTrocknen', []);
    }

    /** ROBO_StationsaufgabeBeenden($id): string — laufendes Waschen bzw. Trocknen beenden. */
    public function StationsaufgabeBeenden(): string
    {
        return $this->befehlMitKachel('stationStopp', []);
    }

    /**
     * ROBO_ProgrammStarten($id, int $programmID): string — ein in der Hersteller-App
     * angelegtes Programm (Roborock: „Routine") starten. IDs zeigt die Variable
     * „Programm starten"; was das Programm tut, legt die App fest.
     */
    public function ProgrammStarten(int $programmID): string
    {
        $programme = json_decode((string)$this->ReadAttributeString('Programme'), true) ?: [];
        if (!isset($programme[$programmID])) {
            return RoboHubText::t('⛔ Unknown routine %s — reload the rooms to refresh the list.', $programmID);
        }
        return $this->befehlMitKachel('programm', ['id' => $programmID, 'name' => (string)$programme[$programmID]]);
    }

    /**
     * ROBO_RaeumeReinigen($id, string $raumIDs): string — Raum-IDs als
     * kommagetrennte Liste („3,5"); IDs zeigt das Formular bzw. die Variable
     * „Raum reinigen".
     */
    public function RaeumeReinigen(string $raumIDs): string
    {
        $ids = self::raumIds($raumIDs);
        if (count($ids) === 0) {
            return RoboHubText::t('⛔ No room ID given (e.g. "3,5").');
        }
        return $this->befehlMitKachel('raum', ['raeume' => $ids]);
    }

    /**
     * ROBO_RaeumeReinigenMit($id, "3,5", $modus, $saugstufe, $durchgaenge): string — wie das
     * Startfenster der App: Modus 0 Saugen, 1 Wischen, 2 Saugen und Wischen, 3 Erst saugen,
     * dann wischen; Saugstufe 0 Leise … 3 Turbo; Durchgänge 1–3; −1 = wie eingestellt.
     */
    public function RaeumeReinigenMit(string $raumIDs, int $modus, int $saugstufe, int $durchgaenge): string
    {
        $ids = self::raumIds($raumIDs);
        if (count($ids) === 0) {
            return RoboHubText::t('⛔ No room ID given (e.g. "3,5").');
        }
        return $this->befehlMitKachel('raum', ['raeume' => $ids, 'modus' => $modus, 'saugstufe' => $saugstufe, 'durchgaenge' => $durchgaenge]);
    }

    /**
     * ROBO_BereichReinigen($id, $x1, $y1, $x2, $y2, $durchgaenge): string — rechteckigen Bereich reinigen.
     * Ecken in Metern ab der oberen linken Ecke des Kartenbilds, also genau wie die Variablen „Position X/Y"
     * (Roboter an eine Ecke fahren und ablesen); Durchgänge 1–3, −1 = einmal. Braucht eine geladene Karte.
     */
    public function BereichReinigen(float $x1, float $y1, float $x2, float $y2, int $durchgaenge): string
    {
        $karte = json_decode((string)$this->ReadAttributeString('Karte'), true) ?: [];
        $g = is_array($karte['geometrie'] ?? null) ? $karte['geometrie'] : [];
        $grad = $this->karteDrehung();
        if (($g['art'] ?? '') !== 'raster') {
            return RoboHubText::t('⛔ No map loaded yet — the area is given in metres on the map (like "Position X/Y"). Load the map first ("Reload rooms").');
        }
        if (abs($x1 - $x2) < 0.1 || abs($y1 - $y2) < 0.1) {
            return RoboHubText::t('⛔ The area must be at least 10 cm wide and high.');
        }
        // Meter gelten in der angezeigten (ggf. gedrehten) Karte, wie „Position X/Y".
        [$breite, $hoehe] = [(int)$g['b'] * (int)$g['raster'] / 1000, (int)$g['h'] * (int)$g['raster'] / 1000];
        if ($grad === 90 || $grad === 270) {
            [$breite, $hoehe] = [$hoehe, $breite];
        }
        foreach ([[$x1, $breite], [$x2, $breite], [$y1, $hoehe], [$y2, $hoehe]] as [$wert, $grenze]) {
            if ($wert < 0 || $wert > $grenze) {
                return RoboHubText::t('⛔ The area lies outside the map (%s × %s m).', round($breite, 2), round($hoehe, 2));
            }
        }
        if ($durchgaenge === 0 || $durchgaenge > 3 || $durchgaenge < -1) {
            return RoboHubText::t('⛔ Passes 1 to 3 (−1 = once).');
        }
        if ($grad !== 0) {
            // Zurück in die ungedrehte Karte: über Bild-% gegen die Anzeigedrehung, dann Meter der Originalkarte.
            $zurueck = function (float $x, float $y) use ($grad, $breite, $hoehe, $g): array {
                [$px, $py] = RoboHubKartenbild::prozentDrehen($x / $breite * 100, $y / $hoehe * 100, 360 - $grad);
                return [$px / 100 * (int)$g['b'] * (int)$g['raster'] / 1000, $py / 100 * (int)$g['h'] * (int)$g['raster'] / 1000];
            };
            [$x1, $y1] = $zurueck($x1, $y1);
            [$x2, $y2] = $zurueck($x2, $y2);
        }
        $a = RoboHubKartenbild::mmPunkt($g, $x1, $y1);
        $b = RoboHubKartenbild::mmPunkt($g, $x2, $y2);
        $bereich = [min($a[0], $b[0]), min($a[1], $b[1]), max($a[0], $b[0]), max($a[1], $b[1])];
        return $this->befehlMitKachel('bereich', ['bereiche' => [$bereich], 'durchgaenge' => max(1, $durchgaenge)]);
    }

    /** „3,5|0|1|2" → Befehlsparameter (Räume, Modus, Saugstufe, Durchgänge). */
    /**
     * „3,5" → [3, 5]. ID 0 ist gültig (Husqvarna-Hauptbereich, erste STIHL-Zone) — früher
     * hat array_filter sie verworfen; Treiber, bei denen 0 keine Zone ist, prüfen selbst.
     */
    private static function raumIds(string $liste): array
    {
        $ids = [];
        foreach (explode(',', $liste) as $teil) {
            $teil = trim($teil);
            if ($teil !== '' && ctype_digit($teil)) {
                $ids[] = (int)$teil;
            }
        }
        return array_values(array_unique($ids));
    }

    private static function raumStart(string $wert): array
    {
        [$wert, $bindung] = array_pad(explode('@', $wert, 2), 2, '');
        $teile = explode('|', $wert);
        $p = ['raeume' => self::raumIds($teile[0])];
        foreach (['modus' => 1, 'saugstufe' => 2, 'durchgaenge' => 3] as $schluessel => $i) {
            if (isset($teile[$i]) && is_numeric($teile[$i]) && (int)$teile[$i] >= 0) {
                $p[$schluessel] = (int)$teile[$i];
            }
        }
        if ($bindung !== '') { $p['raumauswahl'] = $bindung; }
        return $p;
    }

    /**
     * ROBO_VerbrauchsteilZuruecksetzen($id, string $teil): string — setzt den
     * Verschleißzähler eines Teils auf 100 % zurück (nach Wechsel/Reinigung).
     * $teil = Ident der Prozent-Variable, z. B. „Filter", „Hauptbuerste", „Messer".
     */
    public function VerbrauchsteilZuruecksetzen(string $teil): string
    {
        $name = null;
        foreach (self::TEILE as [$pIdent, , $anzeige]) {
            if ($pIdent === $teil) {
                $name = RoboHubText::wert($anzeige);
            }
        }
        if ($name === null || $this->wert($teil) === null) {
            return RoboHubText::t('⛔ Unknown consumable or not present on this device: %s', $teil);
        }
        $vorher = (int)$this->wert($teil);
        $antwort = $this->frageKonto(['Aktion' => 'zuruecksetzen', 'Geraet' => $this->ReadPropertyString('GeraetID'), 'Teil' => $teil]);
        if (!$antwort['ok']) {
            $this->protokolliere(RoboHubText::t('Resetting %s failed: %s', $name, $antwort['fehler']), KL_WARNING);
            return '⛔ ' . $antwort['fehler'];
        }
        // Dauerhaft festhalten — so ist später nachvollziehbar, wann gewechselt wurde.
        $this->protokolliere(RoboHubText::t('%s reset (previously %s %%).', $name, $vorher));
        $this->Aktualisieren();
        $nachher = $this->wert($teil);
        return RoboHubText::t('✅ %s reset (previously %s %%%s).', $name, $vorher, ($nachher !== null ? RoboHubText::t(', now %s %%', (int)$nachher) : ''));
    }

    /** ROBO_ZeitplanSchalten($id, int $termin, bool $an): string — Zeitplan der Hersteller-App ein-/ausschalten. */
    public function ZeitplanSchalten(int $termin, bool $an): string
    {
        $bekannt = null;
        foreach (json_decode((string)$this->ReadAttributeString('Zeitplaene'), true) ?: [] as $t) {
            if ((int)($t['id'] ?? -1) === $termin) {
                $bekannt = $t;
            }
        }
        if ($bekannt === null) {
            return RoboHubText::t('⛔ Unknown schedule: %s', $termin);
        }
        if (($bekannt['art'] ?? '') !== 'maeher') {
            return $this->befehlText('zeitplan', ['id' => $termin, 'an' => $an]);
        }
        if (!isset($bekannt['tabelle'])) {
            return RoboHubText::t('⛔ This mowing plan cannot be switched (yet).');
        }
        $text = $this->befehlText('zeitplan', ['tabelle' => (int)$bekannt['tabelle'], 'an' => $an]);
        if (strpos($text, '⛔') !== 0) {
            // Der Mäher hat bestätigt; Pläne neu lesen (Nachbarplan kann sich mitgeschaltet haben).
            $this->protokolliere(RoboHubText::t('Mowing plan %s %s.', ((int)($bekannt['nummer'] ?? $termin) + 1), ($an ? RoboHubText::t('switched on') : RoboHubText::t('switched off'))));
            $this->ladeRaeume();
        }
        return $text;
    }

    /**
     * ROBO_RaumEinstellungSetzen($id, int $raum, string $feld, int $wert): string — vorerst gesperrt
     * (seit 0.12.0). Der Treiber-Weg (6.2 customeClean) bleibt für spätere Klärung erhalten.
     */
    public function RaumEinstellungSetzen(int $raum, string $feld, int $wert): string
    {
        // Gesperrt (Live-Befund 12.10.2026): die Hersteller-App zeigt diese gespeicherten Werte
        // nicht an und schreibt sie nicht; wofür der Roboter sie nutzt, ist noch offen.
        return RoboHubText::t('⛔ Changing the room settings stored in the robot is blocked for now — please choose mode/suction level when starting (ROBO_RaeumeReinigenMit).');
    }

    /**
     * ROBO_GetActivity($id): string — Vertrag `robot_activity` 1.0 (abgestimmt mit FrigateHub 10.11.2026), rein lesend.
     * Liest nur Variablen/Attribute und den lokalen Verbindungsstand des Kontos — nie die Hersteller-Cloud, deshalb bei
     * jedem Kamera-Ereignis billig. Konsumenten finden Roboter über IPS_GetInstanceListByModuleID (Modul-GUID).
     * state = Verbund-Enum aus RoboHubModell (herstellerneutral); validUntil < jetzt = veraltet.
     */
    public function GetActivity(): string
    {
        $zid = @IPS_GetObjectIDByIdent('Zustand', $this->InstanceID);
        // Nicht erreichbar (ausgeschaltet, eingewintert, ohne WLAN) = Zustand unbekannt, sofort veraltet: Der letzte Zustand
        // kann Tage alt sein, die Abfrage und die Konto-Echtzeit laufen aber weiter (live 10.11.2026: LiDAX offline seit 07.11.
        // meldete sonst „außerhalb der Station, gültig"). Im Zweifel nichts unterdrücken.
        $eurekaNachweis = $this->istEurekaE20() ? $this->eurekaErreichbarkeitsnachweis(time()) : null;
        $erreichbar = $eurekaNachweis !== null ? ($eurekaNachweis['online'] ?? null) === true
            : (!$this->hatVariable('Erreichbar') || (bool)$this->GetValue('Erreichbar'));
        $aus = $this->ReadPropertyBoolean('Deaktiviert') || !$zid || !$erreichbar;
        $zustand = $aus ? RoboHubModell::ZUSTAND_UNBEKANNT : (int)GetValue($zid);
        $var = $zid ? IPS_GetVariable($zid) : [];
        $aktualisiert = max((int)($var['VariableUpdated'] ?? 0), $this->ReadAttributeInteger('LetzterAbruf'), $this->ReadAttributeInteger('LetzteEchtzeit'));
        $takt = $this->taktSekunden();
        $echtzeit = false;
        if (!$aus) {
            $info = $this->frageKonto(['Aktion' => 'info']);
            $echtzeit = !empty($info['ok']) && !empty($info['daten']['echtzeit']);
        }
        if ($aus || $aktualisiert === 0) {
            $gueltig = 0;
        } elseif ($echtzeit) {
            $gueltig = time() + 300;   // Verbindung steht = Lebenszeichen; Abbruch erkennt das Konto (seit 0.36.1)
        } else {
            $gueltig = $aktualisiert + 3 * $takt;
        }
        if ($gueltig > 0 && $eurekaNachweis !== null) {
            $gueltig = min($gueltig, $eurekaNachweis['bis']);
        }
        return (string)json_encode([
            'contractVersion' => '1.0',
            'class'           => $this->klasse() === RoboHubModell::KLASSE_MAEHER ? 'mower' : 'vacuum',
            'name'            => IPS_GetName($this->InstanceID),
            'state'           => $zustand,
            'stateVariableID' => (int)$zid,
            'moving'          => in_array($zustand, [RoboHubModell::ZUSTAND_REINIGT, RoboHubModell::ZUSTAND_ZURUECK, RoboHubModell::ZUSTAND_KARTIERUNG], true),
            'outsideStation'  => in_array($zustand, [RoboHubModell::ZUSTAND_BEREIT, RoboHubModell::ZUSTAND_REINIGT, RoboHubModell::ZUSTAND_PAUSIERT,
                RoboHubModell::ZUSTAND_ZURUECK, RoboHubModell::ZUSTAND_FEHLER, RoboHubModell::ZUSTAND_KARTIERUNG, RoboHubModell::ZUSTAND_WETTERPAUSE], true),
            'since'           => (int)($var['VariableChanged'] ?? 0),
            'updatedAt'       => $aktualisiert,
            'validUntil'      => $gueltig,
            'realtime'        => $echtzeit,
            'pollIntervalS'   => $takt,
        ]);
    }

    /**
     * ROBO_KameraPruefen($id): string — Vorstufe Kamerabild (PN mik 144995/34), nur Dreame/MOVA: Kamera-Kanal
     * des Roboters, Anmeldung beim Videodienst (Aliyun LinkVisual). Schaltet die Kamera NICHT ein, zeigt keine
     * Schlüssel. Ergebnis als JSON zum Weitergeben.
     */
    public function KameraPruefen(): string
    {
        $antwort = $this->frageKonto(['Aktion' => 'kameraPruefen', 'Geraet' => $this->ReadPropertyString('GeraetID')]);
        if (!$antwort['ok']) {
            return '⛔ ' . $antwort['fehler'];
        }
        return (string)json_encode($antwort['daten'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    }

    /** ROBO_Rohdaten($id): string — letzte Rohantwort des Herstellers (zur Fehlersuche). */
    public function Rohdaten(): string
    {
        $roh = $this->ReadAttributeString('LetzteRohdaten');
        if ($roh === '') {
            return RoboHubText::t('ℹ️ No raw data yet — click "Update now" first.');
        }
        $daten = json_decode($roh, true);
        $verlauf = json_decode((string)$this->ReadAttributeString('EchtzeitVerlauf'), true) ?: [];
        if (!is_array($daten) || (count($verlauf) === 0 && $this->ReadAttributeString('ZeitplanRoh') === '' && $this->ReadAttributeString('RaumEinstellungen') === '{}')) {
            return $roh;
        }
        $daten['echtzeitVerlauf'] = $verlauf;   // neueste zuerst, bleibt gültiges JSON
        if ($this->ReadAttributeString('ZeitplanRoh') !== '') {
            $daten['zeitplanRoh'] = $this->ReadAttributeString('ZeitplanRoh');
        }
        $quellen = json_decode((string)$this->ReadAttributeString('RaumEinstellungenQuellen'), true) ?: [];
        if ($quellen !== []) {
            $daten['raumEinstellungenRoh'] = $quellen;
        }
        return (string)json_encode($daten, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    }

    // -----------------------------------------------------------------
    // Intern
    // -----------------------------------------------------------------

    private const KONTO_GUID = '{DB269BEC-0CA6-4E6A-83B8-78FF8CFB2DB0}';

    /**
     * Verbindet den Roboter mit dem Konto, dessen Geräteliste seine
     * Geräte-ID enthält. Nötig, weil der Konfigurator alle Konten in einer
     * Liste zeigt und Symcon einen neuen Roboter bei mehreren Konten nach
     * eigenem Ermessen verbindet. Fragt keine Cloud an (nur die
     * zwischengespeicherten Listen). Rückgabe: Klartext oder '' (nichts zu tun).
     */
    private function ordneKontoZu(): string
    {
        $gid = $this->ReadPropertyString('GeraetID');
        if ($gid === '') {
            return '';
        }
        $aktuell = (int)(IPS_GetInstance($this->InstanceID)['ConnectionID'] ?? 0);
        $konten = IPS_GetInstanceListByModuleID(self::KONTO_GUID);
        $treffer = [];
        foreach ($konten as $kid) {
            try {
                $info = json_decode((string)ROBOHUB_GeraeteListe($kid), true);
            } catch (Throwable $e) {
                continue;
            }
            foreach ((array)($info['geraete'] ?? []) as $g) {
                if ((string)($g['id'] ?? '') === $gid) {
                    $treffer[] = (int)$kid;
                }
            }
        }
        if (in_array($aktuell, $treffer, true)) {
            return '';
        }
        $ziel = 0;
        if (count($treffer) === 1) {
            $ziel = $treffer[0];
        } elseif (count($treffer) === 0 && $aktuell === 0 && count($konten) === 1) {
            // Nur ein Konto vorhanden, Liste evtl. noch nicht geladen: das ist es.
            $ziel = (int)$konten[0];
        }
        if ($ziel === 0 || $ziel === $aktuell) {
            return '';
        }
        if ($aktuell > 0) {
            IPS_DisconnectInstance($this->InstanceID);
        }
        if (!IPS_ConnectInstance($this->InstanceID, $ziel)) {
            $this->protokolliere(RoboHubText::t('Connecting to account #%s failed.', $ziel), KL_WARNING);
            return RoboHubText::t('⛔ Connecting to account #%s failed.', $ziel);
        }
        $text = RoboHubText::t('🔗 Connected to account "%s" (#%s) — this device is registered there.', IPS_GetName($ziel), $ziel);
        $this->protokolliere($text);
        return $text;
    }

    /**
     * Befehl aus einem Skript (ROBO_Starten & Co.): Rückmeldung auch in der Kachel zeigen,
     * genau wie beim Weg über die Variable „Befehl" (Forum Thilo 26.10.2026).
     */
    private function befehlMitKachel(string $befehl, array $parameter): string
    {
        $text = $this->befehlText($befehl, $parameter);
        $this->kachelAktualisieren($text);
        return $text;
    }

    private function befehlText(string $befehl, array $parameter, string $raumQuelle = 'Skriptfunktion'): string
    {
        if ($befehl !== 'raum' || !$this->istEurekaE20() || !$this->ReadPropertyBoolean('EurekaGesamtkarte')) {
            return $this->befehlWeiterleiten($befehl, $parameter, $raumQuelle);
        }
        $sem = self::EUREKA_RAUM_SEMAPHOR . $this->InstanceID;
        if (!IPS_SemaphoreEnter($sem, 1)) {
            return '⛔ ' . RoboHubText::t('A room action is already in progress.');
        }
        try {
            return $this->befehlWeiterleiten($befehl, $parameter, $raumQuelle);
        } finally {
            IPS_SemaphoreLeave($sem);
        }
    }

    private function befehlWeiterleiten(string $befehl, array $parameter, string $raumQuelle): string
    {
        $zusatz = [];
        if ($this->istEurekaE20() && in_array($befehl, ['start', 'raum'], true)) {
            if ($befehl === 'raum') {
                // Der abschließende Abruf im Treiber prüft diese unveränderte Auswahlbindung.
                $hinweis = $this->eurekaRaumHinweis();
                $gesamt = $this->ReadPropertyBoolean('EurekaGesamtkarte');
                $karte = $gesamt ? $this->eurekaKartenAnsicht() : [];
                $partition = $gesamt ? ($karte['partition'] ?? []) : $this->eurekaPartitionsdaten();
                if ($gesamt) {
                    $hinweis = $hinweis ?: $this->GetBuffer('EurekaRaumLadefehler');
                    $zusatz['EurekaGesamtInstanz'] = $this->InstanceID;
                    $raeume = $karte['raeume'] ?? [];
                    foreach ((array)($parameter['raeume'] ?? []) as $id) {
                        if ($hinweis === '' && (!is_int($id) || !isset($raeume[$id]))) {
                            return '⛔ ' . RoboHubText::t('Eureka: Confirm this room in the device form.');
                        }
                    }
                }
                $bindung = RoboHubEurekaRaeume::auswahlbindung($partition);
                if ($hinweis !== '') {
                    return '⛔ ' . $hinweis;
                }
                if ($bindung === '' || (array_key_exists('raumauswahl', $parameter) && $parameter['raumauswahl'] !== $bindung)) {
                    return '⛔ ' . RoboHubText::t('Eureka room identity is missing — reload the rooms.');
                }
                unset($parameter['raumauswahl']);
                $parameter['eurekaPartition'] = $partition;
                $zusatz['EurekaRaumQuelle'] = $raumQuelle;
            }
            $parameter = $this->eurekaStartParameter($parameter);
        }
        $antwort = $this->frageKonto(['Aktion' => 'befehl', 'Geraet' => $this->ReadPropertyString('GeraetID'), 'Befehl' => $befehl, 'Parameter' => $parameter] + $zusatz);
        if ($zusatz !== [] && isset($antwort['eurekaKartenstand'])) {
            $this->eurekaKartenstandUebernehmen($antwort['eurekaKartenstand']);
            $this->eurekaRaumstatusAktualisieren();
            $this->eurekaNativeRaeumeAktualisieren();
        }
        if (!$antwort['ok']) {
            $this->protokolliere(RoboHubText::t('Command "%s" failed: %s', $befehl, $antwort['fehler']), KL_WARNING);
            return '⛔ ' . $antwort['fehler'];
        }
        // Gesendet ist nicht ausgeführt: Zustand gleich nachziehen und
        // danach zügiger nachsehen (Takt richtet sich nach dem Zustand).
        $this->SetTimerInterval('Abruf', 5000);
        // Gestartete Räume bleiben in der Kachel markiert, bis die Reinigung vorbei ist (PN mik 144995/33).
        if ($befehl === 'raum' && !empty($parameter['raeume'])) {
            $this->WriteAttributeString('LaufendeRaeume', (string)json_encode(['ids' => array_values(array_map('intval', (array)$parameter['raeume'])), 't' => time(), 'gesehen' => false]));
        } elseif ($befehl !== 'raum' && in_array($befehl, ['start', 'station', 'stopp', 'bereich', 'programm'], true)) {
            $this->WriteAttributeString('LaufendeRaeume', '');
        }
        return RoboHubText::t('📤 %s The state will update in a few seconds.', (string)$antwort['daten']);
    }

    /**
     * Markierung der gestarteten Räume: gilt, sobald der Roboter arbeitet, und endet, wenn er wieder
     * steht, lädt oder schläft. Fängt er binnen 15 Minuten nicht an (Befehl verpufft), oder läuft die
     * Markierung länger als 12 Stunden, fällt sie ebenfalls weg.
     */
    private function laufendeRaeumePruefen(?int $zustand = null): array
    {
        $l = json_decode((string)$this->ReadAttributeString('LaufendeRaeume'), true);
        if (!is_array($l) || empty($l['ids'])) {
            return [];
        }
        $zustand = $zustand ?? (int)($this->wert('Zustand') ?? RoboHubModell::ZUSTAND_UNBEKANNT);
        $arbeit = in_array($zustand, [RoboHubModell::ZUSTAND_REINIGT, RoboHubModell::ZUSTAND_PAUSIERT, RoboHubModell::ZUSTAND_STATIONSARBEIT], true);
        $ruhe = in_array($zustand, [RoboHubModell::ZUSTAND_BEREIT, RoboHubModell::ZUSTAND_LAEDT, RoboHubModell::ZUSTAND_GELADEN, RoboHubModell::ZUSTAND_SCHLAF, RoboHubModell::ZUSTAND_FEHLER], true);
        $alter = time() - (int)($l['t'] ?? 0);
        if ((!empty($l['gesehen']) && $ruhe) || (empty($l['gesehen']) && $alter > 900) || $alter > 43200) {
            $this->WriteAttributeString('LaufendeRaeume', '');
            return [];
        }
        if ($arbeit && empty($l['gesehen'])) {
            $l['gesehen'] = true;
            $this->WriteAttributeString('LaufendeRaeume', (string)json_encode($l));
        }
        return array_map('intval', $l['ids']);
    }

    /** Für Aktionsvariablen (WebFront): Fehlschlag protokollieren, Erfolg als bool. */
    private function fuehreAus(string $befehl, array $parameter, string $raumQuelle = 'Skriptfunktion'): bool
    {
        $text = $this->befehlText($befehl, $parameter, $raumQuelle);
        $this->kachelAktualisieren($text);
        if (strpos($text, '⛔') === 0) {
            // RequestAction gibt die Rückmeldung auch an das klassische WebFront weiter.
            if ($this->istEurekaE20()) {
                echo $text;
            }
            return false;
        }
        return true;
    }

    /**
     * Konto verbunden und aktiv? HasActiveParent() meldete live kurz nach einem Modul-Update
     * mehrfach „nein", obwohl das Konto längst aktiv war (Befund 12.10.2026) — dann den Status
     * der übergeordneten Instanz selbst prüfen.
     */
    private function kontoAktiv(): bool
    {
        if ($this->HasActiveParent()) {
            return true;
        }
        $eltern = (int)(IPS_GetInstance($this->InstanceID)['ConnectionID'] ?? 0);
        return $eltern > 0 && (int)(IPS_GetInstance($eltern)['InstanceStatus'] ?? 0) === IS_ACTIVE;
    }

    private function istEurekaE20(): bool
    {
        return $this->ReadPropertyString('Modell') === 'E20 Evo Plus';
    }

    /** Ergänzt ausschließlich lokal gewählte, explizite Startparameter. */
    private function eurekaStartParameter(array $parameter): array
    {
        if (!array_key_exists('fan', $parameter) && !array_key_exists('saugstufe', $parameter) && $this->hatVariable('Saugstufe')) {
            $parameter['fan'] = (int)$this->GetValue('Saugstufe');
        }
        if (!array_key_exists('water', $parameter) && !array_key_exists('wassermenge', $parameter) && $this->hatVariable('Wassermenge')) {
            $parameter['water'] = (int)$this->GetValue('Wassermenge');
        }
        if (!array_key_exists('mode', $parameter) && !array_key_exists('modus', $parameter) && $this->hatVariable('Reinigungsmodus')) {
            $parameter['mode'] = (int)$this->GetValue('Reinigungsmodus');
        }
        if (($parameter['durchgaenge'] ?? null) === -1) {
            unset($parameter['durchgaenge']);
        }
        if (!array_key_exists('durchgaenge', $parameter) && $this->hatVariable('Durchgaenge')) {
            $parameter['durchgaenge'] = (int)$this->GetValue('Durchgaenge');
        }
        return $parameter;
    }

    /** Sendet an die Konto-Instanz; liefert immer ['ok' => bool, ...]. */
    protected function frageKonto(array $anfrage): array
    {
        if ($this->ReadPropertyBoolean('Deaktiviert')) {
            return ['ok' => false, 'fehler' => RoboHubText::t('This robot is deactivated (form: "Deactivate this robot").')];
        }
        if (!$this->kontoAktiv()) {
            return ['ok' => false, 'fehler' => RoboHubText::t('No active RoboHub account instance connected — please choose a signed-in account under "Parent instance".')];
        }
        $anfrage['DataID'] = self::DATA_ZUM_KONTO;
        try {
            $roh = $this->SendDataToParent((string)json_encode($anfrage));
        } catch (Throwable $e) {
            return ['ok' => false, 'fehler' => RoboHubText::t('Account instance not reachable: %s', $e->getMessage())];
        }
        $antwort = json_decode((string)$roh, true);
        if (!is_array($antwort) || !isset($antwort['ok'])) {
            return ['ok' => false, 'fehler' => RoboHubText::t('Unexpected response from the account instance.')];
        }
        return $antwort;
    }

    /**
     * Neues Kartenobjekt gemeldet (App-Änderung) → Raum-Einstellungen daraus lesen.
     * Nicht während der Arbeit: dann kommen ständig neue Objekte (ioBroker drosselt genauso).
     */
    private function kartenobjektNachladen(string $name): void
    {
        $zustand = $this->hatVariable('Zustand') ? (int)$this->GetValue('Zustand') : RoboHubModell::ZUSTAND_UNBEKANNT;
        if (in_array($zustand, [RoboHubModell::ZUSTAND_REINIGT, RoboHubModell::ZUSTAND_PAUSIERT, RoboHubModell::ZUSTAND_ZURUECK], true)) {
            return;
        }
        $antwort = $this->frageKonto(['Aktion' => 'kartenobjekt', 'Geraet' => $this->ReadPropertyString('GeraetID'), 'Name' => $name]);
        $d = $antwort['ok'] ? (array)$antwort['daten'] : ['kartenobjektInfo' => RoboHubText::t('Real-time %s: %s', $name, ($antwort['fehler'] ?? '?'))];
        $q = json_decode((string)$this->ReadAttributeString('RaumEinstellungenQuellen'), true) ?: [];
        $q['kartenobjektInfo'] = date('d.m.Y H:i:s') . ' ' . (string)($d['kartenobjektInfo'] ?? '');
        $this->WriteAttributeString('RaumEinstellungenQuellen', (string)json_encode($q));
        if (isset($d['raumEinstellungen'])) {
            $this->raumEinstellungenMerken($d, 'kartenobjekt');
            $this->raumEinstellungenVariable();
        }
    }

    /** Einstellungen je Raum aus Karte/Live-Karte merken; Variable nach dem Laden der Raumnamen. */
    private function raumEinstellungenMerken(array $d, string $quelle = ''): void
    {
        if (!isset($d['raumEinstellungen']) || !is_array($d['raumEinstellungen'])) {
            return;
        }
        if ($quelle !== '') {
            // Beide Quellen getrennt für „📋 Rohdaten" (gespeicherte Karte vs. Live-Rahmen).
            $q = json_decode((string)$this->ReadAttributeString('RaumEinstellungenQuellen'), true) ?: [];
            $q[$quelle] = ['zeit' => date('d.m.Y H:i:s'), 'an' => $d['raumEinstellungenAn'] ?? null, 'cleanset' => $d['raumEinstellungenRoh'] ?? null];
            $this->WriteAttributeString('RaumEinstellungenQuellen', (string)json_encode($q));
            // Live-Rahmen tragen nur den Stand der letzten Kartenaufnahme (Live-Befund Barny:
            // App-Änderung fehlte dort) — das Kartenobjekt hat Vorrang.
            if ($quelle === 'liveKarte' && isset($q['kartenobjekt'])) {
                return;
            }
        }
        $this->WriteAttributeString('RaumEinstellungen', (string)json_encode([
            'raeume' => $d['raumEinstellungen'], 'an' => $d['raumEinstellungenAn'] ?? null, 'roh' => $d['raumEinstellungenRoh'] ?? null,
        ]));
    }

    private function raumEinstellungenVariable(): void
    {
        $zeilen = $this->raumEinstellungenZeilen();
        if ($zeilen === []) {
            return;
        }
        $re = json_decode((string)$this->ReadAttributeString('RaumEinstellungen'), true) ?: [];
        $kopf = ($re['an'] ?? null) === false ? RoboHubText::t("⏸️ Switched off in the app — the general settings apply.\n") : '';
        $this->MaintainVariable('RaumEinstellungen', RoboHubText::t('Room settings in the robot'), VARIABLETYPE_STRING, ['PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION], 96, true);
        // MaintainVariable benennt vorhandene Variablen nicht um — den alten Standardnamen (0.10/0.11)
        // gezielt ersetzen, einen selbst vergebenen Namen nicht anfassen.
        $vid = (int)IPS_GetObjectIDByIdent('RaumEinstellungen', $this->InstanceID);
        if (IPS_GetName($vid) === 'Einstellungen je Raum') {
            IPS_SetName($vid, RoboHubText::t('Room settings in the robot'));
        }
        $this->SetValue('RaumEinstellungen', $kopf . implode("\n", $zeilen));
    }

    /**
     * Gespeicherten Treiberwert (Raum-Einstellungen, Zeitpläne) in der aktuellen Sprache anzeigen. Bis 0.35.0 wurden diese
     * Werte schon übersetzt gespeichert — alte deutsche Werte bleiben im Attribut, bis der Roboter neue meldet, deshalb hier
     * zurück auf den englischen Schlüssel. „Moisture 16" usw. speichert der Treiber sprachneutral mit Zahl.
     */
    private static function gespeichert($wert): string
    {
        $wert = (string)$wert;
        $wert = [
            'Saugen' => 'Vacuum', 'Wischen' => 'Mop', 'Saugen und Wischen' => 'Vacuum and mop', 'Erst saugen, dann wischen' => 'Vacuum first, then mop',
            'Leise' => 'Quiet', 'Stark' => 'Strong', 'Niedrig' => 'Low', 'Mittel' => 'Medium', 'Hoch' => 'High',
        ][$wert] ?? $wert;
        foreach (['Moisture %s' => 'Moisture|Feuchte', 'Level %s' => 'Level|Stufe', 'Mode %s' => 'Mode|Modus'] as $muster => $woerter) {
            if (preg_match('/^(?:' . $woerter . ') (\d+)$/u', $wert, $m)) {
                return RoboHubText::t($muster, $m[1]);
            }
        }
        return (string)RoboHubText::wert($wert);
    }

    /** „Küche: Standard · 1× · Saugen und Wischen · Wasser Mittel" je Raum. */
    private function raumEinstellungenZeilen(): array
    {
        $re = json_decode((string)$this->ReadAttributeString('RaumEinstellungen'), true) ?: [];
        $namen = $this->raumNamen();
        $zeilen = [];
        $liste = (array)($re['raeume'] ?? []);
        // In Reinigungsreihenfolge (wie die App), Räume ohne Reihenfolge ans Ende.
        uksort($liste, function ($a, $b) use ($liste): int {
            $ra = (int)($liste[$a]['reihenfolge'] ?? 0) ?: 999;
            $rb = (int)($liste[$b]['reihenfolge'] ?? 0) ?: 999;
            return $ra <=> $rb ?: ((int)$a <=> (int)$b);
        });
        foreach ($liste as $id => $e) {
            $teile = [];
            if (!empty($e['modus'])) {
                $teile[] = self::gespeichert($e['modus']);
            }
            array_push($teile, self::gespeichert($e['saugstufe']), (int)$e['durchgaenge'] . '×');
            // Wasser nur, wenn auch gewischt wird (die App blendet es sonst aus).
            if (empty($e['modus']) || preg_match('/wisch|mop/iu', (string)$e['modus'])) {
                $teile[] = (preg_match('/^(Feuchte|Moisture)\b/u', (string)$e['wasser']) ? '' : RoboHubText::t('Water ')) . self::gespeichert($e['wasser']);
            }
            $nr = (int)($e['reihenfolge'] ?? 0);
            $zeilen[(int)$id] = ($nr > 0 ? $nr . '. ' : '') . ($namen[(string)$id] ?? $namen[(int)$id] ?? RoboHubText::t('Room %s', $id)) . ': ' . implode(' · ', $teile);
        }
        return $zeilen;
    }

    private function zeitplanSchaltbar(array $t): bool
    {
        if (!empty($t['ungueltig']) || ($t['art'] ?? '') === 'text') {
            return false;
        }
        if (($t['art'] ?? '') === 'maeher') {
            // Einschalten braucht einen aktiven Termin; Ausschalten geht immer.
            return isset($t['tabelle']) && (!empty($t['an']) || !empty($t['eintraege']));
        }
        return true;
    }

    private function zeitplaeneUebernehmen(array $termine): void
    {
        $this->WriteAttributeString('Zeitplaene', (string)json_encode(array_values($termine)));
        $zeilen = array_map(function (array $t): string { return ($t['an'] ? '✅ ' : '⏸️ ') . $this->zeitplanText($t); }, $termine);
        $this->MaintainVariable('Zeitplaene', RoboHubText::t('Schedules'), VARIABLETYPE_STRING, ['PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION], 95, true);
        $this->SetValue('Zeitplaene', $zeilen === [] ? RoboHubText::t('none') : implode("\n", $zeilen));
    }

    /** Mäh-Plan: „Plan Sommer · Mo, Mi 09:00–12:00 · alles; Sa 10:00–11:00 · Rasen". */
    private function maehplanText(array $t): string
    {
        $namen = $this->raumNamen();
        $gruppen = [];
        foreach ((array)($t['eintraege'] ?? []) as $e) {
            $was = $e['art'] === 'zonen'
                ? implode(', ', array_map(function ($z) use ($namen): string { return (string)($namen[(string)$z] ?? $namen[(int)$z] ?? RoboHubText::t('Zone %s', $z)); }, (array)$e['zonen']))
                : [RoboHubText::t('everything'), RoboHubText::t('Edge'), RoboHubText::t('Patrol')][['alle' => 0, 'kante' => 1, 'patrouille' => 2][$e['art']] ?? -1] ?? $e['art'];
            $schluessel = $e['von'] . ($e['bis'] !== null ? '–' . $e['bis'] : '') . ' · ' . $was;
            $gruppen[$schluessel][] = RoboHubText::tagCode((string)$e['tag']);
        }
        $teile = [];
        foreach ($gruppen as $wann => $tage) {
            $tage = array_values(array_unique($tage));
            $tageText = count($tage) === 7 ? RoboHubText::t('daily') : ($tage === ['Mon', 'Tue', 'Wed', 'Thu', 'Fri'] ? RoboHubText::t('weekdays') : implode(', ', array_map([RoboHubText::class, 'tag'], $tage)));
            $teile[] = $tageText . ' ' . $wann;
        }
        // Ohne Namen wie in der App gezählt: erster Plan = „Plan 1".
        $kopf = trim((string)($t['name'] ?? '')) !== '' ? RoboHubText::t('Plan "%s"', $t['name']) : RoboHubText::t('Plan %s%s', ((int)($t['nummer'] ?? $t['id']) + 1), ((int)($t['platz'] ?? 0) > 0 ? RoboHubText::t(' (map %s)', ((int)$t['platz'] + 1)) : ''));
        return $kopf . ($teile === [] ? RoboHubText::t(' · no appointments') : ' · ' . implode('; ', $teile));
    }

    /** Ein Termin in Klartext, mit Raumnamen aus der Karte: „07:00 · Mo, Mi, Fr · Vorrat, Küche · Saugen". */
    private function zeitplanText(array $t): string
    {
        if (($t['art'] ?? '') === 'text') {
            return (string)($t['text'] ?? '');   // Treiber liefert den fertigen Text (Worx)
        }
        if (($t['art'] ?? '') === 'maeher') {
            return $this->maehplanText($t);
        }
        $tage = array_map(function ($x): string { return RoboHubText::tagCode((string)$x); }, (array)($t['tage'] ?? []));
        if (!empty($t['einmalig'])) {
            $wann = RoboHubText::t('once');
        } elseif (count($tage) === 7) {
            $wann = RoboHubText::t('daily');
        } elseif ($tage === ['Mon', 'Tue', 'Wed', 'Thu', 'Fri']) {
            $wann = RoboHubText::t('weekdays');
        } else {
            $wann = $tage === [] ? RoboHubText::t('never') : implode(', ', array_map([RoboHubText::class, 'tag'], $tage));
        }
        $teile = [(string)($t['zeit'] ?? '?'), $wann];
        $namen = $this->raumNamen();
        switch ($t['art'] ?? '') {
            case 'raeume':
                $teile[] = implode(', ', array_map(function (array $r) use ($namen): string {
                    return (string)($namen[(string)$r['id']] ?? $namen[(int)$r['id']] ?? RoboHubText::t('Room %s', $r['id']));
                }, (array)($t['raeume'] ?? [])));
                $modi = array_values(array_unique(array_filter(array_column((array)($t['raeume'] ?? []), 'modus'))));
                if (count($modi) === 1) {
                    $teile[] = self::gespeichert($modi[0]);
                }
                break;
            case 'alle':
                $teile[] = RoboHubText::t('all rooms');
                if (!empty($t['modus'])) {
                    $teile[] = self::gespeichert($t['modus']);
                }
                break;
            case 'kurzbefehl':
                $teile[] = RoboHubText::t('Shortcut %s', (int)($t['kurzbefehl'] ?? 0));
                break;
        }
        if (!empty($t['ungueltig'])) {
            $teile[] = RoboHubText::t('⚠️ invalid');
        }
        return implode(' · ', $teile);
    }

    /** Kartendaten für die Kachel (ohne Umrechnungsdaten). */
    /** Raum-/Zonennamen zur Anzeige (gespeichert sprachneutral, siehe RoboHubText::raum). */
    private function raumNamen(): array
    {
        if ($this->istEurekaE20() && $this->ReadPropertyBoolean('EurekaGesamtkarte')) {
            return $this->eurekaKartenAnsicht()['raeume'] ?? [];
        }
        return array_map([RoboHubText::class, 'raum'], json_decode((string)$this->ReadAttributeString('Raeume'), true) ?: []);
    }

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

    /** Erkannte Bildformate (Dateikopf) → Dateiendung; anderes (z. B. eine HTML-Fehlerseite) wird nicht übernommen. */
    public static function bildEndung(string $daten): ?string
    {
        if (strncmp($daten, "\x89PNG\r\n\x1a\n", 8) === 0) {
            return 'png';
        }
        if (strncmp($daten, "\xFF\xD8\xFF", 3) === 0) {
            return 'jpg';
        }
        if (strncmp($daten, 'GIF87a', 6) === 0 || strncmp($daten, 'GIF89a', 6) === 0) {
            return 'gif';
        }
        if (strncmp($daten, 'RIFF', 4) === 0 && substr($daten, 8, 4) === 'WEBP') {
            return 'webp';
        }
        return null;
    }

    private const BILD_MAX_BYTES = 5 * 1024 * 1024;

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

    /** So viele Hindernisse mit Foto behält der Roboter für die Kachel. */
    private const HINDERNISSE_MAX = 3;

    /**
     * Hindernisliste aus dem Live-Rahmen: neue Einträge (neueste zuerst, höchstens HINDERNISSE_MAX) mit Foto holen,
     * verkleinert ins Attribut „Hindernisse“, Originale im Puffer „HindernisVoll“. Nur, wenn Kachel-Abschnitt oder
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
        $voll = json_decode($this->GetBuffer('HindernisVoll'), true) ?: [];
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
        $this->SetBuffer('HindernisVoll', (string)json_encode($voll));
        $this->SetBuffer('HindernisFehl', (string)json_encode(array_slice($fehl, -50, null, true)));
        $this->hindernisMedium();
        $this->kachelAktualisieren();
    }

    /** Vorschaubild für die Kachel: höchstens 240 px breit, JPEG; ohne GD das Original. Rückgabe base64. */
    public static function vorschauBild(string $jpeg): string
    {
        if (!function_exists('imagecreatefromstring')) {
            return base64_encode($jpeg);
        }
        $bild = @imagecreatefromstring($jpeg);
        if ($bild === false) {
            return base64_encode($jpeg);
        }
        // Ohne imagedestroy(): seit PHP 8.0 wirkungslos, in PHP 8.5 (Symcon) als veraltet gemeldet.
        if (imagesx($bild) > 240) {
            $bild = imagescale($bild, 240);
        }
        ob_start();
        imagejpeg($bild, null, 72);
        return base64_encode((string)ob_get_clean());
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
        $voll = json_decode($this->GetBuffer('HindernisVoll'), true) ?: [];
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
            $this->SetBuffer('HindernisVoll', (string)json_encode($voll));
        }
        return 'data:image/jpeg;base64,' . $b64;
    }

    /** Option HindernisMedium: neuestes Hindernisfoto als Medienobjekt „Hindernisfoto“ (Ident HindernisBild); aus → entfernen. */
    private function hindernisMedium(): void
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
        // Original aus dem Puffer, nach einem Neustart noch einmal vom Roboter.
        $uri = $this->hindernisFotoVoll($id);
        if ($uri === null) {
            return;
        }
        $b64 = substr($uri, strlen('data:image/jpeg;base64,'));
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

    /** Idents, die der Treiber als frei änderbar gemeldet hat (Nicht stören, Lautstärke). */
    private function schreibbar(): array
    {
        return json_decode((string)$this->ReadAttributeString('Schreibbar'), true) ?: [];
    }

    /**
     * Eingabe aus WebFront/Kachel/Skript prüfen, bevor etwas zum Roboter geht.
     * Ungültig → Protokoll + Kachel-Rückmeldung, Rückgabe null (Variable bleibt).
     */
    private function einstellungPruefen(string $ident, $wert)
    {
        $fehler = null;
        if ($ident === 'Lautstaerke') {
            $wert = (int)$wert;
            if ($wert < 0 || $wert > 100) {
                $fehler = RoboHubText::t('Volume must be between 0 and 100 %.');
            }
        } elseif ($ident === 'NichtStoeren') {
            $wert = (bool)$wert;
        } else {
            $wert = trim((string)$wert);
            if (!RoboHubModell::istUhrzeit($wert)) {
                $fehler = RoboHubText::t('Please enter the time as HH:MM (e.g. 22:00), not "%s".', $wert);
            }
        }
        if ($fehler !== null) {
            $this->protokolliere($fehler, KL_WARNING);
            $this->kachelAktualisieren('⛔ ' . $fehler);
            return null;
        }
        return $wert;
    }

    /** Darstellung einer änderbaren Einstellung: Schalter, Schieberegler oder Eingabefeld. */
    private function presSchreibbar(int $typ, string $suffix): array
    {
        if ($typ === VARIABLETYPE_BOOLEAN) {
            return ['PRESENTATION' => VARIABLE_PRESENTATION_SWITCH];
        }
        if ($typ === VARIABLETYPE_INTEGER) {
            return ['PRESENTATION' => VARIABLE_PRESENTATION_SLIDER, 'MIN' => 0, 'MAX' => 100, 'STEP_SIZE' => 5, 'SUFFIX' => $suffix, 'DIGITS' => 0];
        }
        // Freie Werte ohne Bereich brauchen die Eingabe-Darstellung (HeishaMon-Befund:
        // die reine Wertedarstellung kann keine Eingabe).
        return ['PRESENTATION' => VARIABLE_PRESENTATION_VALUE_INPUT, 'SUFFIX' => $suffix];
    }

    /** Übernimmt einen normalisierten Treiber-Zustand in die Variablen. */
    /** Roboter-Einstellungen (Saugstufe, Durchgänge, Nicht stören …) — die Variablen, die man umstellen kann. */
    private const EINSTELLUNGEN = ['Reinigungsmodus', 'Saugstufe', 'Wassermenge', 'Reinigungsroute', 'Teppichmodus', 'Durchgaenge', 'Kantenreinigung', 'BehaelterVoll',
        'Schnitthoehe', 'Scheinwerfer', 'Maehzeiten', 'Regenverzoegerung', 'Zeitzuschlag',
        'NichtStoeren', 'NichtStoerenVon', 'NichtStoerenBis', 'Lautstaerke'];

    /**
     * Property EinstellungenZeigen betrifft seit 0.19.2 nur noch den Überblick der Kachel (Thilo,
     * 24.10.2026: Variablen in der Instanz sollen bleiben). 0.19.0/0.19.1 haben die Variablen bei
     * ausgeschalteter Einstellung versteckt — das wird hier einmalig zurückgenommen.
     */
    private function einstellungenFreigeben(): void
    {
        if ($this->ReadAttributeBoolean('EinstellungenFreigegeben')) {
            return;
        }
        if (!$this->ReadPropertyBoolean('EinstellungenZeigen')) {
            foreach (self::EINSTELLUNGEN as $ident) {
                $vid = @IPS_GetObjectIDByIdent($ident, $this->InstanceID);
                if ($vid !== false && (bool)IPS_GetObject($vid)['ObjectIsHidden']) {
                    IPS_SetHidden($vid, false);
                }
            }
        }
        $this->WriteAttributeBoolean('EinstellungenFreigegeben', true);
    }

    private function uebernimm(array $daten): void
    {
        $werte    = (array)($daten['werte'] ?? []);
        $optionen = (array)($daten['optionen'] ?? []);
        $eureka = $this->istEurekaE20();
        if ($eureka) {
            // Die gemeinsamen Variablen sind für Eureka Auswahlen. Cloudwerte
            // können sie initialisieren, MQTT meldet ausschließlich Istwerte.
            $felder = self::EUREKA_EINSTELLUNGEN;
            $bisherigeOptionen = json_decode($this->ReadAttributeString('Optionen'), true) ?: [];
            foreach ($felder as $ident) {
                $istwert = $werte[$ident] ?? null;
                unset($werte[$ident]);
                if (!isset($optionen[$ident])) {
                    continue;
                }
                $gewaehlt = $this->hatVariable($ident) ? $this->GetValue($ident) : null;
                $werte[$ident] = is_int($gewaehlt) && $gewaehlt >= 0 && isset($optionen[$ident][$gewaehlt])
                    ? $gewaehlt
                    : ($istwert ?? ($ident === 'Durchgaenge' ? 1 : -1));
            }
            $optionen += array_intersect_key($bisherigeOptionen, array_flip($felder));
        }
        // Zusammenführen statt ersetzen: Echtzeit-Meldungen des Mähers tragen
        // die Einstellungen (Konfigurationskanal) nicht mit.
        $schreibbar = array_values(array_unique(array_merge($this->schreibbar(), array_map('strval', (array)($daten['schreibbar'] ?? [])))));
        $this->WriteAttributeString('Schreibbar', (string)json_encode($schreibbar));

        if ($eureka) {
            $this->eurekaErreichbarkeitAktualisieren($daten);
        } else {
            $online = (bool)($daten['online'] ?? true);
            $this->SetValue('Erreichbar', $online);
            if ($online) {
                $this->wiederErreichbar();   // auch per Echtzeit-Meldung
            }
        }
        if (is_array($daten['befehle'] ?? null)) {
            $this->befehleUebernehmen($daten['befehle']);
        }
        if (isset($daten['bild']) && (string)$daten['bild'] !== $this->ReadAttributeString('Bild')) {
            $this->WriteAttributeString('Bild', (string)$daten['bild']);
        }
        $this->produktBildPlanen(false);
        if (array_key_exists('Zustand', $werte) && $werte['Zustand'] !== null) {
            // „Lädt" bei vollem Akku = in der Station, voll (Forum lugge 144636/222: Saros 20 meldet in der Station dauerhaft 8
            // „Lädt", auch bei 100 %). Akku aus der Meldung, sonst der letzte bekannte (Echtzeit-Meldungen tragen ihn nicht immer).
            $akku = array_key_exists('Akku', $werte) && $werte['Akku'] !== null ? (int)$werte['Akku'] : $this->wert('Akku');
            $voll = self::zustandBeiVollemAkku((int)$werte['Zustand'], $akku === null ? null : (int)$akku);
            if ($voll !== (int)$werte['Zustand']) {
                $werte['Zustand'] = $voll;
                $werte['Laedt'] = false;
            }
            $this->zustandSeitMerken((int)$werte['Zustand']);
            $this->SetValue('Zustand', (int)$werte['Zustand']);
            $this->laufendeRaeumePruefen((int)$werte['Zustand']);
        }

        // Unveränderte Werte überspringen: Echtzeit-Meldungen tragen meist nur ein, zwei Änderungen, der
        // Konto-Stand enthält aber alle Felder — bisher MaintainVariable + Übersetzung für ~40 Variablen je
        // Meldung (Forum power1625 144636/75: Meldungen stauten sich ~4 min). Merker im Puffer (je Symcon-Start).
        $vorher = json_decode((string)$this->GetBuffer('Uebernommen'), true) ?: [];
        $jetzt = [];
        foreach (RoboHubModell::FELDER as $ident => [$name, $typ, $suffix, $stellen, $pos]) {
            if ($ident === 'Zustand' || !array_key_exists($ident, $werte) || $werte[$ident] === null) {
                continue;
            }
            if ($eureka && $ident === 'Durchgaenge') {
                $pos = self::EUREKA_POS_DURCHGAENGE;
            }
            $merker = md5((string)json_encode([$werte[$ident], $optionen[$ident] ?? null, in_array($ident, $schreibbar, true)]));
            $jetzt[$ident] = $merker;
            if (isset(self::ALTE_NAMEN[$ident])) {
                $this->alterStandardname($ident, RoboHubText::wert($name));
            }
            // Nur überspringen, wenn die Variable den Wert auch wirklich trägt (von Hand oder von älteren
            // Versionen geändert → neu schreiben).
            if (($vorher[$ident] ?? '') === $merker && $this->hatVariable($ident) && $this->GetValue($ident) === (isset($optionen[$ident]) && is_array($optionen[$ident]) ? (int)$werte[$ident] : $this->typisiere($typ, $werte[$ident]))) {
                continue;
            }
            // Leerer Text leert nur eine vorhandene Variable, legt aber keine an (Dreame-Sauger leeren
            // „Letzte Meldung" bei jedem Abruf — nur wer sie aus 0.37.3 hat, soll sie verlieren).
            if ($werte[$ident] === '' && !$this->hatVariable($ident)) {
                continue;
            }
            if (isset($optionen[$ident]) && is_array($optionen[$ident])) {
                // Einstellbar mit Auswahlliste → Integer + Aufzählung + Aktion.
                $this->MaintainVariable($ident, $this->einstellungsName($ident), VARIABLETYPE_INTEGER, $this->presEnum($optionen[$ident]), $pos, true);
                $this->EnableAction($ident);
                $this->SetValue($ident, (int)$werte[$ident]);
                continue;
            }
            if (in_array($ident, $schreibbar, true)) {
                $this->MaintainVariable($ident, RoboHubText::wert($name), $typ, $this->presSchreibbar($typ, $suffix), $pos, true);
                $this->EnableAction($ident);
                $this->SetValue($ident, $this->typisiere($typ, $werte[$ident]));
                continue;
            }
            // Wertanzeige laut Symcon-Doku: DIGITS nur bei Ganz-/Kommazahlen (Symcon 9.1 warnt sonst
            // bei jedem Abruf „Parameter DIGITS is not defined for this presentation", Forum 14.10.2026).
            $pres = ['PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION];
            if ($typ !== VARIABLETYPE_BOOLEAN) {
                $pres['SUFFIX'] = $suffix;
            }
            if ($typ === VARIABLETYPE_INTEGER || $typ === VARIABLETYPE_FLOAT) {
                $pres['DIGITS'] = $stellen;
            }
            $this->MaintainVariable($ident, RoboHubText::wert($name), $typ, $pres, $pos, true);
            $this->SetValue($ident, $this->typisiere($typ, $werte[$ident]));
        }
        $this->SetBuffer('Uebernommen', (string)json_encode(array_replace($vorher, $jetzt)));
        if (array_key_exists('Fehler', $werte) && $werte['Fehler'] !== null) {
            $this->fehlerMelden((string)$werte['Fehler']);
        }
        $this->teilVariable();
        $this->WriteAttributeString('Optionen', (string)json_encode($optionen));

        if (array_key_exists('zeitplaene', $daten) && is_array($daten['zeitplaene'])) {
            $this->zeitplaeneUebernehmen($daten['zeitplaene']);
        }

        if (isset($daten['roh'])) {
            $roh = (string)json_encode($daten['roh'], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
            $this->WriteAttributeString('LetzteRohdaten', $roh);
            if (!$this->istEurekaE20()) {
                $this->SendDebug('Rohdaten', $roh, 0);
            }
        }
    }

    // Takt der Live-Karte während der Arbeit (Sauger: Kartenrahmen klein, Mäher: ganze Gerätedaten).
    private const LIVE_SAUGER_S = 30;
    private const LIVE_NACHLADEN_S = 60;
    private const LIVE_MAEHER_S = 60;

    /**
     * ROBO_LiveKarteLaden($id): string — aktuelle Karte mit gefahrenem Weg und
     * Roboterposition holen (läuft während der Arbeit von selbst).
     */
    public function LiveKarteLaden(): string
    {
        if (!$this->ReadAttributeBoolean('LiveAktiv')) {
            $this->SetTimerInterval('LiveKarte', 0);   // Nachladen nach Arbeitsende: nur einmal
        }
        // Schickt der Roboter die Live-Karte gerade selbst (Roborock Q7), ersetzt das den Abruf im Takt.
        $push = (int)$this->GetBuffer('PushKarte');
        if ($push > 0 && time() - $push < self::PUSH_KARTE_GUELTIG_S && $this->ReadAttributeBoolean('LiveAktiv')) {
            return RoboHubText::t('ℹ️ The robot sends its live map by itself right now (last %s) — no request needed.', date('H:i:s', $push));
        }
        $antwort = $this->frageKonto(['Aktion' => 'livekarte', 'Geraet' => $this->ReadPropertyString('GeraetID'), 'Teppich' => $this->ReadPropertyBoolean('KarteTeppich'),
            'Raeume' => json_decode((string)$this->ReadAttributeString('Raeume'), true) ?: []]);
        if (!$antwort['ok']) {
            $this->SendDebug('Live-Karte', (string)$antwort['fehler'], 0);
            return '⛔ ' . $antwort['fehler'];
        }
        $d = (array)$antwort['daten'];
        $this->raumEinstellungenMerken($d, 'liveKarte');
        $this->raumEinstellungenVariable();
        if (isset($d['hindernisse']) && is_array($d['hindernisse'])) {
            try {
                $this->hindernisseVerarbeiten($d['hindernisse']);
            } catch (Throwable $e) {
                $this->SendDebug('Hindernisfotos', $e->getMessage(), 0);
            }
        }
        if ((string)($d['bild'] ?? '') === '') {
            return RoboHubText::t('ℹ️ No current map delivered.');
        }
        return $this->liveKarteSpeichern($d);
    }

    /** Sekunden, die eine vom Roboter gepushte Live-Karte den regelmäßigen Abruf ersetzt. */
    private const PUSH_KARTE_GUELTIG_S = 45;

    /** Live-Karte, die der Roboter selbst geschickt hat (Roborock Q7): wie ein Abruf übernehmen, wenn die Live-Karte an ist. */
    private function pushKarteUebernehmen(array $d): void
    {
        if (!$this->ReadPropertyBoolean('LiveKarte') || !$this->ReadPropertyBoolean('KarteZeigen') || (string)($d['bild'] ?? '') === '') {
            return;
        }
        $this->SetBuffer('PushKarte', (string)time());
        $this->WriteAttributeInteger('LetzteEchtzeit', time());
        $this->SendDebug('Live-Karte', $this->liveKarteSpeichern($d) . ' (vom Roboter geschickt)', 0);
    }

    /** Geladene oder gepushte Live-Karte speichern, Bild und Kachel nachziehen. */
    private function liveKarteSpeichern(array $d): string
    {
        $weg = array_values((array)($d['weg'] ?? []));
        if ($weg === [] && !$this->ReadAttributeBoolean('LiveAktiv')) {
            // Nach Auftragsende löscht der Roboter den Weg im Kartenrahmen (Live-Befund Barny
            // 12.10.2026) — der fertige Weg soll bis zur nächsten Arbeit stehen bleiben.
            $weg = (array)((json_decode((string)$this->ReadAttributeString('Karte'), true) ?: [])['weg'] ?? []);
        }
        $this->WriteAttributeString('Karte', (string)json_encode([
            'bild' => (string)$d['bild'], 'marken' => array_values((array)($d['marken'] ?? [])),
            'station' => $d['station'] ?? null, 'format' => (float)($d['format'] ?? 1.0),
            'geometrie' => $d['geometrie'] ?? null, 'weg' => $weg,
            'roboter' => $d['roboter'] ?? null, 'live' => time(),
        ]));
        $this->kartenBildPlanen();
        $this->kachelAktualisieren();
        $punkte = 0;
        foreach ((array)($d['weg'] ?? []) as $s) {
            $punkte += count((array)$s);
        }
        return RoboHubText::t('✅ Live map loaded: %s waypoints%s', $punkte, (isset($d['roboter']) ? RoboHubText::t(', robot on the map.') : '.'));
    }

    /** Zustand → Live-Takt an/aus. Am Ende der Arbeit einmal den fertigen Weg holen. */
    private function liveSteuern(): void
    {
        $zustand = $this->hatVariable('Zustand') ? (int)$this->GetValue('Zustand') : RoboHubModell::ZUSTAND_UNBEKANNT;
        $aktiv = $this->ReadPropertyBoolean('LiveKarte') && $this->ReadPropertyBoolean('KarteZeigen')
            && in_array($zustand, [RoboHubModell::ZUSTAND_REINIGT, RoboHubModell::ZUSTAND_PAUSIERT, RoboHubModell::ZUSTAND_ZURUECK], true);
        $war = $this->ReadAttributeBoolean('LiveAktiv');
        if ($aktiv === $war) {
            return;
        }
        $this->WriteAttributeBoolean('LiveAktiv', $aktiv);
        $takt = $this->klasse() === RoboHubModell::KLASSE_MAEHER ? self::LIVE_MAEHER_S : self::LIVE_SAUGER_S;
        $this->SetTimerInterval('LiveKarte', $aktiv ? $takt * 1000 : 0);
        // Beim Start sofort, am Ende ein letztes Mal (fertiger Weg bleibt bis zur nächsten Arbeit stehen).
        $this->LiveKarteLaden();
        if (!$aktiv) {
            // 0.59.1 (Forum alsk1 144636/194): Der Zustand wechselt oft, bevor der Roboter seine Karte mit der Position in
            // der Station nachgeführt hat — dann stand er auf der Karte daneben. Eine Minute später noch einmal laden.
            $this->SetTimerInterval('LiveKarte', self::LIVE_NACHLADEN_S * 1000);
        }
    }

    /** Echtzeit-Position [x mm, y mm, Winkel] auf die angezeigte Karte setzen. */
    private function positionUebernehmen(array $pos): void
    {
        $karte = json_decode((string)$this->ReadAttributeString('Karte'), true) ?: [];
        if (!is_array($karte['geometrie'] ?? null) || !isset($pos[0], $pos[1])) {
            return;
        }
        $karte['roboter'] = RoboHubKartenbild::prozentPunkt($karte['geometrie'], (float)$pos[0], (float)$pos[1]) + ['winkel' => (int)($pos[2] ?? 0)];
        $this->WriteAttributeString('Karte', (string)json_encode($karte));
        $this->kartenBildPlanen();
    }

    /** Leer, sobald eine gemeinsame, gebundene Raumliste zur Auswahl vorliegt. */
    private function eurekaRaumHinweis(): string
    {
        if (!$this->eurekaRaumquelleVerfuegbar()) {
            return RoboHubText::t('Room cleaning unavailable: the partition token is missing or malformed in the Symcon service.');
        }
        $partition = $this->eurekaPartitionsdaten();
        $gesamt = $this->ReadPropertyBoolean('EurekaGesamtkarte');
        if ($gesamt && $this->GetBuffer('EurekaRaumLadefehler') !== '') {
            return $this->GetBuffer('EurekaRaumLadefehler');
        }
        if ($gesamt && $this->eurekaKartenAnsicht() === []) {
            return RoboHubText::t('Room cleaning unavailable: reload the rooms.');
        }
        if ($gesamt !== (($partition['schema'] ?? null) === RoboHubEurekaGesamtkarte::SCHEMA) ||
            RoboHubEurekaRaeume::auswahlbindung($partition) === '') {
            return RoboHubText::t('Room cleaning unavailable: reload the rooms.');
        }
        if ($this->raumNamen() === []) {
            return $gesamt ? RoboHubText::t('Eureka: Confirm the room labels in the device form.')
                : RoboHubText::t('Room cleaning unavailable: reload the rooms.');
        }
        return '';
    }

    private function eurekaRaumquelleVerfuegbar(): bool
    {
        return $this->ReadPropertyBoolean('EurekaGesamtkarte') || RoboHubEurekaPartition::istKonfiguriert();
    }

    private function eurekaKartenAnsicht(): array
    {
        $karte = json_decode($this->ReadAttributeString('EurekaKartenAnsicht'), true) ?: [];
        return ($karte['geraet'] ?? null) === $this->ReadPropertyString('GeraetID') &&
            ($karte['konto'] ?? null) === (int)(IPS_GetInstance($this->InstanceID)['ConnectionID'] ?? 0) ? $karte : [];
    }

    private function eurekaPartitionsdaten(): array
    {
        if ($this->ReadPropertyBoolean('EurekaGesamtkarte')) {
            return $this->eurekaKartenAnsicht()['partition'] ?? [];
        }
        return json_decode($this->ReadAttributeString('EurekaPartition'), true) ?: [];
    }

    private function eurekaRaumstatusAktualisieren(): void
    {
        $this->MaintainVariable('EurekaRaumstatus', RoboHubText::t('Room cleaning status'), VARIABLETYPE_STRING,
            ['PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION], self::EUREKA_POS_RAUMSTATUS, true);
        $this->eurekaRaumpositionSetzen('EurekaRaumstatus', self::EUREKA_POS_RAUMSTATUS);
        $hinweis = $this->eurekaRaumquelleVerfuegbar() ? $this->GetBuffer('EurekaRaumLadefehler') : '';
        $hinweis = $hinweis ?: $this->eurekaRaumHinweis();
        $this->SetValue('EurekaRaumstatus', $hinweis !== '' ? $hinweis : RoboHubText::t('Rooms available for selection.'));
    }

    private function eurekaNativeRaumbindung(string $partition): string
    {
        if ($partition === '' || $this->ReadPropertyBoolean('Deaktiviert') ||
            ($konto = (int)(IPS_GetInstance($this->InstanceID)['ConnectionID'] ?? 0)) <= 0 ||
            ($geraet = $this->ReadPropertyString('GeraetID')) === '') {
            return '';
        }
        return hash('sha256', serialize([$konto, $geraet, $partition]));
    }

    private function eurekaRaumpositionSetzen(string $ident, int $position): void
    {
        $objekt = @IPS_GetObjectIDByIdent($ident, $this->InstanceID);
        if ($objekt !== false && IPS_GetObject($objekt)['ObjectPosition'] !== $position) {
            IPS_SetPosition($objekt, $position);
        }
    }

    private function eurekaNativeRaeumeAktualisieren(): void
    {
        $partition = RoboHubEurekaRaeume::auswahlbindung($this->eurekaPartitionsdaten());
        $alt = json_decode($this->ReadAttributeString('EurekaRaumVariablen'), true) ?: [];
        $raeume = $partition === '' ? [] : $this->raumNamen();
        $ids = $partition === '' ? $alt : array_keys($raeume);
        sort($ids, SORT_NUMERIC);
        $ende = self::EUREKA_POS_RAUMSCHALTER + count($ids);

        $this->MaintainVariable('EurekaRaeumeAktualisieren', RoboHubText::t('Reload rooms'), VARIABLETYPE_INTEGER,
            $this->presEnum([1 => 'Reload rooms']), self::EUREKA_POS_RAEUME_LADEN, true);
        $this->EnableAction('EurekaRaeumeAktualisieren');
        $this->MaintainVariable('EurekaAuswahlReinigen', RoboHubText::t('Clean selected rooms'), VARIABLETYPE_INTEGER,
            $this->presEnum([1 => 'Clean selected rooms']), $ende, true);
        $this->EnableAction('EurekaAuswahlReinigen');
        $this->eurekaRaumpositionSetzen('Raum', self::EUREKA_POS_RAUM);
        $this->eurekaRaumpositionSetzen('Durchgaenge', self::EUREKA_POS_DURCHGAENGE);
        $this->eurekaRaumpositionSetzen('EurekaRaeumeAktualisieren', self::EUREKA_POS_RAEUME_LADEN);
        $this->eurekaRaumpositionSetzen('EurekaAuswahlReinigen', $ende);

        if ($partition === '') {
            // Bestehende WebFront-Objekte bis zur ersten gültigen gemeinsamen Liste erhalten.
            foreach ($ids as $position => $id) {
                $ident = 'EurekaRaumID' . (int)$id;
                if ($this->hatVariable($ident)) {
                    $this->eurekaRaumpositionSetzen($ident, self::EUREKA_POS_RAUMSCHALTER + $position);
                    $this->SetValue($ident, false);
                }
            }
            $this->SetBuffer('EurekaNativeRaumbindung', '');
            return;
        }
        $bindung = $this->eurekaRaumHinweis() === '' && $this->GetBuffer('EurekaRaumLadefehler') === ''
            ? $this->eurekaNativeRaumbindung($partition) : '';
        $zuruecksetzen = $bindung === '' || $bindung !== $this->GetBuffer('EurekaNativeRaumbindung');
        foreach (array_diff($alt, array_keys($raeume)) as $id) {
            $this->MaintainVariable('EurekaRaumID' . (int)$id, '', VARIABLETYPE_BOOLEAN, '', 0, false);
        }
        foreach ($ids as $position => $id) {
            $name = $raeume[$id];
            $ident = 'EurekaRaumID' . $id;
            $pos = self::EUREKA_POS_RAUMSCHALTER + $position;
            $this->MaintainVariable($ident, $name, VARIABLETYPE_BOOLEAN, ['PRESENTATION' => VARIABLE_PRESENTATION_SWITCH], $pos, true);
            $this->eurekaRaumpositionSetzen($ident, $pos);
            $objekt = IPS_GetObjectIDByIdent($ident, $this->InstanceID);
            if ($objekt !== false && IPS_GetName($objekt) !== $name) {
                IPS_SetName($objekt, $name);
            }
            $this->EnableAction($ident);
            if ($zuruecksetzen) {
                $this->SetValue($ident, false);
            }
        }
        $this->WriteAttributeString('EurekaRaumVariablen', json_encode(array_keys($raeume), JSON_THROW_ON_ERROR));
        $this->SetBuffer('EurekaNativeRaumbindung', $bindung);
    }

    private function eurekaNativeRaumaktion(string $ident, mixed $wert): void
    {
        $sem = self::EUREKA_RAUM_SEMAPHOR . $this->InstanceID;
        if (!IPS_SemaphoreEnter($sem, 1)) {
            echo '⛔ ' . RoboHubText::t('A room action is already in progress.');
            return;
        }
        try {
            $hinweis = $this->eurekaRaumHinweis() ?: $this->GetBuffer('EurekaRaumLadefehler');
            $partition = RoboHubEurekaRaeume::auswahlbindung($this->eurekaPartitionsdaten());
            $bindung = $this->eurekaNativeRaumbindung($partition);
            if ($hinweis !== '' || $bindung === '' || $bindung !== $this->GetBuffer('EurekaNativeRaumbindung')) {
                echo '⛔ ' . ($hinweis ?: RoboHubText::t('Eureka room identity is missing — reload the rooms.'));
                return;
            }
            $schalter = [];
            $auswahl = [];
            foreach (array_keys($this->raumNamen()) as $id) {
                $name = 'EurekaRaumID' . $id;
                if ($this->hatVariable($name)) {
                    $schalter[$name] = (int)$id;
                    if ($this->GetValue($name)) {
                        $auswahl[$name] = (int)$id;
                    }
                }
            }
            $limit = RoboHubEurekaProtokoll::MAX_RAEUME_PRO_AUFTRAG;
            if (isset($schalter[$ident]) && is_bool($wert)) {
                if ($wert && !isset($auswahl[$ident]) && count($auswahl) >= $limit) {
                    echo '⛔ ' . RoboHubText::t('Select between 1 and %s rooms per cleaning job.', $limit);
                    return;
                }
                $this->SetValue($ident, $wert);
            } elseif ($ident === 'EurekaAuswahlReinigen' && $wert === 1) {
                if ($auswahl === [] || count($auswahl) > $limit) {
                    echo '⛔ ' . RoboHubText::t('Select between 1 and %s rooms per cleaning job.', $limit);
                    return;
                }
                foreach (array_keys($auswahl) as $name) {
                    $this->SetValue($name, false);
                }
                $parameter = ['raeume' => array_values($auswahl), 'raumauswahl' => $partition];
            }
        } finally {
            IPS_SemaphoreLeave($sem);
        }
        if (isset($parameter)) {
            $this->fuehreAus('raum', $parameter, 'Raumschalter');
        }
    }

    /** ROBO_RaeumeLaden($id): string — Raum-/Zonenliste aus der Karte neu holen. */
    public function RaeumeLaden(): string
    {
        $text = $this->ladeRaeume(true);
        if ($this->istEurekaE20()) {
            $this->kachelAktualisieren($text);
        }
        return $text;
    }

    private function ladeRaeume(bool $manuell = false): string
    {
        if (!$this->istEurekaE20()) {
            return $this->raeumeAbrufen($manuell);
        }
        $sem = self::EUREKA_RAUM_SEMAPHOR . $this->InstanceID;
        if (!IPS_SemaphoreEnter($sem, 1)) {
            return '⛔ Eureka: Raumliste wird bereits geladen.';
        }
        try {
            if ($this->ReadPropertyBoolean('EurekaGesamtkarte')) {
                $this->WriteAttributeInteger('RaeumeStand', time());
                $text = $this->eurekaKartenAnfrage(['Aktion' => 'raeume']);
                $this->SetBuffer('EurekaRaumLadefehler', str_starts_with($text, '⛔ ') ? substr($text, strlen('⛔ ')) : '');
            } elseif (RoboHubEurekaPartition::istKonfiguriert()) {
                $text = $this->raeumeAbrufen($manuell);
                $this->SetBuffer('EurekaRaumLadefehler', str_starts_with($text, '⛔ ') ? substr($text, strlen('⛔ ')) : '');
            } else {
                $this->SetBuffer('EurekaRaumLadefehler', '');
                $this->WriteAttributeInteger('RaeumeStand', time());
                $text = '⛔ ' . $this->eurekaRaumHinweis();
            }
            $this->eurekaRaumstatusAktualisieren();
            $this->eurekaNativeRaeumeAktualisieren();
            return $text;
        } finally {
            IPS_SemaphoreLeave($sem);
        }
    }

    /** Bestätigt genau das Raumlabel aus der angezeigten aktuellen Kartenansicht. */
    public function EurekaRaumBestaetigen(int $Raum, string $Name, string $Ansicht): string
    {
        if (!$this->istEurekaE20() || !$this->ReadPropertyBoolean('EurekaGesamtkarte')) {
            return '⛔ ' . RoboHubText::t('Eureka: Room control from the whole map is disabled for this device.');
        }
        $sem = self::EUREKA_RAUM_SEMAPHOR . $this->InstanceID;
        if (!IPS_SemaphoreEnter($sem, 1)) {
            return '⛔ ' . RoboHubText::t('A room action is already in progress.');
        }
        try {
            $Name = trim($Name);
            if ($Raum > 0 && $Name === '') {
                $Name = $this->eurekaKartenAnsicht()['namensvorschlaege'][$Raum] ?? '';
            }
            $vorher = $this->eurekaKartenAnsicht()['ansicht'] ?? '';
            $text = $this->eurekaKartenAnfrage(['Aktion' => 'eurekaRaumBestaetigen',
                'Ansicht' => $Ansicht, 'Raum' => $Raum, 'Name' => $Name]);
            if (!str_starts_with($text, '⛔ ') || $vorher !== ($this->eurekaKartenAnsicht()['ansicht'] ?? '')) {
                $this->eurekaRaumstatusAktualisieren();
                $this->eurekaNativeRaeumeAktualisieren();
                $this->kachelAktualisieren($text);
                $this->ReloadForm();
            }
            return $text;
        } finally {
            IPS_SemaphoreLeave($sem);
        }
    }

    private function eurekaKartenAnfrage(array $anfrage): string
    {
        $antwort = $this->frageKonto($anfrage + ['EurekaGesamtInstanz' => $this->InstanceID,
            'Geraet' => $this->ReadPropertyString('GeraetID')]);
        if (!$antwort['ok']) {
            if (isset($antwort['eurekaKartenstand'])) {
                $this->eurekaKartenstandUebernehmen($antwort['eurekaKartenstand']);
            }
            return '⛔ ' . $antwort['fehler'];
        }
        return $this->eurekaKartenstandUebernehmen($antwort['daten'],
            $anfrage['Aktion'] === 'eurekaRaumBestaetigen' && $anfrage['Raum'] === 0);
    }

    private function eurekaKartenstandUebernehmen(array $daten, bool $zurueckgesetzt = false): string
    {
        if ($daten === []) {
            $this->WriteAttributeString('EurekaKartenAnsicht', '{}');
            $this->WriteAttributeString('Karte', '{}');
            $this->WriteAttributeInteger('RaeumeStand', 0);
            $this->SetBuffer('EurekaRaumLadefehler', '');
            $this->MaintainVariable('Raum', '', VARIABLETYPE_INTEGER, '', 0, false);
            foreach (json_decode($this->ReadAttributeString('EurekaRaumVariablen'), true) ?: [] as $id) {
                $this->MaintainVariable('EurekaRaumID' . (int)$id, '', VARIABLETYPE_BOOLEAN, '', 0, false);
            }
            $this->WriteAttributeString('EurekaRaumVariablen', '[]');
            $this->kartenBildPlanen();
            return '⛔ ' . $this->eurekaRaumHinweis();
        }
        $partition = $daten['eurekaPartition'] ?? null;
        if (($partition['schema'] ?? null) !== RoboHubEurekaGesamtkarte::SCHEMA ||
            RoboHubEurekaRaeume::auswahlbindung($partition) === '') {
            return '⛔ ' . RoboHubText::t('Eureka room identity is missing — reload the rooms.');
        }
        $raeume = $daten['raeume'];
        $alt = $this->eurekaKartenAnsicht();
        // Alte Namen bleiben nach einem Entzug als Vorschlag für die erneute Bestätigung erhalten.
        $vorschlaege = !$zurueckgesetzt && ($alt['houseId'] ?? null) === $daten['eurekaKarte']['houseId']
            ? array_diff_key(($alt['raeume'] ?? []) + ($alt['namensvorschlaege'] ?? []), $raeume) : [];
        $this->WriteAttributeString('EurekaKartenAnsicht', json_encode($daten['eurekaKarte'] + [
            'geraet' => $this->ReadPropertyString('GeraetID'),
            'konto' => (int)(IPS_GetInstance($this->InstanceID)['ConnectionID'] ?? 0),
            'partition' => $partition, 'raeume' => $raeume,
            'namensvorschlaege' => $vorschlaege,
        ], JSON_THROW_ON_ERROR));
        $this->MaintainVariable('Raum', RoboHubText::t('Clean room'), VARIABLETYPE_INTEGER,
            $this->presEnum($raeume), self::EUREKA_POS_RAUM, $raeume !== []);
        if ($raeume !== []) {
            $this->EnableAction('Raum');
        }
        $marken = [];
        foreach ($daten['marken'] as $marke) {
            if (isset($raeume[$marke['id']])) {
                $marke['name'] = $raeume[$marke['id']];
                $marken[] = $marke;
            }
        }
        $this->WriteAttributeString('Karte', json_encode([
            'bild' => $daten['bild'], 'marken' => $marken, 'format' => $daten['format'], 'station' => null,
        ], JSON_THROW_ON_ERROR));
        if (($alt['vorschau'] ?? null) !== $daten['eurekaKarte']['vorschau'] ||
            ($alt['raeume'] ?? null) !== $raeume) {
            $this->kartenBildPlanen();
        }
        $this->SetBuffer('EurekaRaumLadefehler', '');
        $this->WriteAttributeInteger('RaeumeStand', time());
        return $raeume === [] ? 'ℹ️ ' . RoboHubText::t('Eureka: Confirm the room labels in the device form.')
            : RoboHubText::t('✅ %s rooms/zones: %s.', count($raeume), implode(', ', $raeume));
    }

    private function raeumeAbrufen(bool $manuell): string
    {
        $this->WriteAttributeInteger('RaeumeStand', time());
        $this->WriteAttributeBoolean('TeppichGeladen', $this->ReadPropertyBoolean('KarteTeppich'));
        $antwort = $this->frageKonto(['Aktion' => 'raeume', 'Geraet' => $this->ReadPropertyString('GeraetID'), 'Teppich' => $this->ReadPropertyBoolean('KarteTeppich')]);
        if (!$antwort['ok']) {
            $this->SendDebug('Räume', (string)$antwort['fehler'], 0);
            return '⛔ ' . $antwort['fehler'];
        }
        $daten = (array)$antwort['daten'];
        $partition = null;
        if ($this->istEurekaE20()) {
            $partition = is_array($daten['eurekaPartition'] ?? null) ? $daten['eurekaPartition'] : [];
            if (RoboHubEurekaRaeume::auswahlbindung($partition) === '') {
                return '⛔ ' . RoboHubText::t('Eureka room identity is missing — reload the rooms.');
            }
            $altRoh = $this->ReadAttributeString('EurekaPartition');
            $alt = json_decode($altRoh, true);
            if (!$manuell && ($altRoh !== '' || $this->raumNamen() !== []) &&
                !in_array(RoboHubEurekaRaeume::partitionsidentitaetVergleichen(is_array($alt) ? $alt : [], $partition), ['gleich', 'nur-raster-abweichend'], true)) {
                return '⛔ ' . RoboHubText::t('Eureka room identity has changed. Reload the rooms and select them again.');
            }
        }
        if (isset($daten['zeitplanRoh'])) {
            $this->WriteAttributeString('ZeitplanRoh', (string)$daten['zeitplanRoh']);
        }
        $this->raumEinstellungenMerken($daten, (string)($daten['raumEinstellungenQuelle'] ?? 'gespeicherteKarte'));
        if (isset($daten['kartenobjektInfo'])) {
            $q = json_decode((string)$this->ReadAttributeString('RaumEinstellungenQuellen'), true) ?: [];
            $q['kartenobjektInfo'] = date('d.m.Y H:i:s') . ' ' . $daten['kartenobjektInfo'];
            $this->WriteAttributeString('RaumEinstellungenQuellen', (string)json_encode($q));
        }
        if (isset($daten['programme']) && is_array($daten['programme'])) {
            $this->programmeUebernehmen($daten['programme']);
        }
        $raeume = [];
        foreach ((array)($daten['raeume'] ?? []) as $id => $name) {
            $raeume[(int)$id] = (string)$name;
        }
        if ((string)($daten['bild'] ?? '') !== '' && !$this->ReadAttributeBoolean('LiveAktiv')) {
            $this->WriteAttributeString('Karte', (string)json_encode([
                'bild' => (string)$daten['bild'], 'marken' => array_values((array)($daten['marken'] ?? [])),
                'station' => $daten['station'] ?? null, 'format' => (float)($daten['format'] ?? 1.0),
                'geometrie' => $daten['geometrie'] ?? null,
            ]));
            $this->kartenBildPlanen();
        }
        if (count($raeume) === 0) {
            if (isset($daten['zeitplaene']) && is_array($daten['zeitplaene'])) {
                $this->zeitplaeneUebernehmen($daten['zeitplaene']);
            }
            return RoboHubText::t('ℹ️ No rooms/zones found — the robot has no saved map yet, or its map format is not known yet (debug "Karte").');
        }
        $alt = json_decode((string)$this->ReadAttributeString('Raeume'), true) ?: [];
        if ($alt != $raeume || !$this->hatVariable('Raum')) {
            $this->WriteAttributeString('Raeume', (string)json_encode($raeume));
            $this->MaintainVariable('Raum', $this->klasse() === RoboHubModell::KLASSE_MAEHER ? RoboHubText::t('Mow zone') : RoboHubText::t('Clean room'), VARIABLETYPE_INTEGER, $this->presEnum(array_map([RoboHubText::class, 'raum'], $raeume)), $partition !== null ? self::EUREKA_POS_RAUM : 6, true);
            $this->EnableAction('Raum');
        }
        if ($partition !== null) {
            $this->WriteAttributeString('EurekaPartition', (string)json_encode($partition));
        }
        // Nach den Raum-/Zonennamen, damit die Pläne schon die neuen Namen tragen.
        if (isset($daten['zeitplaene']) && is_array($daten['zeitplaene'])) {
            $this->zeitplaeneUebernehmen($daten['zeitplaene']);
        }
        $this->raumEinstellungenVariable();
        if ($partition === null) {
            $this->kachelAktualisieren();
        }
        return RoboHubText::t('✅ %s rooms/zones: %s.', count($raeume), implode(', ', $raeume));
    }

    /**
     * Programmliste merken; Variable „Programm starten" erst, wenn es Programme gibt.
     * Ohne Programme bleibt eine vorhandene Variable stehen (Verknüpfungen des Nutzers).
     */
    private function programmeUebernehmen(array $liste): void
    {
        $programme = [];
        foreach ($liste as $id => $name) {
            if ((int)$id > 0) {
                $programme[(int)$id] = (string)$name;
            }
        }
        $alt = json_decode((string)$this->ReadAttributeString('Programme'), true) ?: [];
        if ($alt == $programme && ($programme === [] || $this->hatVariable('Programm'))) {
            return;
        }
        $this->WriteAttributeString('Programme', (string)json_encode($programme));
        if ($programme !== [] || $this->hatVariable('Programm')) {
            $this->MaintainVariable('Programm', RoboHubText::t('Start routine'), VARIABLETYPE_INTEGER, $this->presEnum($programme), 6, true);
            $this->EnableAction('Programm');
        }
    }

    private function kachelProgramme(): array
    {
        $aus = [];
        foreach (json_decode((string)$this->ReadAttributeString('Programme'), true) ?: [] as $id => $name) {
            $aus[] = ['id' => (int)$id, 'name' => (string)$name];
        }
        return $aus;
    }

    private function typisiere(int $typ, $wert)
    {
        switch ($typ) {
            case VARIABLETYPE_BOOLEAN: return (bool)$wert;
            case VARIABLETYPE_INTEGER: return (int)round((float)$wert);
            case VARIABLETYPE_FLOAT:   return (float)$wert;
            default:                   return (string)RoboHubText::wert((string)$wert);
        }
    }

    private function taktSekunden(): int
    {
        $basis = max(30, $this->ReadPropertyInteger('Intervall'));
        $zustand = $this->hatVariable('Zustand') ? (int)$this->GetValue('Zustand') : RoboHubModell::ZUSTAND_UNBEKANNT;
        $aktiv = in_array($zustand, [RoboHubModell::ZUSTAND_REINIGT, RoboHubModell::ZUSTAND_ZURUECK, RoboHubModell::ZUSTAND_STATIONSARBEIT, RoboHubModell::ZUSTAND_KARTIERUNG], true);
        // Kommen Echtzeit-Meldungen, braucht es die schnelle Abfrage nicht.
        $echtzeit = time() - $this->ReadAttributeInteger('LetzteEchtzeit') < 600;
        return ($aktiv && !$echtzeit) ? min($basis, self::TAKT_AKTIV_S) : $basis;
    }

    private function klasse(): string
    {
        return $this->ReadPropertyString('Klasse') === RoboHubModell::KLASSE_MAEHER ? RoboHubModell::KLASSE_MAEHER : RoboHubModell::KLASSE_SAUGER;
    }

    private function zustandsOptionen(string $klasse): array
    {
        $map = [];
        foreach (array_keys(RoboHubModell::ZUSTAENDE) as $wert) {
            if ($klasse === RoboHubModell::KLASSE_SAUGER && $wert === RoboHubModell::ZUSTAND_WETTERPAUSE) {
                continue;
            }
            $map[$wert] = RoboHubModell::zustandsName($wert, $klasse);
        }
        return $map;
    }

    private function befehlsOptionen(string $klasse): array
    {
        $bekannt = $this->bekannteBefehle();
        $map = [];
        foreach (RoboHubModell::BEFEHLE as $wert => [$name]) {
            if (in_array($wert, $bekannt, true)) {
                $map[$wert] = $name;
            }
        }
        return $map;
    }

    /** Befehlswerte, die das Gerät laut Treiber kennt (vor dem ersten Abruf: alle). */
    private function bekannteBefehle(): array
    {
        $liste = json_decode($this->ReadAttributeString('Befehle'), true);
        // Vor dem ersten Abruf nur die Grundbefehle — Stationsaufgaben erst, wenn der Treiber sie meldet.
        return is_array($liste) && $liste !== [] ? array_map('intval', $liste)
            : array_keys(array_intersect(RoboHubModell::BEFEHLSNAMEN, RoboHubModell::BEFEHLE_GRUND));
    }

    /** Übernimmt den Befehlsumfang des Treibers und passt die Befehl-Variable an, wenn er sich ändert. */
    private function befehleUebernehmen(array $namen): void
    {
        $werte = [];
        foreach (RoboHubModell::BEFEHLSNAMEN as $wert => $name) {
            if (in_array($name, $namen, true)) {
                $werte[] = $wert;
            }
        }
        if ($werte === [] || $werte === $this->bekannteBefehle()) {
            return;
        }
        $this->WriteAttributeString('Befehle', (string)json_encode($werte));
        $this->MaintainVariable('Befehl', RoboHubText::t('Command'), VARIABLETYPE_INTEGER, $this->presEnum($this->befehlsOptionen($this->klasse())), 5, true);
        $this->EnableAction('Befehl');
    }

    private function befehlsName(int $wert): string
    {
        if (!isset(RoboHubModell::BEFEHLSNAMEN[$wert])) {
            throw new Exception(RoboHubText::t('Unknown command: %s', $wert));
        }
        return RoboHubModell::BEFEHLSNAMEN[$wert];
    }

    /** Wertanzeige mit Beschriftung je Wert (Optionen-Schlüssel laut Symcon-Doku: ColorActive/ColorValue statt Color). */
    /**
     * Wertanzeige mit festem Text je Ganzzahl. Laut Symcon-Doku kennt die Wertanzeige OPTIONS nur bei
     * Boolean/String; Ganz-/Kommazahlen bekommen Intervalle mit „Konstante" (live geprüft 26.10.2026:
     * mit OPTIONS zeigte „Zustand" nur die Zahl, mit Intervallen den Text — Forum baraka).
     */
    private function presAnzeige(array $map): array
    {
        $intervalle = [];
        foreach ($map as $wert => $caption) {
            $intervalle[] = ['IntervalMinValue' => (int)$wert, 'IntervalMaxValue' => (int)$wert, 'ConstantActive' => true, 'ConstantValue' => (string)RoboHubText::wert((string)$caption),
                'ConversionFactor' => 1, 'PrefixActive' => false, 'SuffixActive' => false, 'DigitsActive' => false,
                'IconActive' => false, 'IconValue' => '', 'ColorActive' => false, 'ColorValue' => -1];
        }
        return ['PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION, 'INTERVALS_ACTIVE' => true, 'INTERVALS' => json_encode($intervalle)];
    }

    private function presEnum(array $map): array
    {
        $options = [];
        foreach ($map as $wert => $caption) {
            // Schlüssel laut Symcon-Doku (Darstellung Aufzählung): Value, Caption, IconActive, IconValue, Color.
            // Neuere Versionen brechen bei anderen ab („unknown sub-parameters", Forum 13.10.2026).
            $options[] = ['Value' => (int)$wert, 'Caption' => (string)RoboHubText::wert((string)$caption), 'IconActive' => false, 'IconValue' => '', 'Color' => -1];
        }
        return ['PRESENTATION' => VARIABLE_PRESENTATION_ENUMERATION, 'OPTIONS' => json_encode($options)];
    }

    // Meldeziele (SUITE.md Stolperstein 22: WebFront und Kachel-Visualisierung haben verschiedene Funktionen; Muster aus FrigateHub).
    private const WEBFRONT_GUID = '{3565B1F2-8F7B-4311-A4B6-1BF1D868F39E}';
    private const KACHEL_GUID   = '{B5B875BB-9B76-45FD-4E67-2607E45B3AC4}';
    private const SMTP_GUID     = '{375EAF21-35EF-4BC4-83B3-C780FD8BD88A}';
    private const MELDE_TOENE   = ['alarm', 'bell', 'boom', 'buzzer', 'connected', 'dark', 'digital', 'drums', 'duck', 'full',
        'happy', 'horn', 'inception', 'kazoo', 'roll', 'siren', 'space', 'trickling', 'turn'];

    private const EUREKA_EINSTELLUNGEN = ['Reinigungsmodus', 'Saugstufe', 'Wassermenge', 'Durchgaenge', 'Teppichmodus'];

    private function eurekaEinstellungSetzen(string $feld, $wert): string
    {
        $text = $this->befehlText('setze', ['feld' => $feld, 'wert' => $wert]);
        if (strpos($text, '⛔') !== 0) {
            $this->SetValue($feld, (int)$wert);
        }
        return $text;
    }

    private function einstellungsName(string $ident): string
    {
        $name = RoboHubModell::FELDER[$ident][0];
        if ($this->istEurekaE20()) {
            $name = match ($ident) {
                'Durchgaenge' => 'Cleaning passes (rooms)',
                'Teppichmodus' => 'Carpet boost (last sent)',
                default => $name,
            };
        }
        return RoboHubText::wert($name);
    }

    /** Einstellungen, die die Kachel zeigt (Reihenfolge = Anzeige); schaltbar nur mit Auswahlliste + Aktion. */
    private const KACHEL_EINSTELLUNGEN = ['Reinigungsmodus', 'Saugstufe', 'Wassermenge', 'Reinigungsroute', 'Durchgaenge', 'Kantenreinigung', 'BehaelterVoll',
        'Schnitthoehe', 'Scheinwerfer', 'Maehzeiten', 'Regenverzoegerung', 'Zeitzuschlag',
        'AbsaugIntervall', 'AbsaugDauer', 'MoppTrocknenAuto', 'Trockendauer', 'Waschtemperatur'];

    /** Messwerte und Statistik für den aufklappbaren Kachel-Abschnitt „Details" (Forum hbraun 144636/121). */
    private const KACHEL_DETAILS = ['AkkuTemperatur', 'AkkuSpannung', 'Ladezyklen', 'WlanSignal', 'GesamtFlaeche', 'GesamtDauer',
        'GesamtAnzahl', 'GesamtStrecke', 'Messerlaufzeit', 'Firmware'];

    /** Beim Mäher heißen die Gesamtwerte nach dem Mähen (Variablennamen bleiben, wie sie sind). */
    private const MAEHER_NAMEN = ['GesamtFlaeche' => 'Mowed area total', 'GesamtDauer' => 'Mowing time total', 'GesamtAnzahl' => 'Mowing runs total'];

    private function kachelDetails(string $klasse): array
    {
        $aus = [];
        foreach (self::KACHEL_DETAILS as $ident) {
            $w = $this->wert($ident);
            if ($w === null || $w === '') {
                continue;
            }
            [$name, $typ, $suffix, $stellen] = RoboHubModell::FELDER[$ident];
            if ($klasse === RoboHubModell::KLASSE_MAEHER && isset(self::MAEHER_NAMEN[$ident])) {
                $name = self::MAEHER_NAMEN[$ident];
            }
            $aus[] = ['name' => RoboHubText::wert($name), 'wert' => is_string($w) ? $w : (float)$w, 'suffix' => trim($suffix), 'stellen' => (int)$stellen];
        }
        return $aus;
    }

    private function hatAktion(string $ident): bool
    {
        $id = @IPS_GetObjectIDByIdent($ident, $this->InstanceID);
        return $id !== false && (int)(IPS_GetVariable($id)['VariableAction'] ?? 0) > 0;
    }

    /** Frühere Standardnamen (de/en), die RoboHub durch den heutigen ersetzt — selbst vergebene Namen bleiben. */
    private const ALTE_NAMEN = ['Waschwanne' => ['Waschwanne (Sieb der Station)', 'Wash tray (dock strainer)']];

    private function alterStandardname(string $ident, string $name): void
    {
        if (!isset(self::ALTE_NAMEN[$ident])) {
            return;
        }
        $vid = @IPS_GetObjectIDByIdent($ident, $this->InstanceID);
        if ($vid !== false && in_array(IPS_GetName($vid), self::ALTE_NAMEN[$ident], true)) {
            IPS_SetName($vid, $name);
        }
    }

    private function hatVariable(string $ident): bool
    {
        return @IPS_GetObjectIDByIdent($ident, $this->InstanceID) !== false;
    }

    private function protokolliere(string $text, int $stufe = KL_MESSAGE): void
    {
        $this->LogMessage($text, $stufe);
    }

    /** Ab hier gilt ein dauerhaft schweigender Roboter als Störung (eine Warnung, keine je Abruf). */
    private const OFFLINE_WARNUNG_S = 86400;

    private function offlineMerken(): void
    {
        $seit = $this->ReadAttributeInteger('OfflineSeit');
        if ($seit === 0) {
            $this->WriteAttributeInteger('OfflineSeit', time());
            return;
        }
        if (!$this->ReadAttributeBoolean('OfflineGemeldet') && time() - $seit >= self::OFFLINE_WARNUNG_S) {
            $this->WriteAttributeBoolean('OfflineGemeldet', true);
            $this->protokolliere(RoboHubText::t('The robot has not responded since %s — switched on and in Wi-Fi?', date('d.m.Y H:i', $seit)), KL_WARNING);
        }
    }

    private function wiederErreichbar(): void
    {
        if ($this->ReadAttributeInteger('OfflineSeit') === 0) {
            return;
        }
        if ($this->ReadAttributeBoolean('OfflineGemeldet')) {
            $this->protokolliere(RoboHubText::t('The robot responds again.'));
        }
        $this->WriteAttributeInteger('OfflineSeit', 0);
        $this->WriteAttributeBoolean('OfflineGemeldet', false);
    }

    private function eurekaErreichbarkeitsnachweis(int $jetzt): array
    {
        $nachweis = json_decode($this->GetBuffer('EurekaErreichbarkeit'), true);
        if ($this->ReadPropertyBoolean('Deaktiviert') || !is_bool($nachweis['online'] ?? null) ||
            ($nachweis['geraet'] ?? '') !== $this->ReadPropertyString('GeraetID') ||
            ($nachweis['konto'] ?? 0) !== (int)(IPS_GetInstance($this->InstanceID)['ConnectionID'] ?? 0) ||
            ($nachweis['zeit'] ?? 0) > $jetzt || ($nachweis['bis'] ?? 0) < $jetzt) {
            return [];
        }
        return $nachweis;
    }

    private function eurekaErreichbarkeitAktualisieren(array $daten = []): void
    {
        $jetzt = time();
        $nachweis = $this->eurekaErreichbarkeitsnachweis($jetzt);
        $online = $daten['online'] ?? null;
        $zeit = $daten['erreichbarkeit']['nachweiszeit'] ?? null;
        // Ein fehlendes connected erneuert keinen Nachweis. Bei Gleichstand hat Offline Vorrang.
        if (is_bool($online) && is_int($zeit) && $zeit > 0 && $zeit <= $jetzt &&
            $jetzt - $zeit <= RoboHubEurekaZustand::MAX_STATUSALTER_S &&
            ($zeit > ($nachweis['zeit'] ?? 0) || ($zeit === ($nachweis['zeit'] ?? 0) && !$online))) {
            $nachweis = [
                'online' => $online, 'zeit' => $zeit, 'bis' => $zeit + RoboHubEurekaZustand::MAX_STATUSALTER_S,
                'geraet' => $this->ReadPropertyString('GeraetID'),
                'konto' => (int)(IPS_GetInstance($this->InstanceID)['ConnectionID'] ?? 0),
            ];
            $this->SetBuffer('EurekaErreichbarkeit', (string)json_encode($nachweis));
        }
        // Die gemeinsame boolesche Variable zeigt an, ob ein aktueller Online-Nachweis vorliegt.
        $bestaetigt = ($nachweis['online'] ?? null) === true;
        $this->SetValue('Erreichbar', $bestaetigt);
        if ($bestaetigt) {
            $this->wiederErreichbar();
        }
        $this->SetTimerInterval('EurekaErreichbarkeit', $nachweis === [] ? 0 : ($nachweis['bis'] - $jetzt + 1) * 1000);
    }

    // -----------------------------------------------------------------
    // Kachel (Kachel-Visualisierung) und eigenständige Seite (IPSView)
    // -----------------------------------------------------------------

    private const WEBHOOK_GUID = '{015A6EB8-D6E5-4B93-B496-0D3F77AE9FE1}';

    // Verbrauchsteile für die Kachel: [Prozent-Ident, Stunden-Ident, Name].
    private const TEILE = [
        ['Hauptbuerste', 'HauptbuersteRest', 'Main brush'],
        ['Seitenbuerste', 'SeitenbuersteRest', 'Side brush'],
        ['Filter', 'FilterRest', 'Filter'],
        ['Mopp', 'MoppRest', 'Mop/roller'],
        ['Sensoren', 'SensorenRest', 'Sensors'],
        ['Abwasserfilter', 'AbwasserfilterRest', 'Waste water outlet filter'],
        ['Schmutzwasserbehaelter', 'SchmutzwasserbehaelterRest', 'Dirty water tank'],
        ['Messer', 'MesserRest', 'Cutting blades'],
        ['Reinigungsbuerste', 'ReinigungsbuersteRest', 'Cleaning brush'],
        ['Wartung', 'WartungRest', 'Robot maintenance'],
        // Neue Teile nur hinten anfügen: die Position ist der Wert der Variable „Verbrauchsteil zurücksetzen".
        ['Waschwanne', 'WaschwanneRest', 'Wash tray'],
    ];

    private function hookPfad(): string
    {
        return '/hook/robohub' . $this->InstanceID;
    }

    public function GetVisualizationTile()
    {
        return file_get_contents(__DIR__ . '/module.html')
            . '<script>handleMessage(' . $this->kachelDaten(false, '') . ');</script>';
    }

    private function kachelAktualisieren(string $rueckmeldung = ''): void
    {
        // Ohne Texte: die Kachel hat sie aus GetVisualizationTile und behält sie (module.html handleMessage).
        $this->UpdateVisualizationValue($this->kachelDaten(false, '', $rueckmeldung, false));
    }

    /**
     * Eigenständige Seite für IPSView (WebView-Element) oder jeden Browser:
     *   /hook/robohub<ID>            Anzeige, aktualisiert sich alle 15 s
     *   /hook/robohub<ID>?key=…      dazu Bedienung, falls im Formular erlaubt
     *   ?json=1                      nur Daten;  ?cmd=Befehl|Raum|Raeume&wert=…&key=…  Befehl
     * Die Seite ist ohne Symcon-Anmeldung erreichbar, deshalb Befehle nur mit
     * dem geheimen Schlüssel UND eingeschalteter Freigabe.
     */
    public function ProcessHookData()
    {
        $key = (string)($_GET['key'] ?? '');
        $darf = $this->ReadPropertyBoolean('WebBedienung') && $key !== '' && hash_equals($this->ReadAttributeString('WebSchluessel'), $key);

        if (isset($_GET['cmd'])) {
            $this->kopf('application/json');
            if (!$darf) {
                echo json_encode(['ok' => false, 'text' => RoboHubText::t('🔒 Control via this page is not enabled.')]);
                return;
            }
            $cmd = (string)$_GET['cmd'];
            $wert = (string)($_GET['wert'] ?? '');
            if (!in_array($cmd, ['Befehl', 'Raum', 'Raeume', 'Zuruecksetzen', 'Zeitplan', 'Einstellung', 'Programm'], true) &&
                !($cmd === 'RaeumeLaden' && $this->istEurekaE20())) {
                echo json_encode(['ok' => false, 'text' => RoboHubText::t('⛔ Unknown command.')]);
                return;
            }
            try {
                if ($cmd === 'Befehl') {
                    $text = $this->befehlText($this->befehlsName((int)$wert), []);
                } elseif ($cmd === 'RaeumeLaden') {
                    $text = $this->RaeumeLaden();
                } elseif ($cmd === 'Programm') {
                    // ProgrammStarten nimmt nur IDs aus der gemerkten Liste.
                    $text = ctype_digit($wert) ? $this->ProgrammStarten((int)$wert) : RoboHubText::t('⛔ Unknown command.');
                } elseif ($cmd === 'Zuruecksetzen') {
                    $text = $this->VerbrauchsteilZuruecksetzen($wert);
                } elseif ($cmd === 'Zeitplan') {
                    [$tid, $an] = array_pad(explode(':', $wert, 2), 2, '0');
                    $text = $this->ZeitplanSchalten((int)$tid, $an === '1');
                } elseif ($cmd === 'Einstellung') {
                    // Nur Einstellungen, die die Kachel als Auswahlfeld zeigt („Ident:Wert").
                    [$feld, $neu] = array_pad(explode(':', $wert, 2), 2, '');
                    $erlaubt = array_column((array)(json_decode($this->kachelDaten(false, ''), true)['einstellungen'] ?? []), 'id');
                    if (!in_array($feld, $erlaubt, true) || !is_numeric($neu)) {
                        $text = RoboHubText::t('⛔ Unknown command.');
                    } elseif ($this->istEurekaE20()) {
                        $text = $this->eurekaEinstellungSetzen($feld,
                            preg_match('/\A-?[0-9]+\z/', $neu) ? (int)$neu : null);
                    } else {
                        $this->RequestAction($feld, (int)$neu);
                        $name = RoboHubText::wert(RoboHubModell::FELDER[$feld][0]);
                        $text = (int)$this->wert($feld) === (int)$neu ? RoboHubText::t('✅ %s set.', $name) : RoboHubText::t('⛔ %s was not changed.', $name);
                    }
                } else {
                    $start = self::raumStart($wert);
                    if ($this->istEurekaE20()) { $start['raumauswahl'] ??= ''; }
                    $text = $start['raeume'] === [] ? RoboHubText::t('⛔ No room ID given.') : $this->befehlText('raum', $start, 'WebHook');
                }
            } catch (Throwable $e) {
                $text = '⛔ ' . $e->getMessage();
            }
            $antwort = ['ok' => strpos($text, '⛔') !== 0, 'text' => $text];
            if ($cmd === 'RaeumeLaden') {
                $antwort['daten'] = json_decode($this->kachelDaten(true, $key, $text, false), true);
            } else {
                $this->kachelAktualisieren($text);
            }
            echo json_encode($antwort, JSON_UNESCAPED_UNICODE);
            return;
        }
        if (isset($_GET['foto'])) {
            $this->kopf('application/json');
            $id = (string)$_GET['foto'];
            echo json_encode(['foto' => ['id' => $id, 'bild' => $darf ? $this->hindernisFotoVoll($id) : null]]);
            return;
        }
        if (isset($_GET['json'])) {
            $this->kopf('application/json');
            echo $this->kachelDaten(true, $darf ? $key : '');
            return;
        }
        $this->kopf('text/html');
        $json = $this->kachelDaten(true, $darf ? $key : '');
        $abruf = json_encode($this->hookPfad() . '?json=1' . ($darf ? '&key=' . rawurlencode($key) : ''));
        echo file_get_contents(__DIR__ . '/module.html')
            . '<script>handleMessage(' . $json . ');setInterval(function(){fetch(' . $abruf . ')'
            . '.then(function(r){return r.text();}).then(function(t){handleMessage(t);}).catch(function(){});},15000);</script>';
    }

    private function kopf(string $typ): void
    {
        if (!headers_sent()) {
            header('Content-Type: ' . $typ . '; charset=utf-8');
        }
    }

    /** Abschnitte der Kachel, die sich im Formular ausblenden lassen: Eigenschaft => Schlüssel in der Kachel. */
    private const KACHEL_ABSCHNITTE = [
        'KachelRaeume' => 'raeume', 'KachelStation' => 'station', 'KachelProgramme' => 'programme', 'KachelZeitplaene' => 'zeitplaene',
        'KachelUebersicht' => 'uebersicht', 'KachelTeile' => 'teile', 'KachelDetails' => 'details', 'KachelHindernisse' => 'hindernisse',
    ];

    /** Texte der Kachel (module.html schlägt sie per T() nach; Deutsch aus locale.json). */
    private const KACHEL_TEXTE = ['language code: en', 'charging', 'full', 'Currently not reachable', 'Display only — control not enabled for this page', 'Map', 'Station', 'Live · %s', 'Mow zone', 'Clean room', 'Mode as set', 'Suction level as set', 'Mowing %s', 'Cleaning %s', 'Mow %s', 'Clean %s', 'Schedules', 'Schedule off', 'Schedule on', 'on', 'off', 'Overview', 'Consumables', 'Reset %s', 'Yes, reset', 'No', 'Reset after replacing/cleaning', '%s more OK', 'All %s OK', 'less', 'As of %s', '%s sent …', 'sent', 'rejected', 'No connection to Symcon', 'Start', 'Pause', 'Locate', 'Room names in the map', 'Hide names', 'Show names', 'Enlarge map', 'Shrink map', 'Close', 'Settings', 'Details', 'Routines', 'Routine %s', 'Empty dustbin', 'Wash mop', 'Dry mop', 'Stop station task',
        'Survey: what should the tile look like?', 'Larger change planned — please take part', 'Hide', 'Survey', '%s washes', 'Camera', 'Recently detected', 'Loading photo …', 'Photo not available in full size', 'Reachability unknown', 'Reload rooms', 'Select up to %s rooms per cleaning job.'];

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

    /** „Lädt" mit vollem Akku gilt als „In der Station" (voll). */
    private static function zustandBeiVollemAkku(int $zustand, ?int $akku): int
    {
        return $zustand === RoboHubModell::ZUSTAND_LAEDT && $akku !== null && $akku >= 100 ? RoboHubModell::ZUSTAND_GELADEN : $zustand;
    }

    /**
     * Merkt, seit wann der Zustand gilt („seit 11:37 Uhr" in der Kachel). Kehrt der Roboter binnen ZUSTAND_KURZ_S zum
     * vorigen Zustand zurück, bleibt dessen Zeit stehen (Forum lugge 144636/222: Saros 20 meldet jede Nacht um 03:26 für
     * 3 s „Bereit" und dann wieder „Lädt" — die Kachel zeigte danach „Lädt seit 03:26 Uhr"). Das Archiv bleibt unverändert.
     */
    private function zustandSeitMerken(int $neu): void
    {
        $zid = @IPS_GetObjectIDByIdent('Zustand', $this->InstanceID);
        if ($zid === false) {
            return;
        }
        $alt = (int)GetValue($zid);
        if ($alt === $neu) {
            return;
        }
        $jetzt = time();
        $m = json_decode($this->ReadAttributeString('ZustandSeit'), true);
        $m = is_array($m) ? $m : [];
        $altSeit = (int)($m['seit'] ?? 0) ?: (int)IPS_GetVariable($zid)['VariableChanged'];
        $seit = (isset($m['vorher']) && (int)$m['vorher'] === $neu && $jetzt - (int)($m['wechsel'] ?? 0) <= self::ZUSTAND_KURZ_S && (int)($m['vorherSeit'] ?? 0) > 0)
            ? (int)$m['vorherSeit'] : $jetzt;
        $this->WriteAttributeString('ZustandSeit', (string)json_encode(['seit' => $seit, 'vorher' => $alt, 'vorherSeit' => $altSeit, 'wechsel' => $jetzt]));
    }

    /** Seit wann der aktuelle Zustand gilt (0 = unbekannt). */
    private function zustandSeit(int $zid): int
    {
        $m = json_decode($this->ReadAttributeString('ZustandSeit'), true);
        $geaendert = (int)IPS_GetVariable($zid)['VariableChanged'];
        $seit = is_array($m) ? (int)($m['seit'] ?? 0) : 0;
        // Gemerkte Zeit nur, wenn sie zum letzten Wechsel der Variable passt (sonst z. B. von Hand gesetzt).
        return ($seit > 0 && abs((int)($m['wechsel'] ?? 0) - $geaendert) <= 5) ? $seit : $geaendert;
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
        $eureka = $this->istEurekaE20();
        $raumHinweis = $eureka ? $this->eurekaRaumHinweis() : '';
        $felder = $eureka ? self::EUREKA_EINSTELLUNGEN : self::KACHEL_EINSTELLUNGEN;
        foreach ($einst ? $felder : [] as $ident) {
            if ($ident === 'Durchgaenge' && $raumHinweis !== '') {
                continue;
            }
            $t = $this->auswahlText($ident);
            if ($t === null) {
                continue;
            }
            $name = $this->einstellungsName($ident);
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

        $raumauswahl = $this->istEurekaE20()
            ? RoboHubEurekaRaeume::auswahlbindung($this->eurekaPartitionsdaten())
            : null;
        $raeume = [];
        $einst = $this->raumEinstellungenZeilen();
        foreach (($raumHinweis === '' ? $this->raumNamen() : []) as $id => $name) {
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
            'erreichbar'  => $this->istEurekaE20() ? ($this->eurekaErreichbarkeitsnachweis(time())['online'] ?? null)
                : $this->wert('Erreichbar') !== false,
            'fehler'      => self::istFehler($fehler) ? $fehler : '',
            'hinweise'    => $hinweise,
            'info'        => $info,
            'einstellungen' => $einstellungen,
            'details'     => $this->kachelDetails($klasse),
            'raeume'      => $raeume,
            'raumauswahl' => $raumauswahl,
            'raumHinweis' => $raumHinweis,
            'raumLadefehler' => $eureka && $this->eurekaRaumquelleVerfuegbar() ? $this->GetBuffer('EurekaRaumLadefehler') : '',
            'raeumeNeuLaden' => $eureka && $this->eurekaRaumquelleVerfuegbar(),
            'raumLimit'   => $eureka ? RoboHubEurekaProtokoll::MAX_RAEUME_PRO_AUFTRAG : null,
            'eureka'     => $eureka,
            'programme'   => $this->kachelProgramme(),
            'karte'       => $this->kachelKarte(),
            // Auswahl für „Raum reinigen mit Wahl" aus den Treiber-Optionen (herstellerneutral).
            'startWahl'   => $this->startWahl(),
            'zeitplaene'  => array_map(function (array $t): array {
                // Mäh-Pläne nur aus der Tabellenform schaltbar (dort ist der Schaltweg belegt).
                return ['id' => (int)$t['id'], 'an' => (bool)$t['an'], 'text' => $this->zeitplanText($t), 'schaltbar' => $this->zeitplanSchaltbar($t)];
            }, json_decode((string)$this->ReadAttributeString('Zeitplaene'), true) ?: []),
            'teile'       => $teile,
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

    /**
     * Beim Löschen den eigenen WebHook-Eintrag wieder austragen (Verbundhinweis EMS/MeterHub, Forum dallard).
     * Destroy läuft auch beim Entladen des Moduls — dann existiert die Instanz noch und nichts wird angefasst.
     */
    public function Destroy()
    {
        if (!IPS_InstanceExists($this->InstanceID)) {
            $this->hookAustragen();
        }
        parent::Destroy();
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

    /** ROBO_NeuerWebSchluessel($id): string — macht alte Bedien-Adressen ungültig. */
    public function NeuerWebSchluessel(): string
    {
        $this->WriteAttributeString('WebSchluessel', bin2hex(random_bytes(12)));
        $this->UpdateFormField('WebAdresseBedienung', 'caption', $this->webAdresseZeile());
        return RoboHubText::t('🔑 New key created. The previous control address stops working immediately — enter the new address in IPSView.');
    }

    private function webAdresseZeile(): string
    {
        return RoboHubText::t('🔑 With control: %s?key=%s', $this->hookPfad(), $this->ReadAttributeString('WebSchluessel'));
    }

    private function kachelPanel(): array
    {
        return [
            'type' => 'ExpansionPanel', 'expanded' => false,
            'caption' => '📱  Tile and IPSView',
            'items' => [
                ['type' => 'Label', 'caption' => 'Tile visualization: this instance is a tile itself — just place it on the dashboard. Control always works there (visualization sign-in).'],
                ['type' => 'Select', 'name' => 'Farbschema', 'caption' => 'Tile colours', 'options' => [
                    ['caption' => 'Automatic (detect background, otherwise device setting)', 'value' => 0],
                    ['caption' => 'Light', 'value' => 1],
                    ['caption' => 'Dark', 'value' => 2],
                ]],
                ['type' => 'Label', 'caption' => 'Symcon does not tell a tile whether the visualization is set to light or dark. If the text is hard to read, set "Light" or "Dark" here.'],
                ['type' => 'ValidationTextBox', 'name' => 'EigenesBild', 'caption' => 'Own product image (address of an image, optional)', 'width' => '600px'],
                ['type' => 'Label', 'caption' => 'Replaces the vendor\'s product image in the tile and on the IPSView page, e.g. when the vendor provides none for your model. Enter an image address starting with https:// — the image is loaded from there by the displaying device.'],
                ['type' => 'ValidationTextBox', 'name' => 'KameraAdresse', 'caption' => 'Camera image (address, optional)', 'width' => '600px'],
                ['type' => 'Select', 'name' => 'KameraArt', 'caption' => 'Kind of address', 'options' => [
                    ['caption' => 'Image or MJPEG stream (e.g. go2rtc …/api/stream.mjpeg?src=…)', 'value' => 0],
                    ['caption' => 'Web page with player (e.g. go2rtc …/stream.html?src=…)', 'value' => 1],
                ]],
                ['type' => 'NumberSpinner', 'name' => 'KameraTakt', 'caption' => 'Reload image every', 'suffix' => 's', 'minimum' => 0, 'maximum' => 3600],
                ['type' => 'Label', 'caption' => 'Shows a camera image in the complete view of the tile. RoboHub does not fetch the robot\'s video itself: newer Dreame/MOVA robots send it via Tencent, which needs Tencent\'s own software. A separate tool can provide it (e.g. ha-mova-video or dreame-vacuum-unlocked, passed through go2rtc). Enter the address the displaying device can reach. 0 s = load once or as a stream. In the Symcon app or with remote access via https, an http address is usually blocked by the browser. On the standalone page the camera only appears with enabled control and key.'],
                ['type' => 'CheckBox', 'name' => 'BildMedium', 'caption' => 'Also provide the product image as a media object'],
                ['type' => 'Label', 'name' => 'BildMediumHint', 'caption' => 'Creates the media object "Product image" below this robot (the own image if entered, otherwise the vendor\'s), e.g. for an image element in IPSView. Symcon downloads it once and again only when the address changes; switching off removes it again.'],
                ['type' => 'Label', 'name' => 'BildMediumStand', 'caption' => $this->produktBildStandText(), 'visible' => $this->ReadPropertyBoolean('BildMedium')],
                ['type' => 'Select', 'name' => 'Symbole', 'caption' => 'Icons in the tile', 'options' => [
                    ['caption' => 'Symcon icons (like the rest of the visualization)', 'value' => 0],
                    ['caption' => 'Emojis (colourful characters of the device)', 'value' => 1],
                ]],
                ['type' => 'Label', 'caption' => 'Symcon icons come from the Symcon server and look the same on every device. Emojis need an emoji font on the displaying device (missing e.g. on a Raspberry Pi). If the Symcon icons cannot be loaded, the tile shows emojis by itself.'],
                ['type' => 'Select', 'name' => 'KachelAnsicht', 'caption' => 'Tile view', 'options' => [
                    ['caption' => 'Automatic: short view when the tile is small', 'value' => 0],
                    ['caption' => 'Always complete', 'value' => 1],
                    ['caption' => 'Always short (symbol, state, battery)', 'value' => 2],
                ]],
                ['type' => 'Label', 'caption' => 'The short view shows the symbol, state, battery and errors — plus what you switch on below. For a small tile on the main page. For the complete view, use a larger tile, e.g. on a page of its own; maximizing (the two arrows at the top right) shows Symcon\'s list of the instance\'s variables instead.'],
                ['type' => 'CheckBox', 'name' => 'KurzBefehle', 'caption' => 'Short view: show the commands (Start/Pause, Station, Locate)'],
                ['type' => 'CheckBox', 'name' => 'KurzBild', 'caption' => 'Short view: product image instead of the state symbol'],
                ['type' => 'CheckBox', 'name' => 'KurzRaeume', 'caption' => 'Short view: rooms or mowing zones as buttons (with mode, suction level and start)'],
                ['type' => 'Select', 'name' => 'RaumReihenfolge', 'caption' => 'Order of the room buttons', 'options' => [
                    ['caption' => 'As delivered by the robot', 'value' => 0],
                    ['caption' => 'Cleaning order from the app (where known)', 'value' => 1],
                    ['caption' => 'Alphabetical', 'value' => 2],
                ]],
                ['type' => 'SelectColor', 'name' => 'KachelFarbe', 'caption' => 'Colour of selected buttons and Start (empty = standard blue)', 'allowTransparent' => true],
                ['type' => 'Label', 'caption' => 'Show in the complete view:'],
                ['type' => 'CheckBox', 'name' => 'KarteZeigen', 'caption' => 'Show map image (rooms or mowing zones to tap)'],
                ['type' => 'CheckBox', 'name' => 'KachelRaeume', 'caption' => 'Rooms or mowing zones as buttons'],
                ['type' => 'CheckBox', 'name' => 'KachelStation', 'caption' => 'Station tasks (empty dustbin, wash mop …)'],
                ['type' => 'CheckBox', 'name' => 'KachelProgramme', 'caption' => 'Routines from the app'],
                ['type' => 'CheckBox', 'name' => 'KachelZeitplaene', 'caption' => 'Schedules'],
                ['type' => 'CheckBox', 'name' => 'EinstellungenZeigen', 'caption' => 'Show the robot\'s settings in the tile (suction level, rain delay, do not disturb …) — selectable there; the instance\'s variables always stay'],
                ['type' => 'CheckBox', 'name' => 'KachelUebersicht', 'caption' => 'Overview (volume, rain, area so far …)'],
                ['type' => 'CheckBox', 'name' => 'KachelTeile', 'caption' => 'Consumables'],
                ['type' => 'CheckBox', 'name' => 'KachelDetails', 'caption' => 'Details (measured values and statistics)'],
                ['type' => 'CheckBox', 'name' => 'KachelHindernisse', 'caption' => 'Recently detected obstacles with photo (Dreame/MOVA)'],
                ['type' => 'CheckBox', 'name' => 'TeileOffen', 'caption' => 'Always show all consumables (not only those due soon)'],
                ['type' => 'CheckBox', 'name' => 'DetailsOffen', 'caption' => 'Always show the details expanded'],
                ['type' => 'Label', 'caption' => 'Errors and warnings (e.g. water tank) are always shown. Hidden sections only leave the tile — variables and functions stay.'],
                ['type' => 'CheckBox', 'name' => 'KarteNamen', 'caption' => 'Show room names in the map image (default — can also be switched per device in the tile)'],
                ['type' => 'Select', 'name' => 'KarteDrehung', 'caption' => 'Rotate map', 'options' => [
                    ['caption' => 'Not rotated', 'value' => 0],
                    ['caption' => '90° clockwise', 'value' => 90],
                    ['caption' => '180°', 'value' => 180],
                    ['caption' => '90° counter-clockwise', 'value' => 270],
                ]],
                ['type' => 'Label', 'name' => 'KarteDrehungHint', 'caption' => 'Only changes the display: tile, media object "Map", "Position X/Y" and the area for cleaning follow the rotated map. Rooms and the map in the robot stay unchanged.'],
                ['type' => 'CheckBox', 'name' => 'KarteTeppich', 'caption' => 'Show carpets in the map'],
                ['type' => 'Label', 'name' => 'KarteTeppichHint', 'caption' => 'Carpets marked in the app appear as a checkered pattern in the tile and in the map image. So far only Roborock provides them.'],
                ['type' => 'CheckBox', 'name' => 'LiveKarte', 'caption' => 'Live map while working (driven path and robot position; vacuums every 30 s, mowers every 60 s)'],
                ['type' => 'CheckBox', 'name' => 'KarteMedium', 'caption' => 'Also provide the map as an image (media object)'],
                ['type' => 'Label', 'name' => 'KarteMediumHint', 'caption' => 'Creates the media object "Map" below this robot: rooms, dock, driven path, robot and – if switched on above – room names, transparent outside the map. Fixed scale of 80 pixels per metre, so several maps (e.g. floors) match in IPSView at original size. Updated at most every 3 seconds; switching off removes it again.'],
                ['type' => 'CheckBox', 'name' => 'HindernisMedium', 'caption' => 'Also provide the newest obstacle photo as a media object'],
                ['type' => 'Label', 'name' => 'HindernisMediumHint', 'caption' => 'Dreame/MOVA with obstacle photos switched on in the app: while working, the robot photographs obstacles (sock, cable, shoes …). RoboHub fetches the photos of the three newest with the live map (option above) and shows them under "Recently detected" in the tile; with this option the newest one additionally as the media object "Obstacle photo" below this robot. Switching off removes it again.'],
                ['type' => 'CheckBox', 'name' => 'PositionVariablen', 'caption' => 'Provide the robot position as variables'],
                ['type' => 'Label', 'name' => 'PositionVariablenHint', 'caption' => 'Creates "Position X" and "Position Y" in metres from the top left corner of the map image (the same corner as in the media object "Map"; × 80 = its pixel) and "Heading" (0° = right, counter-clockwise). While working they follow the robot — e.g. to move an icon across your own floor plan in IPSView.'],
                ['type' => 'Label', 'caption' => RoboHubText::t('IPSView or browser: create a WebView element in IPSView and enter http://<Symcon-IP>:3777%s as the address. The page refreshes itself every 15 seconds.', $this->hookPfad())],
                ['type' => 'Label', 'caption' => RoboHubText::t('👁 Display only: %s', $this->hookPfad())],
                ['type' => 'CheckBox', 'name' => 'WebBedienung', 'caption' => 'Allow control via the standalone page (only with key in the address)'],
                ['type' => 'Label', 'name' => 'WebAdresseBedienung', 'caption' => $this->webAdresseZeile()],
                ['type' => 'Button', 'caption' => '🔑 Create new key', 'onClick' => 'echo ROBO_NeuerWebSchluessel($id);'],
                ['type' => 'Label', 'caption' => '⚠️ The standalone page can be reached without Symcon sign-in. Anyone who knows the address with key can start the robot — do not share the address. Alternatively bind the variables "Command" and "Clean room" directly as switches in IPSView; then the IPSView sign-in applies.'],
            ],
        ];
    }

    // -----------------------------------------------------------------
    // Formular
    // -----------------------------------------------------------------

    protected function robohubModulePrefix(): string
    {
        return 'ROBO';
    }

    protected function robohubPurposeLines(): array
    {
        return [
            'This instance represents exactly one robot (robot vacuum/mop or lawn mower). It shows state, battery, cleaning or mowing progress and the wear of the consumables, and accepts commands.',
            'The benefit: the robot can be automated like any other device in Symcon — e.g. start as soon as everyone has left the house, or send it back to base when the doorbell rings.',
        ];
    }

    protected function robohubDocLines(): array
    {
        return [
            'This instance is normally created by the RoboHub configurator; it fills in device ID, model and device class itself.',
            'Control: variable "Command" (Start/resume, Pause, Stop, Return to base, Locate), "Clean room" or "Mow zone" as well as suction level, water level etc. — as soon as the vendor provides a selection list, they can be switched directly.',
            'Scripts: ROBO_Starten($id), ROBO_Anhalten($id), ROBO_Stoppen($id), ROBO_ZurStation($id), ROBO_Orten($id), ROBO_RaeumeReinigen($id, "3,5"), ROBO_ProgrammStarten($id, 123), ROBO_Aktualisieren($id). All return a plain text.',
            'A command at first only means "sent": whether the robot carries it out is shown by the variable "State" a few seconds later.',
            'Variables are only created when your model actually delivers the value. If something the vendor app shows is missing: click "📋 Show raw data" and send the excerpt as a GitHub issue.',
        ];
    }

    private function geraetPanel(): array
    {
        $abruf = $this->ReadAttributeInteger('LetzterAbruf');
        $fehler = $this->ReadAttributeString('LetzterFehler');
        if ($this->ReadPropertyString('GeraetID') === '') {
            $zeile = RoboHubText::t('ℹ️ Not assigned to a device yet — easiest to create via the RoboHub configurator.');
        } elseif ($fehler !== '') {
            $zeile = RoboHubText::t('⛔ Last update failed: %s', $fehler);
        } elseif ($abruf > 0) {
            $zeile = RoboHubText::t('✅ Last updated %s.', date('d.m.Y H:i:s', $abruf));
        } else {
            $zeile = RoboHubText::t('ℹ️ Not updated yet.');
        }
        $klasse = $this->klasse() === RoboHubModell::KLASSE_MAEHER ? RoboHubText::t('robotic lawn mower') : RoboHubText::t('robot vacuum/mop');
        $raeume = $this->raumNamen();
        $raumZeile = count($raeume) === 0
            ? RoboHubText::t('ℹ️ No rooms/zones known yet (they appear after the first update if the robot has a map).')
            : RoboHubText::t('🗺️ Rooms/zones (ID: name): %s', implode(', ', array_map(function ($id, $name) {
                return $id . ': ' . $name;
            }, array_keys($raeume), $raeume)));

        $eureka = $this->istEurekaE20();
        if ($eureka) {
            $hinweis = $this->eurekaRaumquelleVerfuegbar() ? $this->GetBuffer('EurekaRaumLadefehler') : '';
            $hinweis = $hinweis ?: $this->eurekaRaumHinweis();
            if ($hinweis !== '') {
                $raumZeile = $hinweis;
            }
        }
        $aktionen = [
            ['type' => 'Button', 'caption' => '🔄 Update now', 'onClick' => 'echo ROBO_Aktualisieren($id);'],
        ];
        if (!$eureka) {
            $aktionen[] = ['type' => 'Button', 'caption' => '📍 Locate', 'onClick' => 'echo ROBO_Orten($id);'];
        }
        if (!$eureka || $this->eurekaRaumquelleVerfuegbar()) {
            $aktionen[] = ['type' => 'Button', 'caption' => '🗺️ Reload rooms', 'onClick' => 'echo ROBO_RaeumeLaden($id);'];
        }
        $aktionen[] = ['type' => 'Button', 'caption' => '📋 Show raw data', 'onClick' => 'echo ROBO_Rohdaten($id);'];

        return [
            'type' => 'ExpansionPanel', 'expanded' => true,
            'caption' => '🤖  Device',
            'items' => [
                ['type' => 'CheckBox', 'name' => 'Deaktiviert', 'caption' => '🔌 Deactivate this robot (no polling, no commands; account and other robots keep running)'],
                ['type' => 'CheckBox', 'name' => 'EurekaGesamtkarte', 'visible' => $eureka,
                    'caption' => 'Eureka room control from the whole map (confirm room names manually)'],
                ['type' => 'Label', 'caption' => RoboHubText::t('🔗 %s%s%s (taken over from the configurator)', $klasse, ($this->ReadPropertyString('Modell') !== '' ? RoboHubText::t(', model %s', $this->ReadPropertyString('Modell')) : ''), ($this->ReadPropertyString('GeraetID') !== '' ? RoboHubText::t(', device ID %s', $this->ReadPropertyString('GeraetID')) : ''))],
                $this->kontoZeile(),
                ['type' => 'Label', 'name' => 'AbrufZeile', 'caption' => $zeile],
                ['type' => 'NumberSpinner', 'name' => 'Intervall', 'caption' => 'Poll every', 'suffix' => ' s', 'minimum' => 30, 'maximum' => 3600],
                ['type' => 'Label', 'caption' => RoboHubText::t('While the robot is working, RoboHub automatically polls every %s s — unless real-time messages arrive (account instance). Shorter intervals load the vendor cloud, which imposes a lockout period after too many requests.', self::TAKT_AKTIV_S)],
                ['type' => 'Label', 'caption' => $this->ReadAttributeInteger('LetzteEchtzeit') > 0 ? RoboHubText::t('⚡ Last real-time message %s.', date('d.m.Y H:i:s', $this->ReadAttributeInteger('LetzteEchtzeit'))) : 'ℹ️ No real-time message received yet.'],
                ['type' => 'Label', 'caption' => $raumZeile],
                ['type' => 'RowLayout', 'items' => $aktionen],
            ],
        ];
    }

    private function kontoZeile(): array
    {
        $kid = (int)(IPS_GetInstance($this->InstanceID)['ConnectionID'] ?? 0);
        if ($kid > 0) {
            return ['type' => 'Label', 'caption' => RoboHubText::t('🔗 Account: %s (#%s) — assigned automatically via the device ID', IPS_GetName($kid), $kid), 'color' => 0x2E8B3D];
        }
        return ['type' => 'Label', 'caption' => '⛔ No account connected — the device ID was not found in any signed-in RoboHub account instance.', 'color' => 0xFF0000];
    }

    private function raumPanel(): ?array
    {
        $re = json_decode((string)$this->ReadAttributeString('RaumEinstellungen'), true) ?: [];
        $liste = (array)($re['raeume'] ?? []);
        if ($liste === []) {
            return null;
        }
        $namen = $this->raumNamen();
        uksort($liste, function ($a, $b) use ($liste): int {
            return ((int)($liste[$a]['reihenfolge'] ?? 0) ?: 999) <=> ((int)($liste[$b]['reihenfolge'] ?? 0) ?: 999) ?: ((int)$a <=> (int)$b);
        });
        $items = [['type' => 'Label', 'caption' => 'Values per room stored in the robot (from the live map). The vendor app does not show them — its "custom" window only passes mode and suction power when starting. RoboHub can do the same: tile → choose rooms → mode/suction level/passes → start, or ROBO_RaeumeReinigenMit.']];
        foreach ($liste as $id => $e) {
            $id = (int)$id;
            $nr = (int)($e['reihenfolge'] ?? 0);
            $items[] = ['type' => 'Label', 'caption' => ($this->raumEinstellungenZeilen()[$id] ?? (($nr > 0 ? $nr . '. ' : '') . ($namen[(string)$id] ?? RoboHubText::t('Room %s', $id))))];
        }
        return ['type' => 'ExpansionPanel', 'expanded' => false, 'caption' => RoboHubText::t('🏠  Room settings in the robot (%s)', count($liste)), 'items' => $items];
    }

    private function zeitplanPanel(): ?array
    {
        $termine = json_decode((string)$this->ReadAttributeString('Zeitplaene'), true) ?: [];
        if ($termine === []) {
            return null;
        }
        $items = [['type' => 'Label', 'caption' => $this->klasse() === RoboHubModell::KLASSE_MAEHER
            ? 'Mowing plans from the vendor app. Creating and changing is only possible there; here they can be switched on and off while the mower is idle (base or ready). Switching one on may switch off another plan of the same map.'
            : 'Schedules from the vendor app. Creating and changing is only possible there, here they can be switched on and off.']];
        foreach ($termine as $t) {
            $items[] = ['type' => 'RowLayout', 'items' => [
                ['type' => 'Label', 'caption' => ($t['an'] ? '✅ ' : '⏸️ ') . $this->zeitplanText($t), 'width' => '520px'],
                ['type' => 'Button', 'caption' => $t['an'] ? 'Switch off' : 'Switch on', 'visible' => $this->zeitplanSchaltbar($t),
                    'onClick' => 'echo ROBO_ZeitplanSchalten($id, ' . (int)$t['id'] . ', ' . ($t['an'] ? 'false' : 'true') . ');'],
            ]];
        }
        return ['type' => 'ExpansionPanel', 'expanded' => false, 'caption' => RoboHubText::t('🗓️  Schedules (%s)', count($termine)), 'items' => $items];
    }

    /**
     * Variable „Verbrauchsteil zurücksetzen" (Option TeilVariable): Auswahl der Teile, die das Gerät
     * meldet; Wählen setzt den Zähler zurück wie der Knopf im Formular. Nur neu anlegen, wenn sich
     * die Auswahl ändert (Aufruf nach jedem Abruf).
     */
    private function teilVariable(): void
    {
        if (!$this->ReadPropertyBoolean('TeilVariable')) {
            if ($this->hatVariable('TeilZuruecksetzen')) {
                $this->MaintainVariable('TeilZuruecksetzen', '', VARIABLETYPE_INTEGER, '', 0, false);
            }
            $this->SetBuffer('TeilAuswahl', '');
            return;
        }
        $auswahl = [];
        foreach (self::TEILE as $i => [$pIdent, , $name]) {
            if ($this->wert($pIdent) !== null) {
                $auswahl[$i + 1] = $name;
            }
        }
        $merker = md5((string)json_encode([$auswahl, RoboHubText::wert('Main brush')]));
        if ($auswahl === [] || ($this->GetBuffer('TeilAuswahl') === $merker && $this->hatVariable('TeilZuruecksetzen'))) {
            return;
        }
        $this->MaintainVariable('TeilZuruecksetzen', RoboHubText::t('Reset consumable'), VARIABLETYPE_INTEGER, $this->presEnum($auswahl), 99, true);
        $this->EnableAction('TeilZuruecksetzen');
        $this->SetBuffer('TeilAuswahl', $merker);
    }

    private function verbrauchPanel(): ?array
    {
        $items = [['type' => 'Label', 'caption' => 'After replacing or cleaning a part, reset its counter here — as in the vendor app. Every reset is recorded in the Symcon log.']];
        foreach (self::TEILE as [$pIdent, $hIdent, $name]) {
            $name = RoboHubText::wert($name);
            $p = $this->wert($pIdent);
            if ($p === null) {
                continue;
            }
            $items[] = ['type' => 'Button', 'caption' => RoboHubText::t('↺ Reset %s (now %s %%)', $name, (int)$p), 'width' => '420px',
                'confirm' => RoboHubText::t('Really reset %s? This cannot be undone — only after replacing or cleaning.', $name),
                'onClick' => 'echo ROBO_VerbrauchsteilZuruecksetzen($id, ' . var_export($pIdent, true) . ');'];
        }
        if (count($items) === 1) {
            return null;
        }
        $items[] = ['type' => 'CheckBox', 'name' => 'TeilVariable', 'caption' => 'Reset also via a variable'];
        $items[] = ['type' => 'Label', 'name' => 'TeilVariableHint', 'caption' => 'Creates the variable "Reset consumable" below this robot, e.g. for IPSView. Choosing a part there resets its counter right away — without a confirmation prompt.'];
        return ['type' => 'ExpansionPanel', 'expanded' => false, 'caption' => '🔧  Reset consumables', 'items' => $items];
    }

    private function technikPanel(): array
    {
        // GeraetID/Modell/Klasse bleiben Properties (der Konfigurator setzt
        // sie bei der Anlage), sind hier aber nur für Sonderfälle editierbar.
        return [
            'type' => 'ExpansionPanel', 'expanded' => false,
            'caption' => '🛠️  Assignment (change only if needed)',
            'items' => [
                ['type' => 'ValidationTextBox', 'name' => 'GeraetID', 'caption' => 'Device ID at the vendor'],
                ['type' => 'ValidationTextBox', 'name' => 'Modell', 'caption' => 'Model ID'],
                ['type' => 'Select', 'name' => 'Klasse', 'caption' => 'Device class', 'options' => [
                    ['caption' => 'robot vacuum/mop', 'value' => RoboHubModell::KLASSE_SAUGER],
                    ['caption' => 'robotic lawn mower', 'value' => RoboHubModell::KLASSE_MAEHER],
                ]],
            ],
        ];
    }

    // -----------------------------------------------------------------
    // Fehlermeldungen an Visualisierungen
    // -----------------------------------------------------------------

    /** Steht im Fehlerfeld ein echter Fehler? (Logik wie die rote Zeile der Kachel.) */
    private static function istFehler(string $text): bool
    {
        return $text !== '' && $text !== 'kein Fehler' && $text !== RoboHubText::t('no error');
    }

    /**
     * Neuer Fehler → einmal an alle Meldeziele. Bei Eureka bleibt auch mit
     * nachträglich präzisiertem Text der Beginn desselben Ereignisses erhalten.
     */
    private function fehlerMelden(string $fehler): void
    {
        if (!self::istFehler($fehler)) {
            if ($this->ReadAttributeString('GemeldeterFehler') !== '') {
                $this->WriteAttributeString('GemeldeterFehler', '');
            }
            return;
        }
        $gemeldet = $this->ReadAttributeString('GemeldeterFehler');
        if ($fehler === $gemeldet) {
            return;
        }
        $this->WriteAttributeString('GemeldeterFehler', $fehler);
        if ($this->istEurekaE20()) {
            $zeit = $gemeldet === '' ? time() : $this->ReadAttributeInteger('LetzteStoerungZeitpunkt');
            $this->WriteAttributeString('LetzteStoerung', $fehler);
            $this->WriteAttributeInteger('LetzteStoerungZeitpunkt', $zeit);
            $this->stoerungAnzeigen($fehler, $zeit);
            if ($gemeldet !== '') {
                return;
            }
        }
        if ($this->meldeziele() !== []) {
            $this->meldungSenden(IPS_GetName($this->InstanceID), RoboHubText::t('Error: %s', $fehler));
        }
    }

    private function stoerungAnzeigen(string $text, int $zeit): void
    {
        if ($text === '' || $zeit <= 0) { return; }
        $this->MaintainVariable('LetzteStoerung', RoboHubText::t('Last fault'), VARIABLETYPE_STRING,
            ['PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION], 98, true);
        $this->SetValue('LetzteStoerung', $text);
        $this->MaintainVariable('LetzteStoerungZeitpunkt', RoboHubText::t('Last fault time'), VARIABLETYPE_INTEGER,
            $this->presAnzeige([$zeit => date('d.m.Y H:i:s', $zeit)]), 99, true);
        $this->SetValue('LetzteStoerungZeitpunkt', $zeit);
    }

    /** @return int[] eingetragene Ziel-Instanzen */
    private function meldeziele(): array
    {
        $ziele = [];
        foreach ((array)json_decode($this->ReadPropertyString('Meldeziele'), true) as $zeile) {
            $id = (int)($zeile['Ziel'] ?? 0);
            if ($id > 0 && !in_array($id, $ziele, true)) {
                $ziele[] = $id;
            }
        }
        return $ziele;
    }

    /** An alle Meldeziele senden (Kachel-Visualisierung, WebFront, E-Mail); Ergebnis ins Attribut Meldestatus. */
    private function meldungSenden(string $titel, string $text): string
    {
        $ziele = $this->meldeziele();
        if ($ziele === []) {
            $status = RoboHubText::t('⚠️ No target entered — please add a visualization under "Targets" and apply.');
            $this->WriteAttributeString('Meldestatus', $status);
            return $status;
        }
        $titel = self::kuerzenBytes($titel, 32);
        $text = self::kuerzenBytes($text, 256);
        $ton = (string)$this->ReadPropertyString('MeldeTon');
        $ok = [];
        $fehler = [];
        foreach ($ziele as $ziel) {
            $name = IPS_InstanceExists($ziel) ? IPS_GetName($ziel) : ('#' . $ziel);
            $modul = IPS_InstanceExists($ziel) ? (string)(IPS_GetInstance($ziel)['ModuleInfo']['ModuleID'] ?? '') : '';
            if ($modul === self::KACHEL_GUID && function_exists('VISU_PostNotificationEx')) {
                // Ex-Fassung (Stolperstein 22); TargetID = dieser Roboter, sonst 0.
                $gesendet = @VISU_PostNotificationEx($ziel, $titel, $text, 'Alert', $ton, $this->InstanceID);
                if ($gesendet === false) {
                    $gesendet = @VISU_PostNotificationEx($ziel, $titel, $text, 'Alert', $ton, 0);
                }
            } elseif ($modul === self::WEBFRONT_GUID && function_exists('WFC_PushNotification')) {
                $gesendet = @WFC_PushNotification($ziel, $titel, $text, $ton, $this->InstanceID);
            } elseif ($modul === self::SMTP_GUID && function_exists('SMTP_SendMail')) {
                $gesendet = @SMTP_SendMail($ziel, $titel, $text);
            } else {
                $fehler[] = RoboHubText::t('%s (no visualization)', $name);
                continue;
            }
            if ($gesendet !== false) {
                $ok[] = $name;
            } else {
                $fehler[] = $name;
            }
        }
        $zeit = date('d.m.Y H:i:s');
        if ($fehler === []) {
            $status = RoboHubText::t('✅ %s sent to %s.', $zeit, implode(', ', $ok));
        } else {
            $status = $ok === [] ? RoboHubText::t('⛔ %s not delivered to %s.', $zeit, implode(', ', $fehler))
                : RoboHubText::t('⚠️ %s not delivered to %s, sent to %s.', $zeit, implode(', ', $fehler), implode(', ', $ok));
            $this->LogMessage(RoboHubText::t('Notification not delivered to %s', implode(', ', $fehler)), KL_WARNING);
        }
        $this->WriteAttributeString('Meldestatus', $status);
        $this->UpdateFormField('Meldestatus', 'caption', $status);
        return $status;
    }

    /** ROBO_MeldungTesten($id): Probemeldung an alle Ziele. */
    public function MeldungTesten(): string
    {
        return $this->meldungSenden(IPS_GetName($this->InstanceID), RoboHubText::t('Test: error notifications from RoboHub arrive here.'));
    }

    /** UTF-8-sicher auf Bytes kürzen (Symcon prüft die Längen womöglich in Bytes, Stolperstein 22). */
    private static function kuerzenBytes(string $text, int $max): string
    {
        if (strlen($text) <= $max) {
            return $text;
        }
        $ergebnis = '';
        foreach (mb_str_split($text) as $zeichen) {
            if (strlen($ergebnis) + strlen($zeichen) > $max) {
                break;
            }
            $ergebnis .= $zeichen;
        }
        return $ergebnis;
    }

    private function meldungPanel(): array
    {
        $toene = [];
        foreach (self::MELDE_TOENE as $ton) {
            $toene[] = ['caption' => $ton, 'value' => $ton];
        }
        $status = $this->ReadAttributeString('Meldestatus');
        return [
            'type' => 'ExpansionPanel', 'expanded' => false,
            'caption' => '🔔  Error notifications',
            'items' => [
                ['type' => 'Label', 'caption' => 'When the robot reports a new error, RoboHub sends a notification with the robot name and error text to the targets below — once per error, not on every update.'],
                ['type' => 'List', 'name' => 'Meldeziele', 'caption' => 'Targets (tile visualization, WebFront or email/SMTP)', 'add' => true, 'delete' => true, 'rowCount' => 3,
                    'columns' => [[
                        'caption' => 'Target', 'name' => 'Ziel', 'width' => 'auto', 'add' => 0,
                        'edit' => ['type' => 'SelectInstance', 'validModules' => [self::KACHEL_GUID, self::WEBFRONT_GUID, self::SMTP_GUID]],
                    ]],
                ],
                ['type' => 'Select', 'name' => 'MeldeTon', 'caption' => 'Sound', 'options' => $toene],
                ['type' => 'Button', 'caption' => '🔔 Send test notification', 'onClick' => 'echo ROBO_MeldungTesten($id);'],
                ['type' => 'Label', 'name' => 'Meldestatus', 'caption' => $status !== '' ? $status
                    : ($this->meldeziele() === [] ? 'Notifications are off (no target entered).' : 'No notification sent yet.')],
            ],
        ];
    }

    protected function robohubFachpanels(): array
    {
        return [
            'geraet' => $this->geraetPanel(), 'zeitplan' => $this->zeitplanPanel(), 'raum' => $this->raumPanel(),
            'verbrauch' => $this->verbrauchPanel(), 'meldung' => $this->meldungPanel(), 'kachel' => $this->kachelPanel(), 'technik' => $this->technikPanel(),
        ];
    }

    private function eurekaKartenFormular(): array
    {
        if (!$this->istEurekaE20() || !$this->ReadPropertyBoolean('EurekaGesamtkarte')) {
            return [];
        }
        $items = [['type' => 'Button', 'caption' => 'Reload map and room labels',
            'onClick' => 'IPS_RequestAction($id, "EurekaKartenFormularLaden", 0);']];
        $karte = $this->eurekaKartenAnsicht();
        if (RoboHubEurekaGesamtkarte::fingerabdruckGueltig($karte['ansicht'] ?? null) &&
            $this->GetBuffer('EurekaRaumLadefehler') === '') {
            $ansicht = var_export($karte['ansicht'], true);
            $items[] = ['type' => 'Label', 'caption' => RoboHubText::t('Floor %s · %s', $karte['houseId'], $karte['kartenname'])];
            $items[] = ['type' => 'Image', 'image' => $karte['vorschau'], 'width' => '420px'];
            $optionen = [['caption' => 'Select a room label', 'value' => 0]];
            $namen = $this->raumNamen();
            foreach ($karte['labels'] as $raum) {
                $bezeichnung = $raum;
                if (isset($namen[$raum])) {
                    $bezeichnung .= ' · ' . $namen[$raum];
                } elseif (isset($karte['namensvorschlaege'][$raum])) {
                    $bezeichnung .= ' · ' . $karte['namensvorschlaege'][$raum];
                }
                $optionen[] = ['caption' => isset($namen[$raum]) ? $bezeichnung
                    : RoboHubText::t('%s · Awaiting confirmation', $bezeichnung), 'value' => (int)$raum];
            }
            $items[] = ['type' => 'RowLayout', 'items' => [
                ['type' => 'Select', 'name' => 'EurekaRaumlabel', 'caption' => 'Room label', 'options' => $optionen, 'value' => 0],
                ['type' => 'ValidationTextBox', 'name' => 'EurekaRaumname', 'caption' => 'Confirmed name'],
                ['type' => 'Button', 'caption' => 'Assign room name',
                    'onClick' => 'echo ROBO_EurekaRaumBestaetigen($id, (int)$EurekaRaumlabel, (string)$EurekaRaumname, ' . $ansicht . ');'],
            ]];
            $items[] = ['type' => 'Button', 'caption' => 'Reset all room assignments',
                'confirm' => 'Remove all confirmed room names for this device instance?',
                'onClick' => 'echo ROBO_EurekaRaumBestaetigen($id, 0, "", ' . $ansicht . ');'];
        }
        return [['type' => 'ExpansionPanel', 'caption' => 'Eureka room assignments', 'expanded' => true, 'items' => $items]];
    }

    public function GetConfigurationForm()
    {
        $status = [
            ['code' => 102, 'icon' => 'active', 'caption' => 'Connected'],
            ['code' => 104, 'icon' => 'inactive', 'caption' => 'Inactive — deactivated or not yet assigned to a device'],
            ['code' => 201, 'icon' => 'error', 'caption' => 'Account must be signed in again'],
            ['code' => 202, 'icon' => 'inactive', 'caption' => 'Update failed — will be retried automatically'],
        ];
        return $this->robohubBuildForm($this->robohubFachpanels(), $this->eurekaKartenFormular(), $status);
    }
}
