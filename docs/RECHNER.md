# Rechner ohne AngularJS

Neue Rechner brauchen kein AngularJS mehr. Die Rechnung steht als Formel im HTML; das Skript
`assets/js/calc.js` (ca. 14 kB, braucht nur den Zahlen-Baustein `djs-number.js`) rechnet sie aus. Es wird nur auf Seiten
geladen, deren Inhalt `data-djs-calc` enthält – egal ob Tool, Seite oder Beitrag.

Bestehende AngularJS-Rechner laufen unverändert weiter.

## Beispiel

In einen Block „Individuelles HTML“:

```html
<div data-djs-calc>
  <table class="input">
    <tbody>
      <tr><th>E-Wert</th><th>Vorschub in mm (SOLL)</th><th>Markierung vorher</th><th>Markierung nachher</th></tr>
      <tr>
        <td><input name="e" type="number" step="0.01" value="234.17" class="blog-form-control"></td>
        <td><input name="soll" type="number" value="100" class="blog-form-control"></td>
        <td><input name="vorher" type="number" value="120" class="blog-form-control"></td>
        <td><input name="nachher" type="number" value="22" class="blog-form-control"></td>
      </tr>
    </tbody>
  </table>

  <p>Tatsächlich gefördert:
    <strong data-calc="vorher - nachher" data-calc-name="ist" data-digits="1" data-unit="mm"></strong>.
    Neuer E-Wert: <output data-calc="e * soll / ist" data-digits="2"></output>
    <button type="button" class="btn btn-primary btn-sm" data-calc-copy data-done="Kopiert">Kopieren</button>
  </p>

  <pre class="wp-block-code"><code>M92 E<span data-calc="e * soll / ist" data-digits="2" data-raw></span></code></pre>

  <p><button type="button" class="btn btn-primary btn-sm" data-calc-share data-done="Link kopiert">Link mit diesen Werten kopieren</button></p>
</div>
```

`table.input`, `blog-form-control` und `btn btn-primary btn-sm` sind die Klassen, die das Theme
schon für Rechner und Buttons gestaltet.

## Bausteine

| Baustein | Bedeutung |
| --- | --- |
| `data-djs-calc` | Der Rechner: alles darin gehört zusammen. Mehrere je Seite sind möglich. |
| `<input name="x">`, `<select name="x">` | Eingabe; der Name ist die Variable in den Formeln. Textfelder lesen Zahlen in der Schreibweise der Seite (`1,5` und `1.234,5` auf Deutsch, `1.5` und `1,234.5` auf Englisch, siehe [ZAHLEN.md](ZAHLEN.md)). Checkbox = 1 oder 0 (bzw. ihr `value`), Radio = `value` der gewählten Option. |
| `data-calc="Formel"` | Ausgabe an beliebiger Stelle: im Text, in einer Tabelle, in einem Code-Block. An einem `<input readonly>` wird dessen Wert gesetzt. |
| `data-digits="2"` | Feste Zahl an Nachkommastellen. Ohne Angabe: höchstens vier. |
| `data-unit="mm"` | Einheit hinter der Zahl. |
| `data-raw` | Für Befehle und Code: Punkt als Dezimaltrenner, keine Tausenderpunkte. |
| `data-empty="?"` | Text, solange Eingaben fehlen oder das Ergebnis keine Zahl ist (Standard: –). Das Element trägt dann die Klasse `is-empty`. |
| `data-calc-name="ist"` | Zwischenergebnis: steht allen **folgenden** Formeln unter diesem Namen zur Verfügung. |
| `data-calc-hidden` | Zwischenergebnis nur berechnen, nichts anzeigen. |
| `data-calc-copy` | Knopf, der das Ergebnis davor kopiert; mit `data-calc-copy="#id"` ein bestimmtes Element. |
| `data-calc-share` | Knopf, der einen Link mit den aktuellen Eingaben kopiert. |
| `data-done="Kopiert"` | Beschriftung des Knopfs kurz nach dem Kopieren. |
| `data-calc-ignore` | Bereich, dessen Felder nicht zum Rechner gehören. |

## Formeln

- Rechnen: `+ - * / %`, Potenz `^`, Klammern. Dezimalzahlen in Formeln mit Punkt (`1.5`).
- Vergleiche und Logik: `< > <= >= == !=`, `&&`, `||`, `!` – Ergebnis 1 oder 0.
- Bedingung: `a > 0 ? b : c` oder `if(a > 0, b, c)`.
- Funktionen: `round(x, stellen)`, `floor`, `ceil`, `abs`, `min`, `max`, `sqrt`, `pow`, `exp`,
  `ln`, `log` (zur Basis 10), `sin`, `cos`, `tan`.
- Konstanten: `pi`, `e` – ein Eingabefeld mit demselben Namen hat Vorrang.

Die Formeln rechnet ein eigener kleiner Parser, nicht `eval()`: Aus dem Inhalt läuft nie Code.
Ein Tippfehler in einer Formel erscheint als Warnung in der Browser-Konsole (`[djs-calc] …`).

## Geteilte Links

Der Link aus `data-calc-share` trägt die Eingaben hinter dem `#`
(`…/toolbox/mein-rechner/#calc&e=234.17&soll=100`). Sie erreichen den Server nie, vertragen sich
mit jedem Seiten-Cache und kollidieren nicht mit WordPress-eigenen Parametern wie `s` oder `m`.

## Eigenes JavaScript (nur wenn nötig)

Eine eigene Funktion für Formeln:

```html
<script>
document.addEventListener("DOMContentLoaded", () => {
  djsCalc.fn("steigung", (hoehe, laenge) => (hoehe / laenge) * 100);
});
</script>
```

Danach in Formeln: `data-calc="steigung(h, l)"`.

Auf jede Neuberechnung reagieren (z. B. um eine Grafik zu zeichnen):

```js
document.querySelector("[data-djs-calc]").addEventListener("djs-calc:update", (event) => {
  console.log(event.detail.values);
});
```

Nachträglich eingefügte Rechner startet `djsCalc.setup(element)`.

## Grenzen

- Ergebnisse sind Zahlen. Texte entstehen, indem Zahlen in Text eingebettet werden (siehe den
  Code-Block im Beispiel) – Textbausteine je nach Auswahl kann das Grundgerüst nicht.
- Kein Ersatz für Rechner mit Listen, die wachsen (Zeilen hinzufügen), oder mit Server-Abfragen.
- `<script>` im Inhalt dürfen in einem Netzwerk nur Super-Admins speichern; Formeln im HTML
  brauchen das nicht.
