/*
 * Created on   : Fri Dec 11 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : tool-icons.test.js
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 *
 * Tests fuer die Symbolnamen im Editor: node --test "tests/*.test.js"
 *   1. functions/tools/material-icons.json ist genau die Namensliste der Schrift des Themes
 *      (bin/material-icons.js liest sie; ohne das Theme daneben entfaellt der Vergleich).
 *   2. assets/js/admin/tool-icons.js loest die Faelle in tests/icon-cases.json so auf wie PHP.
 *   3. Das Symbolfeld in assets/js/admin/tool-admin.js (am Tool und an den Bereichen) zeigt Vorschau,
 *      Hinweis und Auswahl passend zur Eingabe - in einer nachgebildeten Seite.
 */
"use strict";

const test = require("node:test");
const assert = require("node:assert/strict");
const fs = require("node:fs");
const path = require("node:path");
const vm = require("node:vm");

const ROOT = path.join(__dirname, "..");
const read = (...parts) => fs.readFileSync(path.join(ROOT, ...parts), "utf8");
const NAMES = JSON.parse(read("functions", "tools", "material-icons.json"));
const ALIASES = JSON.parse(read("functions", "tools", "icon-aliases.json"));
const FIXTURE = JSON.parse(read("tests", "icon-cases.json"));
const toolIcons = require(path.join(ROOT, "assets", "js", "admin", "tool-icons.js"));

/* ---------- 1. Liste und Schrift ---------- */

test("Namensliste entspricht der Schrift des Themes", (t) => {
    const { iconNames, FONT } = require(path.join(ROOT, "bin", "material-icons.js"));
    if (!fs.existsSync(FONT)) {
        t.skip("Schrift des Themes nicht gefunden: " + FONT);
        return;
    }
    assert.deepEqual(iconNames(fs.readFileSync(FONT)), NAMES);
});

test("Namensliste: sortiert, ohne Doppel, nur a-z 0-9 _", () => {
    assert.ok(NAMES.length > 2000);
    assert.deepEqual([...NAMES].sort(), NAMES);
    assert.equal(new Set(NAMES).size, NAMES.length);
    assert.deepEqual(NAMES.filter((name) => !/^[a-z0-9_]+$/.test(name)), []);
});

test("Ersatztabelle: Schluessel fremd und bereinigt, Ziele in der Schrift", () => {
    const known = new Set(NAMES);
    assert.deepEqual(Object.keys(ALIASES).filter((from) => known.has(from)), []);
    assert.deepEqual(Object.keys(ALIASES).filter((from) => toolIcons.clean(from) !== from), []);
    assert.deepEqual(Object.values(ALIASES).filter((to) => !known.has(to)), []);
});

/* ---------- 2. Aufloesung wie in PHP ---------- */

test("clean: Faelle aus icon-cases.json", () => {
    for (const [input, expected] of FIXTURE.clean) {
        assert.equal(toolIcons.clean(input), expected, JSON.stringify(input));
    }
});

test("resolve: Faelle aus icon-cases.json", () => {
    const icons = toolIcons.create(NAMES, ALIASES);
    for (const [input, expected] of FIXTURE.cases) {
        assert.equal(icons.resolve(input), expected, JSON.stringify(input));
    }
});

test("resolve: jedes Ergebnis steht in der Schrift", () => {
    const icons = toolIcons.create(NAMES, ALIASES);
    const inputs = Object.keys(ALIASES).flatMap((from) => [from, "fa-" + from.replace(/_/g, "-"), "fa" + from.replace(/_/g, "")]);
    assert.deepEqual(inputs.filter((input) => !icons.known(icons.resolve(input)) && icons.resolve(input) !== ""), []);
});

test("resolve: ohne Daten kein Treffer, kein Fehler", () => {
    const icons = toolIcons.create(null, null);
    assert.equal(icons.resolve("calculate"), "");
    assert.equal(icons.resolve(null), "");
});

/* ---------- 3. Symbolfeld in einer nachgebildeten Seite ---------- */

const SELECTOR = /^([a-z]*)(?:\[([\w-]+)(?:="([^"]*)")?\])?(:checked)?$/;

class FakeElement {
    constructor(tag, attrs = {}, children = []) {
        this.tagName = tag;
        this.attrs = { ...attrs };
        this.children = [];
        this.parent = null;
        this.listeners = {};
        this.textContent = attrs.text || "";
        this.value = attrs.value || "";
        this.placeholder = "";
        this.checked = !!attrs.checked;
        this.hidden = "hidden" in attrs;
        const classes = new Set();
        this.classList = {
            toggle: (name, on) => (on ? classes.add(name) : classes.delete(name)),
            contains: (name) => classes.has(name),
        };
        children.forEach((child) => this.append(child));
    }
    append(child) {
        child.parent = this;
        this.children.push(child);
    }
    getAttribute(name) {
        return name in this.attrs ? String(this.attrs[name]) : null;
    }
    setAttribute(name, value) {
        this.attrs[name] = String(value);
    }
    matches(selector) {
        const m = SELECTOR.exec(selector);
        if (!m) throw new Error("Selektor nicht nachgebildet: " + selector);
        const [, tag, attr, value, checked] = m;
        if (tag && tag !== this.tagName) return false;
        if (attr) {
            const actual = attr === "value" ? this.value : this.getAttribute(attr);
            if (actual === null || (value !== undefined && actual !== value)) return false;
        }
        return !checked || this.checked;
    }
    querySelectorAll(selector) {
        const found = [];
        const walk = (el) => el.children.forEach((child) => {
            if (child.matches(selector)) found.push(child);
            walk(child);
        });
        walk(this);
        return found;
    }
    querySelector(selector) {
        return this.querySelectorAll(selector)[0] || null;
    }
    closest(selector) {
        for (let el = this; el; el = el.parent) if (el.matches && el.matches(selector)) return el;
        return null;
    }
    addEventListener(type, listener) {
        (this.listeners[type] = this.listeners[type] || []).push(listener);
    }
    fire(type) {
        (this.listeners[type] || []).forEach((listener) => listener({ target: this }));
    }
    focus() {}
}

const el = (tag, attrs, children) => new FakeElement(tag, attrs, children);

// Wie djs_tool_icon_field(): Feld mit Eingabe, Vorschau, Hinweis, Auswahl
function iconField(value, fallback, picks = ["air", "calculate"]) {
    return el("div", { "data-djs-tool-iconfield": "", "data-djs-tool-icon-default": fallback }, [
        el("span", { "data-djs-tool-icon": "", text: fallback }),
        el("input", { type: "text", value }),
        el("button", { "data-djs-tool-icon-reset": "" }),
        el("p", { "data-djs-tool-icon-note": "", hidden: "" }),
        el("div", {}, picks.map((name) => el("button", { "data-djs-tool-icon-pick": name }))),
    ]);
}

function page(body) {
    const handlers = {};
    const document = el("html", {}, [body]);
    document.readyState = "complete";
    document.getElementById = () => null;
    const context = {
        document,
        djsToolIconData: { names: NAMES, aliases: ALIASES },
        djsToolAdmin: {
            defaults: { rechner: "calculate", tabelle: "table_chart" },
            iconAlias: '"%1$s" is not in the icon font. It will be saved as "%2$s".',
            iconUnknown: '"%s" is not in the icon font. Without a known name the default is used.',
        },
        jQuery: () => ({ on: (type, handler) => { handlers[type] = handler; } }),
    };
    context.window = context;
    vm.createContext(context);
    vm.runInContext(read("assets", "js", "admin", "tool-icons.js"), context);
    vm.runInContext(read("assets", "js", "admin", "tool-admin.js"), context);
    return handlers;
}

function state(field) {
    const note = field.querySelector("[data-djs-tool-icon-note]");
    return {
        shown: field.querySelector("[data-djs-tool-icon]").textContent,
        placeholder: field.querySelector('input[type="text"]').placeholder,
        note: note.hidden ? null : note.textContent,
        active: field.querySelectorAll("[data-djs-tool-icon-pick]").filter((b) => b.classList.contains("is-active")).map((b) => b.getAttribute("data-djs-tool-icon-pick")),
    };
}

function type(field, value) {
    const input = field.querySelector('input[type="text"]');
    input.value = value;
    input.fire("input");
}

test("Bereich: Vorschau, Hinweis und Auswahl folgen der Eingabe", () => {
    const field = iconField("pulmonology", "science");
    page(el("form", {}, [field]));
    assert.deepEqual(state(field), { shown: "air", placeholder: "science", note: '"pulmonology" is not in the icon font. It will be saved as "air".', active: ["air"] });

    type(field, "Calculate");
    assert.deepEqual(state(field), { shown: "calculate", placeholder: "science", note: null, active: ["calculate"] });

    type(field, "gibt_es_nicht");
    assert.deepEqual(state(field), { shown: "science", placeholder: "science", note: '"gibt_es_nicht" is not in the icon font. Without a known name the default is used.', active: [] });

    field.querySelector("[data-djs-tool-icon-reset]").fire("click");
    assert.equal(field.querySelector('input[type="text"]').value, "");
    assert.deepEqual(state(field), { shown: "science", placeholder: "science", note: null, active: [] });
});

test("Bereich: Auswahl setzt den Namen, zweiter Klick nimmt ihn zurueck", () => {
    const field = iconField("", "calculate");
    page(el("form", {}, [field]));
    const pick = field.querySelector('[data-djs-tool-icon-pick="air"]');
    pick.fire("click");
    assert.equal(field.querySelector('input[type="text"]').value, "air");
    assert.equal(pick.getAttribute("aria-pressed"), "true");
    pick.fire("click");
    assert.equal(field.querySelector('input[type="text"]').value, "");
    assert.equal(pick.getAttribute("aria-pressed"), "false");
});

test("Bereich: Eingabe mit $& und %s erscheint woertlich im Hinweis", () => {
    const field = iconField("", "calculate");
    page(el("form", {}, [field]));
    type(field, "pulmo$&nology");
    assert.equal(state(field).note, '"pulmo$&nology" is not in the icon font. It will be saved as "air".');
    type(field, "$1%s$&");
    assert.equal(state(field).note, '"$1%s$&" is not in the icon font. Without a known name the default is used.');
});

test("Bereich anlegen: nach dem Leeren per Ajax ziehen Vorschau und Hinweis nach", () => {
    const field = iconField("", "calculate");
    const handlers = page(el("form", {}, [field]));
    type(field, "pulmonology");
    assert.equal(state(field).shown, "air");
    field.querySelector('input[type="text"]').value = ""; // so leert tags.js die Textfelder
    handlers.ajaxComplete();
    assert.deepEqual(state(field), { shown: "calculate", placeholder: "calculate", note: null, active: [] });
});

test("Tool: ohne Eintrag gilt das Standard-Symbol der gewaehlten Art, auch in der Karte", () => {
    const field = iconField("", "calculate");
    const card = el("span", { "data-djs-tool-icon": "", text: "calculate" });
    const tool = el("input", { name: "djs_tool_kind", value: "rechner", checked: "" });
    const data = el("input", { name: "djs_tool_kind", value: "tabelle" });
    page(el("div", { "data-djs-tool-fields": "" }, [tool, data, field, card]));
    assert.equal(card.textContent, "calculate");
    tool.checked = false;
    data.checked = true;
    data.fire("change");
    assert.deepEqual(state(field), { shown: "table_chart", placeholder: "table_chart", note: null, active: [] });
    assert.equal(card.textContent, "table_chart");
    type(field, "");
    assert.deepEqual(state(field), { shown: "table_chart", placeholder: "table_chart", note: null, active: [] });
    type(field, "fa-lightbulb");
    assert.equal(card.textContent, "lightbulb");
});
