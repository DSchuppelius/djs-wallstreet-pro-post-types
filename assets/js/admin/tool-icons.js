/*
 * Created on   : Fri Dec 11 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : tool-icons.js
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 *
 * Symbolnamen im Editor auf einen Namen der Schrift Material Icons bringen - dieselbe Aufloesung wie
 * DJS_Tool_Icons (functions/tools/class-tool-icons.php), damit die Vorschau zeigt, was gespeichert
 * wird. Beide pruefen die Faelle in tests/icon-cases.json. Die Namen der Schrift und die
 * Ersatztabelle bringt die Seite mit (djsToolAdmin.icons).
 *
 *   var icons = djsToolIcons.create(namen, ersatz);
 *   icons.resolve("fa-lightbulb")  // "lightbulb"; "" = nichts Passendes
 */
(function (root) {
    "use strict";

    // Vorsilben aus Font Awesome: "fa-solid fa-house", "fas fa-house", "fa-house" ...
    var FA_PREFIX = /^(?:fa[srlbdt]?_(?:(?:solid|regular|light|thin|duotone|brands|sharp)_)*)+/;
    // dieselben ohne Trennzeichen, wie sie die alte Bereinigung gespeichert hat ("falightbulb")
    var FA_SQUASHED = ["fa", "fas", "far", "fal", "fab", "fad", "fat"];
    var STYLE_SUFFIX = /_(?:outlined|outline|rounded|round|sharp|filled|two_tone|twotone)$/;

    // Wie DJS_Tool_Icons::clean(): nur A-Z wird klein (wie strtolower), Leer- und Bindestriche werden _,
    // alles ausser a-z 0-9 _ faellt weg.
    function clean(name) {
        return String(name == null ? "" : name)
            .replace(/[A-Z]/g, function (c) { return c.toLowerCase(); })
            .replace(/[\x09-\x0d\x20-]+/g, "_")
            .replace(/[^a-z0-9_]/g, "")
            .replace(/_+/g, "_")
            .replace(/^_+|_+$/g, "");
    }

    function squash(name) {
        return name.replace(/_/g, "");
    }

    function create(names, aliases) {
        var known = Object.create(null);
        var alias = Object.create(null);
        var squashed = Object.create(null);
        var cache = Object.create(null);
        (names || []).forEach(function (name) { known[name] = true; });
        Object.keys(aliases || {}).forEach(function (from) { alias[from] = aliases[from]; });
        Object.keys(known).sort().forEach(function (name) {
            var key = squash(name);
            if (!(key in squashed)) squashed[key] = name;
        });
        Object.keys(alias).forEach(function (from) {
            var key = squash(from);
            if (!(key in squashed)) squashed[key] = alias[from];
        });

        function direct(name) {
            if (known[name]) return name;
            return alias[name] || "";
        }

        function find(name) {
            var candidates = [name];
            var bare = name.replace(FA_PREFIX, "");
            if (bare !== name && bare !== "") candidates.push(bare);
            candidates.slice().forEach(function (candidate) {
                var plain = candidate.replace(STYLE_SUFFIX, "");
                if (plain !== candidate && plain !== "") candidates.push(plain);
            });
            var i, hit;
            for (i = 0; i < candidates.length; i++) {
                hit = direct(candidates[i]);
                if (hit) return hit;
            }
            for (i = 0; i < candidates.length; i++) {
                hit = squashed[squash(candidates[i])];
                if (hit) return hit;
            }
            var key = squash(name);
            for (i = 0; i < FA_SQUASHED.length; i++) {
                var rest = key.slice(FA_SQUASHED[i].length);
                if (key.indexOf(FA_SQUASHED[i]) === 0 && rest !== "" && squashed[rest]) return squashed[rest];
            }
            return "";
        }

        function resolve(name) {
            var raw = String(name == null ? "" : name);
            if (!(raw in cache)) {
                var cleaned = clean(raw);
                cache[raw] = cleaned === "" ? "" : find(cleaned);
            }
            return cache[raw];
        }

        return {
            clean: clean,
            known: function (name) { return !!known[name]; },
            resolve: resolve,
        };
    }

    var api = { clean: clean, create: create };
    if (typeof module === "object" && module.exports) {
        module.exports = api;
    } else {
        root.djsToolIcons = api;
    }
})(typeof window !== "undefined" ? window : this);
