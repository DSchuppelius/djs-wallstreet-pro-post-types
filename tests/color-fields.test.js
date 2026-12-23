/*
 * Created on   : Wed Dec 23 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : color-fields.test.js
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 *
 * Tests fuer die Farbfelder im Admin (assets/js/admin/color-fields.js): node --test "tests/*.test.js"
 *
 * Der Farbwaehler von WordPress (wp-admin/js/color-picker.js mit Iris) ist so weit nachgebaut, wie das Skript
 * ihn beruehrt: Ein leeres Feld ruft bei jedem "change" den Rueckruf "clear" auf, ein geaenderter Wert im Feld
 * setzt die Farbe von Iris, und Iris meldet jede neue Farbe ueber "change".
 */
"use strict";

const test = require("node:test");
const assert = require("node:assert/strict");
const fs = require("node:fs");
const path = require("node:path");
const vm = require("node:vm");

const SOURCE = fs.readFileSync(path.join(__dirname, "..", "assets", "js", "admin", "color-fields.js"), "utf8");

/** Fuehrt das Skript mit einem Farbfeld aus; gibt das Feld, die Bedienung des Waehlers und die Zaehler zurueck */
function setup(value = "") {
    const input = new EventTarget();
    input.value = value;
    const calls = { change: 0, clear: 0 };
    const events = { input: 0, change: 0 };
    let options = null;
    let color = value;

    const install = (element, given) => {
        options = given;
        // Iris: ein anderer, gueltiger Wert im Feld wird die Farbe des Waehlers und meldet sich als "change"
        element.addEventListener("change", () => {
            if (/^#[0-9a-f]{6}$/i.test(element.value) && element.value.toLowerCase() !== color) {
                color = element.value.toLowerCase();
                calls.change++;
                options.change({}, { color: { toString: () => color } });
            }
        });
        // color-picker.js: leeres Feld => "clear"
        element.addEventListener("change", (event) => {
            if (element.value === "" || element.value === "#") {
                calls.clear++;
                if (calls.clear > 50) {
                    throw new Error("clear ruft sich endlos selbst auf");
                }
                options.clear.call(element, event);
            }
        });
    };
    const $ = (subject) => {
        if (typeof subject === "function") {
            subject($);
            return undefined;
        }
        if (typeof subject === "string") {
            return { each: (fn) => fn.call(input) };
        }
        return { wpColorPicker: (given) => install(subject, given) };
    };

    vm.runInNewContext(SOURCE, { jQuery: $, Event, console });
    input.addEventListener("input", () => events.input++);
    input.addEventListener("change", () => events.change++);

    return {
        input,
        calls,
        events,
        // Ziehen im Waehler: Iris meldet die Farbe, bevor sie im Feld steht
        drag: (next) => {
            color = next;
            calls.change++;
            options.change({}, { color: { toString: () => next } });
        },
        // Knopf "Leeren"
        clearButton: () => {
            input.value = "";
            calls.clear++;
            options.clear.call(input, new Event("click"));
        },
    };
}

test("Ziehen im Waehler schreibt die Farbe ins Feld und meldet sie einmal", () => {
    const field = setup("#20364b");
    field.drag("#112233");
    assert.equal(field.input.value, "#112233");
    assert.deepEqual(field.events, { input: 1, change: 1 });
    assert.equal(field.calls.change, 1, "das gemeldete change darf Iris nicht erneut ausloesen");
});

test("Leeren meldet das leere Feld einmal und laeuft nicht in eine Schleife", () => {
    const field = setup("#20364b");
    field.clearButton();
    assert.equal(field.input.value, "");
    assert.deepEqual(field.events, { input: 1, change: 1 });
    assert.ok(field.calls.clear <= 2, "clear wurde " + field.calls.clear + "-mal aufgerufen");
});

test("Ein von Hand geleertes Feld loest beim Verlassen keine Schleife aus", () => {
    const field = setup("#20364b");
    field.input.value = "";
    field.input.dispatchEvent(new Event("change"));
    assert.equal(field.input.value, "");
    assert.equal(field.events.input, 1);
    assert.ok(field.calls.clear <= 2, "clear wurde " + field.calls.clear + "-mal aufgerufen");
});

test("Nach einer Meldung meldet das Feld die naechste Aenderung wieder", () => {
    const field = setup("");
    field.drag("#aa0000");
    field.clearButton();
    field.drag("#00aa00");
    assert.equal(field.input.value, "#00aa00");
    assert.deepEqual(field.events, { input: 3, change: 3 });
});
