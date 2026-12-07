# Eureka E20 Evo Plus – Betrieb

## Unterstütztes Modell

RoboHub unterstützt den **Eureka E20 Evo Plus** mit der Produktzuordnung
`750Y0015` und einem europäischen Eureka-Robot-Konto. Geräte mit
abweichender Modell- oder Produktkennung können in der Geräteliste erscheinen.
Ihre Steuerung bleibt gesperrt.

Die Integration arbeitet cloudbasiert. Sie erfordert weder Rooting noch einen
zusätzlichen Hintergrunddienst. IP-Symcon ruft den Status ab und sendet Befehle
über die Eureka-Cloud. Optional liefert MQTT passive Echtzeitmeldungen.

## Installation und Aktualisierung

1. RoboHub in der Modulverwaltung von IP-Symcon 9.0 oder neuer hinzufügen.
2. **RoboHub Konto** anlegen. **Eureka E20 Evo Plus** und als Region **Europa**
   wählen. E-Mail-Adresse und Passwort des Eureka-Robot-Kontos eingeben,
   **Übernehmen** und **Jetzt anmelden** wählen.
3. Das Gerät im **RoboHub Konfigurator** auswählen und mit **Erstellen**
   hinzufügen. Anschließend den Status in der Geräteinstanz prüfen.
4. Bei Bedarf [MQTT](#mqtt-credential-store) einrichten. Für die
   [Raumreinigung](#raumreinigung) im Geräteformular die Gesamtkarte aktivieren
   und die gewünschten Räume anhand der nummerierten Vorschau bestätigen.

Bei Updates die bestehenden Konto-, Konfigurator- und Geräteinstanzen
weiterverwenden. So bleiben die Objekt-IDs vorhandener Instanzen und
Variablen erhalten. Die Zuordnung nach **Jetzt aktualisieren** prüfen.
Variablen für einen entfallenen oder nicht mehr bestätigten Raum können
aus der verfügbaren Raumliste entfernt werden. Bei erneuter Bestätigung
können dafür neue Variablen entstehen.

## Kontoanmeldung

E-Mail-Adresse und Passwort des europäischen „Eureka Robot“-Kontos eingeben,
„Übernehmen“ und „Jetzt anmelden“ wählen. Das Passwort wird nach erfolgreicher
Anmeldung aus der Property gelöscht. Das Konto speichert Zugangs- und
Rotationstoken im normalen Symcon-Instanzspeicher. Kurz vor Ablauf wird das
Zugangstoken mit dem Rotationstoken erneuert.

Eine normale Tokenrotation beendet eine bestehende MQTT-Verbindung nicht, denn
deren mTLS-Identität ist davon unabhängig. Ein Kontowechsel oder Abmelden
widerruft dagegen zuerst die lokale MQTT-Identität. Scheitert deren Löschung,
bleibt MQTT lokal gesperrt (fail closed).

## MQTT-Credential-Store

Passive Echtzeitdaten verwenden eine eigene mTLS-Clientidentität. Private Key
und Zertifikat werden in einem verschlüsselten externen Credential-Store
verwaltet. Für den Verbindungsaufbau benötigt der IP-Symcon Client Socket
das Clientzertifikat und den privaten Schlüssel in seiner Konfiguration.
Auch Symcon-Konfigurationen und Sicherungen sind daher vertraulich zu behandeln.

Für die optionale MQTT-Einrichtung benötigt der Symcon-Dienst OpenSSL und
Sodium sowie zwei Umgebungsvariablen:

- `ROBOHUB_EUREKA_SECRET_DIR`: vorhandener absoluter Pfad zu einem echten,
  nicht verlinkten Verzeichnis; Modus `0700`, Eigentümer ist der Symcon-Dienst.
- `ROBOHUB_EUREKA_MASTER_KEY`: Base64-kodierter zufälliger 32-Byte-Schlüssel.

Die Store-Datei hat Modus `0600`, wird atomar ersetzt und mit
XChaCha20-Poly1305 verschlüsselt. Ihr Schlüssel ist per HKDF an das jeweilige
Konto gebunden. Den Master Key getrennt sichern; bei Verlust sind die Daten
nicht wiederherstellbar. Store-Verzeichnis oder Schlüssel nicht in ein
öffentliches Repository, Debug-Protokoll oder Symcon-Skript schreiben.

Provisionierung, Brokerfreigabe und expliziter Widerruf laufen aus einem
Skript in einer angemeldeten Symcon-Administratorsitzung. Provisionierung
und Brokerfreigabe fordern eine ausdrückliche Bestätigung.

```php
echo ROBOHUB_EurekaMqttProvisionieren(
    $kontoId,
    true,
    'EUREKA MQTT CREDENTIALS REGULAER PROVISIONIEREN'
);
```

Der zweistellige Kontoländercode (zum Beispiel `DE`) wird vorher in der
Kontoinstanz gesetzt. Der Abruf erzeugt eine RoboHub-eigene Installations- und
Client-ID; er übernimmt keine Telefon- oder persönliche Gerätekennung.

Status und Widerruf:

```php
echo ROBOHUB_EurekaMqttProvisioningStatus($kontoId);
echo ROBOHUB_EurekaMqttWiderrufen($kontoId);
```

## Brokerfreigabe

Die vom Credential-Endpunkt gelieferte Clientidentität ist kein Vertrauensanker
für den Server. Nach der Provisionierung bleibt der Socket geschlossen. Ein
Administrator muss die Server-CA unabhängig beschaffen und deren SHA-256-
Fingerabdruck außerhalb dieses Abrufs prüfen. Erst dann erfolgt die zweite
Freigabe:

```php
echo ROBOHUB_EurekaMqttBrokerFreigeben(
    $kontoId,
    $serverCaPem,
    $gepruefterSha256Fingerabdruck,
    'EUREKA MQTT BROKER EXPLIZIT FREIGEBEN'
);
```

Der Client Socket prüft danach Zertifikatskette **und** Hostnamen.
Das Clientzertifikat dient der Authentisierung gegenüber dem freigegebenen
Broker. Der private Schlüssel wird lokal für den kryptografischen Nachweis
der Clientidentität verwendet und nicht an den Broker übertragen.
Für HTTPS-Anfragen wird die normale TLS-Prüfung verwendet.
Ein ungültiges, abgelaufenes oder anders gebundenes Profil bleibt geschlossen.
Der asynchrone Socket-Auftrag enthält kein Schlüsselmaterial. Ein erfolgreich
geschlossener Eureka-Socket entfernt Clientzertifikat und Schlüssel aus seiner
aktuellen Konfiguration. Ältere Symcon-Sicherungen bleiben vertraulich.

## Bedienung

Unterstützt sind Start, Pause, Fortsetzen und Rückkehr zur Station. Ein Start
aus dem bestätigten Schlafzustand ist möglich. Diese Befehle benötigen einen
frisch abgerufenen Cloud-Zustand und eine leere Fehlerliste. Fehlt im
Gerätestatus die Erreichbarkeitsangabe, muss eine für den Befehl frisch
abgerufene Geräteliste das gebundene Gerät als online bestätigen. Ein neuer
Auftrag oder das Fortsetzen aus der Schlafpause erfordert mehr als 15 Prozent
Akkuladung.

Reinigungsmodus, Saugstufe und Wassermenge gelten für den nächsten Start.
Ein bis drei Durchgänge gelten für die Raumreinigung. Die Voreinstellung ist
ein Durchgang. Native Variablen und Kachel verwenden dieselben Auswahlen.
Cloud- und MQTT-Aktualisierungen erhalten die lokalen Werte.

Die Einstellung „Teppichverstärkung (zuletzt gesendet)“ startet mit
„Bitte auswählen“. „Ein“ oder „Aus“ sendet die Einstellung unmittelbar.
Nach Cloudannahme erscheint der gesendete Wert. Der tatsächliche Zustand
der Teppichverstärkung lässt sich derzeit nicht zuverlässig auslesen.

Steuerungs-POSTs werden mit einer frischen HTTP/1.1-Verbindung gesendet. Bei
Timeout, Verbindungsabbruch, HTTP-Fehler oder einer unklaren Antwort wird der
Befehl nicht wiederholt. „Von der Cloud angenommen“ ist keine Bestätigung der
physischen Ausführung.

## Raumreinigung

### Gesamtkarte mit Betreiberbestätigung

Im Geräteformular **Eureka-Raumsteuerung über die Gesamtkarte** einschalten
und übernehmen. Diese Betriebsart verwendet die reguläre EU-Kontoanmeldung.
Sie benötigt keinen separaten Partitions-Token.

1. In der angemeldeten Symcon-Verwaltung **Eureka-Raumzuordnung** öffnen und
   **Karte und Raumlabels neu laden** wählen. Etage und nummerierte Karte
   mit der aktuellen Ansicht in der Eureka-App vergleichen.
2. Für jeden gewünschten Raum sein Label wählen, den Namen eingeben und
   **Raum zuordnen** wählen. RoboHub liest die Karte zur Bestätigung erneut.
   Historische Namen erscheinen bei offenen Bestätigungen in der Auswahl.
   Prüfe das Label in der aktuellen Vorschau. Wenn du das Namensfeld leer
   lässt und **Raum zuordnen** wählst, übernimmt RoboHub den Vorschlag.
3. Im Geräteformular und in der Kachel prüfen, welche Namen zur Auswahl
   stehen. Im klassischen WebFront die Raum-Schalter und gemeinsamen
   Reinigungsparameter prüfen. Die Zuordnung und das Umschalten einer
   Auswahl lösen keine Reinigung aus.

Die Namen liegen im RoboHub-Konto und gelten für die Geräteinstanz, die
aktive Etage und die geprüften Raumzellen. Der Abruf prüft `relatedFloor`
vor und nach `map/whole/get`. Die Kartenantwort muss dieselbe `houseId`
melden. Der E20 muss das überprüfte `info_map`-Format mit direkt kodierten
Raumlabels liefern. RoboHub vergleicht die Raumzellen in absoluten
Kartenkoordinaten mit einer festen Referenz. Jede zusammenhängende
Raumfläche muss auf beiden Karten genau ein Gegenstück haben, mit dem sie
die Mehrheit ihrer Zellen teilt. Isolierte Einzelzellen beeinflussen diesen
Vergleich auch dann nicht, wenn sie die äußerste Grenze eines Raums bilden.
Direkte Wechsel zwischen zusammenhängenden Flächen unterschiedlicher
Raum-IDs unterbrechen die Bindung.

RoboHub prüft die aktuelle Karte vor dem Versand neu. Eine geänderte
Auswahlbindung stoppt den Auftrag. Die frisch geprüfte Karte aktualisiert
die Liste im Gerät unmittelbar. Betroffene Labels im Formular erneut
zuordnen und die gewünschte Auswahl neu treffen. Bei einem beobachteten Etagenwechsel
verfallen alle Bestätigungen der vorherigen Karte. Eine explizite `mapId`
wird in die Bindung aufgenommen, sofern die Antwort sie liefert. Die
beobachteten Antworten enthalten `houseId` ohne separate Kartenkennung
oder Revision. Eine Kartenwiederherstellung mit identischer Kennung und Geometrie lässt sich
mangels Kartenrevision nicht sicher erkennen. Wähle nach einer
Wiederherstellung **Alle Raumzuordnungen zurücksetzen**
und bestätige die aktuelle Karte erneut.

Bei einer älteren Freigabe ohne Rasterreferenz erzeugt RoboHub die Referenz,
sobald der gespeicherte Geometrie-Fingerprint mit dem gelesenen Raster
übereinstimmt. Eine bereits entzogene Freigabe erfordert eine Bestätigung
auf der aktuellen Karte. Ihr früherer Name steht auf derselben Etage als
Vorschlag zur Verfügung.

### Einzel- und Mehrraumauswahl

Im klassischen WebFront startet **Raum reinigen** einen einzelnen Raum.
Für mehrere Räume die Raum-Schalter setzen und **Ausgewählte Räume reinigen**
wählen. In der RoboHub-Kachel einen oder mehrere Räume auswählen und die
Reinigung starten. Ein Auftrag kann bis zu zehn Räume umfassen.
Die Kachel und das WebFront verwenden die gemeinsamen Einstellungen für
Reinigungsart, Saugstufe, Wassermenge und **Durchgänge**. Der Wert von 1 bis 3
gilt für jeden ausgewählten Raum.

### Skriptsteuerung

`$geraetId` bezeichnet die RoboHub-Geräteinstanz. Die IDs in der Beispielauswahl
sind Platzhalter für die aktuell bestätigten Raumlabels des eigenen Geräts.

```php
echo ROBO_Aktualisieren($geraetId);
echo ROBO_RaeumeLaden($geraetId);
echo ROBO_RaeumeReinigen($geraetId, '1,2');
echo ROBO_RaeumeReinigenMit($geraetId, '1,2', 2, 3, 2);
```

Der letzte Aufruf setzt Modus, Saugstufe und Durchgänge für diesen Auftrag.
`-1` übernimmt für den jeweiligen Parameter die Geräteeinstellung.
Die Wassermenge wird aus der Geräteinstanz übernommen. Prüfe feste Raum-IDs
in Automationen nach einer neuen Zuordnung.

### Historischer Partitionszugang

Für bestehende Installationen mit separat erteilter Partitionsberechtigung
bleibt der Lesepfad kompatibel. Er übernimmt die Raumliste und Namen aus der
aktiven Partition und kann für bestehende Raumautomationen relevant sein.
Voraussetzung ist ein vom Betreiber autorisiert bezogener Token, der privat
als `ROBOHUB_EUREKA_PARTITION_TOKEN` in der Umgebung des Symcon-Dienstes
bereitgestellt wird. Der Wert gilt für den Prozess. Die reguläre Kontositzung
und die Prüfung von Gerät und Raumidentität bleiben erforderlich.

Der Partitionsdienst hat einen eigenen Berechtigungs- und Tokenlebenszyklus.
RoboHub stellt diesen Token weder aus noch erneuert es ihn. Für neue
Einrichtungen ist die Gesamtkarte der reguläre Weg. Bei einer Umstellung von
der Partition zur Gesamtkarte die Räume in der neuen Vorschau bestätigen und
die in Skripten oder Automationen verwendeten Raum-IDs prüfen.

## Echtzeitstatus

MQTT ist ausschließlich passiv. Nach genau einem CONNECT werden die streng an
Konto, Gerät und Produktkennung gebundenen Statustopics abonniert. Übernommen
werden bestätigte Zustände, Akkustand, Reinigungsfläche und -dauer. Keepalive,
begrenzte Wiederaufnahme und Sitzungsgenerationen schützen vor hängen
gebliebenen oder verspäteten Verbindungen. Ein neuer CONNECT entsteht erst nach
einem bestätigten Schließen und erneuten Öffnen des exklusiven Client Sockets.
Die Anmeldung wartet auf die bestätigte Socket-Konfiguration und einen aktiven
Parent. Nach einem Fehler sind bis zu drei weitere Versuche vorgesehen. Ein
vollständiger SUBACK oder ein bewusst gestarteter neuer Lebenszyklus setzt das
Budget zurück.

Ein abgelehnter Nutzdatenrahmen eines gebundenen Geräts ändert keine
Gerätewerte. Die TCP-/MQTT-Sitzung verarbeitet danach weiterhin gültige
Statusmeldungen. Fehler bei der passiven Diagnose wirken sich auf den
Statuspfad nicht aus. Fehler der Geräte- oder Sitzungsbindung führen weiterhin
zum vorgesehenen Abbruch.

Ein gültiger, gebundener MQTT-Status gilt ab Empfang 120 Sekunden als
Erreichbarkeitsnachweis. Ein Cloud-Shadow ohne `connected` verlängert diese
Frist nicht. Die Geräteliste zählt ab ihrem eigenen Abrufzeitpunkt. Bei der
Cloud-Auswertung hat ein expliziter Offline-Befund Vorrang vor Online.
Danach zählt für die Anzeige der jüngste gültige Befund aus Cloud und MQTT.
Bei gleicher Zeit hat Offline Vorrang. Ein jüngerer gültiger MQTT-Status kann
einen älteren Offline-Befund ablösen. Ohne aktuellen Befund meldet die Kachel
„Erreichbarkeit unbekannt“. Die gemeinsame boolesche Variable „Erreichbar“
zeigt an, ob ein aktueller Online-Nachweis vorliegt. Für die Befehlsfreigabe
gelten die Cloud-Prüfungen im Abschnitt „Bedienung“.

Numerische MQTT-Fehlerdaten sind nicht freigegeben. Insbesondere wird `0A/A3`
nicht als Fehlerquelle interpretiert. Ein belegter Fehlerzustand ohne bekannte
Ursache erscheint als „Störung – Ursache unbekannt“.

## Fehleranzeige und Benachrichtigungen

Cloud-Fehler werden mit kurzen, sachlichen deutschen Texten angezeigt.
Unbekannte oder widersprüchliche Angaben führen nicht zu einer Entwarnung.
Nur eine ausdrückliche, aktuelle Cloud-Entwarnung hebt einen zuvor bestätigten
Fehler auf; ein fehlendes oder unbekanntes Fehlerfeld tut dies nicht.

Reine Herstellerwarnungen erscheinen als „Meldung“ und belegen den
Störungsversand nicht. Ein ausdrücklicher Fehlerzustand hat Vorrang.

Eureka verwendet den gemeinsamen RoboHub-Benachrichtigungspfad. In der
Roboterinstanz können Kachelvisualisierung, WebFront oder E-Mail/SMTP als Ziele
eingetragen werden. Ein neuer Fehler wird dort einmal gemeldet; es gibt keine
zweite Eureka-spezifische Push-Aktion und keine fest verdrahteten Objekt-IDs.
Wiederholte Statusmeldungen derselben laufenden Störung behalten deren Beginn.
Eine Präzisierung aktualisiert nur den Text. Erst nach einer bestätigten
Entwarnung erzeugt dieselbe erneut auftretende Störung einen neuen Zeitpunkt
und eine neue Benachrichtigung. Fehlende oder veraltete Daten entwarnen nicht.
Der aktive Meldezustand und die letzte Störung einschließlich des Zeitpunkts
liegen in persistenten Geräteattributen und werden beim Symcon-Neustart
weiterverwendet.

## Diagnose und Wartung

- Konto-, Geräte- und Echtzeitstatus zuerst im Konfigurationsformular prüfen.
- `EurekaMqttProvisioningStatus()` liefert nur `vorhanden`, `freigegeben`,
  Ablaufzeit und einen sanitisierten Storefehler – nie Schlüsselmaterial.
- Nach einer bewusst behobenen Socketstörung „Echtzeit jetzt neu verbinden“
  verwenden. Wiederholtes Betätigen umgeht keine Credential- oder CA-Sperre.
- Bei Kontowechsel, Store-Schaden oder Außerbetriebnahme zuerst
  `EurekaMqttWiderrufen()` ausführen und dessen Erfolg kontrollieren.
- Raumprobleme mit „Räume neu laden“ prüfen. Identitätsfehler nicht durch das
  Löschen von Fingerprints oder Lockern der Zuordnung umgehen.

Für zeitlich begrenzte MQTT-Diagnosen stehen zwei ausschließlich
administrative Aufrufe zur Verfügung:

```php
echo ROBOHUB_EurekaMqttDiagnoseAktivieren($kontoId, 900);
echo ROBOHUB_EurekaMqttDiagnoseAuslesen($kontoId);
```

Die Freigabe dauert 60 bis höchstens 86400 Sekunden und endet automatisch;
`0` beendet sie vorzeitig. Ein Skripttimer ohne administrative Sitzung wird
absichtlich abgewiesen. Die Diagnose beobachtet nur ohnehin empfangene
MQTT-PUBLISHs. Sie erzeugt weder Netzwerkanfragen noch Steuerungs-PUBLISHs.

Gespeichert werden höchstens 20 normale Struktur-Befunde sowie getrennt bis zu
acht Störungsereignisse mit je 40 Befunden. Vorlauf, aktive Störung und
Nachlauf bleiben dadurch auch bei vielen Normalmeldungen erhalten. Die Ausgabe
enthält nur Empfangszeit, Telegrammklasse, Validierungszustände, Rahmenlänge
und boolesche Bindungs-/Störungsbefunde; nie Topic, Rohpayload, Nonce,
Zugangsdaten, Konto-, Produkt- oder Gerätekennungen. Ein Ereignis wird nur aus
dem bereits produktiv validierten `04/42`-Arbeitsstatus gebildet. `0A/A3` und
`04/A3` werden lediglich gezählt und nicht als Fehlercode interpretiert.

## Sicherheitsarchitektur

- strikte Bindung von Konto, Gerät, Produkt, Partition und MQTT-Sitzung;
- TLS-Peer- und Hostprüfung für alle produktiven HTTPS-/MQTT-Wege;
- keine Wiederholung eines Steuerungs-POSTs bei ungewissem Ausgang;
- getrennte Provisionierung und unabhängig geprüfte Broker-CA-Freigabe;
- verschlüsselter, kontogebundener Store außerhalb der Symcon-Datenbank;
- fail-closed bei Widerrufs-, Store-, Zertifikats- oder Bindungsfehlern;
- passive MQTT-Verarbeitung ohne Befehls-PUBLISH;
- keine Interpretation unbelegter numerischer Echtzeit-Fehlercodes.

### Konto- und Gerätediagnosen

In einer angemeldeten Symcon-Administratorsitzung lassen sich
Gerätefähigkeiten und Etagenstatus sowie die Struktur des Reinigungsverlaufs
gezielt prüfen.

```php
echo ROBOHUB_EurekaLesediagnose($kontoId, $geraetId, 'B2', true);
echo ROBOHUB_EurekaLesediagnose($kontoId, $geraetId, 'Verlauf', true);
```

Beide Aufrufe verwenden die bestehende Kontositzung. Der Verlaufsbefund
enthält die Anzahl und erkannte Feldnamen der geprüften Einträge.
Der reguläre Aufruf `ROBO_Aktualisieren($geraetId)` aktualisiert den
Konto-Snapshot. Die Rohansicht bleibt lokal abrufbar. Beim Statusabruf
werden Eureka-Rohantworten nicht automatisch ins Debug geschrieben.
Snapshots und Symcon-Sicherungen können private Geräte- und Kontodaten
enthalten.

Im Symcon-Log dokumentiert `Eureka Raumauftrag` den Bedienweg, die
Durchgangszahlen, HTTP-Status, numerischen Cloud-Fehlercode und die
Annahme durch die Cloud. Der Eintrag belegt den Versandversuch und gegebenenfalls die Cloudannahme. Bei einem Transportabbruch kann der
Ausgang offen bleiben.

## Bekannte Einschränkungen

- Nur E20 Evo Plus / Produktzuordnung `750Y0015` ist freigegeben.
- EU-Konten sind implementiert; andere Regionen sind gesperrt.
- Für die Gesamtkarte sind betreiberbestätigte Raumzuordnungen erforderlich.
- MQTT benötigt eine unabhängig geprüfte Server-CA und manuelle Freigabe.
- Die Gesamtkarte zeigt die Raumflächen der aktiven Etage. Eine Live-Position,
  ein Live-Reinigungsweg und Bereichsreinigung stehen für Eureka derzeit nicht
  zur Verfügung.
- Der Teppichmodus wird geschrieben, aber sein aktueller Wert ist aus dem
  bestätigten Cloud-Status nicht zuverlässig lesbar.
- Die Hersteller-Cloud ist keine offiziell dokumentierte öffentliche API und
  kann sich ändern. Veröffentlicht werden nur für Interoperabilität notwendige
  Protokollfakten; keine App-Bestandteile, langen Herstellertexte oder
  vertraulichen Antworten.

- Langzeitstabilität wurde bisher nur begrenzt beobachtet. Andere Eureka-Modelle
  gelten erst nach eigener Prüfung als unterstützt.

## Herkunft und Lizenz

Die Integration implementiert die für den Betrieb benötigten Protokollformate
in PHP. Die Karten- und Transporttests erzeugen ihre Testdaten lokal.
Der öffentliche Home-Assistant-Treiber diente als Referenz für den
[Verlaufsabruf](https://github.com/LadasFaras/ha-eureka-robotcleaner/blob/ce933e6/custom_components/eureka_robot/api.py#L256).
Für RoboHub gilt die [PolyForm Noncommercial License 1.0.0](../LICENSE).

## Nachweisstand

EU-Kontoanmeldung, Geräteerkennung, Grundsteuerung, passives MQTT,
Fehlerbenachrichtigungen, Erreichbarkeit im Schlafmodus, Konto-Snapshot,
Gerätefähigkeiten und Etagenstatus wurden in einer Betreiberinstallation
geprüft. Dort wurden auch der Gesamtkarte-Abruf, die nummerierte
Raumzuordnung und Einzel- und Mehrraumreinigung mit zwei Durchgängen
bestätigt. Reguläre Kartenaktualisierungen erhielten die Raumzuordnungen.
Klassisches WebFront und RoboHub-Kachel wurden bedient.

Die auf RoboHub 0.66.1 integrierte Fassung wurde offline geprüft. Die
Offline-Prüfungen decken unter anderem die Befehlskodierung für 1, 2 und 3
Durchgänge sowie Installation und Migration mit Symcon-Testdoubles ab.
Eine erneute produktive Abnahme dieser Fassung steht aus.
