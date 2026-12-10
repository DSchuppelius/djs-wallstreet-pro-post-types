/*
 * Created on   : Thu Dec 10 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : djs-number.test.js
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 *
 * Tests fuer assets/js/djs-number.js, ohne Abhaengigkeiten: node --test "tests/*.test.js"
 * (Node 18 oder neuer, mit vollstaendigen ICU-Daten - der Standard der offiziellen Builds).
 *
 * 1. Deutsch: Jede Funktion liefert genau das, was der deutsche Ausdruck lieferte, den sie in den
 *    Tools ersetzt. Gerechnet ueber viele Zufallszahlen, nicht nur ueber Beispiele.
 * 2. Jede andere Sprache: Was toLocaleString() ausgibt, liest parse() als denselben Wert zurueck,
 *    und die Text-Funktionen entsprechen den passenden Optionen von Intl.NumberFormat.
 */
"use strict";

const test = require("node:test");
const assert = require("node:assert/strict");
const fs = require("node:fs");
const path = require("node:path");
const vm = require("node:vm");

const SOURCE = fs.readFileSync(path.join(__dirname, "..", "assets", "js", "djs-number.js"), "utf8");
const LOCALES = ["en-US", "en-GB", "fr-FR", "es-ES", "it-IT", "nl-NL", "pt-PT", "da-DK", "sv-SE", "pl-PL", "tr-TR", "de-CH", "de-AT"];

function load(lang) {
    const context = { document: { documentElement: { lang } } };
    context.window = context;
    vm.createContext(context);
    vm.runInContext(SOURCE, context);
    return context.djsNumber;
}

// Feste Zufallsfolge, damit ein Fehler wiederholbar ist
function random(seed) {
    let state = seed >>> 0;
    return () => {
        state = (state * 1664525 + 1013904223) >>> 0;
        return state / 4294967296;
    };
}

function samples(count, seed) {
    const next = random(seed);
    const values = [0, 1, 10, 100, 1000, 999.5, 1234.5, 0.5, 0.05, 0.125, 1e-7, 12345678.9, 2.675, 1.005];
    while (values.length < count) {
        const magnitude = Math.pow(10, Math.floor(next() * 12) - 4);
        const value = next() * magnitude;
        values.push(next() < 0.3 ? Math.round(value) : next() < 0.5 ? Math.round(value * 100) / 100 : value);
    }
    return values;
}

const german = (x, d) => x.toLocaleString("de-DE", { minimumFractionDigits: d, maximumFractionDigits: d });

test("Sprache aus <html lang>, sonst Deutsch", () => {
    assert.equal(load("en-US").locale, "en-US");
    assert.equal(load("de-DE").locale, "de-DE");
    assert.equal(load("").locale, "de-DE");
    assert.equal(load("kein gueltiger Tag!").locale, "de-DE");
    const de = load("de-DE");
    assert.deepEqual([de.decimal, de.thousands, de.minus], [",", ".", "-"]);
    const en = load("en-US");
    assert.deepEqual([en.decimal, en.thousands], [".", ","]);
    assert.equal(load("fr-FR").thousands, "\u202f");
    assert.equal(load("sv-SE").minus, "\u2212");
});

test("Deutsch: gleiche Ergebnisse wie die bisherigen Ausdruecke", () => {
    const de = load("de-DE");
    for (const x of samples(3000, 1)) {
        for (const value of [x, -x]) {
            assert.equal(de.plain(value), String(value).replace(".", ","), "plain " + value);
            for (let d = 0; d <= 6; d++) {
                const s = german(value, d);
                assert.equal(de.fixed(value, d), value.toFixed(d).replace(".", ","), "fixed " + value);
                const trimmed = s.replace(/,(\d*?)0+$/, ",$1").replace(/,$/, "");
                assert.equal(de.trimZeros(s), trimmed, "trimZeros " + s);
                assert.equal(de.trimZeros(s), s.replace(/(,[0-9]*[1-9])0+$/, "$1").replace(/,0+$/, ""), "trimZeros/2 " + s);
                assert.equal(de.trimZeros(s), s.indexOf(",") >= 0 ? s.replace(/0+$/, "").replace(/,$/, "") : s, "trimZeros/3 " + s);
                assert.equal(de.stripIfInteger(s), s.replace(/,0+$/, ""), "stripIfInteger " + s);
                assert.equal(de.stripIfInteger(s), s.replace(/,?0+$/, (m) => (m.charAt(0) === "," ? "" : m)), "stripIfInteger/2 " + s);
                if (d === 1) {
                    assert.equal(de.stripIfInteger(s), s.replace(/,0$/, ""), "stripIfInteger ,0 " + s);
                    assert.equal(de.stripIfInteger(s), s.replace(",0", ""), "stripIfInteger ',0' " + s);
                }
                if (d === 2) {
                    assert.equal(de.stripIfInteger(s), s.replace(/,00$/, ""), "stripIfInteger ,00 " + s);
                    assert.equal(de.stripIfInteger(s), s.replace(",00", ""), "stripIfInteger ',00' " + s);
                }
                if (d > 0) assert.equal(de.trimZeros(s), s.replace(/,?0+$/, ""), "trimZeros ,?0+ " + s);
                // Getippter Betrag mit Komma: if (t.indexOf(",") >= 0) t = t.replace(/\./g, "").replace(",", ".")
                if (s.indexOf(",") >= 0) assert.equal(de.normalize(s), s.replace(/\./g, "").replace(",", ".").replace("\u2212", "-"), "normalize " + s);
                // Angezeigten Wert wieder einlesen: Number(String(t).replace(/\./g, "").replace(",", "."))
                const unsigned = german(Math.abs(value), d);
                assert.equal(de.parse(unsigned), Number(unsigned.replace(/\./g, "").replace(",", ".")), "parse " + unsigned);
            }
        }
        const whole = String(Math.round(x));
        assert.equal(de.group(whole), whole.replace(/\B(?=(\d{3})+(?!\d))/g, "."), "group " + whole);
        for (const t of [de.group(whole), "-" + de.group(whole), whole, de.group(whole) + ",5", "1.23", "12.3456", "1,234"]) {
            assert.equal(de.ungroup(t), /^[+-]?\d{1,3}(\.\d{3})+$/.test(t) ? t.replace(/\./g, "") : t, "ungroup " + t);
        }
    }
});

test("Deutsch: Suchmuster wie bisher \\d[\\d.]*(?:,\\d+)?", () => {
    const de = load("de-DE");
    const mine = new RegExp(de.pattern, "g");
    const old = /\d[\d.]*(?:,\d+)?/g;
    const texts = ["1.234,5 kg", "12 Std. 30 Min.", "Tag 12.", "0,125 mol/l", "1/4", "2,5 \u00b7 10\u207b\u00b3", "3,4,5", "v1.2.3", "12.345.678,90 \u20ac", "Jahr 2026."];
    for (const text of texts) assert.deepEqual(text.match(mine), text.match(old), text);
});

test("Jede Sprache: angezeigte Zahlen lesen sich als derselbe Wert zurueck", () => {
    for (const lang of ["de-DE"].concat(LOCALES)) {
        const n = load(lang);
        const whole = new RegExp("^" + n.pattern + "$");
        for (const x of samples(800, 7)) {
            for (let d = 0; d <= 4; d++) {
                const s = x.toLocaleString(lang, { minimumFractionDigits: d, maximumFractionDigits: d });
                // Dieselbe Rundung wie die Anzeige (Intl rundet 2.675 zu 2.68, toFixed zu 2.67)
                const expected = Number(x.toLocaleString("en-US", { minimumFractionDigits: d, maximumFractionDigits: d, useGrouping: false }));
                assert.equal(n.parse(s), expected, lang + ": parse(" + s + ")");
                assert.equal(n.parse("-" + s), -n.parse(s), lang + ": Vorzeichen " + s);
                assert.ok(whole.test(s), lang + ": Muster passt nicht auf " + JSON.stringify(s));
                assert.equal(n.trimZeros(s), x.toLocaleString(lang, { minimumFractionDigits: 0, maximumFractionDigits: d }), lang + ": trimZeros " + s);
                assert.equal(n.stripIfInteger(s), x.toLocaleString(lang, { minimumFractionDigits: d, maximumFractionDigits: d, trailingZeroDisplay: "stripIfInteger" }), lang + ": stripIfInteger " + s);
            }
            const negative = (-x - 1).toLocaleString(lang, { maximumFractionDigits: 3 });
            const plainNegative = Number((-x - 1).toLocaleString("en-US", { maximumFractionDigits: 3, useGrouping: false }));
            assert.equal(n.parse(negative), plainNegative, lang + ": Minus " + negative);
            if (!/e/.test(String(x))) assert.equal(n.parse(n.plain(x)), x, lang + ": plain " + x);
            const integer = Math.round(x * 1000);
            assert.equal(n.group(String(integer)), integer.toLocaleString(lang, { maximumFractionDigits: 0 }), lang + ": group " + integer);
            if (!/^\s$/u.test(n.thousands) && !/[\u00a0\u202f]/.test(n.thousands)) {
                assert.equal(n.ungroup(integer.toLocaleString(lang, { maximumFractionDigits: 0 })), String(integer), lang + ": ungroup " + integer);
            }
            assert.equal(n.format(x, { maximumFractionDigits: 2 }), x.toLocaleString(lang, { maximumFractionDigits: 2 }), lang + ": format " + x);
        }
    }
});

test("Eingaben in ueblichen Schreibweisen", () => {
    const de = load("de-DE");
    const en = load("en-US");
    const fr = load("fr-FR");
    const cases = [
        // Text, Deutsch, Englisch
        ["1.234,5", 1234.5, 1234.5],
        ["1,234.5", 1234.5, 1234.5],
        ["0,125", 0.125, 0.125],
        ["0.125", 0.125, 0.125],
        ["12,5", 12.5, 12.5],
        ["12.5", 12.5, 12.5],
        ["1.500", 1500, 1.5],
        ["1,500", 1.5, 1500],
        ["1.234.567", 1234567, 1234567],
        ["1,234,567", 1234567, 1234567],
        ["1\u00a0234,5", 1234.5, 1234.5],
        ["12 345", 12345, 12345],
        ["3 4", 3, 3],
        ["1'234.5", 1234.5, 1234.5],
        ["\u22123,5", -3.5, -3.5],
        ["-3.5e-2", -0.035, -0.035],
        ["1,5E3", 1500, 1500],
        [",5", 0.5, 0.5],
        ["  12 kg", 12, 12],
        ["+7", 7, 7],
        ["abc", NaN, NaN],
        ["", NaN, NaN],
        ["- 5", NaN, NaN],
    ];
    for (const [text, inGerman, inEnglish] of cases) {
        assert.ok(Object.is(de.parse(text), inGerman), "de " + text + " -> " + de.parse(text));
        assert.ok(Object.is(en.parse(text), inEnglish), "en " + text + " -> " + en.parse(text));
    }
    assert.equal(fr.parse("12\u202f345,5"), 12345.5);
    assert.equal(fr.parse("1.500"), 1500);
    assert.equal(de.parse(42), 42);
    assert.ok(Number.isNaN(de.parse(null)));
});

test("normalize: nur ganze Zahlen werden umgeschrieben", () => {
    const de = load("de-DE");
    const en = load("en-US");
    for (const text of ["", "abc", "12,5x", "12 kg", "1,2,3;4", "--5"]) assert.equal(de.normalize(text), text, "bleibt: " + text);
    assert.equal(de.normalize(" 1.234,50 "), "1234.50");
    assert.equal(de.normalize("12.50"), "12.50");
    assert.equal(de.normalize("1.500"), "1500");
    assert.equal(de.normalize("+12,5"), "+12.5");
    assert.equal(de.normalize("\u221212,5"), "-12.5");
    assert.equal(en.normalize("1,234.50"), "1234.50");
    assert.equal(en.normalize("1,200"), "1200");
    assert.equal(en.normalize("12,5"), "12.5");
    assert.equal(de.normalize(null), "");
});

test("Formularfelder: technische Werte bleiben technisch", () => {
    const de = load("de-DE");
    const en = load("en-US");
    assert.equal(de.input({ type: "number", value: "1.125" }), 1.125);
    assert.equal(de.input({ type: "select-one", value: "1.125" }), 1.125);
    assert.equal(de.input({ type: "hidden", value: "2,5" }), 2.5);
    assert.equal(de.input({ type: "text", value: "1.125" }), 1125);
    assert.equal(en.input({ type: "text", value: "1.125" }), 1.125);
    assert.equal(en.input({ type: "textarea", value: "1,500" }), 1500);
    assert.equal(de.input({ value: " 12,5 " }), 12.5);
    assert.ok(Number.isNaN(de.input({ type: "number", value: "" })));
    assert.ok(Number.isNaN(de.input(null)));
});

test("Feste Zahlen aus dem Quelltext in der Schreibweise der Seite", () => {
    // Anzeigetexte, wie sie in den Tools stehen
    const texts = ["0,00 %", "\u2212100,00 %", "4.500,00 \u20ac", "1.000.000", "0,0001", "R 0,7", "2,70 \u00d7 1,90 m",
        " / 2,8", "7,2921 \u00b7 10\u207b\u2075 1/s", "0,0\u00b0", "11.340", "3,1415926535897932384626433832795028841972",
        "1; 2,1\n2; 3,9", "12,5 14 9 17,5"];
    const de = load("de-DE");
    for (const t of texts) assert.equal(de.localize(t), t, t);
    const en = load("en-US");
    assert.deepEqual(texts.map(en.localize), ["0.00 %", "\u2212100.00 %", "4,500.00 \u20ac", "1,000,000", "0.0001", "R 0.7",
        "2.70 \u00d7 1.90 m", " / 2.8", "7.2921 \u00b7 10\u207b\u2075 1/s", "0.0\u00b0", "11,340", "3.1415926535897932384626433832795028841972",
        "1; 2.1\n2; 3.9", "12.5 14 9 17.5"]);
    assert.equal(load("fr-FR").localize("4.500,00 \u20ac"), "4\u202f500,00 \u20ac");
    assert.equal(load("pl-PL").localize("1.000 und 10.000"), "1000 und 10\u00a0000");
    assert.equal(load("de-CH").localize("1.234,5"), (1234.5).toLocaleString("de-CH"));
    // Keine Zahl im deutschen Sinn: bleibt
    for (const t of ["1,2,3", "3:0.5,4:0.7", "%0,0,1", "1.5", "1234.567", "12.34", "Version 1.2.3", "10000"]) assert.equal(en.localize(t), t, t);
    // Jede Sprache: wie toLocaleString fuer dieselbe Zahl
    const next = random(7);
    for (const lang of LOCALES) {
        const n = load(lang);
        for (let i = 0; i < 300; i++) {
            const x = Math.round(next() * 10 ** (1 + Math.floor(next() * 7))) / 100;
            for (const grouping of [true, false]) {
                // Ohne Angabe gruppiert Intl wie die Tools ("auto": es und pl erst ab fuenf Stellen)
                const options = grouping ? { minimumFractionDigits: 2, maximumFractionDigits: 2 } : { minimumFractionDigits: 2, maximumFractionDigits: 2, useGrouping: false };
                assert.equal(n.localize(x.toLocaleString("de-DE", options)), x.toLocaleString(lang, options), lang + " " + x);
            }
        }
    }
});
