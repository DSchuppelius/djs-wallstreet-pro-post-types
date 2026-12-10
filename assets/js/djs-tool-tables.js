/*
 * Created on   : Thu Dec 03 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : djs-tool-tables.js
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 *
 * Ergebnistabellen der Rechner (.djs-sb__out table.djs-pt): Spalten per Klick sortieren und die
 * Tabelle als CSV speichern. Die Tabellen-Werkzeuge des Themes laufen nur einmal beim Laden und
 * sehen diese Tabellen deshalb nicht - sie entstehen bei jedem Rechenlauf neu. Benutzt werden
 * die Klassen des Themes (table-sort, table-tools__bar, table-tools__csv), eigenes CSS ist
 * nicht noetig.
 *
 * Wann eine Tabelle Werkzeuge bekommt:
 *   - genau eine Kopfzeile, ein tbody, mindestens drei Zeilen
 *   - keine verbundenen Zellen, keine Eingabefelder oder Knoepfe in der Tabelle
 *   - weder die Tabelle noch ein Elternteil traegt die Klasse no-tools
 *
 * Wann eine Spalte sortierbar ist:
 *   - alle Werte sind Zahlen mit derselben Einheit ("1.250,50 €", "12 mm"), geschrieben wie in
 *     der Sprache der Seite (djs-number.js) oder technisch mit Punkt ("12.5"), oder
 *   - alle Werte sind Daten ("24.12.2026") oder
 *   - alle Werte sind Text, der nicht mit einer Ziffer beginnt ("Jahr 2" vor "Jahr 10")
 *   Gemischte Spalten ("5 kB", "3 MB") bleiben ohne Knopf, damit nichts falsch sortiert wird.
 *   Ist die erste Kopfzelle leer, stehen in der Tabelle Eigenschaften untereinander - dann gibt
 *   es nur den CSV-Knopf.
 *
 * Eine Summenzeile am Ende (Summe, Gesamt, Zusammen, Insgesamt) bleibt beim Sortieren unten.
 * Erster Klick aufsteigend, zweiter absteigend, dritter wie berechnet. Nach einem neuen
 * Rechenlauf bleibt die Sortierung stehen.
 *
 * Unsichtbare Zeichen stehen als Escape im Quelltext (BOM, Minuszeichen, ungefaehr gleich):
 * Beim Kopieren gehen sie sonst unbemerkt verloren.
 */
(function () {
    "use strict";

    var doc = document;
    if (doc.djsToolTables || !("MutationObserver" in window)) return;
    doc.djsToolTables = true;

    var german = (doc.documentElement.lang || "de").slice(0, 2) === "de";
    var TEXT = german ? { sort: "Sortieren", csv: "Als CSV speichern", file: "tabelle" } : { sort: "Sort", csv: "Save as CSV", file: "table" };
    var N = window.djsNumber;
    if (!N) return;
    function escape(text) {
        return text.replace(/[\\^$.*+?()[\]{}|\/-]/g, "\\$&");
    }
    // Zahl, dann Einheit. Ein Leerzeichen trennt Tausender nur vor genau drei Ziffern ("1 250"), sonst
    // beginnt dort die Einheit ("12 mm"); \s deckt auch geschuetzte und schmale Leerzeichen ab.
    var VALUE = /^[~\u2248]?\s*([+\-\u2212]?\d(?:[\d.,'\u2019]|\s(?=\d{3}(?!\d)))*)\s*(.*)$/;
    // Gueltig: wie die Seite Zahlen schreibt (mit oder ohne Tausendertrenner) oder technisch mit Punkt
    var GROUPED = new RegExp("^[+-]?\\d{1,3}(?:" + escape(N.thousands) + "\\d{3})+(?:" + escape(N.decimal) + "\\d+)?$");
    var PLAIN = new RegExp("^[+-]?\\d+(?:" + escape(N.decimal) + "\\d+)?$");
    var POINT = /^[+-]?\d+\.\d+$/;
    var DATE = /^(?:[A-Za-zÄÖÜäöü]+\.?,?\s+)?(\d{1,2})\.\s?(\d{1,2})\.\s?(\d{4})$/;
    var DIGIT = /^[~\u2248]?\s*[+\-\u2212]?\d/;
    var TOTAL = /^(summe|gesamt|zusammen|insgesamt|total)/i;
    var compareText = new Intl.Collator(doc.documentElement.lang || undefined, { numeric: true, sensitivity: "base" }).compare;

    function read(cell) {
        return cell ? (cell.textContent || "").replace(/\s+/g, " ").trim() : "";
    }

    /** [Zahl, Einheit] oder null */
    function number(text) {
        var match = VALUE.exec(text);
        if (!match) return null;
        var raw = match[1].replace(/\s/g, "").replace("\u2212", "-");
        if (!GROUPED.test(raw) && !PLAIN.test(raw) && !POINT.test(raw)) return null;
        return [N.parse(raw), match[2].trim()];
    }

    function date(text) {
        var match = DATE.exec(text);
        return match ? +match[3] * 10000 + +match[2] * 100 + +match[1] : null;
    }

    function empty(text) {
        return text === "" || text === "–" || text === "-" || text === "—";
    }

    /** Zeilen ohne Summenzeile am Ende: [zu sortierende, stehen bleibende] */
    function split(body) {
        var rows = Array.prototype.slice.call(body.rows);
        var last = rows[rows.length - 1];
        return last && rows.length > 2 && TOTAL.test(read(last.cells[0])) ? [rows.slice(0, -1), [last]] : [rows, []];
    }

    /** Wie die Spalte zu vergleichen ist: "number", "date", "text" oder "" (nicht sortierbar) */
    function kind(rows, column) {
        var values = rows.map(function (row) { return read(row.cells[column]); }).filter(function (text) { return !empty(text); });
        if (values.length < 2) return "";
        if (values.every(function (text) { return date(text) !== null; })) return "date";
        var numbers = values.map(number);
        if (numbers.every(Boolean)) return numbers.every(function (n) { return n[1] === numbers[0][1]; }) ? "number" : "";
        return values.some(function (text) { return DIGIT.test(text); }) ? "" : "text";
    }

    function sort(table, column, direction) {
        var body = table.tBodies[0];
        var parts = split(body);
        var rows = parts[0];
        rows.concat(parts[1]).forEach(function (row, i) {
            if (row.djsIndex === undefined) row.djsIndex = i;
        });
        var type = kind(rows, column);
        var value = function (row) {
            var text = read(row.cells[column]);
            if (empty(text)) return null;
            return type === "number" ? number(text)[0] : type === "date" ? date(text) : text;
        };
        rows.sort(function (a, b) {
            if (direction && type) {
                var x = value(a);
                var y = value(b);
                if ((x === null) !== (y === null)) return x === null ? 1 : -1; // Leeres steht immer unten
                if (x !== null) {
                    var order = type === "text" ? compareText(x, y) : x - y;
                    if (order) return order * direction;
                }
            }
            return a.djsIndex - b.djsIndex;
        });
        rows.concat(parts[1]).forEach(function (row) { body.appendChild(row); });
        Array.prototype.forEach.call(table.tHead.rows[0].cells, function (cell, i) {
            if (i === column && direction) cell.setAttribute("aria-sort", direction > 0 ? "ascending" : "descending");
            else cell.removeAttribute("aria-sort");
        });
    }

    function save(table, index) {
        var quote = function (cell) { return '"' + read(cell).replace(/"/g, '""') + '"'; };
        var rows = [table.tHead.rows[0]].concat(Array.prototype.filter.call(table.tBodies[0].rows, function (row) {
            return !row.hidden && row.style.display !== "none";
        }));
        var text = rows.map(function (row) { return Array.prototype.map.call(row.cells, quote).join(";"); }).join("\r\n");
        var slug = location.pathname.split("/").filter(Boolean).pop() || TEXT.file;
        var link = doc.createElement("a");
        // BOM vorneweg: Excel liest die Datei sonst nicht als UTF-8 (Umlaute, €)
        link.href = URL.createObjectURL(new Blob(["\ufeff" + text], { type: "text/csv;charset=utf-8" }));
        link.download = slug + (index ? "-" + (index + 1) : "") + ".csv";
        link.click();
        setTimeout(function () { URL.revokeObjectURL(link.href); }, 1000);
    }

    function usable(table) {
        return !table.djsTools && table.tHead && table.tHead.rows.length === 1 && table.tBodies.length === 1 &&
            table.tBodies[0].rows.length >= 3 && !table.closest(".no-tools") &&
            !table.querySelector("[colspan], [rowspan], table, input, select, textarea, button");
    }

    function equip(out, table, index) {
        table.djsTools = true;
        var head = Array.prototype.slice.call(table.tHead.rows[0].cells);
        var rows = split(table.tBodies[0])[0];
        var key = index + "|" + head.map(read).join("|");
        var state = out.djsSort[key];
        var sortable = [];

        if (read(head[0])) {
            head.forEach(function (cell, column) {
                if (!read(cell) || !kind(rows, column)) return;
                sortable[column] = true;
                var button = doc.createElement("button");
                button.type = "button";
                button.className = "table-sort";
                button.title = TEXT.sort + ": " + read(cell);
                while (cell.firstChild) button.appendChild(cell.firstChild);
                cell.appendChild(button);
                button.addEventListener("click", function () {
                    var now = out.djsSort[key];
                    var direction = now && now[0] === column ? (now[1] === 1 ? -1 : now[1] === -1 ? 0 : 1) : 1;
                    out.djsSort[key] = [column, direction];
                    sort(table, column, direction);
                });
            });
            // Nur wiederherstellen, wenn die Spalte im neuen Ergebnis noch sortierbar ist - sonst
            // stuende aria-sort an einem Kopf ohne Knopf
            if (state && state[1] && sortable[state[0]]) sort(table, state[0], state[1]);
        }

        var bar = doc.createElement("div");
        bar.className = "table-tools__bar";
        var csv = doc.createElement("button");
        csv.type = "button";
        csv.className = "table-tools__csv";
        csv.title = TEXT.csv;
        csv.setAttribute("aria-label", TEXT.csv);
        var icon = doc.createElement("span");
        icon.className = "material-icons";
        icon.setAttribute("aria-hidden", "true");
        icon.textContent = "download";
        csv.append(icon, "CSV");
        csv.addEventListener("click", function () { save(table, index); });
        bar.appendChild(csv);
        // Liegt die Tabelle allein in einem Rollbereich, steht der Knopf davor
        var wrap = table.parentNode !== out && table.parentNode.children.length === 1 && table.parentNode.style.overflowX ? table.parentNode : table;
        wrap.parentNode.insertBefore(bar, wrap);
    }

    function scan(out) {
        Array.prototype.forEach.call(out.querySelectorAll("table.djs-pt"), function (table, index) {
            if (usable(table)) equip(out, table, index);
        });
    }

    function start() {
        Array.prototype.forEach.call(doc.querySelectorAll(".djs-sb__out"), function (out) {
            var timer = 0;
            out.djsSort = {};
            scan(out);
            new MutationObserver(function () {
                if (!timer) timer = setTimeout(function () { timer = 0; scan(out); }, 30);
            }).observe(out, { childList: true, subtree: true });
        });
    }

    if (doc.readyState === "loading") doc.addEventListener("DOMContentLoaded", start);
    else start();
})();
