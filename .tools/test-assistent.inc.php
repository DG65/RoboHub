<?php
/**
 * Anmelde-Assistent (ab Symcon 9.1) — Teil des Prüfstands (von test-robohub.php eingebunden, nach den Herstellern).
 * Klickt die Seiten wie die Konsole durch: führt validate/nextPage/items als eigenständige Skripte aus und gibt ihnen
 * NUR die Felder der gerade angezeigten Seite (SUITE.md Regel 6). Ob die echte Konsole sich so verhält, zeigt erst Symcon.
 */

declare(strict_types=1);

abschnitt('Anmelde-Assistent (ab Symcon 9.1)');

// ROBOHUB_…-Funktionen wie Symcon: ohne Standardwerte, jeder Parameter muss dastehen (Regel 7).
foreach (['Abmelden', 'UIAssistentOeffnen', 'UIAssistentHersteller', 'UIAssistentAnmelden', 'UIAssistentBestaetigen', 'UIAssistentBestaetigung', 'UIAssistentLink', 'UIAssistentSeite'] as $asName) {
    $asPar = [];
    foreach ((new ReflectionMethod('RoboHubKonto', $asName))->getParameters() as $p) {
        $asPar[] = $p->getType() . ' $' . $p->getName();
    }
    $asNamen = array_map(function ($x) { return substr($x, strpos($x, '$')); }, $asPar);
    eval('function ROBOHUB_' . $asName . '(' . implode(', ', array_merge(['int $id'], $asPar)) . ') { return $GLOBALS["INST"][$id]->' . $asName . '(' . implode(', ', $asNamen) . '); }');
}

final class AssistentKonsole
{
    public $seite = '';
    public $offen = false;
    public $felder = [];        // Felder der angezeigten Seite: Name => Wert
    public $items = [];
    public $ausgabe = '';       // Ausgabe/Warnungen der Skripte: macht das Ergebnis in Symcon ungültig
    private $id;
    private $seiten = [];
    private $werte = [];

    public function __construct(RoboHubKonto $k)
    {
        $this->id = $k->InstanceID;
        $form = json_decode($k->GetConfigurationForm(), true);
        foreach ($form['actions'] as $a) {
            if ($a['type'] === 'PopupAlert') {
                $this->seiten = array_column($a['popup']['pages'], null, 'name');
                $this->offen = $a['visible'];
                $this->zeige($a['popup']['initialPage']);
            }
        }
    }

    private function skript(string $code)
    {
        $f = function () {
            $id = func_get_arg(1);
            extract(func_get_arg(2));
            return eval(func_get_arg(0));
        };
        set_error_handler(function ($nr, $text) { $this->ausgabe .= $text; return true; });
        ob_start();
        try {
            return $f($code, $this->id, $this->felder);
        } finally {
            $this->ausgabe .= ob_get_clean();
            restore_error_handler();
        }
    }

    private function zeige(string $name): void
    {
        $this->seite = $name;
        $items = $this->seiten[$name]['items'];
        if (is_string($items)) {
            $this->felder = [];
            $items = $this->skript($items);
        }
        $this->items = $items;
        $this->felder = [];
        foreach ($items as $i) {
            if (isset($i['name']) && in_array($i['type'], ['Select', 'ValidationTextBox', 'PasswordTextBox'], true)) {
                $this->felder[$i['name']] = $this->werte[$i['name']] ?? $i['value'];
            }
        }
    }

    /** „Weiter"/„OK": Rückgabe '' oder die Fehlermeldung. */
    public function weiter(array $eingabe = []): string
    {
        foreach ($eingabe as $n => $v) {
            if (!array_key_exists($n, $this->felder)) {
                return 'FELD FEHLT: ' . $n;
            }
            $this->felder[$n] = $v;
        }
        $this->werte = $this->felder + $this->werte;
        $s = $this->seiten[$this->seite];
        // Die Konsole wertet nextPage schon beim Anzeigen aus, nicht erst nach validate.
        $namen = array_keys($this->seiten);
        $folge = $s['nextPage'] ?? $namen[array_search($this->seite, $namen, true) + 1];
        if (is_string($folge) && !isset($this->seiten[$folge])) {
            $folge = $this->skript($folge);
        }
        $fehler = isset($s['validate']) ? (string)$this->skript($s['validate']) : '';
        if ($fehler !== '') {
            return $fehler;
        }
        if (isset($this->seiten[$folge])) {
            $this->zeige((string)$folge);
        } else {
            $this->offen = false;
        }
        return '';
    }

    public function text(): string
    {
        return implode("\n", array_map(function ($i) { return (string)($i['caption'] ?? ''); }, $this->items));
    }
}

/** iRobot ohne Netz: nur die beiden Schritte des Koppelns. */
class FakeIrobotAssistent extends RoboHubIrobot
{
    public static $da = false;
    public static $home = false;
    protected function suchen(string $ip): array
    {
        if (!self::$da) {
            throw new RoboHubFehler('UDP still');
        }
        return ['hostname' => 'Roomba-3176C4', 'robotname' => 'Krümel', 'ip' => $ip];
    }
    protected function passwortHolen(string $ip): array
    {
        if (!self::$home) {
            throw new RoboHubFehler('Robot found, but it did not deliver a password.');
        }
        return [':1:geheim', 'ab12'];
    }
}

$asFabrikAlt = $GLOBALS['robohubTreiberFabrik'];
$GLOBALS['robohubTreiberFabrik'] = function (string $marke) {
    $k = ['roborock' => 'FakeRoborock', 'xiaomi' => 'FakeXiaomi', 'ecovacs' => 'FakeEcovacs', 'openneato' => 'FakeOpenNeato', 'valetudo' => 'FakeValetudo',
        'alko' => 'FakeAlko', 'navimow' => 'FakeNavimow', 'irobot' => 'FakeIrobotAssistent', 'dreame' => 'FakeCloud', 'mova' => 'FakeCloud'];
    if (!isset($k[$marke])) {
        throw new RuntimeException('Prüfstand: kein Nachbau für ' . $marke);
    }
    return $k[$marke] === 'FakeCloud' ? new FakeCloud($marke) : new $k[$marke]();
};
$asNr = 15000;
$asKonto = function (string $kernel = '9.1') use (&$asNr): RoboHubKonto {
    $GLOBALS['KERNEL_VERSION'] = $kernel;
    $k = new RoboHubKonto($asNr++);
    $k->Create();
    $k->ApplyChanges();
    return $k;
};
$asKernelAlt = $GLOBALS['KERNEL_VERSION'] ?? null;
$asGeheim = function (RoboHubKonto $k, string $geheim): bool {
    // true = das Geheimnis steht irgendwo: Eigenschaft, Attribut, Puffer, Debug, Formularänderung oder Protokoll
    return strpos(json_encode([$k->props, $k->attrs, $k->puffer, $k->debug, $k->fields, $GLOBALS['LOG'] ?? []], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $geheim) !== false;
};

// --- Aufbau -----------------------------------------------------------------
$k = $asKonto('9.0');
$f = json_decode($k->GetConfigurationForm(), true);
check('Symcon 9.0: kein Assistent, bisheriges Formular mit Feldern und „Jetzt anmelden"', $f['actions'] === [] && strpos(json_encode($f), 'ROBOHUB_Anmelden($id)') !== false && strpos(json_encode($f), 'UIAssistent') === false);
$k = $asKonto('10.0');
$f = json_decode($k->GetConfigurationForm(), true);
$fj = json_encode($f, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
check('Symcon 10.0 zählt als „ab 9.1": Assistent offen (noch nicht angemeldet), alter Anmeldeknopf weg', ($f['actions'][0]['type'] ?? '') === 'PopupAlert' && $f['actions'][0]['visible'] === true
    && strpos($fj, 'ROBOHUB_Anmelden($id)') === false && strpos($fj, 'ROBOHUB_UIAssistentOeffnen($id)') !== false);
$asNamen = [];
$asSichtbar = [];
$asLauf = function (array $x) use (&$asLauf, &$asNamen, &$asSichtbar): void {
    if (isset($x['name'], $x['type'])) {
        $asNamen[] = $x['name'];
        $asSichtbar[$x['name']] = $x['visible'] ?? true;
    }
    foreach ($x as $v) {
        if (is_array($v)) {
            $asLauf($v);
        }
    }
};
$asLauf($f['elements']);
check('Passwortfelder im Formular nur bei Altbestand sichtbar, übrige Kontofelder bleiben versteckt erhalten', $asSichtbar['Passwort'] === false && $asSichtbar['ClientSecret'] === false
    && array_filter(array_intersect_key($asSichtbar, array_flip(['Hersteller', 'Region', 'Konto', 'MaeherIP', 'ClientId']))) === [] && isset($asSichtbar['Hersteller'], $asSichtbar['Region'], $asSichtbar['Konto'], $asSichtbar['MaeherIP'], $asSichtbar['ClientId']));
$k->props['Passwort'] = 'alt';
$asLauf(json_decode($k->GetConfigurationForm(), true)['elements']);
check('altes gespeichertes Passwort wird zum Löschen angezeigt', $asSichtbar['Passwort'] === true);

// Jede Seite „Zugang" aller Hersteller: baut sich, verlangt ihre Pflichtfelder, spricht nicht vom alten Weg.
$asFehler = [];
$asTexte = [];
foreach (array_keys((new ReflectionClassConstant('RoboHubKonto', 'HERSTELLER'))->getValue()) as $h) {
    foreach (['de', 'en'] as $sprache) {
        $GLOBALS['robohubSprache'] = $sprache;
        $k = $asKonto();
        $c = new AssistentKonsole($k);
        if ($c->weiter(['WizHersteller' => $h]) !== '' || $c->seite !== 'zugang' || $c->felder === []) {
            $asFehler[] = $h . ': Seite fehlt';
        }
        $asTexte[] = $c->text();
        if (preg_match('/Jetzt anmelden|Sign in now|Übernehmen|"Apply"/u', $c->text())) {
            $asFehler[] = $h . ': alter Weg im Text';
        }
        foreach ($c->items as $i) {
            if ($i['type'] === 'Select' && !in_array($i['value'], array_column($i['options'], 'value'), true)) {
                $asFehler[] = $h . ': Vorauswahl ' . $i['name'] . ' ungültig';
            }
        }
        if ($h !== 'xiaomi' && (strpos($t = $c->weiter(), 'Bitte ausfüllen') !== 0 && strpos($t, 'Please fill in') !== 0)) {
            $asFehler[] = $h . ': leer nicht abgelehnt (' . $t . ')';
        }
        if ($c->ausgabe !== '') {
            $asFehler[] = $h . ': Ausgabe ' . $c->ausgabe;
        }
    }
}
unset($GLOBALS['robohubSprache']);
check('alle Hersteller: Zugangsseite vollständig, Vorauswahl gültig, leere Pflichtfelder werden benannt, keine Skript-Ausgabe', $asFehler === [], implode(' | ', $asFehler));

// --- Passwort: Ecovacs mit Bestätigungscode, ausgehend von der Voreinstellung Dreame ----------------------
$k = $asKonto();
$k->props['Passwort'] = 'altes-Kennwort';   // Rest aus der Zeit vor dem Assistenten: bleibt Sache des Nutzers
$k->timers = [];
$k->status = 0;
$vorher = $k->props;
$c = new AssistentKonsole($k);
check('ohne Auswahl geht es nicht weiter', $c->weiter() === 'Bitte den Hersteller wählen.' && $c->seite === 'hersteller', $c->seite);
$c->weiter(['WizHersteller' => 'ecovacs']);
FakeEcovacs::$bestaetigungNoetig = true;
FakeEcovacs::$codeMail = null;
$t = $c->weiter(['WizKonto' => 'putz@example.org', 'WizPasswort' => 'falsch-4711']);
check('falsches Passwort: Grund auf derselben Seite, nichts gespeichert', strpos($t, 'E-Mail/Passwort') !== false && $c->seite === 'zugang' && $k->ReadAttributeString('Buendel') === '' && $k->ReadAttributeString('Anmeldeangaben') === '', $t);
$t = $c->weiter(['WizPasswort' => 'geheim']);
check('Ecovacs verlangt Bestätigung: Code sofort angefordert, Codeseite', $t === '' && $c->seite === 'bestaetigung' && isset($c->felder['WizCode']) && FakeEcovacs::$codeMail === 'putz@example.org' && $k->ReadAttributeString('Buendel') === '', $t . $c->text());
check('leerer und falscher Code: Seite bleibt', $c->weiter() === 'Bitte den Code aus der E-Mail eingeben.' && strpos($c->weiter(['WizCode' => '999999']), 'Bestätigungscode ist falsch') !== false && $c->seite === 'bestaetigung');
$t = $c->weiter(['WizCode' => ' 123456 ']);
check('richtiger Code: angemeldet, Abschlussseite nennt die Geräte', $t === '' && $c->seite === 'fertig' && strpos($c->text(), '✅ Angemeldet') === 0 && $k->ReadAttributeString('Buendel') !== '' && $k->ReadAttributeString('AnmeldeVorstufe') === '', $t . $c->text());
check('keine Eigenschaft geändert (gehören dem Nutzer)', $k->props === $vorher, json_encode($k->props));
check('Passwörter nirgends abgelegt', !$asGeheim($k, 'falsch-4711') && !$asGeheim($k, '"geheim"'));
$gl = json_decode($k->GeraeteListe(), true);
check('Konto arbeitet sofort als Ecovacs, obwohl die Eigenschaft noch „dreame" sagt', $k->props['Hersteller'] === 'dreame' && $gl['hersteller'] === 'ecovacs' && strpos($gl['anzeige'], 'putz@example.org') !== false && $gl['angemeldet'], json_encode($gl));
check('Status 102 und Erneuerungs-Takt ohne ApplyChanges, Verbindungsinstanz wird nachgeholt', $k->status === 102 && ($k->timers['Erneuern'] ?? 0) > 0 && ($k->timers['Verbindung'] ?? 0) === 15000);
$c->weiter();
check('„OK" schließt den Assistenten', $c->offen === false);
$k->ApplyChanges();
check('auch nach ApplyChanges/Neustart Ecovacs', json_decode($k->GeraeteListe(), true)['hersteller'] === 'ecovacs' && $k->status === 102);
$f = json_decode(konsole($k->GetConfigurationForm()), true);
check('angemeldet: öffnet sich nicht mehr von selbst, Formular nennt Hersteller und Konto', $f['actions'][0]['visible'] === false
    && strpos(json_encode($f, JSON_UNESCAPED_UNICODE), 'Hersteller: Ecovacs') !== false && strpos(json_encode($f, JSON_UNESCAPED_UNICODE), 'Angemeldet als putz@example.org') !== false);

// --- Bestehender Zugang -------------------------------------------------------
$buendel = $k->ReadAttributeString('Buendel');
$c = new AssistentKonsole($k);
$c->weiter(['WizHersteller' => 'openneato']);
check('anderer Hersteller: Warnung, dass der bisherige Zugang ersetzt wird', strpos($c->text(), 'ist bei Ecovacs angemeldet') !== false);
FakeOpenNeato::$antworten = openneatoAntworten();
FakeOpenNeato::$status = ['/api/firmware/version' => [0, 0, 0, 0]];
$t = $c->weiter(['WizKonto' => '192.168.1.79']);
check('Anmeldung scheitert: bisheriger Zugang, Hersteller und Status unverändert', $t !== '' && $k->ReadAttributeString('Buendel') === $buendel && json_decode($k->GeraeteListe(), true)['hersteller'] === 'ecovacs' && $k->status === 102, $t);
FakeOpenNeato::$status = [];
$t = $c->weiter(['WizKonto' => '192.168.1.79']);
$b = json_decode($k->ReadAttributeString('Buendel'), true);
check('OpenNeato gekoppelt: ohne Bestätigung direkt das Ergebnis, danach Schluss', $t === '' && $c->seite === 'bestaetigung' && strpos($c->text(), 'Gekoppelt') !== false && $c->felder === [] && $c->weiter() === '' && $c->offen === false, $t . $c->text());
check('Zugangsdaten des alten Herstellers sind nicht hineingemischt', ($b['marke'] ?? '') === 'openneato' && count($b['roboter']) === 1 && !isset($b['pwmd5']), json_encode(array_keys($b)));
$k->WriteAttributeString('Buendel', (string)json_encode(['marke' => 'openneato', 'roboter' => ['ALT1' => ['id' => 'ALT1', 'host' => '192.168.1.80', 'name' => 'Erster']] ]));
$c = new AssistentKonsole($k);
$c->weiter(['WizHersteller' => 'openneato']);
check('gleicher Hersteller: bisherige Adresse vorbelegt, keine Warnung', $c->felder['WizKonto'] === '192.168.1.79' && strpos($c->text(), 'ist bei') === false);
$c->weiter();
check('weiterer Roboter im Heimnetz kommt dazu, der erste bleibt', count(json_decode($k->ReadAttributeString('Buendel'), true)['roboter']) === 2);
$k->props['Hersteller'] = 'mova';
check('danach geänderte Eigenschaft gilt wieder (Skript/9.0-Formular)', json_decode($k->GeraeteListe(), true)['hersteller'] === 'mova');

// --- Code per E-Mail (Roborock) -------------------------------------------------
$k = $asKonto();
$c = new AssistentKonsole($k);
$c->weiter(['WizHersteller' => 'roborock']);
check('Roborock fragt kein Passwort', array_keys($c->felder) === ['WizKonto']);
$t = $c->weiter(['WizKonto' => 'nutzer@example.org']);
check('Code angefordert, Codeseite', $t === '' && isset($c->felder['WizCode']) && strpos($c->text(), 'nutzer@example.org') !== false, $t . $c->text());
$t = $c->weiter(['WizCode' => '999999']) . '|' . $c->weiter(['WizCode' => '123456']);
check('falscher Code abgelehnt, richtiger angemeldet', strpos($t, 'Code ist falsch') !== false && substr($t, -1) === '|' && $c->seite === 'fertig' && $k->status === 102, $t);

// --- QR-Code (Xiaomi) -----------------------------------------------------------
FakeXiaomi::$modus = '';
FakeXiaomi::$lpBereit = false;
$k = $asKonto();
$c = new AssistentKonsole($k);
$c->weiter(['WizHersteller' => 'xiaomi']);
$t = $c->weiter();
$bild = array_values(array_filter($c->items, function ($i) { return $i['type'] === 'Image'; }))[0]['image'] ?? '';
check('Xiaomi: ohne Eingabe zum QR-Code, Abfragetakt läuft', $t === '' && strpos($bild, 'data:image/png;base64,') === 0 && ($k->timers['QrWarten'] ?? 0) === 3000, $t);
$k->QrWarten();
check('noch nicht gescannt: „Weiter" wartet', strpos($c->weiter(), 'Noch nicht bestätigt') === 0 && $c->seite === 'bestaetigung');
FakeXiaomi::$lpBereit = true;
$k->QrWarten();
$b = json_decode($k->ReadAttributeString('Buendel'), true);
check('gescannt: als Xiaomi angemeldet, „Weiter" zeigt das Ergebnis', $c->weiter() === '' && $c->seite === 'fertig' && strpos($c->text(), 'Sauger Flur') !== false && ($b['server'] ?? '') === 'auto'
    && json_decode($k->GeraeteListe(), true)['hersteller'] === 'xiaomi' && $k->GetBuffer('QrBild') === '' && ($k->timers['QrWarten'] ?? 0) === 0, $c->text());
$k = $asKonto();
$c = new AssistentKonsole($k);
$c->weiter(['WizHersteller' => 'xiaomi']);
$c->weiter();
$qr = json_decode($k->GetBuffer('Qr'), true);
$qr['ende'] = time() - 1;
$k->SetBuffer('Qr', (string)json_encode($qr));
$k->QrWarten();
check('QR-Code abgelaufen: klare Meldung statt Warten', strpos($c->weiter(), 'abgelaufen') !== false && $k->ReadAttributeString('Buendel') === '');
FakeXiaomi::$modus = '2fa';
$k = $asKonto();
$c = new AssistentKonsole($k);
$c->weiter(['WizHersteller' => 'xiaomi']);
$t = $c->weiter(['WizWeg' => 'passwort', 'WizKonto' => 'x@example.org', 'WizPasswort' => 'Geheim-4711!']);
check('Xiaomi per Passwort: E-Mail-Code verlangt und angenommen', $t === '' && isset($c->felder['WizCode']) && $c->weiter(['WizCode' => '123456']) === '' && $k->status === 102 && !$asGeheim($k, 'Geheim-4711!'), $t . $c->text());
FakeXiaomi::$modus = '';

// --- iRobot, AL-KO, Navimow, Valetudo -----------------------------------------------
$k = $asKonto();
$c = new AssistentKonsole($k);
$c->weiter(['WizHersteller' => 'irobot']);
check('iRobot: ungültige IP und stummer Roboter werden verständlich gemeldet', strpos($c->weiter(['WizKonto' => 'kein.ip']), 'IP-Adresse') !== false && strpos($c->weiter(['WizKonto' => '192.168.1.60']), 'meldet sich kein iRobot') !== false);
FakeIrobotAssistent::$da = true;
$t = $c->weiter();
check('gefunden: Seite mit der HOME-Taste', $t === '' && strpos($c->text(), 'Krümel') !== false && strpos($c->text(), 'HOME-Taste') !== false && $k->ReadAttributeString('Buendel') === '', $t . $c->text());
$t = $c->weiter();
FakeIrobotAssistent::$home = true;
check('ohne HOME bleibt die Seite, mit HOME gekoppelt', $t !== '' && $c->weiter() === '' && $c->seite === 'fertig' && isset(json_decode($k->ReadAttributeString('Buendel'), true)['roboter']['3176C4']), $t);

$k = $asKonto();
$c = new AssistentKonsole($k);
$c->weiter(['WizHersteller' => 'alko']);
$t = $c->weiter(['WizClientId' => 'robohub-test', 'WizClientSecret' => 'GEHEIM-AL', 'WizKonto' => 'garten@example.com', 'WizPasswort' => 'Robo!']);
check('AL-KO: angemeldet; Secret nur im Zugangsschlüssel, Passwort nirgends', $t === '' && $k->status === 102 && json_decode($k->ReadAttributeString('Buendel'), true)['clientSecret'] === 'GEHEIM-AL' && !$asGeheim($k, 'Robo!')
    && $k->props['ClientSecret'] === '' && strpos(json_encode($k->puffer), 'GEHEIM-AL') === false, $t);
check('Eingabefelder für Passwort und Secret danach geleert', in_array(['WizPasswort', 'value', ''], $k->fields, true) && in_array(['WizClientSecret', 'value', ''], $k->fields, true));

$k = $asKonto();
$c = new AssistentKonsole($k);
$c->weiter(['WizHersteller' => 'navimow']);
$knopf = array_values(array_filter($c->items, function ($i) { return $i['type'] === 'Button'; }))[0] ?? [];
check('Navimow: Link-Knopf öffnet die Seite des gewählten Herstellers, obwohl die Eigenschaft „dreame" ist', ($knopf['link'] ?? false) === true && $knopf['onClick'] === 'echo ROBOHUB_UIAssistentLink($id);'
    && strpos($k->UIAssistentLink(), 'https://navimow-h5-fra.willand.com/smartHome/login?') === 0);
$t = $c->weiter(['WizAdresse' => 'http://localhost:1/callback?code=GUTERCODE&state=1']);
check('Navimow: mit der Adresse angemeldet, Code nicht behalten', $t === '' && $k->status === 102 && !$asGeheim($k, 'GUTERCODE'), $t);

FakeValetudo::$erreichbar = true;
FakeValetudo::$antworten = valetudoGrundAntworten();
FakeValetudo::$schutz = null;
$k = $asKonto();
$c = new AssistentKonsole($k);
$c->weiter(['WizHersteller' => 'dreame']);
$c->weiter(['WizKonto' => 'a@example.org', 'WizPasswort' => 'falsch-0815']);
$c->weiter();   // bleibt auf der Seite: Dreame lehnt ab
$k->UIAssistentHersteller('valetudo');
$k->UIAssistentAnmelden((string)json_encode(['konto' => '192.168.1.77', 'passwort' => 'falsch-0815', 'clientId' => 'falsch-0815']));
$b = array_values(json_decode($k->ReadAttributeString('Buendel'), true)['roboter'])[0] ?? [];
check('Valetudo ohne Zugangsschutz: freiwillige Felder sperren nicht, leer gespeichert', ($b['host'] ?? '') === '192.168.1.77' && $b['benutzer'] === '' && $b['passwort'] === '', json_encode($b));
check('Passwort eines vorher gewählten Herstellers rutscht nicht in Valetudos gespeicherten Zugang', !$asGeheim($k, 'falsch-0815'));
FakeValetudo::$schutz = ['robo', 'geheim'];
$k = $asKonto();
$c = new AssistentKonsole($k);
$c->weiter(['WizHersteller' => 'valetudo']);
$t = $c->weiter(['WizKonto' => '192.168.1.77']);
check('Valetudo mit Zugangsschutz: ohne Angaben abgelehnt, mit Angaben gekoppelt', $t !== '' && $c->weiter(['WizZugangName' => 'robo', 'WizZugangPasswort' => 'geheim']) === '' && $k->status === 102, $t);
FakeValetudo::$schutz = null;

$k->fields = [];
$k->UIAssistentOeffnen();
check('Knopf öffnet den Assistenten ab Seite 1', $k->fields === [['AnmeldeAssistent', 'popup.initialPage', 'hersteller'], ['AnmeldeAssistent', 'visible', true]]);
$asQuelle = (string)file_get_contents(__DIR__ . '/../libs/RoboHubAssistent.php');
check('Assistent schreibt keine Eigenschaft und ruft kein ApplyChanges (SUITE.md 9l)', !preg_match('/IPS_SetProperty\(|IPS_ApplyChanges\(|IPS_SetConfiguration\(/', $asQuelle));

$GLOBALS['robohubTreiberFabrik'] = $asFabrikAlt;
if ($asKernelAlt === null) {
    unset($GLOBALS['KERNEL_VERSION']);
} else {
    $GLOBALS['KERNEL_VERSION'] = $asKernelAlt;
}
