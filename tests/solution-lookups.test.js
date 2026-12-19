/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : solution-lookups.test.js
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 *
 * Tests fuer die Muster der Nachschlage-Tools in JavaScript: node --test "tests/*.test.js"
 * Das Theme wertet die Muster aus djs_solution_lookups() im Browser aus, das Plugin in PHP
 * (tests/solutions.test.php). Beide muessen bei denselben Texten dasselbe Tool nennen.
 */
"use strict";

const test = require("node:test");
const assert = require("node:assert/strict");
const fs = require("node:fs");
const path = require("node:path");

const ROOT = path.join(__dirname, "..");
const { cases } = JSON.parse(fs.readFileSync(path.join(ROOT, "tests", "lookup-cases.json"), "utf8"));
const source = fs.readFileSync(path.join(ROOT, "functions", "solutions", "fields.php"), "utf8");
const body = /function djs_solution_lookups\(\): array \{([\s\S]*?)\n\}/.exec(source)[1];
// In PHP einfach gequotet: nur \\ und \' sind dort ersetzt
const lookups = [...body.matchAll(/^\s*'((?:[^'\\]|\\.)*)' => "([^"]+)"/gm)].map(([, pattern, slug]) => ({ pattern: pattern.replace(/\\([\\'])/g, "$1"), slug }));

test("Muster gefunden", () => assert.ok(lookups.length >= 3, "nur " + lookups.length + " Muster in fields.php gelesen"));

test("Muster sind in JavaScript gueltig und treffen nie den leeren Text", () => {
    for (const { pattern } of lookups) assert.equal(new RegExp(pattern, "iu").test(""), false, pattern);
});

for (const [text, slug] of cases) {
    test(`Nachschlagen: ${JSON.stringify(text)}`, () => {
        assert.equal(lookups.find(({ pattern }) => new RegExp(pattern, "iu").test(text))?.slug ?? "", slug);
    });
}
