<?php

declare(strict_types=1);

require_once __DIR__ . '/../libs/RoboHubModell.php';
require_once __DIR__ . '/../libs/RoboHubFormular.php';

// ===========================================================================
// RoboHub Konfigurator — EINE Liste für die Roboter ALLER RoboHub-Konten
// (z. B. Dreamehome-Saugroboter und MOVAhome-Mäher zusammen).
//
// Der Konfigurator hat bewusst keine übergeordnete Instanz: Er liest die
// zwischengespeicherten Gerätelisten aller Konto-Instanzen
// (ROBOHUB_GeraeteListe) und legt Roboter mit Geräte-ID/Modell/Klasse an.
// Mit welchem Konto sich ein neuer Roboter verbindet, entscheidet der
// Roboter danach selbst (RoboHubGeraet::ordneKontoZu) — Symcon würde einen
// neuen Roboter bei mehreren Konten sonst nach eigenem Ermessen verbinden
// (SDK-Doku Configurator: „wenn möglich", Auswahlregel undokumentiert).
// ===========================================================================

class RoboHubKonfigurator extends IPSModule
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

    private const KONTO_GUID  = '{DB269BEC-0CA6-4E6A-83B8-78FF8CFB2DB0}';
    private const GERAET_GUID = '{631DA85B-5985-4C25-B222-E47FDD49E302}';
    private const SOCKET_GUID = '{3CFF0FD9-E306-41DB-9B5A-9D06D38576C3}';

    /** Modul der Verbindungsinstanz unter dem Konto (Client Socket bzw. WebSocket Client bei Husqvarna/GARDENA). */
    private function verbindungsModul(int $kid): string
    {
        $eltern = (int)(IPS_GetInstance($kid)['ConnectionID'] ?? 0);
        return $eltern > 0 ? (string)IPS_GetInstance($eltern)['ModuleInfo']['ModuleID'] : self::SOCKET_GUID;
    }

    public function Create()
    {
        parent::Create();
        $this->registerFormAttributes();
        $this->RegisterAttributeInteger('LetzteSuche', 0);
    }

    public function ApplyChanges()
    {
        parent::ApplyChanges();
        $this->SetStatus(102);
    }

    /** ROBOCFG_Suchen($id): string — Gerätelisten aller Konten neu von der Cloud holen. */
    /**
     * ROBOCFG_KontoAnlegen($id): string — legt eine RoboHub-Konto-Instanz an. Bequemer Weg,
     * falls man das Konto in der Instanzauswahl der Konsole nicht findet (Splitter werden je
     * nach Version/Filter nicht überall angezeigt; Forum 14.10.2026).
     */
    public function KontoAnlegen(): string
    {
        $id = @IPS_CreateInstance(self::KONTO_GUID);
        if (!$id) {
            return RoboHubText::t('⛔ The account could not be created.');
        }
        IPS_SetName($id, 'RoboHub Konto');
        if (RoboHubModell::mitAssistent()) {
            return RoboHubText::t('✅ "RoboHub Konto" #%s created (at the top of the object tree). Open it there, the sign-in assistant starts by itself — afterwards the robots appear here with "🔎 Search again now".', $id);
        }
        return RoboHubText::t('✅ "RoboHub Konto" #%s created (at the top of the object tree). Open it there, choose the vendor, enter the credentials, click "Apply", "🔑 Sign in now" — then the robots appear here with "🔎 Search again now".', $id);
    }

    public function Suchen(): string
    {
        $zeilen = [];
        foreach (IPS_GetInstanceListByModuleID(self::KONTO_GUID) as $kid) {
            try {
                $text = (string)ROBOHUB_GeraeteSuchen($kid);
            } catch (Throwable $e) {
                $text = '⛔ ' . $e->getMessage();
            }
            $zeilen[] = $this->kontoName($kid) . ': ' . rtrim((string)strtok($text, "\n"), ':');
        }
        $this->WriteAttributeInteger('LetzteSuche', time());
        $konten = $this->sammle();
        $this->UpdateFormField('Geraete', 'values', json_encode($this->listenWerte($konten)));
        $this->UpdateFormField('SuchZeile', 'caption', $this->suchZeile($konten));
        $this->UpdateFormField('KontenZeile', 'caption', $this->kontenZeile($konten));
        return count($zeilen) === 0 ? $this->suchZeile($konten) : implode("\n", $zeilen);
    }

    /** Liest die zwischengespeicherten Listen aller Konten (keine Cloud-Anfrage). */
    private function sammle(): array
    {
        $konten = [];
        foreach (IPS_GetInstanceListByModuleID(self::KONTO_GUID) as $kid) {
            try {
                $info = json_decode((string)ROBOHUB_GeraeteListe($kid), true);
            } catch (Throwable $e) {
                $info = null;
            }
            $konten[$kid] = is_array($info) ? $info : ['anzeige' => $this->kontoName($kid), 'angemeldet' => false, 'stand' => 0, 'geraete' => []];
        }
        return $konten;
    }

    private function kontoName(int $kid): string
    {
        return IPS_GetName($kid) . ' #' . $kid;
    }

    private function listenWerte(array $konten): array
    {
        $vorhanden = [];
        foreach (IPS_GetInstanceListByModuleID(self::GERAET_GUID) as $iid) {
            // (string): PHP macht numerische Schlüssel zu int (Live-Fund 0.1.2).
            $vorhanden[(string)IPS_GetProperty($iid, 'GeraetID')] = $iid;
        }
        $werte = [];
        $bekannt = [];
        foreach ($konten as $kid => $info) {
            foreach ((array)($info['geraete'] ?? []) as $g) {
                $id = (string)($g['id'] ?? '');
                if ($id === '' || isset($bekannt[$id])) {
                    continue;
                }
                $bekannt[$id] = true;
                if (!empty($g['nichtSteuerbar'])) {
                    // Nur anzeigen, ohne „create“: Symcon bietet dann kein Erstellen an (0.52.3, Winbot).
                    $werte[] = [
                        'id'         => $id,
                        'name'       => (string)($g['name'] ?? $id),
                        'modell'     => (string)($g['modell'] ?? ''),
                        'klasse'     => RoboHubModell::klasseText((string)($g['klasse'] ?? '')),
                        'konto'      => (string)($info['anzeige'] ?? ('#' . $kid)),
                        'online'     => RoboHubModell::nichtSteuerbarText((string)$g['nichtSteuerbar']),
                        'instanceID' => $vorhanden[$id] ?? 0,
                    ];
                    continue;
                }
                $klasse = ($g['klasse'] ?? '') === RoboHubModell::KLASSE_MAEHER ? RoboHubModell::KLASSE_MAEHER : RoboHubModell::KLASSE_SAUGER;
                $werte[] = [
                    'id'         => $id,
                    'name'       => (string)($g['name'] ?? $id),
                    'modell'     => (string)($g['modell'] ?? ''),
                    'klasse'     => $klasse === RoboHubModell::KLASSE_MAEHER ? RoboHubText::t('robotic lawn mower') : RoboHubText::t('robot vacuum/mop'),
                    'konto'      => (string)($info['anzeige'] ?? ('#' . $kid)),
                    'online'     => !empty($g['online']) ? 'online' : 'offline',
                    'instanceID' => $vorhanden[$id] ?? 0,
                    // Kette Roboter → Konto (Symcon-Doku Konfigurator, Variante 2): Der Konfigurator
                    // hat keine eigene übergeordnete Instanz, Symcon 9.1 verlangt dann die Kette und
                    // nutzt das vorhandene Konto, dessen Einstellungen passen (Forum 13.10.2026).
                    'create'     => [
                        [
                            'moduleID'      => self::GERAET_GUID,
                            'name'          => (string)($g['name'] ?? $id),
                            'configuration' => ['GeraetID' => $id, 'Modell' => (string)($g['modell'] ?? ''), 'Klasse' => $klasse],
                        ],
                        [
                            'moduleID'      => self::KONTO_GUID,
                            'configuration' => [
                                'Hersteller' => (string)IPS_GetProperty($kid, 'Hersteller'),
                                'Konto'      => (string)IPS_GetProperty($kid, 'Konto'),
                            ],
                        ],
                        // Vollständige physische Kette bis zum I/O (Doku Variante 2). Ohne
                        // Vorgaben: Jeder Client Socket des Kontos passt, das Konto stellt ihn
                        // selbst ein. Fehlt er, gilt die Kette unter 9.1 als unvollständig.
                        ['moduleID' => $this->verbindungsModul($kid), 'configuration' => new stdClass()],
                    ],
                ];
            }
        }
        // Roboter-Instanzen, deren Gerät in keinem Konto (mehr) vorkommt.
        foreach ($vorhanden as $id => $iid) {
            $id = (string)$id;
            if ($id !== '' && !isset($bekannt[$id])) {
                $werte[] = ['id' => $id, 'name' => IPS_GetName($iid), 'modell' => (string)IPS_GetProperty($iid, 'Modell'), 'klasse' => '', 'konto' => '—', 'online' => RoboHubText::t('not found in any account'), 'instanceID' => $iid];
            }
        }
        return $werte;
    }

    private function suchZeile(array $konten): string
    {
        if (count($konten) === 0) {
            return RoboHubText::t('ℹ️ No RoboHub account instance yet — create one with "➕ Create new RoboHub account" and sign in there.');
        }
        $anzahl = 0;
        foreach ($konten as $info) {
            $anzahl += count((array)($info['geraete'] ?? []));
        }
        $ts = $this->ReadAttributeInteger('LetzteSuche');
        return RoboHubText::t('%s%s device(s) found in %s account(s)%s', ($anzahl > 0 ? '✅ ' : '⚠️ '), $anzahl, count($konten), ($ts > 0 ? RoboHubText::t(' (last %s).', date('H:i:s', $ts)) : '.'));
    }

    private function kontenZeile(array $konten): string
    {
        $zeilen = [];
        foreach ($konten as $kid => $info) {
            $n = count((array)($info['geraete'] ?? []));
            $zeilen[] = (empty($info['angemeldet']) ? '⛔ ' : '🔗 ') . ($info['anzeige'] ?? '') . RoboHubText::t(' — instance #%s: ', $kid)
                . (empty($info['angemeldet']) ? RoboHubText::t('not signed in') : RoboHubText::t('%s device(s)', $n));
        }
        return implode("\n", $zeilen);
    }

    protected function robohubModulePrefix(): string
    {
        return 'ROBOCFG';
    }

    protected function robohubPurposeLines(): array
    {
        return [
            'The configurator shows all robot vacuums, mops and lawn mowers from all your RoboHub accounts in one list and creates them with one click — no need to type device ID and model.',
        ];
    }

    protected function robohubDocLines(): array
    {
        return [
            'Requirement: at least one signed-in RoboHub account instance. The configurator itself needs no connection — it collects the robots of all accounts.',
            'Choose a device and click "Create". The new robot connects itself to the account in which it was found.',
            'The trash can behind a row DELETES the robot instance including its variables. Red rows are instances whose device no longer appears in any account.',
            'A newly bought robot appears after "🔎 Search again now" as soon as it is set up in the vendor app.',
        ];
    }

    public function GetConfigurationForm()
    {
        $konten = $this->sammle();
        // Konten, die noch nie eine Liste geladen haben (z. B. nach einem
        // Modul-Neuladen), einmal nachladen — sonst wirkt die Liste leer.
        $nachgeladen = false;
        foreach ($konten as $kid => $info) {
            if (!empty($info['angemeldet']) && (int)($info['stand'] ?? 0) === 0) {
                try {
                    ROBOHUB_GeraeteSuchen($kid);
                    $nachgeladen = true;
                } catch (Throwable $e) {
                    // Fehler zeigt die Konten-Zeile.
                }
            }
        }
        if ($nachgeladen) {
            $konten = $this->sammle();
            $this->WriteAttributeInteger('LetzteSuche', time());
        }

        $panel = [
            'type' => 'ExpansionPanel', 'expanded' => true,
            'caption' => '🤖  Robots of all accounts',
            'items' => [
                ['type' => 'RowLayout', 'items' => [
                    ['type' => 'Button', 'caption' => '🔎 Search again now', 'onClick' => 'echo ROBOCFG_Suchen($id);'],
                    ['type' => 'Button', 'caption' => '➕ Create new RoboHub account', 'onClick' => 'echo ROBOCFG_KontoAnlegen($id);'],
                ]],
                ['type' => 'Label', 'name' => 'SuchZeile', 'caption' => $this->suchZeile($konten)],
                [
                    'type' => 'Configurator', 'name' => 'Geraete', 'caption' => 'Devices',
                    'rowCount' => 8, 'add' => false, 'delete' => true,
                    'columns' => [
                        ['caption' => 'Name', 'name' => 'name', 'width' => 'auto'],
                        ['caption' => 'Type', 'name' => 'klasse', 'width' => '180px'],
                        ['caption' => 'Account', 'name' => 'konto', 'width' => '260px'],
                        ['caption' => 'Model', 'name' => 'modell', 'width' => '200px'],
                        ['caption' => 'Reachable', 'name' => 'online', 'width' => '170px'],
                    ],
                    'values' => $this->listenWerte($konten),
                ],
                ['type' => 'ExpansionPanel', 'expanded' => false, 'caption' => 'Accounts in detail', 'items' => [
                    ['type' => 'Label', 'name' => 'KontenZeile', 'caption' => count($konten) > 0 ? $this->kontenZeile($konten) : 'ℹ️ No accounts.'],
                ]],
            ],
        ];
        return $this->robohubBuildForm([$panel], [], [['code' => 102, 'icon' => 'active', 'caption' => 'Ready']]);
    }
}
