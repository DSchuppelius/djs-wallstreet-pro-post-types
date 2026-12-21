# Mediathek

Die Mediathek sammelt Videos, Tonaufnahmen und Playlists, die auf der Website vorgestellt werden. Geschrieben wird ein
Eintrag wie ein Beitrag: die Adresse des Videos in eine eigene Zeile, darunter auf Wunsch ein paar Sätze. Laufzeit, Sender
und den Tag, bis zu dem es das Video gibt, holt die Website selbst – und sie merkt, wenn ein Video verschwindet.

Voraussetzung: DJS-Wallstreet-Pro ab 3.70.0 (gestaltet Übersicht, Arten und Einträge) und DJS-Wallstreet-Pro Extensions ab
1.28.0 (Laufzeit, Sender, Frist, Prüfung). Für weitere Sprachen DJS-Wallstreet-Pro Multilingual ab 0.13.0.

## Einrichten

1. Plugins und Theme zusammen einspielen.
2. **Werkzeuge > Videos prüfen** auf jeder Website einmal durchlaufen lassen. Danach kennt jeder Beitrag Laufzeit, Sender
   und Frist seines Videos. Später geschieht das im Hintergrund, zweimal am Tag für einen Teil der Videos.
3. **Mediathek > Einstellungen:** Titel, Einleitung, Ansicht; je Art eine Seite mit eigenem Titel und eigener Einleitung;
   unter „Arten erkennen“ die eigenen Kanäle (siehe unten).
4. Auf der Hauptseite des Netzwerks „Die Einträge aller Websites des Netzwerks“ wählen, wenn sie alles zeigen soll. Danach
   führen die Brotkrümel der anderen Websites dorthin, bis man es dort abschaltet.
5. **Mediathek > Beiträge übernehmen** (siehe unten).
6. Themen unter **Mediathek > Themen** ein Symbol geben und, wo nötig, eine Art (siehe unten).
7. Tondateien, die noch in keinem Beitrag stehen: **Mediathek > Dateien finden** (siehe unten).
8. Die Übersicht (`/mediathek/`) ins Menü aufnehmen, auf Wunsch auch die Seiten der Arten. Ohne einen einzigen Eintrag
   antwortet sie mit 404.

## Arten

Jeder Eintrag gehört zu einer von fünf Arten. Jede Art hat ihre eigene Seite unter der Übersicht; oben auf jeder Seite steht
die Leiste mit den Arten. Eine Art ohne Einträge fehlt in der Leiste, ihre Seite antwortet mit 404.

| Art | Adresse | Was dort steht |
| --- | --- | --- |
| Sendungen | `/mediathek/` | Dokus, Wissen, Satire – mit Regal, Abendprogramm und Katalog |
| Filmtipps | `/mediathek/filmtipps/` | eine Wand aus Plakaten, nach Thema getrennt; Antippen zeigt Text und Trailer |
| Eigene Videos | `/mediathek/eigene-videos/` | ein Filmstreifen mit Ort und Datum; eigene Dateien laufen ohne Einwilligung |
| Musik | `/mediathek/musik/` | Kisten je Thema, darin die Playlists als Rücken; die gewählte liegt oben auf |
| Geräusche | `/mediathek/geraeusche/` | Kacheln zum Anhören, Zitate aus Film und Fernsehen als eigenes Brett |

Die Kurznamen der Adressen stehen in den Einstellungen unter „Adressen“.

Woran die Website die Art erkennt, in dieser Reihenfolge:

1. Feld **Art** am Eintrag (Kasten „Video oder Aufnahme“). Leer heißt automatisch.
2. **Art des Themas** (Mediathek > Themen > bearbeiten). Sie gilt auch für alle Unterthemen. Ohne Angabe gelten für die
   Kurznamen `filme` → Filmtipps und `tv`, `sfx`, `ausschnitt` → Zitate; „Automatisch“ hebt das für ein Thema auf.
3. **Playlist** eines Musikdienstes (Spotify) oder Schlagwort `musik` → Musik. Andere Schlagwörter: Einstellung „Musik
   erkennen an“. Schlagwörter haben nur übernommene Beiträge – sie behalten die ihres Beitrags; einem neuen Eintrag gibt
   das Feld „Art“ die Musik.
4. **Tonaufnahme** → Geräusche.
5. **Eigene Videodatei** oder Video eines Kanals aus der Einstellung „Meine Kanäle“ → Eigene Videos.
6. Alles andere → Sendungen.

### Zitate aus Film und Fernsehen

Zitate sind Geräusche in einem Thema der Art „Zitate aus Film und Fernsehen“. Sie stehen auf der Seite der Geräusche als
eigenes Brett, jedes mit seinem Film oder seiner Serie. Die gehört ins Feld „Sender oder Reihe“; fehlt sie, meldet die
Spalte „Fehlt noch“ „Film oder Serie“. Wie alle Geräusche gibt es Zitate nur zum Anhören, nicht zum Herunterladen.

### Einträge ohne Video

Ein Eintrag ohne Video, Aufnahme und Playlist (etwa ein Verweis auf eine Website) steht in keiner Übersicht. „Fehlt noch“
nennt „Video oder Aufnahme“. Solche Einträge stammen meist aus „Beiträge übernehmen“ und lassen sich dort im Reiter „Schon
übernommen“ zurückstellen.

### Andere Websites des Netzwerks

Unter „Arten erkennen > Aus dem Netzwerk“ stehen Kurznamen von Themen anderer Websites, z. B. `mit-dem-rad`. Ihre Einträge
erscheinen dann auch hier – mit der Adresse ihrer Website und einem Hinweis, woher sie kommen. Gepflegt werden sie nur dort.
Beispiel: Die Fahrrad-Playlists bleiben auf daniel-schuppelius.de; my-velo.net trägt `mit-dem-rad` ein und zeigt sie unter Musik.

## Ansichten der Sendungen

| Ansicht | Was sie zeigt |
| --- | --- |
| Regal | ein Brett je Thema, jedes Video ein Rücken: je dicker, desto länger. Antippen zeigt die Hülle. Die vier Themen mit den meisten Videos zuerst, die übrigen auf Wunsch |
| Abendprogramm | Videos, die zusammen in die verfügbare Zeit passen; jeden Tag ein anderer Vorschlag |
| Katalog | alle Videos als Liste mit Suche, Laufzeit, Thema und Sender |

Welche zuerst aufgeht, steht in den Einstellungen. Nicht ins Abendprogramm kommen Videos unter acht Minuten und Themen, die
in den Einstellungen ausgenommen sind (Kurznamen, z. B. `filme` für Trailer).

Die Farbe eines Videos steht für Sender oder Reihe, der Kreis für die Laufzeit: einmal herum ist eine Stunde.
Vorschaubilder der Anbieter zeigt die Mediathek nicht – sie kämen von deren Servern.

„Merken“ und „Gesehen“ bleiben im Browser des Besuchers und werden nicht übertragen. Ein Browser hält sie je Domain getrennt:
Was jemand auf einer Website des Netzwerks merkt, steht auf einer anderen Domain nicht. In jeder Sprache einer Website gelten
sie gleich.

## Einen Eintrag schreiben

| Im Beitrag | Auf der Seite |
| --- | --- |
| Adresse eines Videos in einer eigenen Zeile oder als Block | Player, der erst nach der Einwilligung lädt |
| eigene Datei (Block „Video“ oder „Audio“) | Player ohne Einwilligung; eine Aufnahme erscheint auf der Seite der Geräusche |
| Playlist von Spotify (Einbettung oder Link) | Player, der erst nach der Einwilligung lädt; erscheint unter Musik |
| Textauszug | Kurztext in Hülle und Katalog; ohne ihn gilt der Anfang des Textes, sonst der Kurztext des Anbieters |

Felder im Kasten „Video oder Aufnahme“ – nur nötig, wenn eine Angabe fehlt oder nicht stimmt:

| Feld | Was hineingehört |
| --- | --- |
| Art | nur, wenn die erkannte nicht stimmt (siehe „Arten“) |
| Laufzeit in Minuten | z. B. für Videos von Facebook, die keine Laufzeit nennen |
| Sender oder Reihe | gibt dem Video seine Farbe; bei einem Zitat der Film oder die Serie |
| Abrufbar bis | letzter Tag; danach gilt das Video als verschwunden |
| Ort | wo gefilmt oder aufgenommen; steht bei eigenen Videos und Aufnahmen |
| Suchbegriffe | weitere Wörter, stehen nicht auf der Seite |

Die Liste der Einträge zeigt in der Spalte „Fehlt noch“, wo ein Video, eine Adresse, eine Laufzeit, ein Thema oder bei
einem Zitat der Film fehlt. Die Spalte davor nennt die Art.

## Wenn ein Video verschwindet

- Die Übersicht zeigt es nicht mehr. Im Regal bleibt eine Lücke mit der Zahl der verschwundenen Videos, der Katalog nennt sie auf
  Wunsch.
- Seine Seite bleibt erreichbar, sagt, dass es das Video nicht mehr gibt, und schlägt ähnliche vor.
- **Werkzeuge > Videos prüfen** listet alle verschwundenen Videos mit fertiger Suche beim Sender, bei YouTube und bei Facebook.
  Gefunden? Neue Adresse einfügen, speichern, fertig. „Neue Adresse gefunden“ zeigt, was der Hintergrund selbst gefunden hat,
  „Läuft bald ab“ die Videos, deren Frist in den nächsten vier Wochen endet.
- Bei einer Adresse von Facebook erscheint darunter ein Feld für die Laufzeit: Facebook gibt sie nicht weiter, und ohne sie kommt
  ein Video nicht ins Abendprogramm. Ob es ein Video dort noch gibt, prüft das Plugin nicht, automatische Abfragen sind untersagt.
- „Bei Facebook“ listet alle Videos von dort, auch die schon eingebundenen. Meldet der Player auf der Seite, dass sich ein Video nicht
  einbetten lässt, dort „Einbetten gesperrt“ ankreuzen: Besucher bekommen dann einen Link zu Facebook statt des leeren Players.

## Vorhandene Beiträge übernehmen

**Mediathek > Beiträge übernehmen** schlägt Beiträge vor, die fast nur aus einem Video oder einer Aufnahme bestehen. Das Thema
kommt aus der Kategorie, bei Beiträgen direkt unter „Wissen“ aus den Schlagwörtern; es lässt sich vorher ändern.

- Der Beitrag wird umgeschrieben, nicht kopiert: ID, Inhalt, Kommentare, Bilder, Versionen, Kategorien bleiben.
- Die alte Adresse leitet weiter (301).
- Auch Beiträge, deren Video es nicht mehr gibt, kann man übernehmen. Sie behalten ihre Seite.
- Bei vielen Beiträgen geht es in Schritten zu 100.
- **Zurück:** Reiter „Schon übernommen“. Der Beitrag bekommt seine alte Adresse wieder, der Inhalt bleibt.

Übernommene Beiträge erscheinen nicht mehr im Blog und in ihren Kategorien.

Vorgeschlagen werden auch Playlists von Spotify; ihre Themen kommen aus den Kategorien (z. B. „Mit dem Rad > Lounge 4
Biking“).

### Tonaufnahmen

Ihre Seite liegt unter `/mediathek/geraeusche/`. Die Wellenform berechnet der Browser, einmal je Datei:

- „Dateien finden“ gibt sie dem neuen Eintrag gleich mit.
- Was noch fehlt, holt ein Besuch der Liste der Einträge (oder von „Beiträge übernehmen“) nach. Oben zählt ein Hinweis
  mit; die Seite so lange offen lassen. Wer sie vorher verlässt, macht beim nächsten Mal dort weiter.
- Dateien, die fehlen oder die der Browser nicht lesen kann, nennt der Hinweis. Ihre Balken bleiben gleich hoch.

## Dateien finden

**Mediathek > Dateien finden** sucht im Ordner `uploads` dieser Website nach Tondateien (mp3, m4a, ogg, wav, flac), auch
nach solchen, die WordPress nie erfasst hat – etwa per FTP hochgeladene. Die Ordner der anderen Websites des Netzwerks und
Zwischenspeicher bleiben außen vor.

- Beim ersten Öffnen sucht die Seite selbst, danach mit „Neu suchen“. Das Ergebnis bleibt bis zur nächsten Suche.
- Oben stehen die Dateien ohne Eintrag, 100 je Seite. Dateien, die schon in einem Beitrag oder Eintrag stehen, sind
  ausgeblendet; Dateien in gewöhnlichen Beiträgen gehören zu „Beiträge übernehmen“.
- Jede Datei lässt sich anhören; Wellenform und Länge berechnet der Browser, sobald die Zeile zu sehen ist. Beim Anlegen
  geht die Wellenform mit.
- Der Titel ist aus den Angaben in der Datei oder aus dem Dateinamen vorgeschlagen. Thema je Datei oder für alle gewählten
  auf einmal.
- „Gewählte Dateien als Entwurf anlegen“: Die Datei kommt in die Medien – an ihrem Ort, nichts wird kopiert oder
  verschoben – und wird ein Eintrag als Entwurf mit dem Block „Audio“. Veröffentlicht wird nichts von selbst.
- Bei Zitaten danach am Eintrag den Film oder die Serie eintragen.

### Websites mit weiteren Sprachen

Ab DJS-Wallstreet-Pro Multilingual 0.13.0 kommt die Übersetzung eines Beitrags mit.

1. Zuerst unter **Einstellungen > Sprachen** (oder in der Netzwerkverwaltung) den Inhaltstyp „Mediathek“ anhaken. Fehlt
   er, weist die Seite „Beiträge übernehmen“ darauf hin.
2. Dann übernehmen. Auch die alten Adressen der weiteren Sprachen leiten weiter.

Wird ein Video durch eine neue Adresse ersetzt, gilt sie in jeder Sprache.
