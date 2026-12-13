// Akzentstile des Themes (Klasse .accent-new am <body>, DJS-Wallstreet-Pro ab 3.53.0): in den
// neuen Stilen gibt es keine farbige Kante links. Jede Regel der Werkzeug-Stile, die eine solche
// Kante setzt (border-left ab 2px), braucht ihr Gegenstueck unter .accent-new.
// Aufruf: node --test tests/accent-style.test.js
const test = require("node:test");
const assert = require("node:assert");
const fs = require("node:fs");
const path = require("node:path");

function regeln(datei) {
    const css = fs.readFileSync(path.join(__dirname, "..", "assets", "css", datei), "utf8").replace(/\/\*[\s\S]*?\*\//g, "");
    const out = [];
    const re = /([^{}]+)\{([^{}]*)\}/g;
    let m;
    while ((m = re.exec(css))) {
        const kopf = m[1].trim();
        if (kopf.startsWith("@")) continue;
        for (const selektor of kopf.split(",")) out.push({ selektor: selektor.trim().replace(/\s+/g, " "), rumpf: m[2] });
    }
    return out;
}

for (const datei of ["djs-tools.css", "djs-bk.css"]) {
    test(datei + ": jede farbige Kante links hat ein Gegenstueck unter .accent-new", () => {
        const alle = regeln(datei);
        const kanten = alle.filter((r) => !r.selektor.startsWith(".accent-new") && /border-left:\s*(?:[2-9]|\d{2,})px\s+solid/.test(r.rumpf));
        assert.ok(kanten.length > 0, "keine Regel mit Kante gefunden - Test passt nicht mehr zur Datei");
        for (const kante of kanten) {
            const gegen = alle.find((r) => r.selektor === ".accent-new " + kante.selektor);
            assert.ok(gegen, "kein Gegenstueck fuer " + kante.selektor);
            assert.match(gegen.rumpf, /border(?:-left)?:\s*1px\s+solid/, kante.selektor + ": Gegenstueck setzt keine 1px-Kante");
        }
    });
}

test("djs-tools.css: Zustaende und Stufen bleiben unter .accent-new unterscheidbar", () => {
    const alle = regeln("djs-tools.css");
    for (const zustand of ["ok", "bad", "warn", "off"]) {
        assert.ok(alle.some((r) => r.selektor === `.accent-new .djs-sb__card[data-state=${zustand}]` && /--state:/.test(r.rumpf)), "Zustand " + zustand);
    }
    for (const stufe of ["strict", "gefahr"]) {
        assert.ok(alle.some((r) => r.selektor === `.accent-new .djs-tool-notice--${stufe}` && /border-color:/.test(r.rumpf)), "Stufe " + stufe);
    }
});
