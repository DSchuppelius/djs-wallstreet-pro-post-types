# Fehler & Lösungen

Ein Eintrag beschreibt einen Fehler: was auf dem Bildschirm steht, woran es liegt und wie man ihn
behebt. Besucher fügen ihre Meldung ins Suchfeld ein und finden den passenden Eintrag.

Voraussetzung: DJS-Wallstreet-Pro ab 3.64.0. Das Theme gestaltet Übersicht und Eintrag.

## Einrichten

1. Plugin und Theme zusammen einspielen.
2. **Fehler & Lösungen > Einstellungen** auf jeder Website: Titel, Einleitung, Ansicht der Übersicht
   (Suchfeld oder Ereignisprotokoll), Adresse für „Klappt es nicht?“.
3. Auf der Hauptseite des Netzwerks „Die Einträge aller Websites des Netzwerks“ wählen. Danach führen
   die Brotkrümel der anderen Websites dorthin, bis man es dort abschaltet.
4. Die Übersicht (`/loesungen/`) ins Menü aufnehmen. Ohne einen einzigen Eintrag antwortet sie mit 404.
5. Systeme anlegen und ihnen unter **Fehler & Lösungen > Systeme** ein Symbol geben. Gleicher Kurzname
   auf zwei Websites heißt: dasselbe System.

## Ein Eintrag

| Feld | Was hineingehört |
| --- | --- |
| Fehlermeldung | der Wortlaut vom Bildschirm – danach wird gesucht |
| Fehlercode | `0x00000709`, `Ereignis 4012`, `ERR_…`; mehrere mit Komma, der erste wird gezeigt |
| Programm oder Dienst | Outlook, Druckwarteschlange … |
| Kurze Lösung | ein, zwei Sätze; steht farbig unter der Meldung und in der Übersicht |
| Ursache | warum es passiert |
| Inhalt | die Schritte, mit Listen, Befehlen und Bildern |
| Worauf achten? | Nebenwirkungen, Sicherung, Ausnahmen |
| Stand | Tag der letzten Prüfung; leer gilt der Tag der letzten Änderung |
| Herkunft | selbst gelöst oder nach einer Quelle, dann mit Name und Adresse |
| Passende Tools | Adressen aus der Toolbox; leer kommt bei bekannten Codes das Nachschlage-Tool |
| Suchbegriffe | weitere Wörter, stehen nicht auf der Seite |

Befehle zwischen `` `Backticks` `` erscheinen in allen Feldern als Code. HTML gilt dort nicht.

## Vorhandene Beiträge übernehmen

**Fehler & Lösungen > Beiträge übernehmen** schlägt Beiträge vor, die nach einer Fehlerbehebung
aussehen; mit Kategorie oder Suchwort erscheinen alle passenden. Vor dem Übernehmen zeigt die Liste alte und
neue Adresse und die erkannten Felder.

- Der Beitrag wird umgeschrieben, nicht kopiert: ID, Kommentare, Bilder, Versionen, Kategorien bleiben.
- Die alte Adresse leitet weiter (301), auch ihre Kommentarseiten und ihr Feed.
- Absätze mit „Meldung:“, „Ursache:“, „Lösung:“, „Hinweis:“ oder „Quelle:“ füllen die Felder. Ohne solche
  Absätze bleibt der Inhalt Zeichen für Zeichen; die Spalte „Fehlt noch“ zeigt, was nachzutragen ist.
- **Zurück:** Reiter „Schon übernommen“. Unveränderte Einträge bekommen ihren alten Inhalt wieder,
  bearbeitete behalten ihre Fassung, die Felder werden wieder zu Absätzen.

### Websites mit weiteren Sprachen

Ab DJS-Wallstreet-Pro Multilingual 0.11.0 kommt die Übersetzung eines Beitrags mit.

1. Zuerst unter **Einstellungen > Sprachen** (oder in der Netzwerkverwaltung) den Inhaltstyp „Fehler &
   Lösungen“ anhaken. Fehlt er, weist die Seite „Beiträge übernehmen“ darauf hin.
2. Dann übernehmen. Auch die alten Adressen der weiteren Sprachen leiten weiter.
3. **Fehler & Lösungen > Übersetzungen** zeigt, was noch offen ist – etwa Felder, die erst danach
   ausgefüllt wurden. Namen der Systeme werden unter **Systeme** übersetzt.

„Ereignis 4012“ als Fehlercode heißt auf der englischen Seite von selbst „Event 4012“.

### Danach

Übernommene Beiträge erscheinen nicht mehr im Blog und in ihren Kategorien. Wer auf eine Kategorie
verlinkt hat, sollte danach nachsehen, ob dort noch etwas steht.
