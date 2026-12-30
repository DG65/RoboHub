<?php

declare(strict_types=1);

// ===========================================================================
// Gemeinsame Formular-Bausteine aller RoboHub-Module (Konto, Konfigurator,
// Roboter) nach der DG65-Formular-Konvention: „Wozu dieses Modul?" →
// „Neu bis Version" → „Dokumentation & Hilfe" → Fachpanels →
// Rückmeldungs-Hinweis → „Über dieses Modul".
//
// Bewusst als Trait mit Modul-Präfix im Namen: Klassen- und Trait-Namen sind
// in Symcon prozessweit global, ein generischer Name würde mit fremden
// Modulen kollidieren.
//
// Jedes Modul liefert über robohubModulePrefix() seinen eigenen Präfix, damit
// die Ack-Knöpfe die richtige globale Funktion aufrufen (ROBOHUB_/ROBO_/
// ROBOCFG_) — gleiche Methodennamen in verschiedenen Präfixen sind erlaubt.
//
// „🪟 Formular: Aufbau" (SUITE.md 3a) erscheint, wenn ein Modul mehr als zwei
// benannte Fachpanels liefert (Konto, Roboter); dann braucht es die Property
// `FormLayout` ('[]'). Der Konfigurator hat nur ein Fachpanel und kein Panel.
// ===========================================================================

trait RoboHubFormular
{
    // „Was ist neu": Schlüssel = Version ohne Beta-/Build-Suffix.
    private static $ROBOHUB_NEWS_VERSIONS = [
        // Ältere Versionen: CHANGELOG.md / CHANGELOG-Archiv.md (gekürzt für die englische Fassung, 0.35.0).
        '0.72.0' => [
            '• New: sign-in assistant in the RoboHub account (from Symcon 9.1) – guides you step by step to the sign-in: choose the vendor, enter only what this vendor needs, confirm a code, QR code or button on the robot if required. Password and codes are no longer saved in the configuration. Existing sign-ins stay as they are.',
        ],
        '0.71.0' => [
            '• New: Neato with OpenNeato – RoboHub checks once a day on GitHub whether there is a newer OpenNeato version, shows it in the variable "Firmware update" and on the tile, and installs it on request with one click in the robot form (checked against the published checksum, only in the dock).',
        ],
        '0.70.2' => [
            '• New: Neato with OpenNeato – more settings: driving style (normal, extra careful, thorough, quick), edge cleaning, button sounds, melodies, warning sounds and standby lights. Driving style and edge cleaning are also on the tile.',
            '• Fix: no more error messages in the log when the module is updated (one per robot, harmless).',
        ],
        '0.70.1' => [
            '• Fix: Neato with OpenNeato – the cleaning map now always shows the driven path, not only during the run; before, it disappeared when the map was loaded again.',
        ],
        '0.70.0' => [
            '• New: Neato Botvac D3–D7 with OpenNeato – free software on a small ESP32 board inside the robot, locally in your home network and without the discontinued Neato cloud. State, battery, errors, start, pause, stop, dock, locate, suction level, behaviour when the bin is full, and a map of the area driven over with live path.',
        ],
        '0.69.5' => [
            '• Fix: Dreame/MOVA – with larger obstacle photos (e.g. L10s) the log repeatedly showed "Buffer HindernisVoll is over 256kB". Each photo now has its own, limited buffer; very large photos are scaled down for it.',
        ],
        '0.69.4' => [
            '• Fix: the bars of the consumable cards now really line up – also when hours and the reset button wrap onto two lines on a tablet.',
        ],
        '0.69.3' => [
            '• Improved: the bars of the consumable cards now line up regardless of name length, and the enlarged map fills the available height (measured instead of estimated).',
        ],
        '0.69.2' => [
            '• Improved: wide view (tablet) with control enabled fits the screen without scrolling – left everything you operate (buttons, rooms, settings), in the middle the map with all consumables as one row of cards below it, right station, schedules, obstacle photos and overview. The map height is measured to fill the remaining space.',
        ],
        '0.69.1' => [
            '• Form: the addresses of the standalone page (IPSView) now appear in text fields with the full address (http://<IP>:3777/…), so they can be selected and copied; a new key updates the field right away. The page itself now says where control is switched on.',
        ],
        '0.69.0' => [
            '• New: tile and standalone page (IPSView) adapt to the width: from 1400 px the map fills the middle and all consumables appear as cards with a bar across the full width; on a phone everything is stacked and the map uses the full width. One page for tablet and phone, the addresses stay the same.',
        ],
        '0.68.3' => [
            '• Fix (Roborock): during a cleaning run the account could log "Buffer went over hard limit of 1024kB. Clearing!" several times. Symcon then empties all buffers of the instance. RoboHub now keeps messages from the robot only while a request is waiting for them and clears them right afterwards.',
        ],
        '0.68.2' => [
            '• Fix (Eufy): newer Eufy accounts name Anker\'s own MQTT server (aiot-mqtt-eu.anker.com) instead of AWS IoT, and the sign-in failed. RoboHub now accepts it and checks it against its certificate authority (GoDaddy Root G2), still without relaxing any certificate check.',
        ],
        '0.68.1' => [
            '• Fix (Dreame/MOVA): if a robot with mop wetness levels skipped that value during an update, RoboHub treated it like an older model and wrote the variable "Water level", which has no effect there. The last known wetness now stays; an existing "Water level" variable can be deleted.',
        ],
        '0.68.0' => [
            '• New: tile section "Station" (forum survey 144636/202): everything about the dock in one place – what it is doing (emptying, washing, drying with time left), clean/dirty water, dust bag and detergent in green/red, the station error, the station settings, its consumables (wash tray, cleaning brush) and the station buttons. Only what the robot reports appears.',
            '• New (Roborock): variables "Station error" and "Mop drying time left", the station state (ready, emptying, washing, drying) and the command "Clear station error" (ROBO_StationsfehlerBeheben) – like "Resolved" in the app; some station errors stay until they are acknowledged, even after refilling the tank.',
            '• New (Dreame/MOVA): variable "Mop wetness" (1–32, like the slider in the app; 5 = slightly dry, 16 = moist, 27 = wet), switchable in the tile under "Settings" – newer models with mop wetness levels had no water setting in RoboHub so far.',
        ],
        '0.67.12' => [
            '• Changed (Roborock): an update now asks only for the state plus one of the less urgent values (consumables, statistics, Do not disturb, volume – taking turns) instead of all five at once. The Saros 20 answers only a few requests in quick succession; this left gaps and made the room query fail ("did not respond to get_room_mapping"). Only the state is asked again if it is missing.',
            '• Fixed (Roborock): no more "Socket is not connected" warning when a request falls into the moment the real-time connection is being rebuilt.',
        ],
        '0.67.11' => [
            '• Improved (Roborock): if the robot answers only some of the requests of an update (seen with the Saros 20: often 3–4 of 5), RoboHub asks again for the missing ones, one at a time. Requests to the same robot no longer overlap (e.g. "Locate" or "Load rooms" during an update) – the robot then sometimes stayed silent for a minute, which caused "did not respond to …" messages.',
        ],
        '0.67.10' => [
            '• Fixed (0.67.8/0.67.9): Roborock and other non-Dreame accounts could have their real-time connection closed for 24 h after a short dropout ("interface is closed"), as if the certificate had been rejected. This lock now only applies to Dreame/MOVA; the update reopens the connection right away.',
        ],
        '0.67.9' => [
            '• Fixed (Roborock): status 1 "Starting" (the robot booting, e.g. after its nightly restart) now counts as "Ready" instead of "Cleaning" – no more short false cleaning starts at night.',
        ],
        '0.67.8' => [
            '• Fixed: Dreame/MOVA real-time after a Symcon update (e.g. to 10.0): if the connection instance rejects the vendor certificate under the new version, RoboHub now closes it for 24 h and keeps polling – instead of a reconnect attempt and log entry every minute.',
        ],
        '0.67.7' => [
            '• Changed: "Reachable" only switches to false after two polls in a row without an answer from the robot – single dropouts of a few seconds no longer show the robot as offline.',
        ],
        '0.67.6' => [
            '• Fix: "Load rooms" (ROBO_RaeumeLaden) now names rooms without an own name in the language of Symcon (e.g. "Kitchen" instead of the internal room type) – like the tile and the variable already did.',
        ],
        '0.67.5' => [
            '• Internal: the robot instance and the Dreame driver are split into smaller parts (map, tile, form, messages, schedules, camera) – easier to maintain, no change in behaviour.',
        ],
        '0.67.4' => [
            '• Internal: all vendor drivers now share a common base (debug, HTTP calls, defaults for features a vendor does not have) – about 940 lines less, no change in behaviour.',
        ],
        '0.67.3' => [
            '• Faster: the account now loads only the driver of its own vendor instead of all 20 – less work on every update, real-time message and robot request (noticeable on small systems such as Raspberry Pi or SymBox).',
        ],
        '0.67.2' => [
            '• Dreame: the live map of newer models (e.g. Aqua 20) is now read with the right pixel format – before, rooms were mixed up and the map was not cut at the room outlines during cleaning, so it looked like an older map.',
        ],
        '0.67.1' => [
            '• Dreame: debug "Karte"/"Live-Karte" and the map object info show which map a frame belongs to (map number, saveMapId, curid) – to find out why another map appears during cleaning.',
        ],
        '0.67.0' => [
            '• Dreame: the map is cut at the room outlines like in the Dreamehome app – e.g. the area the robot saw through a patio door no longer appears (only if the map carries room outlines; debug "Karte"/"Live-Karte" shows "Raumumrisse").',
        ],
        '0.66.1' => [
            '• Roborock: messages the robot sends by itself now appear readable in the debug of the account (topic "Echtzeit"), including numbers RoboHub does not evaluate yet – to find out whether e.g. removing a tank is reported immediately.',
        ],
        '0.66.0' => [
            '• Map can be rotated (0°, 90° clockwise, 180°, 90° counter-clockwise) – only the display: tile, media object "Map", "Position X/Y" and area cleaning follow the rotated map; rooms and the map in the robot stay unchanged.',
        ],
        '0.65.0' => [
            '• Roborock: new variable "Detergent" for docks with automatic detergent dosing – "OK" or "Empty or missing" (no fill level), with a hint in the tile when empty. Docks without dosing do not get the variable.',
        ],
        '0.64.1' => [
            '• Fix: no more "deprecated" messages from PHP 8.5 when creating the preview images of obstacle photos.',
        ],
        '0.64.0' => [
            '• Dreame/MOVA: "Recently detected" in the tile — the photos the robot takes of obstacles while cleaning (sock, cable, shoes …), with type and time; tapping shows the photo large. Optionally the newest photo as the media object "Obstacle photo" (e.g. for IPSView). Needs obstacle photos switched on in the app and the live map; on the standalone page only with key.',
        ],
        '0.63.3' => [
            '• Dreame/MOVA: fix – obstacle photos from the robot failed in Symcon because its OpenSSL has no configuration file; RoboHub now creates the key without it.',
        ],
        '0.63.2' => [
            '• Dreame/MOVA: ROBO_KameraPruefen also fetches obstacle photos from robots that keep them on board (e.g. Aqua10 Ultra Roller); for the key the robot receives a one-time key request, nothing else is switched.',
        ],
        '0.63.1' => [
            '• Dreame/MOVA: ROBO_KameraPruefen also checks the obstacle photos the robot takes while cleaning (list in the map, download and decryption of one photo via the Dreame cloud, without a video service). Only reading, nothing is switched.',
        ],
        '0.63.0' => [
            '• Tile: camera image from outside — under "Tile and IPSView" an image, MJPEG stream or player page (e.g. from go2rtc) can be shown in the complete view. RoboHub does not fetch the video of the robot itself; newer Dreame/MOVA robots send it via Tencent, which needs a separate tool.',
        ],
        '0.62.3' => [
            '• Dreame/MOVA: ROBO_KameraPruefen also reads the robot\'s camera service (stream state and video provider), only reading, nothing is switched.',
        ],
        '0.62.2' => [
            '• Dreame/MOVA: ROBO_KameraPruefen also lists the video-related fields of the device details (keys and tokens masked), to find out which video service a robot uses.',
        ],
        '0.62.1' => [
            '• Dreame/MOVA: ROBO_KameraPruefen now reads the camera channel from the device details as well, not only from the device list.',
        ],
        '0.62.0' => [
            '• All vendors: "Charging" with a full battery (100 %) now shows as "Docked" and the tile says "full" instead of "charging"; the vendor state stays visible in "State (vendor)".',
            '• Tile: a brief change of state that returns within 2 minutes no longer resets the time behind "since" (e.g. a robot that reports "Ready" for a few seconds every night).',
        ],
        '0.61.1' => [
            '• Dreame/MOVA: first step towards the camera image — ROBO_KameraPruefen checks whether the robot has a camera channel and whether the sign-in to the video service works. The camera stays off.',
        ],
        '0.61.0' => [
            '• Tile: selection lists (mode, suction level, passes, settings) now open as a drop-down menu below the button instead of a row of buttons.',
            '• Tile: started rooms stay highlighted until the cleaning is finished.',
            '• Robot: new options for the tile — order of the room buttons (as delivered, cleaning order from the app, alphabetical), own colour for selected buttons and Start, consumables and details always expanded.',
            '• Dreame/MOVA: the robot\'s dirty water tank no longer shows its hours left as a percentage (e.g. 30 % right after resetting).',
        ],
        '0.60.2' => [
            '• Robot: the form shows below "Also provide the product image as a media object" whether and when the image was loaded — or why not.',
        ],
        '0.60.1' => [
            '• Dreame/MOVA: the map on the tile is again the current one — with several saved maps RoboHub now picks the one the robot is using (as in the app), not the first in the list.',
            '• Tile, rooms: the line with the room settings from the app only appears while mode and suction level are "as set", and no longer in the short view.',
        ],
        '0.60.0' => [
            '• Robot, short view of the tile: on request with the product image and with the rooms or mowing zones as buttons, including mode, suction level and start — switches under "Tile and IPSView".',
            '• Robot: new switch "Also provide the product image as a media object" — e.g. for an image element in IPSView.',
        ],
        '0.59.7' => [
            '• Roborock: new variable "Wash tray: mop washes left" (count, like in the app), also shown in the tile. The wash tray is now simply called "Wash tray"; the previous default name is replaced, a name of your own stays.',
        ],
        '0.59.6' => [
            '• Dreame/MOVA: product images whose file name contains spaces or special characters are now shown (e.g. Aqua 20 Ultra).',
        ],
        '0.59.5' => [
            '• Dreame/MOVA: the product image is now also taken from the side image or the image list of the device list. "📋 Show raw data" now shows the content of the image fields, so a missing image can be traced.',
        ],
        '0.59.4' => [
            '• Robot: new field "Own product image" under "Tile and IPSView" — an image address that replaces the vendor\'s product image, e.g. when the vendor provides none for your model.',
            '• Correction: maximizing a small tile shows Symcon\'s list of variables, not the large tile — for the complete view use a larger tile, e.g. on a page of its own.',
        ],
        '0.59.3' => [
            '• Survey: I am planning a larger change to the tile (tabs for overview, robot, station and map). Please take part in the short survey in the forum — the tile and this form link to it.',
        ],
        '0.59.2' => [
            '• Ecovacs: GOAT mowers that RoboHub does not know by model yet (e.g. GOAT O600 RTK) now report their state — previously "Ready" was only the start value. Without state information RoboHub shows "unknown" instead.',
        ],
        '0.59.1' => [
            '• Map: after work ends, RoboHub loads the map once more a minute later — the robot was sometimes shown next to its dock because the state changed before the robot updated its map.',
            '• Roborock: the real-time connection is now renewed after 2 h 30 min instead of 2 h 45 min — more margin, also with a long polling interval.',
        ],
        '0.59.0' => [
            '• Roborock: the real-time connection is now renewed pre-emptively after 2 h 45 min — Roborock goes silent about 3 hours after connecting, and the robots were shown as "not reachable" for about 6 minutes each time.',
        ],
        '0.58.0' => [
            '• Tile: short view for small tiles — only icon, state and battery, optionally with Start/Pause, Return to base and Locate. Maximized, the tile shows everything again. Under "Tile and IPSView" the view can be fixed, and every section of the complete view can be hidden individually.',
        ],
        '0.57.0' => [
            '• Roborock Q7: live map while cleaning — RoboHub now uses the maps the Q7 sends by itself and shows the robot and the driven path on the tile about every 5 seconds (needs the real-time connection of the account).',
        ],
        '0.56.0' => [
            '• New: clean a rectangular area — ROBO_BereichReinigen($id, x1, y1, x2, y2, passes) with two corners in metres like the variables "Position X/Y". So far for Roborock (also from Mi Home) and the Roborock Q7.',
            '• The column "Type" in the object tree shows readable module names when Symcon runs in German.',
        ],
        '0.55.0' => [
            '• Roborock Q7: rooms and map — RoboHub reads the room names from the robot\'s map, draws the map on the tile (with dock, path and robot) and can clean single rooms.',
        ],
        '0.54.1' => [
            '• Ecovacs: a WINBOT created as a robot vacuum before 0.52.3 now reports clearly that it cannot be reached (Bluetooth only). All vendors: the same error appears in the message log at most every 6 hours instead of on every poll.',
        ],
        '0.54.0' => [
            '• Roborock: first support for the Q7 series (protocol "B01"): state, battery, errors, suction level, water level, cleaning mode, consumables and volume; start, pause, stop, return to base and locate. Rooms and map not yet.',
        ],
        '0.53.1' => [
            '• Roborock: rebuilding a silent real-time connection is now only noted in the message log if the previous rebuild did not help — a successful rebuild no longer appears as a warning.',
        ],
        '0.53.0' => [
            '• Dreame/MOVA: new variable "Cleaning route" (Standard, Intensive, Deep, Quick) like in the app — only for robots that report it; when vacuuming only Standard and Quick.',
        ],
        '0.52.3' => [
            '• Ecovacs: WINBOT window-cleaning robots are now shown as such in the account and configurator, but cannot be created — the app controls them only via Bluetooth, the cloud offers no way.',
            '• Account: the button "Reconnect real-time now" is now always visible — it disconnects the real-time connection to the vendor and rebuilds it (previously only shown after a certificate error).',
        ],
        '0.52.2' => [
            '• Roborock: if the permanent real-time connection stays open but Roborock no longer delivers answers (robots "not reachable" although they are working), RoboHub now rebuilds the connection by itself after three unanswered requests in a row — at most every 30 minutes.',
        ],
        '0.52.1' => [
            '• Dreame: when starting rooms with a chosen suction level, RoboHub now also sets it as the robot\'s suction level first — some models (e.g. L20 Ultra) ignored the level from the room start and cleaned with the previous one.',
        ],
        '0.52.0' => [
            '• Valetudo: station tasks — empty dustbin, wash mop, dry mop and stop — as buttons in the tile (section "Station"), in the variable "Command" and as ROBO_Absaugen/ROBO_MoppWaschen/ROBO_MoppTrocknen/ROBO_StationsaufgabeBeenden. Station settings (auto-empty interval and duration, dry mop automatically, drying time, wash temperature) as selectable variables. Only what the robot reports.',
            '• All robots: error notifications — enter tile visualizations, WebFronts or email instances under "🔔 Error notifications"; a new error is reported once with robot name and error text.',
        ],
        '0.51.2' => [
            '• Roborock: signing in again also lifts the 24-hour real-time block that RoboHub sets when the connection fails before it ever worked — after a lockout by Roborock the real-time connection now starts right after the new sign-in.',
        ],
        '0.51.1' => [
            '• Roborock: water codes reported during app routines (e.g. 210 "Smart water" on the Saros 20) now show their name instead of "Level 210".',
            '• Roborock: signing in again now ends a running connection pause immediately. After the third refusal in a row the account suggests signing in again with a new e-mail code — according to the library behind Home Assistant, new credentials usually lift the block.',
        ],
        '0.51.0' => [
            '• Roborock: routines created in the Roborock app can now be started from Symcon — via the variable "Start routine", the tile (section "Routines") or ROBO_ProgrammStarten. What a routine does (rooms, order, vacuum then mop …) stays set in the app.',
        ],
        '0.50.2' => [
            '• Roborock: if the Roborock server keeps refusing the connection, RoboHub now waits longer each time (15, 30, 60 minutes … at most 6 hours) instead of trying again every 15 minutes — every attempt could extend the block.',
        ],
        '0.50.1' => [
            '• Fix: Roborock account – after the update to 0.50.0 some accounts stayed on their "Virtual IO" and reported an incompatible parent instance. RoboHub now replaces it with the Client Socket by itself.',
        ],
        '0.50.0' => [
            '• Roborock: one permanent connection per account instead of a new connection for every query — like Home Assistant. Roborock blocked the access after many short connections (especially with several robots and the live map). Changes reported by the robot now arrive immediately.',
        ],
        '0.49.1' => [
            '• Fix: Dreame – "Clean water: check" no longer appears permanently; the station only reports it is checking (seen on the L20 Ultra).',
        ],
        '0.49.0' => [
            '• New vendor Valetudo: robot vacuums with the free firmware Valetudo, locally in your home network without cloud and without MQTT broker — state, settings, consumables, rooms, map with live path.',
        ],
        '0.48.0' => [
            '• Robot position as variables (optional, "Tile and IPSView"): "Position X/Y" in metres from the top left corner of the map image and "Heading" — e.g. to move an icon across your own floor plan in IPSView.',
        ],
        '0.47.0' => [
            '• Map as an image: fixed scale of 80 pixels per metre, dock and robot in real size — several maps (e.g. floors) now match in IPSView at original size.',
        ],
        '0.46.0' => [
            '• Tile and IPSView page: selections (settings, mode, suction level and passes when starting a room) are now lists of buttons — IPSView\'s WebView did not open the previous drop-down lists.',
        ],
        '0.45.0' => [
            '• Roborock: if the Roborock server refuses the connection (usually after many connections, e.g. live map with several robots), RoboHub pauses for 15 minutes instead of signing out.',
            '• Dreame: when starting several rooms, the room order is sent along on robots that expect it — with 2 passes, the second pass sometimes covered only one room.',
            '• Map as an image: dock, robot and path have the same size on every map shape.',
        ],
        '0.44.0' => [
            '• Tile: the robot\'s settings (e.g. mowing times, rain delay, suction level) can be changed right there in the section "Settings"; on the standalone page only with control enabled.',
            '• Tile: new folding section "Details" with battery temperature and voltage, charge cycles, WLAN signal, totals and firmware.',
        ],
        '0.43.0' => [
            '• Roborock: areas hidden in the app (e.g. the view through a door into the garden) are left out of the map now; carpets can be shown as a checkered pattern (switch on under "Tile and IPSView").',
            '• Roborock: wash tray (dock strainer) and dock cleaning brush as consumables. All consumables can also be reset via the variable "Reset consumable", e.g. from IPSView (switch on under "Reset consumables").',
        ],
        '0.42.0' => [
            '• Map as an image: optionally also as the media object "Map" below the robot — rooms, dock, path, robot and room names, transparent outside the map. For example for IPSView without WebView (switch on under "Tile and IPSView").',
        ],
        '0.41.1' => [
            '• Enlarged map: rooms selected there can be started right away — with mode and suction level, without closing the map first.',
        ],
        '0.41.0' => [
            '• Map on the tile: tap it to enlarge it to the whole tile — with room names, path and robot. Tap again, ✕ or Esc returns.',
        ],
        '0.40.0' => [
            '• Roborock: choose the cleaning mode like in the app — vacuum, mop or vacuum and mop — as a variable and when starting a room from the tile; suction level 105 is called "Off" on robots that can mop only.',
        ],
        '0.39.0' => [
            '• New: Roborock map on the tile — rooms, dock and, while cleaning, the path and the robot. Works with the Roborock account and with Roborock robots in Mi Home.',
        ],
        '0.38.3' => [
            '• Robots: a robot that sleeps or is switched off no longer writes a warning on every poll — it shows "not reachable"; a warning comes only after 24 hours without a response.',
            '• Robots: deleting a robot also removes its entry from the WebHook control.',
        ],
        '0.38.2' => [
            '• Robots: the "Command" variable and the tile only offer commands the robot really knows (e.g. Worx, Bosch, STIHL, AL-KO without a separate "Stop", mowers without "Locate").',
            '• Roborock: "Charging" is no longer shown while the robot is cleaning (e.g. Qrevo).',
        ],
        '0.38.1' => [
            '• Dreame/MOVA: the notice "Please clean the mop washboard" (code 114) appears like in the app as a yellow notice instead of a red error.',
            '• Account: the last real-time message shows its date if it is not from today.',
        ],
        '0.38.0' => [
            '• New: Roborock robots in the Xiaomi account (app "Mi Home", e.g. S5, S6, S50) — sign in by QR code or password, control locally in your home network.',
        ],
        '0.37.9' => [
            '• Account: the console no longer reports an "incompatible parent instance" for accounts without real-time (e.g. Roborock).',
            '• Roborock: water flow of newer models with a slider (e.g. Saros 20) is shown with the names from the app (e.g. "Medium" instead of "Level 235") and can be set.',
        ],
        '0.37.8' => [
            '• Account: a Client Socket that was still set up for Dreame (created while "Dreame" was preselected) is replaced automatically by the right connection — the error "End of file" every one to two minutes disappears.',
            '• Roborock: fresh water, dirty water and dust bag no longer show "empty" or "full" by mistake on newer docks (e.g. Saros 20).',
        ],
        '0.37.7' => [
            '• Real-time: messages are processed much faster — on small systems such as a Raspberry Pi the tile no longer lags minutes behind the robot.',
            '• Tile: room names stay above the driven path and the robot dot.',
        ],
        '0.37.6' => [
            '• Tile: light or dark now follows the colours that Symcon passes to the tile — in the app and in the browser, independent of the device setting.',
            '• Tile: room names in the map can be switched on and off directly below the map; each device remembers its own choice.',
        ],
        '0.37.5' => [
            '• Tile: if the colour scheme of the visualization cannot be detected, the tile draws its own background — text stays readable in light and dark designs.',
            '• Tile: room names in the map image can be switched off (form: "Tile and IPSView"); room names are easier to tap and the station symbol no longer covers them.',
            '• Dreame/MOVA: a "Remove mop" notice left over from 0.37.3 disappears.',
        ],
        '0.37.4' => [
            '• Dreame/MOVA: rooms deactivated in the app now disappear from the map completely, including their edges.',
            '• Dreame/MOVA: the notice "Remove mop" (code 68) is no longer shown at all, like in the app.',
        ],
        '0.37.3' => [
            '• Dreame/MOVA: room type 10 is now called "Closet" like in the app (it was shown as "Storage room"), and rooms deactivated in the app disappear from the room list and the map.',
            '• Dreame/MOVA: the notice "Remove mop" (code 68) is no longer shown as an error — like in the app it appears under "Last message".',
        ],
        '0.37.2' => [
            '• Room names stay in your language: map and room buttons no longer switch to English after a few minutes.',
            '• Dreame/MOVA: your own room names from the app take precedence (e.g. "Wardrobe" instead of the room type), and deleted or deactivated rooms no longer appear.',
        ],
        '0.37.1' => [
            '• ROBO_GetActivity: an unreachable robot (e.g. switched off or stored for winter) now reports "unknown" instead of its last state, so other modules no longer rely on a days-old state.',
        ],
        '0.37.0' => [
            '• New for other modules: ROBO_GetActivity tells whether a robot is moving or outside its station (contract robot_activity 1.0) — e.g. so that FrigateHub raises no false alarm when the mower drives through the picture. Reads only Symcon variables, never the vendor cloud.',
        ],
        '0.36.1' => [
            '• Real-time connection reconnects by itself: if the connection drops and stays in an error state, RoboHub switches it off and on again (5 s, 10 s, 20 s … up to 5 min; Husqvarna/GARDENA up to 1 h because of the API quota). Before, real-time stayed off until the next restart.',
        ],
        '0.36.0' => [
            '• Forms are now translated by Symcon itself (as Symcon recommends) — fixed labels no longer go through RoboHub\'s own translation, so forms open faster.',
        ],
        '0.35.2' => [
            '• Room settings: values stored before the switch (e.g. "Vacuum · Standard") now also appear in the current language, right after the update.',
        ],
        '0.35.1' => [
            '• English: remaining German texts translated (device type, "Locate", sign-in line, sign out, error texts); mode and suction level of room settings now follow the language when shown.',
        ],
        '0.35.0' => [
            '• 🇬🇧 RoboHub now speaks English: forms, variables, states, messages and the tile follow the language of your Symcon. German stays as before.',
        ],
        '0.34.1' => [
            '• Real-time connection: RoboHub now sets the fixed settings of the connection instance (encryption, certificate) only on first setup and afterwards only changes target, port and on/off. Settings changed by hand are kept (note from the Symcon store review).',
        ],
        '0.34.0' => [
            '• New: Eufy E15 robot mower directly in your home network, without cloud (vendor "Eufy robot mower E15"). State, battery, cutting height, volume; start, pause, return to base. The Eufy account is only needed once for the device key, the password is discarded. E18 and C15 are not tested.',
            '• The vendor "Eufy" is now explicitly called "robot vacuums only"; the sign-in error names the server and the right way for mowers.',
        ],
        '0.33.0' => [
            '• 🪟 New: choose the form layout yourself — in the account and in the robot you decide under "🪟 Form: layout" which sections are expanded, collapsed or hidden when the form opens, and in which order they appear. Hidden sections keep working.',
        ],
        '0.32.0' => [
            '• New: Eufy RoboVac/Omni with Eufy\'s cloud connection (e.g. X8/X9/X10, L60, C10/C20, G50, Omni S1 Pro). State, battery, errors, wear, suction level; start, pause, stop, return to base, locate. Older Tuya-only models not yet.',
        ],
        '0.31.0' => [
            '• New: Kärcher Home Robots (RCV, RCF, RVC, RVM, RVF; app "Kärcher Home Robots"). State, battery, errors, wear, suction level, water level, cleaning mode; start, pause, stop, return to base, locate. The password is discarded after sign-in.',
        ],
        '0.30.0' => [
            '• New: Miele Scout via the official Miele API (create access at Miele). State with Miele\'s own text, errors F1–F8, battery, program (Auto/Turbo/Silent); start, pause, stop. Miele does not offer "return to base".',
        ],
        '0.29.0' => [
            '• New: Vorwerk Kobold VR200/VR300 — sign-in by e-mail code, no password. State, errors, notices, battery; start/resume, pause, stop, return to base, locate, clean saved zones on the VR300. The VR7 uses a different cloud and does not work yet.',
        ],
        '0.28.0' => [
            '• New: AL-KO Robolinho via the official AL-KO API (apply for access at AL-KO). State with the reason for returning, rain/frost pause, errors, battery, Wi-Fi, run times, blades, weekly schedule; mow, stop, return to base.',
        ],
        '0.27.0' => [
            '• New: STIHL iMOW — new generation (iMOW 5/6/7, also EVO) and older RMI models in one account, RoboHub detects the generation itself. State, errors with STIHL\'s text, battery, statistics, zones; mow, pause, return to base.',
            '• Older iMOW: STIHL grants access for only 30 days — RoboHub does not store your password, reminds you three days before and then asks for a new sign-in.',
            '• Fixed: room/zone number 0 was discarded (also affected the main area on Husqvarna).',
        ],
        '0.26.0' => [
            '• Tile with Symcon icons instead of emojis — they look the same on every device, including a Raspberry Pi without an emoji font. If you prefer the colourful emojis: "Icons in the tile" in the robot form.',
        ],
    ];

    private static $ROBOHUB_REPO_URL    = 'https://github.com/DG65/RoboHub';
    private static $ROBOHUB_ISSUES_URL  = 'https://github.com/DG65/RoboHub/issues';
    // Umfrage zur Kachel (Dietmars Entscheidung 30.11.2026): Hinweis in Kachel und Formular bis einschließlich „bis“.
    // URL = Umfrage-Beitrag im RoboHub-Thema; nach Ablauf verschwindet der Hinweis von selbst (kein Update nötig).
    private static $ROBOHUB_UMFRAGE = ['url' => 'https://community.symcon.de/t/144636/202', 'bis' => '2026-12-31', 'id' => 'kachel-2026-12'];
    private static $ROBOHUB_FORUM_URL   = 'https://community.symcon.de/t/beta-modul-robohub-dreame-saugroboter-und-mova-maehroboter-in-ip-symcon-mit-karte-live-weg-zeitplaenen-und-raumreinigung/144636';
    private static $ROBOHUB_LICENSE_URL = 'https://github.com/DG65/RoboHub/blob/main/LICENSE';
    private static $ROBOHUB_PAYPAL_URL  = 'https://paypal.me/DietmarGureth';
    private static $ROBOHUB_LIBRARY_GUID = '{F4D2E22D-E5F0-444D-A2FF-359C105E74FB}';

    abstract protected function robohubModulePrefix(): string;

    /** Zweck-Text (2–3 Sätze) je Modul. */
    abstract protected function robohubPurposeLines(): array;

    /** Inhalt des Doku-Panels je Modul (ohne Versionszeile). */
    abstract protected function robohubDocLines(): array;

    protected function registerFormAttributes(): void
    {
        $this->RegisterAttributeBoolean('PurposeIntroGone', false);
        $this->RegisterAttributeString('SeenNews', '');
        $this->RegisterAttributeBoolean('ForumHintGone', false);
    }

    public function AckPurposeIntro(): void
    {
        $this->WriteAttributeBoolean('PurposeIntroGone', true);
        $this->UpdateFormField('PurposeIntroPanel', 'visible', false);
    }

    public function AckNews(): void
    {
        // Gespeichert wird die tatsächlich INSTALLIERTE Version, nicht der
        // zuletzt gezeigte Eintrag (SUITE.md Formular-Optik Punkt 1).
        $this->WriteAttributeString('SeenNews', $this->robohubInstalledVersion());
        $this->UpdateFormField('NewsPanel', 'visible', false);
    }

    public function AckForumHint(): void
    {
        $this->WriteAttributeBoolean('ForumHintGone', true);
        $this->UpdateFormField('ForumHintPanel', 'visible', false);
    }

    protected static function robohubBaseVersion(string $version): string
    {
        return (string)preg_replace('/-.*$/', '', $version);
    }

    protected function robohubLibrary(): array
    {
        $lib = function_exists('IPS_GetLibrary') ? @IPS_GetLibrary(self::$ROBOHUB_LIBRARY_GUID) : false;
        return is_array($lib) ? $lib : [];
    }

    protected function robohubInstalledVersion(): string
    {
        $lib = $this->robohubLibrary();
        if (!empty($lib['Version'])) {
            return self::robohubBaseVersion((string)$lib['Version']);
        }
        $keys = array_keys(self::$ROBOHUB_NEWS_VERSIONS);
        usort($keys, 'version_compare');
        return (string)end($keys);
    }

    protected function formPurposeIntro(): ?array
    {
        if ($this->ReadAttributeBoolean('PurposeIntroGone')) {
            return null;
        }
        $items = [];
        foreach ($this->robohubPurposeLines() as $line) {
            $items[] = ['type' => 'Label', 'caption' => $line];
        }
        $items[] = ['type' => 'Button', 'caption' => 'Got it – don\'t show again', 'onClick' => $this->robohubModulePrefix() . '_AckPurposeIntro($id);'];
        return [
            'type' => 'ExpansionPanel', 'name' => 'PurposeIntroPanel', 'expanded' => true,
            'caption' => '👋  What is this module for?',
            'items' => $items,
        ];
    }

    protected function formNewsBanner(): ?array
    {
        $seen = $this->ReadAttributeString('SeenNews');
        if ($seen === '') {
            $seen = '0';
        }
        $pending = [];
        foreach (self::$ROBOHUB_NEWS_VERSIONS as $version => $lines) {
            if (version_compare((string)$version, $seen, '>')) {
                $pending[(string)$version] = $lines;
            }
        }
        if (count($pending) === 0) {
            return null;
        }
        uksort($pending, 'version_compare');
        $items = [];
        foreach ($pending as $version => $lines) {
            $items[] = ['type' => 'Label', 'caption' => RoboHubText::t('Version %s:', $version)];
            foreach ($lines as $line) {
                $items[] = ['type' => 'Label', 'caption' => $line];   // die Konsole übersetzt selbst (Store-Punkt 25)
            }
        }
        $items[] = ['type' => 'Button', 'caption' => 'Got it – don\'t show again', 'onClick' => $this->robohubModulePrefix() . '_AckNews($id);'];
        $keys = array_keys($pending);
        return [
            'type' => 'ExpansionPanel', 'name' => 'NewsPanel', 'expanded' => true,
            'caption' => RoboHubText::t('🆕  New up to version %s', end($keys)),
            'items' => $items,
        ];
    }

    protected function formDocPanel(): array
    {
        $lib = $this->robohubLibrary();
        $ver = isset($lib['Version'])
            ? RoboHubText::t('ℹ️ RoboHub version %s (build %s)', $lib['Version'], ($lib['Build'] ?? '?'))
            : RoboHubText::t('ℹ️ RoboHub');
        $items = [['type' => 'Label', 'caption' => $ver]];
        foreach ($this->robohubDocLines() as $line) {
            $items[] = ['type' => 'Label', 'caption' => $line];
        }
        $items[] = ['type' => 'Button', 'caption' => 'Manual on GitHub', 'onClick' => "echo '" . self::$ROBOHUB_REPO_URL . "';", 'link' => true];
        return [
            'type' => 'ExpansionPanel', 'expanded' => false,
            'caption' => '📖  Documentation & help',
            'items' => $items,
        ];
    }

    /** Laufende Umfrage (Adresse, Kennung) oder null, wenn keine läuft bzw. sie abgelaufen ist. */
    protected static function robohubUmfrage(): ?array
    {
        $u = self::$ROBOHUB_UMFRAGE;
        if ((string)($u['url'] ?? '') === '' || date('Y-m-d') > (string)$u['bis']) {
            return null;
        }
        return ['url' => (string)$u['url'], 'id' => (string)$u['id']];
    }

    protected function formUmfrageHinweis(): ?array
    {
        $u = self::robohubUmfrage();
        if ($u === null) {
            return null;
        }
        return [
            'type' => 'ExpansionPanel', 'expanded' => true, 'caption' => '📊  Survey: what should the tile look like?',
            'items' => [
                ['type' => 'Label', 'caption' => 'I am planning a larger change to the tile (tabs for overview, robot, station and map). Please take part in the short survey in the forum — every vote helps.'],
                ['type' => 'Button', 'caption' => 'Go to the survey', 'onClick' => "echo '" . $u['url'] . "';", 'link' => true],
            ],
        ];
    }

    protected function formForumHint(): ?array
    {
        if ($this->ReadAttributeBoolean('ForumHintGone')) {
            return null;
        }
        // Forum-Thread seit 0.12.4; GitHub bleibt als zweiter Weg für Fehlerberichte.
        return [
            'type' => 'ExpansionPanel', 'name' => 'ForumHintPanel', 'expanded' => true,
            'caption' => '💬  Feedback',
            'items' => [
                ['type' => 'Label', 'caption' => '🧪 RoboHub is new. Does your robot work? Is a value missing, or do you have a model that is not supported yet? Feel free to post in the RoboHub thread in the Symcon forum — with the model name and, if available, the content of "Raw data".'],
                ['type' => 'Button', 'caption' => 'Go to the forum thread', 'onClick' => "echo '" . self::$ROBOHUB_FORUM_URL . "';", 'link' => true],
                ['type' => 'Button', 'caption' => 'Report a bug on GitHub', 'onClick' => "echo '" . self::$ROBOHUB_ISSUES_URL . "';", 'link' => true],
                ['type' => 'Button', 'caption' => 'Got it – don\'t show again', 'onClick' => $this->robohubModulePrefix() . '_AckForumHint($id);'],
            ],
        ];
    }

    /** Wortlaut verbundweit identisch (SUITE.md Formular-Optik Punkt 5, Variante A). */
    protected function formLicenseHint(): array
    {
        return [
            'type' => 'ExpansionPanel', 'expanded' => false,
            'caption' => '🧡  About this module',
            'items' => [
                ['type' => 'Label', 'caption' => 'Born out of real enthusiasm for my own setup — and quite a few evenings of typing. Still: hobby software or not, this is intellectual property and real work went into it.'],
                ['type' => 'Label', 'caption' => 'License: PolyForm Noncommercial 1.0.0 — free for private and non-commercial use; commercial use requires a separate license from the rights holder.'],
                ['type' => 'Button', 'caption' => 'View license text', 'onClick' => "echo '" . self::$ROBOHUB_LICENSE_URL . "';", 'link' => true],
                ['type' => 'Label', 'caption' => 'Commercial use or questions about the license? Just get in touch: dietmar@gureth.eu'],
                ['type' => 'Label', 'caption' => 'You like the module and would like to leave something anyway? I am happy about a small donation — completely voluntary, nothing required in return.'],
                ['type' => 'Button', 'caption' => '☕  Donate via PayPal', 'onClick' => "echo '" . self::$ROBOHUB_PAYPAL_URL . "';", 'link' => true],
            ],
        ];
    }

    /** Baut das komplette Formular aus Rahmen + Fachpanels. */
    /**
     * Fachpanels des Moduls, Schlüssel = stabiler Name (nicht die Caption). Module mit mehr als zwei
     * Fachpanels liefern sie hier, damit „Formular: Aufbau" und der Zurücksetzen-Knopf sie kennen
     * (SUITE.md 3a). Null-Einträge = Panel gibt es gerade nicht (z. B. keine Räume).
     */
    protected function robohubFachpanels(): array
    {
        return [];
    }

    protected function robohubBuildForm(array $fachpanels, array $actions, array $status): string
    {
        $fachpanels = array_filter($fachpanels);
        $aufbau = [];
        // Formular: Aufbau nur bei benannten Fachpanels und mehr als zwei davon (SUITE.md 3a).
        if (count($fachpanels) > 2 && count(array_filter(array_keys($fachpanels), 'is_string')) === count($fachpanels)) {
            $layout = $this->robohubFormLayout(array_keys($fachpanels));
            $mitte  = [];
            foreach ($layout as $key => $l) {
                $panel = $fachpanels[$key];
                if ($l['open'] === 'open') {
                    $panel['expanded'] = true;
                } elseif ($l['open'] === 'closed') {
                    $panel['expanded'] = false;
                } elseif ($l['open'] === 'hidden') {
                    // Nicht weglassen: die Felder bleiben im Formular, gespeicherte Werte bleiben beim „Übernehmen" erhalten
                    $panel['visible'] = false;
                }
                $mitte[] = $panel;
            }
            $fachpanels = $mitte;
            $aufbau = [$this->robohubLayoutPanel($layout, array_combine(array_keys($layout), $mitte))];
        }
        $elements = array_values(array_filter(array_merge(
            [$this->formPurposeIntro(), $this->formNewsBanner(), $this->formDocPanel(), $this->formUmfrageHinweis()],
            array_values($fachpanels),
            $aufbau,
            [$this->formForumHint(), $this->formLicenseHint()]
        )));
        return (string)json_encode(['elements' => $elements, 'actions' => $actions, 'status' => $status]);
    }

    /**
     * Reihenfolge und Aufklapp-Zustand der Fachpanels aus der Einstellung „FormLayout".
     * Unbekannte oder fehlende Einträge fallen auf Standardreihenfolge und „Standard" zurück.
     *
     * @return array key => ['open' => 'std'|'open'|'closed'|'hidden', 'pos' => int, 'idx' => int], sortiert
     */
    protected function robohubFormLayout(array $keys): array
    {
        $saved = json_decode((string)$this->ReadPropertyString('FormLayout'), true);
        $by = [];
        foreach (is_array($saved) ? $saved : [] as $row) {
            if (is_array($row) && isset($row['Key'])) {
                $by[(string)$row['Key']] = $row;
            }
        }
        $out = [];
        foreach (array_values($keys) as $i => $k) {
            $r = $by[$k] ?? [];
            // Vorrang bei Widerspruch: ausgeblendet vor zugeklappt vor aufgeklappt, keines = Standard
            $open = !empty($r['Hidden']) ? 'hidden' : (!empty($r['Closed']) ? 'closed' : (!empty($r['Opened']) ? 'open' : 'std'));
            $out[$k] = [
                'open' => $open,
                'pos'  => isset($r['Pos']) ? max(1, min(99, (int)$r['Pos'])) : $i + 1,
                'idx'  => $i,
            ];
        }
        uasort($out, function ($a, $b) {
            return [$a['pos'], $a['idx']] <=> [$b['pos'], $b['idx']];
        });
        return $out;
    }

    private static function robohubPanelName(array $panel, string $key): string
    {
        return trim((string)preg_replace('/\s*\(.*$/u', '', (string)($panel['caption'] ?? $key)));
    }

    /** Wählbarer Aufbau des Formulars: je Fachpanel Aufklapp-Zustand beim Öffnen und Position. */
    protected function robohubLayoutPanel(array $layout, array $panels): array
    {
        $rows   = [];
        $hidden = [];
        foreach ($layout as $key => $l) {
            // Listenzeilen und Sätze mit Werten übersetzt die Konsole nicht — hier selbst (Store-Punkt 25).
            $name = RoboHubText::t(self::robohubPanelName($panels[$key] ?? [], (string)$key));
            $rows[] = ['Key' => (string)$key, 'Panel' => $name, 'Opened' => $l['open'] === 'open', 'Closed' => $l['open'] === 'closed',
                'Hidden' => $l['open'] === 'hidden', 'Pos' => $l['pos']];
            if ($l['open'] === 'hidden') {
                $hidden[] = trim((string)preg_replace('/^[^\p{L}\p{N}]+/u', '', $name));
            }
        }
        $hiddenLine = $hidden
            ? [['type' => 'Label', 'caption' => RoboHubText::t('🙈 Hidden: %s — to show again, clear the "Hidden" checkbox. Hidden sections keep working, only the display is missing.', implode(', ', $hidden))]]
            : [];
        return [
            'type' => 'ExpansionPanel', 'expanded' => false,
            'caption' => RoboHubText::t('🪟  Form: layout%s', ($hidden ? RoboHubText::t(' (%s hidden)', count($hidden)) : '')),
            'items' => array_merge($hiddenLine, [
                ['type' => 'Label', 'caption' => 'Here you decide which sections are expanded when the form opens and in which order they appear. Symcon does not remember expanding and collapsing, so this setting applies every time the form opens. It takes effect after "Apply" the next time the form is opened.'],
                ['type' => 'Label', 'caption' => 'No checkbox means "default": as the module intends. The position is a number; with equal numbers the default order applies. "Hidden" removes a section from the display without it losing anything: its settings are kept and keep working. To show it again, clear the checkbox or click "Reset to default". If several checkboxes are set, "Hidden" wins over "Collapsed", which wins over "Expanded". The sections at the top (purpose, news, documentation) and at the bottom (feedback, about this module) stay where they are and cannot be hidden. Sections that currently have nothing to show (e.g. rooms without a map) only appear in the list once they exist.'],
                [
                    'type' => 'List', 'name' => 'FormLayout', 'caption' => 'Sections', 'rowCount' => count($rows), 'add' => false, 'delete' => false,
                    'loadValuesFromConfiguration' => false,
                    'values' => $rows,
                    'columns' => [
                        ['caption' => 'Section', 'name' => 'Panel', 'width' => 'auto', 'add' => ''],
                        ['caption' => 'Key', 'name' => 'Key', 'width' => '0px', 'visible' => false, 'add' => '', 'save' => true],
                        ['caption' => 'Expanded', 'name' => 'Opened', 'width' => '110px', 'add' => false, 'edit' => ['type' => 'CheckBox']],
                        ['caption' => 'Collapsed', 'name' => 'Closed', 'width' => '110px', 'add' => false, 'edit' => ['type' => 'CheckBox']],
                        ['caption' => '🙈 Hidden', 'name' => 'Hidden', 'width' => '130px', 'add' => false, 'edit' => ['type' => 'CheckBox']],
                        ['caption' => 'Position', 'name' => 'Pos', 'width' => '100px', 'add' => 1, 'edit' => ['type' => 'NumberSpinner', 'minimum' => 1, 'maximum' => 99]],
                    ],
                ],
                ['type' => 'Button', 'caption' => '↩️ Reset to default', 'onClick' => 'echo ' . $this->robohubModulePrefix() . '_ResetFormLayout($id);'],
            ]),
        ];
    }

    /** Setzt Aufklapp-Zustand und Reihenfolge der Fachpanels im offenen Formular auf den Standard (gilt nach „Übernehmen"). */
    public function ResetFormLayout(): string
    {
        $rows = [];
        $i = 0;
        foreach (array_filter($this->robohubFachpanels()) as $key => $panel) {
            $rows[] = ['Key' => (string)$key, 'Panel' => self::robohubPanelName($panel, (string)$key), 'Opened' => false, 'Closed' => false, 'Hidden' => false, 'Pos' => ++$i];
        }
        $this->UpdateFormField('FormLayout', 'values', (string)json_encode($rows, JSON_UNESCAPED_UNICODE));
        return RoboHubText::t('ℹ️ Reset to default. Click "Apply" below to save.');
    }
}
