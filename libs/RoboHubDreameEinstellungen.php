<?php

declare(strict_types=1);

/**
 * Dreame/MOVA-Treiber, Teil „Einstellungen“: Zeitpläne (Sauger 8.2, Mäher über 2.50), Nicht stören und Lautstärke,
 * Einstellungen schreiben. Gehört zu RoboHubDreame (Konstanten stehen dort; Traits kennen erst ab PHP 8.2 eigene).
 */
trait RoboHubDreameEinstellungen
{
    // Zeitpläne (Sauger 8.2)
    // -----------------------------------------------------------------

    /**
     * 8.2 → Liste der Termine. Format je Termin (durch „;" getrennt, Felder durch „-"):
     * 0 ID, 1 Zustand (0 aus, 1/2 an, 3 ungültig — Tasshack), 2 Uhrzeit, 3 Wochentage
     * (7 Zeichen, Index 0 = Sonntag — ioBroker), 4 „0" = einmalig (Tasshack), 5 Karte,
     * 6–8 je nach Art (ioBroker detectScheduleType): Räume (Feld 8 = Wörter je Raum,
     * Bits 0–7 Raum, 8–11 Durchgänge, 16–19 Saugstufe, 20–23 Modus), Alle Räume
     * (Feld 7: Bits 4–7 Modus, 24–27 Saugstufe, 28–31 Durchgänge), Kurzbefehl (Feld 7 / 256).
     */
    public static function zeitplaeneLesen(string $text): array
    {
        $termine = [];
        foreach (explode(';', $text) as $teil) {
            $f = explode('-', trim($teil));
            if (count($f) < 9 || !ctype_digit($f[0]) || !preg_match('/^\d{1,2}:\d{2}$/', $f[2])) {
                continue;
            }
            $maske = str_pad($f[3], 7, '0', STR_PAD_LEFT);
            $tage = [];
            foreach ([1 => 'Mo', 2 => 'Di', 3 => 'Mi', 4 => 'Do', 5 => 'Fr', 6 => 'Sa', 0 => 'So'] as $i => $tag) {
                if (($maske[$i] ?? '0') === '1') {
                    $tage[] = $tag;
                }
            }
            $t = [
                'id'        => (int)$f[0],
                'an'        => in_array($f[1], ['1', '2'], true),
                'ungueltig' => $f[1] === '3',
                'zeit'      => $f[2],
                'tage'      => $tage,
                'einmalig'  => $f[4] === '0',
                'art'       => 'unbekannt',
            ];
            if ($f[7] === '0' && $f[8] !== '0') {
                $t['art'] = 'raeume';
                $t['raeume'] = [];
                foreach (explode(',', $f[8]) as $wort) {
                    $w = (int)$wort;
                    $t['raeume'][] = ['id' => $w & 0xFF, 'durchgaenge' => ($w >> 8) & 0xF,
                        'saugstufe' => self::TERMIN_SAUGSTUFE[($w >> 16) & 0xF] ?? null, 'modus' => self::TERMIN_MODUS_RAUM[($w >> 20) & 0xF] ?? null];
                }
            } elseif ($f[7] !== '0' && $f[8] === '0' && $f[6] === '0') {
                $t['art'] = 'kurzbefehl';
                $t['kurzbefehl'] = ((int)$f[7]) >> 8;
            } elseif ($f[7] !== '0' && $f[8] === '0') {
                $w = (int)$f[7];
                $t['art'] = 'alle';
                $t['modus'] = self::TERMIN_MODUS_ALLE[($w >> 4) & 0xF] ?? null;
                $t['saugstufe'] = self::TERMIN_SAUGSTUFE[($w >> 24) & 0xF] ?? null;
                $t['durchgaenge'] = ($w >> 28) & 0xF;
            }
            $termine[] = $t;
        }
        usort($termine, function (array $a, array $b): int {
            return strcmp(str_pad($a['zeit'], 5, '0', STR_PAD_LEFT), str_pad($b['zeit'], 5, '0', STR_PAD_LEFT)) ?: ($a['id'] <=> $b['id']);
        });
        return $termine;
    }

    /** Rückgabe [Termine, Rohtext]; Fehler einzelner Plätze werden übergangen. */
    private function maeherZeitplaene(array $buendel, string $did): array
    {
        $termine = [];
        $roh = [];
        $protokoll = [];      // je Platz/Generation die Antwort — für „📋 Rohdaten", falls nichts gefunden wird
        foreach ([-1, 0, 1] as $platz) {
            // MOVA (LiDAX, Live-Befund 12.10.2026: SCHDIV2/3 → r 3) nutzt Tabellen:
            // SCHDI je Kartenplatz, dann SCHDC je Termin (EvotecIT read_tables).
            if ($platz >= 0) {
                try {
                    $termine = array_merge($termine, $this->maeherPlanTabellen($buendel, $did, $platz, $roh));
                    $protokoll[] = 'Platz ' . $platz . ' Tabellen: gelesen';
                    continue;
                } catch (RoboHubFehler $e) {
                    if ($e->anmeldungNoetig || $e->warteSekunden > 0) {
                        throw $e;
                    }
                    $protokoll[] = 'Platz ' . $platz . ' Tabellen: ' . $e->getMessage();
                }
            }
            foreach ([2, 3] as $gen) {
                try {
                    $info = $this->maeherKanal($buendel, $did, ['m' => 'g', 't' => 'SCHDIV' . $gen, 'd' => ['i' => $platz]]);
                } catch (RoboHubFehler $e) {
                    if ($e->anmeldungNoetig || $e->warteSekunden > 0) {
                        throw $e;
                    }
                    $protokoll[] = 'Platz ' . $platz . ' V' . $gen . ': ' . $e->getMessage();
                    continue;
                }
                $protokoll[] = 'Platz ' . $platz . ' V' . $gen . ': ' . substr((string)json_encode($info), 0, 200);
                if (!is_array($info) || !isset($info['l'], $info['v'])) {
                    continue;
                }
                $laenge = (int)$info['l'];
                $version = (int)$info['v'];
                if ($laenge <= 0 || $version === 0xFFFF) {
                    break;                                  // Platz leer
                }
                $text = '';
                for ($versatz = 0, $runde = 0; strlen($text) < $laenge && $runde < 60; $runde++) {
                    $stueck = $this->maeherKanal($buendel, $did, ['m' => 'g', 't' => 'SCHDDV' . $gen, 'd' => ['s' => strlen($text), 'l' => min(100, $laenge - strlen($text)), 'v' => $version]]);
                    $teil = is_array($stueck) ? (string)($stueck['d'] ?? '') : '';
                    if ($teil === '') {
                        break;
                    }
                    $text .= $teil;
                }
                if (strlen($text) !== $laenge) {
                    $this->dbg('Zeitpläne', 'Platz ' . $platz . ' unvollständig (' . strlen($text) . '/' . $laenge . ').');
                    break;
                }
                $roh[] = $text;
                foreach (self::maeherPlaeneLesen($text) as $t) {
                    $t['platz'] = $platz;
                    $termine[] = $t;
                }
                break;
            }
        }
        return [$termine, $roh !== [] ? implode("\n", $roh) : implode("\n", $protokoll)];
    }

    /**
     * Tabellenform (EvotecIT schedule_tables.py): SCHDI [2·Platz, 2·Platz+1] →
     * [[Tabellen-ID, an, ?, Name, [[Termin-ID, Version], …]], …]; je Termin
     * SCHDC [Tabellen-ID, Termin-ID] → [Termin-ID, an, Art, Start-Minute, [Tage 0=So], [Zonen]].
     * Nur Startzeit, kein Ende. Ausgeschaltete Termine lässt EvotecIT weg — hier auch.
     */
    private function maeherPlanTabellen(array $buendel, string $did, int $platz, array &$roh): array
    {
        $tabellen = $this->maeherKanal($buendel, $did, ['m' => 'g', 't' => 'SCHDI', 'd' => [2 * $platz, 2 * $platz + 1]]);
        if (!is_array($tabellen)) {
            throw new RoboHubFehler(RoboHubText::t('Mowing plan table without list.'));
        }
        $roh[] = 'SCHDI ' . $platz . ': ' . json_encode($tabellen, JSON_UNESCAPED_UNICODE);
        $termine = [];
        foreach ($tabellen as $t) {
            if (!is_array($t) || count($t) < 5 || !is_array($t[4])) {
                continue;
            }
            // Leere Platzhalter (kein Name, keine Termine) stehen in jeder Tabelle — LiDAX
            // meldet 4 Tabellen, belegt ist eine (Live-Befund 12.10.2026). Nicht anzeigen.
            if ($t[4] === [] && trim((string)$t[3]) === '') {
                continue;
            }
            $eintraege = [];
            foreach ($t[4] as $ref) {
                if (!is_array($ref) || !isset($ref[0])) {
                    continue;
                }
                try {
                    $termin = $this->maeherKanal($buendel, $did, ['m' => 'g', 't' => 'SCHDC', 'd' => [(int)$t[0], (int)$ref[0]]]);
                } catch (RoboHubFehler $e) {
                    if ($e->anmeldungNoetig || $e->warteSekunden > 0) {
                        throw $e;
                    }
                    continue;
                }
                $roh[] = 'SCHDC ' . (int)$t[0] . '/' . (int)$ref[0] . ': ' . json_encode($termin);
                $eintraege = array_merge($eintraege, self::maeherTabellenTermin($termin));
            }
            usort($eintraege, function (array $a, array $b): int {
                return (($a['tagNr'] + 6) % 7) <=> (($b['tagNr'] + 6) % 7) ?: strcmp($a['von'], $b['von']);
            });
            $tage = [];
            foreach ($eintraege as $e) {
                $tage[$e['tag']] = true;
            }
            $termine[] = [
                // id = Tabellennummer (eindeutig über alle Karten), nummer = Plan auf dieser Karte.
                'id' => (int)$t[0], 'nummer' => (int)$t[0] - 2 * $platz, 'an' => (int)$t[1] === 1, 'ungueltig' => false,
                'name' => (string)$t[3], 'art' => 'maeher', 'tage' => array_keys($tage), 'einmalig' => false,
                'zeit' => $eintraege[0]['von'] ?? '', 'eintraege' => $eintraege, 'platz' => $platz, 'tabelle' => (int)$t[0],
            ];
        }
        return $termine;
    }

    /**
     * Mäh-Plan (Tabelle) ein-/ausschalten wie EvotecIT plan_table_enabled:
     * nur bei ruhendem Mäher (Station/bereit — EvotecIT schedule_write_block_reason),
     * Einschalten nur mit mindestens einem aktiven Termin, Befehl
     * {"m":"s","t":"SCHDS","d":[Tabelle, 1/0]}, danach die Schalter beider Tabellen des
     * Kartenplatzes neu lesen — Einschalten kann den Nachbarplan ausschalten.
     */
    private function maehPlanSchalten(array $buendel, string $did, string $modell, int $tabelle, bool $an): string
    {
        if ($tabelle < 0) {
            throw new RoboHubFehler(RoboHubText::t('Unknown mowing plan.'));
        }
        $p = $this->leseProperties($buendel, $did, [[2, 1]]);
        $zustand = $this->normalisiereMaeher($p, $modell)['werte']['Zustand'] ?? RoboHubModell::ZUSTAND_UNBEKANNT;
        if (!in_array($zustand, [RoboHubModell::ZUSTAND_BEREIT, RoboHubModell::ZUSTAND_LAEDT, RoboHubModell::ZUSTAND_GELADEN], true)) {
            throw new RoboHubFehler(RoboHubText::t('Mowing plans can only be switched while the mower is idle (in the station or ready) — please finish the running task first.'));
        }
        $platz = intdiv($tabelle, 2);
        $vorher = $this->maeherKanal($buendel, $did, ['m' => 'g', 't' => 'SCHDI', 'd' => [2 * $platz, 2 * $platz + 1]]);
        $ziel = null;
        foreach ((array)$vorher as $t) {
            if (is_array($t) && (int)($t[0] ?? -1) === $tabelle) {
                $ziel = $t;
            }
        }
        if ($ziel === null) {
            throw new RoboHubFehler(RoboHubText::t('The mower does not report this mowing plan (anymore).'));
        }
        if ($an) {
            $aktiv = false;
            foreach ((array)($ziel[4] ?? []) as $ref) {
                $termin = $this->maeherKanal($buendel, $did, ['m' => 'g', 't' => 'SCHDC', 'd' => [$tabelle, (int)($ref[0] ?? -1)]]);
                if (self::maeherTabellenTermin($termin) !== []) {
                    $aktiv = true;
                    break;
                }
            }
            if (!$aktiv) {
                throw new RoboHubFehler(RoboHubText::t('A mowing plan without an active appointment cannot be switched on.'));
            }
        }
        $this->maeherKanal($buendel, $did, ['m' => 's', 't' => 'SCHDS', 'd' => [$tabelle, $an ? 1 : 0]]);
        $nachher = $this->maeherKanal($buendel, $did, ['m' => 'g', 't' => 'SCHDI', 'd' => [2 * $platz, 2 * $platz + 1]]);
        foreach ((array)$nachher as $t) {
            if (is_array($t) && (int)($t[0] ?? -1) === $tabelle && (int)($t[1] ?? -1) === ($an ? 1 : 0)) {
                return RoboHubText::t('Mowing plan %s.', ($an ? RoboHubText::t('switched on') : RoboHubText::t('switched off')));
            }
        }
        throw new RoboHubFehler(RoboHubText::t('The mower did not confirm the switch — please check in the app.'));
    }

    /** SCHDC-Antwort → Einträge je Wochentag (leer, wenn der Termin aus ist). */
    public static function maeherTabellenTermin($v): array
    {
        if (!is_array($v) || count($v) < 6 || (int)$v[1] !== 1 || !is_array($v[4]) || !is_array($v[5])) {
            return [];
        }
        $art = ((int)$v[2]) % 8;
        $start = (int)$v[3];
        if ($start < 0 || $start >= 1440) {
            return [];
        }
        $aus = [];
        foreach ($v[4] as $tag) {
            $tag = (int)$tag;
            if (!isset(self::MAEHER_TAGE[$tag])) {
                continue;
            }
            $aus[] = ['tagNr' => $tag, 'tag' => RoboHubText::wert(self::MAEHER_TAGE[$tag]), 'art' => self::MAEHER_PLANART[$art] ?? 'unbekannt',
                'von' => sprintf('%02d:%02d', intdiv($start, 60), $start % 60), 'bis' => null,
                'zonen' => $art === 1 ? array_map('intval', $v[5]) : []];
        }
        return $aus;
    }

    /** Antwort-„d" einer Konfigurationskanal-Abfrage (2.50), r ≠ 0 = Fehler. */
    private function maeherKanal(array $buendel, string $did, array $anfrage)
    {
        $out = $this->aktion($buendel, $did, 2, 50, [$anfrage]);
        $erstes = $out['out'][0] ?? null;
        if (is_string($erstes)) {
            $erstes = json_decode($erstes, true);
        }
        if (!is_array($erstes) || (isset($erstes['r']) && (int)$erstes['r'] !== 0)) {
            throw new RoboHubFehler(RoboHubText::t('Mower rejects %s (%s).', $anfrage['t'], substr((string)json_encode($out['out'] ?? $out), 0, 160)));
        }
        return $erstes['d'] ?? null;
    }

    /** Zeitplan-Dokument → Termine (je Plan einer, mit Einträgen je Wochentag). */
    public static function maeherPlaeneLesen(string $text): array
    {
        $j = json_decode($text, true);
        $termine = [];
        foreach ((array)($j['d'] ?? []) as $plan) {
            if (!is_array($plan) || !isset($plan[0])) {
                continue;
            }
            $eintraege = [];
            $b64 = (string)($plan[3] ?? '');
            $daten = $b64 === '' ? '' : base64_decode($b64, true);
            if (is_string($daten) && $daten !== '') {
                $eintraege = self::maeherTermineLesen(array_values(unpack('C*', $daten)));
            }
            $tage = [];
            foreach ([1, 2, 3, 4, 5, 6, 0] as $i) {
                foreach ($eintraege as $e) {
                    if ($e['tagNr'] === $i) {
                        $tage[] = RoboHubText::wert(self::MAEHER_TAGE[$i]);
                        break;
                    }
                }
            }
            $termine[] = [
                'id' => (int)$plan[0], 'an' => (int)($plan[1] ?? 0) === 1, 'ungueltig' => false,
                'name' => (string)($plan[2] ?? ''), 'art' => 'maeher', 'tage' => $tage, 'einmalig' => false,
                'zeit' => $eintraege[0]['von'] ?? '', 'eintraege' => $eintraege,
            ];
        }
        return $termine;
    }

    /**
     * Termin-Bytes (EvotecIT _decode_schedule_task_data): je Termin 7 Byte Kopf —
     * Byte 0 hohe 4 Bit Wochentag (0 = So), niedrige Art (≥ 8 = wiederkehrend, Rest
     * mod 8: 0 alles, 1 Zonen, 2 Kante, 3 Patrouille); Start 12 Bit (Byte 1 + untere 4 von 2),
     * Ende 12 Bit (obere 4 von 2 + Byte 3), tatsächliches Ende 12 Bit (Byte 4/5),
     * Anzahl Zonen-Bytes 12 Bit (obere 4 von 5 + Byte 6), dann die Zonen.
     * Gerahmte Form (beginnt mit 0xAA, endet je Termin mit 0xED): nur Start.
     */
    private static function maeherTermineLesen(array $b): array
    {
        $aus = [];
        $minuten = function (int $m): string { return sprintf('%02d:%02d', intdiv($m, 60), $m % 60); };
        $i = 0;
        $n = count($b);
        if ($n > 0 && $b[0] === 0xAA) {
            while ($i + 7 <= $n && $b[$i] === 0xAA) {
                $laenge = $b[$i + 1];
                if ($laenge < 7 || $i + $laenge > $n) {
                    break;
                }
                $tag = $b[$i + 2] >> 4;
                $art = ($b[$i + 2] & 0x0F) % 8;
                $start = (($b[$i + 4] & 0x0F) << 8) | $b[$i + 3];
                $aus[] = ['tagNr' => $tag, 'tag' => RoboHubText::wert(self::MAEHER_TAGE[$tag] ?? '?'), 'art' => self::MAEHER_PLANART[$art] ?? 'unbekannt',
                    'von' => $minuten($start), 'bis' => null, 'zonen' => $art === 1 ? array_slice($b, $i + 6, $laenge - 7) : []];
                $i += $laenge;
            }
            return $aus;
        }
        while ($i + 7 <= $n) {
            $tag = $b[$i] >> 4;
            $art = ($b[$i] & 0x0F) % 8;
            $start = (($b[$i + 2] & 0x0F) << 8) | $b[$i + 1];
            $ende = ($b[$i + 3] << 4) | ($b[$i + 2] >> 4);
            $anzahl = ($b[$i + 6] << 4) | ($b[$i + 5] >> 4);
            if ($i + 7 + $anzahl > $n || $start >= 1440 || $ende >= 1440 || !isset(self::MAEHER_TAGE[$tag])) {
                break;
            }
            $aus[] = ['tagNr' => $tag, 'tag' => RoboHubText::wert(self::MAEHER_TAGE[$tag]), 'art' => self::MAEHER_PLANART[$art] ?? 'unbekannt',
                'von' => $minuten($start), 'bis' => $minuten($ende), 'zonen' => $art === 1 ? array_slice($b, $i + 7, $anzahl) : []];
            $i += 7 + $anzahl;
        }
        return $aus;
    }

    /** Termin ein-/ausschalten: 8.2 frisch lesen, nur Feld 1 dieses Termins ändern (ioBroker-Toggle). */
    private function zeitplanSchalten(array $buendel, string $did, int $id, bool $an): string
    {
        $p = $this->leseProperties($buendel, $did, [[8, 2]]);
        if (!isset($p['8.2']) || !is_string($p['8.2'])) {
            throw new RoboHubFehler(RoboHubText::t('The robot\'s schedules cannot be read — nothing changed.'));
        }
        $teile = explode(';', $p['8.2']);
        $gefunden = false;
        foreach ($teile as $i => $teil) {
            $f = explode('-', $teil);
            if (count($f) < 9 || $f[0] !== (string)$id) {
                continue;
            }
            if ($f[1] === '3') {
                throw new RoboHubFehler(RoboHubText::t('This schedule is invalid (e.g. map changed) — please check in the vendor app.'));
            }
            $f[1] = $an ? '1' : '0';
            $teile[$i] = implode('-', $f);
            $gefunden = true;
        }
        if (!$gefunden) {
            throw new RoboHubFehler(RoboHubText::t('Schedule %s does not exist (anymore) on the robot.', $id));
        }
        $this->setzeProperty($buendel, $did, 8, 2, implode(';', $teile));
        return RoboHubText::t('Schedule %s.', ($an ? RoboHubText::t('switched on') : RoboHubText::t('switched off')));
    }

    // -----------------------------------------------------------------
    // Nicht stören / Lautstärke
    // -----------------------------------------------------------------

    /**
     * Sauger: [an, von, bis] oder null. Neuere Geräte (Tasshack-Fähigkeit
     * „dnd_task") führen Zeitfenster als JSON-Liste in 5.4
     * ([{"id","en","st","et","wk","ss"}]); maßgeblich ist wie bei Tasshack
     * das erste Fenster nach Startzeit. Ältere Geräte: 5.1/5.2/5.3.
     */
    private static function nichtStoerenLesen(array $p): ?array
    {
        if (array_key_exists('5.4', $p) && is_string($p['5.4'])) {
            $fenster = self::dndFenster($p['5.4']);
            if ($fenster === []) {
                return [false, self::DND_VON, self::DND_BIS];
            }
            $f = $fenster[0];
            return [!empty($f['en']), (string)($f['st'] ?? self::DND_VON), (string)($f['et'] ?? self::DND_BIS)];
        }
        if (!isset($p['5.1'])) {
            return null;
        }
        return [(bool)$p['5.1'], is_string($p['5.2'] ?? null) ? $p['5.2'] : self::DND_VON, is_string($p['5.3'] ?? null) ? $p['5.3'] : self::DND_BIS];
    }

    /** 5.4 → Liste der Zeitfenster, sortiert wie Tasshack (Startzeit, bei Gleichstand höhere id zuerst). */
    private static function dndFenster(string $json): array
    {
        $liste = json_decode($json, true);
        if (!is_array($liste)) {
            return [];
        }
        $liste = array_values(array_filter($liste, 'is_array'));
        usort($liste, function (array $a, array $b): int {
            $sa = (int)str_replace(':', '', (string)($a['st'] ?? '0'));
            $sb = (int)str_replace(':', '', (string)($b['st'] ?? '0'));
            return $sa <=> $sb ?: ((int)($b['id'] ?? 0) <=> (int)($a['id'] ?? 0));
        });
        return $liste;
    }

    private static function minutenZuUhrzeit($min): string
    {
        $m = ((int)$min % 1440 + 1440) % 1440;
        return sprintf('%02d:%02d', intdiv($m, 60), $m % 60);
    }

    private static function uhrzeitZuMinuten(string $t): int
    {
        [$h, $m] = array_map('intval', explode(':', $t));
        return $h * 60 + $m;
    }

    /**
     * Mäher-Einstellungen über den Konfigurationskanal (2.50, {"m":"g","t":"CFG"},
     * ioBroker docs/mower-protocol.md): DND = [an, Start-Minute, End-Minute],
     * VOL = Lautstärke 0–100.
     */
    private function maeherKonfiguration(array $buendel, string $did): array
    {
        $out = $this->aktion($buendel, $did, 2, 50, [['m' => 'g', 't' => 'CFG']]);
        $erstes = $out['out'][0] ?? null;
        if (is_string($erstes)) {
            $erstes = json_decode($erstes, true);
        }
        return is_array($erstes['d'] ?? null) ? $erstes['d'] : [];
    }

    private function maeherEinstellungen(array $buendel, string $did): array
    {
        try {
            $cfg = $this->maeherKonfiguration($buendel, $did);
        } catch (RoboHubFehler $e) {
            if ($e->anmeldungNoetig || $e->warteSekunden > 0) {
                throw $e;
            }
            return [];
        }
        $w = [];
        if (is_array($cfg['DND'] ?? null) && count($cfg['DND']) >= 3) {
            $w['NichtStoeren'] = !empty($cfg['DND'][0]);
            $w['NichtStoerenVon'] = self::minutenZuUhrzeit($cfg['DND'][1]);
            $w['NichtStoerenBis'] = self::minutenZuUhrzeit($cfg['DND'][2]);
        }
        if (isset($cfg['VOL']) && is_numeric($cfg['VOL'])) {
            $w['Lautstaerke'] = (int)$cfg['VOL'];
        }
        return $w;
    }

    /** Neue Einstellung prüfen: Uhrzeit „HH:MM", Lautstärke 0–100, Nicht stören bool. */
    private static function pruefeEinstellung(string $feld, $wert)
    {
        if ($feld === 'Lautstaerke') {
            if (!is_numeric($wert) || (int)$wert < 0 || (int)$wert > 100) {
                throw new RoboHubFehler(RoboHubText::t('Volume must be between 0 and 100 %.'));
            }
            return (int)$wert;
        }
        if ($feld === 'NichtStoeren') {
            return (bool)$wert;
        }
        if ($feld === 'NichtStoerenVon' || $feld === 'NichtStoerenBis') {
            $t = trim((string)$wert);
            if (!RoboHubModell::istUhrzeit($t)) {
                throw new RoboHubFehler(RoboHubText::t('Please enter the time as HH:MM (e.g. 22:00), not "%s".', $t));
            }
            return $t;
        }
        throw new RoboHubFehler(RoboHubText::t('Setting "%s" is not writable.', $feld));
    }

    /** Setzt NichtStoeren/NichtStoerenVon/NichtStoerenBis/Lautstaerke. */
    private function einstellung(array $buendel, string $did, bool $maeher, string $feld, $wert): string
    {
        $wert = self::pruefeEinstellung($feld, $wert);
        if ($feld === 'Lautstaerke') {
            if ($maeher) {
                $this->aktion($buendel, $did, 2, 50, [['m' => 's', 't' => 'VOL', 'd' => ['value' => $wert]]]);
            } else {
                $this->setzeProperty($buendel, $did, 7, 1, $wert);
            }
            return RoboHubText::t('Volume sent.');
        }

        // Nicht stören: aktuellen Stand lesen, nur das eine Feld ändern, alles zurückschreiben.
        if ($maeher) {
            $cfg = $this->maeherKonfiguration($buendel, $did);
            if (!is_array($cfg['DND'] ?? null) || count($cfg['DND']) < 3) {
                throw new RoboHubFehler(RoboHubText::t('The mower\'s do-not-disturb setting cannot be read — nothing changed.'));
            }
            $an = !empty($cfg['DND'][0]);
            $von = self::minutenZuUhrzeit($cfg['DND'][1]);
            $bis = self::minutenZuUhrzeit($cfg['DND'][2]);
        } else {
            $p = $this->leseProperties($buendel, $did, [[5, 1], [5, 2], [5, 3], [5, 4]]);
            $stand = self::nichtStoerenLesen($p);
            if ($stand === null) {
                throw new RoboHubFehler(RoboHubText::t('The robot\'s do-not-disturb setting cannot be read — nothing changed.'));
            }
            [$an, $von, $bis] = $stand;
        }
        if ($feld === 'NichtStoeren') {
            $an = $wert;
        } elseif ($feld === 'NichtStoerenVon') {
            $von = $wert;
        } else {
            $bis = $wert;
        }
        if ($von === $bis) {
            throw new RoboHubFehler(RoboHubText::t('Start and end of "Do not disturb" must not be the same.'));
        }

        if ($maeher) {
            $this->aktion($buendel, $did, 2, 50, [['m' => 's', 't' => 'DND', 'd' => ['value' => $an ? 1 : 0, 'time' => [self::uhrzeitZuMinuten($von), self::uhrzeitZuMinuten($bis)]]]]);
        } elseif (array_key_exists('5.4', $p) && is_string($p['5.4'])) {
            // Wie Tasshack set_dnd_tasks: erstes Fenster ändern (oder anlegen),
            // weitere Fenster unverändert mitschicken.
            $fenster = self::dndFenster($p['5.4']);
            if ($fenster === []) {
                $fenster[] = ['id' => 1, 'en' => $an, 'st' => $von, 'et' => $bis, 'wk' => 127, 'ss' => 0];
            } else {
                $fenster[0]['en'] = $an;
                $fenster[0]['st'] = $von;
                $fenster[0]['et'] = $bis;
            }
            $this->setzeProperty($buendel, $did, 5, 4, (string)json_encode($fenster, JSON_UNESCAPED_SLASHES));
        } elseif ($feld === 'NichtStoeren') {
            $this->setzeProperty($buendel, $did, 5, 1, $an);
        } else {
            $this->setzeProperty($buendel, $did, 5, $feld === 'NichtStoerenVon' ? 2 : 3, $wert);
        }
        return RoboHubText::t('"Do not disturb" sent.');
    }
}
