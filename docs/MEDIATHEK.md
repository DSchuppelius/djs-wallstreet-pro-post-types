# Mediathek

Die Mediathek sammelt Videos und Tonaufnahmen, die auf der Website vorgestellt werden. Geschrieben wird ein Eintrag wie
ein Beitrag: die Adresse des Videos in eine eigene Zeile, darunter auf Wunsch ein paar Sätze. Laufzeit, Sender und den Tag, bis
zu dem es das Video gibt, holt die Website selbst – und sie merkt, wenn ein Video verschwindet.

Voraussetzung: DJS-Wallstreet-Pro ab 3.66.0 (gestaltet Übersicht und Einträge) und DJS-Wallstreet-Pro Extensions ab
1.28.0 (Laufzeit, Sender, Frist, Prüfung). Für weitere Sprachen DJS-Wallstreet-Pro Multilingual ab 0.13.0.

## Einrichten

1. Plugins und Theme zusammen einspielen.
2. **Werkzeuge > Videos prüfen** auf jeder Website einmal durchlaufen lassen. Danach kennt jeder Beitrag Laufzeit, Sender
   und Frist seines Videos. Später geschieht das im Hintergrund, zweimal am Tag für einen Teil der Videos.
3. **Mediathek > Einstellungen:** Titel, Einleitung, Ansicht, Seite mit den Aufnahmen.
4. Auf der Hauptseite des Netzwerks „Die Einträge aller Websites des Netzwerks“ wählen, wenn sie alles zeigen soll. Danach
   führen die Brotkrümel der anderen Websites dorthin, bis man es dort abschaltet.
5. **Mediathek > Beiträge übernehmen** (siehe unten).
6. Themen unter **Mediathek > Themen** ein Symbol geben.
7. Die Übersicht (`/mediathek/`) ins Menü aufnehmen. Ohne einen einzigen Eintrag antwortet sie mit 404.

## Ansichten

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
| Textauszug | Kurztext in Hülle und Katalog; ohne ihn gilt der Anfang des Textes, sonst der Kurztext des Anbieters |

Felder im Kasten „Video oder Aufnahme“ – nur nötig, wenn eine Angabe fehlt oder nicht stimmt:

| Feld | Was hineingehört |
| --- | --- |
| Laufzeit in Minuten | z. B. für Videos von Facebook, die keine Laufzeit nennen |
| Sender oder Reihe | gibt dem Video seine Farbe |
| Abrufbar bis | letzter Tag; danach gilt das Video als verschwunden |
| Suchbegriffe | weitere Wörter, stehen nicht auf der Seite |

Die Liste der Einträge zeigt in der Spalte „Fehlt noch“, wo eine Adresse, eine Laufzeit oder ein Thema fehlt.

## Wenn ein Video verschwindet

- Die Übersicht zeigt es nicht mehr. Im Regal bleibt eine Lücke mit der Zahl der verschwundenen Videos, der Katalog nennt sie auf
  Wunsch.
- Seine Seite bleibt erreichbar, sagt, dass es das Video nicht mehr gibt, und schlägt ähnliche vor.
- **Werkzeuge > Videos prüfen** listet alle verschwundenen Videos mit fertiger Suche beim Sender und bei YouTube. Gefunden?
  Neue Adresse einfügen, speichern, fertig. Oben stehen die, deren Frist in den nächsten vier Wochen endet.

## Vorhandene Beiträge übernehmen

**Mediathek > Beiträge übernehmen** schlägt Beiträge vor, die fast nur aus einem Video oder einer Aufnahme bestehen. Das Thema
kommt aus der Kategorie, bei Beiträgen direkt unter „Wissen“ aus den Schlagwörtern; es lässt sich vorher ändern.

- Der Beitrag wird umgeschrieben, nicht kopiert: ID, Inhalt, Kommentare, Bilder, Versionen, Kategorien bleiben.
- Die alte Adresse leitet weiter (301).
- Auch Beiträge, deren Video es nicht mehr gibt, kann man übernehmen. Sie behalten ihre Seite.
- Bei vielen Beiträgen geht es in Schritten zu 100.
- **Zurück:** Reiter „Schon übernommen“. Der Beitrag bekommt seine alte Adresse wieder, der Inhalt bleibt.

Übernommene Beiträge erscheinen nicht mehr im Blog und in ihren Kategorien.

Nicht vorgeschlagen werden Tonaufnahmen mit dem Schlagwort `wav` und Wiedergabelisten anderer Dienste.

### Tonaufnahmen

Ihre Seite liegt unter `/mediathek/geraeusche/`. Die Wellenform berechnet der Browser, sobald man in der Verwaltung die
Liste der Einträge oder „Beiträge übernehmen“ öffnet – einmal je Datei. Bis dahin sind die Balken gleich hoch.

### Websites mit weiteren Sprachen

Ab DJS-Wallstreet-Pro Multilingual 0.13.0 kommt die Übersetzung eines Beitrags mit.

1. Zuerst unter **Einstellungen > Sprachen** (oder in der Netzwerkverwaltung) den Inhaltstyp „Mediathek“ anhaken. Fehlt
   er, weist die Seite „Beiträge übernehmen“ darauf hin.
2. Dann übernehmen. Auch die alten Adressen der weiteren Sprachen leiten weiter.

Wird ein Video durch eine neue Adresse ersetzt, gilt sie in jeder Sprache.
