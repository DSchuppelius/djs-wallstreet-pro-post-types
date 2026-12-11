/*
 * Created on   : Fri Dec 11 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : djs-app-sw.js
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 *
 * Service Worker der Web-App (functions/tools/app.php, Anleitung: docs/APP.md). Ausgeliefert unter
 * ?djs_app=sw an der Wurzel der Website; PHP setzt davor: self.DJS_APP = { enabled, version, offline,
 * data, limits, timeout, refresh, strings }.
 *
 * - Seiten (Navigation): zuerst das Netz. Liegt eine gespeicherte Fassung vor und antwortet das Netz
 *   nicht binnen "timeout" Millisekunden (oder mit einem Serverfehler), kommt sie; die Antwort des
 *   Netzes ersetzt sie im Hintergrund. Ohne Netz und ohne Fassung: die Ersatzseite der Sprache.
 * - Dateien (CSS, Skripte, Schriften, Bilder): die gespeicherte Fassung sofort, im Hintergrund die
 *   neue holen. Fremde Herkunft nur fuer Skripte, Stile und Schriften (Bibliotheken der Tools).
 * - Daten ("data", REST-Routen wie der Katalog der Suche): zuerst das Netz, ohne Netz gespeichert.
 * - Nie gespeichert: alles ausser GET, Backend, Anmeldung, uebriges REST, AJAX, Suche, Antworten mit
 *   X-DJS-App-Cache: no (angemeldet, Vorschau, Warenkorb ...), Fehlerseiten, Umleitungen.
 * - Drei Speicher je Wirkungsbereich: "pinned" (Startseite und Ersatzseite je Sprache, gemerkte
 *   Tools - bleiben), "pages" (besuchte Seiten, die aeltesten fallen nach limits.pages heraus),
 *   "assets" (Dateien, limits.assets).
 * - Nachrichten der Seite (djs-app.js): "store" (Seiten und Dateien speichern, gemerkte abgleichen),
 *   "status" (gespeicherte Seiten), "clear" (alles loeschen). Antwort ueber den mitgegebenen Port.
 * - enabled: false (Web-App abgeschaltet): loescht die Speicher und meldet sich ab.
 * - Content-Security-Policy: Der Service Worker unterliegt der Richtlinie, mit der sein Skript kam,
 *   und holt nur, was deren connect-src (sonst default-src) erlaubt. Alles andere faengt er nicht
 *   ab - die Seite laedt es dann selbst, nach ihren eigenen Regeln. Sperrt die Richtlinie die
 *   Website selbst, startet er nicht.
 */
"use strict";

const CONFIG = Object.assign(
    { enabled: true, version: "0", offline: "", data: [], limits: {}, timeout: 4000, refresh: 86400, strings: {} },
    self.DJS_APP || {},
);
const LIMITS = Object.assign({ pages: 60, assets: 400 }, CONFIG.limits);
const SCOPE = new URL(self.registration.scope);
const PREFIX = "djs-app:" + SCOPE.pathname + ":";
const STORES = { pinned: PREFIX + "pinned:1", pages: PREFIX + "pages:1", assets: PREFIX + "assets:1", meta: PREFIX + "meta:1" };
// Kopfzeilen, die der Service Worker an gespeicherte Seiten haengt
const STAMP = "X-DJS-App-Stored";
const TITLE = "X-DJS-App-Title";
const KIND = "X-DJS-App-Kind";
const PRIVATE = "X-DJS-App-Cache";

const NEVER_PATH = /\/(?:wp-admin|wp-json)\/|\/wp-(?:login|signup|activate|cron|comments-post|trackback)\.php$|\/xmlrpc\.php$|\/admin-ajax\.php$|\/feed\/?$/;
const NEVER_QUERY = ["djs_app", "rest_route", "preview", "preview_id", "customize_changeset_uuid", "wc-ajax", "add-to-cart", "s", "replytocom"];
const ASSET_FILE = /\.(?:css|js|mjs|woff2?|ttf|otf|eot|png|jpe?g|gif|svg|webp|avif|ico)$/i;
const FOREIGN_FILE = /\.(?:css|js|mjs|woff2?|ttf|otf)$/i;

/* ---------- Adressen ---------- */

const within = (url) => url.origin === SCOPE.origin && url.pathname.startsWith(SCOPE.pathname);
const never = (url) => NEVER_PATH.test(url.pathname) || NEVER_QUERY.some((key) => url.searchParams.has(key));
const isOffline = (href) => new URL(href).searchParams.get("djs_app") === "offline";

/** Schluessel einer Seite: absolute Adresse ohne Anker - oder null, wenn sie nicht hierher gehoert. */
function pageKey(href) {
    try {
        const url = new URL(href, SCOPE);
        url.hash = "";
        return within(url) && (!never(url) || isOffline(url.href)) ? url.href : null;
    } catch (e) {
        return null;
    }
}

function isData(url) {
    if (url.origin !== SCOPE.origin) return false;
    const path = url.pathname.replace(/\/+$/, "");
    const route = url.searchParams.get("rest_route");
    return CONFIG.data.some((entry) => (entry.path && path.endsWith(entry.path)) || (route && route.replace(/\/+$/, "") === entry.route));
}

/** Art einer Datei fuer den Speicher - oder "", wenn sie nicht hinein gehoert. */
function assetKind(url, destination) {
    if (url.protocol !== "https:" && url.protocol !== "http:") return "";
    const known = ["style", "script", "font", "image"].includes(destination);
    if (url.origin === SCOPE.origin) {
        if (never(url)) return "";
        return known ? destination : !destination && ASSET_FILE.test(url.pathname) ? "file" : "";
    }
    // Fremde Herkunft: Bibliotheken der Tools, keine Bilder (Zaehlpixel, Werbung)
    return ["style", "script", "font"].includes(destination) || (!destination && FOREIGN_FILE.test(url.pathname)) ? destination || "file" : "";
}

/* ---------- Content-Security-Policy ---------- */

// Abrufe des Service Workers prueft der Browser gegen connect-src seiner eigenen Richtlinie (fehlt
// sie: default-src) - nicht gegen script-src, style-src oder font-src wie die der Seite. Eine Datei,
// die die Seite laden darf, kann ihm also verboten sein; finge er sie ab, fiele sie auf der Seite aus.

/** Quellenlisten fuer Abrufe, je Richtlinie eine (mehrere Kopfzeilen kommen durch Kommas getrennt). Leer: keine Einschraenkung. */
function parsePolicy(header) {
    const lists = [];
    for (const policy of String(header || "").split(",")) {
        const directives = new Map();
        for (const part of policy.split(";")) {
            const [name, ...sources] = part.trim().split(/\s+/);
            // Doppelte Direktive: die erste gilt
            if (name && !directives.has(name.toLowerCase())) directives.set(name.toLowerCase(), sources);
        }
        const list = directives.get("connect-src") || directives.get("default-src");
        if (list) lists.push(list);
    }
    return lists;
}

// Schema der Quelle => Schemata der Adresse, die es abdeckt (http deckt https ab usw.)
const SCHEMES = { "http:": ["http:", "https:"], "https:": ["https:"], "ws:": ["ws:", "wss:", "http:", "https:"], "wss:": ["wss:", "https:"] };
const schemeMatches = (source, actual) => source === actual || (SCHEMES[source] || []).includes(actual);
const DEFAULT_PORTS = { "http:": "80", "https:": "443", "ws:": "80", "wss:": "443" };
const HOST_SOURCE = /^(?:([a-z][a-z0-9+.-]*):\/\/)?(\*|(?:\*\.)?[a-z0-9_-]+(?:\.[a-z0-9_-]+)*)(?::(\*|\d+))?(\/[^?#]*)?$/i;

/** Erlaubt die Quelle (CSP Level 3: 'self', *, Schema, Host mit Port und Pfad) die Adresse? */
function sourceMatches(source, url) {
    const token = source.toLowerCase();
    if (token === "'self'") return url.origin === SCOPE.origin;
    if (token === "*") return /^(?:https?|wss?):$/.test(url.protocol);
    if (/^[a-z][a-z0-9+.-]*:$/.test(token)) return schemeMatches(token, url.protocol);
    // Sonst ein Host - 'none', 'unsafe-inline', Nonces und Hashes erlauben keinen Abruf
    const match = HOST_SOURCE.exec(source);
    if (!match) return false;
    const [, scheme, host, port, path] = match;
    // Ohne Schema: das der Website
    if (!schemeMatches(scheme ? scheme.toLowerCase() + ":" : SCOPE.protocol, url.protocol)) return false;
    const name = host.toLowerCase();
    // *.example.org: nur Subdomains, nicht example.org selbst
    if (name !== "*" && !(name.startsWith("*.") ? url.hostname.endsWith(name.slice(1)) : url.hostname === name)) return false;
    // Ohne Port nur der uebliche des Schemas (URL laesst ihn dann leer)
    if (!port ? url.port !== "" : port !== "*" && port !== (url.port || DEFAULT_PORTS[url.protocol])) return false;
    // Pfad mit Schraegstrich am Ende: alles darunter; sonst genau diese Datei
    return !path || (path.endsWith("/") ? url.pathname.startsWith(path) : url.pathname === path);
}

/** Erlauben alle Richtlinien die Adresse? */
function permits(lists, url) {
    return lists.every((list) => list.some((source) => sourceMatches(source, url)));
}

// Die Richtlinie kennt der Service Worker ab seiner Installation (sie liegt im Speicher "meta").
// Solange sie fehlt, holt er nur von der eigenen Herkunft - die Installation hat sie geprueft.
let rules = null;
const permitted = (url) => (rules ? permits(rules, url) : url.origin === SCOPE.origin);
const RULES_KEY = SCOPE.origin + SCOPE.pathname + "?djs_app=csp";

/** Richtlinie des eigenen Skripts neu holen und ablegen. Scheitert ohne Netz - oder wenn sie die Website selbst sperrt. */
async function readRules() {
    const response = await fetch(self.location.href, { cache: "no-store", credentials: "omit" });
    if (!response.ok) throw new Error("service worker " + response.status);
    const header = response.headers.get("Content-Security-Policy") || "";
    await (await caches.open(STORES.meta)).put(RULES_KEY, new Response(header, { headers: { "Content-Type": "text/plain" } }));
    rules = parsePolicy(header);
    return rules;
}

/** Richtlinie aus dem Speicher; fehlt sie dort (geloescht) und darf es ins Netz gehen, neu holen. */
async function loadRules(network) {
    if (rules) return rules;
    const hit = await (await caches.open(STORES.meta)).match(RULES_KEY);
    if (hit) {
        const text = await hit.text();
        if (!rules) rules = parsePolicy(text);
        return rules;
    }
    return network ? readRules() : null;
}

/* ---------- Speicher ---------- */

const open = (name) => caches.open(name);

async function lookup(key) {
    for (const name of [STORES.pinned, STORES.pages]) {
        const hit = await (await open(name)).match(key, { ignoreVary: true });
        if (hit) return hit;
    }
    return undefined;
}

function storable(response) {
    return (
        !!response &&
        response.status === 200 &&
        (response.type === "basic" || response.type === "default") &&
        /^text\/html\b/i.test(response.headers.get("Content-Type") || "") &&
        (response.headers.get(PRIVATE) || "").toLowerCase() !== "no"
    );
}

const ENTITIES = { amp: "&", lt: "<", gt: ">", quot: '"', apos: "'", nbsp: "\u00a0", ndash: "\u2013", mdash: "\u2014", hellip: "\u2026", laquo: "\u00ab", raquo: "\u00bb", bdquo: "\u201e", ldquo: "\u201c", rdquo: "\u201d", lsquo: "\u2018", rsquo: "\u2019" };
function decode(text) {
    return text.replace(/&(#x[0-9a-f]+|#\d+|[a-z]+);/gi, (all, code) => {
        if (code[0] !== "#") return ENTITIES[code.toLowerCase()] ?? all;
        const number = code[1] === "x" || code[1] === "X" ? parseInt(code.slice(2), 16) : parseInt(code.slice(1), 10);
        return Number.isFinite(number) && number > 0 && number <= 0x10ffff ? String.fromCodePoint(number) : all;
    });
}

function titleOf(html) {
    const match = /<title\b[^>]*>([\s\S]*?)<\/title>/i.exec(html);
    return match ? decode(match[1]).replace(/\s+/g, " ").trim() : "";
}

/**
 * Seite speichern: als eigene Antwort ohne Umleitung (Safari liefert sonst nichts aus) und mit
 * Zeitpunkt, Titel und Art in eigenen Kopfzeilen. "stamp": Zeitpunkt des Abrufs - beim Umsortieren
 * bleibt der alte. Liefert den Text der Seite.
 */
async function putPage(name, key, response, kind, limit, stamp) {
    const html = await response.text();
    const headers = new Headers(response.headers);
    // Der Text ist schon entpackt; Laenge und Packverfahren stimmen nicht mehr
    headers.delete("Content-Encoding");
    headers.delete("Content-Length");
    headers.set(STAMP, String(stamp || Date.now()));
    headers.set(TITLE, encodeURIComponent(titleOf(html)));
    headers.set(KIND, kind);
    const copy = new Response(html, { status: response.status, statusText: response.statusText, headers });
    const store = await open(name);
    // Loeschen und neu ablegen: Die Seite rueckt ans Ende, die aeltesten stehen vorn
    await store.delete(key, { ignoreVary: true });
    await store.put(key, copy);
    if (limit > 0) await trim(store, limit);
    return html;
}

/** Abgelegte Seite in einen anderen Speicher oder unter eine andere Art ruecken. */
async function move(key, hit, from, to, kind) {
    const limit = to === STORES.pages ? LIMITS.pages : 0;
    await putPage(to, key, hit, kind, limit, Number(hit.headers.get(STAMP) || 0));
    if (from !== to) await (await open(from)).delete(key, { ignoreVary: true });
}

async function putAsset(request, response) {
    try {
        const store = await open(STORES.assets);
        await store.put(request, response);
        await trim(store, LIMITS.assets);
    } catch (e) {
        // Teilantworten (206), Vary: * oder ein voller Speicher - die Datei kommt dann eben aus dem Netz
    }
}

async function trim(store, limit) {
    const keys = await store.keys();
    for (let i = 0; i < keys.length - limit; i += 1) await store.delete(keys[i]);
}

/** Besuchte Seite ablegen - eine gemerkte bleibt gemerkt und wird nur erneuert. */
async function keep(key, response) {
    const pinned = await (await open(STORES.pinned)).match(key, { ignoreVary: true });
    if (pinned) return putPage(STORES.pinned, key, response, pinned.headers.get(KIND) || "pin", 0);
    return putPage(STORES.pages, key, response, "page", LIMITS.pages);
}

const fresh = (response) => !!response && Date.now() - Number(response.headers.get(STAMP) || 0) < CONFIG.refresh * 1000;

/* ---------- Abrufe ---------- */

function withTimeout(promise, ms) {
    return new Promise((resolve, reject) => {
        const timer = setTimeout(() => reject(new Error("timeout")), ms);
        promise.then(
            (value) => {
                clearTimeout(timer);
                resolve(value);
            },
            (error) => {
                clearTimeout(timer);
                reject(error);
            },
        );
    });
}

async function navigate(event, key) {
    const network = (async () => {
        const preloaded = event.preloadResponse ? await event.preloadResponse.catch(() => undefined) : undefined;
        const response = preloaded || (await fetch(event.request));
        if (storable(response) && !response.redirected) {
            await keep(key, response.clone()).catch(() => undefined);
        }
        return response;
    })();
    event.waitUntil(network.then(() => undefined, () => undefined));

    const cached = await lookup(key);
    if (!cached) {
        try {
            return await network;
        } catch (e) {
            return offlinePage(key);
        }
    }
    try {
        const response = await withTimeout(network, CONFIG.timeout);
        return response.status >= 500 ? cached : response;
    } catch (e) {
        return cached;
    }
}

function staleWhileRevalidate(event, request) {
    const update = fetch(request).then((response) => {
        if (response.ok || response.type === "opaque") return putAsset(request, response.clone()).then(() => response);
        return response;
    });
    event.waitUntil(update.then(() => undefined, () => undefined));
    return open(STORES.assets)
        .then((store) => store.match(request, { ignoreVary: true }))
        .then((cached) => (cached && !(cached.type === "opaque" && request.mode === "cors") ? cached : update));
}

async function networkFirst(request) {
    const store = await open(STORES.assets);
    try {
        const response = await fetch(request);
        if (response.ok) await putAsset(request, response.clone());
        return response;
    } catch (error) {
        const cached = await store.match(request, { ignoreVary: true });
        if (cached) return cached;
        throw error;
    }
}

/** Ersatzseite der Sprache, deren Adresse am laengsten mit der verlangten uebereinstimmt. */
async function offlinePage(key) {
    const store = await open(STORES.pinned);
    let best = null;
    let length = -1;
    for (const request of await store.keys()) {
        if (!isOffline(request.url)) continue;
        const base = request.url.split("?")[0];
        if (key.startsWith(base) && base.length > length) {
            best = request;
            length = base.length;
        }
    }
    const page = best && (await store.match(best));
    if (page) return page;
    const text = (value) => String(value || "").replace(/[&<>"]/g, (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;" })[c]);
    return new Response(
        '<!DOCTYPE html><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>' + text(CONFIG.strings.title) +
            '</title><body style="font:16px/1.5 system-ui,sans-serif;max-width:40rem;margin:2rem auto;padding:0 1.25rem"><h1>' + text(CONFIG.strings.title) +
            "</h1><p>" + text(CONFIG.strings.text) + "</p></body>",
        { status: 503, headers: { "Content-Type": "text/html; charset=utf-8" } },
    );
}

/* ---------- Seiten und Dateien auf Wunsch speichern ---------- */

const attribute = (tag, name) => {
    const match = new RegExp("\\s" + name + "\\s*=\\s*(?:\"([^\"]*)\"|'([^']*)'|([^\\s>]+))", "i").exec(tag);
    return match ? decode(match[1] ?? match[2] ?? match[3] ?? "") : "";
};

/**
 * Skripte und Stile einer Seite (dazu, was sie vorlaedt): absolute Adresse => { destination, cors }.
 * cors: Die Seite fordert die Datei mit crossorigin an (Schriften immer) - eine undurchsichtige
 * Antwort taete es dann nicht.
 */
function assetsOf(html, base) {
    const found = new Map();
    const add = (tag, src, destination) => {
        if (!src) return;
        try {
            const url = new URL(src, base);
            url.hash = "";
            if (assetKind(url, destination)) found.set(url.href, { destination, cors: destination === "font" || /\scrossorigin\b/i.test(tag) || /^module$/i.test(attribute(tag, "type")) });
        } catch (e) {
            // keine gueltige Adresse
        }
    };
    for (const [tag] of html.matchAll(/<script\b[^>]*>/gi)) add(tag, attribute(tag, "src"), "script");
    for (const [tag] of html.matchAll(/<link\b[^>]*>/gi)) {
        const rel = attribute(tag, "rel").toLowerCase().split(/\s+/);
        const as = attribute(tag, "as").toLowerCase();
        if (rel.includes("stylesheet")) add(tag, attribute(tag, "href"), "style");
        else if (rel.includes("modulepreload")) add(tag + " crossorigin", attribute(tag, "href"), "script");
        else if (rel.includes("preload") && ["style", "script", "font"].includes(as)) add(tag, attribute(tag, "href"), as);
    }
    return found;
}

/** Schriften, die ein Stylesheet nachlaedt (url(...) auf .woff2/.woff). */
function fontsOf(css, base) {
    const found = new Map();
    for (const match of css.matchAll(/url\(\s*(["']?)([^"')]+?)\1\s*\)/gi)) {
        try {
            const url = new URL(match[2], base);
            url.hash = "";
            if (/\.woff2?$/i.test(url.pathname) && assetKind(url, "font")) found.set(url.href, { destination: "font", cors: true });
        } catch (e) {
            // keine gueltige Adresse
        }
    }
    return found;
}

/** Dateien holen, die noch nicht im Speicher liegen; Stylesheets bringen ihre Schriften mit. */
async function storeAssets(entries) {
    const store = await open(STORES.assets);
    const queue = Array.from(entries);
    const seen = new Set(queue.map(([href]) => href));
    let stored = 0;
    await pool(queue, 4, async ([href, { destination, cors }]) => {
        const url = new URL(href);
        // Verbotenes gar nicht erst versuchen: Der Abruf scheiterte, die Seite laedt es selbst
        if (!permitted(url) || (await store.match(href, { ignoreVary: true }))) return;
        const foreign = url.origin !== SCOPE.origin;
        try {
            const response = await fetch(href, foreign ? { mode: cors ? "cors" : "no-cors", credentials: "omit" } : { credentials: "same-origin" });
            if (!(response.ok || response.type === "opaque")) return;
            if (destination === "style" && response.type !== "opaque") {
                const css = await response.clone().text();
                for (const entry of fontsOf(css, href)) {
                    if (!seen.has(entry[0])) {
                        seen.add(entry[0]);
                        queue.push(entry);
                    }
                }
            }
            await putAsset(href, response);
            stored += 1;
        } catch (e) {
            // ohne Netz oder gesperrt: beim naechsten Aufruf der Seite
        }
    });
    return stored;
}

/** Hoechstens "limit" Aufgaben gleichzeitig; die Liste darf waehrenddessen wachsen. */
async function pool(list, limit, task) {
    let next = 0;
    const worker = async () => {
        while (next < list.length) {
            const item = list[next];
            next += 1;
            await task(item);
        }
    };
    await Promise.all(Array.from({ length: limit }, worker));
}

/**
 * Seite holen und ablegen, mit ihren Skripten und Stilen. Ohne Anmeldung geholt: So liegt die Fassung
 * fuer alle Besucher im Speicher, auch wenn gerade jemand angemeldet ist.
 */
async function storePage(key, kind) {
    const response = await fetch(key, { credentials: "omit", redirect: "follow" });
    if (!storable(response)) return false;
    const target = response.redirected ? pageKey(response.url) : key;
    if (!target) return false;
    const pinned = kind !== "page";
    const html = await putPage(pinned ? STORES.pinned : STORES.pages, target, response, kind, pinned ? 0 : LIMITS.pages);
    // Nicht doppelt ablegen: eine frueher besuchte Seite, die jetzt gemerkt ist, und umgekehrt
    await (await open(pinned ? STORES.pages : STORES.pinned)).delete(target, { ignoreVary: true });
    await storeAssets(assetsOf(html, target));
    return true;
}

/**
 * Seite in der verlangten Art bereithalten ("base", "pin" oder "page"). Eine Grundseite bleibt
 * Grundseite, eine gemerkte wird durch einen Besuch nicht zur besuchten. Liegt sie frisch vor,
 * rueckt sie nur an die richtige Stelle, sonst wird sie neu geholt.
 */
async function ensure(key, kind) {
    const pinned = await open(STORES.pinned);
    const inPinned = await pinned.match(key, { ignoreVary: true });
    const hit = inPinned || (await (await open(STORES.pages)).match(key, { ignoreVary: true }));
    const have = hit ? hit.headers.get(KIND) || "page" : "";
    const target = have === "base" || (have === "pin" && kind === "page") ? have : kind;
    if (fresh(hit)) {
        const from = inPinned ? STORES.pinned : STORES.pages;
        const to = target === "page" ? STORES.pages : STORES.pinned;
        if (target !== have || from !== to) await move(key, hit, from, to, target);
        return true;
    }
    return storePage(key, target);
}

/**
 * Nachricht "store":
 *   base   Startseite und Ersatzseite der Sprache - bleiben immer
 *   pin    die vollstaendige Liste der gemerkten Seiten: neue holen, nicht mehr gemerkte wandern zu den besuchten
 *   pages  Seiten, die jetzt gespeichert werden sollen (z. B. die gerade offene)
 *   assets Dateien, die die offene Seite schon geladen hat (Resource Timing)
 */
async function storeAll(data) {
    const result = { stored: 0, failed: [] };
    // Ohne bekannte Richtlinie blieben fremde Dateien aussen vor
    await loadRules(true).catch(() => null);
    const keys = (list) => (Array.isArray(list) ? list.map(pageKey).filter(Boolean) : []);
    const run = async (key, kind) => {
        try {
            if (await ensure(key, kind)) result.stored += 1;
            else result.failed.push(key);
        } catch (e) {
            result.failed.push(key);
        }
    };

    for (const key of keys(data.base)) await run(key, "base");

    if (Array.isArray(data.pin)) {
        const wanted = new Set(keys(data.pin));
        const pinned = await open(STORES.pinned);
        for (const request of await pinned.keys()) {
            const hit = await pinned.match(request);
            if (!hit || hit.headers.get(KIND) !== "pin" || wanted.has(request.url)) continue;
            await move(request.url, hit, STORES.pinned, STORES.pages, "page");
        }
        await pool(Array.from(wanted), 3, (key) => run(key, "pin"));
    }

    for (const key of keys(data.pages)) await run(key, "page");

    if (Array.isArray(data.assets)) {
        const entries = new Map();
        for (const href of data.assets) {
            try {
                const url = new URL(href, SCOPE);
                url.hash = "";
                const destination = /\.css$/i.test(url.pathname) ? "style" : /\.m?js$/i.test(url.pathname) ? "script" : /\.(?:woff2?|ttf|otf|eot)$/i.test(url.pathname) ? "font" : "";
                // Was die Seite schon geladen hat, kam mit ihrem eigenen Modus - fremde Dateien hier nur mit CORS
                if (assetKind(url, destination)) entries.set(url.href, { destination, cors: destination === "font" || url.origin !== SCOPE.origin });
            } catch (e) {
                // keine gueltige Adresse
            }
        }
        result.assets = await storeAssets(entries);
    }
    return result;
}

async function status() {
    const pages = [];
    const seen = new Set();
    for (const name of [STORES.pinned, STORES.pages]) {
        const store = await open(name);
        for (const request of await store.keys()) {
            if (seen.has(request.url) || isOffline(request.url)) continue;
            seen.add(request.url);
            const hit = await store.match(request);
            if (!hit) continue;
            let title = "";
            try {
                title = decodeURIComponent(hit.headers.get(TITLE) || "");
            } catch (e) {
                title = "";
            }
            pages.push({ url: request.url, title, stored: Number(hit.headers.get(STAMP) || 0), pinned: hit.headers.get(KIND) === "pin" });
        }
    }
    const assets = (await (await open(STORES.assets)).keys()).length;
    return { pages, assets };
}

async function clear() {
    for (const name of await caches.keys()) {
        if (name.startsWith(PREFIX)) await caches.delete(name);
    }
    return {};
}

/* ---------- Lebenslauf ---------- */

self.addEventListener("install", (event) => {
    self.skipWaiting();
    if (!CONFIG.enabled) return;
    event.waitUntil(
        (async () => {
            // Die Richtlinie kann sich mit dem Skript geaendert haben. Ist sie nicht zu lesen oder
            // sperrt sie die Website selbst, bricht die Installation ab: Der Service Worker koennte
            // keine Seite holen und finge sie trotzdem ab. Die Seite meldet dann "nicht moeglich".
            await readRules();
            if (!permits(rules, SCOPE)) throw new Error("Content-Security-Policy: connect-src");
            const key = CONFIG.offline ? pageKey(CONFIG.offline) : null;
            if (key) await ensure(key, "base").catch(() => false);
        })(),
    );
});

self.addEventListener("activate", (event) => {
    event.waitUntil(
        (async () => {
            const keep = new Set(Object.values(STORES));
            for (const name of await caches.keys()) {
                if (name.startsWith(PREFIX) && (!CONFIG.enabled || !keep.has(name))) await caches.delete(name);
            }
            if (!CONFIG.enabled) {
                await self.registration.unregister();
                return;
            }
            if (self.registration.navigationPreload) await self.registration.navigationPreload.enable().catch(() => undefined);
            await self.clients.claim();
        })(),
    );
});

self.addEventListener("message", (event) => {
    const data = event.data || {};
    const port = event.ports && event.ports[0];
    const reply = (message) => {
        if (port) port.postMessage(message);
    };
    const jobs = { store: () => storeAll(data), status, clear };
    if (!CONFIG.enabled || !Object.prototype.hasOwnProperty.call(jobs, data.type)) {
        reply({ ok: false, error: "unknown" });
        return;
    }
    event.waitUntil(
        jobs[data.type]().then(
            (result) => reply(Object.assign({ ok: true }, result)),
            (error) => reply({ ok: false, error: String((error && error.message) || error) }),
        ),
    );
});

if (CONFIG.enabled) {
    // Nach einem Neustart (der Browser beendet ruhende Service Worker) die Richtlinie aus dem Speicher
    loadRules(false).catch(() => null);

    self.addEventListener("fetch", (event) => {
        const request = event.request;
        if (request.method !== "GET") return;
        let url;
        try {
            url = new URL(request.url);
        } catch (e) {
            return;
        }
        // Was der Service Worker nicht holen darf, holt die Seite selbst (Content-Security-Policy)
        if (!permitted(url)) return;
        if (request.mode === "navigate") {
            const key = within(url) && !never(url) ? pageKey(url.href) : null;
            if (key) event.respondWith(navigate(event, key));
            return;
        }
        if (isData(url)) {
            event.respondWith(networkFirst(request));
            return;
        }
        if (assetKind(url, request.destination)) event.respondWith(staleWhileRevalidate(event, request));
    });
}
