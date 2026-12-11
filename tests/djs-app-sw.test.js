/*
 * Created on   : Fri Dec 11 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : djs-app-sw.test.js
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 *
 * Tests fuer den Service Worker der Web-App (assets/js/djs-app-sw.js): node --test "tests/*.test.js"
 *
 * Das Skript laeuft in einer eigenen Umgebung mit nachgebautem Speicher (Cache Storage), Netz (fetch)
 * und Ereignissen - so wie es PHP ausliefert: mit self.DJS_APP davor.
 */
"use strict";

const test = require("node:test");
const assert = require("node:assert/strict");
const fs = require("node:fs");
const path = require("node:path");
const vm = require("node:vm");

const SOURCE = fs.readFileSync(path.join(__dirname, "..", "assets", "js", "djs-app-sw.js"), "utf8");
const ORIGIN = "https://example.org";

/* ---------- Nachbauten ---------- */

class MemoryCache {
    constructor() {
        this.entries = [];
    }
    static key(request) {
        return (typeof request === "string" ? request : request.url).split("#")[0];
    }
    async match(request) {
        const entry = this.entries.find((item) => item.key === MemoryCache.key(request));
        return entry ? entry.response.clone() : undefined;
    }
    async put(request, response) {
        const key = MemoryCache.key(request);
        this.entries = this.entries.filter((item) => item.key !== key);
        this.entries.push({ key, response });
    }
    async delete(request) {
        const key = MemoryCache.key(request);
        const before = this.entries.length;
        this.entries = this.entries.filter((item) => item.key !== key);
        return before !== this.entries.length;
    }
    async keys() {
        return this.entries.map((item) => ({ url: item.key }));
    }
}

class MemoryStorage {
    constructor() {
        this.stores = new Map();
    }
    async open(name) {
        if (!this.stores.has(name)) this.stores.set(name, new MemoryCache());
        return this.stores.get(name);
    }
    async keys() {
        return Array.from(this.stores.keys());
    }
    async delete(name) {
        return this.stores.delete(name);
    }
    /** Adressen eines Speichers, fuer die Pruefungen */
    urls(name) {
        return this.stores.has(name) ? this.stores.get(name).entries.map((item) => item.key) : [];
    }
}

/** Undurchsichtige Antwort (fremde Herkunft ohne CORS) - Node kann sie nicht selbst bauen */
const opaque = () => {
    const response = { type: "opaque", ok: false, status: 0, redirected: false, headers: new Headers(), clone: () => response };
    return response;
};

/** Werte aus der Umgebung des Skripts als gewoehnliche Werte (deepStrictEqual vergleicht sonst auch die Prototypen) */
const plain = (value) => JSON.parse(JSON.stringify(value));

const html = (title, body = "", headers = {}) =>
    new Response("<!DOCTYPE html><html><head><title>" + title + "</title>" + body + "</head><body></body></html>", {
        status: 200,
        headers: Object.assign({ "Content-Type": "text/html; charset=UTF-8" }, headers),
    });

/** Netz: je Adresse eine Antwort (Funktion), "offline" wirft wie fetch ohne Verbindung */
function network() {
    const net = { routes: new Map(), calls: [], offline: false };
    net.fetch = async (request, init) => {
        const url = typeof request === "string" ? request : request.url;
        net.calls.push({ url, init: init || {} });
        if (net.offline) throw new TypeError("Failed to fetch");
        const route = net.routes.get(url.split("#")[0]);
        if (!route) return new Response("nicht gefunden", { status: 404, headers: { "Content-Type": "text/html" } });
        return route(request, init);
    };
    return net;
}

/**
 * Service Worker laden. csp: Kopfzeile Content-Security-Policy, mit der sein Skript ausgeliefert
 * wird (undefined: keine). caches: Speicher eines frueheren Laufs (Neustart des Service Workers).
 */
function load(config = {}, scope = ORIGIN + "/", { csp, caches = new MemoryStorage() } = {}) {
    const handlers = {};
    const net = network();
    const script = ORIGIN + "/?djs_app=sw";
    net.routes.set(script, () => new Response("// sw", { headers: Object.assign({ "Content-Type": "application/javascript" }, csp === undefined ? {} : { "Content-Security-Policy": csp }) }));
    const registration = {
        scope,
        unregistered: false,
        navigationPreload: { enable: async () => undefined },
        unregister: async () => {
            registration.unregistered = true;
            return true;
        },
    };
    const self = {
        DJS_APP: Object.assign({ enabled: true, version: "1", offline: ORIGIN + "/?djs_app=offline", data: [], limits: { pages: 60, assets: 400 }, timeout: 50, refresh: 86400, strings: { title: "Offline", text: "Nicht gespeichert" } }, config),
        registration,
        location: new URL(script),
        clients: { claim: async () => undefined },
        skipWaiting: () => undefined,
        addEventListener: (type, handler) => {
            handlers[type] = handler;
        },
    };
    const context = { self, caches, fetch: net.fetch, Response, Headers, URL, setTimeout, clearTimeout, console, Promise, Map, Set };
    vm.createContext(context);
    vm.runInContext("Date.now = () => (globalThis.__now !== undefined ? globalThis.__now : 1e12);", context);
    vm.runInContext(SOURCE, context);

    /** Ereignis ausloesen; liefert die Antwort (respondWith) und wartet auf alle waitUntil */
    const dispatch = async (type, init = {}) => {
        const pending = [];
        let response;
        const event = Object.assign({ respondWith: (value) => (response = Promise.resolve(value)), waitUntil: (value) => pending.push(value) }, init);
        if (!handlers[type]) return { handled: false };
        handlers[type](event);
        let result;
        let error;
        try {
            result = response ? await response : undefined;
        } catch (e) {
            // Abgelehnte Antwort: der Browser meldete einen Netzfehler
            error = e;
        }
        const settled = await Promise.allSettled(pending);
        // putPage und Hintergrund-Updates laufen in den waitUntil-Ketten weiter
        await new Promise((resolve) => setTimeout(resolve, 5));
        // failed: eine waitUntil-Kette scheiterte (bei install: Installation abgebrochen)
        return { handled: response !== undefined, response: result, error, failed: settled.some((item) => item.status === "rejected") };
    };
    const page = (url) => dispatch("fetch", { request: { url, method: "GET", mode: "navigate", destination: "document" } });
    const asset = (url, destination, mode = "no-cors") => dispatch("fetch", { request: { url, method: "GET", mode, destination } });
    const message = async (data) => {
        let reply;
        const port = { postMessage: (value) => (reply = value) };
        await dispatch("message", { data, ports: [port] });
        return reply;
    };
    const now = (value) => {
        context.__now = value;
    };
    const stores = {
        pinned: "djs-app:" + new URL(scope).pathname + ":pinned:1",
        pages: "djs-app:" + new URL(scope).pathname + ":pages:1",
        assets: "djs-app:" + new URL(scope).pathname + ":assets:1",
        meta: "djs-app:" + new URL(scope).pathname + ":meta:1",
    };
    return { handlers, caches, net, registration, dispatch, page, asset, message, now, stores, context };
}

/* ---------- Seiten ---------- */

test("Seite mit Netz: kommt aus dem Netz und wird gespeichert", async () => {
    const sw = load();
    sw.net.routes.set(ORIGIN + "/toolbox/zins/", () => html("Zinsrechner &#8211; Toolbox"));
    const { handled, response } = await sw.page(ORIGIN + "/toolbox/zins/#calc&e=1");
    assert.equal(handled, true);
    assert.match(await response.text(), /Zinsrechner/);
    assert.deepEqual(sw.caches.urls(sw.stores.pages), [ORIGIN + "/toolbox/zins/"]);
    const stored = await (await sw.caches.open(sw.stores.pages)).match(ORIGIN + "/toolbox/zins/");
    assert.equal(decodeURIComponent(stored.headers.get("X-DJS-App-Title")), "Zinsrechner – Toolbox");
    assert.equal(stored.headers.get("X-DJS-App-Kind"), "page");
});

test("Seite ohne Netz: die gespeicherte Fassung", async () => {
    const sw = load();
    sw.net.routes.set(ORIGIN + "/toolbox/zins/", () => html("Zins"));
    await sw.page(ORIGIN + "/toolbox/zins/");
    sw.net.offline = true;
    const { response } = await sw.page(ORIGIN + "/toolbox/zins/");
    assert.match(await response.text(), /<title>Zins<\/title>/);
});

test("Langsames Netz: nach dem Timeout die gespeicherte Fassung, danach wird sie erneuert", async () => {
    const sw = load({ timeout: 20 });
    let version = "alt";
    sw.net.routes.set(ORIGIN + "/a/", () => html(version));
    await sw.page(ORIGIN + "/a/");
    version = "neu";
    sw.net.routes.set(ORIGIN + "/a/", () => new Promise((resolve) => setTimeout(() => resolve(html("neu")), 80)));
    const { response } = await sw.page(ORIGIN + "/a/");
    assert.match(await response.text(), /alt/);
    await new Promise((resolve) => setTimeout(resolve, 120));
    const stored = await (await sw.caches.open(sw.stores.pages)).match(ORIGIN + "/a/");
    assert.match(await stored.text(), /neu/);
});

test("Serverfehler: die gespeicherte Fassung statt der Fehlerseite", async () => {
    const sw = load();
    sw.net.routes.set(ORIGIN + "/a/", () => html("gut"));
    await sw.page(ORIGIN + "/a/");
    sw.net.routes.set(ORIGIN + "/a/", () => new Response("kaputt", { status: 502, headers: { "Content-Type": "text/html" } }));
    const { response } = await sw.page(ORIGIN + "/a/");
    assert.match(await response.text(), /gut/);
});

test("Ohne Netz und ohne Fassung: Ersatzseite der Sprache, deren Adresse am besten passt", async () => {
    const sw = load();
    sw.net.routes.set(ORIGIN + "/?djs_app=offline", () => html("Offline DE"));
    sw.net.routes.set(ORIGIN + "/en/?djs_app=offline", () => html("Offline EN"));
    assert.equal((await sw.message({ type: "store", base: [ORIGIN + "/?djs_app=offline", ORIGIN + "/en/?djs_app=offline"] })).stored, 2);
    sw.net.offline = true;
    assert.match(await (await sw.page(ORIGIN + "/en/toolbox/x/")).response.text(), /Offline EN/);
    assert.match(await (await sw.page(ORIGIN + "/toolbox/x/")).response.text(), /Offline DE/);
    assert.match(await (await sw.page(ORIGIN + "/enten/")).response.text(), /Offline DE/);
});

test("Ohne Netz, ohne Fassung und ohne Ersatzseite: kurze Meldung mit 503", async () => {
    const sw = load({ strings: { title: "Sie sind <offline>", text: "Noch nicht gespeichert" } });
    sw.net.offline = true;
    const { response } = await sw.page(ORIGIN + "/x/");
    assert.equal(response.status, 503);
    const text = await response.text();
    assert.match(text, /Sie sind &lt;offline&gt;/);
    assert.match(text, /Noch nicht gespeichert/);
});

test("Nicht gespeichert: X-DJS-App-Cache: no, Fehlerseiten, keine HTML-Seite", async () => {
    const sw = load();
    sw.net.routes.set(ORIGIN + "/privat/", () => html("privat", "", { "X-DJS-App-Cache": "no" }));
    sw.net.routes.set(ORIGIN + "/datei.pdf", () => new Response("%PDF", { status: 200, headers: { "Content-Type": "application/pdf" } }));
    await sw.page(ORIGIN + "/privat/");
    await sw.page(ORIGIN + "/fehlt/");
    await sw.page(ORIGIN + "/datei.pdf");
    assert.deepEqual(sw.caches.urls(sw.stores.pages), []);
});

test("Gar nicht angefasst: Backend, Anmeldung, REST, Suche, Vorschau, andere Herkunft, ausserhalb des Bereichs", async () => {
    const sw = load({}, ORIGIN + "/zwei/");
    for (const url of [
        ORIGIN + "/zwei/wp-admin/",
        ORIGIN + "/zwei/wp-login.php",
        ORIGIN + "/zwei/wp-json/wp/v2/posts",
        ORIGIN + "/zwei/?s=zins",
        ORIGIN + "/zwei/?p=5&preview=true",
        ORIGIN + "/zwei/feed/",
        "https://other.example/zwei/",
        ORIGIN + "/eins/",
        ORIGIN + "/zweite/",
    ]) {
        assert.equal((await sw.page(url)).handled, false, url);
    }
    assert.equal((await sw.page(ORIGIN + "/zwei/toolbox/")).handled, true);
});

test("Besuchte Seiten: die aeltesten fallen heraus, ein erneuter Besuch rueckt nach hinten", async () => {
    const sw = load({ limits: { pages: 3 } });
    for (const name of ["a", "b", "c", "d", "e"]) sw.net.routes.set(ORIGIN + "/" + name + "/", () => html(name));
    for (const name of ["a", "b", "c"]) await sw.page(ORIGIN + "/" + name + "/");
    await sw.page(ORIGIN + "/a/");
    await sw.page(ORIGIN + "/d/");
    assert.deepEqual(sw.caches.urls(sw.stores.pages), ["c", "a", "d"].map((name) => ORIGIN + "/" + name + "/"));
});

/* ---------- Dateien und Daten ---------- */

test("Dateien: gespeicherte sofort, im Hintergrund erneuert", async () => {
    const sw = load();
    let body = "v1";
    sw.net.routes.set(ORIGIN + "/wp-content/a.css?ver=1", () => new Response(body, { headers: { "Content-Type": "text/css" } }));
    assert.equal(await (await sw.asset(ORIGIN + "/wp-content/a.css?ver=1", "style")).response.text(), "v1");
    body = "v2";
    assert.equal(await (await sw.asset(ORIGIN + "/wp-content/a.css?ver=1", "style")).response.text(), "v1");
    assert.equal(await (await sw.asset(ORIGIN + "/wp-content/a.css?ver=1", "style")).response.text(), "v2");
    sw.net.offline = true;
    assert.equal(await (await sw.asset(ORIGIN + "/wp-content/a.css?ver=1", "style")).response.text(), "v2");
});

test("Dateien fremder Herkunft: Skripte ja, Bilder nein; undurchsichtig nie fuer eine CORS-Anfrage", async () => {
    const sw = load();
    // Fremdes erst, wenn die Richtlinie bekannt ist (Installation)
    assert.equal((await sw.asset("https://cdn.example/lib.js", "script")).handled, false);
    await sw.dispatch("install");
    assert.equal((await sw.asset("https://cdn.example/lib.js", "script")).handled, true);
    assert.equal((await sw.asset("https://stats.example/pixel.gif", "image")).handled, false);
    assert.equal((await sw.asset(ORIGIN + "/wp-content/bild.png", "image")).handled, true);

    sw.net.routes.set("https://cdn.example/sri.js", () => opaque());
    await sw.asset("https://cdn.example/sri.js", "script");
    sw.net.routes.set("https://cdn.example/sri.js", () => new Response("cors", { status: 200 }));
    const { response } = await sw.asset("https://cdn.example/sri.js", "script", "cors");
    assert.equal(await response.text(), "cors");
});

test("Daten aus 'data': zuerst das Netz, ohne Netz gespeichert; anderes REST bleibt draussen", async () => {
    const sw = load({ data: [{ path: "/wp-json/djs/v1/tools", route: "/djs/v1/tools" }] });
    let body = "[1]";
    sw.net.routes.set(ORIGIN + "/wp-json/djs/v1/tools", () => new Response(body, { headers: { "Content-Type": "application/json" } }));
    sw.net.routes.set(ORIGIN + "/en/wp-json/djs/v1/tools?djs_lang=en", () => new Response("[2]", { headers: { "Content-Type": "application/json" } }));
    const get = (url) => sw.dispatch("fetch", { request: { url, method: "GET", mode: "cors", destination: "" } });
    assert.equal(await (await get(ORIGIN + "/wp-json/djs/v1/tools")).response.text(), "[1]");
    assert.equal(await (await get(ORIGIN + "/en/wp-json/djs/v1/tools?djs_lang=en")).response.text(), "[2]");
    body = "[3]";
    assert.equal(await (await get(ORIGIN + "/wp-json/djs/v1/tools")).response.text(), "[3]");
    sw.net.offline = true;
    assert.equal(await (await get(ORIGIN + "/wp-json/djs/v1/tools")).response.text(), "[3]");
    assert.equal((await get(ORIGIN + "/wp-json/wp/v2/posts")).handled, false);
    const plainRoute = await get(ORIGIN + "/?rest_route=/djs/v1/tools");
    assert.equal(plainRoute.handled, true);
    assert.ok(plainRoute.error, "ohne Netz und ohne Fassung: Netzfehler");
});

/* ---------- Nachrichten ---------- */

test("store: Seite mit Skripten, Stilen, vorgeladenen Schriften und den Schriften aus dem CSS", async () => {
    const sw = load();
    const head =
        '<link rel="stylesheet" id="t" href="/wp-content/theme.css?ver=1&#038;x=2" media="all">' +
        "<link rel='preload' as='font' href='https://fonts.example/i.woff2' crossorigin>" +
        '<script src="https://cdn.example/lib.js" integrity="sha384-x" crossorigin="anonymous"></script>' +
        '<script src="/wp-content/calc.js?ver=3" defer></script>' +
        '<link rel="icon" href="/favicon.png">';
    sw.net.routes.set(ORIGIN + "/toolbox/zins/", () => html("Zins", head));
    sw.net.routes.set(ORIGIN + "/wp-content/theme.css?ver=1&x=2", () => new Response("@font-face{src:url(fonts/a.woff2) format('woff2'),url('fonts/a.ttf')}", { headers: { "Content-Type": "text/css" } }));
    for (const url of ["https://fonts.example/i.woff2", "https://cdn.example/lib.js", ORIGIN + "/wp-content/calc.js?ver=3", ORIGIN + "/wp-content/fonts/a.woff2"]) {
        sw.net.routes.set(url, () => new Response("x", { status: 200 }));
    }
    const reply = await sw.message({ type: "store", pages: [ORIGIN + "/toolbox/zins/#calc"] });
    assert.equal(reply.ok, true);
    assert.equal(reply.stored, 1);
    assert.deepEqual(sw.caches.urls(sw.stores.assets).sort(), [
        "https://cdn.example/lib.js",
        ORIGIN + "/wp-content/calc.js?ver=3",
        ORIGIN + "/wp-content/fonts/a.woff2",
        ORIGIN + "/wp-content/theme.css?ver=1&x=2",
        "https://fonts.example/i.woff2",
    ]);
    // a.ttf steht neben a.woff2 - der Browser nimmt woff2, die ttf bleibt draussen
    const modes = Object.fromEntries(sw.net.calls.map((call) => [call.url, call.init.mode || "same-origin"]));
    assert.equal(modes["https://cdn.example/lib.js"], "cors", "crossorigin verlangt CORS");
    assert.equal(modes["https://fonts.example/i.woff2"], "cors", "Schriften immer mit CORS");
    // Seiten ohne Anmeldung geholt
    assert.equal(sw.net.calls.find((call) => call.url === ORIGIN + "/toolbox/zins/").init.credentials, "omit");
});

test("store pin: gemerkte bleiben, nicht mehr gemerkte wandern zu den besuchten - mit ihrem alten Zeitpunkt", async () => {
    const sw = load({ limits: { pages: 2 } });
    for (const name of ["a", "b", "c", "d", "e"]) sw.net.routes.set(ORIGIN + "/" + name + "/", () => html(name));
    sw.now(1000);
    await sw.message({ type: "store", pin: [ORIGIN + "/a/", ORIGIN + "/b/", "https://other.example/x/"] });
    assert.deepEqual(sw.caches.urls(sw.stores.pinned), [ORIGIN + "/a/", ORIGIN + "/b/"]);
    // Viele Besuche verdraengen keine gemerkte Seite
    sw.now(2000);
    for (const name of ["c", "d", "e"]) await sw.page(ORIGIN + "/" + name + "/");
    assert.deepEqual(sw.caches.urls(sw.stores.pinned), [ORIGIN + "/a/", ORIGIN + "/b/"]);
    // Ein Besuch macht aus einer gemerkten keine besuchte
    await sw.page(ORIGIN + "/a/");
    assert.equal(sw.caches.urls(sw.stores.pages).includes(ORIGIN + "/a/"), false);
    // b nicht mehr gemerkt
    sw.now(3000);
    const calls = sw.net.calls.length;
    await sw.message({ type: "store", pin: [ORIGIN + "/a/"] });
    assert.equal(sw.net.calls.length, calls, "frische Seiten werden nicht neu geholt");
    assert.deepEqual(sw.caches.urls(sw.stores.pinned), [ORIGIN + "/a/"]);
    assert.equal(sw.caches.urls(sw.stores.pages).includes(ORIGIN + "/b/"), true);
    const moved = await (await sw.caches.open(sw.stores.pages)).match(ORIGIN + "/b/");
    assert.equal(moved.headers.get("X-DJS-App-Stored"), "1000");
    assert.equal(moved.headers.get("X-DJS-App-Kind"), "page");
});

test("store pin: alte gemerkte Seiten holt der Service Worker neu, frische nicht", async () => {
    const sw = load({ refresh: 100 });
    let version = "alt";
    sw.net.routes.set(ORIGIN + "/a/", () => html(version));
    sw.now(0);
    await sw.message({ type: "store", pin: [ORIGIN + "/a/"] });
    version = "neu";
    sw.now(50 * 1000);
    await sw.message({ type: "store", pin: [ORIGIN + "/a/"] });
    assert.match(await (await (await sw.caches.open(sw.stores.pinned)).match(ORIGIN + "/a/")).text(), /alt/);
    sw.now(150 * 1000);
    await sw.message({ type: "store", pin: [ORIGIN + "/a/"] });
    assert.match(await (await (await sw.caches.open(sw.stores.pinned)).match(ORIGIN + "/a/")).text(), /neu/);
});

test("store base: Grundseiten bleiben beim Abgleich der gemerkten und werden nicht zu gemerkten", async () => {
    const sw = load();
    sw.net.routes.set(ORIGIN + "/toolbox/", () => html("Toolbox"));
    sw.net.routes.set(ORIGIN + "/?djs_app=offline", () => html("Offline"));
    await sw.message({ type: "store", base: [ORIGIN + "/toolbox/", ORIGIN + "/?djs_app=offline"] });
    await sw.message({ type: "store", pin: [ORIGIN + "/toolbox/"] });
    await sw.message({ type: "store", pin: [] });
    assert.deepEqual(sw.caches.urls(sw.stores.pinned), [ORIGIN + "/toolbox/", ORIGIN + "/?djs_app=offline"]);
    const kind = (await (await sw.caches.open(sw.stores.pinned)).match(ORIGIN + "/toolbox/")).headers.get("X-DJS-App-Kind");
    assert.equal(kind, "base");
});

test("store: was nicht gespeichert werden darf, meldet der Service Worker als fehlgeschlagen", async () => {
    const sw = load();
    sw.net.routes.set(ORIGIN + "/privat/", () => html("privat", "", { "X-DJS-App-Cache": "no" }));
    const reply = await sw.message({ type: "store", pages: [ORIGIN + "/privat/", ORIGIN + "/wp-admin/"] });
    assert.deepEqual(plain(reply.failed), [ORIGIN + "/privat/"]);
    assert.equal(reply.stored, 0);
});

test("status: gespeicherte Seiten mit Titel und Art, ohne Ersatzseite", async () => {
    const sw = load();
    sw.net.routes.set(ORIGIN + "/a/", () => html("A &amp; B"));
    sw.net.routes.set(ORIGIN + "/b/", () => html("Bee"));
    sw.net.routes.set(ORIGIN + "/?djs_app=offline", () => html("Offline"));
    await sw.message({ type: "store", base: [ORIGIN + "/?djs_app=offline"], pin: [ORIGIN + "/a/"], pages: [ORIGIN + "/b/"] });
    const reply = await sw.message({ type: "status" });
    assert.equal(reply.ok, true);
    assert.deepEqual(
        plain(reply.pages.map((page) => [page.url, page.title, page.pinned])),
        [
            [ORIGIN + "/a/", "A & B", true],
            [ORIGIN + "/b/", "Bee", false],
        ],
    );
});

test("clear: loescht nur die eigenen Speicher", async () => {
    const sw = load();
    await sw.caches.open("andere-app");
    sw.net.routes.set(ORIGIN + "/a/", () => html("A"));
    await sw.page(ORIGIN + "/a/");
    assert.equal((await sw.message({ type: "clear" })).ok, true);
    assert.deepEqual(await sw.caches.keys(), ["andere-app"]);
});

test("Unbekannte Nachricht: ok false", async () => {
    const sw = load();
    assert.deepEqual(plain(await sw.message({ type: "boom" })), { ok: false, error: "unknown" });
});

/* ---------- Lebenslauf ---------- */

test("install: legt die Ersatzseite ab; activate: raeumt alte eigene Speicher, fremde bleiben", async () => {
    const sw = load();
    sw.net.routes.set(ORIGIN + "/?djs_app=offline", () => html("Offline"));
    await sw.dispatch("install");
    assert.deepEqual(sw.caches.urls(sw.stores.pinned), [ORIGIN + "/?djs_app=offline"]);
    await sw.caches.open("djs-app:/:pages:0");
    await sw.caches.open("djs-app:/zwei/:pages:1");
    await sw.caches.open("andere-app");
    await sw.dispatch("activate");
    const names = await sw.caches.keys();
    assert.equal(names.includes("djs-app:/:pages:0"), false, "alter Speicher dieses Bereichs weg");
    for (const name of ["andere-app", "djs-app:/:pinned:1", "djs-app:/zwei/:pages:1"]) assert.equal(names.includes(name), true, name);
    assert.equal(sw.registration.unregistered, false);
});

test("install ohne Netz: bricht ab - die Richtlinie ist nicht zu lesen", async () => {
    const sw = load();
    sw.net.offline = true;
    assert.equal((await sw.dispatch("install")).failed, true);
    assert.deepEqual(sw.caches.urls(sw.stores.pinned), []);
});

test("install ohne Ersatzseite: bricht nicht ab", async () => {
    const sw = load();
    const { failed } = await sw.dispatch("install");
    assert.equal(failed, false);
    assert.deepEqual(sw.caches.urls(sw.stores.pinned), []);
    assert.deepEqual(sw.caches.urls(sw.stores.meta), [ORIGIN + "/?djs_app=csp"]);
});

/* ---------- Content-Security-Policy ---------- */

test("CSP: Quellen nach Level 3 - self, *, Schema, Host mit Wildcard, Port und Pfad", () => {
    const sw = load();
    const match = (source, url) => sw.context.sourceMatches(source, new URL(url));
    assert.equal(match("'self'", ORIGIN + "/toolbox/"), true);
    assert.equal(match("'self'", "https://cdn.example/a.js"), false);
    assert.equal(match("*", "https://cdn.example/a.js"), true);
    assert.equal(match("https:", "https://cdn.example/a.js"), true);
    assert.equal(match("http:", "https://cdn.example/a.js"), true, "http: deckt https ab");
    assert.equal(match("data:", "https://cdn.example/a.js"), false);
    assert.equal(match("cdn.example", "https://cdn.example/a.js"), true, "ohne Schema: das der Website");
    assert.equal(match("cdn.example", "http://cdn.example/a.js"), false);
    assert.equal(match("CDN.Example", "https://cdn.example/a.js"), true, "Host ohne Gross/klein");
    assert.equal(match("*.example", "https://cdn.example/a.js"), true);
    assert.equal(match("*.example", "https://example/a.js"), false, "Wildcard: nur Subdomains");
    assert.equal(match("*.example", "https://evilexample/a.js"), false);
    assert.equal(match("https://cdn.example", "https://cdn.example:8443/a.js"), false, "ohne Port: nur der uebliche");
    assert.equal(match("https://cdn.example:8443", "https://cdn.example:8443/a.js"), true);
    assert.equal(match("https://cdn.example:443", "https://cdn.example/a.js"), true);
    assert.equal(match("https://cdn.example:*", "https://cdn.example:9000/a.js"), true);
    assert.equal(match("https://cdn.example/libs/", "https://cdn.example/libs/x/a.js"), true);
    assert.equal(match("https://cdn.example/libs/", "https://cdn.example/other.js"), false);
    assert.equal(match("https://cdn.example/a.js", "https://cdn.example/a.js"), true, "Pfad ohne Schraegstrich: genau die Datei");
    assert.equal(match("https://cdn.example/a.js", "https://cdn.example/a.jsx"), false);
    for (const keyword of ["'none'", "'unsafe-inline'", "'nonce-abc'", "'sha256-abc='", "'strict-dynamic'"]) {
        assert.equal(match(keyword, "https://cdn.example/a.js"), false, keyword);
    }
});

test("CSP: connect-src vor default-src, jede Richtlinie muss erlauben, ohne Direktive frei", () => {
    const sw = load();
    const allowed = (header, url) => sw.context.permits(sw.context.parsePolicy(header), new URL(url));
    assert.equal(allowed("", "https://cdn.example/a.js"), true);
    assert.equal(allowed("img-src https:; frame-ancestors 'self'", "https://cdn.example/a.js"), true);
    assert.equal(allowed("default-src 'none'", ORIGIN + "/"), false);
    assert.equal(allowed("default-src 'none'; connect-src 'self'", ORIGIN + "/"), true);
    assert.equal(allowed("default-src *; connect-src 'self'", "https://cdn.example/a.js"), false, "connect-src geht vor");
    assert.equal(allowed("connect-src 'self'; connect-src *", "https://cdn.example/a.js"), false, "doppelt: die erste gilt");
    assert.equal(allowed("connect-src *, connect-src 'self'", "https://cdn.example/a.js"), false, "zwei Richtlinien: beide muessen erlauben");
    assert.equal(allowed("connect-src *, connect-src 'self'", ORIGIN + "/a/"), true);
    assert.equal(allowed("CONNECT-SRC 'SELF'", ORIGIN + "/a/"), true);
});

test("CSP: Verbotenes faengt der Service Worker nicht ab und holt es nicht", async () => {
    const sw = load({}, ORIGIN + "/", { csp: "default-src 'none'; worker-src 'self'; connect-src 'self' https://cdn.example; font-src https://fonts.example" });
    assert.equal((await sw.dispatch("install")).failed, false);
    assert.equal((await sw.asset("https://cdn.example/lib.js", "script")).handled, true);
    assert.equal((await sw.asset("https://fonts.example/a.woff2", "font", "cors")).handled, false, "Seite darf, Service Worker nicht");
    assert.equal((await sw.asset(ORIGIN + "/wp-content/a.css", "style")).handled, true);

    sw.net.routes.set(ORIGIN + "/a/", () => html("A", '<link rel="stylesheet" href="https://fonts.example/a.css"><script src="https://cdn.example/b.js"></script>'));
    sw.net.routes.set("https://cdn.example/b.js", () => new Response("b", { status: 200 }));
    const reply = await sw.message({ type: "store", pages: [ORIGIN + "/a/"], assets: ["https://fonts.example/b.woff2"] });
    assert.equal(reply.ok, true);
    const fetched = sw.net.calls.map((call) => call.url);
    assert.equal(fetched.some((url) => url.startsWith("https://fonts.example/")), false, "nicht einmal versucht");
    assert.deepEqual(sw.caches.urls(sw.stores.assets).filter((url) => !url.startsWith(ORIGIN)), ["https://cdn.example/b.js"]);
});

test("CSP: sperrt die Richtlinie die Website selbst, bricht die Installation ab", async () => {
    const sw = load({}, ORIGIN + "/", { csp: "default-src 'none'; connect-src https://api.example" });
    assert.equal((await sw.dispatch("install")).failed, true);
});

test("CSP: nach einem Neustart aus dem Speicher - ohne neuen Abruf", async () => {
    const first = load({}, ORIGIN + "/", { csp: "connect-src 'self'" });
    await first.dispatch("install");
    const second = load({}, ORIGIN + "/", { csp: "connect-src *", caches: first.caches });
    await new Promise((resolve) => setTimeout(resolve, 5));
    assert.equal((await second.asset("https://cdn.example/lib.js", "script")).handled, false, "die gespeicherte Richtlinie gilt");
    assert.equal(second.net.calls.some((call) => call.url === ORIGIN + "/?djs_app=sw"), false);
});

test("Abgeschaltet: loescht die eigenen Speicher, meldet sich ab, faengt keine Abrufe ab", async () => {
    const sw = load({ enabled: false });
    await sw.caches.open("djs-app:/:pinned:1");
    await sw.caches.open("andere-app");
    await sw.dispatch("install");
    await sw.dispatch("activate");
    assert.deepEqual(await sw.caches.keys(), ["andere-app"]);
    assert.equal(sw.registration.unregistered, true);
    assert.equal(sw.handlers.fetch, undefined);
    assert.equal((await sw.message({ type: "store", pages: [ORIGIN + "/a/"] })).ok, false);
});
