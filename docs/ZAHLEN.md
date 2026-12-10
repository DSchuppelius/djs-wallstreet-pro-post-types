# Zahlen in der Sprache der Seite

Ein Tool zeigt Zahlen so, wie die Sprache der Seite sie schreibt: auf Deutsch `1.234,5`, auf
Englisch `1,234.5`, auf Französisch `1 234,5`. Das erledigt `toLocaleString()` von selbst –
sobald ein Skript aber mit einer **formatierten** Zahl weiterarbeitet, muss es wissen, welches
Zeichen das Komma ist. Dafür gibt es den Baustein `assets/js/djs-number.js` mit `window.djsNumber`.

Er steht auf jedem einzelnen Tool und überall, wo der Inhalt `djsNumber` aufruft, im `<head>`
und ohne `defer` – ein Skript im Inhalt kann ihn also sofort benutzen. Die Sprache liest er aus
`<html lang>`, die Zeichen liefert `Intl.NumberFormat`; sie passen damit immer zu dem, was
`toLocaleString()` in derselben Sprache ausgibt. Fehlt die Sprachangabe, gilt Deutsch.

Auf einer deutschen Seite liefert jede Funktion genau das Ergebnis der bisher üblichen deutschen
Ausdrücke. Ein umgestelltes Tool verhält sich auf Deutsch also wie vorher.

## Was braucht den Baustein?

| Das Skript … | Baustein nötig? |
|---|---|
| formatiert mit `toLocaleString("de-DE", …)` und zeigt das Ergebnis nur an | nein – der Übersetzer setzt die Sprache der Seite ein |
| liest ein Zahlenfeld (`type="number"`) mit `parseFloat(feld.value.replace(",", "."))` | nein – Zahlenfelder liefern immer einen Punkt |
| liest den Wert einer Auswahlliste (`<option value="1.125">`) | nein – das ist technische Schreibweise, **nie** nach Sprache lesen |
| kürzt Nullen hinter dem Komma, setzt ein Komma von Hand, liest eine angezeigte Zahl wieder ein, sucht Zahlen in Text oder liest getippte Beträge aus einem Textfeld | **ja** |
| zeigt eine fest im Quelltext stehende Zahl in einem Text **ohne Wörter** (`"0,01"` in einer Tabelle, `" / 2,8"` in einer Formel, `"0,00 %"`) | **ja** – `djsNumber.localize("0,00 %")`; solche Texte bekommt kein Wörterbuch zu sehen |
| zeigt eine feste Zahl in einem Text **mit Wörtern** (`"etwa 0,18"`, `"je 1.000 € Nennwert"`) | nein – das übersetzt das Wörterbuch, die Übersetzung schreibt die Zahl in ihrer Sprache |

Den Baustein benutzen auch die Bausteine um die Tools herum: Rechner ohne AngularJS (`calc.js`,
Textfelder), Ergebnistabellen (`djs-tool-tables.js`, Sortieren), Kennzahl-Kacheln der Baurechner
(`djs-bk.js`, Zahl und Einheit trennen) und im Theme das Sortieren statischer Tabellen (`tools.js`).

## Die Funktionen

| Funktion | Bisher (deutsch) | Ergebnis |
|---|---|---|
| `djsNumber.parse(text)` | `Number(t.replace(/\./g, "").replace(",", "."))` | erste Zahl am Anfang des Texts, in jeder üblichen Schreibweise; `NaN` ohne Zahl |
| `djsNumber.normalize(text)` | `if (t.indexOf(",") >= 0) t = t.replace(/\./g, "").replace(",", ".")` | Text, der nur aus einer Zahl besteht, in technischer Schreibweise (`"1.234,50"` → `"1234.50"`); anderes bleibt, wie es ist |
| `djsNumber.input(feld)` | `parseFloat(feld.value.replace(",", "."))` | Wert eines Formularfelds; nur Textfelder werden nach Sprache gelesen |
| `djsNumber.format(zahl, optionen)` | `zahl.toLocaleString("de-DE", optionen)` | wie `toLocaleString` in der Sprache der Seite |
| `djsNumber.plain(zahl)` | `String(x).replace(".", ",")` | ohne Tausendertrenner, mit Dezimalzeichen der Seite |
| `djsNumber.fixed(zahl, n)` | `x.toFixed(n).replace(".", ",")` | wie `toFixed`, mit Dezimalzeichen der Seite |
| `djsNumber.trimZeros(text)` | `.replace(/,(\d*?)0+$/, ",$1").replace(/,$/, "")` | Nullen am Ende der Nachkommastellen weg: `12,50` → `12,5`, `12,00` → `12` |
| `djsNumber.stripIfInteger(text)` | `.replace(/,0+$/, "")` | Nachkommastellen weg, wenn nur Nullen: `12,00` → `12`, `12,50` bleibt |
| `djsNumber.group(text)` | `.replace(/\B(?=(\d{3})+(?!\d))/g, ".")` | Tausendertrenner in jede Ziffernfolge (auch für `BigInt`) |
| `djsNumber.ungroup(text)` | `if (/^[+-]?\d{1,3}(\.\d{3})+$/.test(t)) t = t.replace(/\./g, "")` | Tausendertrenner aus einer richtig gruppierten ganzen Zahl nehmen |
| `djsNumber.localize(text)` | `"0,00 %"` fest im Code | feste, deutsch geschriebene Zahlen eines Texts in der Schreibweise der Seite: `"4.500,00 €"` → `"4,500.00 €"`; Ziffern bleiben genau, auf Deutsch bleibt der Text, wie er ist |
| `djsNumber.pattern` | `\d[\d.]*(?:,\d+)?` | Regex-Quelltext (Text) für eine Zahl in der Schreibweise der Seite, ohne Vorzeichen und ohne einfangende Klammern |
| `djsNumber.decimal`, `.thousands`, `.minus` | `","`, `"."`, `"-"` | die Zeichen der Seite |
| `djsNumber.locale` | `"de-DE"` | die Sprache, mit der gerechnet wird |

`parse` und `normalize` sind bei Eingaben großzügig: Stehen Punkt und Komma in der Zahl, trennt das
hintere die Nachkommastellen (`1.234,5` wie `1,234.5`). Steht eines mehrfach, sind es Tausender.
Steht eines einmal, trennt es Nachkommastellen, wenn davor nur `0` steht (`0,125`), wenn es das
Dezimalzeichen der Seite ist oder wenn nicht genau drei Ziffern folgen – `12,5` ist also auch auf
einer englischen Seite 12,5. Nur `1.500` liest eine deutsche Seite als 1500 und eine englische als
1,5, genau wie es dort jemand meint. Ein Leerzeichen trennt Tausender nur vor genau drei Ziffern.

## Beispiele

```js
// Ergebnis mit bis zu 2 Nachkommastellen, ohne überflüssige Nullen
var t = djsNumber.trimZeros(x.toLocaleString("de-DE", { minimumFractionDigits: 2, maximumFractionDigits: 2 }));

// angezeigte Zeile wieder einlesen (z. B. für ein Diagramm)
var wert = djsNumber.parse(zeile.querySelector("strong").textContent);

// zwei Zahlen aus einem Text holen – unabhängig vom Wort dazwischen ("und", "and")
var m = text.match(new RegExp("(" + djsNumber.pattern + ")\\D+(" + djsNumber.pattern + ")"));

// getippter Betrag aus einem Textfeld: erst umschreiben, dann prüfen
var t = djsNumber.normalize(feld.value.replace(/[\s€]/g, ""));
if (!/^[+-]?\d+(\.\d{1,2})?$/.test(t)) { /* keine Zahl mit höchstens 2 Nachkommastellen */ }

// Komma von Hand setzen (große Zahlen als Text, BigInt)
var s = vorne + djsNumber.decimal + hinten;
```

## Nicht so

- kein `","` oder `"."` als Dezimal- oder Tausenderzeichen im Code, auch nicht in Regex
  (`/,0+$/`, `/(\d),(\d)/`) – das gilt nur auf Deutsch;
- Auswahllisten, versteckte Felder und Zahlenfelder nicht mit `parse` lesen: `"1.125"` ist dort
  1,125 und nicht 1125;
- Codes, die nur wie Zahlen aussehen (Werkstoffnummer `1.4301`, Reifengröße, Dateiendungen,
  SVG-Koordinaten `"270,24 270,56"`, Datenlisten zum Zerlegen), nicht umschreiben;
- `localize` nicht auf Texte mit Wörtern anwenden: Die kommen übersetzt an, und `1,000` hieße
  dann wieder 1.

Datumsangaben gehören nicht dazu: `toLocaleDateString("de-DE")` stellt der Übersetzer um, ein von
Hand gebautes `TT.MM.JJJJ` bleibt deutsch.

## Bestehende Tools umstellen

Werkzeuge > **Zahlen in Tools** (nur mit dem Recht, Skripte zu schreiben – im Netzwerk also als
Super-Admin, pro Seite des Netzwerks). Die Seite liest eine JSON-Datei mit den genauen Ersetzungen
je Tool:

```json
{ "format": "djs-tool-numbers/1",
  "tools": { "zinsrechner": [ { "old": "String(z).replace(\".\",\",\")", "new": "djsNumber.plain(z)", "count": 1 } ] } }
```

- Die Ersetzungen gelten nacheinander und **nur in `<script>`-Blöcken**; Text außerhalb bleibt.
- Jede muss genau `count`-mal vorkommen. Wurde ein Tool geändert, seit die Datei gemacht wurde,
  passt es nicht mehr und bleibt, wie es ist – der Probelauf zeigt, welche Ersetzung nicht passt.
- Erst der Probelauf, dann das Umstellen der ausgewählten Tools. Der alte Inhalt bleibt am Tool
  (Feld `_djs_tool_numbers_backup`) und lässt sich unter „Schon umgestellt“ zurückholen.
- Geschrieben wird direkt in die Datenbank, wie beim Toolbox-Umzug: `wp_update_post()` schickte
  den Inhalt durch die KSES-Filter, und die entfernen ohne `unfiltered_html` die Skripte.
- Danach den Seiten-Cache leeren.

Erzeugt wird die Datei aus dem Quelltext der Tools: Die Regeln suchen die bisherigen deutschen
Ausdrücke im Syntaxbaum des Skripts, nicht im Text. Was sie nicht sicher erkennen, kommt als
genaue Handersetzung hinzu. Enthielte ein neuer Text den alten (`"0,5"` → `djsNumber.localize("0,5")`),
steht das Zeichen davor mit in der Ersetzung – sonst griffe die Datei ein zweites Mal. Jede Datei wird vor dem Einspielen im Browser geprüft: Das umgestellte
Tool muss auf Deutsch zeichengleich rechnen und in anderen Sprachen dieselben Zahlenwerte liefern.

## Tests

```sh
node --test "tests/*.test.js"      # djs-number.js: deutsch wie bisher, 13 Sprachen gegen Intl;
                                   # djs-bk.js: Kennzahl-Kacheln trennen Zahl und Einheit in jeder Sprache
php tests/tool-numbers.test.php     # Lesen und Anwenden der Ersetzungsdatei
```
