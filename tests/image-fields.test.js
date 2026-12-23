/*
 * Created on   : Wed Dec 23 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : image-fields.test.js
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 *
 * Tests fuer die Bildfelder im Admin (assets/js/admin/image-fields.js): node --test "tests/*.test.js"
 *
 * Die Mediathek von WordPress (wp.media) ist so weit nachgebaut, wie das Skript sie beruehrt: ein Dialog mit
 * Ereignissen "open" und "select" und einer Auswahl, die beim Oeffnen gesetzt und beim Waehlen gelesen wird.
 */
"use strict";

const test = require("node:test");
const assert = require("node:assert/strict");
const fs = require("node:fs");
const path = require("node:path");
const vm = require("node:vm");

const SOURCE = fs.readFileSync(path.join(__dirname, "..", "assets", "js", "admin", "image-fields.js"), "utf8");
// Werte aus der Umgebung des Skripts haben eigene Prototypen
const plain = (value) => JSON.parse(JSON.stringify(value));

class Control extends EventTarget {
    constructor() {
        super();
        this.hidden = false;
        this.focused = 0;
    }
    focus() {
        this.focused++;
    }
    click() {
        this.dispatchEvent(new Event("click"));
    }
}

function setup({ value = "", url = "" } = {}) {
    const input = new EventTarget();
    input.value = value;
    input.dataset = { url };
    const preview = { src: url, hidden: !url };
    const choose = new Control();
    const remove = new Control();
    remove.hidden = !url;
    const parts = { "input[type=hidden]": input, ".djs-image-field__preview": preview, ".djs-image-field__choose": choose, ".djs-image-field__remove": remove };
    const box = { querySelector: (selector) => parts[selector] };

    const media = { frames: [], picked: null };
    const wp = {
        media: (options) => {
            const handlers = {};
            const selection = {
                items: [],
                reset(items) {
                    this.items = items;
                },
                first() {
                    return { toJSON: () => media.picked };
                },
            };
            const frame = {
                options,
                opened: 0,
                on: (type, handler) => {
                    handlers[type] = handler;
                },
                state: () => ({ get: (key) => (key === "selection" ? selection : null) }),
                open() {
                    this.opened++;
                    handlers.open();
                },
                pick(image) {
                    media.picked = image;
                    handlers.select();
                },
                selection,
            };
            media.frames.push(frame);
            return frame;
        },
    };
    wp.media.attachment = (id) => ({ attachment: id });

    const $ = (subject) => {
        if (typeof subject === "function") {
            subject($);
            return undefined;
        }
        return { each: (fn) => fn.call(box) };
    };
    const window = { djsImageFields: { title: "Bild waehlen", button: "Dieses Bild" } };
    vm.runInNewContext(SOURCE, { jQuery: $, window, wp, Event, String, parseInt });

    const changes = [];
    input.addEventListener("change", () => changes.push(input.value));
    return { input, preview, choose, remove, media, changes };
}

const PHOTO = { id: 10, url: "https://example.org/foto.png", sizes: { medium: { url: "https://example.org/foto-300x225.png" }, full: { url: "https://example.org/foto.png" } } };
const SVG = { id: 4, url: "https://example.org/logo.svg" };

test("Waehlen uebernimmt ID, Adresse und Vorschau und meldet die Aenderung", () => {
    const field = setup();
    field.choose.click();
    const frame = field.media.frames[0];
    assert.equal(frame.options.title, "Bild waehlen");
    assert.deepEqual(plain(frame.options.library), { type: "image" });
    assert.equal(frame.options.multiple, false);
    frame.pick(PHOTO);
    assert.equal(field.input.value, "10");
    assert.equal(field.input.dataset.url, "https://example.org/foto.png", "data-url ist die Datei selbst, nicht die Vorschau");
    assert.equal(field.preview.src, "https://example.org/foto-300x225.png");
    assert.equal(field.preview.hidden, false);
    assert.equal(field.remove.hidden, false);
    assert.deepEqual(field.changes, ["10"]);
    assert.equal(field.choose.focused, 1, "der Fokus kehrt zum Knopf zurueck");
});

test("Ein SVG ohne Zwischengroessen zeigt die Datei selbst als Vorschau", () => {
    const field = setup();
    field.choose.click();
    field.media.frames[0].pick(SVG);
    assert.equal(field.preview.src, "https://example.org/logo.svg");
});

test("Beim Oeffnen ist das aktuelle Bild ausgewaehlt, ohne Bild nichts", () => {
    const field = setup({ value: "4", url: SVG.url });
    field.choose.click();
    assert.deepEqual(plain(field.media.frames[0].selection.items.map((item) => item.attachment)), [4]);
    const empty = setup();
    empty.choose.click();
    assert.deepEqual(plain(empty.media.frames[0].selection.items), []);
});

test("Der Dialog entsteht einmal und oeffnet bei jedem Klick", () => {
    const field = setup();
    field.choose.click();
    field.choose.click();
    assert.equal(field.media.frames.length, 1);
    assert.equal(field.media.frames[0].opened, 2);
});

test("Entfernen leert das Feld, verbirgt Vorschau und Knopf und meldet die Aenderung", () => {
    const field = setup({ value: "4", url: SVG.url });
    field.remove.click();
    assert.equal(field.input.value, "");
    assert.equal(field.input.dataset.url, "");
    assert.equal(field.preview.hidden, true);
    assert.equal(field.remove.hidden, true);
    assert.deepEqual(field.changes, [""]);
    assert.equal(field.choose.focused, 1);
});
