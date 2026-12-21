// Wellenform der Tonaufnahmen im Browser der Verwaltung (assets/js/admin/media-wave.js, media-waves.js).
// Aufruf: node --test tests/media-wave.test.js
const test = require("node:test");
const assert = require("node:assert");
const fs = require("node:fs");
const path = require("node:path");
const vm = require("node:vm");

const source = (name) => fs.readFileSync(path.join(__dirname, "..", "assets", "js", "admin", name), "utf8");
const buffer = (...channels) => ({ length: channels[0].length, numberOfChannels: channels.length, duration: channels[0].length / 8000, getChannelData: (n) => channels[n] });

// Ein Fenster mit nachgebildetem Abruf: files = {Adresse: [Status, Groesse, lesbar]}
function browser(files, config) {
    const calls = { read: [], saved: [], store: {} };
    const node = () => ({ className: "", textContent: "", attrs: {}, setAttribute(k, v) { this.attrs[k] = v; }, appendChild(n) { (this.kids ||= []).push(n); return n; }, classList: { replace(a, b) { calls.state = b; } } });
    const window = {
        OfflineAudioContext: class {
            constructor(channels, length, rate) { if (rate < 8000) throw new Error("rate"); }
            async decodeAudioData(data) { if (!data.ok) throw new Error("format"); return buffer(Float32Array.from({ length: 88 }, (_, n) => (n < 44 ? 0.5 : 1))); }
        },
        addEventListener: (name, run) => (calls[name] = run),
        djsMediaWaves: config,
    };
    const fetch = async (url, options) => {
        if (options) {
            const { items } = JSON.parse(options.body);
            calls.saved.push(items.map((item) => item.id));
            calls.keepalive = options.keepalive;
            return { ok: true, json: async () => ({ saved: items.map((item) => item.id) }) };
        }
        calls.read.push(url);
        const [status, size, ok] = files[url] || [404, 0, false];
        return { ok: status === 200, headers: { get: () => String(size) }, arrayBuffer: async () => ({ ok }) };
    };
    const anchor = { after: (n) => (calls.notice = n) };
    const context = vm.createContext({ window, fetch, document: { createElement: node, querySelector: () => anchor }, localStorage: { getItem: (k) => calls.store[k] ?? null, setItem: (k, v) => (calls.store[k] = v) } });
    vm.runInContext(source("media-wave.js"), context);
    return { window, calls, start: () => vm.runInContext(source("media-waves.js"), context) };
}
const settle = () => new Promise((done) => setTimeout(done, 20));
const texts = { progress: "%1$d von %2$d", wait: "laeuft", done: "fertig", failed: "nicht lesbar: %s", again: "nochmal" };

test("je Abschnitt der lauteste Wert aller Kanaele, leise Stellen bleiben sichtbar", () => {
    const { measure } = browser({}).window.djsMediaWave;
    assert.deepEqual([...measure(buffer(Float32Array.from([0, 0.1, -1, 0, 0, 0]), Float32Array.from([0, 0, 0, 0, 0.5, 0])), 3)], [Math.round(100 * 0.1 ** 0.7), 100, Math.round(100 * 0.5 ** 0.7)]);
    assert.deepEqual([...measure(buffer(new Float32Array(4)), 2)], [6, 6], "Stille");
    assert.equal(measure(buffer(Float32Array.from([1, 1])), 44).length, 44, "kuerzer als die Balken");
});

test("fehlende, zu grosse und unbekannte Dateien sind verschiedene Fehler", async () => {
    const { read } = browser({ a: [200, 10, true], b: [200, 90 * 1024 * 1024, true], c: [200, 10, false] }).window.djsMediaWave;
    assert.equal((await read("a", 44)).wave.length, 44);
    await assert.rejects(read("weg", 44), /missing/);
    await assert.rejects(read("b", 44), /unreadable/);
    await assert.rejects(read("c", 44), /unreadable/);
});

test("ein Besuch schafft alle, gespeichert in Paketen", async () => {
    const items = Array.from({ length: 60 }, (_, n) => ({ id: n + 1, url: "f" + n }));
    const { calls, start } = browser(Object.fromEntries(items.map((item) => [item.url, [200, 10, true]])), { ...texts, bars: 44, pack: 25, items, url: "save", nonce: "n" });
    start();
    await settle();
    assert.equal(calls.read.length, 60);
    assert.deepEqual(calls.saved.flat().sort((a, b) => a - b), items.map((item) => item.id), "jede genau einmal");
    assert.ok(calls.saved.length <= 4 && calls.saved.every((pack) => pack.length <= 26), "wenige Pakete: " + calls.saved.map((pack) => pack.length));
    assert.deepEqual([calls.notice.kids.map((line) => line.textContent), calls.state], [["60 von 60", "fertig"], "notice-success"]);
});

test("Unlesbares haelt den Rest nicht auf, wird genannt und beim naechsten Mal uebergangen", async () => {
    const config = { ...texts, bars: 44, pack: 25, url: "save", nonce: "n", items: [{ id: 1, url: "x/kaputt%20eins.wav" }, { id: 2, url: "weg.wav" }, { id: 3, url: "gut.wav" }] };
    const { calls, start } = browser({ "x/kaputt%20eins.wav": [200, 10, false], "gut.wav": [200, 10, true] }, config);
    start();
    await settle();
    assert.deepEqual([calls.saved, calls.state, calls.notice.kids[1].textContent], [[[3]], "notice-warning", "nicht lesbar: kaputt eins.wav, weg.wav"]);
    calls.read.length = 0;
    start();
    await settle();
    assert.deepEqual(calls.read.sort(), ["gut.wav", "weg.wav"], "Fehlendes noch einmal, Unlesbares nicht");
});

test("wer die Seite verlaesst, verliert das angefangene Paket nicht", async () => {
    const { calls, start } = browser({ a: [200, 10, true] }, { ...texts, bars: 44, pack: 25, url: "save", nonce: "n", items: [{ id: 1, url: "a" }, { id: 2, url: "haengt" }] });
    const fetchLater = calls.read.push.bind(calls.read);
    calls.read.push = (url) => { fetchLater(url); if (url === "haengt") calls.pagehide(); return 0; };
    start();
    await settle();
    assert.deepEqual(calls.saved.flat(), [1]);
});
