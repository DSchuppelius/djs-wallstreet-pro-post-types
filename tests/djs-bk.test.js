/*
 * Created on   : Thu Dec 10 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : djs-bk.test.js
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 *
 * Tests fuer die Kennzahl-Kacheln in assets/js/djs-bk.js: node --test "tests/*.test.js"
 *
 * Eine Kachel trennt den Wert in Zahl und Einheit ("885 × 2.005" | "mm"). Die Muster dafuer stehen im
 * Skript als Deklarationen (var TG=..., ZA=..., ZU=...) und werden hier mit djs-number.js ausgewertet.
 * 1. Deutsch und Englisch: Die Muster trennen genau wie vor djs-number.js, an Beispielen und Zufallstext.
 * 2. Leerzeichen oder Hochkomma als Tausendertrenner (fr, pl, sv, de-CH): Die Zahl bleibt ganz.
 */
"use strict";

const test = require("node:test");
const assert = require("node:assert/strict");
const fs = require("node:fs");
const path = require("node:path");
const vm = require("node:vm");

const BK = fs.readFileSync(path.join(__dirname, "..", "assets", "js", "djs-bk.js"), "utf8");
const NUMBER = fs.readFileSync(path.join(__dirname, "..", "assets", "js", "djs-number.js"), "utf8");
const DIGITS = /^var TG=.*$/m.exec(BK);
const PATTERNS = /ZA=new RegExp\("[^"]*"\+ZD\+"[^"]*"\+ZD\+"[^"]*"\),ZU=new RegExp\("[^"]*"\+ZD\+"[^"]*"\+ZD\+"[^"]*"\);/.exec(BK);

// Die Muster vor djs-number.js
const OLD_ZA = /^((?:etwa )?[\u2212-]?\d[\d.,]*(?:\s[\u00d7x]\s\d[\d.,]*)*)\s?(.*)$/;
const OLD_ZU = /^((?:[^\s\d]+ )?[\u2212-]?\d[\d.,]*(?:\s[\u00d7x]\s\d[\d.,]*)*)\s?(.*)$/;

function patterns(lang) {
    const context = { document: { documentElement: { lang } } };
    context.window = context;
    vm.createContext(context);
    vm.runInContext(NUMBER, context);
    vm.runInContext(DIGITS[0] + "var ZA,ZU;" + PATTERNS[0] + "window.ZA=ZA;window.ZU=ZU;", context);
    return { ZA: context.ZA, ZU: context.ZU };
}

const split = (re, text) => {
    const m = re.exec(text);
    return m ? [m[1], m[2]] : null;
};

// Feste Zufallsfolge, damit ein Fehler wiederholbar ist
function random(seed) {
    let state = seed >>> 0;
    return () => {
        state = (state * 1664525 + 1013904223) >>> 0;
        return state / 4294967296;
    };
}

test("Die Muster stehen im Skript", () => {
    assert.ok(DIGITS, "var TG=... nicht gefunden");
    assert.ok(PATTERNS, "ZA=..., ZU=... nicht gefunden");
});

test("Deutsch und Englisch: Zahl und Einheit wie bisher", () => {
    const samples = ["885 × 2.005 mm", "1.234,56 €", "etwa 12 Stück", "\u22123,5 °C", "12, zu knapp", "2,70 × 1,90 m", "1,234.5 kg", "0,8", "ja", "Stahl 7,85 g/cm³", "3 × 16 A", "2.005 mm Höhe", "12 345 mm"];
    const parts = ["1", "2", "0", "9", "005", ".", ",", " ", " × ", "x", " mm", "€", "-", "\u2212", "etwa ", "ja ", "\u00a0", "\u202f"];
    const next = random(7);
    for (let i = 0; i < 5000; i++) {
        let text = "";
        const n = 1 + Math.floor(next() * 10);
        for (let k = 0; k < n; k++) text += parts[Math.floor(next() * parts.length)];
        samples.push(text);
    }
    for (const lang of ["de-DE", "de", "en-US", "en-GB"]) {
        const p = patterns(lang);
        for (const text of samples) {
            assert.deepEqual(split(p.ZA, text), split(OLD_ZA, text), lang + " ZA: " + JSON.stringify(text));
            assert.deepEqual(split(p.ZU, text), split(OLD_ZU, text), lang + " ZU: " + JSON.stringify(text));
        }
    }
});

test("Leerzeichen oder Hochkomma als Tausendertrenner: die Zahl bleibt ganz", () => {
    for (const lang of ["fr-FR", "pl-PL", "sv-SE", "de-CH", "de-AT"]) {
        const p = patterns(lang);
        const fmt = (v) => v.toLocaleString(lang);
        for (const v of [2005, 12345.5, 1234567]) {
            const text = "885 × " + fmt(v) + " mm";
            assert.deepEqual(split(p.ZA, text), ["885 × " + fmt(v), "mm"], lang + " " + JSON.stringify(text));
            assert.deepEqual(split(p.ZU, text), ["885 × " + fmt(v), "mm"], lang + " " + JSON.stringify(text));
            assert.deepEqual(split(p.ZA, fmt(v) + " €"), [fmt(v), "€"], lang);
        }
        // Ein Leerzeichen vor weniger oder mehr als drei Ziffern trennt die Einheit ab
        assert.deepEqual(split(p.ZA, "2 Stück"), ["2", "Stück"], lang);
        assert.deepEqual(split(p.ZA, "3 × 16 A"), ["3 × 16", "A"], lang);
        assert.deepEqual(split(p.ZA, "12 1234"), ["12", "1234"], lang);
    }
});
