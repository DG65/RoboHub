# RoboHub

![Symcon](https://img.shields.io/badge/Symcon-PHPModul-blue)
![Modul Version](https://img.shields.io/badge/Modul-0.50.2-informational)
![Symcon Version](https://img.shields.io/badge/Symcon-9.0%2B-informational)
![License](https://img.shields.io/badge/License-PolyForm%20Noncommercial%201.0.0-orange)
[![Check Style](https://github.com/DG65/RoboHub/actions/workflows/check-style.yml/badge.svg)](https://github.com/DG65/RoboHub/actions/workflows/check-style.yml)
[![PayPal](https://img.shields.io/badge/PayPal-Spenden-blue?logo=paypal)](https://paypal.me/DietmarGureth)

🇬🇧 [English version](README.en.md)

Saug-, Wisch- und Mähroboter in IP-Symcon — herstellerneutral aufgebaut, heute mit
**Dreame** und **MOVA** (Apps „Dreamehome" und „MOVAhome"), **Roborock** (App „Roborock", ältere Modelle auch aus der App „Mi Home"),
**Ecovacs** Deebot und GOAT (App „Ecovacs Home"), **Vorwerk Kobold** VR200/VR300 (App „MyKobold"), **Miele Scout** (offizielle API), **Kärcher** RCV/RCF/RVC (App „Kärcher Home Robots"), **Eufy** RoboVac/Omni (App „Eufy Clean"/„Eufy"), **iRobot** Roomba/Braava, **Narwal** Flow/Freo, Saugroboter mit **Valetudo** und **Neato** Botvac D3–D7 mit **OpenNeato** (alle lokal, ohne Cloud), **Husqvarna Automower** und **GARDENA smart system** (jeweils offizielle API) sowie
den Mährobotern von **Worx** (Landroid), **Kress**, **LandXcape**, **Ferrex**, **Segway Navimow**, **Bosch Indego**, **STIHL iMOW** und **AL-KO Robolinho** — jeweils über die
Hersteller-Cloud.

## Was tut dieses Modul?

RoboHub holt Zustand, Akku, Reinigungs- bzw. Mähfortschritt und den Verschleiß der
Verbrauchsteile deiner Roboter nach Symcon und nimmt Befehle an: starten, anhalten,
stoppen, zur Station schicken, orten, einzelne Räume reinigen, Saugstufe/Wassermenge/
Reinigungsmodus wählen. Damit werden Roboter Teil deiner Automationen, z. B. „saugen,
wenn alle das Haus verlassen haben" oder „Mähen bei Regen abbrechen".

Alle Roboter bekommen dieselben Variablen und Befehle, egal von welchem Hersteller —
weitere Hersteller kommen als zusätzlicher Treiber dazu, ohne dass sich an Variablen,
Skripten oder Visualisierung etwas ändert.

## Aufbau

| Instanz | Aufgabe |
|---|---|
| **RoboHub Konto** | Anmeldung am Hersteller-Konto, verwaltet den Zugangsschlüssel, vermittelt alle Anfragen. Eine Instanz je Konto (z. B. eine fürs Dreamehome-Konto, eine fürs MOVAhome-Konto). |
| **RoboHub Konfigurator** | Eine Liste für die Roboter **aller** Konten; legt sie mit einem Klick an. Jeder Roboter verbindet sich danach selbst mit dem Konto, in dem er registriert ist. |
| **RoboHub Roboter** | Eine Instanz je Roboter: Variablen, Befehle, Raumreinigung. |

## Einrichtung

1. Modul über die Modulverwaltung hinzufügen: `https://github.com/DG65/RoboHub`
2. Instanz **RoboHub Konto** anlegen. **Ab Symcon 9.1** öffnet sich der Anmelde-Assistent von selbst: Hersteller
   wählen, Zugangsdaten eingeben, „Weiter"; je nach Hersteller folgt ein Code per E-Mail, ein QR-Code oder eine Taste
   am Roboter. Im Formular ist danach nichts zu übernehmen. Später geht es mit „🔑 Anmelde-Assistent öffnen" wieder
   hinein (neu anmelden, weiterer Roboter im Heimnetz).
   **Unter Symcon 9.0** (gilt auch für die Hinweise je Hersteller unten) Hersteller und Region wählen (Deutschland/Österreich/
   Schweiz: „Europa"), E-Mail und Passwort des App-Kontos eintragen, „Übernehmen", dann
   „🔑 Jetzt anmelden".
3. Für jedes weitere Hersteller-Konto (z. B. MOVAhome für den Mäher) eine weitere
   Konto-Instanz anlegen und anmelden.
   **Roborock** meldet sich ohne Passwort an: Hersteller „Roborock" wählen, E-Mail eintragen,
   „Übernehmen", „📧 Code anfordern", den Code aus der E-Mail ins Feld eintragen, „Übernehmen",
   „🔑 Jetzt anmelden". Die Region findet Roborock selbst.
   **Roborock in Mi Home** (Xiaomi-Konto, z. B. S5, S6, S50): Hersteller „Roborock in der App ‚Mi Home'" wählen,
   „📱 QR-Code anzeigen" und mit der Mi-Home-App scannen (Profil → Scan-Symbol), dort bestätigen. Ersatzweise
   E-Mail und Passwort eintragen und anmelden; schickt Xiaomi einen Code per E-Mail, diesen ins Passwortfeld
   eintragen und erneut anmelden. Gespeichert werden nur die Zugangsschlüssel. Die Cloud liefert nur Geräteliste,
   Geräteschlüssel und lokale IP — gesteuert wird lokal im Heimnetz (UDP 54321), Symcon und Roboter müssen im
   selben Netz sein.
   **Worx, Kress, LandXcape, Ferrex**: Marke wählen, E-Mail und Passwort der App eintragen,
   „Übernehmen", „🔑 Jetzt anmelden" — gespeichert bleibt nur der Erneuerungsschlüssel.
   **Ecovacs**: Land des Kontos wählen, E-Mail und Passwort eintragen, anmelden. Verlangt Ecovacs eine
   Bestätigung, „📧 Code anfordern", den Code aus der E-Mail ins Passwortfeld, „Übernehmen", erneut
   anmelden.
   **iRobot** (lokal): Hersteller „iRobot" wählen, IP-Adresse des Roboters eintragen, „Übernehmen". Roboter
   steht auf der Station: einmal „🔑 Jetzt anmelden" (RoboHub sucht den Roboter), dann HOME-Taste etwa
   2 Sekunden halten, bis Töne kommen, und sofort noch einmal „🔑 Jetzt anmelden". Für weitere Roboter
   dasselbe mit deren IP — sie landen im selben Konto.
   **Husqvarna**: Auf [developer.husqvarnagroup.cloud](https://developer.husqvarnagroup.cloud/) mit dem
   Husqvarna-Konto anmelden, eine Anwendung anlegen (Redirect-URL beliebig, z. B. `http://localhost`),
   „Authentication API" und „Automower Connect API" verbinden. Application Key ins Feld „Application Key",
   Application Secret ins Feld darunter, anmelden.
   **GARDENA**: genauso, nur „GARDENA smart system API" statt „Automower Connect API" mit der Anwendung
   verbinden (eine Anwendung kann beide haben).
   **Vorwerk Kobold**: Hersteller „Vorwerk Kobold" wählen, E-Mail des MyKobold-Kontos eintragen, „Übernehmen", „📧 Code
   anfordern", den Code aus der E-Mail eintragen, anmelden. Kein Passwort.
   **Miele Scout**: Zuerst auf [developer.miele.com](https://developer.miele.com) einen Zugang anlegen (Client-ID und
   Client-Secret). Hersteller „Miele Scout" wählen, Land des Kontos, Client-ID, Secret sowie E-Mail und Passwort der Miele-App
   eintragen, anmelden. Das Passwort wird verworfen; Client-ID und Secret bleiben im Konto. Am Roboter Fernsteuerung erlauben.
   **Kärcher**: Hersteller „Kärcher" wählen, Region (Europa für DE/AT/CH), E-Mail und Passwort der App „Kärcher Home Robots"
   eintragen, anmelden. Das Passwort wird verworfen.
   **Eufy-Mäher E15**: Hersteller „Eufy Mähroboter E15" wählen, IP-Adresse des Mähers (im Router fest vergeben), E-Mail und Passwort des Eufy-Kontos eintragen, anmelden. Das Konto wird nur einmal für den Geräteschlüssel gebraucht, das Passwort wird verworfen.
   **Eufy**: Hersteller „Eufy" wählen, E-Mail und Passwort der App „Eufy Clean" bzw. „Eufy" eintragen, anmelden. Das Passwort
   wird verworfen.
   **Segway Navimow**: Hersteller „Segway Navimow" wählen, „Übernehmen", „🔗 Anmeldeseite öffnen" und dort
   mit dem Navimow-Konto anmelden. Danach landet der Browser auf `http://localhost:1/callback?code=…` — die
   Seite lädt nicht, das ist gewollt. Diese Adresse aus der Adresszeile ins Feld „Code" kopieren, „Übernehmen",
   „🔑 Jetzt anmelden" (der Code gilt nur wenige Minuten).
   **Narwal** (lokal): Hersteller „Narwal" wählen, IP-Adresse des Roboters eintragen (am besten im Router fest
   vergeben), „Übernehmen", „🔑 Jetzt anmelden". Kein Konto, kein Passwort. Für weitere Narwal dasselbe mit deren IP.
   **Valetudo** (lokal): Hersteller „Valetudo" wählen, IP-Adresse des Roboters eintragen, „Übernehmen", „🔑 Jetzt
   anmelden". Kein MQTT-Broker nötig. Nur wenn in Valetudo der Zugangsschutz eingeschaltet ist, auch Benutzername und
   Passwort eintragen — die muss RoboHub dann im Konto behalten, weil Valetudo sie bei jeder Anfrage verlangt.
   **Neato mit OpenNeato** (lokal): Hersteller „Neato Botvac D3–D7 mit OpenNeato" wählen, IP-Adresse der Platine eintragen (am
   besten im Router fest vergeben), „Übernehmen", „🔑 Jetzt anmelden". Kein Konto, kein Passwort.
   **STIHL iMOW**: Hersteller „STIHL iMOW" wählen, E-Mail und Passwort wie in der iMOW-App, anmelden. RoboHub
   erkennt selbst, ob es ein neuer (iMOW 5/6/7) oder ein älterer Mäher (RMI-Serie) ist.
   **AL-KO Robolinho**: Zuerst bei AL-KO den API-Zugang beantragen
   ([alko-garden.de/iot-api-zugang-anfordern](https://alko-garden.de/iot-api-zugang-anfordern/)) — du bekommst Client-ID und
   Client-Secret. Hersteller „AL-KO Robolinho" wählen, Client-ID, Secret sowie E-Mail und Passwort der inTOUCH-App eintragen,
   anmelden. Das Passwort wird verworfen; Client-ID und Secret bleiben im Konto, weil AL-KO den Zugang nur damit erneuert.
   **Bosch Indego**: Hersteller „Bosch Indego" wählen, „Übernehmen". Im Browser (Chrome, Edge oder Firefox) zuerst
   die Entwicklerkonsole öffnen (F12, am Mac Wahl + Befehl + I), dann „🔗 Anmeldeseite öffnen" und mit der Bosch
   SingleKey ID anmelden. Bosch leitet danach auf die App-Adresse `com.bosch.indegoconnect://login?…code=…` um,
   die der Browser nicht öffnen kann — die Konsole zeigt sie als fehlgeschlagene Weiterleitung. Diese Adresse
   (oder die ganze Konsolenzeile) ins Feld „Code" kopieren, „Übernehmen", „🔑 Jetzt anmelden". So macht es auch
   ioBroker.
4. **Einen** RoboHub Konfigurator anlegen — er zeigt die Roboter aller Konten. Roboter
   auswählen, „Erstellen". Achtung: Der Papierkorb hinter einer Zeile löscht die Instanz.

## Variablen

Eine Variable entsteht erst, wenn dein Modell den Wert tatsächlich liefert.

- **Zustand** (herstellerneutral): Bereit, Reinigt/Mäht, Pausiert, Fährt zur Station,
  Lädt, In der Station, Station arbeitet, Fehler, Ruht, Kartiert, Aktualisiert Firmware,
  Wetterpause (Mäher). Dazu **Zustand (Hersteller)** mit dem Originalwert im Klartext.
- **Befehl**: Start/Fortsetzen, Pause, Stopp, Zur Station, Orten.
- **Raum reinigen** (Sauger) bzw. **Zone mähen** (Mäher): Auswahl der Räume bzw. Mähzonen aus der
  gespeicherten Karte, auch mehrere auf einmal.
- Fehler, Akku, Lädt, gereinigte Fläche, Reinigungsdauer, Verbrauchsteile (Hauptbürste,
  Seitenbürste, Filter, Mopp/Walze, Sensoren, bei Roborock mit Station Waschwanne (dazu verbleibende Moppwäschen) und
  Reinigungsbürste, beim Mäher Messer), Station, Frisch-/
  Schmutzwasser, Staubbeutel, Reinigungsmittel, Stationsfehler und Trocknen: Restzeit (Roborock, seit 0.68.0), Gesamtstatistik.
- Saugstufe, Wassermenge (bei neueren Dreame/MOVA seit 0.68.0 „Feuchtigkeit“ 1–32 wie in der App), Reinigungsmodus: direkt schaltbar — seit 0.44.0 auch in der Kachel (Abschnitt „Einstellungen“, z. B. Mähzeiten und Regenverzögerung beim Worx); dazu der aufklappbare Abschnitt „Details“ mit Akkuwerten, WLAN, Gesamtwerten und Firmware.
- **Kartenbild** auf Kachel und IPSView-Seite: Räume bzw. Mähzonen mit Namen zum Antippen; Antippen der Karte vergrößert sie auf die ganze Kachel (seit 0.41.0), gewählte Räume lassen sich dort direkt starten (seit 0.41.1).
- **Karte als Bild** (seit 0.42.0): auf Wunsch zusätzlich als Medienobjekt „Karte“ (PNG mit Räumen, Station, Weg, Roboter und Raumnamen, außen durchsichtig, seit 0.47.0 im festen Maßstab von 80 Bildpunkten je Meter), z. B. für IPSView ohne WebView. Einschalten unter „Kachel und IPSView“. Braucht die GD-Erweiterung von PHP, sonst nur die Räume.
- **Produktbild als Bild** (seit 0.60.0): auf Wunsch zusätzlich als Medienobjekt „Produktbild“ (das eigene Bild, falls eingetragen, sonst das des Herstellers), z. B. für ein Bildelement in IPSView. Symcon lädt es einmal herunter und erst wieder, wenn sich die Adresse ändert.
- **Hindernisfotos** (seit 0.64.0, Dreame/MOVA): Hat der Roboter in der App die Fotos zur Hinderniserkennung eingeschaltet, zeigt die Kachel unter „Zuletzt erkannt“ die drei neuesten mit Art und Uhrzeit; Antippen zeigt das Foto groß. Auf Wunsch zusätzlich das neueste als Medienobjekt „Hindernisfoto“. RoboHub holt die Fotos mit der Live-Karte (also während und direkt nach der Arbeit) und erhält dafür vom Roboter einen Schlüssel (Aktion 14.1, schaltet nichts). Auf der eigenständigen Seite nur mit Schlüssel und freigegebener Bedienung.
- **Kurzansicht für kleine Kacheln** (seit 0.58.0): Symbol, Zustand, Akku, Fehler und auf Wunsch die Befehle. Seit 0.60.0 zusätzlich wählbar: Produktbild statt Symbol und die Räume bzw. Mähzonen als Knöpfe mit Modus, Saugstufe und Start.
- **Roborock-Karte wie in der App** (seit 0.43.0): in der App ausgeblendete Bereiche fehlen auch in RoboHub; Teppiche auf Wunsch als Karomuster („Teppiche in der Karte zeigen“).
- **Roboterposition als Variablen** (seit 0.48.0, einschaltbar): „Position X/Y“ in Metern ab der oberen linken Ecke des Kartenbilds und „Blickrichtung“, z. B. für ein Symbol über dem eigenen Grundriss in IPSView.
- **Raum reinigen mit Wahl** wie das „benutzerdefiniert"-Fenster der App: Modus, Saugstufe und
  Durchgänge nur für diesen Start.
- **Zeitpläne** (Saug- und Mähroboter) aus der Hersteller-App anzeigen und ein-/ausschalten.
- **Live-Karte** während der Arbeit: gefahrener Weg und Roboterposition, fertiger Weg bleibt danach stehen.
- **Nicht stören** (an/aus, Beginn, Ende) und **Lautstärke**: direkt schaltbar, bei Saug- und
  Mährobotern.
- **Verbrauchsteile zurücksetzen** nach Wechsel oder Reinigung — im Formular (mit
  Sicherheitsabfrage) und auf der Kachel (↺, dann bestätigen), auf Wunsch auch über die Variable
  „Verbrauchsteil zurücksetzen“ (seit 0.43.0, z. B. für IPSView). Jede Rücksetzung steht im
  Symcon-Protokoll.

## Echtzeit-Meldungen

Jede Konto-Instanz hält (abschaltbar, Panel „⚡ Echtzeit-Meldungen") eine verschlüsselte
MQTT-Verbindung zum Server des Herstellers. Ändert sich etwas am Roboter — Zustand, Akku,
Fehler, Station —, steht es sofort in Symcon und auf der Kachel. Die Verbindung läuft über
eine automatisch angelegte Client-Socket-Instanz; das Server-Zertifikat wird gegen die
Zertifizierungsstelle des Herstellers geprüft (Zertifikat und Servername), fremde Server
werden abgelehnt. **Ab Symcon 9.1 (Rust, auch 10.0):** Dort lehnt die neue TLS-Prüfung die Zertifikate des
Dreame/MOVA-Echtzeitservers ab (sie gelten ab 31.12.1969, unterstützt wird nichts vor 1970). RoboHub
schließt die Verbindung dann selbst und fragt nur ab; einmal am Tag versucht es die Echtzeit erneut.
Die regelmäßige Abfrage bleibt als Sicherheitsnetz, die schnelle
30-Sekunden-Abfrage während der Arbeit entfällt, solange Meldungen ankommen.

Die Client-Socket-Instanz stellt RoboHub selbst ein; ihre Felder sind deshalb gesperrt. Kommt über die
Echtzeit nichts mehr an, im Panel „⚡ Echtzeit-Meldungen" auf **🔁 Echtzeit jetzt neu verbinden** klicken —
RoboHub trennt die Verbindung und baut sie neu auf (Roborock macht das seit 0.52.2 auch selbst).

## Kachel und IPSView

**Kachel-Visualisierung:** Jede Roboter-Instanz ist selbst eine Kachel — Zustand mit
Symbol, Akku, Knöpfe für Start/Pause/Station/Orten, Räume zum Antippen („Vorrat, Küche
reinigen"), Modus und Saugstufe sowie die Verbrauchsteile, die fällig sind, zuerst. Die
Bedienung nutzt die Anmeldung der Visualisierung. Über den Doppelpfeil kommen wie
gewohnt alle Variablen.

**Kleine Kachel (seit 0.58.0):** Ist die Kachel klein, zeigt sie nur Symbol, Zustand und Akku, auf Wunsch
mit den Knöpfen Start/Pause, Station und Orten — passend für eine Übersichtsseite. Für die vollständige
Ansicht eine größere Kachel nehmen, z. B. auf einer eigenen Seite; maximiert (die zwei Pfeile oben rechts) zeigt
Symcon stattdessen die Liste der Variablen der Instanz. Unter „Kachel und IPSView“ lässt sich die Ansicht auch
fest auf „immer vollständig“ oder „immer kurz“ stellen, und jeder Abschnitt der vollständigen Ansicht (Karte,
Räume, Station, Programme, Zeitpläne, Einstellungen, Überblick, Verbrauchsteile, Details) einzeln ausblenden.
Fehler und Hinweise erscheinen immer.

**Abschnitt „Station“ (seit 0.68.0, Umfrage im Forum):** alles zur Station an einer Stelle — was sie gerade tut (Absaugen,
Mopp waschen, Trocknen, beim Trocknen mit Restzeit), Frischwasser, Schmutzwasser, Staubbeutel und Reinigungsmittel mit
grün/rot, der Fehler der Station samt Knopf „Stationsfehler beheben“ (Roborock, wie „Erledigt“ in der App — manche
Stationsfehler bleiben stehen, bis man sie quittiert), die Einstellungen der Station (z. B. Absaugen und Trocknen bei
Valetudo), ihre Verbrauchsteile (Waschwanne, Reinigungsbürste) und die Station-Knöpfe. Es erscheint nur, was der Roboter
meldet; ohne Station gibt es den Abschnitt nicht.

**IPSView und Browser:** IPSView kann Symcon-Kacheln nicht darstellen. Deshalb liefert
jeder Roboter dieselbe Ansicht zusätzlich als eigenständige Seite:
`http://<Symcon-IP>:3777/hook/robohub<InstanzID>` — in IPSView als WebView-Element
einbinden; die Seite aktualisiert sich alle 15 Sekunden.

Diese Seite ist ohne Symcon-Anmeldung erreichbar und deshalb standardmäßig **nur
Anzeige**. Bedienen lässt sie sich erst, wenn du es im Formular („📱 Kachel und
IPSView") erlaubst — und dann nur mit dem geheimen Schlüssel in der Adresse
(`…?key=…`, im Formular angezeigt, jederzeit neu erzeugbar). Alternativ bindest du in
IPSView die Variablen „Befehl" und „Raum reinigen" direkt; dann gilt die
IPSView-Anmeldung.

## Skripte

```php
ROBO_Starten($id);              // alle liefern einen Klartext zurück
ROBO_Anhalten($id);
ROBO_Stoppen($id);
ROBO_ZurStation($id);
ROBO_Orten($id);
ROBO_Absaugen($id);             // Station: nur, wenn der Roboter es kann (bisher Valetudo)
ROBO_MoppWaschen($id);
ROBO_MoppTrocknen($id);
ROBO_StationsaufgabeBeenden($id); // laufendes Waschen bzw. Trocknen beenden
ROBO_FirmwareAktualisieren($id);    // neueste OpenNeato-Version aufspielen (nur Neato, nur in der Station)
ROBO_StationsfehlerBeheben($id);    // Stationsfehler quittieren wie „Erledigt“ in der App (Roborock)
ROBO_MeldungTesten($id);        // Probemeldung an die eingetragenen Meldeziele
ROBO_RaeumeReinigen($id, "3,5"); // Raum-IDs zeigt das Formular
ROBO_RaeumeReinigenMit($id, "3", 0, 0, 1); // Modus, Saugstufe, Durchgänge nur für diesen Start, -1 = wie eingestellt
ROBO_BereichReinigen($id, 1.2, 0.8, 2.5, 2.0, 1); // Rechteck: zwei Ecken in Metern wie „Position X/Y“, Durchgänge (−1 = einmal); bisher Roborock
ROBO_LiveKarteLaden($id);
ROBO_VerbrauchsteilZuruecksetzen($id, "Filter"); // nach Wechsel/Reinigung, Ident der %-Variable
ROBO_Aktualisieren($id);
IPS_RequestAction($id, 'Befehl', 1); // 1 Start, 2 Pause, 3 Stopp, 4 Station, 5 Orten, 6 Absaugen, 7 Mopp waschen, 8 Mopp trocknen, 9 Stationsaufgabe beenden
```

Ein Befehl heißt zunächst nur „gesendet" — ob der Roboter ihn ausführt, zeigt die
Variable „Zustand" wenige Sekunden später.

### Fehlermeldungen

Im Roboter unter „🔔 Fehlermeldungen" trägst du eine oder mehrere Kachel-Visualisierungen, WebFronts oder
E-Mail-Instanzen (SMTP) ein und wählst einen Ton. Meldet der Roboter einen neuen Fehler, schickt RoboHub eine Meldung
mit Roboternamen und Fehlertext dorthin — einmal je Fehler, nicht bei jeder Aktualisierung. Erst wenn der Fehler
behoben war und wieder auftritt (oder ein anderer kommt), gibt es eine neue Meldung. „🔔 Testmeldung senden“ prüft
die Zustellung.

### Für andere Module: `ROBO_GetActivity($id)`

Rein lesender Vertrag `robot_activity` 1.0 (z. B. für FrigateHub: kein Fehlalarm, wenn der Mäher
durchs Bild fährt). Liest nur Symcon-Variablen, nie die Hersteller-Cloud. Roboter findet man über
`IPS_GetInstanceListByModuleID('{631DA85B-5985-4C25-B222-E47FDD49E302}')`.

```json
{"contractVersion":"1.0","class":"mower","name":"LiDAX","state":1,"stateVariableID":12345,
 "moving":true,"outsideStation":true,"since":1794300000,"updatedAt":1794300120,
 "validUntil":1794300420,"realtime":true,"pollIntervalS":120}
```

`state` ist herstellerneutral: -1 unbekannt, 0 bereit (außerhalb der Station), 1 arbeitet, 2 pausiert,
3 fährt zur Station, 4 lädt, 5 geladen, 6 Stationsarbeit, 7 Fehler, 8 Schlaf, 9 Kartierung,
10 Firmware-Update, 11 Wetterpause. `validUntil` < jetzt heißt: Stand veraltet. Ein nicht erreichbarer Roboter
(z. B. ausgeschaltet oder eingewintert) meldet -1 und `validUntil` 0.

## Sicherheit und Datenschutz

Das Passwort wird nur für die Erstanmeldung verwendet und danach verworfen; gespeichert
bleibt der Zugangsschlüssel. **Ausnahme Ecovacs:** Ecovacs kennt keinen Erneuerungsschlüssel, der
Zugang läuft nach 7 Tagen ab und lässt sich nur mit dem Passwort erneuern. RoboHub behält deshalb
einen md5-Hash des Passworts (nicht das Passwort selbst) im Konto, um sich selbst neu anzumelden;
„Abmelden" löscht ihn. **iRobot** arbeitet lokal: Das Gerätepasswort des Roboters bleibt im Konto, und
weil jeder Roboter ein selbst ausgestelltes Zertifikat hat, merkt sich RoboHub beim Koppeln dessen
Fingerabdruck und lehnt danach jede Verbindung mit einem anderen Zertifikat ab. **Husqvarna:**
Application Key und Secret bleiben im Konto, weil die offizielle Schnittstelle den Zugang (24 h) nur
damit erneuert; du kannst sie im Entwicklerportal jederzeit widerrufen. Er steht nicht im Formular und nicht im Protokoll — Symcon
verschlüsselt gespeicherte Werte aber grundsätzlich nicht, er liegt also im Klartext in
der Symcon-Datenbank, wie bei jedem Cloud-Modul.

RoboHub spricht mit der Hersteller-Cloud über dieselbe Schnittstelle wie die App. Sie ist
nicht offiziell dokumentiert und kann sich ändern.

## Grenzen

- Live geprüft mit Dreame Aqua10 Ultra Roller Complete und MOVA LiDAX Ultra 1000. Andere
  Dreame-/MOVA-Modelle derselben Apps sollten funktionieren, sind aber ungeprüft —
  Rückmeldungen sind willkommen. Seit 0.53.0 gibt es die **Reinigungsroute** (Standard, Intensiv, Tief, Schnell)
  als Variable, wenn der Roboter sie meldet; beim Saugen bietet Dreame nur Standard und Schnell an.
- **Roborock** (seit 0.13.0): nach dem Protokoll von python-roborock gebaut und gegen dessen
  Testdaten geprüft; im Forum an einem Saros 20 bestätigt (November 2026). Unterstützt sind Geräte mit dem
  Protokoll „1.0" (S-, Q-, Qrevo-, Saros-Reihen). Seit 0.54.0 auch die **Q7-Reihe** (Protokoll „B01“): Zustand, Akku,
  Fehler, Saugstufe, Wassermenge, Reinigungsmodus, Verbrauchsteile, Lautstärke und die Grundbefehle, seit 0.55.0 auch
  Räume, Karte und Raumreinigung, seit 0.56.0 Bereiche, seit 0.57.0 die Live-Karte direkt vom Roboter — an keinem echten Q7 geprüft (Tester willkommen). Die Q10-Reihe meldet RoboHub als „noch nicht unterstützt". Kartenbild mit Räumen, Station und während der Reinigung mit Weg und Roboter
  seit 0.39.0, im Forum an einem Saros 20 und einem S5 bestätigt (November 2026). Reinigungsmodus (Saugen, Wischen, Saugen und Wischen) seit 0.40.0
  als Variable und beim Raumstart; „Saugen, dann Wischen“ als eigene Einstellung noch nicht — dafür in der App ein Programm anlegen
  (siehe unten). Echtzeit-Meldungen über eine dauerhafte Verbindung je Konto seit 0.50.0, im Forum an einem Saros 20 bestätigt
  (November 2026); Roborock verstummt etwa 3 Stunden nach dem Verbinden, RoboHub verbindet deshalb seit 0.59.0 vorbeugend neu
  (seit 0.59.1 nach 2 h 30 min). **Programme** (in der App „Routinen“) seit 0.51.0: RoboHub holt sie beim Laden der Räume, Start über die
  Variable „Programm starten“, die Kachel (Abschnitt „Programme“) oder `ROBO_ProgrammStarten($id, $programmID)`; was ein Programm
  tut, legt die App fest. Noch ohne Zeitpläne.
- **Roborock in Mi Home** (seit 0.38.0): Xiaomi-Konto (QR-Code oder Passwort), Steuerung lokal per miIO
  mit denselben Befehlen wie bei Roborock, im Forum an einem Qrevo bestätigt (November 2026). Kartenbild seit 0.39.0
  über die Xiaomi-Cloud (Kartenname vom Roboter, Datei aus der Cloud). Xiaomis eigene Sauger mit dem
  MIoT-Protokoll meldet RoboHub als „noch nicht unterstützt"; ältere Modelle ohne Raumaufteilung haben keine Räume.
- **Worx, Kress, LandXcape, Ferrex** (seit 0.14.0): nach ioBroker.worx gebaut. Anmeldung, Zustand,
  Einstellungen und Wochenplan im Forum an einem Worx m500 bestätigt (Oktober 2026), Befehle noch offen.
  Zustand kommt aus dem letzten Status, den der Mäher an die Cloud meldet; Befehle gehen über MQTT
  (WebSocket). Dazu Akkutemperatur, -spannung, Ladezyklen, WLAN-Signal, Strecke, Messerlaufzeit und
  Firmware. Noch ohne Zonen, Wochenplan ändern, Echtzeit-Meldungen und Messer-Rücksetzen; „Orten" gibt
  es bei diesen Mähern nicht.
- **Ecovacs** (seit 0.15.0): Deebot-Sauger und GOAT-Mäher mit JSON-Protokoll. Im Forum an einem GOAT O600 RTK
  bestätigt (Akku, Verbrauchsteile, Gesamtwerte, Lautstärke; November 2026), den Zustand liest RoboHub dort seit
  0.59.2. Ältere Modelle mit
  XML-Protokoll meldet RoboHub als „noch nicht unterstützt". Raumnamen nur bei Modellen mit
  unkomprimierter Raumliste; noch ohne Kartenbild, Echtzeit und Zeitpläne. WINBOT-Fensterputzroboter
  zeigt RoboHub seit 0.52.3 an, legt sie aber nicht an: Die App steuert sie nur per Bluetooth.
- **iRobot** (seit 0.16.0): lokal nach roombapy gebaut; Abruf und Befehle an zwei Roomba 980 im Forum
  bestätigt (Oktober 2026). Seit 0.19.0 Reinigungseinstellungen wie in der iRobot-App (Saugleistung,
  Durchgänge, Kanten-Reinigung, Verhalten bei vollem Behälter) und eine Positionskarte mit dem Weg der
  laufenden Reinigung — beides abschaltbar. Modelle, die ihr Passwort nur über die iRobot-Cloud
  herausgeben, gehen (noch) nicht. Ein Roboter erlaubt nur eine lokale Verbindung gleichzeitig — läuft
  daneben z. B. Home Assistant lokal, stören sich beide. Ältere Firmware (z. B. Roomba 980 mit 2.x), die
  OpenSSL 3 ablehnt, spricht RoboHub seit 0.18.6 über einen eigenen TLS-1.2-Weg an. Ohne Räume (Namen nur in der Cloud),
  Verschleißteile, Grundriss und Echtzeit.
- **Husqvarna Automower** (seit 0.17.0): offizielle Automower Connect API nach aioautomower, an keinem
  echten Mäher geprüft (Token-Adresse live bestätigt). Daten höchstens 5 Minuten alt (Limit 10.000
  Abfragen/Monat), „Start" mäht 3 Stunden bzw. setzt nach einer Pause den Zeitplan fort. Noch ohne
  Echtzeit (WebSocket), Zeitpläne, Schnitthöhe, Messer-Rücksetzen.
- **GARDENA smart system** (seit 0.18.0): Mähroboter über die offizielle Schnittstelle nach py-smart-gardena,
  an keinem echten Mäher geprüft. Daten höchstens 15 Minuten alt (enges Abfragelimit). „Pause" gibt es
  bei GARDENA nicht. Ventile, Sensoren und Steckdosen bindet RoboHub nicht ein.
- **Segway Navimow** (seit 0.22.0): nach home-assistant-navimow und ioBroker.navimow gebaut, an keinem echten
  Mäher geprüft. **Offen gesagt:** Segway vergibt für Smart-Home-Systeme keine eigenen Zugänge, sondern
  veröffentlicht eine Smart-Home-Kennung mit dem Namen „homeassistant". RoboHub nutzt sie wie ioBroker; auf der
  Segway-Anmeldeseite steht deshalb „Home Assistant". Dein Passwort gibst du nur bei Segway ein, RoboHub
  speichert nur den Zugangsschlüssel. Zustand, Akku, Start/Fortsetzen, Pause, Stopp, Zur Station; ohne Echtzeit,
  Position, Zonen, Orten und Einstellungen (bietet die Schnittstelle nicht bzw. nur per MQTT).
- **Eufy-Mäher E15** (seit 0.34.0): lokal im Heimnetz über Tuya 3.5, an keinem echten Gerät geprüft. Zustand, Akku, Schnitthöhe, Lautstärke; Start/Fortsetzen, Pause, Zur Station. Karte, Zonen, Stopp an Ort und Stelle und Orten gehen lokal nicht. Nur eine lokale Verbindung gleichzeitig. E18/C15 nicht geprüft.
- **Eufy** (seit 0.32.0): nach dem Protokollwissen aus eufy-clean; an keinem echten Roboter geprüft (Anmeldeserver live
  bestätigt). Nur Roboter mit Eufys neuer Cloud-Anbindung (u. a. X8/X9/X10, L60, C10/C20, G50, Omni S1 Pro); ältere Modelle mit
  reinem Tuya-Protokoll (z. B. 11S, 30C, G30) noch nicht. Zustand inkl. Mopp waschen/trocknen und Staub absaugen, Akku, Fehler,
  Statistik, Verschleiß, Saugstufe; Start/Fortsetzen, Pause, Stopp, Zur Station, Orten. Eufy kennt keinen belegten
  Erneuerungsweg ohne Passwort — lehnt Eufy den Zugang ab, meldest du dich neu an. Räume, Karte und Station-Befehle noch nicht.
- **Kärcher** (seit 0.31.0): nach python-karcher und karcher-rcv5-ha (MIT); an keinem echten Roboter geprüft (Anmeldung,
  Signatur und MQTT-Verbindung live bestätigt). Zustand, Akku, Fehler, Fläche, Dauer, Verschleiß, Saugstufe, Wassermenge,
  Reinigungsmodus; Start, Pause, Stopp, Zur Station, Orten. Kärcher kennt keinen offiziellen Erneuerungsschlüssel: RoboHub
  versucht die Erneuerung über den Weg der App; klappt das nicht, musst du dich neu anmelden (das Passwort speichert RoboHub
  bewusst nicht). Räume, Karte und Echtzeit noch nicht.
- **Miele Scout** (seit 0.30.0): offizielle Miele-Schnittstelle nach ioBroker.mielecloudservice und astrandb/miele (MIT);
  an keinem echten Roboter geprüft (Anmeldeserver live bestätigt). Zustand (mit Mieles eigenem deutschen Text), Fehler F1–F8,
  Akku, Programm Auto/Turbo/Leise; Start, Pause, Stopp. „Zur Station" und „Orten" bietet die Miele-Schnittstelle nicht; Räume
  und Echtzeit noch nicht. (Das Symcon-Modul „Miele@Home" von demel42 kennt laut README keine Saugroboter.)
- **Vorwerk Kobold VR200/VR300** (seit 0.29.0): nach pybotvac und der Homey-App (beide MIT, dort an einem VR300 live
  geprüft); an keinem echten Gerät mit RoboHub geprüft (beide Vorwerk-Server live erreichbar). Anmeldung per E-Mail-Code;
  Zustand und Befehle laufen danach mit dem eigenen Schlüssel jedes Roboters weiter, auch wenn der Kontoschlüssel abläuft.
  Start/Fortsetzen, Pause, Stopp, Zur Station, Orten, VR300: gespeicherte Bereiche. **Der Kobold VR7 geht (noch) nicht** — er
  nutzt eine andere Cloud, für die es keine belastbare offene Beschreibung gibt.
- **AL-KO Robolinho** (seit 0.28.0): offizielle AL-KO-Schnittstelle, nach alko-cli (MIT, am Robolinho 700 W gemessen) und der
  HA-Integration jonkristian/alko; an keinem echten Mäher geprüft (Anmeldeserver live bestätigt). Zustand mit Grund der
  Heimfahrt, Regen-/Frostpause, PIN-Sperre, Fehler, Akku, WLAN, Mähzeit, Messerlaufzeit, Zyklen, Messer-Restlebensdauer,
  Regenverzögerung (Anzeige), Wochenplan; Mähen, Anhalten, Zur Station. Noch ohne Einstellungen ändern, Randmähen, Mähdauer.
- **STIHL iMOW** (seit 0.27.0): neue Generation (iMOW 5/6/7, auch EVO) nach ha-imow-v2, ältere RMI-Serie nach
  stihl-imow-webapi; an keinem echten Mäher geprüft (beide STIHL-Anmeldungen live bis zur Passwortprüfung bestätigt).
  Neue Generation: Passwort nur zur Anmeldung, Zustand wie in der App, Fehler mit STIHLs Text, Akku, Statistik, Zonen,
  Mähen (Vorgabedauer des Mähers), Pause, Zur Station. **Ältere RMI-Serie:** STIHL vergibt dort einen Zugang für
  30 Tage ohne Erneuerung; RoboHub speichert das Passwort bewusst nicht, warnt drei Tage vorher und verlangt dann
  eine neue Anmeldung. RMI kann über die Cloud nur Mähen (2 h) und Zur Station. Ohne Echtzeit, Position, Mähplan.
- **Narwal** (seit 0.24.0): lokal über WebSocket (Port 9002) nach NarwalIntegration gebaut, an keinem echten Gerät
  geprüft. Geht mit Flow, Flow 2, Freo Z10 Ultra/Pro, Freo X10 Pro, Freo 20/20 Edge und JX; Freo X Ultra, X Plus, J1/J4
  und T10 haben keine lokale Schnittstelle, der Freo Z Ultra braucht eine Cloud-Geräte-ID (noch nicht unterstützt).
  Ein Roboter in der Station wird für die Abfrage nicht geweckt; schläft er, zeigt RoboHub „Ruht" mit aktuellem Akku.
  „Start" reinigt alle Räume der Karte mit Saugen und Wischen (App-Vorgabe) und geht nur aus der Station; aus der Pause
  setzt er fort. Ohne Kartenbild, Saug-/Wischeinstellungen, Stationsaufgaben und Verbrauchsteile.
- **Neato mit OpenNeato** (seit 0.70.0): Botvac D3 bis D7 mit der freien Software
  [OpenNeato](https://github.com/renjfk/OpenNeato) auf einer ESP32-Platine im Roboter, lokal über deren HTTP-Schnittstelle.
  Zustand, Akku, Fehler, Hinweise, WLAN-Signal, Start/Pause/Stopp/Station/Orten, Saugstufe (Eco/Standard/Intensiv), Fahrstil,
  Kanten-Reinigung, Verhalten bei vollem Behälter, Töne und Standby-Leuchten, Fläche und Dauer der letzten Reinigung. Die Karte zeigt die überfahrene Fläche, keinen Grundriss; Räume
  und Verschleißzähler liefert OpenNeato nicht. RoboHub sieht
  einmal täglich auf GitHub nach einer neueren OpenNeato-Version (abschaltbar im Konto) und spielt sie per Klick im Formular des
  Roboters auf. OpenNeato hat keinen Zugangsschutz: Jeder im Heimnetz kann den Roboter steuern,
  die Platine gehört nicht ins Internet. An einem Botvac D7 Connected (OpenNeato 0.15) sind Auslesen, Karte,
  Pause und Fortsetzen geprüft, die übrigen Befehle und das Ändern der Einstellungen noch nicht.
- **Valetudo** (seit 0.49.0): freie Firmware für Saugroboter (Dreame, Roborock, Viomi …), lokal über Valetudos
  HTTP-Schnittstelle. Zustand, Akku, Station, Fehler, Saugstufe/Wassermenge/Modus, Verbrauchsteile (Prozent aus der
  Lebensdauer, die Valetudo meldet), Statistik, Räume mit Wahl, Orten, Karte mit Live-Weg und Roboter. Seit 0.52.0
  Stationsaufgaben (Absaugen, Mopp waschen, Mopp trocknen, beenden) und Stations-Einstellungen (Absaug-Häufigkeit und
  -Dauer, Mopp automatisch trocknen, Trockendauer, Waschtemperatur). Was ein Gerät kann, fragt RoboHub bei Valetudo ab
  und bietet nur das an. Live bestätigt mit Roborock S5 und Dreame L10S Ultra (Valetudo 206.10.0, Forum 21.11.2026):
  Verbrauchsteile, Karte, Start/Pause/Station/Orten; die Stationsaufgaben noch nicht. Noch ohne Echtzeit, Zonen, Nicht stören.
- **Bosch Indego** (seit 0.23.0): nach pyIndego und der Home-Assistant-Integration gebaut, an keinem echten Mäher
  geprüft (die Bosch-Anmeldeseite nimmt die Rücksprungadresse an, live bestätigt). Zustand, Fehler, gemähter Anteil,
  Mähstunden, Akku (beim Mähen und Laden frisch, in Ruhe der letzte Wert — die Abfrage würde den Mäher wecken), Mähen,
  Pause, Zur Station. Ohne Kartenbild, Kalender, SmartMowing und Meldungsliste; „Stopp" und „Orten" gibt es nicht.
- Zeitpläne lassen sich ein- und ausschalten, aber nicht neu anlegen oder in der Uhrzeit ändern.
- Die im Roboter gespeicherten Raum-Einstellungen werden nur angezeigt; abweichende Werte je
  Start gibt es über „Raum reinigen mit Wahl".
- Mäher: der gefahrene Mähweg auf der Live-Karte ist noch nicht bestätigt, die Position schon.
- Andere Regionen als „Europa" sind ungeprüft.

## Danksagung

Die Cloud-Schnittstelle von Dreame/MOVA ist aus drei quelloffenen Projekten (MIT-Lizenz) nachvollzogen:
[TA2k/ioBroker.dreame](https://github.com/TA2k/ioBroker.dreame),
[Tasshack/dreame-vacuum](https://github.com/Tasshack/dreame-vacuum) und
[EvotecIT/homeassistant-dreamelawnmower](https://github.com/EvotecIT/homeassistant-dreamelawnmower).
Der Roborock-Treiber folgt [Python-roborock/python-roborock](https://github.com/Python-roborock/python-roborock)
(Apache-2.0); dessen Antwortbeispiele liegen unverändert im Prüfstand (`.tools/roborock/`). Das Kartenformat folgt
[PiotrMachowski/Python-package-vacuum-map-parser-roborock](https://github.com/PiotrMachowski/Python-package-vacuum-map-parser-roborock)
(Apache-2.0), der Kartenabruf über Mi Home [PiotrMachowski/Home-Assistant-custom-components-Xiaomi-Cloud-Map-Extractor](https://github.com/PiotrMachowski/Home-Assistant-custom-components-Xiaomi-Cloud-Map-Extractor) (MIT).
Der Mi-Home-Weg folgt [PiotrMachowski/Xiaomi-cloud-tokens-extractor](https://github.com/PiotrMachowski/Xiaomi-cloud-tokens-extractor) (MIT, Anmeldung und
verschlüsselte Cloud-Anfragen), [Squachen/micloud](https://github.com/Squachen/micloud) (MIT),
[al-one/hass-xiaomi-miot](https://github.com/al-one/hass-xiaomi-miot) (Apache-2.0, Fehlercodes, Erneuern) und
[aholstenson/miio](https://github.com/aholstenson/miio) (MIT, lokales miIO-Protokoll).
Der Worx-/Kress-/LandXcape-/Ferrex-Treiber folgt
[iobroker-community-adapters/ioBroker.worx](https://github.com/iobroker-community-adapters/ioBroker.worx) (MIT);
die Anmeldung am Befehlsserver ist mit [MTrab/pyworxcloud](https://github.com/MTrab/pyworxcloud) abgeglichen
(GPL-3.0, nur als Protokollbeschreibung genutzt, kein Code übernommen).
Der Ecovacs-Treiber ist nach der Protokollbeschreibung von
[DeebotUniverse/client.py](https://github.com/DeebotUniverse/client.py) neu geschrieben (GPL-3.0, kein Code
übernommen; die Liste der Geräteklassen ist daraus abgeleitet).
Der iRobot-Treiber folgt [pschmitt/roombapy](https://github.com/pschmitt/roombapy) (MIT), der
Husqvarna-Treiber [Thomas55555/aioautomower](https://github.com/Thomas55555/aioautomower) (MIT), der
GARDENA-Treiber [py-smart-gardena](https://github.com/py-smart-gardena/py-smart-gardena) (MIT), der
Navimow-Treiber [niddu85/home-assistant-navimow](https://github.com/niddu85/home-assistant-navimow) und
[ioBroker.navimow](https://github.com/TA2k/ioBroker.navimow) (beide MIT), der STIHL-Treiber
[simontims/ha-imow-v2](https://github.com/simontims/ha-imow-v2), [ChrisHaPunkt/stihl-imow-webapi](https://github.com/ChrisHaPunkt/stihl-imow-webapi)
und [TA2k/ioBroker.imow](https://github.com/TA2k/ioBroker.imow) (alle MIT), der AL-KO-Treiber
[trx222/alko-cli](https://github.com/trx222/alko-cli), [jonkristian/alko](https://github.com/jonkristian/alko) und
[chave/homebridge-alko-mower](https://github.com/chave/homebridge-alko-mower) (alle MIT), der Vorwerk-Treiber
[stianaske/pybotvac](https://github.com/stianaske/pybotvac) und [SornyKonst/Homey-App-Vorwerk-Kobold](https://github.com/SornyKonst/Homey-App-Vorwerk-Kobold)
(beide MIT) sowie [bndtblds/homeassistant-vorwerk](https://github.com/bndtblds/homeassistant-vorwerk) (Apache-2.0, Bedeutung der
Fehlercodes), der Miele-Treiber [Grizzelbee/ioBroker.mielecloudservice](https://github.com/Grizzelbee/ioBroker.mielecloudservice),
[astrandb/miele](https://github.com/astrandb/miele) und [nordicopen/pymiele](https://github.com/nordicopen/pymiele) (alle MIT),
der Kärcher-Treiber [lafriks/python-karcher](https://github.com/lafriks/python-karcher) und
[vosadci/karcher-rcv5-ha](https://github.com/vosadci/karcher-rcv5-ha) (beide MIT), [Thomvanoorschot/ha-eufy-e15](https://github.com/Thomvanoorschot/ha-eufy-e15) und [jasonacox/tinytuya](https://github.com/jasonacox/tinytuya) (beide MIT) für den E15-Mäher, das Protokollwissen des Eufy-Treibers
[jeppesens/eufy-clean](https://github.com/jeppesens/eufy-clean) und [martijnpoppen/eufy-clean](https://github.com/martijnpoppen/eufy-clean),
der Indego-Treiber
[sander1988/pyIndego](https://github.com/sander1988/pyIndego) (MIT) und [sander1988/Indego](https://github.com/sander1988/Indego)
(Apache-2.0), der Narwal-Treiber [sjmotew/NarwalIntegration](https://github.com/sjmotew/NarwalIntegration) (MIT), der Valetudo-Treiber
[Hypfer/Valetudo](https://github.com/Hypfer/Valetudo) (Apache-2.0, REST-Schnittstelle und Kartenformat), der OpenNeato-Treiber [renjfk/OpenNeato](https://github.com/renjfk/OpenNeato) (MIT);
die Anleitung mit der Entwicklerkonsole stammt aus
[ioBroker.boschindego](https://github.com/iobroker-community-adapters/ioBroker.boschindego) (MIT).

## Rückmeldungen

Fragen, Erfahrungen mit weiteren Modellen und Wünsche gern in den
[RoboHub-Thread im Symcon-Forum](https://community.symcon.de/t/beta-modul-robohub-dreame-saugroboter-und-mova-maehroboter-in-ip-symcon-mit-karte-live-weg-zeitplaenen-und-raumreinigung/144636),
Fehler auch als [GitHub-Issue](https://github.com/DG65/RoboHub/issues).

## Lizenz

PolyForm Noncommercial 1.0.0 — private und nicht-kommerzielle Nutzung ist frei, gewerbliche
Nutzung erfordert eine gesonderte Lizenz vom Rechteinhaber (DG65). Vollständiger Text:
[LICENSE](LICENSE). Spenden sind willkommen:
[paypal.me/DietmarGureth](https://paypal.me/DietmarGureth).
