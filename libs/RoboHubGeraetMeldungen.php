<?php

declare(strict_types=1);

/**
 * Roboter-Instanz, Teil „Meldungen“: Fehlermeldungen an Visualisierungen (Push, Benachrichtigung) und ihr Panel.
 * ROBO_MeldungTesten bleibt in module.php. Gehört zu RoboHubGeraet.
 */
trait RoboHubGeraetMeldungen
{
    // -----------------------------------------------------------------
    // Fehlermeldungen an Visualisierungen
    // -----------------------------------------------------------------

    /** Steht im Fehlerfeld ein echter Fehler? (Logik wie die rote Zeile der Kachel.) */
    private static function istFehler(string $text): bool
    {
        return $text !== '' && $text !== 'kein Fehler' && $text !== RoboHubText::t('no error');
    }

    /**
     * Neuer Fehler → einmal an alle Meldeziele. Derselbe Fehler meldet sich nicht bei jedem Abruf erneut;
     * erst wenn er weg war (oder ein anderer kommt), gibt es wieder eine Meldung.
     */
    private function fehlerMelden(string $fehler): void
    {
        if (!self::istFehler($fehler)) {
            if ($this->ReadAttributeString('GemeldeterFehler') !== '') {
                $this->WriteAttributeString('GemeldeterFehler', '');
            }
            return;
        }
        if ($fehler === $this->ReadAttributeString('GemeldeterFehler')) {
            return;
        }
        $this->WriteAttributeString('GemeldeterFehler', $fehler);
        if ($this->meldeziele() !== []) {
            $this->meldungSenden(IPS_GetName($this->InstanceID), RoboHubText::t('Error: %s', $fehler));
        }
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
}
