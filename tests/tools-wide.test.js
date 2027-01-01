// Breite Schirme (djs-tools.css, ab 75rem): Rechner zeigen Eingaben links und Ergebnis rechts.
// Alle Regeln des Blocks haengen an derselben Auswahl .djs-sb:where(...), damit die Ausnahmen
// (mehrere Formulare, Code, breite Tabellen, Zeichnung mit Auswahlfeld) fuer jede Regel gelten
// und die Regeln nur so viel wiegen wie ihre Klassen (eigene Layouts im Beitrag bleiben vorn).
// Aufruf: node --test tests/tools-wide.test.js
const test = require("node:test");
const assert = require("node:assert");
const fs = require("node:fs");
const path = require("node:path");

const KOPF = "@media screen and (min-width: 75rem)";

function block() {
    const css = fs.readFileSync(path.join(__dirname, "..", "assets", "css", "djs-tools.css"), "utf8").replace(/\/\*[\s\S]*?\*\//g, "");
    const start = css.indexOf(KOPF);
    assert.ok(start >= 0, "kein Block " + KOPF);
    assert.strictEqual(css.indexOf(KOPF, start + 1), -1, "Block " + KOPF + " steht mehrfach in der Datei");
    let i = css.indexOf("{", start) + 1;
    const anfang = i;
    for (let tiefe = 1; tiefe > 0; i++) {
        if (css[i] === "{") tiefe++;
        else if (css[i] === "}") tiefe--;
        assert.ok(i < css.length, "Block " + KOPF + " nicht geschlossen");
    }
    return css.slice(anfang, i - 1);
}

function regeln(text) {
    const out = [];
    const re = /([^{}]+)\{([^{}]*)\}/g;
    let m;
    while ((m = re.exec(text))) out.push({ selektor: m[1].trim().replace(/\s+/g, " "), rumpf: m[2] });
    return out;
}

// .djs-sb:where( ... ) mit ausgeglichenen Klammern
function basis(selektor) {
    const vorn = ".djs-sb:where(";
    if (!selektor.startsWith(vorn)) return null;
    let tiefe = 1;
    for (let i = vorn.length; i < selektor.length; i++) {
        if (selektor[i] === "(") tiefe++;
        else if (selektor[i] === ")" && --tiefe === 0) return selektor.slice(0, i + 1);
    }
    return null;
}

test("djs-tools.css: breite Schirme - jede Regel haengt an derselben Auswahl", () => {
    const alle = regeln(block());
    assert.ok(alle.length >= 5, "zu wenige Regeln im Block");
    const erste = basis(alle[0].selektor);
    assert.ok(erste, "erste Regel beginnt nicht mit .djs-sb:where(");
    for (const r of alle) {
        assert.strictEqual(basis(r.selektor), erste, "andere Auswahl: " + r.selektor.slice(0, 80));
        assert.ok(!r.selektor.slice(erste.length).includes(","), "Liste von Selektoren: " + r.selektor.slice(erste.length));
    }
});

test("djs-tools.css: breite Schirme - Ausnahmen stehen in der Auswahl", () => {
    const b = basis(regeln(block())[0].selektor);
    for (const teil of [
        "> .djs-sb__form + .djs-sb__out",
        "input[type=number]",
        "> .djs-sb__form ~ .djs-sb__form",
        ":is(pre, textarea)",
        "tr > :nth-child(4)",
        ":not(:has(> .djs-sb__out .djs-draw):has(> .djs-sb__form select))",
    ]) {
        assert.ok(b.includes(teil), "fehlt: " + teil);
    }
});

test("djs-tools.css: breite Schirme - zwei Spalten, nur das letzte Ergebnis laeuft mit", () => {
    const alle = regeln(block());
    const b = basis(alle[0].selektor);
    const kasten = alle.find((r) => r.selektor === b);
    assert.ok(kasten && /display:\s*grid/.test(kasten.rumpf) && /grid-template-columns:/.test(kasten.rumpf), "Kasten ohne Raster");
    const mit = alle.filter((r) => /position:\s*sticky/.test(r.rumpf));
    assert.strictEqual(mit.length, 1, "genau eine Regel mit sticky");
    assert.strictEqual(mit[0].selektor, b + " > .djs-sb__out:last-child");
    const zeichnung = alle.find((r) => r.selektor === b + ":where(:has(> .djs-sb__out .djs-draw))");
    assert.ok(zeichnung && /minmax\(40rem/.test(zeichnung.rumpf), "Ergebnis mit Zeichnung ohne 40rem");
});
