# RoboHub — Hinweise für die Arbeit an diesem Repository

## Einordnung

- **Eigenständiges DG65-Modul** (wie WarnHub), weder NRG-Stack noch DG65 Toolkit — Dietmars
  Entscheidung 11.10.2026. `library.json→name` = „RoboHub". Übernimmt trotzdem alle
  handwerklichen Verbund-Konventionen aus `/Users/dietmar/Nextcloud/Claude/SUITE.md`
  (Formular-Optik, Lizenz-Panel, Rückmeldungspflicht, Store-Checkliste, Stolpersteine).
- **Generischer Hub** (Dietmars Entscheidung 11.10.2026): herstellerneutrales Modell
  (`libs/RoboHubModell.php`), Hersteller als Treiber (`RoboHubTreiber`). Erster Treiber:
  Dreame + MOVA (`libs/RoboHubDreame.php`). Neue Hersteller = neuer Treiber + Eintrag im
  Hersteller-Select des Kontos, nichts an Variablen/Idents ändern.
- Drei Module: `RoboHubKonto` (Splitter, `ROBOHUB_`), `RoboHubGeraet` (Gerät, `ROBO_`),
  `RoboHubKonfigurator` (Konfigurator, `ROBOCFG_`, **seit 0.2.0 ohne Parent**: sammelt alle Konten
  über `ROBOHUB_GeraeteListe`; Roboter verbinden sich in `ordneKontoZu()` selbst mit dem Konto, das ihre
  Geräte-ID kennt — Dietmars Wunsch „ein Konfigurator für beide Roboter"). **Seit 0.18.7 ohne Verbindung erst
  nach 15 s** (Timer `Zuordnen`), sonst scheitert die `create`-Kette des Konfigurators und rollt samt Konto
  zurück. **Seit 0.18.8 hat jedes Konto einen Client Socket** (ohne Echtzeit geschlossen, „ungenutzt") und die
  Kette reicht bis zum Socket — ohne ihn verwendet Symcon das Konto nicht wieder und legt ein unvollständiges
  neues an (Forum Thilo 20.10.2026; Thilo hat 9.0 Windows, nicht 9.1 — betrifft also auch 9.0). Datenfluss Kind → Konto über
  `SendDataToParent`/`ForwardData` (DataIDs in den module.json). Nur das Konto spricht mit
  der Cloud — ein Schlüssel je Konto, Erneuerung unter Semaphore.
- Klassen/Präfixe/GUIDs sind eingefroren, sobald eine Instanz existiert (TOOLKIT.md-Faustregel,
  gilt hier genauso).
- **Typ-Spalte** (seit 0.56.0, Verbund-Regel 24.11.2026): Modulnamen in `libs/locale.json` → translations.de
  („RoboHub Konto/Roboter/Konfigurator“); module.json `name` nie ändern.

## Dreame/MOVA-Cloud — belegte Fakten (Quellcode ioBroker.dreame 0.4.12 + Tasshack 2.0.1, 11.10.2026)

- Login `POST https://<region>.iot.dreame.tech:13267/dreame-auth/oauth/token` (MOVA:
  `iot.mova-tech.com`), Passwort `md5(pw . 'RAylYC%fmSKp7%Tq')`, Tenant/Basic/RLC-Schlüssel je
  Marke in `RoboHubDreame::MARKEN`. Refresh per `grant_type=refresh_token` ohne Passwort;
  **der Refresh-Token rotiert** — immer den neuen speichern. Laufzeit des Refresh-Tokens ist
  nirgends belegt.
- **Passwort wird nicht gespeichert** (Credential-Regel). Folge: Lehnt die Cloud den
  Refresh-Token ab, muss der Nutzer neu anmelden (Status 201). Bewusst so, nicht „verbessern",
  ohne mit Dietmar zu sprechen.
- Befehle/Abfragen: `POST /dreame-iot-com-<10000|20000>/device/sendCommand`, Methoden
  `get_properties`/`set_properties`/`action`. Code 80001/-8 = Gerät offline, kein Auth-Fehler.
- **r95475-Falle (Aqua10 Ultra Roller Complete; Dietmars Gerät meldet sich live als `dreame.vacuum.r9547a`, Gerät „Barny II", did 2066117758 — gleiche Familie):** liefert 2.1 (Zustand) und 3.1
  (Akku) nicht per Abfrage, nur per MQTT. Deshalb Rückfall auf `latestStatus`/`battery` aus
  `listV2` (wie ioBroker `_bridgeStatusSummary`). Echte Abfrage gewinnt, wenn vorhanden.
- Raumreinigung: `action 4.1`, `in [{piid:1,value:18},{piid:10,value:{"selects":[[seg,1,saug,wasser,1]]}}]`
  — **5. Feld fest 1** (sonst Abbruch nach dem ersten Raum bei Gen 5).
- Reinigungsmodus 4.23 ist gepackt (Bits 0–1), nur Read-Modify-Write; bei Mopp-Anhebung
  0↔2 getauscht. Erkennung hier heuristisch: 4.25 UND 27.3 geliefert (ioBroker-Heuristik
  „Waschstation + Absaugstation").
- Räume: 6.8 → `object_name` → `iotfile/getDownloadUrl` → Datei → `mapstr[].map` → Base64
  (URL-sicher) → ggf. AES-256-CBC (Schlüssel `substr(sha256(Suffix),0,32)`, IV bekannt nur
  für r2253, sonst 16 Nullbytes — **für r95475 unbelegt**) → zlib → 27-Byte-Kopf + Bild →
  JSON `seg_inf`. Scheitert die Dekodierung, gibt es einfach keine Raumvariable (Debug „Karte").
- Mäher: Klasse am Modellnamen (`mower`). **Dietmars Mäher: MOVA LiDAX Ultra 1000 =
  `mova.mower.g2529c`** (EvotecIT supported-mowers.md, „field-reported: MOVAhome EU login,
  commands, battery"). Dritte Quelle seit 0.1.1: EvotecIT/homeassistant-dreamelawnmower (MIT).
  - Zustand 2.1: Widerspruch ioBroker-Code (3 Mähen, 4 Pause, 15/16 Ortung) vs. App-Beschriftungen
    bei EvotecIT + ioBroker-README (3 Pause, 4 Pause wegen Fehler, 15/16 Laden pausiert). Gewählt:
    App-Beschriftungen. 7–12 (Fehler, Regenpause, Kantenmähen …) nur ioBroker, übernommen.
    **Live prüfen**, Rohwert steht in „Zustand (Hersteller)".
  - 2.2 ist ein Gerätecode (Fehler/Wartung/Info), EvotecIT-Register; LiDAX g2529c/f, g2584a:
    0 = angehoben, 55 = Start wegen Akku unmöglich. Infos → Variable „Meldung".
  - Befehle: EvotecIT Start 5.1/Stopp 5.2/Pause 5.4, ioBroker-Code 2.1/2.2/2.4 → 5.x zuerst,
    bei result.code ≠ 0 einmal 2.x. **Station 5.3** in beiden (3.1 wirkt nicht). Welcher Weg
    griff, steht im Debug „Befehl". Orten über 2.50 `o:9`, Messer über 2.50
    `{"m":"g","t":"CMS"}` (Max 6000 min). Mäh-Zonen seit 0.6.0 (siehe unten).
- Nicht gebaut, bewusst: MQTT-Push (Ausbaustufe; TLS, user=uid, pass=access_token),
  Tasshacks Body-Signatur/TLS-Fingerprint (ioBroker funktioniert ohne).

- **Reinigungsroute (0.53.0, mik):** 4.50 = Schalter-JSON `[{"k","v"}]` (Tasshack AUTO_SWITCH_SETTINGS), `CleanRoute` 1–4
  (Standard/Intensiv/Tief/Schnell). Schreiben `set_properties 4.50 = '{"k":"CleanRoute","v":n}'`. Beim Saugen nur 1/4
  (Tasshack ohne cleaning_route_v2). Weitere Schalter in 4.50 (AutoDry, CleanGenius …) wären derselbe Weg. Live offen.

## Live-Stand (Dietmars Anlage, 11.10.2026)

- Konten: Dreame #42970, MOVA #50686 (Symcon „Privat"), beide angemeldet, Login + listV2 live ok.
- **Barny II #54764** (`dreame.vacuum.r9547a`, FW 4.3.9_3855): `ROBO_Aktualisieren` live ok, alle
  Blöcke beantwortet. **r9547a liefert 2.1/3.1 per Abfrage** (Rückfall nicht nötig, schadet nicht).
  4.23 = 5120 → Bits 0–1 = 0 → mit Mopp-Anhebungs-Tausch „Saugen und Wischen" (gegen App prüfen).
  3.2 = 1 (lädt) trotz 100 %/Zustand 13. **Raumnamen aus der Karte live dekodiert** (7 Räume,
  eigene Namen + Typ-Namen; „Küche 2" = Index 1 wie ioBroker, gegen App prüfen).
- LiDAX-Instanz #19587 war weg — sehr wahrscheinlich über den Papierkorb der roten Doppelzeile im
  Konfigurator gelöscht (Papierkorb löscht laut SDK-Doku die Instanz). Neu: **#11377** (0.2.0,
  ein Konfigurator #12732 für beide Konten, Selbstzuordnung → MOVA #50686 live korrekt).
- **LiDAX live (FW 4.3.6_0529):** 2.1 = 13 „Geladen", 3.1 = 100, **3.2 = 2** (in keiner Quelle
  belegt, vermutlich „voll"; → Lädt = false), Messer 34 % aus CMS. **2.2 kam nicht**, **Block 4.x
  (4.1/4.2/4.3/4.7) wird nicht beantwortet** → Abruf ~13 s. Seit 0.2.1 gebaut (Dietmars Auftrag): `BlockSperre`
  im Konto, 1 h, nur sperren, wenn ein anderer Block antwortete.
- „Orten" an Barny II live: Cloud angenommen und **Barny hat gepiept** (Dietmar bestätigt) — erster echter Befehl.
- **Raumreinigung live (Barny, Raum 1 „Vorrat")**: action 4.1 mit selects `[[1,1,saug,wasser,1]]` angenommen; danach 2.1 = 12 „Saugt und wischt", 4.1 = 18 (Raumreinigung), 4.7 = 3 (Raum). 11.10.2026 17:55, Dietmar vor Ort.
- **Reinigungsmodus-Tausch live bestätigt (Barny)**: Leitung 0 lief als „Saugt und wischt" (2.1 = 12); „Saugen" gesetzt → 4.23 5120 → 5122 (nur Bits 0–1 geändert, Feuchte erhalten), Gerät übernahm. Danach 2.1 = 9 „Wäscht Mopp".
- **Kompletter Auftrag live verfolgt (Barny, 11.10.2026 17:55–18:06)**: Start Raum 1 → 12 „Saugt und wischt" → Modus „Saugen" gesetzt → 9 „Wäscht Mopp" (Station 4.25 = 1, Auftrag 4.7 = 3 blieb aktiv) → nur gesaugt (Dietmar vor Ort bestätigt) → 5 „Fährt zur Station", 2 m²/5 min, Akku 93 %. Zustandswechsel vom 30-s-Takt selbst erkannt.
- **Start am LiDAX live (18:07)**: angenommen in 0,6 s mit einer Anfrage → Weg **5.1** (EvotecIT) greift, Ausweichweg 2.x nicht nötig. Danach 2.1 = **19** (in keiner Quelle) = mäht (Dietmar bestätigt) → seit 0.2.2 „Mäht". 3.2 = 2 = „lädt nicht" (Homey-App andiwirz bestätigt).
- **Zur Station am LiDAX live (18:13)**: 5.3 angenommen (0,6 s), danach 2.1 = 5 „Fährt zur Station", 3.1 = 91, 3.2 = 5 (bei Saugern „Rückkehr zum Laden"). Pause/Stopp am Mäher noch ungetestet.
- Barny 2.1 = 35 „Trocknet Staubbeutel" (Tasshack) **gegen die Dreamehome-App bestätigt** (20:23). LiDAX nach Rückkehr 2.1 = 6 „Lädt", 3.2 = 1.
- **Verbrauchsteile Barny gegen App exakt bestätigt** (20:41): Filter 12 % (11.1), Seitenbürste 34 % (10.2), Hauptbürste 56 % (9.2), Sensoren 0 % (16.1). App zeigt zusätzlich Reststunden (19/69/169/0 h) — RoboHub liest die Stunden-piids noch nicht.
- **Mäher-Verschleiß gegen MOVAhome-App bestätigt** (21:08): Klingen 34 % (33,7 h), Reinigungsbürste 87 % (433,7 h → Max 30000 min stimmt), Wartung 72 % (42,9 h → Max 3600 min stimmt). Seit 0.2.3 alle drei als Variable. Dietmar **hat eine Garage** (die App erkennt sie nur nicht; ihr „Garage erwerben" ist kein Beleg — meine Fehldeutung, von Dietmar korrigiert). Zustand 19 = „Mäht" bleibt trotzdem belegt: er mähte dabei nachweislich (Dietmar vor Ort). Ob Garagen-Ein-/Ausfahrt einen eigenen Zustand hat, ist offen.
- **Reststunden live (0.2.4, 21:24)**: Barny 169/69/19/0 h = App ✓, Mopp/Walze 90 %/99 h (18.1/18.2) = App „Mopp-Pad" ✓ (21:25). App zeigt zusätzlich „Abwasserauslassfilter des Roboters" 0 %/0 h (35.2/35.1, RoboHub liest 35.2 schon, ohne Variable) und „Schmutzwasserbehälter des Roboters" 0 %/0 h (ioBroker 26.x) — seit 0.2.5 gebaut (Dietmars Auftrag). **Offen:** Reihenfolge %/h bei 35 nur aus Tasshack, live beide 0 → nicht unterscheidbar. **0.61.0:** 26 auf Tasshack umgestellt (26.1 h, 26.2 %) — mit ioBroker-Reihenfolge zeigte der Aqua 20 nach dem Zurücksetzen „30 %“ (mik 144995/34). Live 0.2.5 (21:29): r9547a liefert 26.1/26.2/35.1/35.2 alle = 0 = App ✓, Block vollständig beantwortet. Nach Filterwechsel prüfen, ob „Abwasserauslassfilter" (35.2) auf 100 % springt; LiDAX 33,7/433,7/42,9 h = App ✓. Stundenblock bei r9547a vollständig beantwortet.
- Raumumbenennung in der App („Küche 2" → „Küche") per `ROBO_RaeumeLaden` sofort übernommen.
- „Orten" am LiDAX live: Kanal 2.50 `{"m":"a","p":0,"o":9}` funktioniert, **LiDAX hat gepiept** (Dietmar bestätigt). Start/Stopp/Pause (5.x vs. 2.x) noch ungetestet.
- 0.2.1 live gemessen am LiDAX: 1. Abruf 9,2 s (Block 4.x versucht), 2. Abruf **0,5 s** (Block übersprungen).
- **MC_DeleteModule/CreateModule für RoboHub hat Symcon ~5 min komplett neu starten lassen**
  (Port 3777 zu); Attribute/Anmeldungen blieben dabei erhalten. Nicht leichtfertig wiederholen.

## OpenNeato (0.70.0)

- Neato Botvac D3–D7 mit ESP32-Platine (renjfk/OpenNeato, MIT). Dietmars „Barny I“ = Botvac D7 Connected, OpenNeato 0.15.
  `koppeln()` prüft `/api/firmware/version` → `name` = „OpenNeato“; Kennung aus der Seriennummer. Kein Zugangsschutz.
- **Start nie ohne vorheriges `/api/state`:** OpenNeato setzt eine Pause nur fort, wenn sein `stateCache` den Zustand kennt,
  sonst beginnt `action=house` von vorn. Pflichtwerte state/charger/error/user-settings (ohne Einstellungen fiele die Auswahl
  „Saugstufe“ bis zum nächsten Abruf weg), Rest sind Zusatzwerte.
- Eco/Intensiv sind zwei getrennte Schalter (`EcoMode`/`IntenseClean`, Werte ON/OFF). Orten = Ton 19 (SOUND_ALERT).
- Einstellungen: Tabelle `SCHALTER` (Robotertasten per `/api/user-settings`, `stealthLed` umgekehrt) und `Fahrstil` = `navMode`
  per `PUT /api/settings` (Teiländerung). Aus `/api/settings` nur `navMode` übernehmen: Dort steht auch das ntfy-Thema.
  `IntenseClean` heißt in der OpenNeato-Oberfläche „Double-pass“, in der API-Beschreibung „Maximum power“.
- Firmware (0.71.0): `RoboHubFirmwarePruefung`, Stand im Konto-Attribut `FirmwareStand` (24 h, nach Fehlschlag 6 h). Aufspielen nie
  automatisch. Zwei Speicherplätze: Die Platine schaltet erst nach geprüfter MD5 um. Seeed XIAO meldet auch „ESP32-C3“, erkannt an
  den Anschlüssen 21/20. **Live 23.12.2026 am D7 (per CLI, 0.15 über 0.15):**
  1,4 MB in 56 s bei −90 dBm, neu gestartet, Einstellungen und Fahrten erhalten. Offen: Knopf im Symcon-Formular, echter Versionswechsel.
- Karte = überfahrene Fläche aus `/api/history/<Datei>` (JSON-Zeilen, x/y m, t °). Ohne Station: Startpunkt ist nicht sicher
  die Station. `Flaeche`/`Dauer` = letzte abgeschlossene Reinigung (house/spot), Handfahrten zählen nicht.
- **Live 23.12.2026 (nur lesend, per CLI):** alle neun Abfragen in 0,7 s bei −84 dBm, Karte der Handfahrt richtig gezeichnet.
  Fahrt am 23.12.2026: Zustände „Reinigt“/„Pausiert“, Pause und Fortsetzen über die Kachel bestätigt; in der Pause meldet er
  `ST_F5_PickedUp`, ohne angehoben zu sein. **Offen:** Start aus der Station, Stopp, Station, Orten, Einstellungen schreiben, Kartenrichtung gegen die echte Wohnung, Dateigröße bei langer Fahrt.

## Anmelde-Assistent (0.72.0, ab Symcon 9.1)

- `libs/RoboHubAssistent.php` (Trait des Kontos), Test `.tools/test-assistent.inc.php` klickt die Seiten wie die Konsole durch.
  Regeln: SUITE.md „Einrichtungsassistent“ und 9l. Weiche: `RoboHubModell::mitAssistent()`.
- **Hersteller/Region/Konto immer über `angabe()` lesen, nie direkt aus der Eigenschaft.** Der Assistent schreibt sie ins Attribut
  `Anmeldeangaben` (mit dem Stand der drei Eigenschaften); ändert danach jemand eine der Eigenschaften, gelten wieder diese.
- Zwischenstand im Puffer `Assistent` (Hersteller, Region, Konto, Art der Bestätigung), nie Passwort/Code/Secret. Valetudos
  gespeichertes Passwort hat eigene Feldnamen, damit keines aus einem anderen Feld hineinrutscht.
- `assistentFertig()` ersetzt das frühere `ApplyChanges` (Status, Takte, Verbindungsinstanz).
- Alter Weg `ROBOHUB_Anmelden` bleibt für 9.0 und Skripte und leert dort weiter die Passwort-Eigenschaft per
  `IPS_SetProperty`/`IPS_ApplyChanges` (Abweichung von 9l, endet mit Mindestversion 9.1).
- `RoboHubXiaomi` erbt `codeAnfordern()` von Roborock: `method_exists` taugt dort nicht zur Unterscheidung.
- **Offen: Klicktest an einer echten Konsole** (Passwortfeld auf Skriptseiten, Bild und Statuszeile der QR-Seite, `nextPage`).

## Umfrage zur Kachel (0.59.3)

- `$ROBOHUB_UMFRAGE` im Formular-Trait (url, bis, id). `robohubUmfrage()` → Kachel (`umfrage`), Formular (`formUmfrageHinweis`,
  nach dem Doku-Panel — die Kopf-Reihenfolge Zweck → Neu → Doku prüft der Prüfstand). Kachel: `umfrageHtml()`, Ausblenden je
  Gerät. Nach Ablauf („bis“) verschwindet alles ohne Update; beim nächsten Release Konstante leeren oder neue Umfrage setzen.
- Forum-Umfrage als Discourse-`[poll]`, mehrere in einem Beitrag nur mit eigenem `name=`; Format wie der Umfrage-Baukasten
  (Titel als `# …`, Optionen `* …`, Leerzeile vor/nach jedem Block). Dietmar korrigiert falsches Format sonst von Hand.
- Öffnet der Link aus der Kachel in der Symcon-App den Browser? Nicht geprüft — Kurzadresse steht als Rückfall daneben.

## Kachel: Abschnitt „Station“ (0.68.0)

- Ergebnis Umfrage 144636/202 (13.12.2026, 4 Stimmen): keine Reiter, dafür Stationsblock. Dietmars Entscheidung 13.12.
  `kachelStation()` / JS `stationBlock()`; Stationseinstellungen und -teile stehen NUR dort (Prüfstand). Roborock:
  Stationsfehler, Stationszustand, Trocknen-Restzeit, Befehl 10 `stationFehlerBeheben` (resolve_error) — live ungeprüft.
  Noch offen aus alsk1 #204: Mopp angebracht, Wasserkasten, Wasserknappheit, aktueller Raum, letzte Reinigung; Präfix
  „Station:“ in den Variablennamen (nicht gebaut — Namen gehören dem Nutzer). Umfrage-Konstante beim nächsten Release nach
  dem 31.12. leeren.
- **Dreame/MOVA Feuchtigkeit 28.1 live bestätigt** (AKL #261/#265, MOVA P50 Ultra `mova.vacuum.r2519a`): Lesen = App (20), Schreiben aus
  der Kachel übernimmt die MOVA-App. Reinigungsroute Intensiv lesen = App. Seit 0.68.1 Übernahme aus dem Stand bei fehlendem Block 28.

## Live-Karte: Nachladen nach Arbeitsende (0.59.1)

- Forum alsk1 144636/194: Zustand wechselt (Push) bevor der Roboter seine Karte mit Stationsposition nachführt → Roboter stand
  neben der Station. `liveSteuern` lädt am Ende sofort und stellt den Takt `LiveKarte` auf einmalig 60 s (`LIVE_NACHLADEN_S`);
  `LiveKarteLaden` setzt den Takt aus, wenn `LiveAktiv` aus ist.

## Kachel: Kurzansicht und Abschnitte (0.58.0)

- Forum mik 144636 (26.11.2026). `KachelAnsicht` 0/1/2, `KurzBefehle`, `KACHEL_ABSCHNITTE` (Eigenschaft → Schlüssel
  `zeigen.*` in der Kachel); JS `zeigt(teil)`, `kurz()` (Schwelle `KURZ_BREITE`/`KURZ_HOEHE` = 300/380 px, `resize`
  zeichnet neu), `kurzZeichnen`. Ausblenden nur in der Kachel, Daten bleiben (Tests prüfen das). Große Ansicht über
  Symcons Maximieren-Pfeile; VISU_OpenObject bewusst nicht (öffnet auf allen Geräten). Nie live in Symcon gesehen —
  Schwellen ggf. nach Rückmeldung anpassen.
- **Korrektur (PN mik #21, 03.12.2026):** Maximieren zeigt bei Modul-Kacheln NICHT die große Kachel, sondern die
  Variablenliste der Instanz. Formulartext und README seit 0.59.4 berichtigt.
- **Eigenes Produktbild (0.59.4, mik #21):** `EigenesBild` (http(s)-Adresse) vor dem Herstellerbild (`kachelBild()`).
  Aqua 20 Ultra: Dateiname mit Leerzeichen/CJK → seit 0.59.6 prozentkodiert (mik bestätigt #28).
- **0.60.0:** Kurzansicht mit `KurzBild`/`KurzRaeume` (mik #28, `raeumeBlock()` für beide Ansichten) und Produktbild als
  Medienobjekt `ProduktBild` (`BildMedium`, alsk1 144636/216) — einziger `Sys_GetURLContentEx`-Aufruf im Modul (GET).

## Kachel und IPSView (0.3.0)

- Kachel in `RoboHubGeraet` (`module.html`, `kachelDaten()`), Aktualisierung nach jedem Abruf,
  Raum-Laden und Befehl (`kachelAktualisieren()`, mit Rückmeldung). Kachel-Bedienung über
  `requestAction()` → `RequestAction()` (Befehl/Raum/Raeume).
- IPSView rendert keine HTML-Kacheln (Verbund-Befund Prognose/NRGDashboard) → WebHook-Seite.
  **Sicherheit, nicht aufweichen:** Seite ohne Anmeldung erreichbar → Befehle nur mit
  `WebBedienung` (Standard aus) UND Schlüssel (`hash_equals`, leerer Schlüssel nie gültig —
  Attribut kann nach MC-Neuladen leer sein), Positivliste Befehl/Raum/Raeume; ohne Freigabe nie
  den Schlüssel ausliefern. Prüfstand + 6 Sicherheits-Mutationen (alle gefangen).
- Live 0.3.0 (21:43): beide Hooks im WebHook-Control eingetragen, `/hook/robohub54764` und
  `/hook/robohub11377` liefern HTML + echte Daten (Nur-Anzeige, kein Schlüssel); Befehl ohne Freigabe
  und mit geratenem Schlüssel live abgelehnt („🔒 … nicht freigegeben"). Darstellung in Dietmars
  Kachel-Visualisierung und in IPSView noch nicht gesehen.

- **Symbole (0.26.0):** Symcon-Icons per `/icons.js` (HTML-SDK-Doku), `fa-light fa-<name>`, Eigenschaft `Symbole` (1 = Emojis),
  Rückfall Emoji ohne `window.FontAwesome`. Neue Icon-Namen erst in Symcons icons.js nachsehen (Prüfstand-Liste `$iconsGeprueft`).
- **Farbschema (0.18.11):** Symcon gibt der Kachel kein Hell/Dunkel mit; `prefers-color-scheme` spiegelt nur das
  Gerät (Thilo: Gerät hell, Visu dunkel → dunkle Schrift auf dunkel). Property `Farbschema` + Rahmen-Hintergrund messen.
- **Kachel-Layout (0.3.1):** Symcon-Titelzeile (Instanzname + ⤢) liegt als Ebene über den
  oberen ~44 px → `body{padding-top:44px}` (nicht bei `.eigen`). Erste Fassung 0.3.0 überlappte
  (Dietmars Screenshot 21:47). **0.3.1 live in Dietmars Kachel-Visualisierung bestätigt (21:51, Screenshot):** keine Überlappung, zweispaltig, dunkler Modus korrekt. **0.3.2 live bestätigt (21:55):** gleiche Starthöhe, großes Symbol, Mäher-Teile offen, Stand unten. Ampelschwellen seit 0.3.3 an die Apps angelehnt: rot ≤ 5 %, gelb ≤ 35 % (`TEIL_ROT`/`TEIL_GELB` in module.html); exakte App-Grenze liegt bei MOVA zwischen 34 und 72 %, nicht weiter belegt. Vorschau-Generator mit nachgebildetem Titelstreifen + dunklem
  Modus lag im Scratchpad (`vorschau.py`), nicht im Repo.

- **Produktbild (0.3.4):** `RoboHubDreame::bildVon()` aus listV2 `deviceInfo.*.imageUrl`
  (öffentlich auf oss.iot.dreame.tech, ohne Anmeldung abrufbar, HTTP 200 geprüft), Attribut
  `Bild`, Kachel lädt direkt (Hotlink, keine Kopie — Bildrechte beim Hersteller). **Live bestätigt
  (22:07):** Dreame r9547a UND MOVA g2529c liefern `deviceInfo.mainImage/popup/icon/overlook.imageUrl`
  (MOVA-Pfad enthält `/000002/ali_dreame/null/`). Kachel zeigt beide Bilder (Screenshot 22:05).
  Meine Zwischen-These „mainImage fehlt" war falsch — die Daten stammten von vor dem Update.

## Verbindungsinstanz und Zustandsanzeige (0.25.0)

- Konto-Elternteil je `echtzeitArt()`: 'mqtt' → Client Socket, 'websocket' → WebSocket Client, '' → **Virtual IO**
  `{6179ED6A-FC31-413C-BB8E-1204150CF376}` (immer aktiv; vorher geschlossener Socket → „übergeordnete Instanz inaktiv").
- **Wertanzeige mit Text je Zahl = INTERVALS mit Konstante, NICHT OPTIONS** (Symcon-Doku: OPTIONS nur Boolean/String; live
  26.10.2026 bestätigt). Gilt verbundweit — SUITE.md Stolperstein 9 ergänzt, EMS informiert.

## Echtzeit über WebSocket (0.20.0)

- Zweite Echtzeit-Art neben MQTT für Husqvarna/GARDENA: Treiber-Methoden `echtzeitArt()`, `wsZiel($buendel)`
  (['url','kopf']), `wsLebenszeichen()` (Text oder null), `pushLesenMit($text, $buendel)`. Konto nimmt Symcons WebSocket
  Client `{D68FD31F-0E90-7019-F16C-1949BD3079EF}` (live gelesen: Active/URL/Headers als JSON-Text/VerifyCertificate/Type;
  implementiert dieselbe Datenschnittstelle wie der Client Socket). `VerifyCertificate` nie aus (Fremdmodul demel42 schaltet
  sie ab — bei uns nicht). Wiederverbinden mit wachsendem Abstand (`WsFehler`), Tausch eigener Altverbindungen.
- **Selbst neu verbinden (0.36.1, SUITE.md Stolperstein 27):** gilt für MQTT und WebSocket. `neuVerbindenPlanen()` (Zähler `WsFehler`,
  5 s · 2^n, MQTT ≤ 5 min, WebSocket ≤ 1 h) → `VerbindungPruefen()` schaltet bei `elternImFehler()` aus/an. Nie bei aktiver
  Zertifikatssperre; Bestandskonten ohne je erfolgte Verbindung laufen weiter in `echtzeitSperren()`.

## Echtzeit (MQTT, 0.4.0)

- Konto hat `parentRequirements` Client Socket (`{3CFF0FD9-…}`, Daten `{79827379-…}`/`{018EF6B5-…}`),
  `RequireParent` in `Create()`. Socket-Eigenschaften live an Dietmars System gelesen:
  Host/Port/Open/UseSSL/VerifyPeer/VerifyHost/CertificateAuthority/Certificate/PrivateKey/UseCertificate/Password.
  **Offen (live):** ob `CertificateAuthority` base64(PEM) erwartet (so umgesetzt) — sonst TLS-Fehler sichtbar.
- **Symcon 9.1 „Rust" (14.10.2026, Forum Torsten):** Client Socket lehnt die Dreame-Kette ab — alle drei
  Zertifikate beginnen 31.12.1969, rustls-webpki unterstützt nichts vor 1970 (`BadDerTime`). Seit 0.18.4:
  Socket-Fehler ohne je erfolgte Verbindung → Echtzeit 24 h geschlossen (`EchtzeitGesperrtBis`), Grund im
  Formular, Abfrage läuft. An Symcon gemeldet (Dietmar). Keine Lockerung der Prüfung (Dietmars Entscheidung).
- **Symcon 10.0 „Ninja“ (Privat 09.12.2026):** gleiche Ursache, Meldung jetzt `invalid peer certificate: BadEncoding` (rustls fasst
  webpki BadDer/BadDerTime so zusammen). Seit 0.67.8 zählt „schon verbunden“ nur unter derselben Symcon-Version
  (`EchtzeitVerbundenUnter`), sonst minütlicher Neuversuch bei Konten, die unter 9.0 verbunden waren.
- Private Wurzel-CA in `RoboHubDreame::MQTT_WURZEL` (gültig bis 2969). SAN deckt `*.mt.<region>.iot.dreame.tech`
  und `*.mt.<region>.iot.mova-tech.com`. Nie auf `VerifyPeer=false` zurückfallen, ohne mit Dietmar zu sprechen.
- Bytes über den Socket als UTF-8 (`mb_convert_encoding … ISO-8859-1`), Empfangspuffer base64 in `SetBuffer`.
- Push → `Schnappschuss` (letzter `get_properties`-Stand je did) + Delta → `normalisiere()` → `SendDataToChildren`.
- Prüfstand: 30 Echtzeit-Prüfungen, 7/8 Mutationen gefangen (8. gleichwertig).
- **Live bestätigt (11.10.2026, 0.4.2):** `RequireParent` wirkte bei Bestandskonten NICHT (auch nicht in
  ApplyChanges) → ausdrücklich `IPS_CreateInstance`/`IPS_SetName`/`IPS_ConnectInstance`. Danach beide Sockets
  Status 102, TLS mit `CertificateAuthority` = base64(PEM) und VerifyPeer/VerifyHost an funktioniert.
  Dreame-Server 10000.mt.eu.iot.dreame.tech:19973, MOVA 20000.mt.eu.iot.mova-tech.com:19974 (aus bindDomain).
  CONNACK angenommen, je 1 Gerät abonniert. Saugstufe in der App auf „Stark" und zurück → beide Änderungen
  per Echtzeit in Symcon (letzte um 23:01:02, Abruf 23:01:10 bestätigt). 7 Meldungen in 4 Minuten.

## Verbrauchsteile zurücksetzen (0.4.4)

- Sauger: `action` ohne Parameter auf den Teil-Service (Tasshack `ACTION_MAPPING`: 9.1, 10.1, 11.1,
  16.1, 18.1, 26.1, 35.1). Mäher: CMS über 2.50 lesen (`m:g`), einen Index auf 0, alles zurück
  (`m:s`, `d.value`) — ioBroker `resetIndex` 0/1/2. CMS-Werte sind **verbrauchte** Minuten (0 = 100 %).
- Doppelte Sicherung: Gerät prüft Teil in `TEILE` UND vorhandene Variable, Treiber prüft die
  Zuordnung je Klasse. Nicht rückgängig zu machen → Formular `confirm`, Kachel zweistufig, Hook nur
  mit Freigabe + Schlüssel. Jede Rücksetzung per `protokolliere()` (Vorher-Wert).
- **Live bestätigt (11.10.2026 23:20, Barny, Sensoren nach Reinigung durch Dietmar):** action 16.1
  angenommen, Abruf danach 16.1 = 100 %, 16.2 = 30 h = Dreamehome-App (Dietmar bestätigt), Dauer 2,7 s inkl. Abruf, Protokolleintrag da.
  Mäher-CMS-Weg und die übrigen Sauger-Teile noch nicht live. Weiter nur auf Dietmars ausdrückliches
  Wort und an einem Teil, das er gerade wirklich gewechselt/gereinigt hat.

## Nicht stören und Lautstärke (0.5.0)

- Sauger: 5.4 (JSON-Fensterliste `[{"id","en","st","et","wk","ss"}]`, Tasshack-Fähigkeit `dnd_task`) hat
  Vorrang vor 5.1/5.2/5.3; erstes Fenster nach Startzeit (Tasshack-Sortierung) ist „das" Nicht-stören.
  Lautstärke 7.1 (Tasshack spielt danach einen Ton — RoboHub bewusst nicht).
- Mäher: CFG über 2.50 (`DND` [an, min, min], `VOL`); eine zusätzliche Anfrage je Abruf.
- Schreiben immer Read-Modify-Write (nichts überschreiben, was nicht geändert werden soll).
- **Live gelesen (11.10.2026 23:32, 0.5.0):** Barny r9547a liefert **beides** — 5.1 = false, 5.2 = "22:00",
  5.3 = "08:00" UND 5.4 = `[{"id":0,"en":false,"st":"22:00","et":"08:00","wk":127,"ss":0}]` (id 0, nicht 1);
  RoboHub nimmt 5.4 (Tasshack-Vorrang). Lautstärke 7.1 = 59. Alle Blöcke beantwortet.
  LiDAX: CFG beantwortet — DND aus, 20:00–11:00, VOL 0. **Alle Lesewerte von Dietmar gegen beide Apps bestätigt.**
- **Lautstärke schreiben live bestätigt (Barny, 23:36):** 59 → 50 (set_properties 7.1, Abruf danach 7.1 = 50)
  → zurück 59 (7.1 = 59).
- **Nicht stören schreiben live bestätigt (Barny, 23:37–23:39):** Ende 08:00 → 07:30 per 5.4 (Fenster id 0,
  übrige Felder unverändert); Barny spiegelt selbst nach 5.3 = "07:30"; Dreamehome-App zeigte 22:00–07:30
  (Dietmar bestätigt); zurück auf 08:00 (5.3/5.4 = 08:00).
- **Mäher-Lautstärke schreiben live bestätigt (LiDAX, 23:40–23:41):** `{"m":"s","t":"VOL","d":{"value":10}}`
  angenommen, frisch gelesenes CFG danach VOL = 10; zurück auf 0 (CFG VOL = 0).
- **Mäher-DND schreiben live bestätigt (LiDAX, 23:42–23:43):** Ende 11:00 → 10:30 per
  `{"m":"s","t":"DND","d":{"value":0,"time":[1200,630]}}`, CFG danach aus/20:00–10:30, MOVAhome-App zeigte
  20:00–10:30 (Dietmar bestätigt); zurück auf 11:00. **Damit ist 0.5.0 an beiden Geräten vollständig live geprüft.**

## Mähzonen (0.6.0)

- Zonen: `getDeviceData {did}` → `MAP.0…n` + `MAP.info` zusammensetzen → JSON-Liste von Slots (Objekt oder
  JSON-Text) → erster Slot → `mowingAreas.value [[id,{name,area,…}]]`. ID ≤ 0 übergangen, leerer Name → „Zone n".
  Welche Karte aktiv ist, ist unbelegt (ioBroker kennt keinen Zeiger) → erster Slot.
- Start: 2.50 `{"m":"a","p":0,"o":102,"d":{"region":[…]}}` — nur aus ioBroker (reverse-engineered aus dem
  App-Plugin), **live noch nicht geprüft**. Bewegungsbefehl → nur mit Dietmars Freigabe (Rasen frei, er vor Ort).
- Variable/Attribut wie bei den Sauger-Räumen (`Raum`, `Raeume`), Kachel-Text „mähen" statt „reinigen".
- **Live gelesen (11.10.2026 23:55, LiDAX):** getDeviceData liefert die Karte im erwarteten Format, 1 Zone:
  ID 1 „Rasen" → Variable „Zone mähen" angelegt; MOVAhome kennt ebenfalls nur „Rasen" (Dietmar bestätigt). Zonen-Start (o 102) noch nicht live.

## Kartenbild (0.7.0)

- `libs/RoboHubKartenbild.php`: Sauger-PNG (eigener PNG-Schreiber, Palette + tRNS, gzcompress) und Mäher-SVG.
- Sauger-Kodierung nach Tasshack map.py (Rahmen „I"): `standard` (Raum Bits 0–5, Bit 7 Wand/Grenze),
  `v3` (Raum Bits 0–4, 31 = Boden, Bits 5–6 Wand, 3 = nicht zeichnen), `rahmen` bei `fsm`=1 (Raum Bits 2–7).
  Auswahl über Abgleich mit `seg_inf` — Tasshacks echte Auswahl hängt an Kartenversion/`ris`, die RoboHub
  nicht nachbildet. Darstellung gespiegelt (Tasshack render: `pixel_type[x, height - y - 1]`).
- Kartentext: `thb` vor `map` (seit 0.1.x so) — falls Barnys Bild grob/klein ist, liegt es daran.
- Attribut `Karte` (JSON), Kachel-Feld `karte`; leeres Bild überschreibt kein vorhandenes.
- Trennlinien (0.7.1): Palette 3 weiß, nur Raum↔anderer Raum (rechts/unten), letzte Teilspalte/-zeile eines
  Kartenpunkts; Vergrößerung mindestens 2.
  Live (12.10.2026 00:17, Barny): PNG gültig 538×400 (Vergrößerung 2), 377 Linienpunkte — die meisten Räume
  der gespeicherten Karte haben ohnehin schon eine Lücke dazwischen, Linien entstehen nur, wo sie direkt
  aneinanderstoßen (z. B. Wohnzimmer/Esszimmer). Hinweis: Bild nie per Hand aus dem Protokoll abschreiben
  (Prüfsumme kaputt) — in Symcon selbst prüfen. Dietmar: „Linien passen so" (Stärke so lassen).
- Vorschau-Generator im Scratchpad (`vorschau-karte.py` + `karte-demo.php`), nicht im Repo.
- **Live bestätigt (12.10.2026 00:08, 0.7.0):** Barny r9547a → PNG 269×200 Punkte (Vergrößerung 1), 7 Räume
  farbig + Namen + Station; gespeicherte Karte enthält kaum Wandpunkte (nur Hindernisse), Räume grenzen direkt
  aneinander. LiDAX → SVG, Zone „Rasen" als L-Form (~7 × 14 m). **Beide von Dietmar gegen Dreamehome/MOVAhome
  bestätigt (Ausrichtung, Form, Raumlage).**

## Live-Karte (0.8.0)

- Sauger: action 6.1 mit 6.2 (`frame_type` I) → 6.3 Zwischendatei / 6.1 Text / 6.13 alt; Zwischendatei über
  dasselbe `getDownloadUrl` wie die gespeicherte Karte (Tasshack-Strings 18/34/48 = dreame-user-iot/iotfile/
  getDownloadUrl, Parameter filename). Schlüssel hinter dem Komma im Dateinamen → sha256 wie gespeicherte Karte.
- Weg „tr": Tasshack-Regex `[MWSLl](-?\d+),(-?\d+)`; Kartenwinkel 0° = +x, Kachel dreht um 90° − Winkel
  (Richtung beim Sauger live bestätigt, Mäher offen).
- Mäher: M_PATH ×10; Telemetrie 1.4 nach ioBroker (Bitlage siehe `maeherPosition`). **Noch nie eine Mäher-
  Echtzeit-Meldung gesehen** — ob 1.4 überhaupt über die Cloud kommt, ist offen.
- Kachel-Feld `karte` bekommt `weg`, `roboter`, `live` (Zeitstempel); `geometrie` bleibt im Attribut.
- Takt `LiveKarte` getrennt vom Abruf-Takt (der mit Echtzeit 120 s bleibt).
- Prüfstand: 19/19 Mutationen gefangen.
- **Live (12.10.2026 00:35, Barny in der Station, 0.8.0):** Anforderung beantwortet, Bild 374×394, Weg der letzten
  Reinigung 138 Punkte, Roboter = Station. **Live-Rahmen ohne `seg_inf`** (Raumnummern nur in den Bildpunkten)
  → seit 0.8.1 Namen aus dem Attribut `Raeume` (Gerät → Konto → Treiber `$geraet['raeume']`).
  0.8.1 live (00:37): 7 Räume farbig + Namen (Palette 11), Weg 138 Punkte, Roboter auf Station, Winkel 269.
  Pfeilrichtung bestätigt (Dietmar: Barny schaut in der Station in den Raum, Pfeil passt; Formel 90° − Winkel stimmt).
  Offen: Verhalten während einer echten Reinigung, Mäher (Weg, Position, Pfeilrichtung).

## Zeitpläne (0.9.0)

- Sauger 8.2, eigener Block am Ende. Lesen: `RoboHubDreame::zeitplaeneLesen()` (Tasshack + ioBroker
  lib/schedule.js, dort von TA2k gegen Live-Messpunkte geprüft). Schreiben nur Feld 1 (an/aus) per
  Read-Modify-Write — Tasshack schreibt 8.2 gar nicht (nur Löschen über Aktion), ioBroker schaltet so.
- Raum-Termine: Raumnamen aus dem Attribut `Raeume` (gleiche Segment-IDs wie die Karte).
- Mäher: `SCHEDULE.0…n` aus getDeviceData nur roh (Attribut `ZeitplanRoh`, „📋 Rohdaten"); Auswertung nach
  Live-Befund.
- **Live bestätigt (12.10.2026 00:46–00:50, 0.9.0):** Barny 8.2 = `1-1-09:00-0101010-1-0-16-297795601-0` →
  „09:00 · Mo, Mi, Fr · alle Räume · Saugen" = Dreamehome-App (Dietmar). Aus → 8.2 Feld 1 = 0, Ein → 1, beide
  vom Gerät zurückgemeldet. Termin wieder aktiv.
- Mäher (0.9.1): `SCHEDULE` aus getDeviceData ist beim LiDAX leer, obwohl ein (deaktivierter) Plan existiert →
  Lesen nach EvotecIT über 2.50 `SCHDIV`/`SCHDDV` (siehe CHANGELOG). Nur Anzeige; `SCHDSV<n>`
  {"i": Platz, "v": Version, "s": [1/0 je Plan]} zum Schalten wäre der nächste Schritt (EvotecIT verlangt
  dafür einen ruhenden Mäher ohne offene Aufgabe). **Live 0.9.2:** LiDAX antwortet auf SCHDIV2/3 an allen Plätzen
  mit `{"m":"r","r":3}` → seit 0.9.3 zuerst Tabellenform SCHDI/SCHDC (EvotecIT: für MOVA bevorzugt).
  **Live 0.9.3 gelesen:** ein Plan (aus) mit Termin täglich 12:00 ganze Fläche + drei leere Platzhalter-Tabellen
  (Feld 2 = 1, Feld 5 = 7, Bedeutung unbekannt). 0.9.4 zeigt „⏸️ Plan 1 · täglich 12:00 · alles" = MOVAhome (Dietmar
  bestätigt 12.10.2026 01:05). Schalten seit 0.9.5 (SCHDS): **live bestätigt 12.10.2026 10:32–10:33** — Plan 1 ein
  (Mäher bestätigt, Zustand „Lädt (6)"), sofort wieder aus (bestätigt); Plan ist wieder aus. App-Anzeige des
  Zwischenstands nicht abgewartet (12:00-Termin zu nah); Endstand „aus" in MOVAhome von Dietmar bestätigt. Früher Hinweis „Testidee";
  Testidee: deaktivierten Plan kurz ein- und wieder aus, weit weg von 12:00.

## Einstellungen je Raum (0.10.0)

- Lesen aus `cleanset` (+ `customeClean`) im Kartentext; Schreiben bei Tasshack: action 6.2, piid 4 =
  `{"customeClean": [[Raum, Saugstufe, Wasser, Durchgänge, (Modus), (Wisch-Einstellungen), …]]}` — **ohne**
  Reihenfolge (Index 3 der Lese-Liste); Liste für ALLE Räume. Noch nicht gebaut.
- **Live (12.10.2026 10:50):** nur der Live-Rahmen trägt `cleanset` (Barny: `[1,3,1,R,2,546,0,2,0]` je Raum, 9 Werte).
  App: „Saugen, Standard" je Raum → Modus 0↔2 getauscht wie 4.23 (seit 0.10.1); Reihenfolge = App. Wasser 3 /
  Wisch-Einstellungen 546 (=0x222) bei „Saugen" in der App nicht sichtbar, Bedeutung offen.
- Schreiben seit 0.11.0 (Modus/Saugstufe/Durchgänge). Sendeliste spiegelt die Lese-Liste ohne Index 3 —
  bei Barny also 9 Werte (Tasshack baut je nach Fähigkeiten 6–8). **Live offen**; Testidee: eine Saugstufe
  ändern, in der App prüfen, zurückstellen.
- **Live-Befunde 12.10.2026 14:10–14:35 (Barny, Küche):** RoboHub-Schreiben „Stark" → im Gerät (Live-Rahmen) angekommen
  und im Gerätelog (Echtzeit 99.98, zlib-JSON `generalRule`, Eintrag `acmds … customeClean`) protokolliert, App zeigte
  weiter „Standard". App-Änderungen „Leise"/„Standard" → weder im Live-Rahmen noch im Gerätelog. Gespeicherte Karte
  (auch `map` statt `thb`): kein cleanset. `get_properties 6.3` = "". Echtzeit-6.3 kam nach RoboHubs Schreiben
  (`ali_dreame/DB152110/2066117758/0`, 38 KB, Felder u. a. `customeClean`, **kein** `cleanset`). Cloud-Gerätedaten
  (`getDeviceData`): nur App-Oberflächen-Schalter. → Ablageort der App-Raumeinstellungen unbekannt; Küche im Gerät
  wieder auf Standard (14:33). Schreiben nicht freigeben, bis geklärt.
- **Auflösung (Dietmars Bildschirmfoto 14:42):** die App-„Raumeinstellung" ist das Startfenster „benutzerdefiniert"
  (Räume wählen → Modus/Absaugleistung → „Jetzt reinigen", kein Speichern). Werte gehen nur mit dem Start raus.
  Seit 0.12.0: Start mit Wahl (Modus vorher 4.23, Saugstufe/Durchgänge in selects); cleanset nur Anzeige
  „Raum-Einstellungen im Roboter", Instanz-Schreiben gesperrt.
  **Live bestätigt (12.10.2026 16:07):** `ROBO_RaeumeReinigenMit(…, "6", 0, 0, 1)` → Barny saugt die Küche leise
  (Dietmar vor Ort); Gerät: 2.1 = 1, 4.1 = 18, 4.7 = 3, 4.4 = 0 (Leise), 4.23 = 5122 (= Saugen mit Mopp-Tausch).
- **Live-Karte während der Reinigung bestätigt (16:07–16:09):** Takt 30 s läuft, Weg wächst (29 Punkte nach 1 min),
  Roboter bewegt sich, Echtzeit kommt laufend. Ein Abruf direkt nach dem Start lieferte keine Karte (einmalig).
- **Pause/Fortsetzen/Stopp am Sauger live bestätigt (12.10.2026 16:11–16:13, Barny, Dietmar vor Ort):** Start (2.1) bei
  Pause → Raumreinigung läuft weiter (4.1 = 18, 4.7 = 3); Pause (2.2) → „Pausiert (3)"; Stopp (4.2) → „Leerlauf (2)",
  4.1 = 17, 4.7 = 0; Zur Station (3.1) → „Fährt zur Station (5)". Live-Karte zeichnete bis zum Stopp (195 Punkte).

## Mäher live (12.10.2026 16:18–16:25)

- Zone mähen (2.50 o 102 region [1]) ✅, Pause 5.4 ✅ („Pausiert (3)"), Stopp 5.2 ✅ („Bereit (2)"), Station 5.3 ✅.
- Echtzeit vom Mäher kommt (vorher nie gesehen — kam erst mit Arbeit): 2.1, 3.1, 2.50 `{"t":"TASK","d":{"o":102,
  "region_id":[1],"exe":true,…}}`, 2.56 `{"status":[[Zone,Zustand]]}`, 300.1 `{"value":[1,0]}`.
- Position aus 1.4 (ioBroker-Bitlage) passt zur MOVAhome-Karte (Dietmar). Mähweg M_PATH in getDeviceData blieb leer —
  MOVA schreibt ihn vermutlich erst gegen Ende/nach der Aufgabe; offen.
- `HasActiveParent()` nach Modul-Update unzuverlässig → `kontoAktiv()` prüft den Elternstatus selbst (0.12.3).
- **Klingen zurücksetzen live bestätigt (12.10.2026 16:30, nach echtem Klingenwechsel):** CMS Read-Modify-Write →
  Klingen 34 % / 33,6 h → 100 % / 100 h, Reinigungsbürste 87 % / 433,6 h und Wartung 71 % / 42,9 h unverändert;
  MOVAhome zeigt 100 % / 100 h (Dietmar). Damit ist der Mäher-Weg (2.50 CMS) bestätigt.

## Roborock-Treiber (0.13.0)

- Quelle: Python-roborock/python-roborock (Apache-2.0, Stand 12.10.2026), lokal geklont im Scratchpad
  (`ref/python-roborock`). Wichtig: web_api.py, protocol.py, protocols/v1_protocol.py, data/v1/*.
- Anmeldung nur per E-Mail-Code (Credential-Regel: kein Passwort). Ablauf: getUrlByEmail (findet Server
  + Land) → /api/v4/email/code/send → /api/v3/key/sign (x-mercy-ks/k) + /api/v3/app/agreement/latest →
  /api/v4/auth/email/login/code. header_clientid = base64(md5(Konto + md5("RoboHub" + Konto))) — muss bei
  Code und Login gleich sein. Ohne Land: v1 sendEmailCode/loginWithCode.
- Bündel = rriot (u, s, h, k, r.a/r.m) + token. Kein Ablauf bekannt; HTTP 401 → neu anmelden.
- Web-API: getHomeDetail (Authorization: token) → rrHomeId; /v3/user/homes/{id} mit Hawk
  (HMAC-SHA256 über u:s:nonce:ts:md5(Pfad)::, Schlüssel h).
- Gerät: MQTT `ssl://mqtt-eu-N.roborock.com:8883`, Benutzer md5(u:k)[2:10], Passwort md5(s:k)[16:],
  rr/m/i/{u}/{benutzer}/{duid} hin, rr/m/o/… zurück. Rahmen „1.0" ohne Längenpräfix, Protokoll 101/102,
  Nutzlast {"dps":{"101":"{id,method,params,security}"},"t"}; security.endpoint = b64(md5(k)[8:14]).
  Je Abruf eine kurze TLS-Sitzung (`mqttAustausch`, im Prüfstand ersetzt) — keine Konto-Echtzeit.
- TLS: Wurzel DigiCert Global Root G2 (`RoboHubRoborock::MQTT_WURZEL`, SHA-256 CB:3C:…:CB:5F), Datei in
  sys_get_temp_dir. Nie ohne Prüfung verbinden.
- **Nicht live geprüft** — Dietmar hat keinen Roborock. Erste Tester aus dem Forum abwarten; Rohdaten
  (`roh.properties`) zeigen, was ein Gerät liefert. Offene Punkte: Kartenbild (Protokoll 301,
  get_map_v1, CBC mit Nonce), Echtzeit (Konto-Socket, Rahmen je duid entschlüsseln), Zeitpläne
  (get_timer), Reinigungsmodus je Start, A01/B01-Geräte.

## Worx-/Kress-/LandXcape-/Ferrex-Treiber (0.14.0)

- Quelle: ioBroker.worx (MIT, Stand 02.10.2026, Scratchpad `ref/ioBroker.worx`); MQTT-Anmeldung mit
  pyworxcloud (GPL-3.0!) abgeglichen — nur Protokollwissen, KEIN Code übernehmen.
- Marken-Tabelle `RoboHubWorx::MARKEN` (API-Host, Login-Server, Client-ID, MQTT-Präfix).
- Zustand nur per HTTP (`product-items/{sn}?status=1`, `last_status.payload.{cfg,dat}`), keine
  MQTT-Abfrage nötig. Befehle über `RoboHubMqttSitzung` (WebSocket `/mqtt`, Amazon Root CA 1),
  Benutzername `robohub?jwt=<p0>.<p1>&x-amz-customauthorizer-name=''&x-amz-customauthorizer-signature=<p2>`
  (Token: `_`→`/`, `-`→`+`, Teile url-kodiert mit `/` erhalten), kein Passwort, Client-ID
  `{Präfix}/USER/{user_id}/robohub/{zufall}` — ob „robohub" als Kategorie akzeptiert wird, ist offen
  (ioBroker nutzt „iobroker", pyworxcloud „homeassistant").
- WebSocket-Handschlag live geprüft (13.10.2026, ohne Anmeldung). **Kein Gerät live getestet.**
- **0.21.0:** Regenverzögerung (rd), Mähzeiten an/aus (sc.m 1/2 bzw. sc.enabled), Zeitzuschlag (sc.p, ganzes sc ohne ots),
  Wochenplan als Anzeige (sc.d/dd, Sonntag zuerst; Vision sc.slots). Ident `Maehzeiten` (nicht `Zeitplan` — belegt).
- **Erster echter Worx (Forum baraka, m500, 26.10.2026):** Anmeldung/Zustand/Einstellungen/Wochenplan ok, Befehle offen.
  0.25.0: Zusatzwerte wie MQTTworx (bt.t/v/nr, rsi, st.d/b, fw).
- Offen: Zonen (mz/mzv), Wochenplan schreiben, Kantenschnitt (cmd 101 bzw. ots bc), Echtzeit (command_out), Messer-
  Rücksetzen (`counters/blade/reset`, braucht ein Lebensdauer-Modell), Vision-Besonderheiten.

## Ecovacs-Treiber (0.15.0)

- **Live (Forum brdiver677 #198, 29.11.2026): GOAT O600 RTK** — Akku, Laden, Klingen 4 %, Reinigungsbürste 100 %,
  Gesamtfläche/-dauer/-anzahl, Lautstärke kommen. „Zustand“ wurde nie geschrieben (Variable „Nie“ aktualisiert, „Bereit“
  = Startwert 0): Klasse in keiner Liste → getCleanInfo (alt). Seit 0.59.2 `geraetV2()`: Mäher immer V2 (alle 25 GOAT-Klassen
  in deebot_client 2261e4d), scheitert die Abfrage → einmal das Gegenstück, ohne Reinigungsinfo Zustand aus getChargeState
  oder „unbekannt“. Klingen 4 % noch nicht gegen die App geprüft.

- Quelle: DeebotUniverse/client.py (GPL-3.0!) nur als Protokollbeschreibung — kein Code übernehmen,
  nur Fakten (Endpunkte, Felder, App-Schlüssel, Klassenlisten). Scratchpad `ref/client.py`.
- Dietmars Entscheidung 13.10.2026: md5(Passwort) im Bündel, weil kein Erneuerungsschlüssel existiert
  (Zugang 7 Tage). Siehe Memory robohub-zugangsdaten-ausnahmen. Nie in Formular/Protokoll.
- Ablauf: `gl-{land}-api.ecovacs.com/v1/private/{land}/EN/{geraetId}/global_e/3.14.0/google_play/1/<endpunkt>`
  (GET, authSign = md5(Key + sortierte k=v aus Meta+Parametern + Secret)), dann
  `gl-{land}-openapi.ecovacs.com/v1/global/auth/getAuthCode`, dann `portal-{kontinent}.ecouser.net/api/users/user.do`
  loginByItToken. Geräte-ID (geraetId) bleibt im Bündel stabil — neue ID kann Bestätigung (1013) auslösen.
- Befehle: POST `portal-…/api/iot/devmanager.do?mid=&did=&td=q&u=…` mit {cmdName, payload{header,body{data}},
  payloadType j, toId, toRes, toType, auth{…}}; Antwort {ret ok, resp{body{code,msg,data}}}, errno 4200 offline.
- Live 13.10.2026: signierte `common/getConfig` ohne Konto angenommen (Signatur/URL/App-Kennung bestätigt).
- Offen: Kartenbild, Echtzeit (MQTT mq-ww…), Zeitpläne, getMapSet_V2 (LZMA, in PHP nicht eingebaut),
  XML-Geräte, Wasser-/Moppstufen, Station.

## iRobot-Treiber (0.16.0)

- Quelle: pschmitt/roombapy (MIT, Stand 06.10.2026, Scratchpad `ref/roombapy`).
- Lokal: UDP 5678 „irobotmcs" (Unicast an die IP), Passwort per TLS 8883 + Magie `f005efcc3b2900`
  (Antwort ab Byte 7), MQTT 8883 mit Client-ID = Benutzer = BLID. Nur EINE lokale Verbindung je Roboter.
- TLS: Dietmars Entscheidung 13.10.2026 = Trust on first use (Fingerabdruck beim Koppeln, danach Pflicht).
  `verify_peer` ist dabei aus — NUR in `RoboHubIrobot::geraetVerbinden`, nie in `RoboHubMqttSitzung::oeffnen`
  (Prüfstand prüft beides). PHP kann OpenSSLs „legacy renegotiation" nicht einschalten — dafür seit 0.18.6
  der eigene TLS-Weg (unten).
- Prüfstand: `.tools/roomba-nachbau.php` (echtes TLS/UDP/MQTT) — läuft max. 60 s, wird per proc_terminate beendet.
- **Eigener TLS-1.2-Weg (0.18.6, Dietmars Entscheidung 20.10.2026):** Roomba 980 (FW 2.x) ohne RFC 5746 wird von
  OpenSSL 3 abgelehnt (Symcon-PHP 8.5 mit OpenSSL 3.5.2, live gelesen), PHP kann `OP_LEGACY_SERVER_CONNECT` nicht
  setzen → `libs/RoboHubTls.php` (RSA + AES-CBC, keine Neuverhandlung) als Rückfall nach OpenSSL. Nur für iRobot,
  nie für Cloud-Verbindungen. Geprüft gegen echtes OpenSSL (`roomba-nachbau.php … alt`) und Störer
  (`tls-stoerer.php`). **An einem echten 980 noch nicht** — erster Tester: Thilo (Forum 144636/14).
- **Erster echter Roomba (Thilo, 980 r980040, 21.10.2026):** eigener TLS-Weg + Koppeln + Befehl „Start" live ok.
  Abruf scheiterte meist → 0.18.9: PUBACK für QoS 1/2 in `RoboHubMqttSitzung`, Stand-Fenster 15 s.
  **0.18.9 live bestätigt (24.10.2026, zwei 980):** alle Lagen richtig, Akku = App. Sporadisch nur `wifistat` statt
  Stand bzw. Port abgewiesen → 0.18.10: letzter Stand bis 15 min (`_abgerufen`), Wiederholung nach 3 s, gemerkter
  TLS-Weg (Temp-Datei `robohub-irobot-tls-*`). 0.18.10 laut Thilo „scheint zu funktionieren".
  Befehle aus der Kachel verpufften → 0.18.11: Sitzung bleibt nach dem Befehl offen, bis die erwartete Phase kommt
  (`ERWARTET`, ≤ 10 s). **0.18.11 live bestätigt (24.10.2026):** Start/Pause/Station/Orten aus Kachel und Skript,
  Farbschema-Automatik greift. 0.18.12: `dock` beim Reinigen erst nach `pause` (980 ignoriert es sonst, wie HA),
  Semaphore je Roboter, Kachel sperrt Knöpfe während eines Befehls — **live bestätigt**. `sqft`/`mssnM` bleiben beim
  980 während der Reinigung 0 → 0.18.13 Dauer aus `mssnStrtTm`. Rohdaten nach der Reinigung: `cleanMissionStatus` komplett
  auf 0 zurückgesetzt (auch `mssnStrtTm`) — Fläche kommt nie. `nMssn` immer da → 0.18.14 „Reinigungen gesamt". Der 980
  liefert außerdem `pose`, `vacHigh`/`carpetBoost`, `noAutoPasses`/`twoPass` (Ideen: Live-Position, Saugstufe/Durchgänge).
- **Einstellungen + Position (0.19.0, Dietmars Auftrag 24.10.2026, „einstellbar machen"):** `EINSTELLUNGEN` im Treiber
  (Paare per `delta`, roombapy set_preferences), Felder Durchgaenge/Kantenreinigung/BehaelterVoll. Positionen aus `pose`
  beim Abruf (`posenFenster` 5 s), Weg-Datei `robohub-irobot-weg-<md5 blid>.json`, `positionsKarte()`. Geräte-Property
  `EinstellungenZeigen` (alle Hersteller). Lesen live bestätigt (Thilo 24.10.2026, alle vier = App); 0.19.1 Namen wie App (Mittel = carpetBoost).
  Schreiben live bestätigt (0.19.1, alle vier, App übernimmt). Positionskarte live offen. Seit 0.19.2 steuert
  `EinstellungenZeigen` nur den Kachel-Überblick (Thilo: Variablen sollen bleiben), kein IPS_SetHidden mehr.
- Koppeln zweistufig: UDP-Antwort 1 h gemerkt (`suchMerkDatei`), weil der 980 im Koppelfenster nicht auf UDP antwortet.
- Offen: Cloud-Passwort für Modelle ohne lokale Ausgabe, Räume/Karten (Cloud), Verschleiß, Einstellungen (delta).

## Husqvarna-Treiber (0.17.0)

- Quelle: Thomas55555/aioautomower (MIT, Stand 12.10.2026, Scratchpad `ref/aioautomower`).
- Token: POST `https://api.authentication.husqvarnagroup.dev/v1/oauth2/token` form
  `grant_type=client_credentials&client_id=<Key>&client_secret=<Secret>` (live: unbekannter Key →
  400 invalid_client). API `https://api.amc.husqvarna.dev/v1/` mit Bearer + `Authorization-Provider:
  husqvarna` + `X-Api-Key`.
- Dietmars Entscheidung 13.10.2026: Key + Secret im Bündel (Memory robohub-zugangsdaten-ausnahmen).
- Zwischenspeicher `sys_get_temp_dir()/robohub-husqvarna-<md5(key)>.json`, 300 s, nach Befehl gelöscht.
- **Echtzeit seit 0.20.0:** WebSocket Client am Konto (`echtzeitArt()` = 'websocket'), Ereignisse `*-event-v2` werden in
  den Zwischenspeicher eingearbeitet (`zwischenspeicherAendern`, Alter bleibt), mit Echtzeit gilt er 1 h. Schnitthöhe/
  Scheinwerfer per POST `mowers/{id}/settings`. Live ungetestet (kein Gerät).
- Offen: Zeitpläne (calendar; demel42 verwirft die Ereignisse ebenfalls), resetCuttingBladeUsageTime, Positionskarte.

## GARDENA-Treiber (0.18.0)

- Quelle: py-smart-gardena (MIT, Scratchpad `ref/py-smart-gardena`). `RoboHubGardena extends RoboHubHusqvarna`.
- API `https://api.smart.gardena.dev/v2/`, gleiche Köpfe wie Husqvarna; Befehle per PUT (202).
- Abfragelimit unklar belegt (Quellen nennen 3.000/Monat bzw. 700/Woche) → 900 s Zwischenspeicher.
- **Echtzeit seit 0.20.0:** `POST /v2/websocket` liefert je Verbindung eine Adresse (erster Ort), Meldungen MOWER/COMMON
  in den Zwischenspeicher. Live ungetestet.
- Offen: Ventile/Sensoren/Steckdosen, mehrere Orte gleichzeitig in Echtzeit.

## Segway-Navimow-Treiber (0.22.0)

- Quellen: niddu85/home-assistant-navimow (MIT) und TA2k/ioBroker.navimow (MIT), Scratchpad `ref/`. navimow-sdk ist
  GPL — nur Wissen. NavimowHA ohne Lizenz — nicht verwenden.
- **Dietmars Entscheidung 26.10.2026:** die von Segway veröffentlichte OAuth-Kennung `homeassistant` + Geheimnis nutzen
  (wie ioBroker), offen in Formular und README benennen. Nicht verschleiern, keine eigene Kennung erfinden.
- Anmeldung: Link-Knopf `ROBOHUB_Anmeldelink` → navimow-h5-fra.willand.com/smartHome/login, Weiterleitung
  `http://localhost:1/callback` (ioBroker), Nutzer fügt Adresse oder Code ins Passwortfeld. Konto-Feld ausgeblendet.
  Token: `navimow-fra.ninebot.com/openapi/oauth/getAccessToken` (Formular), Refresh rotiert, Laufzeit Standard 3600 s.
- API `…/openapi/smarthome/`: Kopf Bearer + `requestId` (32 hex). Antwort `code` 1 = ok; 401/4005/TOKEN_EXPIRED/
  CODE_OAUTH_INFO_ILLEGAL = Schlüssel abgelehnt → Merkdatei `robohub-navimow-erneuern-*`, nächster `erneuern()` holt neu
  (nicht abmelden — sonst wäre der rotierende Erneuerungsschlüssel verloren).
- Echtzeit gäbe es per MQTT über WebSocket (`mqtt/userInfo/get/v2`: mqttHost, mqttUrl, userName, pwdInfo; Kopf Bearer;
  Topics `/downlink/vehicle/{id}/realtimeDate/{state|event|attributes|location}`; location type 1 = Pose in m, 2 = Fortschritt
  0–10000 + Zone). Noch nicht gebaut. Denkbar: Konto spricht MQTT selbst über den WebSocket Client (binär, Pfad mqttUrl,
  Bearer-Kopf, Unterprotokoll „mqtt" nötig?) — ungeprüft, ob Symcons WebSocket Client das hergibt.
- Live ungetestet (kein Gerät).

## Bosch-Indego-Treiber (0.23.0)

- Quellen: sander1988/pyIndego (MIT), sander1988/Indego (Apache-2.0), ioBroker.boschindego (MIT), Scratchpad `ref/`.
- Anmeldung: B2C `prodindego.b2clogin.com/…/b2c_1a_signup_signin/oauth2/v2.0/{authorize,token}`, Client-ID der App
  `65bb8c9d-…`, Scope inkl. `offline_access` und `…/Indego.Mower.User`, Rücksprung `com.bosch.indegoconnect://login`
  (HA; ioBroker nutzt `msauth.com.bosch.indegoconnect.cloud://auth/` mit festem PKCE-Paar). Live 26.10.2026 ohne Konto:
  beide Rücksprünge → Anmeldeseite (200), fremde → AADB2C90006. Token-Tausch ohne PKCE nur durch HA belegt, nicht live.
- API `api.indego-cloud.iot.bosch-si.com/api/v1/`, Bearer + eigener User-Agent `RoboHub/Indego`. Zustandscodes und
  Modelle aus pyIndego const.py. Akku `_akku` wird im Rohstand mitgeführt (Schnappschuss), operatingData nur bei
  500–799/257/260 (HA). runtime in Hundertstelstunden.
- Offen: Kartenbild (`alms/{sn}/map`, SVG, Position svg_xPos/yPos), Kalender, SmartMowing (`predictive`), Meldungen
  (`alerts`), Longpoll (`state?longpoll=true`).

## Narwal-Treiber (0.24.0)

- Quelle: sjmotew/NarwalIntegration (MIT, v1.0.11), Scratchpad `ref/NarwalIntegration` — docs/PROTOCOL.md ist die beste
  Beschreibung. rudyll/narwal_r (MIT) als zweite Quelle geklont, nicht ausgewertet.
- Lokal ws://IP:9002 ohne Anmeldung, nur EINE Sitzung je Aufruf (kurzlebig wie iRobot). Kopfbyte = len(Thema)+2 —
  falsch = Roboter legt still auf. Antworten (0x2a) ohne Thema → Zuordnung nur über Reihenfolge.
- **Nicht wecken beim Abfragen** (HA-Messung ~1.900 Weckvorgänge/Tag): get_device_base_status liefert bei schlafendem
  Roboter einen veralteten Arbeitszustand → nur Akku/Fehler übernehmen, Zustand „Ruht" (Schlaf). Wecken nur für Befehle.
- Feldnummern sind empirisch (models.py), je Firmware verschieden. Offen: Kartenbild (Feld 2.17 komprimiert), Live-Weg
  (display_map), Saugstufe/Wasser während der Reinigung, Stationsaufgaben, Verbrauchsteile, Freo Z Ultra (Cloud-ID).
- Prüfstand: parallele Läufe teilen Temp-Dateien → nie zwei `test-robohub.php` gleichzeitig (auch nicht Mutationsproben
  neben einem Einzellauf).

## Valetudo-Treiber (0.49.0)

- Quelle: Hypfer/Valetudo (Apache-2.0), Scratchpad `ref/valetudo` — `backend/lib/webserver/doc/*.openapi.json`, `capabilityRouters/*`,
  `entities/*` (Datenklassen), Frontend für die Kartenzeichnung (Winkel: `RobotPositionMapStructure` dreht im Uhrzeigersinn, 0° = Nord).
- Weg: HTTP direkt zum Roboter (kein MQTT, kein Broker). Bewusst keine Bonjour-Suche (Symcon-Module können das nicht).
- **Basic-Auth = Dietmars Ausnahme (19.11.2026):** Benutzer (Feld `ClientId`) + Passwort (Feld `Passwort`) im Bündel je Roboter;
  `koppeln()` im Konto nimmt das Passwort danach aus der Eigenschaft. Ohne Schutz leer.
- Presets → feste Zahlen (`STUFEN` off…custom 0–7, `MODI` 0–3), Auswahl nur der vom Roboter gemeldeten Presets.
- Verbrauchsteile: Prozent bei `unit=percent`, sonst Restminuten / `maxValue` aus `ConsumableMonitoringCapability/properties`.
- Karte: Segment-IDs 1–60 farbig (Kodierung „rahmen" = id << 2), andere als Boden. **Nie an einem echten Gerät** — erste Tester im Forum
  (tommy86, McKevin, tobitobsen nutzen Valetudo).
- Offen: Echtzeit (SSE `/robot/state/attributes/sse`), Zonen, Nicht stören, Stationsaufgaben, Teppich (Material je Segment).

## STIHL-iMOW-Treiber (0.27.0)

- Quellen: simontims/ha-imow-v2 (MIT, Gen 5+), ChrisHaPunkt/stihl-imow-webapi + ha-stihl-imow (MIT, RMI), TA2k/ioBroker.imow (MIT,
  beide). tiehfood/ha-stihl-connected ist Bluetooth für Akkus — kein Mäher.
- Gen 5+: B2C-Anmeldung selbst nachgebaut (Cookies manuell, Groß-/Kleinschreibung der Policy wie im Original), APIM-Key
  `52659909…`, Erneuerungsschlüssel. Offen: Echtzeit über SignalR (`signalr/api/v1/negotiate`, Hub deviceevents), Position
  (`mower-settings`), Schnitthöhe, Mähplan.
- RMI: Zugang 30 Tage, kein Refresh. **Passwort NICHT speichern** (Dietmars Entscheidung 26.10.2026) — Warnung 3 Tage vorher,
  dann Status 201. Aktionen brauchen die 16-stellige `externalId` (im Geräteeintrag als `extern`).
- Live 26.10.2026 ohne Konto: beide Anmeldeseiten wie in den Quellen (SETTINGS mit transId/csrf; Formular csrf-token/requestId).

## AL-KO-Robolinho-Treiber (0.28.0)

- Quellen: trx222/alko-cli (MIT, beste Doku: docs/API.md, docs/FINDINGS.md), jonkristian/alko (MIT, HA), chave/homebridge-alko-mower
  (MIT), AL-KOs Schema-HTML. pyalko hat keine Lizenzangabe → nicht verwenden; liest /things zudem falsch als Objekt.
- Zugang: Client-ID/Secret (Nutzer beantragt bei AL-KO) + Password-Grant. **Client-ID/Secret im Bündel, Passwort verworfen**
  (Dietmars Entscheidung 27.10.2026, wie Husqvarna). Refresh-Laufzeit unbekannt.
- Offen: Einstellungen schreiben (rainDelay/ecoMode/rainSensor — Wertebereiche unbelegt), Mähen mit Dauer/Startpunkt
  (`manualMowing`, entryPoint-Bitmaske unbestätigt), Randmähen (`manualMarginMowing`), Messer-Reset, Fehlercode-Texte.

## Vorwerk-Kobold-Treiber (0.29.0)

- Quellen: stianaske/pybotvac (MIT), SornyKonst/Homey-App-Vorwerk-Kobold (MIT, beste Quelle, live VR300), bndtblds/homeassistant-
  vorwerk (Apache-2.0). FReichelt/ha-vorwerk-kobold ist AGPL — nicht verwenden. homebridge-vorwerk-vr7 (VR7) unbrauchbar.
- Auth0-Client `KY4YbVAvtgB7lp8vIbWQ7zLk3hssZlhR`, E-Mail-Code; Geräteschlüssel (`secret_key`) im Bündel → Steuerung unabhängig
  vom Kontoschlüssel. Neuer Roboter im Konto → neu anmelden (geraete() schreibt das Bündel nicht).
- Offen: VR7, Spot-Reinigung, Eco/Turbo/Navigation wählen, Zeitplan an/aus (enableSchedule), Karte, Echtzeit.

## Miele-Scout-Treiber (0.30.0)

- Quellen: ioBroker.mielecloudservice, astrandb/miele, pymiele (alle MIT). Alter Endpunkt `thirdparty/token` (Password-Grant + vg)
  wie ioBroker; neuer Keycloak-Endpunkt existiert (pymiele *_NEW) — falls Miele den alten abschaltet, dorthin wechseln.
- Client-ID/Secret im Bündel (Dietmars Entscheidung 27.10.2026). Offen: Echtzeit (SSE `v1/devices/all/events`), Räume
  (`v1/devices/{id}/rooms`, Format unbelegt), Spot (programId 2).

## Kärcher-Treiber (0.31.0)

- Quellen: lafriks/python-karcher (MIT) und vosadci/karcher-rcv5-ha (MIT, doc/ sehr ausführlich: PROTOCOL.md, API_SWAGGER.yaml aus
  der APK), Scratchpad `ref/ka-python`, `ref/ka-ha`. Produkt-ID `1599715149861306368` ist RCF 3 (python-karcher nennt sie falsch RCF5).
- TLS: selbst signiertes 3iRobotix-Zertifikat als Wurzel gepinnt (`RoboHubKaercher::ZERTIFIKAT`, bis 29.11.2031) — läuft es ab oder
  tauscht 3iRobotix es, scheitern REST und MQTT sichtbar. Nie auf Prüfung aus zurückfallen, ohne mit Dietmar zu sprechen.
- Erneuern: `login/token` (TokenLoginReq) live nur mit erfundenem Schlüssel geprüft (→ 401). Antwortfelder bei Erfolg unbelegt
  (angenommen wie Login: AUTH/EMQ_TOKEN/id). Passwort wird NICHT gespeichert (karcher-rcv5-ha speichert es — bei uns nicht).
- Offen: Räume/Karte (`storage-management/storage/aws/getAccessUrl`, AES mit Schlüssel aus MAC/SN), Raumreinigung (`room_ids`),
  Echtzeit (`thing/event/property/post`), Stationsaufgaben (`start_station_act`), Verschleiß zurücksetzen, Lautstärke schreiben.

## Eufy-Treiber (0.32.0)

- Quelle: jeppesens/eufy-clean (aktiv, HA) bzw. martijnpoppen/eufy-clean — **eigene „Eufy-Clean License"** (Weitergabe mit
  Namensnennung + Kennzeichnung von Änderungen). Daher NUR Protokollwissen, keinen Code übernehmen. Scratchpad `ref/eufy-*`.
  CodeFoodPixels/robovac (Apache-2.0, nicht mehr gepflegt → damacus/robovac) ist der Tuya-Weg für Altgeräte.
- Drei Welten: Protobuf-DPS („novel"), Zahlen-DPS („scalar", G50) — beide gebaut; reine Tuya-Geräte („legacy", localKey, Port
  6668 bzw. Tuya-Cloud) nicht gebaut.
- Zustand per HTTP aus der AIOT-Geräteliste (`dps`), Befehle per MQTT mit Client-Zertifikat (AWS IoT, Amazon Root CA 1 =
  `RoboHubWorx::MQTT_WURZEL`). Zertifikat + Schlüssel im Bündel (gleichwertig zu einem Zugangsschlüssel), Passwort verworfen.
- **Anker-MQTT-Server (0.68.2, skeal #262/#269):** neuere Konten nennen `aiot-mqtt-<region>.anker.com` (Kette bis GoDaddy G2, `ANKER_WURZEL`). Anmeldung + Zustand am X10 live bestätigt (17.12.2026); Befehl über den Anker-Server ohne Fehler gesendet (TLS mit G2 steht, #271), Ausführung einer Fahrt noch offen.
- Lebensdauer von user_center_token und Zertifikat unbekannt — erster Tester zeigt es. Offen: Räume (165/170), Karte (166 Stream),
  Station-Befehle (go_dry, collect_dust), Szenen (180), Echtzeit (Abo `cmd/eufy_home/{Modell}/{SN}/res`), Verschleiß zurücksetzen.

## Roborock in Mi Home / Xiaomi-Konto (0.38.0)

- Wunsch kronos (Forum 144636/77+82, 2× S5 + A72 im Mi-Home-Konto), Dietmars Auftrag 14.11.2026: QR-Code zuerst, Passwort als Rückfall.
- `libs/RoboHubXiaomi.php extends RoboHubRoborock` (Hersteller `xiaomi`): Auswertung und Befehle geerbt, nur Anmeldung, Geräteliste
  und Transport ersetzt. Dafür in RoboHubRoborock `rpc`/`rpcMehrere`/`pruefeProtokoll`/`dbg` protected.
- Quellen: Xiaomi-cloud-tokens-extractor (MIT: QR `longPolling/loginUrl` + lp, Passwort serviceLogin/serviceLoginAuth2 mit
  `hash = MD5(pw).upper`, 2FA identity/authStart → list → sendEmailTicket → verifyEmail → result/check → Auth2/end mit
  `extension-pragma` ssecurity → STS-Keks serviceToken; RC4-API), micloud (MIT: `/home/device_list` als Formular),
  hass-xiaomi-miot (Apache-2.0: code 2/3/„auth err“ = Zugang weg, passToken-Erneuern), aholstenson/miio (MIT: miIO-Paket).
  python-miio ist GPL → nicht verwendet.
- **Befehle lokal per miIO** (UDP 54321, Hello, AES-128-CBC key md5(token), iv md5(key+token), md5-Prüfsumme). Einen
  Cloud-RPC-Weg für Befehle habe ich in keiner verwendbaren Quelle belegt gefunden → bewusst nicht gebaut. Folge: Symcon und
  Roboter im selben Netz. Cloud nur für Geräteliste (Token + localip); serviceToken-Ablauf stört die Steuerung nicht.
- RC4 selbst geschrieben (OpenSSL 3 hat RC4 nur im Legacy-Provider), 1024 Bytes Schlüsselstrom verworfen.
- Bündel: userId, cUserId, ssecurity, serviceToken, passToken, agent, geraetId, server, zeit — nie das Passwort. Alle 6 h
  über passToken erneuert, Fehlschlag behält das alte Bündel. Captcha → Hinweis auf QR (kein Captcha-Feld gebaut).
- Formular: Image `QrBild` (data-URI, wie MeterHub, gegen SDK-Doku geprüft), Timer `QrWarten` 3 s, Puffer `Qr` ohne Bild.
- Nur `roborock.vacuum.*`/`rockrobo.vacuum.*` (miIO-1.0); andere `*.vacuum.*` als `protokoll` „miot“ → „noch nicht unterstützt“.
- Prüfstand `.tools/test-xiaomi.inc.php`: RC4/Signatur gegen eigene Python-Nachbildung, miIO-Paket gegen openssl-CLI;
  6/6 Gegenproben gefangen. **Noch nie an einem echten Gerät** — Tester kronos.

## Roborock-Karte (0.39.0)

- `libs/RoboHubRoborockKarte.php` für beide Wege (Roborock-Konto + Mi Home), Bild über `RoboHubKartenbild::sauger()` mit Kodierung
  „rahmen" (Raum n → n << 2, Wand 63 << 2, Boden 62 << 2). Quellen: python-roborock (Apache-2.0, 301-Dekoder), vacuum-map-parser-roborock
  (Apache-2.0, rr-Format), Xiaomi-Cloud-Map-Extractor (MIT, getmapfileurl). python-miio (GPL) nur Wissen.
- Unbelegt/offen: Bytes 8–15/18–23 des 301-Kopfs, echte Bildkopflängen (darum Felder vom Kopfende), Format des Mi-Home-Kartennamens,
  ob Saros/Qrevo immer pv 1.0 melden. B01 (Q7/Q10) hat ein anderes Kartenformat — nicht gebaut. Sperrzonen/virtuelle Wände (Blöcke 9/10)
  nicht gezeichnet. Live-Karte = ein MQTT- bzw. miIO+Cloud-Abruf je Live-Takt.
- **CONNACK 4/5 nie als Abmeldung werten** (0.45.0, `connackFehler`): Roborock drosselt so (python-roborock). Viele kurze
  MQTT-Sitzungen (Abruf + Live-Takt je Roboter) lösen das aus.
- **Dauerhafte Konto-Verbindung (0.50.0):** Client Socket des Kontos → Roborock-MQTT, alle Anfragen über `transport`
  (`RoboHubKonto::ueberDauerverbindung`, Postfach-Ring in Puffern), Einzelsitzung nur ohne stehende Verbindung. Annahme: Symcon führt
  `ReceiveData` parallel zur wartenden `ForwardData`-Kette aus — **live unbestätigt**. Falls nicht: Anfragen laufen 10 s in den Timeout
  („antwortet nicht"), dann umbauen (z. B. Antwort per Puffer + späterer Abruf). CONNACK 4/5 der Daueranmeldung → 15 min Pause.
- **Stumme Dauerverbindung (0.52.2, Forum lugge 144636/179):** Roborock hält die Verbindung offen und beantwortet Pings, liefert aber
  stundenlang KEIN PUBLISH (weder Antworten noch Pushes). Ping-Wächter greift nicht. Wie python-roborock HealthManager: 3 Anfragen in
  Folge ohne Nachricht auf ihrem Thema → `echtzeitKonfigurieren(true)`, höchstens alle 30 min (`dauerGesund`, Puffer je Konto).
  Bei lugge (1 Roboter) liefen Antworten bis dahin → die 0.50.0-Annahme „ReceiveData parallel zu ForwardData“ trägt.
  **Live bestätigt 24.11. (lugge #187):** Verstummen etwa alle 3 h 07 min, Neuaufbau nach ~6 min heilt jedes Mal. Seit 0.53.1
  Warnung nur, wenn der vorige Neuaufbau ohne Antwort blieb (Puffer `DauerUngeheilt`).
- **Vorbeugender Neuaufbau (0.59.0, lugge #192):** Archiv „Erreichbar“ 24.–27.11.: 19 von 27 Ausfällen genau 3:00:47–3:00:51
  nach dem letzten Wiederkommen, Dauer stets 6:21 (3 Abrufe à 2 min bis zum Neuaufbau); kurze Aussetzer dazwischen setzen die
  3-h-Uhr nicht zurück → Uhr läuft ab Verbindungsaufbau (Server-Sitzung), nicht ab letzter Nachricht. `dauerGesund(true)`
  baut neu auf, wenn `Mqtt.seit` ≥ 2 h 30 min (`DAUER_VORBEUGEND` 9000 s seit 0.59.1, alsk1 #194; vorher 9900), höchstens einmal je Zeitraum (Puffer
  `DauerVorbeugend`), direkt nach einer beantworteten Anfrage. python-roborock hat keinen solchen Takt (nur HealthManager +
  Abo-Leerlauf 60 s). Kein eigenes Roborock-Cloudkonto auf Dietmars Privat-Symcon → Wirkung nur über lugge prüfbar.
- **Nächtlicher Abstecher + „Lädt“ bei 100 % (0.62.0, lugge #222):** Saros 20 meldet jede Nacht 03:26:17–19 für 3–4 s 3 „Bereit“,
  dann wieder 8; „Erreichbar“ ~03:27 für 10–30 s weg (vermutlich Firmware-Neustart, unbelegt). In der Station dauerhaft 8 „Lädt“ auch
  bei 100 % — 100 „Geladen“ kam nie. Gerät (herstellerneutral): 4 + Akku ≥ 100 → 5 + `Laedt` false; „seit“ übersteht Rückkehr binnen
  120 s (`ZustandSeit`). Vorbeugender Neuaufbau (0.59.x) laut lugge erfolgreich: keine Ausfälle mehr im Archiv.
- **Pufferlimit (0.68.3, lugge #273):** Symcon löscht ALLE Puffer einer Instanz, wenn sie zusammen 1024 kB übersteigen (Namen +
  Inhalte; einzelner Puffer > 512 kB wird gekürzt, > 256 kB warnt — SetBuffer-Doku). Postfach nur noch bei wartender Anfrage
  (`PostfachWartet`), Ring 32, danach geleert. Neue große Puffer immer gegen diese Grenze rechnen.
  Hindernisfotos seit 0.69.5 je Foto ein Puffer, höchstens 200 000 Bytes (power1625 #275, L10s).
- **Client Socket ist für Nutzer gesperrt** (GetConfigurationForParent): Notbehelf NIE „im Socket Geöffnet aus/an“ empfehlen
  (Fehler in Forum #181/#182, alsk1 #184). Seit 0.52.3 Knopf „🔁 Echtzeit jetzt neu verbinden“ (`EchtzeitNeuVersuchen`) immer
  sichtbar bei eingeschalteter Echtzeit; hebt Zertifikatssperre auf, Drosselpause (`EchtzeitPauseBis`) bewusst nicht.
- 0.43.0: Block 17 = Unterkarte (ein Byte je Bildpunkt, gleicher Index wie Block 2): Bit 1 Teppich, Bit 8/16 in der App
  ausgeblendet (vacuum-map-parser-roborock `_parse_submap`, image_parser `removed_map` → außen). `unterkarteAnwenden()` per
  strtr + String-AND (schnell auch bei 1 Mio. Punkten). Teppich nur mit Eigenschaft `KarteTeppich`, Option reist als
  `Teppich` in der Kontoanfrage. **Noch nie an echter Karte gesehen** — Debug „Karte" zeigt „ausgeblendet n Punkte, Teppich n Punkte".
- **Abruf schlank (0.67.12, lugge #252):** Saros 20 beantwortet nur wenige Anfragen kurz hintereinander (nie 5 von 5, dnd/volume
  auch einzeln meist nicht, Raumabfrage direkt nach dem Abruf nie). Je Abruf nur get_status + eine zufällige seltene Abfrage
  (`seltenAuswahl()`, Mi Home überschreibt: alle), nachgefragt nur get_status. Anfragen je Roboter über die Dauerverbindung per
  Semaphore nacheinander (0.67.11); bei Neuaufbau nicht senden. **Live bestätigt (lugge #257, Dumps 12.–14.12.):** ~2.100 Abrufe,
  1 ohne Antwort; Raumabfrage alle 6 h 6/6 durch; seltene Werte gleichmäßig verteilt; „Erreichbar“ seit 0.67.12 ohne Ausfall.
  Beim nächtlichen Abstecher 03:26 meldete dss einmal 2212 (Frischwasser „leer“) — einzelner Abruf, beobachten.
- Stationsteile `strainer_work_times`/`cleaning_brush_work_times` sind Zähler (150/300), keine Sekunden → bisher nur Prozent.
  **Belegt (Forum alsk1 #214, 03.12.2026, App-Historie):** `strainer_work_times` zählt Moppwäschen (10 Wäschen = −10). Seit 0.59.7:
  `WaschwanneWaeschen` „Waschwanne: verbleibende Moppwäschen“ (150 − n), Name kurz „Waschwanne“ (alter Standardname wird ersetzt). Reinigungsbürste (300) vermutlich ebenso, unbelegt.
  `TEILE` im Gerätemodul: Position = Wert der Variable „Verbrauchsteil zurücksetzen“ → nur hinten anfügen.

## Roborock Q7 / B01 (0.54.0)

- Quelle python-roborock 93f0d98 (Apache-2.0). A01 = Dyad/Zeo (keine Roboter). B01: Modellkennung „sc“ = Q7 (gebaut,
  `libs/RoboHubRoborockQ7.php`), „ss“ = Q10 (eigenes DP-Protokoll, nicht gebaut). Nur MQTT, gleiche Themen wie 1.0.
- Rahmen „B01“: AES-128-CBC, Schlüssel = localKey, IV = md5hex(%08x(random) + B01_HASH)[9:25] als Text. Inhalt doppelt
  gepolstert (encode_mqtt_payload polstert, _encode polstert erneut) — bewusst nachgebaut. Antwort dps 10001 = JSON-Text.
- Teile = verbrauchte Minuten (Lebensdauer 300/200/150/180/30 h). Dauer/Fläche: Einheit unbelegt → nicht angezeigt.
- **Karte/Räume (0.55.0):** get_map_list → upload_by_mapid → Teile 300/301 → Base64 → ECB(Kartenschlüssel aus `sn` + Modellkürzel)
  → Hex → zlib → SCMap-Protobuf (`RoboHubRoborockQ7Karte`, eigener Protobuf-Leser). Raster 0/127/128, Räume per Flutfüllung
  ab Namensposition (Umrisse als Grenze). Prüfstand mit echter Aufnahme `.tools/roborock/q7-karte-sc05.bin.gz` (Apache-2.0).
  Raum-IDs > 61 bleiben ungefärbt (Kodierung „rahmen“). `sn` erst ab 0.55.0 in der Geräteliste.
- **Bereiche (0.56.0):** `ROBO_BereichReinigen` allgemein (Meter wie „Position X/Y“ → `RoboHubKartenbild::mmPunkt`),
  Roborock 1.0 `app_zoned_clean` (Valetudo), Q7 prefer_type 4 → set_zone_points (Weltmeter) → set_zone_clean. Q7-Karten-mm
  = Weltmeter × 1000 (ohne den 25500-Versatz der python-roborock-„common“-Koordinaten). Q7 nur 1 Durchgang.
- **Live-Karte per Push (0.57.0):** Q7 pusht SCMap-Rahmen 300/301 ungefragt beim Reinigen (python-roborock 7.32.0
  update_from_push, nur Typ 0). `pushLesenThema(..., array &$zustand)` — Zwischenstand im Konto-Puffer `PushZustand`;
  Drossel 5 s; Roboter-Daten `['karte' => …]` allein → `pushKarteUebernehmen`, 30-s-Abruf ruht 45 s (Puffer `PushKarte`).
  Auch die Antwort auf upload_by_mapid läuft bei Dauerverbindung durch pushVerarbeiten (Typ 0 → harmlos dieselbe Karte).
- Offen: Echtzeit-Pushes der Zustandswerte, Teile zurücksetzen, Bereiche in der Kachel aufziehen, Bereiche für
  Dreame/Ecovacs & Co. **Nie an einem echten Q7.**

## Roborock-Reinigungsmodus (0.40.0)

- `set_clean_motor_mode` nach python-roborock `v1_clean_modes.py`. Fähigkeitsbits (`DeviceFeatures`) liest RoboHub nicht; „Wischen“
  über die Kurzmodell-Liste `OHNE_NUR_WISCHEN` (aus `PRODUCTS_WITHOUT_PURE_CLEAN_MOP`), unbekannte Modelle gelten als fähig.
  Ob das Gerät einen Wasser-Regler hat, ist bei Wasser aus unbekannt → 202, sonst 235. Offen: „Saugen, dann Wischen“
  (`set_customize_clean_mode` mit `seq_type`, ganze Raumtabelle schreiben), Route wählen.

## Karte als Medienobjekt (0.42.0)

- Wunsch alsk1 (Forum 144636/105, IPSView ohne WebView). `KarteMedium` → Medienobjekt Ident `KarteBild` unter dem Roboter,
  `RoboHubKartenMedium::bild()` zeichnet mit GD (Kachel-Overlays ins Bild). Symcons PHP bringt GD mit (Privat 18.11.2026: PHP 8.5.12,
  GD + imagepalettetotruecolor + mbstring vorhanden) — ohne GD nur das Kartenbild. Schrift: eingebaute GD-Schriften (ISO-8859-2), keine
  Schriftdatei (Store: Dateizugriff). Live offen: Darstellung in IPSView, Größe der Schrift.
- 0.48.0: `PositionVariablen` → Position X/Y (m ab oberer linker Bildecke) + Blickrichtung, aus `Karte.roboter` (Prozent) × Geometrie.
- 0.47.0: mit Geometrie fester Maßstab 80 px/m (alsk1 #132: Geschosse in IPSView nicht maßstabsgleich zu bekommen), Marker in echter Größe.

## Eufy-Mäher-Treiber (0.34.0)

- Quellen: Thomvanoorschot/ha-eufy-e15 (MIT, Datenpunkte, Schlüsselweg), jasonacox/tinytuya (MIT, Tuya 3.5), Scratchpad `ref/`. keesmod/eufy-robomow-ha ohne Lizenz → nicht
  verwenden. mega-yfue/eufy-sdk PR 366 belegt, warum der Cloud-Weg beim E15 nicht geht (nicht in der AIOT-Liste, MQTT-Abo abgelehnt).
- Rückgabecode: Geräterahmen tragen ihn vorn (tinytuya `no_retcode=False`); bei Meldungen ist das nur aus dem Code gefolgert, deshalb tolerant (`inhaltAus`).
- **Noch nie an einem echten Gerät und nicht gegen tinytuya gelaufen** (fremden Code auszuführen war hier gesperrt). Erster Tester: sirkentucky (Forum 144636/58), Rohdaten zeigen `properties`/`stand`.
- Offen: E18/C15 (Produkt-ID unbekannt, Protokoll vermutlich gleich), Echtzeit über Dauerverbindung (`Reports` kämen sofort, hier nur beim Abruf), Mähverlauf, Cloud-Einstellungen.

## Formular: Aufbau (0.33.0)

- Verbund-Konvention SUITE.md 3a, zentral im Trait `RoboHubFormular`: Module liefern `robohubFachpanels()` (Schlüssel = stabiler
  Name, Null = Panel gibt es gerade nicht); ab drei benannten Panels erscheint „🪟 Formular: Aufbau" (Property `FormLayout`).
  Neues Fachpanel = neuer Schlüssel in `robohubFachpanels()`, Schlüssel nie umbenennen (sonst verliert der Nutzer seine Wahl).
  Konfigurator hat ein Fachpanel → kein Panel. Prüfstand `.tools/test-formlayout.inc.php`.

## Sprache / Übersetzung (0.35.0)

- Quelltexte im Code englisch, Deutsch in `libs/locale.json` (Haupttabelle) → `php .tools/locale-bauen.php` kopiert sie in die drei
  Modulordner (Prüfstand vergleicht). Treiber kennen kein `$this->Translate` → `RoboHubText::t('English %s', …)` (Sätze),
  `RoboHubText::wert()` (Tabellenwerte erst bei der Anzeige), `RoboHubText::tag()` (Wochentage). Übersetzer setzt jedes Modul im Konstruktor.
- **Kennungen bleiben deutsch:** Idents, FELDER-/TEILE-Schlüssel, Ecovacs-/Roborock-/Dreame-Teilewerte, Befehlsschlüssel, Aliase
  (Verbund: einheitlich deutsch). Logik nie an angezeigten Text hängen (sonst bricht sie in einer Sprache).
- Kachel: `KACHEL_TEXTE` im Roboter, `T()` in module.html. Neuer Kacheltext = Schlüssel in `KACHEL_TEXTE` + locale.
- **Formulare NICHT selbst übersetzen (Store-Punkt 25, seit 0.36.0):** feste `caption`/`label`/`confirm` und Einleitungs-/Doku-Zeilen
  als englisches Literal + locale.json-Eintrag, die Konsole übersetzt. `t()` im Formular nur mit eingesetzten Werten; Listenzeilen-Werte
  übersetzt die Konsole nicht → dort selbst. Prüfstand liest Formulare über `konsole()`. Live-Befund 04.11.: Konsole/WebFront übersetzen
  exakt passende Texte auch in Kacheln in die Browsersprache nach.
- Haupttabelle ist `libs/locale.json` (direkt bearbeiten, dann `php .tools/locale-bauen.php`).
- Debug-Ausgaben (`SendDebug`) bleiben deutsch. Englischer Prüflauf: `ROBOHUB_SPRACHE=en php .tools/test-robohub.php`
  (deutsche Prüftexte schlagen dort erwartungsgemäß fehl; zum Durchsuchen nach deutschen Resten gedacht).

## Dreame-Raumstart: 5. Feld (0.45.0)

- Tasshack `clean_segment`: `1 if capability.customized_cleaning else index`, Fähigkeit = 4.26 beantwortet. Bis 0.44.0 fest 1
  (Forum power1625 144636/126, L10s Pro Ultra Heat: 2 Durchgänge, zweiter nur im letzten Raum). Ob Barny 4.26 liefert: Debug „Befehl".

## Kachel: Einstellungen und Details (0.44.0)

- Wunsch hbraun (Forum 144636/121, Worx). `KACHEL_EINSTELLUNGEN` mit Auswahlliste (Attribut `Optionen`) UND Aktion → Auswahlfeld;
  `hatAktion()` liest `VariableAction` (live = Instanz-ID). Eigene Seite: Befehl `Einstellung` nur für Felder aus `einstellungen`
  der aktuellen Kachel-Daten (Positivliste — Gegenprobe im Worx-Test). Nach `setze`/`einstellung` erneut `kachelAktualisieren()`,
  sonst springt das Auswahlfeld bis zum nächsten Abruf zurück.
- **Kein `<select>` in module.html** (0.46.0): IPSViews WebView öffnet native Aufklapplisten nicht (Forum hbraun 144636/127) →
  `wahlKnopf`/`wahlListe`. Prüfstand wacht darüber.
- `KACHEL_DETAILS` nur Anzeige; Mäher-Namen über `MAEHER_NAMEN` (Variablennamen nicht umbenennen — Name gehört dem Nutzer).

## Vertrag robot_activity (0.37.0)

- `ROBO_GetActivity` für FrigateHub (Konzept `Nextcloud/Claude/FrigateHub-Roboter-Konzept.md`): Unterdrückung von Fehlalarmen,
  wenn ein Roboter im Bild ist. **Nie eine Cloud-Anfrage darin** (wird bei jedem Kamera-Ereignis aufgerufen). Felder nur additiv
  ändern (Minor), moving/outsideStation-Mengen sind Vertragsinhalt — ein neuer ZUSTAND_ muss dort bewusst eingeordnet werden.

## Prüfen

```
php .tools/test-robohub.php   # 0 = alles bestanden (läuft auch in der CI)
```

Der Prüfstand simuliert IPSModule und die Cloud (`FakeCloud` ersetzt nur `http()`). Laufzeit ~11 s (0.67.3; vorher 109 s) —
echte Wartezeiten im Prüfstand vermeiden (IPS_Sleep ist dort leer, Schleifen zusätzlich nach Runden begrenzen).

**Laden (0.67.3):** Autoloader in `libs/RoboHubModell.php` — Klasse `RoboHubXyz` muss in `libs/RoboHubXyz.php` stehen (Nebenklassen
nur, wenn sie ausschließlich aus ihrer Hauptdatei heraus benutzt werden). Neuer Hersteller = Eintrag in `RoboHubKonto::TREIBER` und Klasse `extends RoboHubTreiberBasis` (0.67.4: Debug, HTTP, Leerfassungen —
nur überschreiben, was der Hersteller kann; Zeitgrenzen per `HTTP_ZEIT`/`HTTP_VERBINDEN`);
keine Treiber per `require_once` ins Konto ziehen (Prüfstand wacht darüber).

**Teile (0.67.5):** Roboter-Instanz = `RoboHubGeraet/module.php` + Traits `libs/RoboHubGeraet{Bilder,Kachel,Panels,Meldungen}.php`;
öffentliche Methoden (ROBO_-Befehle, GetVisualizationTile, ProcessHookData, Destroy …) NUR in module.php (Prüfstand). Dreame =
`RoboHubDreame.php` + `RoboHubDreame{Einstellungen,Karte,Kamera}.php`. Konstanten bleiben in der Klasse (keine Trait-Konstanten,
erst PHP 8.2). Neue Methode → in den Teil, zu dem sie gehört.
Mutationsprobe 11.10.2026: 10/10 gezielt eingebaute Fehler gefangen. Live-Test bleibt
Pflicht: Dietmars Aqua10 Ultra Roller Complete (Dreamehome) und MOVA-Mäher (MOVAhome).

## Branch-Modell

**`main` und `beta` laufen gleich** (Dietmars Entscheidung 11.10.2026: „Du kannst alles auch
nach main pushen") — jeder Push geht auf beide, aber nur bei grünem Prüfstand:
`php .tools/test-robohub.php >/dev/null && git push origin beta && git push origin beta:main`
(nie mit `;` verketten). `LICENSE_URL` zeigt auf `main` (PolyForm von Anfang an).
