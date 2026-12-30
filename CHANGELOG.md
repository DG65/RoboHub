# Changelog

Ältere Versionen: [CHANGELOG-Archiv.md](https://github.com/DG65/RoboHub/blob/main/CHANGELOG-Archiv.md)

## 0.72.0 (unveröffentlicht, 30.12.2026)

- **Anmelde-Assistent im Konto** (ab Symcon 9.1, Dietmars „Ja“ vom 30.12.2026): mehrseitiges Popup Hersteller → Zugangsdaten →
  Bestätigung (E-Mail-Code, QR-Code, HOME-Taste) → Ergebnis, öffnet sich bei einem nicht angemeldeten Konto von selbst. Passwörter
  und Codes gehen nur als Parameter an die Anmeldefunktion (SUITE.md 9l). Hersteller, Region und Konto stehen danach im Attribut
  `Anmeldeangaben`, nicht in den Eigenschaften; im Formular ist nichts zu übernehmen. Ein gescheiterter Versuch lässt den bisherigen
  Zugang unangetastet. Unter Symcon 9.0 bleibt das bisherige Formular. Prüfstand + Gegenproben; **an einer echten Konsole noch ungeprüft**.

## 0.71.0 (23.12.2026)

- **OpenNeato: Firmware prüfen und aufspielen** (Dietmars Wunsch): Das Konto fragt einmal täglich GitHub (`releases/latest`,
  abschaltbar), Variable `FirmwareUpdate`, Hinweis in der Kachel. `ROBO_FirmwareAktualisieren` bzw. Knopf im Formular lädt die
  Datei der Bauart, prüft SHA-256 aus `checksums.txt` und die Chip-Nummer, lädt per `/api/firmware/update` hoch und bestätigt erst,
  wenn die neue Version läuft. Nur untätig in der Station. Prüfstand + Gegenproben; am 23.12.2026 an einem D7 erprobt (0.15 über 0.15, 64 s).
- **Fix: Symcon-Mindestversion** in `library.json` wieder 9.0; 0.70.2 trug dort versehentlich die Modulversion. Prüfstand prüft sie jetzt.

## 0.70.2 (23.12.2026)

- **OpenNeato: weitere Einstellungen** (Dietmars Hinweis): Fahrstil (Normal/Besonders vorsichtig/Gründlich/Schnell, `navMode` per
  `PUT /api/settings`, wirkt ab der nächsten Reinigung), Kanten-Reinigung, Tastentöne, Melodien, Warntöne und Standby-Leuchten.
  Fahrstil und Kanten stehen auch in der Kachel. Pause und Fortsetzen über die Kachel am 23.12.2026 an einem D7 bestätigt.
- **Fix: Fehlermeldungen beim Modul-Update** („Kann Schnittstellen-Instanz nicht erstellen … InstanceInterface is not available“,
  auf Privat am 23.12.2026 je Roboter einmal): `ApplyChanges` des Roboters fragte sofort das Konto, das Symcon erst danach
  startet. Die Kontozuordnung läuft jetzt immer über den 15-Sekunden-Takt „Zuordnen“. Folgenlos für den Betrieb.

## 0.70.1 (23.12.2026)

- **OpenNeato: gefahrener Weg bleibt auf der Karte** (Dietmars Hinweis auf die „Clean Map“ von OpenNeato): `karte()` liefert den
  Weg jetzt auch ohne laufende Fahrt, und `ladeRaeume()` übernimmt Weg und Position, wenn der Treiber sie mitschickt; vorher
  ließ es beides fallen. Prüfstand mit nachgestellter 42-Minuten-Fahrt (1280 Punkte) + Gegenprobe.

## 0.70.0 (23.12.2026)

- **Neuer Hersteller: Neato Botvac D3–D7 mit OpenNeato** (Dietmars Auftrag, Botvac D7 Connected „Barny I“): Treiber
  `libs/RoboHubOpenNeato.php` nach OpenNeato v0.15 (MIT), lokal per HTTP ohne Anmeldung. Zustand, Akku, Fehler (deutsch),
  Hinweise, Start/Pause/Stopp/Station/Orten, Saugstufe, Behälter voll, letzte Reinigung, Karte der überfahrenen Fläche mit
  Live-Weg. Für schwaches WLAN: Lesen einmal wiederholt, Zusatzwerte enden beim ersten Aussetzer, Befehle nie wiederholt.
  Prüfstand + Gegenproben. Am echten D7 Auslesen und Karte geprüft (nur lesend), Befehle und Reinigungsfahrt noch nicht.

## 0.69.5 (22.12.2026)

- **Dreame/MOVA: Puffer der Hindernisfotos** (Forum power1625 144636/275, L10s): „Buffer 'HindernisVoll' is over 256kB“ bei jedem
  neuen Hindernis. Alle drei Originalfotos lagen base64 in einem Puffer. Jetzt je Foto ein Puffer (`HindernisFoto0…2`), höchstens
  200 000 Bytes (`HINDERNIS_PUFFER_MAX`, zusammen unter 1024 kB); größere Fotos werden auf 1280/960/640 px verkleinert, sonst
  ungepuffert (kommen beim Antippen noch einmal vom Roboter). Das Medienobjekt bekommt das gerade geholte Original direkt.
  Alter Sammelpuffer wird geleert. Prüfstand + 2 Gegenproben. Am L10s ungeprüft.

## 0.69.4 (20.12.2026)

- **Teile-Balken wirklich bündig** (Dietmar, Tablet-Foto nach 0.69.3): Auf dem Tablet ist die Schrift breiter, „146 h“ und der
  Zurücksetzen-Knopf brachen bei manchen Kacheln zweizeilig um; weil 0.69.3 von unten ausrichtete, rutschten dort Prozent und
  Balken nach oben. Jetzt Ausrichtung von oben: `teilNamenAngleichen()` misst nach dem Zeichnen den höchsten Teilenamen und gibt
  allen Namensfeldern diese Mindesthöhe; die Fußzeile sitzt unten (`margin-top:auto`). Geprüft auch mit erzwungenem Umbruch:
  alle Balken y = 1063. Prüfstand + Gegenprobe.

## 0.69.3 (20.12.2026)

- **Teile-Kacheln bündig, große Karte eingepasst** (Dietmar, Tablet-Fotos nach 0.69.2): Namen mit 1–3 Zeilen schoben Prozent und
  Balken unterschiedlich weit nach unten, „100 %“ brach um. Jetzt füllt der Name den Platz oben (`flex:1 0 auto`), Prozent/Balken/
  Stunden stehen unten bündig, Prozent ohne Umbruch. Die vergrößerte Karte wird wie die Breitansicht gemessen eingepasst
  (`einpassen(format, '.gross', grossKarteH)`), vorher blieb unten Platz frei. Geprüft 1950 × 1140: alle Balken y = 1063,
  große Karte reicht bis 13 px über den Rand. Prüfstand + Gegenprobe.

## 0.69.2 (20.12.2026)

- **Breitansicht mit Bedienung neu aufgeteilt** (live auf Privat nach dem Update; Dietmar „Das geht auch besser!“ mit Tablet-Fotos,
  Vorschlag der IPSView-Sitzung 20.12.): Meine Vorschau zu 0.69.0 lief mit Daten ohne Bedienung. Mit Bedienung wurde die rechte
  Spalte 1049 px hoch, die Seite 1401 px statt 1140, links und unter der Karte blieb Fläche leer. Jetzt ab `BREIT_AB`:
  links Zustand, Knöpfe, „Raum reinigen“ und „Einstellungen“; Mitte Karte und darunter die Teile-Kacheln in EINER Reihe
  (Raster `--n` = höchstens 7 je Reihe, Name über die volle Kachelbreite, Zurücksetzen unten neben Stunden); rechts Station,
  Zeitpläne, „Zuletzt erkannt“, Überblick, Details, Stand. Kartenhöhe nach dem Zeichnen gemessen (`breitEinpassen`, gemerkt in
  `breitKarteH`, kein Springen beim 15-s-Neuzeichnen), Kartenbild mit `aspect-ratio`, damit die Höhe vor dem Laden stimmt.
  Teilenamen mit Silbentrennung. Geprüft mit echten Bedien-Daten: Barny 1950 × 1140 mit Umfrage-Hinweis 1140 px, alle 7 Teile in
  einer Reihe, Karte 632 × 728; LiDAX 3 Teile, Karte 777 hoch; 400 px unverändert ohne seitliches Scrollen. Prüfstand + Gegenprobe.

## 0.69.1 (20.12.2026)

- **Hook-Adressen zum Kopieren** (Dietmar 20.12.): Symcon-Formulare haben kein Kopier-Element (Doku geprüft: Label/
  ValidationTextBox/Button/PopupAlert), ein Label lässt sich nicht markieren. Deshalb jetzt zwei Textfelder ohne `name` (keine
  Eigenschaft, nichts wird gespeichert) mit voller Adresse `http://<IP>:3777/hook/robohub<ID>[?key=…]`. IP geraten über
  `Sys_GetNetworkInfo()`: private IPv4 ohne Docker-/VM-Brücken mit dem meisten Verkehr, sonst Platzhalter `<Symcon-IP>`.
  `ROBO_NeuerWebSchluessel` lädt das Formular neu (`ReloadForm`) statt eine Label-Beschriftung zu ändern.
- Hinweis auf der Seite ohne Freigabe sagt jetzt, wo die Bedienung eingeschaltet wird.

## 0.69.0 (20.12.2026)

- **Breitansicht für Tablet, Handy untereinander** (Dietmars IPSView-Tablet, WebView 1950 × 1140, über die IPSView-Sitzung 20.12.):
  Bisher drei Spalten oben, die untere Hälfte leer, Karte ~610 px, Teile nur „Alle 7 in Ordnung ›“. Jetzt eine Seite für alle
  Breiten: ab `BREIT_AB` = 1400 px Mittelspalte doppelt so breit, Karte so hoch wie die Seite abzüglich Teile-Reihe (mind. 14 em),
  Verbrauchsteile als Kacheln (`teilKachel`, Balken, Stunden/Wäschen, Zurücksetzen über dieselbe Rückfrage `teilAktion`) über die
  ganze Breite. Unter 560 px Karte in voller Breite, höchstens 60 % der Höhe. 560–1399 px unverändert. Geprüft mit echten Daten
  (Barny, LiDAX) in 1950 × 1140 (passt ohne Scrollen, ohne Umfrage-Hinweis) und 400 × 860. Prüfstand + Gegenprobe.

## 0.68.3 (17.12.2026)

- **Roborock: Pufferlimit beim Reinigen** (Forum lugge 144636/273, Saros 20): fünfmal „Buffer went over hard limit of 1024kB.
  Clearing!“ während einer Reinigung. Laut SetBuffer-Doku löscht Symcon alle Puffer der Instanz, sobald sie zusammen 1024 kB
  übersteigen. Das Postfach der Dauerverbindung hielt jede Nachricht in einem Ring aus 256 Plätzen (base64), beim Reinigen
  lief er über. Jetzt nur noch ablegen, wenn eine Anfrage auf dieses Thema wartet (`PostfachWartet`), danach ihre Plätze leeren;
  Ring 32 Plätze. Pushes laufen unverändert über `pushVerarbeiten`. Prüfstand (300 Pushes à 20 kB < 1024 kB, Antwort kommt
  weiter an) + 3 Gegenproben gefangen. Live ungeprüft.

## 0.68.2 (16.12.2026)

- **Eufy: Ankers eigener MQTT-Server** (Forum skeal 144636/262, X10 Pro Omni, SymBox Pro, Symcon 10.0): `get_user_mqtt_info` nennt
  `aiot-mqtt-eu.anker.com` statt `*.iot.*.amazonaws.com`, RoboHub lehnte die Anmeldung ab. `RoboHubEufy::mqttWurzelFuer()` ordnet
  jedem zugelassenen Server seine Wurzel zu: AWS → Amazon Root CA 1, `aiot-mqtt-<region>.anker.com` → Go Daddy Root G2
  (`ANKER_WURZEL`, aus dem macOS-Systemspeicher, SHA-256 45:14:0B:…:8E:DA). Live 16.12.: TLS zum Anker-Server mit G2 gelingt, mit
  Amazon-Wurzel nicht. Fremde Server bleiben abgelehnt. Prüfstand + 3 Gegenproben gefangen. Ob Anmeldung/Themen am Anker-Server
  genauso laufen wie bei AWS (jeppesens/eufy-clean verbindet sich ohne Unterschied), zeigt erst skeal.

## 0.68.1 (16.12.2026)

- **Dreame/MOVA: Feuchtigkeit aus dem letzten Stand, wenn Block 28 fehlt** (Forum AKL 144636/261, MOVA P50 Ultra `mova.vacuum.r2519a`):
  „Wassermenge“ wurde um 03:40 geschrieben, obwohl das Gerät 28.1 liefert. 28.1 ist ein eigener Abfrageblock; bleibt er aus
  (Aussetzer, danach 1 h Blocksperre), galt das Gerät als altes Modell. Jetzt übernimmt `zustand()` 28.1 aus `$geraet['stand']`
  (Schnappschuss). Prüfstand + 1 Gegenprobe gefangen.
- Live bestätigt von AKL (#261): Feuchtigkeit (20) und Reinigungsroute (Intensiv) lesen = App. „Dining rnom“ war ein alter Name im
  Roboter — nach Umbenennen in der App und „Räume laden“ richtig.

## 0.68.0 (13.12.2026)

- **Kachel-Abschnitt „Station“** (Umfrage Forum 144636/202, Stand 13.12.: 4 Teilnehmer, Aufbau 1× Reiter / 1× wie bisher /
  2× egal → keine Reiter; Stationswerte eindeutig gewünscht). `kachelStation()` liefert `station` (Zustand, Restzeit
  Trocknen, Behälter mit Ampel, Fehler, Einstellungen, Teile); Stationseinstellungen (`STATION_EINSTELLUNGEN`) und
  Stationsteile (`STATION_TEILE`, nicht beim Mäher — dort ist die Reinigungsbürste am Roboter) wandern aus „Einstellungen“
  bzw. „Verbrauchsteile“ dorthin. JS `stationBlock()`, `teilZeile()`, `einstellungsZeilen()`. Schalter `KachelStation`
  bleibt (Beschriftung angepasst).
- **Roborock: Station** (python-roborock StatusV2 + HA core roborock, beide Apache-2.0): nur bei `dock_type` > 0
  `dock_error_status` → „Stationsfehler“ (Texte aus RoborockDockErrorCode), `dry_status`/`state` 22/23/25 → „Station“
  (Bereit/Entleert/Wäscht/Trocknet), `rdt` (Sekunden, HA native_unit SECONDS) → „Trocknen: Restzeit“ in Minuten. Saros 20
  (lugge) liefert alle drei bei jedem Abruf (dock_type 43).
- **Befehl 10 „Stationsfehler beheben“** (`ROBO_StationsfehlerBeheben`): `resolve_error {"error_code": n}` mit dem gemeldeten
  Stationsfehler (python-roborock `StatusTrait.resolve_error`, HA-Knopf `resolve_dock_error`). Roborock-Treiber meldet ihn per
  `befehlsumfang()` nur mit Station, die `dock_error_status` liefert (nicht Q7). Ohne Fehler: verständliche Ablehnung, nichts
  gesendet. **Live ungeprüft.** Prüfstand + 6 Gegenproben gefangen.
- **Dreame/MOVA: Feuchtigkeit 28.1** (Forum AKL 144636/254, MOVA P50 Ultra: beim Wischen keine Wassereinstellung). Geräte mit
  28.1 bekamen schon bisher keine „Wassermenge“ (4.5 wirkungslos), aber auch nichts anderes. Tasshack (MIT) WETNESS_LEVEL 28.1,
  number.py 1–32 (1–15 nur xiaomi.vacuum), Schreiben `set_properties 28.1`; App-Stufen 5/16/27 aus `_water_volume_to_wetness`.
  Barny r9547a liefert 28.1 = 16 (live gelesen 13.12.). Schreiben live ungeprüft. 4 Gegenproben gefangen.
- Übersetzungen je Echtzeit-Meldung gespart (Grenze 50 im Prüfstand war mit dem Stationsabschnitt erreicht): reine Zahlen ohne
  Translate (`RoboHubText::t`), Dreame-Stationstext nur den aktuellen übersetzen (vorher alle acht — dabei standen „Ready“,
  „Drying“, „Paused“ unübersetzt in der Variable „Station“), Reinigungsmodi englisch in den Optionen (vorher doppelt übersetzt).
- Dreame/MOVA: Debug „Karte“ zeigt die Räume so, wie sie in der Karte stehen (Typ, Index, Name, Rohwert) — Forum AKL #254:
  „Esszimmer“ kam als „Dining rnom“ an, der Text steht in keiner RoboHub-Tabelle (RAUMTYPEN sagt „Dining room“), stammt also
  aus dem Namensfeld der Karte. Ursache offen bis zu AKLs Debug-Zeile.

## 0.67.12 (12.12.2026)

- **Roborock: je Abruf nur Zustand + eine seltene Abfrage** (Forum lugge 144636/252, Saros 20, Mitschnitt 11.12. 14:41 bis
  12.12. 08:18, 841 Abrufe mit 0.67.11). Nie 5 von 5, meist genau 3 (status, consumable, clean_summary). get_dnd_timer und
  get_sound_volume blieben auch einzeln nachgefragt meist ohne Antwort (dnd 83 von 570, Lautstärke 258 von 570); die Raumabfrage
  alle 6 h direkt nach dem Abruf scheiterte 3 von 3. Die 0.67.11-These „Schwall gleichzeitiger Anfragen“ stimmt also nicht, der
  Roboter beantwortet nur wenige Anfragen kurz hintereinander. Jetzt: get_status + eine von consumable/clean_summary/dnd/volume
  (zufällig, `seltenAuswahl()`; Mi Home lokal weiter alle). Wiederholt wird nur noch get_status (`WIEDERHOLEN`).
- **Nebenwirkungen der 0.67.11 behoben:** (1) Die unbeantworteten Wiederholungen zählten als Ausfälle → 17:57:37 „3 Anfragen in
  Folge ohne Antwort — Verbindung wird neu aufgebaut“ mitten im Abruf. (2) Der vorbeugende Neuaufbau nach der ersten Antwort ließ
  die Wiederholungen in den getrennten Socket laufen → „Warning: Socket ist nicht verbunden“ (22:58:57). Jetzt sendet das Konto nur
  bei „verbunden“ (sonst übersprungen, kein Ausfall) und `mqttSenden` nur an einen aktiven Socket. Prüfstand + 4 Gegenproben gefangen.

## 0.67.11 (11.12.2026)

- **Roborock: fehlende Antworten einzeln nachfragen, Anfragen je Roboter nacheinander** (Forum lugge 144636/250, Saros 20,
  Mitschnitt 09:35–12:08). Von den 5 gleichzeitig gesendeten Abrufanfragen kamen fast immer nur 3–4 Antworten, alle in derselben
  Sekunde, danach 9 s Stille bis zur Frist (Client Socket: nur 3–4 PUBLISH zurück — kein Lesefehler in RoboHub). Überlappten sich
  Anfragen (Abruf + „Jetzt aktualisieren“/„Räume laden“/„Orten“ samt Kartenabruf), blieb der Roboter 30–90 s ganz stumm →
  „hat auf get_room_mapping/find_me nicht geantwortet“, einmal „Erreichbar“ 31 s false. Jetzt: (1) hat der Roboter mindestens eine
  Anfrage beantwortet, werden die fehlenden einzeln nacheinander neu gefragt (Frist je 4 s, Debug „ohne Antwort: …“/
  „Wiederholung: n von m“); bei gar keiner Antwort wie bisher keine Wiederholung. (2) Über die dauerhafte Verbindung läuft je
  Roboter immer nur eine Anfrage (Semaphore je Thema, höchstens 25 s Warten). python-roborock bevorzugt die lokale Verbindung,
  das MQTT-Verhalten bei mehreren gleichzeitigen Anfragen ist dort nicht belegt — Wirkung muss lugge zeigen. Prüfstand +
  3 Gegenproben gefangen.

## 0.67.10 (11.12.2026)

- **24-h-Echtzeitsperre nur noch für Dreame/MOVA** (Forum alsk1 144636/248: Roborock-Konto „Schnittstelle ist geschlossen“,
  ließ sich nicht aktivieren). Seit 0.67.8 zählt eine frühere Verbindung nur unter derselben Symcon-Version; Altbestand ohne
  Vermerk galt ab 9.1 als „nie verbunden“ — der nächste Abriss (z. B. nächtlicher Neustart des Roboters) löste dann bei
  jedem Hersteller die Zertifikatssperre aus. Die Sperre ist aber nur für Ketten vor 1970 gedacht: neues Treibermerkmal
  `zertifikatVor1970()` (Standard nein, Dreame/MOVA ja). Alle anderen verbinden selbst neu (Nr. 27); eine bestehende Sperre
  hebt ApplyChanges sofort auf. Prüfstand + 2 Gegenproben gefangen.

## 0.67.9 (10.12.2026)

- **Roborock-Zustand 1 „Startet“ = Bereit statt Reinigt** (Forum alsk1 144636/246: 03:36:47 „Startet (1)“ 16 s lang, danach
  „Lädt (8)“ — nächtliches Hochfahren, wie lugge #222 um 03:26). Bisher wurde daraus „Reinigt“ (kurze Schein-Reinigung,
  Live-Karte startete). Wie Home Assistant (roborock/vacuum.py, Apache-2.0: starting → IDLE). Reinigungsstarts laufen über
  5/18. Herstellerzustand bleibt „Startet (1)“. Prüfstand + Gegenprobe gefangen.

## 0.67.8 (09.12.2026)

- **Dreame/MOVA-Echtzeit nach Symcon-Update** (Privat 09.12.2026 auf Symcon 10.0 „Ninja“ 10372: Meldungsprotokoll minütlich
  „Wiederverbinden … fehlgeschlagen = invalid peer certificate: BadEncoding“). Ursache wie unter 9.1: Die Dreame/MOVA-Kette
  (Server, „GlobalSign Organization Validation CA“, „GlobalSign Root CA“ — eigene Dreame-Zertifikate) gilt ab 31.12.1969
  (UTCTime 691231160000Z); die Rust-TLS-Prüfung akzeptiert nichts vor 1970. Die 24-h-Sperre griff nur bei Konten, deren Echtzeit
  nie verbunden war — Dietmars Konten waren unter 9.0 verbunden. Neu: Attribut `EchtzeitVerbundenUnter` (IPS_GetKernelVersion);
  eine frühere Verbindung zählt nur unter derselben Version, Altbestand ohne Vermerk nur vor 9.1. Steht der Socket schon beim
  Start im Fehler, sperrt ApplyChanges sofort. Texte „unter Symcon 9.1“ → „seit Symcon 9.1“. Prüfstand + 3 Gegenproben gefangen.

## 0.67.7 (09.12.2026)

- **„Erreichbar“ erst nach zwei verpassten Abrufen in Folge auf false** (Forum alsk1 144636/239: Aussetzer von 3–8 s bzw. gut 1 min,
  alle Roboter, u. a. 02:26 nachts und 08:00/18:00). Nur bei „Roboter antwortet nicht“ (`offline`); Fehler von Konto/Cloud
  (Anmeldung, Sperrfrist …) setzen weiterhin sofort false. Zähler im Puffer `Verpasst`, zurück bei jeder Antwort (auch Echtzeit).
  Meldung „💤“, Status 102 und 24-h-Warnung unverändert. Herstellerneutral. Prüfstand (Roborock, Valetudo), 2 Gegenproben gefangen.

## 0.67.6 (07.12.2026)

- **Fix: Rückgabetext von `ROBO_RaeumeLaden` übersetzt Raumtypen** — die Namensliste ging ohne `RoboHubText::raum()` in den Text, Räume ohne
  eigenen Namen erschienen englisch („Hallway, Living room, Kitchen …“, live an Barny nach dem 0.67.5-Update gesehen). Kachel und Variable
  waren schon richtig. Prüfstand prüft „Küche“ statt „Kitchen“, Gegenprobe gefangen.

## 0.67.5 (07.12.2026)

- **Aufteilung in Teile (Traits)**, reines Verschieben — jede Zeile genau einmal erhalten (Zeilenabgleich), Konstanten bleiben in
  den Klassen (Traits kennen eigene Konstanten erst ab PHP 8.2):
  - `RoboHubDreame.php` 3007 → 1312 Zeilen + `RoboHubDreameEinstellungen` (Zeitpläne, Nicht stören, Lautstärke),
    `RoboHubDreameKarte` (Räume, Karte, Live-Karte, Mähzonen), `RoboHubDreameKamera` (Kamera-Prüfung, Hindernisfotos).
  - `RoboHubGeraet/module.php` 2986 → 1913 Zeilen + `RoboHubGeraetBilder` (Medienobjekte, Position, Hindernisfotos),
    `RoboHubGeraetKachel` (Kachel-Daten, WebHook-Seite), `RoboHubGeraetPanels` (Fachpanels), `RoboHubGeraetMeldungen`.
    Alle 36 öffentlichen Methoden (ROBO_-Befehle, Symcon-Pflichtmethoden, öffentliche statische Hilfen) bleiben in module.php.
- Prüfstand: Roboter-Teile ohne öffentliche Methoden, alle Teile eingebunden, Ladeliste des Dreame-Kontos. Gegenproben gefangen.

## 0.67.4 (07.12.2026)

- **Treiber-Grundklasse** `libs/RoboHubTreiberBasis.php` (abstrakt, implementiert `RoboHubTreiber`): `$debug`, `dbg()`, `http()` (curl,
  Zeitgrenzen über `HTTP_ZEIT`/`HTTP_VERBINDEN`, je Treiber als Konstante) und Leerfassungen für `karte`, `liveKarte`, `echtzeitMoeglich`,
  `mqttZiel`/`mqttTopic`/`mqttZugang`, `pushLesen`. Aus 17 Treibern nur wortgleiche Fassungen entfernt (Skript-Abgleich der normalisierten
  Methodentexte), libs 19.003 → 18.067 Zeilen. Kärcher (gepinntes Zertifikat) und STIHL (Kopfzeilen) behalten ihr eigenes `http()`.
  Zeitgrenzen je Treiber unverändert (Prüfstand vergleicht sie). Gegenproben: Valetudo-Verbindungszeit, Basis-Echtzeit, Dreame-Echtzeit gefangen.
- Prüfstand: Treiberwahl-Prüfung ohne PHP-Warnungen (`Create()` vor `treiberNeu`).

## 0.67.3 (07.12.2026)

- **Treiber nur bei Bedarf laden** — `RoboHubModell.php` registriert einen Autoloader (Klasse `RoboHubXyz` → `libs/RoboHubXyz.php`),
  das Konto bindet keinen Treiber mehr fest ein. Treiberwahl über die Tabelle `TREIBER` statt einer elseif-Kette (die prüfte vorher
  `RoboHubWorx::MARKEN` und lud so den Worx-Treiber bei jedem Dreame-Konto mit). Gemessen: Konto + Dreame-Treiber 11 → 3,6 ms je
  Aufruf (Mac, ohne Opcache). Prüfstand: Treiberwahl für alle Hersteller ohne Fabrik, eigener PHP-Lauf prüft die geladenen Dateien.
- **Prüfstand 109 s → 11 s** — Warteschleife der Roborock-Dauerverbindung zusätzlich nach Runden begrenzt (in Symcon unverändert),
  Roomba-Nachbau schickt während der Fahrt laufend Positionen statt die Verbindung 5 s stumm zu halten. Gleiche Prüfungen.

## 0.67.2 (07.12.2026)

- **Dreame: Kodierung der Live-Rahmen zweiter Generation** (Forum mik 144995/49, Aqua 20 `dreame.vacuum.r501ua`) — der Live-Rahmen
  trägt `fsm` = 1 UND `saveMapId` (Debug: „Kartennummer 11, Rahmen 0, saveMapId 10, curid 10"), die Bildpunkte sind aber v3-kodiert.
  RoboHub nahm bei `fsm` stur „rahmen" → Räume verwechselt, Raumumrisse „8 Umrisse, 0 genutzt", Bild wirkte wie eine alte Karte.
  Tasshack (map.py `decode_map_partial`/`decode_map_data_from_partial`) wertet Karten mit saveMapId/cover/diff/curtain als Version 3
  und prüft v3 vor dem Rahmenfall. `waehleKodierung()`: bei `fsm` + zweiter Generation „v3" und „rahmen" gegen die bekannten Räume
  werten (Barny r9547a bleibt „rahmen"), ohne bekannte Räume „v3"; `fsm` ohne diese Felder unverändert „rahmen".

## 0.67.1 (07.12.2026)

- **Dreame: Kartenkennung im Debug** (Forum mik 144995/44–45, Aqua 20: nach „Räume neu laden“ richtige Karte, beim Reinigen
  erscheint wieder die ältere) — `RoboHubDreame::kartenKennung()`: Kartennummer (Kopf Byte 0), Rahmennummer, `saveMapId` und
  `curid` aus dem JSON (Tasshack map.py: `saveMapId` = gespeicherte Karte, auf der der Live-Rahmen beruht). Steht im Debug
  „Karte“ und „Live-Karte“ sowie in der Kartenobjekt-Info (gespeicherte Karte und Echtzeit-6.3). Nur Diagnose, keine Änderung
  an der Darstellung.

## 0.67.0 (07.12.2026)

- **Dreame: Zuschnitt an den Raumumrissen** (PN mik 144995/42, Aqua 20: die App schneidet ab, was der Roboter durch die
  Terrassentür gesehen hat, RoboHub zeigte es in Esszimmer-Farbe) — `RoboHubKartenbild::raumUmrisse()` liest
  `walls_info.storeys[0].rooms[].walls` (Tasshack map.py, MIT; Wandanfangspunkte als Vieleck in Karten-mm), `sauger()`
  entfernt Raumpunkte außerhalb ihres Umrisses. Schutz: ein Umriss gilt nur, wenn ≥ 60 % seiner Raumpunkte darin liegen.
  Haben alle Räume im Bild einen gültigen Umriss, fallen auch Wand-/Bodenpunkte ohne Raum weg, die mehr als zwei Punkte
  von jedem Raum entfernt sind. Live-Rahmen ohne `walls_info` nutzen die Umrisse der gespeicherten Karte (Attribut
  `KartenUmrisse`, Anfrage `Umrisse`). Debug „Karte“/„Live-Karte“: „Raumumrisse: … n Punkte abgeschnitten“.
  Annahme, nicht belegt: dass die App genau so beschneidet — Live-Nachweis an mik offen.

## 0.66.1 (07.12.2026)

- **Roborock: ungefragte Meldungen im Debug** (Forum alsk1 144636/237: Zustand kommt sofort, entnommener Tank erst beim
  nächsten Abruf) — `pushLesenThema` schreibt jede Meldung außer Antworten (dps 102) als Klartext-JSON ins Debug „Echtzeit“
  des Kontos und benennt Nummern außerhalb von `PUSH_FELDER` („nicht ausgewertet: 128“). Ziel: herausfinden, ob 128
  (python-roborock ADDITIONAL_PROPS, Inhalt unbeschrieben) beim Herausnehmen eines Tanks kommt; dann sofort nachfragen.

## 0.66.0 (06.12.2026)

- **Karte drehen** (Forum alsk1 144636/236: ein Roborock legt seine Karte hochkant an, die App dreht nur die Ansicht) —
  Eigenschaft `KarteDrehung` 0/90/180/270° im Uhrzeigersinn. `RoboHubKartenbild::gedreht()` dreht Bild (PNG per GD
  `imagerotate`, Mäher-SVG als inneres SVG), alle Prozentpunkte, Format, Blickrichtung und Breite/Höhe der Geometrie.
  Attribut „Karte“ bleibt ungedreht. Kachel, Medienobjekt und „Position X/Y“ nutzen die gedrehte Karte,
  `ROBO_BereichReinigen` rechnet die Meter der Anzeige in die Originalkarte zurück. Ohne GD bleibt alles ungedreht.

## 0.65.0 (06.12.2026)

- **Roborock: Reinigungsmittel** (Forum alsk1 144636/230) — `dss` Bits 10–11 nach python-roborock `clean_fluid_status`:
  0 = Station ohne automatische Zugabe → keine Variable, 1 = „Leer oder fehlt“, sonst „In Ordnung“. Variable und
  Kachel-Hinweis (🧴) gab es schon für Dreame. Tank-Meldungen (Frischwasser/Schmutzwasser) von alsk1 am Saros 10R
  live bestätigt (Tank herausgenommen → „Leer oder fehlt“/„Voll oder fehlt“).

## 0.64.1 (05.12.2026)

- **Ohne `imagedestroy()`** — PHP 8.5 (Symcon) meldet die Funktion als veraltet (seit PHP 8.0 wirkungslos); der Prüfstand zeigte
  die Meldung beim Verkleinern der Hindernisfotos.

## 0.64.0 (05.12.2026)

- **Hindernisfotos in der Kachel und als Medienobjekt** (Dietmars Auftrag „1 und 2 bauen“, PN mik 144995/38) — der
  Dreame-Live-Rahmen (`liveKarteAus`) liefert `hindernisse` (`hindernisseAus`: Bildstatus 2, Dateiname vorhanden, in der
  App ausgeblendete (Feld 18 = 4) weg, Zeit = erste 10 Ziffern der id, Artnamen nach Tasshack `ObstacleType`). Der Roboter
  holt für neue Einträge (höchstens die drei neuesten) die Fotos über die neue Konto-Aktion `hindernisFotos`
  (`RoboHubDreame::hindernisFotos`: Weg A Cloud-Brücke + Schlüssel aus Aktion 14.1, gemerkter Schlüssel im Puffer
  `FotoSchluessel`, nur bei Fehlschlag neu; Weg B Cloud-Speicher; nur echte JPEG/PNG-Daten). Vorschaubilder (GD, 240 px,
  JPEG 72) im Attribut `Hindernisse`, Originale im Puffer `HindernisVoll`; dreimal ohne Foto → nicht mehr versucht.
  Kachel: Abschnitt „Zuletzt erkannt“ (`KachelHindernisse`), Antippen zeigt groß und lädt das Original nach
  (`RequestAction('HindernisFoto')` → `UpdateVisualizationValue({foto})`, eigene Seite `?foto=` nur mit Schlüssel und
  Freigabe). `HindernisMedium` → Medienobjekt „Hindernisfoto“ (Ident `HindernisBild`) mit dem neuesten Foto.
  Läuft nur mit Live-Karte (Fotos entstehen beim Arbeiten). Andere Hersteller: keine `hindernisse`, nichts passiert.

## 0.63.3 (05.12.2026)

- **RSA-Schlüssel ohne openssl.cnf** — Live 0.63.2 an Barny II: `getDeiviceFile` lieferte die Datei
  (`/data/record/ai_image/<16 Ziffern>_<n>.jpg`), aber `openssl_pkey_new` scheiterte: Symcons OpenSSL 3.5.6 (Linux) sucht
  `/home/openssl-3.5.6/ssl/openssl.cnf`, die es nicht gibt. `rsaSchluessel()`: bei Fehlschlag einmal mit leerer
  Konfigurationsdatei im Temp-Ordner (`config`), sofort gelöscht — live an Privat geprüft (Schlüssel + OAEP-Rundlauf ok).
  Prüfstand stellt die Lage mit `OPENSSL_CONF=/nichtda` in einem Unterprozess nach.

## 0.63.2 (05.12.2026)

- **Hindernisfotos vom Roboter (Weg `local_storage`)** — Live 0.63.1 an Barny II: Live-Rahmen trägt 20 `ai_obstacle`-Einträge
  mit Bildstatus 2 (gespeicherte Karte hat das Feld nicht), Cloud-Speicher (`getOss1dDownloadUrl`) → HTTP 404. Tasshacks
  Modelltabelle (DEVICE_INFO, eigener Leser) gibt r9547a/r95475 die Fähigkeit 88 `local_storage` → Datei über
  `POST /file-bridge/user/getDeiviceFile` (signiert: md5(sortierte k=v + ms + rlc-Schlüssel), `fileinfo` als JSON-Text),
  Schlüssel per Aktion 14.1 (piid 5 = öffentlicher RSA-1024-Schlüssel, Antwort RSA-OAEP-SHA1), Foto AES-256-CBC mit
  md5-Hex des Schlüssels, IV `aebf8c52e26a4767`. Cloud-Speicher bleibt Rückfall. Ausgabe weiter nur Bildart/Größe.

## 0.63.1 (05.12.2026)

- **Kamera-Prüfung: Hindernisfotos** — Tasshack (MIT) belegt einen Fotoweg ohne Videodienst: Kartenfeld `ai_obstacle`
  `[x, y, Typ, p, id, Dateiname, Schlüssel, …, 11 Bildstatus]`, Foto über `iotfile/getOss1dDownloadUrl` (filename =
  `Dateiname-id` ohne erstes Zeichen), AES-128-ECB mit `md5(Schlüssel)` als Bytes, PKCS7. `ROBO_KameraPruefen` liest
  gespeicherte Karte und aktuellen Rahmen, listet die Einträge (Schlüssel nur als Länge) und versucht ein Foto zu laden
  (Ausgabe nur Typ/Größe). Tasshacks zweiter Weg (`local_storage`, Schlüsselaustausch per action 14.1) bewusst nicht.
  Videoanbieter-Umschaltung (10001/7) nirgends genutzt; laut Tasshack wählt die Firmware nach Region.

## 0.63.0 (05.12.2026)

- **Kamerabild von außen** (PN mik 144995/33, Dietmars Wahl „Variante 1“ 05.12.): `KameraAdresse`/`KameraArt` (0 Bild/MJPEG,
  1 Webseite im iframe)/`KameraTakt` (Bild alle n s neu, Cache-Brecher `_t`). Kachel-Feld `kamera`, in module.html eigener
  Bereich `#kamera` außerhalb von `#app` — `zeichnen()` ersetzt `#app` bei jeder Meldung, ein Strom/Player würde sonst neu
  laden; Kurzansicht/große Karte blenden ihn nur aus. Eigene Seite (ohne Anmeldung erreichbar): Kamera nur mit
  `WebBedienung` + gültigem Schlüssel. Symbol `camera-cctv` (in Symcons icons.js nachgesehen; Namen ohne Bindestrich stehen
  dort ungequotet).
- Hintergrund (live 05.12., 0.62.3 an Barny II r9547a): 10001.11 = `{"vendor":"tx","initStatus":1}` → Tencent XP2P.
  Offene Wege brauchen Tencents native Bibliothek (Web3Dave dreame-vacuum-unlocked, ha-mova-video/EvotecIT) bzw. Tasshacks
  geschlossene xnet-Neuimplementierung (#1933) — in einem Symcon-Modul nicht machbar.

## 0.62.3 (05.12.2026)

- **Kamera-Prüfung: Kamera-Dienst 10001 lesen** — Live 0.62.2 an Barny II: `deviceInfo.permit` = video,
  `deviceInfo.videoDynamicVendor` = true, `videoStatus`/`featureCode` leer, kein iotId. Tasshack: 10001.11 `STREAM_VENDOR`,
  Aktion 10001/7 `VIDEO_VENDOR` (dreame-live-camera ruft sie vor dem Start mit piid 11). `kameraPruefen()` liest per
  `get_properties` 10001.1/7/11/99/1100/1104 (1100 nur Länge). Nichts geschaltet.

## 0.62.2 (05.12.2026)

- **Kamera-Prüfung: Videoweg erkennen** — Live 0.62.1 an Barny II: auch `device/info` hat in `property` nur `lwt`/`mac`, also
  kein Aliyun-/LinkVisual-Kanal. `device/info` trägt aber `videoStatus`, `featureCode`/`featureCode2`, `deviceInfo` →
  `videoHinweise()` listet Felder mit Video-/Kamera-/P2P-/Feature-Bezug samt Wert (300 Zeichen, rekursiv, JSON-Texte
  aufgelöst), Schlüssel/Token/Geheimnisse nur als Länge. Ziel: Aliyun vs. Tencent-XP2P o. a. unterscheiden.

## 0.62.1 (05.12.2026)

- **Kamera-Prüfung: Kanal aus device/info** — Live 0.62.0 an Barny II (r9547a): Freigabe-Code, Aliyun-Login und iotToken
  klappen, aber `property` der Geräteliste (listV2) enthält nur `lwt`/`mac`. Tasshack `get_device_info` liest `property`
  aus `dreame-user-iot/iotuserbind/device/info {did}` → `kameraPruefen()` fragt das zuerst, listV2 als Rückfall; Antwort
  nennt Feldnamen je Quelle (`1_felder_info`/`1_felder_liste`, `1_info_felder`), nie Werte.

## 0.62.0 (05.12.2026)

Forum lugge 144636/222 (Saros 20 Flow Complete): Kachel zeigte „Lädt seit 03:26 Uhr“ bei 100 %.

- **„Lädt“ bei vollem Akku = „In der Station“** (alle Hersteller, `uebernimm()` → `zustandBeiVollemAkku()`): Saros 20 meldet
  in der Station dauerhaft 8 „Lädt“, auch bei 100 % (100 „Geladen“ kommt nie). Zustand 4 + Akku ≥ 100 (aus der Meldung, sonst
  letzter Wert) → 5, `Laedt` false. „Zustand (Hersteller)“ bleibt „Lädt (8)“, die Unterzeile der Kachel lässt es dann weg.
  Kachel: „voll“ hinter 100 % ohne Laden. Treiber, die selbst 5 mit `Laedt` true melden (Ecovacs), bleiben unverändert.
- **„seit“ übersteht kurze Abstecher** (`zustandSeitMerken()`, Attribut `ZustandSeit`, `ZUSTAND_KURZ_S` 120 s): Saros 20
  springt jede Nacht 03:26:17–19 für 3–4 s auf 3 „Bereit“ und zurück auf 8 (Verlauf „Zustand (Hersteller)“ 25.11.–05.12.),
  „Erreichbar“ fällt gegen 03:27 für 10–30 s — vermutlich nächtlicher Firmware-Neustart. Rückkehr in den vorigen Zustand
  binnen 120 s → dessen alte Zeit. Archiv unverändert (echte Daten).

## 0.61.1 (05.12.2026)

- **Kamera-Vorstufe Dreame/MOVA** (PN mik 144995/34, Dietmar: „Wir machen Reverse Engineering“): `ROBO_KameraPruefen()`
  prüft ohne Kamerastart (1) Kamera-Kanal = `iotId` im Feld `property` der Geräteliste (Tasshack protocol.py
  `_stream_key`), (2) Freigabe-Code `dreame-smarthome/aliIot/getAuthCodeV3`, (3) Aliyun-Anmeldung `loginbyoauth` +
  `createSessionByAuthCode` (iotToken). Ablauf nach felixsteghofer/dreame-live-camera `aliyun.py` (MIT, Port von
  @apocaliss92/nodedreame, MIT). Signatur `videoKopf()` gegen die Vorlage mit festen Werten nachgerechnet (Prüfstand).
  Antwort ohne Schlüssel/Token.

## 0.61.0 (05.12.2026)

Wünsche aus PN mik 144995/33–35:

- **Aufklappmenü statt Knopfreihe:** `wahlKnopf()` öffnet ein eigenes Menü (`.wahlbox`/`.menue`) direkt unter dem Knopf —
  weiter ohne `<select>` (IPSView-WebView, 0.46.0). `menueEinpassen()` klappt am rechten Rand nach links, am unteren Rand
  nach oben; Tippen daneben schließt. `wahlListe()` entfällt. Im Browser geprüft (Raumstart und Einstellungen).
- **Gestartete Räume bleiben markiert:** Attribut `LaufendeRaeume` ({ids, t, gesehen}) beim erfolgreichen `raum`-Befehl,
  `laufendeRaeumePruefen()` bei jedem Zustand: gilt ab Reinigen/Pause/Stationsarbeit, endet bei Bereit/Lädt/Geladen/
  Schlaf/Fehler; nie losgefahren → nach 15 min weg, spätestens nach 12 h. Andere Befehle (Start, Station, Stopp, Bereich,
  Programm) löschen sie. Kachel: `laufend`, Raumknopf voll gefärbt mit Besen, Kartenname getönt.
- **Raumreihenfolge** (`RaumReihenfolge`): wie geliefert / Reinigungsreihenfolge aus der App (cleanset Index 3, bisher
  Dreame/MOVA; ohne Angabe dahinter) / alphabetisch.
- **Knopffarbe** (`KachelFarbe`, SelectColor, −1 = Standard): ersetzt `--blau`/`--blaubg`, Schrift auf voller Farbe
  schwarz oder weiß nach Helligkeit (`--blautext`).
- **Verbrauchsteile/Details immer offen** (`TeileOffen`, `DetailsOffen`).
- **Dreame/MOVA Schmutzwasserbehälter am Roboter:** 26.1/26.2 waren vertauscht (ioBroker consumables.js). Tasshack
  types.py: 26.1 = TIME_LEFT (h), 26.2 = LEFT (%), wie bei 35. Nach dem Zurücksetzen zeigte der Behälter die Reststunden
  als „30 %“ (mik 144995/34).

## 0.60.2 (04.12.2026)

- **Produktbild-Medium: Stand im Formular** (Forum alsk1 144636/220, Roborock: „es erscheint keine Medien-Variable“, ohne
  Hinweis warum). Attribut `ProduktBildStand` (Zeit, ok/Grund, Adresse), Formularzeile `BildMediumStand` (nur bei
  eingeschaltetem Schalter): geladen am … (Format, KB) / nicht geladen — keine Antwort, > 5 MB oder kein Bildformat mit den
  ersten 24 Zeichen der Antwort / kein Produktbild bekannt. Live Privat: Barny II legt das Medium an (219 541 Bytes PNG);
  `Sys_GetURLContentEx` folgt 301-Weiterleitungen (google.com → www.google.com) — daran liegt es also nicht.

## 0.60.1 (04.12.2026)

- **Dreame/MOVA: aktuelle Karte über `curr_id`** (Forum mik 144995/30, Aqua 20 zeigte die alte Erstkartierung):
  `aktuelleKarte()` wählt aus `mapstr` den Eintrag, dessen Kopf-Kartennummer (mapId, Byte 0) gleich `curr_id` ist —
  wie Tasshack (map.py, MAP_PARAMETER_CURR_ID); Rückfall auf das `id`-Feld, dann die alte Regel (first/id = 0, sonst
  erster). Bisher nahm RoboHub bei Einträgen ohne first/id = 0 einfach `mapstr[0]`. Live Privat: Barny II hat 2 Karten
  mit `id`, ohne `first`. Rohdaten zeigen jetzt `kartennummern` und `gewaehlt`.
- **Raum-Einstellungszeile** nur, solange Modus und Saugstufe „wie eingestellt“ sind, nie in der Kurzansicht (mik /30).

## 0.60.0 (04.12.2026)

- **Kurzansicht frei zusammenstellen** (PN mik 144995/28): `KurzBild` (Produktbild mit Zustandsmarke statt Symbol) und
  `KurzRaeume` (Räume/Mähzonen als Knöpfe mit Modus, Saugstufe, Durchgängen und Start), beide aus. Raum-Block der vollen
  Ansicht als `raeumeBlock(d, bedienbar, klein)` herausgezogen — eine Startlogik für beide Ansichten.
- **Produktbild als Medienobjekt** (Forum alsk1 144636/216): `BildMedium` → Medienobjekt Ident `ProduktBild` (Pos. 91),
  Quelle wie die Kachel (`kachelBild()`: eigenes Bild vor Herstellerbild). Download per `Sys_GetURLContentEx` (live auf
  Privat geprüft: Aqua-20-Bild 231 817 Bytes PNG), nur bei neuer Adresse oder fehlendem Objekt (`BildMediumQuelle`),
  Format am Dateikopf (PNG/JPEG/GIF/WebP, max. 5 MB), Fehlschlag → Abruf erst nach 1 h erneut. Ausschalten entfernt es.
  Prüfstand-Regel „kein Sys_GetURLContentEx“ auf genau diese eine Stelle gelockert. 2/2 Gegenproben.

## 0.59.7 (04.12.2026)

- **Roborock Waschwanne als Anzahl** (Forum alsk1 144636/216, Zählweise bestätigt in /214): neues Feld
  `WaschwanneWaeschen` „Waschwanne: verbleibende Moppwäschen“ (Integer, Pos. 67) = 150 − `strainer_work_times`;
  `TEILE` im Roborock-Treiber hat ein viertes Element (Anzahl-Ident, nur Waschwanne). Reinigungsbürste bleibt ohne Anzahl,
  bis die Zählweise bestätigt ist. Kachel: Verbrauchsteil trägt `waeschen` (nur wenn vorhanden), Anzeige „· n Wäschen“.
- **Name „Waschwanne“** statt „Waschwanne (Sieb der Station)“ (en „Wash tray“). `ALTE_NAMEN` + `alterStandardname()`:
  der frühere Standardname (de/en) wird ersetzt, auch bei unverändertem Wert; ein selbst vergebener Name bleibt.
  2/2 Gegenproben.

## 0.59.6 (03.12.2026)

- **Dreame-Produktbild mit Leer-/Sonderzeichen** (Forum mik 144995/26, Rohdaten aus 0.59.5): Aqua 20 Ultra (r501ua) führt
  in mainImage/overlook/icon/popup `…/plm/<uuid>R501UA-Aqua20 Pro Ultra Roller X Complete 欧C 岩纹白.png`; `istBildUrl()`
  verwarf die Adresse wegen der Leerzeichen. Neu `adresseKodieren()`: Leer-, Steuer-, Nicht-ASCII-Zeichen und `" ' < >`
  werden prozentkodiert (vorhandene %-Folgen bleiben), in `bildVon()` und `bildPfade()`. Kodierte Adresse live geprüft:
  HTTP 200, image/png. Eingeschleuste Anführungszeichen werden jetzt kodiert statt verworfen (Prüfung angepasst). 1/1 Gegenprobe.

## 0.59.5 (03.12.2026)

- **Dreame/MOVA Produktbild, Fehlersuche** (PN mik 144995/23: Aqua 20 Ultra `dreame.vacuum.r501ua`, Rohdaten zeigen
  `deviceInfo.mainImage`, aber keine https-Bildadresse mit Dateiendung im ganzen Datensatz). `bildVon()` nimmt zusätzlich
  `sideImage.imageUrl` und `images[]` (Objekte mit `imageUrl` oder Adressen), auch ohne Dateiendung. Neu in „📋 Rohdaten“:
  `liste.bildfelder` mit dem gekürzten Inhalt von mainImage/overlook/icon/popup/sideImage/images (Zeichenketten max.
  200 Zeichen, höchstens 10 Einträge je Ebene). Kein http→https-Umschreiben ohne Beleg. 1/1 Gegenprobe (Adressen ohne
  Endung; mit Endung fand das bisherige Sicherheitsnetz sie schon).

## 0.59.4 (03.12.2026)

- **Eigenes Produktbild** (PN mik 144995/21: Dreame Aqua 20 Ultra ohne Bild). Eigenschaft `EigenesBild` (Adresse) unter
  „Kachel und IPSView“; `kachelBild()` nimmt sie vor dem Herstellerbild, nur `http(s)://` ohne Leer- und Anführungszeichen,
  sonst das Herstellerbild. Gilt für alle Hersteller, Kachel und IPSView-Seite. 2/2 Gegenproben.
- **Korrektur Maximieren:** Bei Modul-Kacheln zeigt Symcon maximiert die Variablenliste, nicht die große Kachel (mik).
  Formulartext und README berichtigt.

## 0.59.3 (30.11.2026)

- **Hinweis auf die Umfrage zur Kachel** (Dietmars Entscheidung 30.11.2026: Reiter Übersicht/Roboter/Station/Karte, Anlass
  Forum alsk1 144636/200). Streifen oben in der Kachel (volle und Kurzansicht), je Gerät ausblendbar (`localStorage`
  `robohub-umfrage-<id>`), Link öffnet den Umfrage-Beitrag (`target=_blank`, Kurzadresse als Rückfall); Hinweis im Formular
  aller drei Module nach „Dokumentation & Hilfe“. Endet von selbst am 31.12.2026 (`$ROBOHUB_UMFRAGE['bis']`), kein Update
  nötig. Umfrage im Forum als Discourse-`[poll]` (drei Abstimmungen: Aufbau, Stationswerte, Hersteller).

## 0.59.2 (29.11.2026)

- **Ecovacs GOAT: Zustand auch bei unbekannter Geräteklasse** (Forum brdiver677 144636/198, GOAT O600 RTK). Akku,
  Verbrauchsteile, Gesamtwerte und Lautstärke kamen, aber „Zustand“ wurde nie geschrieben — „Bereit“ war nur der Startwert.
  Die Klasse steht in keiner Liste, also fragte RoboHub das alte `getCleanInfo`. Jetzt `geraetV2()`: Mähroboter immer
  `getCleanInfo_V2`/`clean_V2` (alle 25 GOAT-Klassen in deebot_client 2261e4d, GPL-3.0 nur als Protokollwissen);
  scheitert die Zustandsabfrage, einmal das Gegenstück; ganz ohne Reinigungsinfo Zustand aus `getChargeState` (lädt/
  geladen) oder „unbekannt“ statt des Startwerts. 3/3 Gegenproben. Nie an einem echten GOAT im Betrieb gesehen.

## 0.59.1 (27.11.2026)

- **Live-Karte: nach Arbeitsende eine Minute später noch einmal laden** (Forum alsk1 144636/194, Bildschirmfoto: Roboter auf
  der Karte neben der Station). Der Zustand wechselt (oft per Echtzeit) bevor der Roboter seine Karte mit der Stationsposition
  nachgeführt hat. `liveSteuern` lädt beim Ende wie bisher sofort und stellt den Takt einmalig auf 60 s; `LiveKarteLaden`
  schaltet ihn danach aus. Alle Hersteller mit Live-Karte.
- **Roborock: vorbeugender Neuaufbau nach 2 h 30 min statt 2 h 45 min** (alsk1-Vorschlag, mehr Spielraum auch bei langem
  Abruftakt). Bezug bleibt der letzte Verbindungsaufbau (`Mqtt.seit`). 3/3 Gegenproben.

## 0.59.0 (27.11.2026)

- **Roborock: Dauerverbindung vorbeugend erneuern** (Forum lugge 144636/192, Archiv „Erreichbar“ 24.–27.11.2026): 19 von 27
  Ausfällen begannen 3:00:47–3:00:51 nach dem letzten Wiederkommen und dauerten stets 6:21 (drei Abrufe bis zum Neuaufbau);
  kurze Aussetzer dazwischen setzten die Uhr nicht zurück → Roborocks Server verstummt etwa 3 h nach dem Verbindungsaufbau.
  `dauerGesund(true)` baut jetzt nach einer beantworteten Anfrage neu auf, wenn die Verbindung 2 h 45 min steht
  (`DAUER_VORBEUGEND`, höchstens einmal in dieser Zeit, Puffer `DauerVorbeugend`), nur Debug, kein Meldungsfenster. Der
  Neuaufbau bei drei Ausfällen bleibt als Netz. Prüfstand: junge Verbindung → nichts, 2 h 46 min → Neuaufbau, kein zweiter
  gleich danach; 2/2 Gegenproben (die erste Fassung der Wiederholungsprüfung fing nicht — nachgeschärft). Nie live.

## 0.58.0 (26.11.2026)

- **Kachel: Kurzansicht und Abschnitte einzeln ausblendbar** (Forum mik 144636: kleine Übersichtskachel, „mir geht
  der Platz auf der Haupt-Visu aus“; Dietmars Entscheidung). Neue Eigenschaften `KachelAnsicht` (0 automatisch nach
  Größe, 1 immer vollständig, 2 immer kurz), `KurzBefehle` und je Abschnitt `KachelRaeume`, `KachelStation`,
  `KachelProgramme`, `KachelZeitplaene`, `KachelUebersicht`, `KachelTeile`, `KachelDetails` (alle an); Karte und
  Einstellungen weiter über `KarteZeigen`/`EinstellungenZeigen`. Kurzansicht automatisch unter 300 × 380 Punkten
  (Symcon gibt der Kachel ihre Größe als Fenster; Wechsel live beim Größerziehen). Maximiert (Symcons Pfeile) ist die
  Kachel groß → wieder vollständig — daher kein eigener Knopf zum Öffnen einer anderen Seite (VISU_OpenObject öffnet
  laut Doku auf allen Geräten zugleich, Geräteauswahl „noch nicht unterstützt“). Ausgeblendete Räume: in der Karte
  gewählte Räume lassen sich weiter starten. Fehler/Hinweise immer sichtbar. Sichtprüfung im Browser (220 × 220
  kurz mit/ohne Befehle, 400 × 620 vollständig mit/ohne Abschnitte, Umschalten beim Vergrößern); 2/2 Gegenproben.

## 0.57.0 (24.11.2026)

- **Roborock Q7: Live-Karte per Push** (Dietmars Auftrag). Quelle python-roborock 7.32.0 (49a32be, Apache-2.0):
  `subscribe_map_pushes` / `MapContentTrait.update_from_push` — der Q7 schickt beim Reinigen ungefragt vollständige
  SCMap-Rahmen (Teile 300/301 wie die Antwort auf upload_by_mapid) über rr/m/o; nur Kartentyp 0 (Live) gilt.
  `RoboHubRoborock::pushLesenThema` setzt die Teile zusammen (Zwischenstand im Konto-Puffer `PushZustand`, höchstens vier
  offene Karten je Gerät), zeichnet höchstens alle 5 s (`Q7_PUSH_KARTE_S`) und reicht die fertige Karte als `_karte` an
  den Roboter; der übernimmt sie wie eine geladene Live-Karte (`liveKarteSpeichern`). Kommt die Karte so, entfällt der
  30-s-Abruf (45 s Gültigkeit). Nur mit Live-Karte und Kartenanzeige an. Prüfstand: echte Q7-Aufnahme als Push in drei
  Teilen (falsche Reihenfolge), Drossel, Kartentyp ≠ 0, Abruf entfällt, Live-Karte aus; 4/4 Gegenproben gefangen.
  **Nie an einem echten Q7.**

## 0.56.0 (24.11.2026)

- **Bereichsreinigung** (Dietmars Auftrag „Q7-Zonen“, Entscheidung: allgemein, Roborock zuerst). Neue Funktion
  `ROBO_BereichReinigen($id, x1, y1, x2, y2, Durchgänge)`: Ecken in Metern ab der oberen linken Ecke des Kartenbilds —
  dieselben Werte wie die Variablen „Position X/Y“. Umrechnung `RoboHubKartenbild::mmPunkt` (Umkehrung von
  `prozentPunkt`), braucht eine geladene Rasterkarte. Roborock 1.0 (auch Mi Home): `app_zoned_clean [[x1,y1,x2,y2,n]]`
  in Karten-mm, positives Rechteck, 1–5 Bereiche, 1–3 Durchgänge (Valetudo RoborockZoneCleaningCapability, Apache-2.0).
  Q7: `service.set_preference_type {prefer_type 4}` → `service.set_zone_points` (Ecken in Weltmetern, Reihenfolge
  min/min, max/min, max/max, min/max) → `service.set_zone_clean {ctrl_value 1}` (python-roborock clean_zones, Apache-2.0);
  Durchgänge beim Q7 nur 1. Übrige Hersteller: „noch nicht unterstützt“. Prüfstand: Umkehrung gegen prozentPunkt an
  der echten Q7-Karte, Q7-Ecken wie test_q7_api_clean_zone (0,5/−3,6 … 1,5/−2,8 m), Roborock-Sollwerte von Hand
  gerechnet; 3/3 Gegenproben gefangen. **Nie an einem echten Roboter.**
- **Typ-Spalte** (Verbund-Regel 24.11.2026, SUITE.md): locale.json übersetzt die Modulnamen — RoboHub Konto,
  RoboHub Roboter, RoboHub Konfigurator. module.json unverändert.

## 0.55.0 (24.11.2026)

- **Roborock Q7: Räume und Karte** (Fortsetzung 0.54.0). Quelle python-roborock (Apache-2.0, 93f0d98):
  `service.get_map_list` → aktuelle Karte (`cur`), `service.upload_by_mapid {map_id}` → Antwort als Kartenteile
  (Protokoll 300 … 301, gleiche random/timestamp, seq ab 1, Reihenfolge beliebig; create_map_response_assembler) →
  Base64 → AES-128-ECB mit dem Kartenschlüssel (create_map_key: Seriennummer + Modellkürzel) → Hex → zlib → SCMap
  (Protobuf, map/proto/b01_scmap.proto). Neu `libs/RoboHubRoborockQ7Karte.php` mit kleinem Protobuf-Leser; Räume per
  Flutfüllung ab der Namensposition, begrenzt durch die Raumumrisse (b01_map_parser.py), Ausgabe im Rohformat der
  Roborock-Karte → Kachel, Medienobjekt und Positionsvariablen wie bei den übrigen Roborocks. Raumreinigung
  `service.set_room_clean` clean_type 1 mit `room_ids`. Geräteliste merkt sich dafür die Seriennummer (`sn`) — bestehende
  Konten brauchen einmal „Geräte jetzt suchen“. Prüfstand mit der **echten Q7-Aufnahme** aus python-roborock
  (`.tools/roborock/q7-karte-sc05.bin.gz`): 340 × 300, Räume 10–19 wie dort erwartet; Kartenschlüssel unabhängig mit der
  openssl-Kommandozeile nachgerechnet; Teile in falscher Reihenfolge; 4/4 Gegenproben gefangen. Live-Karte nur durch
  erneuten Abruf (Kartenpushes während der Reinigung noch nicht ausgewertet). **Nie an einem echten Q7.**

## 0.54.1 (24.11.2026)

- **Ecovacs: alt angelegter Winbot meldet sich klar; gleiche Fehler nicht bei jedem Abruf** (Forum brdiver677 144636/189).
  Björn hatte den W2 Omni vor 0.52.3 als Saugroboter angelegt; jeder Abruf (alle 2 min) schrieb „Gerätedaten unvollständig“
  ins Meldungsfenster (Winbot-Einträge haben keine resource). Jetzt: Treiber erkennt Winbot (nichtSteuerbar, Klasse Fenster
  oder Firma winbot*) und meldet „nur Bluetooth — bitte diese Roboter-Instanz löschen“. Allgemein: `verarbeiteFehler` im Konto
  protokolliert dieselbe Meldung höchstens alle 6 h (Puffer `FehlerGemeldet`), sonst nur Debug.

## 0.54.0 (24.11.2026)

- **Roborock Q7 (Protokoll „B01“), Stufe 1** (Dietmars Auftrag nach der Bedarfsrecherche 23.11.: A01 sind keine Roboter, B01 =
  Q7 und Q10). Quelle python-roborock (Apache-2.0, Stand 93f0d98 vom 22.11.2026): protocol.py (B01-Rahmen: AES-128-CBC mit
  dem Geräteschlüssel, IV = md5hex(%08x(random) + B01_HASH)[9:25]), protocols/b01_q7_protocol.py (Anfrage
  `{"dps":{"10000":{method,msgId,params}}}`, wie dort doppelt gepolstert), devices/rpc/b01_q7_channel.py (Antwort als JSON-Text
  in dps 10001, Zuordnung über msgId), devices/traits/b01/q7 und data/b01_q7 (Befehle, Felder, Codes, Teile-Lebensdauer).
  Neu `libs/RoboHubRoborockQ7.php`; Weiche in RoboHubRoborock (`istQ7`: pv B01 und Modellkennung „sc“). Zustand per
  `prop.get`, Saugstufe/Wassermenge/Modus/Lautstärke per `prop.set`, Start/Pause/Stopp `service.set_room_clean` (ctrl 1/2/0),
  Station `service.start_recharge`, Orten `service.find_device`. Verbrauchsteile aus verbrauchten Minuten (300/200/150/180/30 h).
  Läuft über die Dauerverbindung des Kontos wie die übrigen Roborocks. Nicht gebaut: Räume/Karte (SCMap-Protobuf), Zonen,
  Echtzeit-Pushes, Verbrauchsteile zurücksetzen, Dauer/Fläche (Einheiten unbelegt). Q10 (Modell „ss“, eigenes Datenpunkt-
  Protokoll) meldet weiter ehrlich „nur Q7“. Prüfstand: Rahmen unabhängig nachgerechnet, Anfrageform, Auswertung, Befehle,
  Einstellungen, Ablehnung, Fehlerzustand. **Noch nie an einem echten Q7** — kein Tester.

## 0.53.1 (24.11.2026)

- **Roborock: erfolgreicher Neuaufbau der stummen Verbindung nicht mehr als Warnung** (Forum lugge 144636/187). Lugges
  Archiv „Erreichbar“ nach 0.52.2: Roborock verstummt etwa alle 3 h 07 min (23.11. 21:37, 24.11. 00:44, 03:51, 06:59),
  RoboHub baut nach drei Abrufen (~6 min bei 120 s) neu auf, danach kommen wieder Daten — vorher Ausfälle über Stunden.
  Er wünscht, dass das Meldungsfenster nur noch meldet, wenn wirklich nichts mehr kommt. Jetzt: Neuaufbau nur im Debug;
  eine Warnung („liefert auch nach dem Neuaufbau keine Antworten“) erst, wenn seit dem vorigen Neuaufbau keine einzige
  Antwort kam. Prüfstand: erster Neuaufbau still, geheilter Neuaufbau setzt zurück, ungeheilter warnt.

## 0.53.0 (23.11.2026)

- **Dreame/MOVA: Reinigungsroute** (Wunsch Tester mik per PN, L20 Ultra: „Route auf schnell ändern“). Quelle Tasshack
  dreame-vacuum (MIT): Schalter-Einstellungen 4.50 (AUTO_SWITCH_SETTINGS) sind eine JSON-Liste `[{"k","v"}]`, die Route
  ist `CleanRoute` mit 1 Standard, 2 Intensiv, 3 Tief, 4 Schnell (0 = nicht gesetzt); geschrieben wird
  `set_properties 4.50 = '{"k":"CleanRoute","v":n}'` (set_auto_switch_property). Neuer Abfrageblock [[4, 50]] am Ende
  (Blocksperre). Variable „Reinigungsroute“ nur, wenn der Roboter CleanRoute > 0 meldet. Beim Saugen und bei
  Saugen+Wischen bietet die App (Geräte ohne cleaning_route_v2) nur Standard und Schnell — RoboHub bietet dann auch nur
  diese an, ein anderer aktueller Wert bleibt sichtbar. Tasshack stellt bei solchen Geräten nach einem Moduswechsel die
  Route selbst auf Standard zurück; das macht RoboHub nicht (cleaning_route_v2 kennt RoboHub nicht). Prüfstand: Lesen,
  Optionen je Modus, ohne CleanRoute keine Variable, Schreibformat. **Live noch nicht bestätigt.**

## 0.52.3 (23.11.2026)

- **Konto: Knopf „Echtzeit jetzt neu verbinden“ immer sichtbar** (Forum alsk1 144636/184). Mein Notbehelf aus #181/#182
  („im Client Socket Geöffnet aus/an“) geht nicht: Symcon sperrt im Socket die Felder, die RoboHub über
  GetConfigurationForParent vorgibt. Der vorhandene Knopf (bisher nur bei 24-h-Zertifikatssperre sichtbar) erscheint jetzt
  immer, solange die Echtzeit eingeschaltet ist und der Hersteller sie hat. Er trennt und verbindet neu, setzt den
  Ausfallzähler aus 0.52.2 zurück und holt bei WebSocket-Konten (GARDENA, Husqvarna) vorher ein frisches Ziel. Eine
  Drosselpause des Herstellers hebt er bewusst nicht auf (jeder Versuch verlängert sie, Neuanmelden hebt sie auf).
- **Ecovacs: WINBOT-Fensterputzroboter erkannt, aber nicht anlegbar** (Forum brdiver677 144636/183, W2 Omni `ind025`
  erschien als „Saug-/Wischroboter“). Recherche 23.11.: Ecovacs' Gerätetabelle (productIotMap in ecovacs-deebot.js) führt
  alle 34 Winbot-Klassen mit smartType „BT“, echte Einträge (home-assistant/core#165821, W2 Omni `81gpyd`) haben
  company „winbot-bt“ ohne resource und ohne MQTT-Dienst — die App steuert sie per Bluetooth. Kein Open-Source-Projekt
  steuert Winbots (deebot_client überspringt sie, ioBroker #763 offen). Jetzt: Klasse „Fensterputzroboter“, im
  Konfigurator ohne Erstellen, Grund „nur Bluetooth — über die Cloud nicht steuerbar“ (Winbot mit resource: „noch nicht
  unterstützt“). Konfigurator-Meldung nach der Suche ohne abschließenden Doppelpunkt.

## 0.52.2 (23.11.2026)

- **Roborock: stumme Dauerverbindung selbst neu aufbauen** (Forum lugge 144636/179, Saros 20; alsk1 #177 mit drei Robotern
  zeigt dasselbe Bild). Lugges Debug: Konto schickt Anfragen (PUBLISH rr/m/i), der Server beantwortet jeden Ping (PINGRESP),
  liefert aber über 10 min **keine einzige** Nachricht aus — weder Antworten noch Pushes („0 von 5 Anfragen beantwortet“,
  letzte Echtzeit-Meldung 21.11. 23:36, „Erreichbar“ seit 22.11. 23:01 false). Der Ping-Wächter greift dabei nicht, weil
  die Verbindung lebt. python-roborock kennt genau das (HealthManager, v3.8.3 „restarting unhealthy mqtt connections“,
  seit v3.16.1 kontoweit; v6.3.0 auch für A01): nach 3 Zeitüberschreitungen in Folge Sitzung neu aufbauen, höchstens alle
  30 min. RoboHub jetzt genauso: Anfrage über die Dauerverbindung ohne jede Nachricht auf ihrem Thema = Ausfall, jede
  Antwort setzt zurück; beim dritten Ausfall Socket aus/an (neue Anmeldung, neues Abo), Protokolleintrag. Zählung je Konto.
  Die Ursache auf Roborocks Seite ist unbekannt. Prüfstand: stummer Server → Neuaufbau beim dritten Ausfall, nicht vorher,
  nicht erneut innerhalb 30 min, Antwort setzt den Zähler zurück. **Live noch nicht bestätigt.**

## 0.52.1 (22.11.2026)

- **Dreame: gewählte Saugstufe beim Raumstart vorher als 4.4 setzen** (Tester mik per PN, L20 Ultra `dreame.vacuum.r2253w`:
  Debug „Raumreinigung selects [[1,1,0,2,1]] (4.26 = 0 → fest 1)“, gewählt Saugen/Leise/1×, gesaugt mit „Standard“).
  Die Vermutung vom 20.11. („4.26 = 1 → Roboter übergeht die selects“) ist damit widerlegt. Tasshack `clean_segment` schickt
  dieselben selects ohne vorheriges 4.4 — der L20 übergeht sie trotzdem. Jetzt: weicht 4.4 von der gewählten Stufe ab, erst
  `set_properties 4.4`, dann der Start (wie der Modus über 4.23). Barny (r9547a) übernahm die selects und stellte 4.4 danach
  selbst auf denselben Wert → gleicher Endstand. Durchgänge haben keine globale Eigenschaft und bleiben nur in den selects.
  Prüfstand: Reihenfolge 4.4 vor Start, „wie eingestellt“ fasst 4.4 nicht an (Gegenprobe gefangen). **Am L20 noch nicht bestätigt.**

## 0.52.0 (21.11.2026)

Wünsche tobitobsen (Forum 144636/171, erster echter Valetudo-Test: Roborock S5 + 2× Dreame L10S Ultra, Valetudo 206.10.0 —
Verbrauchsteile anzeigen/zurücksetzen, Karte, Start/Pause/Station/Orten live bestätigt).

- **Valetudo: Stationsaufgaben.** Neue herstellerneutrale Befehle 6 Absaugen, 7 Mopp waschen, 8 Mopp trocknen, 9 Stationsaufgabe
  beenden (`RoboHubModell::BEFEHL_*`, Namen `absaugen`/`moppWaschen`/`moppTrocknen`/`stationStopp`). Valetudo:
  `AutoEmptyDockManualTriggerCapability` {action: trigger}, `MopDockCleanManualTriggerCapability`/`MopDockDryManualTriggerCapability`
  {action: start|stop} (capabilityRouters). „Beenden" stoppt, was `DockStatusStateAttribute` meldet (cleaning → Waschen,
  drying → Trocknen), sonst Hinweis ohne Anfrage. Valetudo meldet jetzt seinen Befehlsumfang (`RoboHubBefehlsumfang`) aus
  `/api/v2/robot/capabilities`. Kachel: Abschnitt „Station" mit Knöpfen nur für gemeldete Befehle; Skript `ROBO_Absaugen`,
  `ROBO_MoppWaschen`, `ROBO_MoppTrocknen`, `ROBO_StationsaufgabeBeenden`.
- **Treiber ohne eigenen Befehlsumfang bekommen nur die fünf Grundbefehle** (`BEFEHLE_GRUND`, vorher alle Befehlsnamen —
  sonst hätten Dreame, Roborock & Co. plötzlich Stationsknöpfe ohne Funktion). Vor dem ersten Abruf ebenso.
- **Valetudo: Stations-Einstellungen** als Auswahlvariablen mit Aktion (und in der Kachel unter „Einstellungen"):
  Absaug-Häufigkeit (`AutoEmptyDockAutoEmptyIntervalControlCapability`, interval), Absaug-Dauer (…DurationControl, duration),
  Mopp automatisch trocknen (`MopDockMopAutoDryingControlCapability`, SimpleToggle enable/disable), Trockendauer
  (`MopDockMopDryingTimeControlCapability`, 2h…5h/cold/quiet), Waschtemperatur (`MopDockMopWashTemperatureControlCapability`).
  Auswahl nur aus `/properties` (supported…). Zwei bis drei zusätzliche lokale Anfragen je Abruf und Fähigkeit.
- **Fehlermeldungen an Visualisierungen (alle Hersteller).** Formularpanel „🔔 Fehlermeldungen" (neuer Fachpanel-Schlüssel
  `meldung`): Liste `Meldeziele` (Kachel-Visualisierung, WebFront, SMTP), Ton `MeldeTon`, Testknopf `ROBO_MeldungTesten`.
  Muster aus FrigateHub (SUITE.md Stolperstein 22: `VISU_PostNotificationEx` mit TargetID = Roboter, Rückfall 0;
  `WFC_PushNotification`; Byte-Kürzung 32/256). Ein Fehler meldet sich einmal (Attribut `GemeldeterFehler`), erneut erst nach
  Behebung oder bei anderem Text. Fehlererkennung wie die rote Kachelzeile (`istFehler`). **Nie live zugestellt.**
- README: zwei Narwal-Zeilen standen seit 0.49.0 versehentlich unter Valetudo.
- Prüfstand: 21 neue Prüfungen (Station, Einstellungen, Meldungen), 3 Gegenproben gefangen (Grundbefehle, Doppelmeldung,
  Stopp-Zuordnung).

## 0.51.2 (21.11.2026)

- **Neuanmelden hebt auch die 24-h-Sperre „Echtzeit nie verbunden“ auf** (Forum alsk1 144636/168: nach Neuanmelden mit 0.51.1
  Roboter wieder aktiv, Echtzeit-Instanz blieb inaktiv). `echtzeitSperren()` greift bei jedem Socket-Fehler vor der ersten
  Verbindung (gedacht für Symcon 9.1/Rust-TLS bei Dreame), also auch, wenn Roborock ein gesperrtes Konto schon auf
  Verbindungsebene abweist. `anmeldungAbschliessen()` setzt jetzt `EchtzeitGesperrtBis` zurück; liegt es wirklich am
  Zertifikat, sperrt der nächste Fehlversuch wieder 24 h. Vermutete Ursache, an alsk1s Konto noch nicht belegt.
  Prüfstand: Rücksetzen beim Neuanmelden (Gegenprobe gefangen).
- Live (alsk1, 21.11.2026): Neuanmelden mit neuem E-Mail-Code hob die über 28 h lange Roborock-Sperre auf (python-roborock-Beobachtung bestätigt).

## 0.51.1 (21.11.2026)

- **Roborock: Neuanmelden beendet die Verbindungspause** (Forum alsk1 144636/159: seit über 28 h ausgesperrt). python-roborock
  (`mqtt/session.py`, `MqttSessionUnauthorized`) beobachtet, dass neue Zugangsdaten eine Abweisung „nicht berechtigt“ sowohl bei
  Drosselung als auch bei ungültigen Zugangsdaten beheben; HA meldet dafür neu an. Bisher setzte eine neue Anmeldung nur `WarteBis`
  zurück, die Echtzeit blieb bis zum Ende von `EchtzeitPauseBis` (bis 6 h) zu. Jetzt setzt `anmeldungAbschliessen()` Pause und
  Pausenstufe zurück. Ab der dritten Abweisung in Folge empfiehlt der Hinweis ein Neuanmelden mit neuem E-Mail-Code (empfohlen,
  nicht erzwungen — das Bündel bleibt). Prüfstand: Hinweistext, Rücksetzen beim Neuanmelden.
- **Roborock: Wasser-Codes 205/206/208/209/210 mit Namen** (Forum lugge 144636/160: Saros 20 meldet während der Routine
  „Flur Test“ `water_box_mode` 210, Kachel zeigte „Stufe 210“). Namen aus python-roborock `WaterModes` (210 = SMART_WATER), nur
  als Anzeige des aktuellen Werts, nicht als Wahl angeboten.
- **Live bestätigt (lugge, Saros 20, 21.11.2026):** Programme aus 0.51.0 mit richtigen Namen, Start „Flur Test“ ausgeführt;
  Wiederverbinden nach „End of file“ des Client Sockets (11:55:27) selbst geklappt, Echtzeit-Meldungen ab 11:58 wieder da.

## 0.51.0 (21.11.2026)

- **Roborock: Programme aus der App starten** (Forum lugge 144636/155: „Programme aus der App aufrufen“, z. B. erst saugen, dann
  wischen). Die Roborock-App nennt sie „Routinen“; sie liegen in der Cloud. Quelle python-roborock `web_api/scenes.py`: Liste per
  Hawk-GET `/user/scene/device/{duid}`, Start per Hawk-POST `/user/scene/{id}/execute` (kein MQTT). RoboHub holt die Liste beim
  Laden der Räume (Attribut `Programme`), legt die Variable „Programm starten“ an, sobald es Programme gibt, und zeigt sie in der
  Kachel als Abschnitt „Programme“. Skript: `ROBO_ProgrammStarten($id, $programmID)`, nur IDs aus der gemerkten Liste (auch über
  die IPSView-Seite, dort zusätzlich mit Freigabe + Schlüssel). Mi-Home-Konten haben keine Routinen. Schlägt die Liste fehl, bleiben
  Räume und Karte unberührt. Prüfstand: Hawk-Signatur, Namen, ID-Prüfung, Variable bleibt bei leerer Liste; 3 Gegenproben (2 gefangen, ID-Filter doppelt in Treiber und Gerät = gleichwertig).
  **Nie an einem echten Gerät** — Tester lugge.

## 0.50.2 (20.11.2026)

- **Wachsende Pause bei abgewiesener Daueranmeldung** (Forum alsk1 144636/150: Konto nach dem Umstieg in „Cloud bremst"): statt fest
  15 min jetzt 15 · 2^n min (Attribut `EchtzeitPauseStufe`), höchstens 6 h wie python-roborock; zurück auf 0 bei angenommener Anmeldung.
  Prüfstand: Verdopplung, Obergrenze, Rücksetzen.

## 0.50.1 (20.11.2026)

- **Roborock-Konto am Virtual IO der Konsole** (Forum alsk1 144636/146): Mit 0.50.0 verlangt Roborock einen Client Socket. Hatte die
  Konsole beim Anlegen selbst einen „Virtual IO" erzeugt (nicht „RoboHub …" benannt), tauschte `verbindungSicherstellen()` ihn nicht
  aus → „inkompatible übergeordnete Instanz". `elternVonRoboHub()` nimmt jetzt jeden Virtual IO, an dem nur dieses Konto hängt
  (trägt weder Einstellungen noch Daten). Prüfstand: Tausch + Gegenfall „anderer Nutzer am selben Virtual IO".

## 0.50.0 (20.11.2026)

- **Roborock: dauerhafte MQTT-Verbindung je Konto** (Forum alsk1 144636/125+140: trotz 0.45.0 stundenlang „Cloud bremst";
  Ursache je Abfrage eine eigene MQTT-Sitzung — aktiv 30 s Zustand + 30 s Live-Karte je Roboter, bei 3 Robotern ~720/h;
  python-roborock/HA halten EINE Verbindung). Roborock meldet jetzt `echtzeitMoeglich()`: das Konto verbindet seinen
  Client Socket mit `mqtt-eu-N.roborock.com` (Wurzel `RoboHubRoborock::MQTT_WURZEL` statt Dreames, `mqttWurzel()`), Zugang
  md5(u:k)/md5(s:k) wie bisher, abonniert `rr/m/o/…/<duid>` je Gerät.
  - Anfragen: Weiche `austausch()` im Treiber → `transport` des Kontos (`ueberDauerverbindung`): PUBLISH `rr/m/i/…`, Antworten aus
    dem Postfach (Ring aus 256 Puffern, `ReceiveData` legt unter Semaphore ab, die Anfrage liest ab ihrem Startzähler). Ohne
    stehende Verbindung wie bisher die kurze Einzelsitzung.
  - Push: `pushLesenThema()` (dps 120–127 nach python-roborock `RoborockDataProtocol` → error_code/state/battery/fan_power/
    water_box_mode/Verschleiß) in den Schnappschuss — Änderungen sofort im Roboter.
  - Daueranmeldung abgewiesen (CONNACK 4/5): `EchtzeitPauseBis` + `WarteBis` 15 min, Socket zu, keine Einzelsitzungen; danach
    selbst neu. Socket mit fremder Wurzel (z. B. Dreames) wird beim ersten Mal umkonfiguriert (`ElternWurzel`).
  - Mi Home (Xiaomi) bleibt ohne Konto-Verbindung (`echtzeitMoeglich` false, Befehle lokal per miIO).
  - Prüfstand: 10 neue Prüfungen mit nachgebautem Roborock-Server hinter dem Client Socket; Gegenprobe (ohne Übergabeweg) gefangen.
    **Live offen**: ob Symcon `ReceiveData` parallel zur wartenden Anfrage ausführt (davon hängt der Antwortweg ab) — erster Test bei alsk1.

## 0.49.1 (20.11.2026)

- **Dreame 27.1 = 3** ist laut Tasshack `CHECKING` (Station prüft), keine Warnung — bis 0.49.0 als „Prüfen" und gelber Hinweis
  (Tester mik, L20 Ultra, dauerhaft). Jetzt „In Ordnung". 27.3 = 2 (Staubbeutel „Prüfen") bleibt, dort ist es `CHECK`.
- Debug „Befehl" beim Raumstart zeigt den Wert von 4.26 (1 = benutzerdefinierte Reinigung in der App an — dann nimmt der
  Roboter die Raumeinstellungen der App statt Saugstufe/Durchgänge aus dem Startbefehl).

## 0.49.0 (20.11.2026)

- **Neu: Valetudo-Treiber** (`libs/RoboHubValetudo.php`, Dietmars Auftrag 19.11.2026; Forum: Valetudo-Nutzer bisher nur mit
  MQTT-Skripten). Lokal über die REST-Schnittstelle des Roboters (`/api/v2/…`), Quelle Hypfer/Valetudo (Apache-2.0).
  Koppeln wie Narwal (IP im Konto), Geräte-ID = Valetudo-`systemId`. Fähigkeiten aus `/robot/capabilities`.
  Zustand aus `state/attributes` (Status/Akku/Station/Presets), Verbrauchsteile mit Prozent aus `properties.maxValue`,
  Statistik, Presets als Auswahl (feste Zahlen je Stufe/Modus), Räume (`MapSegmentationCapability`, Reihenfolge, 1–3
  Durchgänge, Modus/Saugstufe vorher), Orten, Zurücksetzen. Karte aus der ValetudoMap (RLE-Ebenen → Kodierung „rahmen",
  y gespiegelt, Winkel 0° Nord/Uhrzeigersinn → 90° − Winkel).
- **Zugangsschutz** (HTTP-Basic-Auth, optional): Benutzer + Passwort im Bündel — Dietmars Ausnahme 19.11.2026; Passwort nach
  dem Koppeln aus der Eigenschaft genommen, nie in Formular/Protokoll/Debug. 401 → Hinweis, neu koppeln.
  - Prüfstand: 31 Prüfungen (`test-valetudo.inc.php`), Gegenproben Winkel und Basic-Auth gefangen. **An keinem echten Gerät.**

## 0.48.0 (19.11.2026)

- **Roboterposition als Variablen** (Forum alsk1 144636/134: Roboter-Symbol über dem eigenen, maßstabsgetreuen Grundriss in
  IPSView per Fernsteuerungs-Variablen). Eigenschaft `PositionVariablen` (Standard aus) → `positionVariablen()` bei jeder
  Kartenänderung (`kartenBildPlanen`): „Position X/Y“ (Float, m ab der oberen linken Ecke des Kartenbilds = Ecke des
  Medienbilds, × 80 = dessen Bildpunkt) und „Blickrichtung“ (0–359°, 0° = rechts, gegen den Uhrzeigersinn). Nur Rasterkarten
  mit Roboter (Live-Karte, Echtzeit-Position). Ausschalten entfernt die Variablen.
  - Prüfstand: Umrechnung, Option an/aus.

## 0.47.0 (19.11.2026)

- **Karte als Bild im festen Maßstab** (Forum alsk1 144636/132: Stationspunkte zweier Geschosse weiter verschieden groß; IPSView
  kann zwei Bilder nicht maßstabsgleich ziehen). Mit Geometrie (Raster) zeichnet `RoboHubKartenMedium` jetzt 80 px je Meter
  (`PX_JE_MM` 0,08, längste Seite höchstens 2400 px), Station/Roboter mit Radius 175 mm, Weg 30 mm. Bildgröße folgt der echten
  Fläche — in IPSView mit Originalgröße passen Geschosse zusammen. Ohne Geometrie wie bisher (ganzzahlig auf ~900 px).
  - Prüfstand: fester Maßstab + zwei Geschosse mit gleich großer Station; Gegenprobe (alte Regel) gefangen.

## 0.46.0 (19.11.2026)

- **Kachel/eigene Seite: keine `<select>` mehr** (Forum hbraun 144636/127: in IPSViews WebView passierte bei Mähzeiten/
  Regenverzögerung gar nichts, Knöpfe gingen). Native Aufklapplisten öffnen sich in eingebetteten Browsern nicht immer →
  `wahlKnopf()` (Knopf mit aktuellem Wert ▾) + `wahlListe()` (Werte als Knöpfe darunter), `waehle()`; gilt für Einstellungen
  und den Raumstart (Modus/Saugstufe/Durchgänge). Offene Liste überlebt das 15-s-Nachladen. Im Browser geprüft (Kachel:
  requestAction, eigene Seite: WebHook `Einstellung`). Prüfstand: Kachel enthält kein `<select>`.

## 0.45.0 (19.11.2026)

- **Roborock: MQTT-Anmeldung abgewiesen (CONNACK 4/5) = Drosselung** (Forum alsk1 144636/125: „Zugangsschlüssel ungültig“ nach
  einer Reinigung mit Live-Karte, Konto abgemeldet). Bisher `anmeldungNoetig` → Bündel gelöscht, neue Anmeldung per E-Mail-Code
  nötig. Jetzt `RoboHubRoborock::connackFehler()`: 15 min Pause (`WarteBis`), keine Abmeldung — wie python-roborock
  (roborock_session.py „unauthorized/rate-limit error“ → nur Wartezeit). Ungültiger Zugang fällt weiter über HTTP 401 auf.
- **Dreame: 5. Feld der selects** (Forum power1625 144636/126: 3 Räume, 2 Durchgänge → zweiter Durchgang nur im letzten Raum):
  wie Tasshack `clean_segment` — fest 1 nur bei Geräten mit „customized cleaning“ (4.26 beantwortet), sonst Reihenfolge 1…n.
  4.26 wird in derselben Abfrage wie 4.4/4.5 mitgelesen; Debug „Befehl“ zeigt die gesendete Liste. Ob das den Befund behebt,
  ist offen (Modell L10s Pro Ultra Heat, 4.26 unbekannt).
- **Karte als Bild:** Station-/Roboterradius und Wegdicke nach der längeren Bildseite (vorher kürzere) — gleich groß bei
  flachen und quadratischen Karten (Forum alsk1 144636/125).

## 0.44.0 (19.11.2026)

- **Kachel: Einstellungen auswählbar** (Forum hbraun 144636/121, Worx): Einstellungen mit Auswahlliste und Aktion (`KACHEL_EINSTELLUNGEN`,
  z. B. Mähzeiten, Regenverzögerung, Zeitzuschlag, Saugstufe, Durchgänge) kommen als `einstellungen` in die Kachel-Daten und
  erscheinen im Abschnitt „Einstellungen“ als Auswahlfeld (Kachel: `requestAction`, eigene Seite: WebHook-Befehl `Einstellung`
  „Ident:Wert“ — nur mit Freigabe + Schlüssel und nur für Felder, die die Kachel gerade als Auswahl zeigt). Ohne Bedienung als Text.
  Nach dem Setzen wird die Kachel gleich mit dem neuen Wert aktualisiert. Text-Einstellungen bleiben im Überblick.
- **Kachel: „Details“** (eingeklappt): Akkutemperatur/-spannung, Ladezyklen, WLAN, Gesamtwerte, Messerlaufzeit, Firmware; beim
  Mäher „Gemähte Fläche/Mähdauer/Mähvorgänge gesamt“ (nur in der Kachel, Variablennamen bleiben).
  - Prüfstand: 5 neue Prüfungen am Worx; Gegenprobe Positivliste der eigenen Seite gefangen.

## 0.43.0 (18.11.2026)

- **Roborock: ausgeblendete Bereiche** (Forum alsk1 144636/115): Block 17 der „rr“-Karte (Unterkarte, ein Byte je Bildpunkt,
  vacuum-map-parser-roborock `RoborockSubmapType`) wird gelesen. Bits 8/16 (REMOVED_BORDER/REMOVED_AREA) = in der App
  ausgeblendet → als „außen“ gezeichnet; das Bild schrumpft auf den sichtbaren Teil.
- **Teppiche** (Bit 1): neue Eigenschaft `KarteTeppich` (Standard aus) zeichnet sie als Karomuster (eigene Paletten-
  farbe, Raumfarben bleiben). Die Option geht mit den Anfragen `raeume`/`livekarte` ans Konto (`$geraet['teppich']`);
  Ändern lädt die Karte beim nächsten Abruf neu. `RoboHubKartenbild::sauger()` nimmt die Maske `$roh['teppich']`
  herstellerneutral.
- **Roborock: Stationsteile** (Forum alsk1 144636/116): `strainer_work_times` (150) → „Waschwanne (Sieb der Station)“,
  `cleaning_brush_work_times` (300) → „Reinigungsbürste“, nur Prozent (Zähler, keine Sekunden); zurücksetzbar
  (python-roborock `ConsumableAttribute`).
- **Variable „Verbrauchsteil zurücksetzen“** (Eigenschaft `TeilVariable`, Standard aus): Aufzählung der vorhandenen Teile,
  Wert = Position in `TEILE` (neue Teile nur hinten anfügen). Ausschalten löscht die Variable.
  - Prüfstand: 14 neue Prüfungen.

## 0.42.0 (18.11.2026)

- **Neu: Karte als Bild (Medienobjekt)** (Forum alsk1 144636/105: IPSView ohne WebView). Eigenschaft `KarteMedium` (Standard aus)
  legt unter dem Roboter das Medienobjekt „Karte“ an (Ident `KarteBild`, gecacht, PNG über `IPS_SetMediaContent`).
  `libs/RoboHubKartenMedium.php` zeichnet mit GD auf das hochskalierte Kartenbild (ganzzahlig, bis 900 px): Weg, Station,
  Roboter mit Blickrichtung (wie Kachel: 0° rechts, gegen den Uhrzeigersinn), Raumnamen (GD-Schrift, ISO-8859-2, folgt
  `KarteNamen`); außerhalb durchsichtig. Ohne GD das unveränderte Kartenbild. Neu gezeichnet gesammelt nach 3 s (Timer
  `KarteBild`) nach jeder Kartenänderung (Räume laden, Live-Karte, Echtzeit-Position). Ausschalten löscht das eigene Objekt.
  - Prüfstand: 9 neue Prüfungen, 3/4 Gegenproben gefangen (4. gleichwertig: GD überträgt die Durchsichtigkeit auch ohne
    `imagepalettetotruecolor`).

## 0.41.1 (16.11.2026)

- **Kachel: Raumstart in der großen Karte**: Wer in der vergrößerten Karte Räume antippt, bekommt darunter gleich Modus,
  Saugstufe, Durchgänge und den Startknopf sowie die Rückmeldung — vorher musste man erst schließen (Stolperstein wie
  Forum power1625 144636/68). Die Karte wird dafür etwas niedriger.

## 0.41.0 (15.11.2026)

- **Kachel: Karte vergrößern** (Forum kronos 144636/101, Dietmars Auftrag „für alle Karten"): Antippen der Karte zeigt sie über
  die ganze Kachel, so hoch wie die Kachel es zulässt — mit Raumnamen (weiter antippbar zur Raumauswahl), Station, Weg und Roboter.
  Zurück mit erneutem Antippen, „✕ Schließen" oder Esc. Gilt für jede Karte (Dreame/MOVA, Roborock, Mi Home, Ecovacs, Mäher …),
  da sie alle dieselbe Kachel nutzen. Neue Kacheltexte „Enlarge map", „Shrink map", „Close".
  - Roborock-Karte jetzt an echten Geräten bestätigt: Saros 20 (lugge 144636/100), S5 (kronos 144636/101).

## 0.40.0 (15.11.2026)

- **Neu: Roborock-Reinigungsmodus** (Forum lugge 144636/98, Dietmars Auftrag): Saugen / Wischen / Saugen und Wischen wie in der App,
  als Variable „Reinigungsmodus“ (wie bei Dreame: 0 Saugen, 1 Wischen, 2 Saugen und Wischen; Anzeige 4 Benutzerdefiniert, 5 SmartPlan)
  und in der Kachel beim Raumstart. Nach python-roborock (Apache-2.0) `v1_clean_modes.py`: Erkennung wie `get_current_cleaning_mode`,
  Setzen per `set_clean_motor_mode [{fan_power, water_box_mode, mop_mode}]`. Eingestellte Saugstufe, Wassermenge und Route bleiben,
  wo sie passen; Wasser aus → 202, lehnt das Gerät ab (Wasser-Regler), einmal 235.
  - „Wischen“ nur für Modelle mit reinem Wischen: `PRODUCTS_WITHOUT_PURE_CLEAN_MOP` (Kurzmodelle) bekommen es nicht, unbekannte
    neuere (Saros 20 a307) schon. Dort heißt Saugstufe 105 „Aus“ statt „Sanft“.
  - Nur bei Geräten mit Wischmodul (`water_box_mode` im Status). „Saugen, dann Wischen“ (Raumtabelle `seq_type`) noch nicht.
  - Prüfstand: 10 neue Prüfungen, 4/4 Gegenproben gefangen. Nicht an einem echten Gerät — Tester lugge (Saros 20).

## 0.39.0 (15.11.2026)

- **Neu: Roborock-Karte** (Forum kronos 144636/93, Dietmars Auftrag „für beide Wege"). `libs/RoboHubRoborockKarte.php` liest die
  „rr"-Kartendatei (vacuum-map-parser-roborock, Apache-2.0: Blöcke Station/Bild/Weg/Roboter, Bildkopf vom Ende her, Raum = p >> 3
  bei p & 7 = 7, 50 mm je Punkt, Zeile 0 unten) und übersetzt die Bildpunkte in die Kodierung „rahmen" von `RoboHubKartenbild`
  (Raumfarben, Trennlinien, Namen wie bei Dreame). `RoboHubKartenbild::sauger()` nimmt dafür einen fertig gelesenen Weg (`$roh['weg']`).
  - Roborock-Konto: `get_map_v1` über MQTT, Antwort Protokoll 301 (große Karten als Teile 300…301, auch in falscher Reihenfolge),
    24-Byte-Kopf mit Endpunkt und Anfrage-ID (LE), Körper AES-128-CBC mit den Rohbytes der Nonce, IV 0, dann gzip
    (python-roborock `create_map_response_decoder`, Apache-2.0). `rahmenLesen` liefert dafür auch `zufall`.
  - Mi Home: Kartenname lokal per miIO `get_map_v1` (bei „retry" bis 3 Versuche), dann `/home/getmapfileurl {"obj_name"}` beim
    Server des Geräts → `result.url` → gzip (Xiaomi-Cloud-Map-Extractor, MIT).
  - `karte()` liefert das Bild mit Räumen und Station, `liveKarte()` zusätzlich Weg und Roboter (Live-Takt während der Reinigung).
  - Ohne Karte bleibt alles wie bisher (Räume ohne Bild, Debug „Karte").
  - Prüfstand: 15 neue Prüfungen (eigene rr-Datei, 301 in 3 Teilen, Mi-Home-Download), 5/5 Gegenproben gefangen.
  **Noch an keinem echten Gerät** — Tester kronos (S5), baraka (Qrevo), lugge (Saros 20).

## 0.38.3 (15.11.2026)

- **Schlafender Roboter ohne Warnflut** (Forum lugge 144636/92, Saros 20: nachts „Der Roborock antwortet nicht (offline oder im
  Ruhezustand?)" als Warnung, danach wieder normal). Neu `RoboHubFehler::offline()` / `$geraetOffline` für „der Roboter selbst
  antwortet nicht" (Roborock/Mi Home ohne jede Antwort, Dreame/MOVA -8/80001, Ecovacs ohne Antwort/4200, Vorwerk 404). Beim Abruf:
  Konto schreibt nur Debug (kein Kontofehler), Roboter „Erreichbar" aus, Instanz bleibt 102, Kachel zeigt „nicht erreichbar".
  Eine Warnung erst nach 24 h am Stück (`OfflineSeit`/`OfflineGemeldet`), „antwortet wieder" als Meldung; auch per Echtzeit
  zurückgesetzt. Befehle an einen schlafenden Roboter melden weiter als Warnung (Nutzer hat geklickt).
  Prüfstand: 3 neue Prüfungen, 2/2 Gegenproben gefangen.
- **Roboter: WebHook beim Löschen austragen** (Verbundhinweis EMS/MeterHub, Forum dallard): `Destroy()` entfernt `/hook/robohub<ID>`
  aus dem WebHook-Control, aber nur wenn die Instanz wirklich gelöscht ist (`!IPS_InstanceExists`) — beim Entladen des Moduls
  bleibt alles. Hilfsfunktion `hookAustragen()`, bewusst nicht `UnregisterHook` (Kernfunktion ab Symcon 8.2). 3 neue Prüfungen.

## 0.38.2 (14.11.2026)

- **Befehle je Gerät statt pauschal alle fünf** (Forum baraka 144636/89: Worx zeigt „Pause“ und „Stopp“, beide pausieren — die App
  kennt nur Pause). Neue optionale Schnittstelle `RoboHubBefehlsumfang::befehlsumfang()`; das Konto schickt bei jedem Abruf `befehle`
  mit (ohne Schnittstelle alle fünf), das Gerät merkt sie im Attribut `Befehle` und zieht die Befehl-Variable und die Kachelknöpfe nach.
  Eingeschränkt: Worx/Kress/Landxcape (Start, Pause, Station), AL-KO, Bosch Indego, STIHL iMOW (ältere Generation nur Start/Station),
  Eufy E15 (je ohne Stopp/Orten), Husqvarna, Segway Navimow (ohne Orten), GARDENA (ohne Pause/Orten), Miele (ohne Station/Orten).
  Per Skript bleibt alles wie bisher (unbekannte Befehle → klare Absage, Worx-Stopp = Pause).
- **Roborock/Mi Home: „Lädt“ nur noch im Zustand 8** (Forum baraka 144636/89, Qrevo: „Reinigt (5)“ und „Lädt: An“ zugleich).
  `charge_status = 1` kommt auch beim Putzen; HA und python-roborock werten nur den Zustand aus.
- Prüfstand: 4 neue Prüfungen.

## 0.38.1 (14.11.2026)

- **Dreame/MOVA: Code 114 als Hinweis statt Fehler** (Forum power1625 144636/86, L10s Pro Ultra Heat): Kachel zeigte rot „Fehlercode 114 (114)“,
  die App nur den Hinweis „Die Reinigungsaufgabe ist abgeschlossen, bitte reinigen Sie das Waschbrett des Wischmopps.“ Tasshack führt 114
  als `CLEAN_MOP_PAD` in `WARNING_ERROR_CODE`. Neu `SAUGER_HINWEISE`: Code → „Letzte Meldung“ (gelber Hinweis in der Kachel), kein Fehler,
  kein Fehlerzustand; verschwindet, sobald der Roboter ihn nicht mehr meldet. 68/70 bleiben stumm (App zeigt sie nicht).
- **Konto: letzte Echtzeit-Meldung mit Datum**, wenn sie nicht von heute ist (live auf Dietmars MOVA-Konto: „15:53:42“ um 14:48 vom Vortag).
- Prüfstand: 5 neue Prüfungen, 2/2 Gegenproben gefangen.

## 0.38.0 (14.11.2026)

- **Neu: Roborock im Xiaomi-Konto (App „Mi Home“)** (Forum kronos, 144636/77 und /82; Dietmars Auftrag: QR-Code zuerst, Passwort als
  Rückfall). Neuer Hersteller `xiaomi`, Treiber `RoboHubXiaomi` erbt Auswertung und Befehle von Roborock.
  - Anmeldung per QR-Code (Mi-Home-App scannt, Konto fragt alle 3 s nach) oder per Passwort, bei Bedarf mit E-Mail-Code;
    bei Captcha Verweis auf den QR-Code. Gespeichert werden nur userId/ssecurity/serviceToken/passToken, Erneuern alle 6 h
    über den passToken.
  - Cloud (RC4-verschlüsselt, Server wählbar oder automatisch) nur für Geräteliste mit Token und lokaler IP; Befehle und Abfragen
    lokal per miIO (UDP 54321). Nur Roborock-Altgeräte (`roborock.vacuum.*`, `rockrobo.vacuum.*`); MIoT-Sauger „noch nicht unterstützt“.
  - Quellen: Xiaomi-cloud-tokens-extractor, micloud, aholstenson/miio (alle MIT), hass-xiaomi-miot (Apache-2.0). Live ungeprüft.
- Konto: gemeinsames Ende jeder Anmeldung (`anmeldungAbschliessen`), Passwortfeld wird nur geleert, wenn etwas drinsteht.
- Prüfstand: 40 neue Prüfungen (Referenzwerte aus Python bzw. openssl), 6/6 Gegenproben gefangen.

## 0.37.9 (14.11.2026)

- **Konto: `GetCompatibleParents()`** (SUITE.md Stolperstein 28, Forum lugge 144636/81): Nach dem Tausch auf das Virtual IO (0.37.8) meldete die
  Konsole am Roborock-Konto „inkompatible übergeordnete Instanz – Schnittstelle ändern“, weil `RequireParent()` fest den Client Socket nennt.
  Das Konto nennt der Konsole jetzt je Hersteller die passende Verbindungsart (Client Socket, WebSocket Client oder Virtual IO).
- **Roborock: Wasserfluss-Regler** (python-roborock `clean_modes.py`, „water slide“): Saros 20 meldet `water_box_mode` = 220 + Reglerstellung 1–30;
  lugges App zeigte bei 235 „Mittel“, Regler 15. Anzeige mit den App-Bereichen (≤3 Sehr niedrig, ≤7 Niedrig, ≤12 Sanft, ≤17 Mittel, ≤22 Erhöht,
  ≤27 Hoch, ≤30 Extrem), Auswahl Aus + je Bereich ein Wert (221/225/…/250), Schreiben wie bisher über `set_water_box_custom_mode`.
  Die deutschen Bereichsnamen außer „Mittel“ sind nicht gegen die App geprüft.
- Prüfstand: 6 neue Prüfungen, 3 Gegenproben (2 gefangen, ID-Filter doppelt in Treiber und Gerät = gleichwertig).

## 0.37.8 (13.11.2026)

- **Konto: von der Konsole angelegten Dreame-Socket austauschen** (Forum lugge, 144636/78, Roborock Saros 20): Client Socket „Client Socket
  (RoboHub Konto)“ ging alle 1,5–2 min auf Störung („Fehler beim Lesen: End of file“). Er zeigte auf `app.mt.eu.iot.dreame.tech:19973` mit Dreames
  Wurzel — die Konsole legt ihn beim Neuanlegen an, solange „Dreame“ voreingestellt ist. Roborock hat keine Konto-Echtzeit, also meldete sich niemand
  per MQTT an, und Dreames Server trennte. Der Tausch gegen das Virtual IO griff nicht, weil er nur Instanzen mit dem Namen „RoboHub …“ anfasste.
  Jetzt gilt auch eine Verbindungsinstanz mit Dreames privater Wurzel (trägt nur RoboHub ein) als eigene; nie, wenn noch eine andere Instanz daran hängt.
- **Roborock: Stationsbits (dss) richtig gelesen**: Nur der Wert 1 meldet „leer/voll oder fehlt“, alle anderen gelten als in Ordnung
  (python-roborock `RoborockDssCodes._missing_` → okay). Saros 20 meldet dss = 2216 (alle drei Felder = 2) bei voller Station.
- Prüfstand: 5 neue Prüfungen, 4/4 Gegenproben gefangen.

## 0.37.7 (13.11.2026)

- **Echtzeit-Stau behoben** (Forum power1625, 144636/75, Symcon auf Raspberry Pi): Die Kachel hing 4–5 min hinter dem Roboter. Im Debug-Auszug
  kamen die MQTT-Meldungen regelmäßig, aber verspätet an — der Cloud-Abruf meldete um 11:27:47 schon „Mopp trocknen“ (2.1 = 8), die Echtzeit zählte
  noch bis 11:30:59 die Reinigungszeit hoch und meldete erst 11:31:48 „Zurück zur Station“. Ursache: zu viel Arbeit je Meldung, die Warteschlange
  wuchs. Je Meldung bisher 133 `Translate()`-Aufrufe (Symcon liest dabei jedes Mal die locale.json, SUITE.md Stolperstein 24), ~40× MaintainVariable,
  Formularzeile des Kontos zweimal, ganze Kachel samt Texten. Jetzt:
  - `RoboHubText::t` mit Merkliste (je Text einmal je Aufruf): 133 → 46 Symcon-Anfragen je Meldung (Prüfstand).
  - Roboter überspringt unveränderte Werte (Merker im Puffer + Wertvergleich mit der Variable): nur noch die geänderten Variablen.
  - Kachel bei Echtzeit höchstens alle 2 s neu (Timer `Kachel` zieht den neuesten Stand nach), Aktualisierungen ohne Texte (die Kachel behält sie vom Aufbau).
  - Konto: Formularzeile „Echtzeit“ nur bei Zustandswechsel oder alle 15 s.
  Live auf einem Raspberry Pi noch nicht gemessen — Bestätigung durch Stefan offen.
- **Kachel: Raumnamen über Fahrweg und Roboterpunkt** (`.ort{z-index:2}`, Forum 144636/74).
- Prüfstand: 4 neue Prüfungen, 3 Gegenproben (2 gefangen, ID-Filter doppelt in Treiber und Gerät = gleichwertig).

## 0.37.6 (13.11.2026)

- **Kachel: Farbschema aus Symcons CSS-Variablen** (Forum power1625, 144636/70): Rahmen-Messung lag im Web falsch (Flutter-Web), in der App
  galt die Gerätefarbe. Symcons `html-sdk.js` setzt aber `--card-color`/`--content-color` u. a. auf `:root` (nicht in der HTML-SDK-Doku,
  gelesen auf Dietmars 9.x unter `/usr/share/symcon/tile/html-sdk.js`). Reihenfolge jetzt: Kartenfarbe → Textfarbe → Rahmen → Gerät mit
  eigenem Hintergrund; 8-stellig mit führendem `ff` = AARRGGBB. Feste Hell/Dunkel-Wahl gegen das erkannte Schema → eigener Hintergrund.
  Im Browser mit nachgestellten Variablen geprüft (Web hell/Gerät dunkel, App dunkel ARGB, fest Hell in dunkler App, nur Textfarbe).
  SUITE.md Stolperstein 30.
- **Kachel: Raumnamen-Schalter unter der Karte**, je Gerät im Browser-Speicher gemerkt (Schlüssel je Instanz); Formular-Eigenschaft
  `KarteNamen` ist die Vorgabe. Symbol `map` (geprüfte Liste) statt ungeprüftem `eye`.
- Prüfstand: 2 neue/1 angepasste Prüfung.

## 0.37.5 (13.11.2026)

- **Kachel: eigener Hintergrund, wenn das Farbschema nicht erkennbar ist** (Forum power1625, 144636/68): Symcon nennt der Kachel das
  Schema der Visualisierung nicht (HTML-SDK-Doku); ist der umgebende Rahmen nicht lesbar (Symcon-App, manche Browser), galt die
  Geräteeinstellung — bei Stefan helles Design + dunkles Gerät = weiße Schrift auf Weiß, in der App umgekehrt. Jetzt zeichnet die Kachel
  in diesem Fall `--seite` als Hintergrund (Klasse `eigenbg`), Text bleibt immer lesbar. Festes Hell/Dunkel im Formular unverändert.
- **Kachel: Raumnamen im Kartenbild abschaltbar** (neue Eigenschaft `KarteNamen`, Standard an) — in der kleinen Karte sehr dominant.
- **Kachel: Raumnamen besser antippbar**: Stationssymbol `pointer-events:none` (lag bei Stefan über „Küche"), unsichtbar vergrößerte
  Tippfläche (`::before`), `touch-action:manipulation`. Im Browser nachgeprüft: Klick aufs Stationssymbol und knapp unter den Namen wählt den Raum.
- **Dreame-Sauger: Meldung aus 0.37.3 wird geleert**, auch wenn der Roboter 68 nicht mehr meldet („Meldung bleibt"). Leere Texte legen
  keine neue Variable an — Sauger ohne Meldungs-Variable bekommen keine.
- Prüfstand: 6 neue Prüfungen, 2/2 Gegenproben gefangen.

## 0.37.4 (12.11.2026)

- **Dreame: Ränder deaktivierter Räume ausgeblendet** (Forum power1625, 144636/66): Rand-/Wandpunkte tragen bei Dreame die Raumnummer
  mit (Standard `0x80 | id`, v3 Wand 1/2 mit id; Tasshack `100 + id`). 0.37.3 blendete nur die Flächenpunkte aus, die Ränder blieben
  als Fragmente stehen. Neu `RoboHubKartenbild::raumVonPunkt()`.
- **Code 68/70 gar nicht mehr angezeigt**: Stefan sieht „Mopp abnehmen" dauerhaft, auch in der Station; die App zeigt ihn nie. Kein Fehler,
  keine Meldung mehr (die von 0.37.3 geschriebene wird geleert), nur Debug.
- Prüfstand: 2 neue/1 angepasste Prüfung, 2/2 Gegenproben gefangen (Standard- und v3-Kodierung je eindeutig).

## 0.37.3 (12.11.2026)

- **Dreame: Raumtyp 10 = „Closet"/„Garderobe"** (Forum power1625, 144636/64): Die 0.37.2-Annahme „eigener Name schlägt Typ" war nicht
  die Ursache — Stefans Raum 4 hat keinen eigenen Namen, sondern Typ 10. Tasshack nennt ihn „Closet", die App „Garderobe"; RoboHub hatte
  „Storage room" („Abstellraum").
- **Dreame: in der App deaktivierte Räume ausgeblendet** — Kartenfeld `delsr` (Tasshack `hidden_segments`). Deaktivierte Räume behalten
  ihre Fläche in der Karte, deshalb griff der 0.37.2-Filter „ohne Bildpunkte" nicht. Jetzt fallen sie aus Raumliste, Raumknöpfen und
  Kartenbild (Punkte nicht gezeichnet, keine Marke). Live-Rahmen ohne `delsr`: Stand der gespeicherten Karte (Raumliste) gilt.
- **Dreame-Sauger: Code 68 „Mopp abnehmen" / 70 „Mopp abgenommen" sind Hinweise** (Tasshack `WARNING_ERROR_CODE`, App zeigt keinen
  Fehler): „kein Fehler", Text in „Letzte Meldung" wie beim Mäher. Bewusst eng gehalten.
- Prüfstand: 6 neue Prüfungen, 4/4 Gegenproben gefangen.

## 0.37.2 (12.11.2026)

- **Raumnamen nach Minuten englisch** (Forum power1625, 144636/61, Symcon 9.1 auf Raspberry Pi): Dreame, Ecovacs, Narwal und Roborock
  übersetzten Raumtypen („Kitchen" → „Küche", „Room 6") schon beim Speichern im Konto — je nach Ablauf (Formular-Knopf vs. Live-Karten-
  Takt) landete Deutsch oder Englisch im Attribut. Jetzt sprachneutral gespeichert, übersetzt bei der Anzeige (`RoboHubText::raum`,
  auch mit Index „Bedroom 2" und „Room n"): Kachel-Marken, Raumknöpfe, Variable „Raum reinigen", Formular. Alte deutsche Namen bleiben lesbar.
- **Dreame: eigener Raumname schlägt den Typ** (wie Tasshack `Segment.set_name`) — „Garderobe" erschien als Typname „Abstellraum".
- **Dreame: gelöschte/deaktivierte Räume ausgeblendet** — seg_inf-Einträge ohne Bildpunkte fallen weg wie bei Tasshack (`is_unmmaped`),
  ohne Bildinfo bleibt alles. Neu `RoboHubKartenbild::raeumeImBild()`.
- Prüfstand: 4 neue/angepasste Prüfungen, 2/2 Gegenproben gefangen.

## 0.37.1 (10.11.2026)

- **robot_activity: nicht erreichbarer Roboter = unbekannt** (Live-Befund 10.11.2026): Der LiDAX ist seit 07.11. offline (Abdeckung offen,
  vermutlich eingewintert), meldete aber „Bereit, außerhalb der Station" mit gültigem `validUntil` — Abruf und Konto-Echtzeit laufen weiter,
  der Zustand war drei Tage alt. FrigateHub hätte so Alarme für einen ausgeschalteten Mäher unterdrückt. Jetzt: Variable „Erreichbar"
  = aus → state -1, moving/outsideStation false, validUntil 0. Prüfung + Gegenprobe.

## 0.37.0 (10.11.2026)

- **Neuer Vertrag `ROBO_GetActivity($id)`, `robot_activity` 1.0** (abgestimmt mit FrigateHub 10.11.2026, Dietmars Auftrag): rein
  lesend, ohne Cloud-Anfrage — class, name, state (Verbund-Enum RoboHubModell), stateVariableID, moving (1/3/9), outsideStation
  (0/1/2/3/7/9/11), since, updatedAt (max. Variablen-Aktualisierung/Abruf/Echtzeit), validUntil (Echtzeit verbunden: jetzt + 300 s,
  sonst updatedAt + 3 × Abfrageabstand, deaktiviert: 0), realtime, pollIntervalS. Discovery über die Modul-GUID von RoboHubGeraet.
  Konto-Aktion `info` liefert dafür zusätzlich `echtzeit` (lokal).
- Prüfstand: 6 neue Prüfungen, 3 Gegenproben (2 gefangen, ID-Filter doppelt in Treiber und Gerät = gleichwertig).

## 0.36.1 (10.11.2026)

- **SUITE.md Stolperstein 27 — Verbindung im Fehlerstatus selbst neu aufbauen** (Hinweis EMS/EEBUSGateway 10.11.2026): Client Socket
  (Dreame/MOVA) und WebSocket Client (Husqvarna/GARDENA) verbinden sich nach einem Abbruch nicht zuverlässig selbst neu. Bisher blieb
  die MQTT-Echtzeit nach einem Abbruch bis zum nächsten Übernehmen/Neustart aus; beim WebSocket gab es nur einen Versuch, und der
  verband bei unverändertem Ziel gar nicht neu. Jetzt: Takt `Verbindung` schaltet die eigene Verbindungsinstanz im Status ≥ IS_EBASE
  aus und wieder an, Abstand 5/10/20 … s bis 5 min (WebSocket bis 1 h wegen des Monatskontingents der Hersteller-Schnittstelle),
  Meldung nur beim ersten Versuch und einmal bei Wiederherstellung. 24-h-Zertifikatssperre (Symcon 9.1) unverändert.
- Konfigurator: Spaltenüberschrift „Art" → englisches Literal „Type" (Konsole übersetzt); Prüfstand prüft jetzt auch Formulartexte
  mit weniger als drei Kleinbuchstaben am Stück.
- Prüfstand: 10 neue Prüfungen (Nr. 27), 5/5 Gegenproben gefangen.

## 0.36.0 (09.11.2026)

- **Store-Punkt 25** (Symcon-Review 06.11.2026, SUITE.md Store-Checkliste): Formulare werden nicht mehr selbst übersetzt — die Konsole
  übersetzt `caption`/`label`/`confirm` (auch Select-Optionen und Listenspalten) selbst über die locale.json. 148 feste
  `RoboHubText::t('…')` in Formularen, Einleitungs- und Doku-Zeilen sind jetzt englische Literale; Hersteller-, Regionen- und
  Miele-Länderauswahl ebenso. Selbst übersetzt wird nur noch, was die Konsole nicht sieht: Texte mit eingesetzten Werten
  (`t('… %s', …)`), Listenzeilen-Werte (Formular: Aufbau), Variablennamen, Meldungen, Kachel.
- Prüfstand: `konsole()` bildet die Übersetzung der Konsole nach (alle Formularabrufe laufen durch sie); neue Prüfungen „kein festes
  t() im Formular" und „jeder feste Formulartext hat einen deutschen Eintrag" — beide Gegenproben gefangen. Dabei gefunden und
  behoben: die Namen ausgeblendeter Bereiche in „Formular: Aufbau" wären englisch geblieben.

## 0.35.2 (04.11.2026)

- Raum-Einstellungen (Dreame): bis 0.35.0 gespeicherte deutsche Werte („Saugen · Standard") erschienen unter Englisch weiter deutsch
  (Dietmars Live-Befund). `gespeichert()` im Roboter führt alte deutsche Werte auf den englischen Schlüssel zurück und übersetzt dann;
  „Feuchte/Stufe/Modus n" speichert der Treiber jetzt sprachneutral als „Moisture/Level/Mode n". ApplyChanges baut die Variable neu auf,
  damit der Text gleich nach dem Update in der aktuellen Sprache steht. Prüfstand: beide Richtungen, Gegenprobe gefangen.

## 0.35.1 (04.11.2026)

- Englisch: restliche deutsche Texte übersetzt, gefunden über einen Abgleich mit allen Wörtern, die nur in den deutschen Übersetzungen
  vorkommen: Geräteart „Saug-/Wischroboter" (Roboter, Konto, Konfigurator), „, Modell", „📍 Orten", „keine" (Zeitpläne), „✅ Angemeldet als",
  „⏏️ Abmelden", „Ausgeblendet" (Formular: Aufbau), „Instanz #" (Konfigurator), Fehlertexte bei Roborock/Ecovacs/STIHL, Worx „HBI error",
  Husqvarna „GPS navigation problem".
- Raum-Einstellungen und Dreame-Zeitpläne: der Treiber speichert Modus/Saugstufe/Wasser als englischen Schlüssel, übersetzt wird erst
  bei der Anzeige (vorher blieb nach einem Sprachwechsel der alte Text stehen, bis der Roboter wieder einen Live-Rahmen schickte).
- Befund Live (Locale `en`, Browser deutsch): Konsole und Visualisierung übersetzen Texte, die genau einem locale.json-Eintrag
  entsprechen, selbst noch einmal in die Sprache des Browsers. Gemischte Anzeige gibt es deshalb nur, wenn Symcon und Browser
  verschiedene Sprachen haben. Instanznamen bleiben deutsch (der Code vergleicht sie).

## 0.35.0 (04.11.2026)

- **Englische Fassung.** Quelltexte im Code sind jetzt englisch (Symcon-Konvention), Deutsch kommt aus `locale.json`. Betrifft alle
  Formulare (Konto, Roboter, Konfigurator), Variablennamen, Auswahl- und Zustandstexte, Meldungen, Fehlertexte der Treiber und die Kachel.
  - `libs/RoboHubText.php`: `t()` übersetzt Sätze mit `%s`-Platzhaltern, `wert()` übersetzt Tabellenwerte erst bei der Anzeige,
    `tag()` Wochentage. Die drei Module setzen den Übersetzer im Konstruktor (`$this->Translate`).
  - Eine Haupttabelle `libs/locale.json`, `.tools/locale-bauen.php` kopiert sie in die drei Modulordner.
  - Kachel: `KACHEL_TEXTE` im Roboter, die Kachel schlägt per `T()` nach; Uhrzeit- und Zahlenformat je Sprache.
  - Kennungen bleiben deutsch und unverändert: Idents, Feld- und Teile-Schlüssel, Präfixe, Instanznamen der Verbindungsinstanzen.
  - Bestehende Variablen behalten ihren Namen (`MaintainVariable` benennt nicht um); neue entstehen in der Sprache von Symcon.
  - Logik, die an deutschen Texten hing (Wischen-Erkennung im Raumplan, Feuchte-Stufe), arbeitet jetzt sprachunabhängig.
- Neuigkeiten im Formular auf Versionen ab 0.26.0 gekürzt (älteres im CHANGELOG).
- Prüfstand: `.tools/test-englisch.inc.php` — Übersetzung für jeden `t()`-Text, Platzhalter-Anzahl, Formulare aller Hersteller ohne deutsche
  Reste, Kachel-Texte vollständig. Debug-Ausgaben bleiben deutsch.

## 0.34.1 (04.11.2026)

- **Store-Review (Stable 0.34.0):** „Es wäre schön, wenn du bei echtzeitKonfigurieren nur die variablen Parameter überschreiben würdest.
  Die anderen Parameter wurden ja bereits durch GetConfigurationForParent prinzipiell gesetzt." → `echtzeitKonfigurieren` setzt die
  vollständige Konfiguration nur beim ersten Einrichten einer Verbindungsinstanz (Attribut `ElternEingerichtet`), danach nur Host/Port/Open
  bzw. URL/Headers/Active per `IPS_SetProperty`. Prüfstand: drei Prüfungen, zwei Gegenproben gefangen.

## 0.34.0 (30.10.2026)

- **Neuer Treiber Eufy-Mähroboter E15 (T2880)** (`libs/RoboHubEufyMaeher.php`), lokal über Tuya 3.5 auf TCP 6668, nach
  Thomvanoorschot/ha-eufy-e15 und jasonacox/tinytuya (beide MIT). Anlass: Forum sirkentucky, der E15 läuft nicht über Eufys Saugroboter-Cloud.
  - Anmeldung einmalig: Eufy-Konto → Tuya-Sitzung der App → `localKey`. Der passende Schlüssel wird über die Aushandlung mit dem
    Mäher unter der eingetragenen IP gefunden. Passwort, Eufy-Zugang und Tuya-Sitzung werden verworfen. Tuya-Server nur `*.tuya{eu,us,cn,in}.com`.
  - Eine kurze Sitzung je Abruf (der Mäher erlaubt nur eine). DP 107/108 kommen nur als Meldung: RoboHub bittet darum und merkt sich den
    letzten Stand. Start DP 1 = true, Fortsetzen DP 2 = false, Pause DP 2 = true (nur beim Mähen), Zur Station DP 1 = false, keine Befehle beim
    Speichern der Karte. Schnitthöhe DP 110, Lautstärke DP 26. Stopp und Orten ehrlich abgelehnt, weil lokal nicht möglich.
  - Keine Antwort auf die Aushandlung (falscher Schlüssel oder andere Sitzung offen) führt nicht zum Abmelden; ausgeschalteter Mäher gilt als nicht erreichbar.
- Eufy-Treiber: Hersteller „nur Saugroboter", Fehlermeldung nennt den MQTT-Server und den Weg für Mäher.
- Prüfstand: Prüfwerte für Signatur und Tuya-Passwort unabhängig mit dem openssl-Werkzeug, nachgebauter E15 im Speicher und über echtes TCP. **Nicht
  gegen ein echtes Gerät und nicht gegen tinytuya geprüft.**

## 0.33.0 (29.10.2026)

- **„🪟 Formular: Aufbau"** (verbindliche Verbund-Konvention SUITE.md 3a) im Konto (drei Fachpanels) und im Roboter (bis zu sechs):
  je Bereich „Aufgeklappt", „Zugeklappt", „🙈 Ausgeblendet" (Vorrang in dieser umgekehrten Reihenfolge) und Position 1–99.
  Property `FormLayout` (Liste `{Key, Panel, Opened, Closed, Hidden, Pos}`, Schlüssel stabil und unsichtbar), Ausgeblendet =
  `visible:false` (Felder bleiben, Werte wirken weiter), unbekannte Schlüssel fallen auf Standard zurück, Knopf
  „↩️ Auf Standard zurücksetzen" (`ROBOHUB_/ROBO_ResetFormLayout`, nur im offenen Formular). Zentral im Trait `RoboHubFormular`;
  der Konfigurator (ein Fachpanel) bekommt kein Panel. Prüfstand: 17 Prüfungen, Gegenproben (Vorrang, Weglassen, Sortierung) gefangen.

## 0.32.0 (27.10.2026)

- **Neuer Treiber Eufy RoboVac/Omni** (`libs/RoboHubEufy.php`) für Geräte mit Eufys MQTT-Anbindung (u. a. X8/X9/X10, L60, C10/C20,
  G50, Omni S1 Pro), nach jeppesens/eufy-clean (Fork von martijnpoppen/eufy-clean, „Eufy-Clean License") — **nur Protokollwissen**
  (Endpunkte, DPS-Nummern, Protobuf-Feldnummern aus den .proto-Dateien der App), kein Code übernommen.
  - Anmeldung home-api v2 (App „Eufy"), sonst v1 („Eufy Clean"); user_center_info → user_center_token, gtoken = md5(id);
    get_user_mqtt_info → AWS-IoT-Endpunkt (nur `*.iot.*.amazonaws.com`), thing_name, Client-Zertifikat + Schlüssel. Passwort
    verworfen; ein Erneuerungsweg ist nicht belegt → bei 401 neue Anmeldung.
  - Zustand aus der AIOT-Geräteliste (letzte DPS-Werte): Protobuf-Geräte (153 WorkStatus mit Station/Waschen/Trocknen/Staub,
    163 Akku, 158 Saugstufe, 177 Fehler, 167 Statistik, 168 Verschleiß in Stunden) und Zahlen-Geräte wie G50 (15, 104, 102,
    106/177, 109 s, 110 m², 150 Verschleiß in Minuten). Reine Tuya-Altgeräte (11S, 30C, G30 …) bewusst nicht.
  - Befehle per MQTT mit gegenseitigem TLS (Amazon Root CA 1): ModeCtrlRequest auf 152 (Start mit auto_clean, Fortsetzen,
    Pause, Stopp, Heim), Orten 160, Saugstufe 158; G50 nach Mitschnitt (5=1/3, 122=1/2, 103, 102).
- `RoboHubMqttSitzung::oeffnen()` kann ein Client-Zertifikat (Datei 0600, nur während des Handschlags auf Platte; geprüft gegen einen
  lokalen TLS-Server mit Pflicht-Client-Zertifikat).
- Live 27.10.2026 ohne Konto: beide Anmeldewege antworten (5002), user_center_info/MQTT-Info → 401.
- Prüfstand: 19 Eufy-Prüfungen, 17/17 Mutationen gefangen. **Live ungetestet.**

## 0.31.0 (27.10.2026)

- **Neuer Treiber Kärcher Home Robots** (`libs/RoboHubKaercher.php`, RCV 2/3/5, RCF 3, RVC 3, RVM 4, RVF 7) über die Cloud von
  3iRobotix, nach lafriks/python-karcher (MIT, Anmeldung, Signatur, Verschlüsselung, MQTT-Themen) und vosadci/karcher-rcv5-ha
  (MIT, Zustandsregeln, work_mode-Gruppen, Fehlercodes, Befehle, Verschleiß, Produkt-IDs).
  - Anmeldung mit E-Mail + Passwort (AES-128-ECB wie die App), Passwort danach verworfen. Erneuern ohne Passwort über
    `user-center/auth/login/token` — von keiner Quelle genutzt, Format live ermittelt (Server nennt fehlende Felder,
    `versionCode`/`phoneSys` als Text, erfundener Schlüssel → 401). Scheitert die Erneuerung, ist eine neue Anmeldung nötig.
  - TLS gegen das selbst signierte 3iRobotix-Zertifikat (gepinnt als Wurzel, Namensprüfung an), REST per curl, MQTT als kurze
    Sitzung je Abruf/Befehl. Nur Server unter `.3irobotix.net` aus der (verschlüsselten) Serverliste werden angenommen.
  - Zustand aus `prop.get` (work_mode-Gruppen, Station über status 4/charge_state, Fehler nur außerhalb der Station, 21xx als
    „Letzte Meldung"), Akku, Fläche, Dauer, Verschleiß (Haupt-/Seitenbürste, Filter, Mopp) mit Reststunden, Firmware.
  - Befehle: Start/Pause/Stopp (`set_room_clean` 1/2/0, Bereichsreinigung über `set_zone_clean`), Stopp auf dem Heimweg =
    `stop_recharge`, Zur Station, Orten; Saugstufe/Wassermenge/Reinigungsmodus per `prop.set` (RVF 7 zählt Saugstufen ab 1).
  - Live 27.10.2026 ohne Konto: Serverliste, Signatur und Verschlüsselung angenommen (623 für unbekannte E-Mail), MQTT-TLS mit
    gepinntem Zertifikat ok, falscher Zugang → CONNACK 5.
- Prüfstand: 16 Kärcher-Prüfungen, 16/16 Mutationen gefangen. **Live ungetestet.**

## 0.30.0 (27.10.2026)

- **Neuer Treiber Miele Scout** (`libs/RoboHubMiele.php`) über die offizielle Miele-3rd-Party-API, nach Grizzelbee/ioBroker.mielecloudservice
  (MIT, Passwort-Anmeldung, Endpunkte, Aktionen), astrandb/miele (MIT, Phasen und Programme des Saugroboters) und nordicopen/pymiele (MIT).
  - Zugang: Client-ID + Secret (developer.miele.com) + Password-Grant mit `vg` (Land, neue Länderauswahl im Konto-Feld „Region").
    **Dietmars Entscheidung 27.10.2026 (wie AL-KO):** Client-ID + Secret im Bündel, Passwort verworfen.
  - `v1/devices?language=de`, nur Typ 23. Zustand aus programPhase 5889–5910 (Mieles eigener Text bevorzugt, Tabelle als Rückfall),
    status 255 = nicht verbunden, 8 = Störung. Programm (ProgramID) als Auswahl „Saugstufe" (Auto/Turbo/Leise, schreibbar).
  - Befehle `PUT actions` processAction 1/3/2 (Start/Pause/Stopp), vorher `GET actions` — im falschen Zustand ehrliche Absage mit den
    erlaubten Aktionen. „Zur Station"/„Orten" bietet Miele nicht.
  - Live 27.10.2026: alter (thirdparty/token) und neuer (Keycloak) Anmeldeserver antworten mit `invalid_client` auf erfundene Daten.
- Prüfstand: 11 Miele-Prüfungen, 10/10 Mutationen gefangen. Formular-Sucher in den Tests überspringt unsichtbare Elemente samt Inhalt.
  **Live ungetestet.**

## 0.29.0 (27.10.2026)

- **Neuer Treiber Vorwerk Kobold VR200/VR300** (`libs/RoboHubVorwerk.php`) nach stianaske/pybotvac (MIT), der Homey-App
  SornyKonst/Homey-App-Vorwerk-Kobold (MIT, live an einem VR300) und bndtblds/homeassistant-vorwerk (Apache-2.0, Fehlercodes).
  - Anmeldung per E-Mail-Code (Auth0 passwordless, mykobold.eu.auth0.com) über den vorhandenen Code-Weg des Kontos (wie Roborock).
    ID-Token (nicht access_token) für beehive `users/me/robots` → je Roboter `secret_key` + `nucleo_url` (nur Vorwerks eigener
    Server `nucleo.ksecosys.com` wird angenommen).
  - Zustand/Befehle direkt an nucleo, je Nachricht HMAC-SHA256 („serial(klein)\nDatum\nKörper", Kopf `NEATOAPP`). Zustände
    nach robot-state.js (Pause auch bei Aktion 6/15, `ui_alert_invalid` kein Fehler), deutsche Fehlertexte nach Gruppen,
    Hinweise als „Letzte Meldung". startCleaning je houseCleaning-Dienst (VR200 basic-1 ohne Karte, VR300 gespeicherte Karte).
    VR300-Bereiche über `getMapBoundaries` (nur Flächen, keine Sperrlinien), Nummer = Position.
  - Kontoschlüssel nur für die Geräteliste: lehnt Vorwerk die Erneuerung ab, laufen die Roboter weiter (Hinweis statt Abmelden).
  - Kobold VR7 bewusst nicht: andere Cloud („orbital"), einzige offene Quelle fragt keinen Zustand ab und setzt eine feste
    Grundriss-ID.
  - Live 27.10.2026 ohne Konto: beehive verlangt Schlüssel (401), nucleo kennt das Format („robot_serial not found", 404).
- Prüfstand: 18 Vorwerk-Prüfungen (Nachbau prüft jede HMAC-Signatur), 12/12 Mutationen gefangen. **Live ungetestet.**

## 0.28.0 (27.10.2026)

- **Neuer Treiber AL-KO Robolinho** (`libs/RoboHubAlko.php`) über die offizielle AL-KO Gardentech IoT API, nach trx222/alko-cli
  (MIT, docs/API.md + FINDINGS.md), jonkristian/alko und chave/homebridge-alko-mower (beide MIT).
  - Zugang: Client-ID + Secret beantragt der Nutzer bei AL-KO; OAuth2-Password-Grant mit `offline_access` → Erneuerungsschlüssel.
    **Dietmars Entscheidung 27.10.2026 (wie Husqvarna):** Client-ID + Secret im Bündel, Passwort verworfen. Neue Konto-Felder
    `ClientId`/`ClientSecret` (nur bei AL-KO sichtbar); das Secret wird nach der Anmeldung ins Bündel übernommen und geleert.
  - AWS-IoT-Shadow: `GET things/{id}/state` → reported. operationState WORKING/HOMING/CHARGING/IDLE_BASE_STATION/IDLE, Grund der
    Heimfahrt aus `situationFlags.homingTrigger*`, Regen-/Frostpause, PIN-Sperre (LOCKED_PIN/…_LOCKED), Fehlercode 999 = kein
    Fehler, Laufzeiten in Minuten, Wochenplan (aktive Fenster) als Anzeige. Befehle als PATCH `state/desired` mit `rtc`.
  - Live 27.10.2026: Anmeldeserver lehnt erfundene Daten mit `400 {"error":"invalid_client"}` ab, API ohne Schlüssel 401.
- Konto: Treiber können Zusatzfelder bekommen (`zusatz`).
- Prüfstand: 18 AL-KO-Prüfungen, 13/13 Mutationen gefangen (eine Lücke beim ausgeschalteten Mähfenster geschlossen).
  **Live ungetestet** (kein Gerät).

## 0.27.0 (26.10.2026)

- **Neuer Treiber STIHL iMOW** (`libs/RoboHubStihl.php`), beide Cloud-Generationen in einem Hersteller:
  - Neue Generation (iMOW 5/6/7, EVO; myimow) nach simontims/ha-imow-v2 (MIT, 16.10.2026), Endpunkte durch ioBroker.imow
    bestätigt: STIHL-ID (Azure B2C) mit eigenem PKCE-Paar, Cookies und CSRF selbst geführt (Schritte authorize → SelfAsserted →
    confirmed → token), danach Erneuerungsschlüssel — Passwort verworfen. `mowertwin/api/v1/mowers`: overallState-Gruppen wie
    die App (Regen → Wetterpause, „busy" nach isDocked), battery.level ×100, errorsActive mit STIHLs Text aus der öffentlichen
    Datei `myimow.stihl.com/app-i18n-messages/de-DE.json` (einmal am Tag), Statistik, Zonen. Befehle start-mowing
    (Vorgabedauer des Mähers, optional Zone), resume aus der Pause, pause, end-job-and-return-to-dock.
  - Ältere RMI-Serie nach ChrisHaPunkt/stihl-imow-webapi (MIT, 15.07.2026): Formular-Anmeldung (csrf-token/requestId),
    Weiterleitungen selbst verfolgt, Schlüssel aus dem Fragment, 30 Tage. **Dietmars Entscheidung 26.10.2026:** Passwort nicht
    speichern, Hinweis drei Tage vorher („Letzte Meldung"), danach Anmeldung nötig. Zustands-/Fehlertabelle (15 + 147 Einträge,
    deutsche Texte) aus messages.py. Befehle startMowing (2 h) und toDocking.
  - Erkennung: erst neue Generation; lehnt STIHL ab oder ist kein Mäher im Konto → RMI mit denselben Daten.
  - Live (ohne Konto): beide Anmeldungen laufen bis zur Passwortprüfung und erkennen „falsch" richtig.
- Konto: optionaler Treiber-Haken `anmeldeText()` für die Erfolgsmeldung.
- **Fehler behoben:** `ROBO_RaeumeReinigen("0")`, Kachel und Variable „Zone mähen" verwarfen die ID 0 (`array_filter`). Betraf
  den Husqvarna-Hauptbereich (workAreaId 0) seit 0.17.0 und die erste STIHL-Zone. Jetzt `raumIds()`.
- Prüfstand: 21 STIHL-Prüfungen (Nachbau mit PKCE-Prüfung, Cookies, Weiterleitungen), 14/14 Mutationen gefangen.
  **Live ungetestet** (kein Gerät).

## 0.26.0 (26.10.2026)

- Kachel mit **Symcon-Symbolen** statt Emojis (Forum Thilo, Beitrag 50: Emoji-Schrift auf dem Pi nachinstalliert, Symcon-Symbole
  trotzdem lieber). Weg laut HTML-SDK-Doku „Icons": `<script src="/icons.js">`, Font Awesome mit Symcons Satz, Stil `fa-light`.
  Live geprüft: Dietmars 9.0 liefert /icons.js ohne Anmeldung (1,2 MB gz), alle 41 benutzten Namen sind enthalten.
- Neue Eigenschaft `Symbole` (0 Symcon-Symbole = Standard, 1 Emojis). Ohne icons.js (fremde Seite) fällt die Kachel von selbst
  auf Emojis zurück (`window.FontAwesome` fehlt). Ein bekanntes Emoji am Anfang von Modul-Texten (Rückmeldung, Hinweise,
  Überblick) wird zum Symbol — PHP-Texte bleiben unverändert.
- Geprüft im Browser mit Symcons echter icons.js: Symbole in Zustand, Knöpfen, Hinweisen, Zeitplänen, Überblick, Verbrauchsteilen;
  Emoji-Einstellung und Rückfall ohne icons.js. Prüfstand: Icon-Namen gegen die geprüfte Liste, Ersatz-Emoji Pflicht, 4/4 Proben.
- **Offen:** Darstellung in der echten Kachel-Visualisierung und in IPSView (WebHook-Seite) noch nicht gesehen.

## 0.25.0 (26.10.2026)

Anlass: erster echter Worx im Forum (baraka/Adam, Worx m500, Beitrag 51): Anmeldung, Aktualisierung, Mähzeiten,
Regenverzögerung, Zeitzuschlag und Wochenplan laufen. Drei Befunde:
- **„Zustand" zeigte nur die Zahl** (bei Adam „7", live auch auf Dietmars 9.0: „5"). Symcon-Doku Wertanzeige: OPTIONS gibt es nur
  für Boolean/String; Ganz-/Kommazahlen brauchen INTERVALS mit „Konstante". `presAnzeige()` baut jetzt Intervalle
  (IntervalMin/MaxValue, ConstantActive/Value, …); live an einer Wegwerf-Variable geprüft: 7 → „Fehler". Seit 0.19.4 falsch.
  Prüfstand: OPTIONS in einer Zahlen-Wertanzeige ist jetzt ein Fehler, Intervall-Schlüssel werden geprüft.
- **Graues „!" und „übergeordnete Instanz ist inaktiv"** an Konto und Roboter, weil Konten ohne Echtzeit seit 0.18.8 einen
  geschlossenen Client Socket als Elternteil haben. Jetzt Symcons Virtual IO (`{6179ED6A-…}`, implementiert dieselbe
  Datenschnittstelle `{79827379-…}`, live gelesen) — immer aktiv. Eigene alte Sockets („RoboHub …") werden automatisch getauscht,
  fremde Instanzen nie. Konfigurator-Kette nimmt das tatsächliche Elternmodul (unverändert).
- **Mehr Werte wie das frühere MQTTworx:** Akkutemperatur (bt.t), Akkuspannung (bt.v), Ladezyklen (bt.nr), WLAN-Signal (rsi),
  Strecke gesamt (st.d m → km), Messerlaufzeit (st.b min → h), Firmware (fw). Neue Modellfelder, generisch nutzbar.
  „Gesperrt" nicht übernommen (in ioBroker.worx nicht belegt).
- Prüfstand: 7/7 Mutationen gefangen (OPTIONS statt Intervalle, Intervalle inaktiv, Client Socket statt Virtual IO, fremde
  Instanz getauscht, Strecke/Messerzeit ohne Umrechnung, WLAN fehlt). **Live ungetestet** — Virtual IO und Zustandsanzeige
  nach dem Update an Dietmars Anlage prüfen.

## 0.24.0 (26.10.2026)

- **Neuer Treiber Narwal** (`libs/RoboHubNarwal.php`, nach sjmotew/NarwalIntegration v1.0.11, MIT) — lokal,
  WebSocket ws://IP:9002, keine Anmeldung. Koppeln per IP wie iRobot (`koppelText()` jetzt je Treiber).
  - Rahmen `01 len+2 22|2a len Thema Protobuf`; Protobuf ohne Schema (eigener Leser/Schreiber); Antworten ohne Kennung
    in Sendereihenfolge zugeordnet, Bestätigungen mit 5-s-Frist, Heartbeat schuldet keine Antwort.
  - Erkennen: get_device_info mit allen bekannten Produktschlüsseln, nur die Antwort mit Geräte-ID zählt.
  - Abfrage schonend (NarwalIntegration #82/#90): nur Abo + Grundstatus, kein Wecken; ohne Rundmeldung „Ruht" mit Akku
    (Arbeitszustand der Antwort ist dann veraltet). Zustand nach models.py (2 mit 3.4 = 3, Rückfahrt 3.7 UND 3.10).
  - Befehle mit Weckfolge; Start = alle Räume über clean/start_clean (App-Vorgabe Saugen+Wischen), Pause → task/resume.
  - `RoboHubNarwalVerbindung`: WebSocket ohne TLS, zerteilte Nachrichten, Ping/Pong; `wsLesen` liefert jetzt `fin`.
- **Fehler behoben (alle Hersteller mit MQTT/WebSocket-Sitzung):** Kamen die letzte Antwort und das Schließen der Gegenstelle im
  selben Netzwerkpaket, ging die Antwort verloren (`RoboHubMqttSitzung::warte` gab sofort auf). Betrifft Worx-Befehle, Roborock,
  iRobot. Gefunden über den echten WebSocket-Gegenspieler für Narwal (sporadisch rot); jetzt deterministisch geprüft.
- Konto: „Wozu dieses Modul?" nennt jetzt auch Narwal, Navimow und Indego.
- Prüfstand: 37 Narwal-Prüfungen inkl. echtem WebSocket-Gegenspieler (`.tools/narwal-nachbau.php`), 13/13 Mutationen
  gefangen. iRobot-Teil räumt Merkdateien abgebrochener Läufe weg (Ursache des gelegentlich roten Koppel-Tests;
  parallele Prüfstand-Läufe stören sich über Temp-Dateien — nie gleichzeitig laufen lassen). **Live ungetestet.**

## 0.23.0 (26.10.2026)

- **Neuer Treiber Bosch Indego** (`libs/RoboHubIndego.php`, nach pyIndego MIT + sander1988/Indego Apache-2.0,
  Anmeldeanleitung nach ioBroker.boschindego MIT).
  - Anmeldung Bosch SingleKey ID (Azure B2C, Client-ID der Bosch-App), Rücksprung `com.bosch.indegoconnect://login`
    wie HA, ohne PKCE — live geprüft: Bosch nimmt die Adresse an, eine fremde lehnt es ab (AADB2C90006). Code aus der
    Konsolenzeile, der Adresse oder pur. Link-Anmeldung im Konto jetzt für Navimow und Indego gemeinsam.
  - `alms`, `alms/{sn}` (Modell aus bareToolnumber), `alms/{sn}/state` (Zustand nach pyIndego-Tabelle deutsch, Fehler,
    mowed, runtime), `operatingData` nur beim Mähen/Laden oder ohne bekannten Akku (wie HA — weckt sonst den Mäher);
    Indego 1000/1100/1200/10C/13C melden Volt → Prozent umgerechnet. Befehle PUT state mow/pause/returnToDock.
  - Eigener User-Agent (Boschs Firewall weist manche ab, pyIndego-Issue 119). 401 → beim nächsten Abruf erneuern.
- Modell: neues Feld `Fortschritt` (%, Position 42).
- Prüfstand: 17 Indego-Prüfungen, 11/11 Mutationen gefangen (eine Lücke beim gemerkten Akku durch zweiten Ruheabruf
  geschlossen). **Live ungetestet** (kein Gerät).

## 0.22.0 (26.10.2026)

- **Neuer Treiber Segway Navimow** (`libs/RoboHubNavimow.php`, nach niddu85/home-assistant-navimow und
  ioBroker.navimow, beide MIT). Dietmars Entscheidung: wie ioBroker die von Segway veröffentlichte
  Smart-Home-Kennung `homeassistant` nutzen und das offen sagen (Formular + README).
  - Anmeldung: „🔗 Anmeldeseite öffnen" (`ROBOHUB_Anmeldelink`, Link-Knopf), Weiterleitung
    `http://localhost:1/callback`, eingefügte Adresse oder Code → `oauth/getAccessToken`. Kein Passwort bei RoboHub,
    kein E-Mail-Feld. Erneuerungsschlüssel rotiert.
  - `smarthome/authList`, `getVehicleStatus` (vehicleState, capacityRemaining bzw. battery), `sendCommands`
    (StartStop/PauseUnpause/Dock; aus der Pause → PauseUnpause an). Ergebnis je Gerät geprüft, `alreadyInState` = ok.
  - Vorzeitig abgelehnter Schlüssel (401/4005/TOKEN_EXPIRED) meldet nicht ab, sondern erneuert beim nächsten Abruf.
- Prüfstand: 21 Navimow-Prüfungen, 10/10 Mutationen gefangen (Fortsetzen, alreadyInState, Abmelden bei 4005, Rotation,
  Akku-Vorrang, Merkdatei, Code aus Adresse, Antwort-Echo, requestId, Dock ohne params). **Live ungetestet** (kein Gerät).
- Nicht gebaut: Echtzeit (MQTT über WebSocket mit Bearer-Kopf), Position/Fortschritt/Zone, Orten, Einstellungen.

## 0.21.1 (26.10.2026)

- Forum (Thilo): beide Roomba reinigen zeitgesteuert fehlerfrei. `ROBO_Starten()` & Co. lieferten die Rückmeldung nur als
  Rückgabewert, die Kachel blieb stumm (über `RequestAction` auf „Befehl" kam sie). Jetzt `befehlMitKachel()` für alle
  öffentlichen Befehle (Start, Pause, Stopp, Station, Orten, Räume). Fachlich war der Weg schon gleich.
- Kachel auf Raspberry Pi ohne Bildzeichen: dort fehlt die Emoji-Schrift (Pi OS) — Hinweis im Forum
  (`fonts-noto-color-emoji`), kein Modulfehler.

## 0.21.0 (25.10.2026)

- Worx/Kress/LandXcape/Ferrex (Vorlage ioBroker.worx, MIT; Funktionsumfang wie das eingestellte Symcon-Modul MQTTworx):
  - `Regenverzoegerung` (cfg.rd, 0–720 min in 30er-Schritten) → `{"rd":n}`.
  - `Maehzeiten` an/aus: Draht-Mäher sc.m 1 = Zeitplan, 2 = Party-Modus (`{"sc":{"m":1|2,"distm":0}}`, ioBroker
    sendPartyModus); Vision sc.enabled 1/0.
  - `Zeitzuschlag` (sc.p −100…100 in 10er-Schritten) → ganzes sc zurück, ohne `ots` (ioBroker mowTimeEx, „hotfix").
  - Wochenplan als Anzeige (`zeitplaene`, neue Art „text"): sc.d/sc.dd je Tag [Start, Minuten, Kantenschnitt],
    Sonntag zuerst (ioBroker this.week); Vision sc.slots {d, s (min ab Mitternacht), t, cfg.cut.b}. Nur Tage mit Mähzeit.
  - Werte werden vor dem Senden geprüft; ungültige gehen nie an den Mäher.
- Ident `Zeitplan` war im Roboter schon die Kachel-Aktion „Termin schalten" — neue Variable heißt deshalb `Maehzeiten`.
  Prüfstand-Regel: kein Modell-Feld darf wie eine Sonder-Aktion heißen. 4/4 Mutationen gefangen (ots bleibt, Party-Modus
  falsch, Wochentage verschoben, Wertprüfung weg).
- Nicht gebaut: Mähzonen (mz/mzv), Wochenplan ändern, Kantenschnitt-Befehl, Echtzeit. **Live ungetestet** (kein Gerät).

## 0.20.0 (25.10.2026)

- Anlass: Code-Vergleich mit den vorhandenen Symcon-Mähermodulen (demel42 Automower, Symcon GARDENA) — beide haben
  Echtzeit über WebSocket, RoboHub fragte nur alle 5 bzw. 15 min ab. Dietmar: „Mache so wie Du denkst".
- **Konto: zweite Echtzeit-Art „websocket"** neben MQTT. Treiber melden sie über `echtzeitArt()`; das Konto legt dann
  Symcons WebSocket Client (`{D68FD31F-…}`, gleiche Datenschnittstellen wie der Client Socket, Eigenschaften live gelesen:
  Active/URL/Headers/VerifyCertificate/Type) statt des Client Sockets an. Ziel (Adresse + Kopfzeilen) über `wsZiel()`,
  im Puffer `WsZiel`, `VerifyCertificate` immer an. Text-Meldungen → `pushLesenMit($text, $buendel)` → Schnappschuss →
  Kinder. Lebenszeichen über `wsLebenszeichen()` alle 60 s (null = keins). Getrennt → neuer Versuch nach 30 s,
  verdoppelnd bis 1 h (`WsFehler`), dabei frisches Ziel. Token-Wechsel (Husqvarna `token`) → neu verbinden.
  Bestandskonten: eigene Verbindung („RoboHub …") falscher Art wird gegen die richtige getauscht, Fremdes nie.
  Konfigurator-Kette nimmt das tatsächliche Verbindungsmodul des Kontos.
- **Husqvarna** (aioautomower auth.py/session.py/const.py, MIT): `wss://ws.openapi.husqvarna.dev/v1` mit
  `Authorization: Bearer`, Ereignisse `*-event-v2` (mower/battery/planner allgemein zusammengeführt,
  cuttingHeight → settings.cuttingHeight, headlights → settings.headlight.mode, position → positions; message/calendar
  übergangen), Lebenszeichen = leere Textnachricht. Ereignisse werden in den Zwischenspeicher eingearbeitet (Alter bleibt,
  sonst spränge der nächste Abruf auf den alten Stand zurück); mit Echtzeit gilt er 1 h. Neu: `Schnitthoehe` (1–9) und
  `Scheinwerfer` (nur bei `capabilities.headlights`), schreiben per POST `mowers/{id}/settings`.
- **GARDENA** (py-smart-gardena smart_system.py, MIT): Adresse je Verbindung per POST `/v2/websocket` {locationId}
  (erster Ort mit Mäher), kein Kopf, kein Lebenszeichen; Meldungen MOWER/COMMON werden in den Zwischenspeicher gemischt.
- Prüfstand: Echtzeit-Strecke beider Treiber, Tausch alter Verbindungen, Konfigurator-Kette; 6/6 Mutationen gefangen
  (Zertifikat aus, Zwischenspeicher nicht nachgezogen, keine 1-h-Gültigkeit, Fremdes gelöscht, Ziel nicht frisch,
  Dateialter nicht erhalten).
- **Live offen** — Dietmar hat weder Husqvarna noch GARDENA.

## 0.19.4 (25.10.2026)

- Forum (Thilo): „Zustand" ließ sich zum Archivieren nicht speichern — Symcon: „Diese Darstellung ist nur für Variablen
  mit einer Variablenaktion verfügbar". `Zustand` war eine Aufzählung (ENUMERATION) ohne Aktion. Jetzt Wertanzeige mit
  Optionen (`presAnzeige()`: Value, Caption, IconActive, IconValue, ColorActive, ColorValue). Alle anderen Aufzählungen
  (Befehl, Raum, Einstellungen) haben eine Aktion.
- Prüfstand: Nachbildung zieht die Darstellung bei jedem `MaintainVariable` nach; neue Prüfung „Aufzählung nur mit
  Aktion" über alle angelegten Variablen. Die alte Pauschalregel „nie ColorValue/ColorActive" (vor der Korrektur von
  SUITE.md Stolperstein 9 am 18.10.2026) ersetzt durch „nur in der Wertanzeige".

## 0.19.3 (25.10.2026)

- Forum (Thilo, Umzug in seine echte Installation ohne Probleme): kein Weg, einen einzelnen Roboter abzuschalten.
  Neu: Property `Deaktiviert` („🔌 Diesen Roboter deaktivieren", Muster OCPPHub-Ladepunkt) — Takte Abruf/LiveKarte/
  Zuordnen aus, Status 104 „Inaktiv", `frageKonto()` lehnt ab (Abruf, Befehle, Karte, Skripte), Echtzeit-Meldungen
  werden ignoriert, Variablen bleiben unverändert.

## 0.19.2 (24.10.2026)

- Forum (Thilo, 0.19.1): Umstellen aller vier iRobot-Einstellungen funktioniert, die App übernimmt sie — **Schreiben
  live bestätigt.** Gleichzeitig offene iRobot-App → RoboHub-Fehler (Roboter erlaubt eine Verbindung); die Meldung nach
  dem zweiten abgewiesenen Versuch nennt jetzt diese Ursache.
- Wunsch: der Schalter soll nur die Kachel betreffen, nicht die Variablen. `EinstellungenZeigen` steuert jetzt nur den
  Überblick der Kachel; `IPS_SetHidden` entfällt. Einmalige Rücknahme (Attribut `EinstellungenFreigegeben`): bei
  ausgeschaltetem Schalter werden versteckte Einstellungs-Variablen wieder sichtbar, danach bleibt eigenes Verstecken
  unangetastet.
- Kachel-Überblick: Einstellungen mit Namen („Saugstufe: Hoch"), außer Reinigungsmodus.

## 0.19.1 (24.10.2026)

- Forum (Thilo, 0.19.0): alle vier Einstellungen am Schlafzimmer-Roomba = iRobot-App (Bildschirmfotos). **Live
  bestätigt (Lesen).** Beschriftungen auf die App umgestellt: Saugleistung Niedrig / **Mittel (= carpetBoost)** / Hoch,
  Durchgänge Einfach-/Zweifach-Reinigung / Reinigung nach Raumgröße, Behälter „Weiter reinigen, wenn voll" /
  „Nicht reinigen, wenn voll". Werte und Idents unverändert, nur die Aufzählungstexte.

## 0.19.0 (24.10.2026)

- Forum (Thilo, zwei Roomba 980): Einstellungen wie in der iRobot-App gewünscht (nicht in der Visu); Positionsanzeige
  für ihn unwichtig. Dietmars Auftrag: beides bauen, abschaltbar.
- iRobot-Einstellungen als Auswahl-Variablen (Weg `optionen` → `setze`), gelesen aus den Schaltern im Stand, geschrieben
  als `delta` {"state": …} — Saugleistung (`carpetBoost`/`vacHigh`: Eco / Automatisch / Höchste Leistung, Zuordnung wie
  Home Assistant), Durchgänge (`noAutoPasses`/`twoPass`: nach Raumgröße / einmal / zweimal) je als **Paar** (roombapy
  `set_preferences`: halbe Gruppen ignoriert der Roboter stillschweigend), Kanten-Reinigung (`openOnly` invertiert),
  Verhalten bei vollem Behälter (`binPause`). Rückmeldung „übernommen", wenn der Roboter die Werte zurückmeldet (≤ 8 s).
  Neue Felder `Durchgaenge`, `Kantenreinigung`, `BehaelterVoll` (Modell, Position 33–35). Vergleich: openHAB hat alle
  vier als Kanäle, Home Assistant nur die Saugleistung.
- Position (900er, `pose` in mm/° ab Station): beim Abruf während der Fahrt wenigstens 5 s zuhören, Positionen je
  Reinigung (Startzeitpunkt) in einer Temp-Datei sammeln (≥ 5 cm Abstand, höchstens 5000 Punkte). `liveKarte()` baut
  daraus ohne eigene Verbindung `RoboHubKartenbild::positionsKarte()` (1-m-Raster, Station, Weg, Roboter mit Winkel).
  Abschaltbar über die vorhandenen „Kartenbild zeigen"/„Live-Karte".
- Gerät: Property `EinstellungenZeigen` (Standard an) für alle Hersteller — aus: Einstellungs-Variablen versteckt
  (`IPS_SetHidden`), nicht im Kachel-Überblick; Aktion bleibt.
- Prüfstand: nachgestellter Roboter liefert Einstellungen (wie Thilos Rohdaten) und Positionen, nimmt `delta` an;
  Mutationen (Paar halbiert, Kanten vertauscht, Verstecken wirkungslos, Positionen nicht gesammelt) gefangen.

## 0.18.14 (24.10.2026)

- Rohdaten Thilo (980 „Schlafzimmer", ohne App, nach einer Reinigung in der Station): `cleanMissionStatus` ist
  danach vollständig zurückgesetzt (`mssnM`, `sqft`, `mssnStrtTm` = 0) — die Fläche kommt am Ende also nicht nach.
  Dafür trägt `cleanMissionStatus.nMssn` (2619) immer die Zahl aller Reinigungen → „Reinigungen gesamt" jetzt daraus,
  wenn `bbmssn` fehlt. Weitere gelieferte Felder für später: `pose` (x/y/theta), `vacHigh`/`carpetBoost` (Saugstufe),
  `noAutoPasses`/`twoPass` (Durchgänge), `binPause`, `ecoCharge`, `openOnly`, `schedHold`.

## 0.18.13 (24.10.2026)

- Forum (Thilo): **0.18.12 live bestätigt** — Knöpfe während eines Befehls gesperrt, „Station" beim Reinigen fährt
  ohne Fehler heim. Fläche/Dauer blieben beim Reinigen 0 (`sqft`/`mssnM`). Dauer jetzt ersatzweise aus
  `cleanMissionStatus.mssnStrtTm` (roombapy types.py, Unix-Zeit), nur bei laufendem Zyklus und plausiblem Start
  (0–6 h), nie kleiner als `mssnM`. Kachel zeigt die Fläche erst ab > 0. Ob der 980 `sqft` am Ende meldet: Rohdaten
  einer langen Reinigung angefragt.

## 0.18.12 (24.10.2026)

- Forum (Thilo, 0.18.11): Farben automatisch richtig (Rahmen-Hintergrund lesbar), Start/Pause/Station/Orten aus
  Kachel und `ROBO_Starten` funktionieren — **iRobot-Befehle live bestätigt**. Offen waren:
  - „Zur Station" mitten in der Reinigung: keine Änderung in 10 s. Der 980 nimmt `dock` beim Reinigen nicht an;
    Home Assistants Roomba-Integration pausiert deshalb zuerst. Jetzt: Phase aus dem Stand nach dem Abonnieren,
    bei `run` erst `pause` (bis `stop`), dann `dock`.
  - Klick auf einen zweiten Knopf, während ein Befehl lief → Fehler (eine Verbindung je Roboter). Jetzt: Kachel sperrt
    die Befehlsknöpfe bis zur Rückmeldung (Sicherheitsnetz 40 s); im Treiber eine Semaphore je Roboter (30 s), sodass
    Abruf und Befehle (auch aus Skripten) nacheinander laufen.
  - Abschnitt „Einstellung" mit „0 m² · 0 min" missverständlich → „Überblick", Eintrag „🧹 bisher … m² · … min".
- Prüfstand: nachgestellter Roboter ignoriert `dock` beim Reinigen; Mutation „ohne vorheriges Anhalten" gefangen.

## 0.18.11 (24.10.2026)

- Forum (Thilo, Kachel-Test, zwei 980): Kachel-Schrift dunkel auf dunklem Hintergrund — die Kachel folgte nur
  `prefers-color-scheme` (Gerät/Browser hell, Symcon-Visualisierung dunkel). Symcon gibt einer Kachel kein Farbschema
  mit (HTML-SDK-Doku; Verbund-Befund NRGDashboard 31.07.2026). Neu: Property `Farbschema` (0 automatisch, 1 hell,
  2 dunkel); automatisch misst die Kachel den Hintergrund des umgebenden Rahmens (falls lesbar), sonst wie bisher.
- „Start" war immer hervorgehoben (feste Klasse). Jetzt `hauptknopf` aus dem Zustand: Reinigen → Pause, Fehler →
  keiner, sonst Start.
- „Start" aus der Kachel: gesendet, aber Roomba fuhr nicht. RoboHub trennte direkt nach dem Senden. Jetzt bleibt die
  Sitzung offen (abonniert, bestätigt), bis der Roboter die erwartete Phase meldet (start/resume → run, pause → stop,
  dock → hmUsrDock/dock/charge), höchstens 10 s; Rückmeldung nennt die Phase oder sagt ehrlich „keine Änderung".
- Prüfstand: nachgestellter Roboter meldet nach einem Befehl die neue Phase (Flag `.taub` = schweigt); Kachel-Felder.

## 0.18.10 (24.10.2026)

- Forum (Thilo, zwei Roomba 980, einer mit, einer ohne iRobot-Cloud, 0.18.9): Abruf in allen Lagen (Station, frei,
  Reinigen, Pause, Heimfahrt, Laden) richtig, Akku = App. **0.18.9 live bestätigt.** Sporadisch zwei Fehler:
  - „keinen Zustand gemeldet (11–12 Meldungen in 15 s: nur wifistat, QoS 0)" — Roboter erreichbar, schickt aber
    keinen Stand. Jetzt: letzter vollständiger Stand (Schnappschuss, neues Feld `_abgerufen`) bleibt bis 15 min
    stehen; danach ehrlicher Fehler.
  - „Zielcomputer verweigerte die Verbindung" auf 8883 (beide Wege) — Roboter erlaubt eine Verbindung und gibt sie
    verzögert frei. Jetzt: schnell abgewiesen (< 3 s) → nach 3 s ein zweiter Versuch.
- Der zuletzt erfolgreiche TLS-Weg je Adresse wird gemerkt (Temp-Datei) und zuerst versucht — beim 980 entfällt der
  vergebliche OpenSSL-Handschlag, der beim Roboter kurz die einzige Verbindung belegt (mögliche Ursache der Abweisung).
- Konto: als „RoboHub Echtzeit (…)" angelegter, aber ungenutzter Socket wird umbenannt (bei Thilo angelegt, als noch
  Dreame voreingestellt war).
- Prüfstand: nachgestellter Roboter kann „nur Funk" (Flag-Datei); Rückfall, Altersgrenze, gemerkter Weg, Wiederholung
  nach Abweisung — vier Mutationen gefangen.

## 0.18.9 (21.10.2026)

- Forum (Thilo, Roomba 980, Symcon 9.0 Windows — nicht 9.1): Konfigurator-Kette mit 0.18.8 ohne Fehler, Roboter
  angelegt, Befehl „Start" fährt los (erster echter Befehl über den eigenen TLS-Weg). Abruf meist „Der Roboter hat
  keinen Zustand gemeldet", einmal kam ein Stand (direkt nach dem Start), danach ging nichts mehr.
- Vermutete Ursache: `RoboHubMqttSitzung` bestätigte eingehende PUBLISH mit QoS 1/2 nicht (kein PUBACK). Ein
  Server mit kleinem Sendefenster schickt dann nichts weiter. roombapy (paho/aiomqtt) bestätigt automatisch.
- Jetzt: QoS 1 → PUBACK, QoS 2 → PUBREC/PUBCOMP (gilt für alle Treiber mit kurzer MQTT-Sitzung). iRobot-Stand
  wartet 15 s statt 8 s. Fehlermeldung und Debug „Zustand" nennen Anzahl, Themen, QoS und Größe der Meldungen.
- Prüfstand: nachgestellter alter Roomba schickt den Stand mit QoS 1 und erst nach jeder Bestätigung weiter;
  Mutation „keine Bestätigung" gefangen.

## 0.18.8 (20.10.2026)

- Forum (Thilo, Symcon 9.1, iRobot, nach 0.18.7): „Die Erstellungs-Kette für RoboHubKonto ist unvollständig", dazu
  ein zweites Konto mit gleichem Hersteller/IP. Ursache: Konten ohne Konto-Echtzeit (iRobot, Roborock, Worx & Co.,
  Ecovacs, Husqvarna, GARDENA) hatten bewusst keinen Client Socket; `RoboHubKonto` verlangt ihn aber in
  `parentRequirements`. Symcon verwendet laut Doku (Konfigurator, Variante 2) nur übergeordnete Instanzen wieder,
  „deren übergeordnete Instanzen die Anforderungen der Kette erfüllen" → Konto ohne Socket nicht wiederverwendet,
  neues Konto angelegt, dessen Kette nicht bis zum I/O reicht. Dreame/MOVA-Konten (mit Socket) betraf es nicht.
- Jetzt: jedes Konto bekommt einen Client Socket (bei Herstellern ohne Echtzeit „RoboHub Verbindung (…, ungenutzt)",
  bleibt geschlossen). Die `create`-Kette reicht bis zum Client Socket (ohne Vorgaben).
- Live an 9.1 noch nicht bestätigt; Thilo testet.

## 0.18.7 (20.10.2026)

- Forum (Thilo, Symcon 9.1, Roomba 980 nach erfolgreichem Koppeln): „Erstellen" im Konfigurator → „Instanz #… hat
  bereits ein übergeordnetes Objekt (Code -32603)", danach war auch das Konto weg (Symcon rollt die Kette zurück).
  Ursache: `ApplyChanges` des neuen Roboters verband ihn per `ordneKontoZu()` sofort selbst mit dem Konto; Symcon
  verbindet laut `create`-Kette erst danach und scheitert dann. Betrifft alle Hersteller unter 9.1.
- Jetzt: Roboter ohne Verbindung warten 15 s (Timer `Zuordnen`, `RequestAction('Zuordnen')`) und ordnen sich nur zu,
  wenn sie dann noch frei sind. Falsch verbundene korrigieren weiter sofort.

## 0.18.6 (20.10.2026)

- Forum (Thilo, Roomba 980): Koppeln scheiterte. Ohne HOME-Druck: „nicht erreichbar ()" — TLS-Handschlag
  abgelehnt, Grund leer, weil `@stream_socket_client` die OpenSSL-Meldung schluckte. Ursache sehr
  wahrscheinlich: Firmware 2.x beherrscht RFC 5746 nicht, OpenSSL 3 (Symcon-PHP: 3.5.2) lehnt das ab
  („unsafe legacy renegotiation disabled"); roombapy setzt dafür `OP_LEGACY_SERVER_CONNECT`, PHP hat keinen
  Schalter. Mit HOME-Druck: Roboter schwieg auf die UDP-Suche.
- Neu `libs/RoboHubTls.php` (Dietmars Entscheidung): schlanker TLS-1.2-Client, nur RSA-Schlüsseltausch mit
  AES-128/256-CBC und HMAC-SHA256/SHA1, ohne Neuverhandlung (Anfragen des Servers werden ignoriert).
  `RoboHubIrobot::geraetVerbinden` versucht erst OpenSSL, dann den eigenen Weg; Fingerabdruck-Prüfung (TOFU)
  für beide gleich. `RoboHubMqttSitzung` nimmt auch eine `RoboHubTls`-Leitung.
- Fehlermeldung nennt jetzt die OpenSSL-Gründe (`openssl_error_string`) und den des eigenen Wegs.
- UDP-Suche: bis zu drei Versuche; Antwort wird eine Stunde gemerkt (Temp-Datei je IP) und genutzt, wenn der
  Roboter im Koppelfenster schweigt. Anleitung: erst ohne HOME anmelden, dann mit.
- Prüfstand: nachgestellter „alter" Roboter (`roomba-nachbau.php … alt`, echtes OpenSSL, nur TLS 1.2 +
  RSA/AES-CBC), Koppeln/Abruf/Befehl über den eigenen Weg, PRF-Prüfvektor, gemerkte UDP-Antwort, fremdes
  Zertifikat, Störer (`tls-stoerer.php`) für verfälschten Handschlag und verfälschte Nutzdaten. Mutationen
  (Schlüsselblock, Auffüllung, Verlauf, MAC, Lese-Zähler) gefangen; die eigene Finished-Prüfung ist nicht
  erreichbar, weil der Server den verfälschten Verlauf zuerst bemerkt.

## 0.18.5 (14.10.2026)

- Forum (Stephen): „RoboHub Konto" in der Instanzauswahl nicht gefunden. Konfigurator hat jetzt den Knopf
  „➕ Neues RoboHub Konto anlegen" (`ROBOCFG_KontoAnlegen`), der die Konto-Instanz direkt anlegt; Hinweistext
  bei leerer Liste verweist darauf.

## 0.18.4 (14.10.2026)

- Symcon 9.1 „Rust" (Forum, Torsten): Client Socket zum Dreame-Echtzeitserver „als fehlerhaft markiert", Konto und
  Roboter zeigten „übergeordnete Instanz fehlerhaft". Ursache: Alle Zertifikate der Dreame-Kette (Blatt,
  Zwischen-, Wurzel) gelten ab 31.12.1969; rustls-webpki (`src/time.rs`) unterstützt keine Zeiten vor 1970
  und lehnt sie als BadDerTime ab. OpenSSL (Symcon ≤ 9.0, PHP) akzeptiert sie.
- Nach Dietmars Entscheidung: Scheitert der Socket, ohne dass je eine Echtzeit-Verbindung stand, schließt
  RoboHub ihn für 24 h (`EchtzeitGesperrtBis`), erklärt den Grund im Konto, protokolliert eine Warnung und fragt
  weiter ab. Neuer Versuch automatisch nach 24 h (Timer `Erneuern`) oder per Knopf
  (`ROBOHUB_EchtzeitNeuVersuchen`). Konten, deren Echtzeit schon einmal lief, verbinden wie bisher neu.
  Zertifikatsprüfung bleibt unverändert streng (kein VerifyPeer-Abschalten).

## 0.18.3 (14.10.2026)

- Fix (Forum, Torsten, Symcon 9.1): alle 2–4 Minuten „Warning: Parameter DIGITS is not defined for this
  presentation" (RoboHubGeraet Zeile 770). Die Wertanzeige kennt DIGITS laut Symcon-Doku nur bei Ganz- und
  Kommazahlen; RoboHub setzte es auch bei Text-Variablen. Jetzt nur noch bei Zahlen.
- Prüfstand: MaintainVariable-Nachbildung meldet Zahlen-Parameter der Wertanzeige bei Text/Schalter.
