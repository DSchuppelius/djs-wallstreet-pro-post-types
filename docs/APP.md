# Web-App

Die Website lässt sich wie eine App installieren: Sie startet ohne Browserleiste direkt in der
Toolbox. Außerdem können Besucher Seiten für unterwegs ohne Netz speichern – die Startseite der
Toolbox, ihre gemerkten Tools und jede Seite, die sie danach öffnen. Die Rechner rechnen im
Browser, deshalb funktionieren gespeicherte Tools offline vollständig.

Einstellungen unter **Toolbox > Einstellungen > Web-App**: abschalten, Name und Kurzname, Symbol,
Farben (siehe [Symbol und Farben](#symbol-und-farben)).

## Was wann auf dem Gerät landet

Bevor jemand die App installiert oder im Fenster „Als App nutzen“ **Offline speichern** einschaltet,
legt die Website nichts auf dem Gerät ab. Der Kopf jeder Seite verweist nur auf das Manifest. Das
ist eine Beschreibung der App, kein Speicher.

| Auslöser | Folge |
| --- | --- |
| „Offline speichern“ eingeschaltet | Service Worker startet, speichert die offene Seite, Start- und Ersatzseite, die gemerkten Tools |
| App installiert (Dialog des Browsers) | wie „Offline speichern“ |
| App installiert geöffnet | wie „Offline speichern“, außer jemand hat es dort ausgeschaltet |
| „Gespeicherte Seiten löschen“ | Speicher geleert, Service Worker abgemeldet, bleibt aus (auch in der App) |

An den Betreiber wird dabei nichts übertragen; die Seiten kommen auf demselben Weg wie beim Lesen.
Weil das Speichern nur auf ausdrücklichen Wunsch beginnt, braucht es nach unserer Einschätzung keine Einwilligung über den
Cookie-Hinweis (§ 25 Abs. 2 Nr. 2 TDDDG: unbedingt erforderlich für einen ausdrücklich gewünschten Dienst).

## Bausteine

| Datei | Aufgabe |
| --- | --- |
| `functions/tools/app.php` | Adressen, Kopf der Seiten, Einstellungen des Service Workers, Ersatzseite |
| `functions/tools/class-tool-app.php` | Manifest bauen, Service Worker zusammensetzen – ohne WordPress, getestet |
| `assets/js/djs-app-sw.js` | der Service Worker |
| `assets/js/djs-app.js` | startet den Service Worker, installiert, Schnittstelle `window.djsApp` für das Theme |
| `assets/js/admin/app-icon.js` | Einstellungen: Vorschau des Symbols, baut beim Speichern die Größen |

Vier Adressen, alle an der Startadresse der Website (unter jeder anderen bleibt der Parameter ohne Wirkung):

- `?djs_app=manifest` – Manifest in der Sprache der Adresse
- `?djs_app=sw` – Service Worker, immer an der Wurzel der Website
- `?djs_app=offline` – Ersatzseite für Seiten, die ohne Netz noch nicht gespeichert sind; sie listet, was gespeichert ist
- `?djs_app=icon&icon=<Name>&v=<Fassung>` – ein Symbol der App als PNG (siehe unten)

Keine Umschreiberegeln, keine Dateien an der Wurzel: Die Adressen gehen durch jeden Webserver und
jeden Seiten-Cache (der Parameter schließt das Zwischenspeichern aus, zusätzlich `DONOTCACHEPAGE`).

## Symbol und Farben

**Symbol der App:** ein beliebiges Bild der Mediathek, auch ein SVG. Beim Speichern zeichnet der Browser
daraus die Größen, die die Geräte brauchen (`DJS_Tool_App::ICONS`), und schickt sie als PNG mit:

| Name | Kante | für | Inhalt |
| --- | --- | --- | --- |
| `any-192`, `any-512` | 192, 512 | Computer, Liste der Apps | das Bild eingepasst, ohne Hintergrund |
| `maskable-512` | 512 | Android (Kreis, Tropfen, Quadrat …) | auf dem Hintergrund des Symbols |
| `apple-180` | 180 | iPhone, iPad (`apple-touch-icon`) | wie `maskable`; durchsichtige Stellen zeigten sie schwarz |

- *Hintergrund des Symbols:* eigene Farbe, sonst der Hintergrund beim Start, sonst Weiß.
- *Größe im Symbol:* „Automatisch“ misst das Bild. Ohne durchsichtige Stelle reicht es bis an den Rand
  (ein Querformat mit dem Hintergrund oben und unten), sonst bis an den sicheren Bereich von Android – einen
  Kreis mit 80 % der Kante: Ein rundes Logo füllt dann 80 %, ein eckiges bis in die Ecken entsprechend weniger.
  Fest wählbar sind 100 % bis 60 %.

Gebaut wird im Browser, weil er jedes Bild der Mediathek zeichnen kann, auch SVG (PHP bräuchte dafür
Imagick mit SVG-Unterstützung). Der Server prüft jedes PNG (Signatur, Typ und Kante über
`getimagesizefromstring`, höchstens 1 MiB) und nimmt nur einen vollständigen Satz; sonst bleibt der alte,
und die Seite meldet es. Gespeichert wird der Satz in der Option `djs_app_icons` (nicht automatisch geladen):
Fassung, Quelle, Signatur und die Bilder als Base64. Keine Dateien im Upload-Verzeichnis – dort würden
Bildoptimierer (WebP Express) sie umwandeln oder ersetzen. Die Adresse trägt die Fassung; passt sie,
darf der Browser das Bild ein Jahr behalten (`immutable`), sonst fünf Minuten.

Die Signatur (Verfahren, Bild, Adresse, Hintergrund, Größe) steht beim Satz. Gleicht sie beim Speichern
der aktuellen, baut die Seite nichts neu. Bild entfernen löscht den Satz.

Ohne eigenes Symbol gilt das Website-Icon (Customizer > Website-Informationen), ohne eines das Symbol des
Plugins (`assets/images/app/`, Quelle `icon.svg` / `icon-maskable.svg`). Ein SVG als Website-Icon steht im
Manifest mit `"sizes": "any"`. Als `apple-touch-icon` kann es WordPress zwar ausgeben, iPhone und iPad zeigen
es aber nicht – die Einstellungsseite weist darauf hin. Mit eigenem Symbol ersetzt das Plugin WordPress'
`apple-touch-icon` durch `apple-180` (Filter `site_icon_meta_tags`).

**Farben:** *Farbe der Leiste* (`theme_color`) und *Hintergrund beim Start* (`background_color`) gelten vor
den Werten des Themes aus `djs_app_site`; leer bleibt es bei denen des Themes.

## Was der Service Worker speichert

- **Seiten:** zuerst das Netz. Antwortet es nicht binnen 4 Sekunden oder mit einem Serverfehler und
  liegt eine gespeicherte Fassung vor, kommt diese; die Antwort des Netzes ersetzt sie im Hintergrund.
  Ohne Netz und ohne Fassung: die Ersatzseite der Sprache.
- **Dateien** (CSS, Skripte, Schriften, Bilder): die gespeicherte Fassung sofort, im Hintergrund die neue.
  Fremde Herkunft nur für Skripte, Stile und Schriften (Bibliotheken der Tools), keine Bilder.
- **Daten:** REST-Routen aus dem Filter `djs_app_data` (das Theme meldet den Katalog der Suche) –
  zuerst das Netz, ohne Netz gespeichert.
- **Nie:** alles außer GET, Backend, Anmeldung, übriges REST, AJAX, Suche, Vorschau, Feeds, Fehlerseiten,
  Umleitungen und Seiten mit dem Header `X-DJS-App-Cache: no`. Den setzt das Plugin für Angemeldete,
  Vorschau, Suche, 404, passwortgeschützte Beiträge, Warenkorb, Kasse und Konto (Filter `djs_app_private`).
  Er gilt auch hinter einem Seiten-Cache: Der liefert nur Seiten für Besucher ohne Anmeldung aus.
  `Cache-Control` taugt dafür nicht – die Live-Seite schickt `no-store` auf jeder Seite.

Drei Speicher je Website (`djs-app:<Pfad>:pinned|pages|assets:1`), dazu `meta:1` mit der
Content-Security-Policy des Service Workers:

- **pinned** – Start- und Ersatzseite je Sprache („base“) und gemerkte Tools („pin“). Bleiben.
  Gemerkte holt der Service Worker neu, wenn sie älter als einen Tag sind.
- **pages** – besuchte Seiten, die ältesten fallen nach 60 heraus.
- **assets** – Dateien, die ältesten fallen nach 400 heraus.

Gespeicherte Seiten holt der Service Worker **ohne Anmeldung** (`credentials: "omit"`), auch wenn
gerade jemand angemeldet ist: im Speicher liegt immer die Fassung für alle Besucher.

## Content-Security-Policy

Schickt der Server eine Content-Security-Policy, muss sie drei Dinge erlauben – sonst scheitert die
App, ohne dass die Seite selbst etwas falsch macht:

| Direktive (sonst) | prüft | ohne `'self'` |
| --- | --- | --- |
| `worker-src` (`child-src`, `script-src`, `default-src`) | Anmelden des Service Workers | „Offline speichern“ scheitert, das Fenster sagt „Diese Website lässt das Speichern auf diesem Gerät zurzeit nicht zu“ |
| `manifest-src` (`default-src`) | Laden des Manifests | Browser bieten keine Installation an |
| `connect-src` (`default-src`) | Abrufe des Service Workers | er installiert sich nicht |

Mit `default-src 'none'` also ausdrücklich `worker-src 'self'` und `manifest-src 'self'` setzen
(vorhandene Quellen wie `blob:` bleiben). **Werkzeuge > Website-Zustand** prüft das je Website des
Netzwerks: Der Eintrag „Web-App und Content-Security-Policy“ ruft Startseite und Service Worker ab und
nennt, was fehlt – die Kopfzeile setzt oft erst der Webserver, PHP sieht sie nicht.

Fremde Dateien: Der Service Worker unterliegt der Richtlinie, mit der *sein* Skript kam, und dort
zählt für jeden Abruf `connect-src` – nicht `script-src`, `style-src` oder `font-src` wie für die Seite.
Er liest die Richtlinie bei der Installation, legt sie im Speicher `meta` ab und fängt nur ab, was er
selbst holen darf. Alles andere lädt die Seite wie ohne App; offline fehlt es dann. Wer eine fremde
Bibliothek offline braucht, nimmt ihren Server in `connect-src` auf.

## Mehrsprachigkeit und Netzwerk

- Sprache im Verzeichnis (`/en/`): ein Service Worker an der Wurzel für alle Sprachen. Manifest und
  Ersatzseite je Sprache – das Multilingual-Plugin (ab 0.10.0) setzt die Startadresse der Sprache über
  `djs_app_language_base`. Die englische App ist eine eigene App (Kennung `/en/`).
- Sprache als Subdomain: eigene Herkunft, eigener Service Worker, eigene App.
- Netzwerk: jede Website ihre eigene App. Tools anderer Websites des Netzwerks liegen auf einer
  anderen Herkunft und lassen sich nicht offline speichern (die Toolbox listet sie trotzdem).

## Für Themes

Das Plugin zeigt selbst nichts an. `window.djsApp` (aus `djs-app.js`, im Kopf geladen):

| | |
| --- | --- |
| `state` | `{ supported, standalone, installable, ios, offline, online }` |
| `install()` | Dialog des Browsers zum Installieren; wer installiert, speichert auch offline |
| `enable()` / `disable()` | Offline speichern ein / aus (aus löscht alles). Scheitert der Start, bleibt alles aus: `{ ok: false, error }` mit `"blocked"` (die Website verbietet den Service Worker), `"failed"` (er ließ sich nicht starten) oder `"unsupported"` |
| `pin(urls)` | vollständige Liste der gemerkten Seiten; fremde Herkunft wird übergangen |
| `status()` | `{ pages: [{ url, title, stored, pinned }], assets, bytes }` |

Jede Änderung meldet das Ereignis `djs-app:change` an `document`. Ohne Netz trägt `<html>` die Klasse
`djs-app-offline`, in der installierten App `djs-app-standalone`. Kann der Browser die App, trägt `<html>`
schon vor dem ersten Bild `djs-app-capable` (ab 1.27.4, gesetzt vom Inline-Skript im `<head>`).
DJS-Wallstreet-Pro (ab 3.41.0) baut daraus den Knopf „App & offline“, das Fenster „Als App nutzen“ und
den Hinweis ohne Netz; ab 3.60.1 steht der Knopf mit `djs-app-capable` vom ersten Bild an da.

Filter: `djs_app_enabled`, `djs_app_site` (Farben: `theme_color`, `background_color`; die Einstellungen gehen vor), `djs_app_manifest`,
`djs_app_icons`, `djs_app_start`, `djs_app_root`, `djs_app_language_base`, `djs_app_data`,
`djs_app_worker` (Grenzen, Wartezeit), `djs_app_private`.

## Abschalten und entfernen

Abschalten in den Einstellungen liefert unter `?djs_app=sw` einen Service Worker aus, der die Speicher
löscht und sich abmeldet – auf jedem Gerät beim nächsten Besuch (der Browser fragt höchstens stündlich
nach). **Vor dem Entfernen des Plugins erst abschalten** und ein paar Tage warten: Ohne Plugin liefert
die Adresse die Startseite statt eines Service Workers, der Browser behält dann den alten. Der fragt
zwar immer zuerst das Netz, Seiten bleiben also aktuell, aber sein Speicher bliebe liegen.

Nach dem Einschalten oder einem Update den Seiten-Cache leeren: Alte Seiten im Cache haben weder
den Verweis auf das Manifest noch den Knopf.

## Grenzen

- Safari auf iPhone und iPad installiert nur über „Teilen > Zum Home-Bildschirm“; das Fenster sagt es dort.
  Safari löscht den Speicher einer nicht installierten Website nach sieben Tagen ohne Besuch.
- Rechner, die ihre Daten von einem Server holen, funktionieren offline nur mit dem, was zuletzt kam.
- Firefox auf dem Desktop installiert keine Apps; offline speichern geht dort trotzdem.

## Tests

`node --test "tests/*.test.js"` (Service Worker mit nachgebautem Speicher und Netz, das Skript der Seite
mit nachgebautem Browser, das Symbol mit nachgebauter Leinwand: Größe, Hintergrund, Speichern) und
`php tests/tool-app.test.php` (Manifest, Zusammensetzen, Content-Security-Policy, Prüfung der Symbole).
