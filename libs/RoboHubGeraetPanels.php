<?php

declare(strict_types=1);

/**
 * Roboter-Instanz, Teil „Formular“: die Fachpanels des Konfigurationsformulars (Gerät, Räume, Zeitpläne,
 * Verbrauchsteile, Kachel, Technik). Gehört zu RoboHubGeraet.
 */
trait RoboHubGeraetPanels
{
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
                ['type' => 'CheckBox', 'name' => 'KachelStation', 'caption' => 'Station (state, containers, error, settings, parts, buttons)'],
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
                // Textfelder statt Label: Symcon-Formulare haben keinen Kopierknopf, aus einem Textfeld lässt sich die
                // Adresse aber markieren und kopieren (Dietmar 20.12.2026). Ohne name → keine Eigenschaft, wird nicht gespeichert.
                ['type' => 'ValidationTextBox', 'caption' => '👁 Address for display only (select and copy)', 'value' => $this->webAdresse(false), 'width' => '700px'],
                ['type' => 'CheckBox', 'name' => 'WebBedienung', 'caption' => 'Allow control via the standalone page (only with key in the address)'],
                ['type' => 'ValidationTextBox', 'caption' => '🔑 Address with control (select and copy; works once the option above is applied)', 'value' => $this->webAdresse(true), 'width' => '700px'],
                ['type' => 'Button', 'caption' => '🔑 Create new key', 'onClick' => 'echo ROBO_NeuerWebSchluessel($id);'],
                ['type' => 'Label', 'caption' => '⚠️ The standalone page can be reached without Symcon sign-in. Anyone who knows the address with key can start the robot — do not share the address. Alternatively bind the variables "Command" and "Clean room" directly as switches in IPSView; then the IPSView sign-in applies.'],
            ],
        ];
    }

    // -----------------------------------------------------------------
    // Formular
    // -----------------------------------------------------------------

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

        return [
            'type' => 'ExpansionPanel', 'expanded' => true,
            'caption' => '🤖  Device',
            'items' => [
                ['type' => 'CheckBox', 'name' => 'Deaktiviert', 'caption' => '🔌 Deactivate this robot (no polling, no commands; account and other robots keep running)'],
                ['type' => 'Label', 'caption' => RoboHubText::t('🔗 %s%s%s (taken over from the configurator)', $klasse, ($this->ReadPropertyString('Modell') !== '' ? RoboHubText::t(', model %s', $this->ReadPropertyString('Modell')) : ''), ($this->ReadPropertyString('GeraetID') !== '' ? RoboHubText::t(', device ID %s', $this->ReadPropertyString('GeraetID')) : ''))],
                $this->kontoZeile(),
                ['type' => 'Label', 'name' => 'AbrufZeile', 'caption' => $zeile],
                ['type' => 'NumberSpinner', 'name' => 'Intervall', 'caption' => 'Poll every', 'suffix' => ' s', 'minimum' => 30, 'maximum' => 3600],
                ['type' => 'Label', 'caption' => RoboHubText::t('While the robot is working, RoboHub automatically polls every %s s — unless real-time messages arrive (account instance). Shorter intervals load the vendor cloud, which imposes a lockout period after too many requests.', self::TAKT_AKTIV_S)],
                ['type' => 'Label', 'caption' => $this->ReadAttributeInteger('LetzteEchtzeit') > 0 ? RoboHubText::t('⚡ Last real-time message %s.', date('d.m.Y H:i:s', $this->ReadAttributeInteger('LetzteEchtzeit'))) : 'ℹ️ No real-time message received yet.'],
                ['type' => 'Label', 'caption' => $raumZeile],
                ['type' => 'RowLayout', 'items' => [
                    ['type' => 'Button', 'caption' => '🔄 Update now', 'onClick' => 'echo ROBO_Aktualisieren($id);'],
                    ['type' => 'Button', 'caption' => '📍 Locate', 'onClick' => 'echo ROBO_Orten($id);'],
                    ['type' => 'Button', 'caption' => '🗺️ Reload rooms', 'onClick' => 'echo ROBO_RaeumeLaden($id);'],
                    ['type' => 'Button', 'caption' => '📋 Show raw data', 'onClick' => 'echo ROBO_Rohdaten($id);'],
                ]],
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

    /** Nur bei OpenNeato: Die Variable „Firmware-Update" gibt es sonst nicht. */
    private function firmwarePanel(): ?array
    {
        $stand = (string)$this->wert('FirmwareUpdate');
        if ($stand === '') {
            return null;
        }
        $neu = $stand !== RoboHubText::t('up to date');
        return ['type' => 'ExpansionPanel', 'expanded' => $neu, 'caption' => '⬆️  Firmware (OpenNeato)', 'items' => [
            ['type' => 'Label', 'caption' => RoboHubText::t('Installed: %s — %s', (string)$this->wert('Firmware'), $stand)],
            ['type' => 'Label', 'caption' => 'RoboHub downloads the version published by the OpenNeato project from GitHub, checks it against the published checksum and transfers it to the board. If the transfer breaks off, the previous version keeps running. Your settings stay. The robot must stand idle in its dock.'],
            ['type' => 'Button', 'caption' => '⬆️ Install update now', 'enabled' => $neu, 'width' => '420px',
                'confirm' => 'Install the new OpenNeato version now? This takes 1 to 5 minutes; the robot cannot be controlled during that time.',
                'onClick' => 'echo ROBO_FirmwareAktualisieren($id);'],
        ]];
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
}
