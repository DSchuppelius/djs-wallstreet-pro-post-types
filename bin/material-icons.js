#!/usr/bin/env node
/*
 * Created on   : Fri Dec 11 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : material-icons.js
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 *
 * Namen der Icon-Schrift "Material Icons", wie sie das Theme ausliefert: jeder Name ist eine
 * Ligatur der Schrift (GSUB, Ersetzung von Zeichenfolgen). Was hier nicht steht, zeigt der Browser
 * als leeres Kaestchen - z. B. Namen aus "Material Symbols" (pulmonology) oder Font Awesome.
 *
 *   node bin/material-icons.js [schrift.woff2]   schreibt functions/tools/material-icons.json
 *
 * Ohne Angabe liest das Skript die Schrift des Themes (themes/djs-wallstreet-pro). Kommt eine neue
 * Fassung der Schrift, das Skript neu laufen lassen; tests/tool-icons.test.js vergleicht die Liste
 * mit der Schrift. Gelesen werden WOFF2 (die Schrift der Seiten) und TTF/OTF.
 */
"use strict";

const fs = require("node:fs");
const path = require("node:path");
const zlib = require("node:zlib");

const PLUGIN = path.join(__dirname, "..");
const FONT = path.join(PLUGIN, "..", "..", "themes", "djs-wallstreet-pro", "assets", "css", "fonts", "icon-material-design", "MaterialIcons-Regular.woff2");
const OUT = path.join(PLUGIN, "functions", "tools", "material-icons.json");

// Bekannte Tabellen einer WOFF2-Datei (Spezifikation, Abschnitt 4.1), Stelle = Kennzahl im Verzeichnis
const KNOWN = ["cmap", "head", "hhea", "hmtx", "maxp", "name", "OS/2", "post", "cvt ", "fpgm", "glyf", "loca", "prep", "CFF ", "VORG", "EBDT", "EBLC", "gasp", "hdmx", "kern", "LTSH", "PCLT", "VDMX", "vhea", "vmtx", "BASE", "GDEF", "GPOS", "GSUB", "EBSC", "JSTF", "MATH", "CBDT", "CBLC", "COLR", "CPAL", "SVG ", "sbix", "acnt", "avar", "bdat", "bloc", "bsln", "cvar", "fdsc", "feat", "fmtx", "fvar", "gvar", "hsty", "just", "lcar", "mort", "morx", "opbd", "prop", "trak", "Zapf", "Silf", "Glat", "Gloc", "Feat", "Sill"];

/** Tabellen einer Schrift: { tag: Buffer } (WOFF2 entpackt, TTF/OTF direkt) */
function tables(buffer) {
    const out = {};
    const signature = buffer.toString("latin1", 0, 4);
    if (signature === "wOF2") {
        const count = buffer.readUInt16BE(12);
        const packed = buffer.readUInt32BE(20);
        let at = 48;
        const base128 = () => {
            let value = 0;
            for (let i = 0; i < 5; i++) {
                const byte = buffer[at++];
                value = value * 128 + (byte & 0x7f);
                if (!(byte & 0x80)) return value;
            }
            throw new Error("WOFF2: Zahl zu lang");
        };
        const list = [];
        for (let i = 0; i < count; i++) {
            const flags = buffer[at++];
            let tag = KNOWN[flags & 0x3f];
            if ((flags & 0x3f) === 63) {
                tag = buffer.toString("latin1", at, at + 4);
                at += 4;
            }
            const version = flags >> 6;
            const size = base128();
            // glyf und loca sind mit Version 0 umgeformt, alle anderen mit einer Version ungleich 0
            const transformed = tag === "glyf" || tag === "loca" ? version === 0 : version !== 0;
            list.push({ tag, size: transformed ? base128() : size });
        }
        if (buffer.toString("latin1", 4, 8) === "ttcf") throw new Error("WOFF2: Schriftsammlungen werden nicht gelesen");
        const data = zlib.brotliDecompressSync(buffer.subarray(at, at + packed));
        let offset = 0;
        for (const table of list) {
            out[table.tag] = data.subarray(offset, offset + table.size);
            offset += table.size;
        }
        return out;
    }
    const count = buffer.readUInt16BE(4);
    for (let i = 0; i < count; i++) {
        const entry = 12 + i * 16;
        const tag = buffer.toString("latin1", entry, entry + 4);
        const offset = buffer.readUInt32BE(entry + 8);
        out[tag] = buffer.subarray(offset, offset + buffer.readUInt32BE(entry + 12));
    }
    return out;
}

/** cmap: Glyphe -> Zeichen (Formate 4 und 12) */
function characters(cmap) {
    const byGlyph = new Map();
    const count = cmap.readUInt16BE(2);
    for (let i = 0; i < count; i++) {
        const sub = cmap.subarray(cmap.readUInt32BE(4 + i * 8 + 4));
        const format = sub.readUInt16BE(0);
        if (format === 4) {
            const segments = sub.readUInt16BE(6) / 2;
            const ends = 14, starts = ends + segments * 2 + 2, deltas = starts + segments * 2, ranges = deltas + segments * 2;
            for (let s = 0; s < segments; s++) {
                const end = sub.readUInt16BE(ends + s * 2), start = sub.readUInt16BE(starts + s * 2);
                const delta = sub.readInt16BE(deltas + s * 2), range = sub.readUInt16BE(ranges + s * 2);
                for (let code = start; code <= end && code !== 0xffff; code++) {
                    let glyph;
                    if (range === 0) glyph = (code + delta) & 0xffff;
                    else {
                        glyph = sub.readUInt16BE(ranges + s * 2 + range + (code - start) * 2);
                        if (glyph) glyph = (glyph + delta) & 0xffff;
                    }
                    if (glyph && !byGlyph.has(glyph)) byGlyph.set(glyph, String.fromCodePoint(code));
                }
            }
        } else if (format === 12) {
            const groups = sub.readUInt32BE(12);
            for (let g = 0; g < groups; g++) {
                const start = sub.readUInt32BE(16 + g * 12), end = sub.readUInt32BE(20 + g * 12), first = sub.readUInt32BE(24 + g * 12);
                for (let code = start; code <= end; code++) if (!byGlyph.has(first + code - start)) byGlyph.set(first + code - start, String.fromCodePoint(code));
            }
        }
    }
    return byGlyph;
}

/** Glyphen einer Coverage-Tabelle in ihrer Reihenfolge */
function coverage(table) {
    const format = table.readUInt16BE(0);
    const glyphs = [];
    if (format === 1) {
        for (let i = 0, n = table.readUInt16BE(2); i < n; i++) glyphs.push(table.readUInt16BE(4 + i * 2));
    } else if (format === 2) {
        for (let i = 0, n = table.readUInt16BE(2); i < n; i++) {
            const start = table.readUInt16BE(4 + i * 6), end = table.readUInt16BE(6 + i * 6);
            for (let g = start; g <= end; g++) glyphs.push(g);
        }
    }
    return glyphs;
}

/** Namen aller Icons der Schrift, sortiert */
function iconNames(buffer) {
    const t = tables(buffer);
    if (!t.cmap || !t.GSUB) throw new Error("Schrift ohne cmap oder GSUB");
    const chars = characters(t.cmap);
    const gsub = t.GSUB;
    const lookups = gsub.subarray(gsub.readUInt16BE(8));
    const names = new Set();
    for (let l = 0, n = lookups.readUInt16BE(0); l < n; l++) {
        const lookup = lookups.subarray(lookups.readUInt16BE(2 + l * 2));
        const type = lookup.readUInt16BE(0);
        for (let s = 0, m = lookup.readUInt16BE(4); s < m; s++) {
            let sub = lookup.subarray(lookup.readUInt16BE(6 + s * 2));
            let kind = type;
            if (kind === 7) {
                // Erweiterung: dahinter steht die eigentliche Ersetzung
                kind = sub.readUInt16BE(2);
                sub = sub.subarray(sub.readUInt32BE(4));
            }
            if (kind !== 4) continue;
            const firsts = coverage(sub.subarray(sub.readUInt16BE(2)));
            firsts.forEach((first, i) => {
                const set = sub.subarray(sub.readUInt16BE(6 + i * 2));
                for (let k = 0, c = set.readUInt16BE(0); k < c; k++) {
                    const lig = set.subarray(set.readUInt16BE(2 + k * 2));
                    let name = chars.get(first);
                    for (let x = 1, parts = lig.readUInt16BE(2); x < parts && name !== undefined; x++) {
                        const ch = chars.get(lig.readUInt16BE(4 + (x - 1) * 2));
                        name = ch === undefined ? undefined : name + ch;
                    }
                    if (name !== undefined && /^[a-z0-9_]+$/.test(name)) names.add(name);
                }
            });
        }
    }
    return [...names].sort();
}

module.exports = { iconNames, FONT, OUT };

if (require.main === module) {
    const font = process.argv[2] || FONT;
    const names = iconNames(fs.readFileSync(font));
    fs.writeFileSync(OUT, JSON.stringify(names) + "\n");
    console.log(names.length + " Namen aus " + path.relative(process.cwd(), font) + " -> " + path.relative(process.cwd(), OUT));
}
