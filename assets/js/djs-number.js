/*
 * Created on   : Thu Dec 10 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : djs-number.js
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 *
 * Zahlen in der Schreibweise der Seite: window.djsNumber. Die Sprache kommt aus <html lang>,
 * Dezimalzeichen, Tausendertrenner und Minuszeichen liefert Intl.NumberFormat - sie passen damit
 * immer zu dem, was toLocaleString() in derselben Sprache ausgibt.
 *
 * Fuer Tools, die mit einer formatierten Zahl weiterarbeiten: einen angezeigten Wert wieder
 * einlesen, Nullen hinter dem Komma kuerzen, eine Zahl von Hand mit Dezimalzeichen ausgeben, eine
 * fest im Quelltext stehende Zahl in der Sprache der Seite zeigen.
 * Auf einer deutschen Seite liefert jede Funktion genau das Ergebnis der bisher ueblichen
 * deutschen Ausdruecke, in jeder anderen Sprache deren Gegenstueck. Anleitung: docs/ZAHLEN.md.
 *
 * Das Skript steht im <head>, ohne defer: Die Tools rufen es aus ihrem Inhalt heraus auf, oft sofort.
 */
(function (root) {
    "use strict";

    if (root.djsNumber) return;

    var FALLBACK = "de-DE";

    function pageLocale() {
        var doc = root.document;
        var lang = doc && doc.documentElement ? String(doc.documentElement.lang || "").trim() : "";
        try {
            return lang && Intl.NumberFormat.supportedLocalesOf([lang]).length ? lang : FALLBACK;
        } catch (error) {
            // Keine gueltige Sprachangabe (RangeError)
            return FALLBACK;
        }
    }

    function escape(text) {
        return text.replace(/[\\^$.*+?()[\]{}|\/-]/g, "\\$&");
    }

    var locale = pageLocale();
    var symbols = { decimal: ".", group: ",", minusSign: "-" };
    new Intl.NumberFormat(locale).formatToParts(-1234567.5).forEach(function (part) {
        if (Object.prototype.hasOwnProperty.call(symbols, part.type)) symbols[part.type] = part.value;
    });
    var DECIMAL = symbols.decimal;
    var GROUP = symbols.group;
    // Tausender mit Leerzeichen (fr, sv, pl ...): Intl setzt ein geschuetztes oder schmales
    // Leerzeichen, wer tippt, meist ein normales.
    var SPACE_GROUP = /^[\s\u00a0\u202f\u2009]$/.test(GROUP);
    // Manche Sprachen trennen erst ab fuenf Stellen (es, pl, pt: 1234, aber 12 345).
    var MIN_GROUP = new Intl.NumberFormat(locale).format(1234).indexOf(GROUP) < 0 ? 5 : 4;

    // Eine Zahl, wie toLocaleString() sie in der Sprache der Seite schreibt (ohne Vorzeichen).
    // Deutsch: \d[\d.]*(?:,\d+)? - das Muster, mit dem die Tools bisher gesucht haben.
    var PATTERN = SPACE_GROUP
        ? "\\d(?:\\d|[\\u00a0\\u202f\\u2009 ](?=\\d{3}(?!\\d)))*(?:" + escape(DECIMAL) + "\\d+)?"
        : "\\d[\\d" + escape(GROUP) + "]*(?:" + escape(DECIMAL) + "\\d+)?";

    // Zahl am Anfang eines Texts (wie parseFloat): Vorzeichen, Ziffern mit Trennzeichen beliebiger
    // Schreibweise, Exponent. Ein Leerzeichen trennt nur Tausender, wenn genau drei Ziffern folgen.
    var NUMBER = "([+\\-\\u2212]?)(\\d+(?:(?:[.,'\\u2019]|[\\u00a0\\u202f\\u2009 ](?=\\d{3}(?!\\d)))\\d+)*|[.,]\\d+)([eE][+\\-\\u2212]?\\d+)?";
    var LEADING = new RegExp("^\\s*" + NUMBER);
    var WHOLE = new RegExp("^\\s*" + NUMBER + "\\s*$");
    var TRAILING_ZEROS = new RegExp(escape(DECIMAL) + "(\\d*?)0+$");
    var TRAILING_MARK = new RegExp(escape(DECIMAL) + "$");
    var ZERO_FRACTION = new RegExp(escape(DECIMAL) + "0+$");
    var GROUPED = new RegExp("^[+-]?\\d{1,3}(?:" + escape(GROUP) + "\\d{3})+$");
    // Eine Zahl, wie der Quelltext der Tools sie schreibt (deutsch): 1.234 | 1.234,5 | 12,5. Davor und danach
    // keine weitere Ziffernfolge mit Punkt oder Komma - "1,2,3" oder "3:0.5,4" sind keine Zahlen.
    var SOURCE = /(^|[^\d.,])(\d{1,3}(?:\.\d{3})+(?:,\d+)?|\d+,\d+)(?![.,]?\d)/g;
    var formats = {};

    // Welches Zeichen trennt die Nachkommastellen? Stehen Punkt und Komma in der Zahl, das hintere
    // (1.234,5 wie 1,234.5). Steht eines mehrfach, sind es Tausender (1.234.567). Steht eines einmal,
    // trennt es Nachkommastellen, wenn davor nur 0 steht (0,125), wenn es das Dezimalzeichen der
    // Seite ist oder wenn nicht genau drei Ziffern folgen (12,5 auch auf einer englischen Seite).
    // Ergebnis in technischer Schreibweise (Punkt, ohne Tausendertrenner), Vorzeichen wie getippt.
    function toPlain(sign, run, exponent) {
        var digits = run.replace(/[\u00a0\u202f\u2009 '\u2019]/g, "");
        var last = Math.max(digits.lastIndexOf("."), digits.lastIndexOf(","));
        var decimal = -1;
        if (last >= 0) {
            var mark = digits.charAt(last);
            var head = digits.slice(0, last);
            if (digits.indexOf(mark === "." ? "," : ".") >= 0) {
                decimal = last;
            } else if (digits.indexOf(mark) === last && (/^0*$/.test(head) || mark === DECIMAL || digits.length - last - 1 !== 3)) {
                decimal = last;
            }
        }
        var text = decimal < 0 ? digits.replace(/[.,]/g, "") : digits.slice(0, decimal).replace(/[.,]/g, "") + "." + digits.slice(decimal + 1);
        return (sign === "\u2212" ? "-" : sign) + text + (exponent ? exponent.replace("\u2212", "-") : "");
    }

    /** Text -> Zahl: die erste Zahl am Anfang (wie parseFloat), in jeder ueblichen Schreibweise. NaN ohne Zahl. */
    function parse(text) {
        if (typeof text === "number") return text;
        var match = LEADING.exec(text == null ? "" : String(text));
        return match ? Number(toPlain(match[1], match[2], match[3])) : NaN;
    }

    /**
     * Text, der nur aus einer Zahl besteht, in technische Schreibweise: "1.234,50" -> "1234.50". Anderes
     * bleibt, wie es ist - Number() liefert dafuer weiter NaN. Fuer Tools, die getippte Betraege erst
     * umschreiben und dann pruefen. Deutsch wie bisher: if (t.indexOf(",") >= 0) t = t.replace(/\./g, "").replace(",", ".");
     * Neu ist nur, dass auch ohne Komma Tausendertrenner gelten (1.500 -> 1500, bisher 1,5).
     */
    function normalize(text) {
        text = text == null ? "" : String(text);
        var match = WHOLE.exec(text);
        return match ? toPlain(match[1], match[2], match[3]) : text;
    }

    /**
     * Wert eines Formularfelds -> Zahl. Zahlenfelder, Auswahllisten und versteckte Felder liefern die
     * technische Schreibweise mit Punkt (eine Option "1.125" ist 1,125); nur was jemand in ein Textfeld
     * tippt, wird nach der Sprache der Seite gelesen.
     */
    function input(field) {
        if (!field) return NaN;
        var value = String(field.value == null ? "" : field.value).trim();
        if (value === "") return NaN;
        if (!/^(text|search|tel|textarea)$/.test(String(field.type || "text"))) return parseFloat(value.replace(",", "."));
        return parse(value);
    }

    /** Zahl -> Text wie toLocaleString(Sprache der Seite, options). */
    function format(value, options) {
        var key = options ? JSON.stringify(options) : "";
        var formatter = formats[key] || (formats[key] = new Intl.NumberFormat(locale, options || undefined));
        return formatter.format(value);
    }

    /** String(value) mit dem Dezimalzeichen der Seite, ohne Tausendertrenner. Deutsch: String(x).replace(".", ","). */
    function plain(value) {
        return String(value).replace(".", DECIMAL);
    }

    /** value.toFixed(digits) mit dem Dezimalzeichen der Seite. Deutsch: x.toFixed(n).replace(".", ","). */
    function fixed(value, digits) {
        return Number(value).toFixed(digits).replace(".", DECIMAL);
    }

    /** Nullen am Ende der Nachkommastellen weg, ein allein stehendes Dezimalzeichen auch: 12,50 -> 12,5; 12,00 -> 12. */
    function trimZeros(text) {
        return String(text).replace(TRAILING_ZEROS, DECIMAL + "$1").replace(TRAILING_MARK, "");
    }

    /** Nachkommastellen weg, wenn sie nur aus Nullen bestehen: 12,00 -> 12; 12,50 bleibt. */
    function stripIfInteger(text) {
        return String(text).replace(ZERO_FRACTION, "");
    }

    /**
     * Tausendertrenner aus einer ganzen Zahl nehmen, wenn sie richtig gesetzt sind (1.234.567 -> 1234567);
     * alles andere bleibt, wie es ist. Fuer ganze Zahlen beliebiger Laenge (BigInt), die parse() nicht
     * genau genug liest. Deutsch: if (/^[+-]?\d{1,3}(\.\d{3})+$/.test(t)) t = t.replace(/\./g, "").
     */
    function ungroup(text) {
        text = String(text);
        return GROUPED.test(text) ? text.split(GROUP).join("") : text;
    }

    /** Tausendertrenner der Seite in jede Ziffernfolge setzen. Deutsch: .replace(/\B(?=(\d{3})+(?!\d))/g, "."). */
    function group(text) {
        text = String(text);
        if (MIN_GROUP === 4) return text.replace(/\B(?=(\d{3})+(?!\d))/g, GROUP);
        return text.replace(/\d+/g, function (run) {
            return run.length < MIN_GROUP ? run : run.replace(/\B(?=(\d{3})+$)/g, GROUP);
        });
    }

    /**
     * Feste Zahlen eines Texts aus dem Quelltext in die Schreibweise der Seite: "0,00 %" -> "0.00 %",
     * "4.500,00 \u20ac" -> "4,500.00 \u20ac". Fuer Anzeigetexte ohne Woerter, die kein Woerterbuch
     * uebersetzt (Tabellenwerte, Formeln). Die Quelltexte der Tools sind deutsch geschrieben; auf einer
     * deutschen Seite bleibt der Text, wie er ist. Ziffern bleiben genau erhalten, es wird nicht gerundet.
     */
    function localize(text) {
        return String(text).replace(SOURCE, function (all, before, run) {
            var comma = run.indexOf(",");
            var whole = comma < 0 ? run : run.slice(0, comma);
            var digits = whole.split(".").join("");
            return before + (digits === whole ? whole : group(digits)) + (comma < 0 ? "" : DECIMAL + run.slice(comma + 1));
        });
    }

    root.djsNumber = Object.freeze({
        locale: locale,
        decimal: DECIMAL,
        thousands: GROUP,
        minus: symbols.minusSign,
        pattern: PATTERN,
        parse: parse,
        normalize: normalize,
        input: input,
        format: format,
        plain: plain,
        fixed: fixed,
        trimZeros: trimZeros,
        stripIfInteger: stripIfInteger,
        group: group,
        ungroup: ungroup,
        localize: localize,
    });
})(typeof window !== "undefined" ? window : this);
