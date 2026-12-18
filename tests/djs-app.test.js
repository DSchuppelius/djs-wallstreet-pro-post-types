/*
 * Created on   : Fri Dec 11 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : djs-app.test.js
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 *
 * Tests fuer das Skript der Seite (assets/js/djs-app.js): node --test "tests/*.test.js"
 *
 * Das Skript laeuft in einer eigenen Umgebung mit nachgebautem Browser: localStorage, Anmeldung des
 * Service Workers (gelingt, verboten oder Installation abgebrochen) und Nachrichtenkanal.
 */
"use strict";

const test = require("node:test");
const assert = require("node:assert/strict");
const fs = require("node:fs");
const path = require("node:path");
const vm = require("node:vm");

const SOURCE = fs.readFileSync(path.join(__dirname, "..", "assets", "js", "djs-app.js"), "utf8");
const ORIGIN = "https://example.org";
const KEY = "djs-app-offline";

const tick = () => new Promise((resolve) => setTimeout(resolve, 5));
const plain = (value) => JSON.parse(JSON.stringify(value));

class FakeWorker {
    constructor(env, state) {
        this.env = env;
        this.state = state;
        this.listeners = new Set();
    }
    addEventListener(type, listener) {
        if (type === "statechange") this.listeners.add(listener);
    }
    removeEventListener(type, listener) {
        this.listeners.delete(listener);
    }
    go(state) {
        this.state = state;
        for (const listener of Array.from(this.listeners)) listener();
    }
    postMessage(message, ports) {
        this.env.messages.push(plain(message));
        setTimeout(() => ports[0].postMessage(this.env.reply(message)), 0);
    }
}

/** Kanal wie MessageChannel: port2 geht an den Service Worker, port1 hoert die Antwort */
class FakeChannel {
    constructor() {
        const port1 = { onmessage: null };
        this.port1 = port1;
        this.port2 = { postMessage: (data) => port1.onmessage && port1.onmessage({ data }) };
    }
}

/**
 * Seite laden. mode: "ok" (Service Worker startet), "blocked" (register wirft SecurityError, wie bei
 * einer Content-Security-Policy ohne worker-src 'self'), "redundant" (Installation bricht ab).
 */
function load({ mode = "ok", flag = null, standalone = false, serviceWorker = true } = {}) {
    const values = new Map(flag === null ? [] : [[KEY, flag]]);
    const env = { mode, messages: [], events: [], registers: 0, registration: null, unregistered: false, values, classes: new Map() };
    env.reply = (message) => (message.type === "status" ? { ok: true, pages: [], assets: 0 } : { ok: true, stored: 1 });

    const container = {
        register: async () => {
            env.registers += 1;
            if (env.mode === "blocked") {
                const error = new Error("The provided scriptURL violates the Content Security Policy.");
                error.name = "SecurityError";
                throw error;
            }
            const worker = new FakeWorker(env, "installing");
            const registration = {
                scope: ORIGIN + "/",
                installing: worker,
                waiting: null,
                active: null,
                unregister: async () => {
                    env.unregistered = true;
                    env.registration = null;
                    return true;
                },
            };
            setTimeout(() => {
                registration.installing = null;
                if (env.mode === "redundant") {
                    worker.go("redundant");
                    return;
                }
                registration.active = worker;
                env.registration = registration;
                worker.go("activating");
                worker.go("activated");
            }, 1);
            return registration;
        },
        getRegistration: async () => env.registration,
        getRegistrations: async () => (env.registration ? [env.registration] : []),
    };

    const context = {
        djsAppConfig: { sw: ORIGIN + "/?djs_app=sw", scope: "/", start: ORIGIN + "/toolbox/", offline: ORIGIN + "/?djs_app=offline" },
        localStorage: {
            getItem: (key) => (values.has(key) ? values.get(key) : null),
            setItem: (key, value) => values.set(key, String(value)),
            removeItem: (key) => values.delete(key),
        },
        isSecureContext: true,
        caches: {},
        MessageChannel: FakeChannel,
        matchMedia: (query) => ({ matches: standalone && /standalone/.test(query) }),
        location: new URL(ORIGIN + "/toolbox/zins/#rechner"),
        addEventListener: () => undefined,
        performance: { getEntriesByType: () => [{ name: ORIGIN + "/wp-content/a.css" }, { name: "data:font/woff2;base64,AA" }] },
        navigator: {
            userAgent: "Test",
            maxTouchPoints: 0,
            onLine: true,
            storage: { persist: async () => true, estimate: async () => ({ usage: 2048 }) },
        },
        document: {
            documentElement: { classList: { toggle: (name, on) => env.classes.set(name, !!on) } },
            dispatchEvent: (event) => env.events.push(plain(event.detail)),
        },
        CustomEvent: class {
            constructor(type, init) {
                this.type = type;
                this.detail = init && init.detail;
            }
        },
        URL,
        setTimeout,
        clearTimeout,
        Promise,
        Object,
        Array,
        Set,
        Map,
    };
    if (serviceWorker) context.navigator.serviceWorker = container;
    context.window = context;
    vm.createContext(context);
    vm.runInContext(SOURCE, context);
    env.app = context.djsApp;
    env.flag = () => (values.has(KEY) ? values.get(KEY) : null);
    return env;
}

test("enable: meldet den Service Worker an, wartet auf ihn und speichert Seite, Start- und Ersatzseite", async () => {
    const env = load();
    const result = await env.app.enable();
    assert.equal(result.ok, true);
    assert.equal(env.flag(), "1");
    assert.equal(env.app.state.offline, true);
    assert.deepEqual(env.messages, [
        { type: "store", base: [ORIGIN + "/toolbox/", ORIGIN + "/?djs_app=offline"], pages: [ORIGIN + "/toolbox/zins/"], assets: [ORIGIN + "/wp-content/a.css"] },
    ]);
});

test("enable verboten (Content-Security-Policy): error blocked, alles bleibt aus", async () => {
    const env = load({ mode: "blocked" });
    const result = await env.app.enable();
    assert.deepEqual(plain(result), { ok: false, error: "blocked" });
    assert.equal(env.flag(), null, "nichts im localStorage");
    assert.equal(env.app.state.offline, false);
    assert.equal(env.events.at(-1).offline, false, "die Seite erfaehrt es");
    assert.deepEqual(env.messages, []);
});

test("enable: bricht die Installation ab, error failed - und es wartet nicht ewig", async () => {
    const env = load({ mode: "redundant", flag: "0" });
    const result = await Promise.race([env.app.enable(), new Promise((resolve) => setTimeout(() => resolve("haengt"), 500))]);
    assert.deepEqual(plain(result), { ok: false, error: "failed" });
    assert.equal(env.flag(), "0", "wie vorher");
    assert.equal(env.app.state.offline, false);
});

test("Start eingeschaltet: Start- und Ersatzseite auffrischen", async () => {
    const env = load({ flag: "1" });
    assert.equal(env.app.state.offline, true);
    await tick();
    assert.deepEqual(env.messages, [{ type: "store", base: [ORIGIN + "/toolbox/", ORIGIN + "/?djs_app=offline"] }]);
});

test("Start eingeschaltet, aber verboten: zeigt aus, der Wunsch bleibt fuer spaeter", async () => {
    const env = load({ flag: "1", mode: "blocked" });
    await tick();
    assert.equal(env.app.state.offline, false);
    assert.equal(env.events.at(-1).offline, false);
    assert.equal(env.flag(), "1");
});

test("Start als installierte App: ohne Wunsch an, ausgeschaltet bleibt aus", async () => {
    const on = load({ standalone: true });
    assert.equal(on.app.state.offline, true);
    await tick();
    assert.equal(on.registers, 1);
    const off = load({ standalone: true, flag: "0" });
    await tick();
    assert.equal(off.app.state.offline, false);
    assert.equal(off.registers, 0);
});

test("disable: loescht, meldet ab und bleibt aus", async () => {
    const env = load();
    await env.app.enable();
    const result = await env.app.disable();
    assert.equal(result.ok, true);
    assert.equal(env.messages.at(-1).type, "clear");
    assert.equal(env.unregistered, true);
    assert.equal(env.flag(), "0");
    assert.equal(env.app.state.offline, false);
});

test("Ohne Service Worker im Browser: nicht unterstuetzt, nichts wird angemeldet", async () => {
    const env = load({ serviceWorker: false });
    assert.equal(env.app.state.supported, false);
    assert.deepEqual(plain(await env.app.enable()), { ok: false, error: "unsupported" });
    assert.equal(env.flag(), null);
});

test("Bedingung fuer djs-app-capable: im Inline-Skript (app.php) dieselbe wie supported in djs-app.js", () => {
    const php = fs.readFileSync(path.join(__dirname, "..", "functions", "tools", "app.php"), "utf8");
    const match = php.match(/const DJS_APP_CAPABLE_JS = '([^']+)';/);
    assert.ok(match, "DJS_APP_CAPABLE_JS fehlt in app.php");
    assert.ok(SOURCE.includes("const supported = !!(config && config.sw && " + match[1] + ");"), "supported in djs-app.js weicht ab: " + match[1]);
});

test("djs-app-capable an <html> folgt supported - auch wenn das Inline-Skript sie nicht gesetzt hat", () => {
    for (const serviceWorker of [true, false]) {
        const env = load({ serviceWorker });
        assert.equal(env.app.state.supported, serviceWorker);
        assert.equal(env.classes.get("djs-app-capable"), serviceWorker);
    }
});
