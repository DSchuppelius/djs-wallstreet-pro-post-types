# Ratgeber

Ein Ratgeber ist eine Anleitung zum Abhaken. Geschrieben wird er wie ein normaler Beitrag; die Seite macht aus den
Zwischenüberschriften Schritte, klappt passende Tools beim Schritt auf und merkt sich Haken und Werte im
Browser des Besuchers.

Voraussetzung: DJS-Wallstreet-Pro ab 3.65.0. Das Theme gestaltet Übersicht und Ratgeber.

## Einrichten

1. Plugin und Theme zusammen einspielen.
2. **Ratgeber > Einstellungen** auf jeder Website: Titel, Einleitung, Ansicht (Strecke oder Werkbank), Kasten
   „Hängt es irgendwo?“ mit der Adresse, unter der man um Hilfe bitten kann.
3. Auf der Hauptseite des Netzwerks „Die Einträge aller Websites des Netzwerks“ wählen. Danach führen die
   Brotkrümel der anderen Websites dorthin, bis man es dort abschaltet.
4. Die Übersicht (`/ratgeber/`) ins Menü aufnehmen. Ohne einen einzigen Ratgeber antwortet sie mit 404.
5. Bereichen unter **Ratgeber > Bereiche** ein Symbol geben. Gleicher Kurzname auf zwei Websites heißt:
   derselbe Bereich.

## Schreiben

| Im Beitrag | Auf der Seite |
| --- | --- |
| Zwischenüberschrift | ein Schritt. Nummern davor („1.“, „Schritt 1:“) fallen weg, die Seite zählt selbst |
| Überschrift „Das brauchst du“, „Werkzeug“, „Material“, „Voraussetzungen“ vor dem ersten Schritt | Kasten mit allem, was bereitliegen soll; auf dem Laufzettel zum Abhaken |
| Überschrift „Fazit“, „Häufige Fragen“, „Hintergrund“ … | kein Schritt, sondern Text davor oder danach |
| ein Bild im Schritt | steht neben dem Text; mehrere bleiben, wo sie sind |
| Absatz nur mit dem Link auf ein Tool der Toolbox | Knopf, der das Tool im Schritt aufklappt |
| Link auf ein Tool mitten im Satz | bleibt ein Link, dazu kommt der Knopf |
| Absatz „Notieren: …“ | Felder zum Ausfüllen, gesammelt auf dem Merkzettel |
| Befehl als Code-Block | mit Knopf „Kopieren“ |

**Werte zum Notieren** stehen mit Semikolon getrennt in einem Absatz. In Klammern dahinter lässt sich die Art angeben:

    Notieren: Neue IP-Adresse; Gültig bis (Datum); Länge in Metern (Zahl); Schema (T568A / T568B)

**Welche Überschriften Schritte sind**, erkennt die Seite selbst: Gibt es nummerierte, sind es diese, sonst die oberste
Ebene, die mindestens zweimal vorkommt. Beim Bearbeiten zeigt der Kasten „Ratgeber“ nach dem Speichern, was erkannt
wurde. Passt es nicht:

- Eine einzelne Überschrift ist kein Schritt: im Block-Editor unter „Erweitert“ die CSS-Klasse `no-step` eintragen.
- Die falsche Ebene: im Kasten „Ratgeber“ bei „Schritte sind“ H2, H3 oder H4 wählen.

Stehen H2 über mehreren H3-Schritten, werden die H2 zu Teilen des Ratgebers.

| Feld | Was hineingehört |
| --- | --- |
| Dauer in Minuten | wie lange alles zusammen dauert; leer: keine Angabe |
| Stand | Tag der letzten Prüfung; leer gilt der Tag der letzten Änderung |
| Suchbegriffe | weitere Wörter, stehen nicht auf der Seite |

## Ansichten

- **Strecke:** alle Schritte untereinander an einer Linie, daneben Fortschritt und Merkzettel.
- **Werkbank:** immer ein Schritt, dafür groß – für das Telefon neben der Arbeit.
- **Laufzettel:** alle Schritte zum Ausdrucken, mit Kästchen, Feldern und einem QR-Code zurück zur Seite. Schon
  gesetzte Haken und Werte werden mitgedruckt. Der Text steht ganz da, auch Hinweise (Zitat) und Befehle bis 15 Zeilen;
  Bilder, Tabellen, Tools und längere Auflistungen bleiben auf der Seite.

Haken und Werte liegen nur im Browser des Besuchers (`localStorage`) und werden nicht übertragen. „Weitermachen“ in der
Übersicht zeigt angefangene Ratgeber derselben Domain – was jemand auf einer anderen Domain des Netzwerks
angefangen hat, darf der Browser dort nicht lesen.

## Vorhandene Beiträge übernehmen

**Ratgeber > Beiträge übernehmen** schlägt Beiträge vor, die nach einer Anleitung aussehen; mit Kategorie oder Suchwort
erscheinen alle passenden. Die Liste zeigt vorher alte und neue Adresse und die erkannten Schritte.

- Der Beitrag wird umgeschrieben, nicht kopiert: ID, Inhalt, Kommentare, Bilder, Versionen, Kategorien bleiben.
- Die alte Adresse leitet weiter (301), auch ihre Kommentarseiten und ihr Feed.
- **Zurück:** Reiter „Schon übernommen“. Der Beitrag bekommt seine alte Adresse wieder, der Inhalt bleibt.

Übernommene Beiträge erscheinen nicht mehr im Blog und in ihren Kategorien.

### Websites mit weiteren Sprachen

Ab DJS-Wallstreet-Pro Multilingual 0.12.0 kommt die Übersetzung eines Beitrags mit.

1. Zuerst unter **Einstellungen > Sprachen** (oder in der Netzwerkverwaltung) den Inhaltstyp „Ratgeber“ anhaken. Fehlt
   er, weist die Seite „Beiträge übernehmen“ darauf hin.
2. Dann übernehmen. Auch die alten Adressen der weiteren Sprachen leiten weiter.

Was ein Schritt ist, entscheidet der Text der Hauptsprache – eine übersetzte Überschrift kann keinen hinzufügen. Haken
und Werte gelten in jeder Sprache.
