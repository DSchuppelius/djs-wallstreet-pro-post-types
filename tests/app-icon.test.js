/*
 * Created on   : Wed Dec 23 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : app-icon.test.js
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 *
 * Tests fuer Symbol und Ladebildschirm der App im Admin (assets/js/admin/app-icon.js): node --test "tests/*.test.js"
 *
 * Das Skript laeuft mit nachgebautem DOM. Die Leinwand merkt sich, wohin das Bild gezeichnet wurde, und liefert
 * bei getImageData die Deckkraft einer gedachten Bildform (rundes Logo, Foto, ...) an dieser Stelle.
 */
"use strict";

const test = require("node:test");
const assert = require("node:assert/strict");
const fs = require("node:fs");
const path = require("node:path");
const vm = require("node:vm");

const SOURCE = fs.readFileSync(path.join(__dirname, "..", "assets", "js", "admin", "app-icon.js"), "utf8");
const ICONS = { "any-192": 192, "any-512": 512, "maskable-512": 512, "apple-180": 180 };
// Telefon der Vorschau des Ladebildschirms (CSS-Pixel)
const PHONE = { width: 120, height: 260 };
const LAUNCH = { siteIcon: "https://example.org/site-icon.svg", edge: 1024, bytes: 1572864, screen: 2064, signature: "" };
const tick = () => new Promise((resolve) => setTimeout(resolve, 5));

// Bildformen: Deckkraft (0-255) an der Stelle u, v des Bilds (0..1)
const SHAPES = {
    // Rundes Logo mit durchsichtigen Ecken
    round: (u, v) => (Math.hypot(u - 0.5, v - 0.5) <= 0.5 ? 255 : 0),
    // Foto ohne durchsichtige Stelle
    opaque: () => 255,
    // Eckiges Logo bis in die Ecken, mit durchsichtigem Loch in der Mitte
    square: (u, v) => (Math.hypot(u - 0.5, v - 0.5) < 0.2 ? 0 : 255),
};

class FakeElement {
    constructor(tag) {
        this.tag = tag;
        this.children = [];
        this.attributes = {};
        this.listeners = {};
        this.dataset = {};
        this.hidden = false;
        this.textContent = "";
        this.value = "";
    }
    append(...nodes) {
        nodes.forEach((node) => this.appendChild(node));
    }
    appendChild(node) {
        this.children.push(node);
        node.parentNode = this;
        return node;
    }
    remove() {
        if (this.parentNode) {
            this.parentNode.children = this.parentNode.children.filter((node) => node !== this);
        }
    }
    setAttribute(name, value) {
        this.attributes[name] = String(value);
    }
    addEventListener(type, listener) {
        (this.listeners[type] = this.listeners[type] || []).push(listener);
    }
    fire(type, event = {}) {
        return Promise.all((this.listeners[type] || []).map((listener) => listener(event)));
    }
    closest() {
        return this.cell || null;
    }
    scrollIntoView() {}
    querySelectorAll(selector) {
        const match = /^input\[name\^="([^"]+)"\]$/.exec(selector);
        return match ? this.children.filter((node) => node.tag === "input" && String(node.name).indexOf(match[1]) === 0) : [];
    }
}

class FakeContext {
    constructor(canvas, env) {
        this.canvas = canvas;
        this.env = env;
        this.fillStyle = "";
        this.fills = [];
        this.draws = [];
    }
    fillRect(x, y, width, height) {
        this.fills.push({ color: this.fillStyle, x, y, width, height });
    }
    // drawImage(Bild, x, y, w, h) oder mit Ausschnitt: drawImage(Bild, sx, sy, sw, sh, x, y, w, h)
    drawImage(source, ...args) {
        const [x, y, width, height] = args.length === 8 ? args.slice(4) : args;
        this.draws.push({ source, x, y, width, height, crop: args.length === 8 ? args.slice(0, 4) : null });
    }
    getImageData(x0, y0, width, height) {
        const data = new Uint8ClampedArray(width * height * 4);
        const area = this.draws[this.draws.length - 1];
        for (let y = 0; y < height; y++) {
            for (let x = 0; x < width; x++) {
                const u = (x + 0.5 - area.x) / area.width;
                const v = (y + 0.5 - area.y) / area.height;
                data[(y * width + x) * 4 + 3] = u >= 0 && u <= 1 && v >= 0 && v <= 1 ? this.env.shape(u, v) : 0;
            }
        }
        return { data };
    }
    clearRect() {}
    save() {}
    restore() {}
    beginPath() {}
    arc() {}
    rect() {}
    roundRect() {}
    clip() {
        this.clips = (this.clips || 0) + 1;
    }
}

class FakeCanvas extends FakeElement {
    constructor(env) {
        super("canvas");
        this.env = env;
        this.context = null;
        env.canvases.push(this);
    }
    getContext() {
        this.context = this.context || new FakeContext(this, this.env);
        return this.context;
    }
    toBlob(callback, type) {
        const size = this.env.blobSize ? this.env.blobSize(this) : 1000;
        setTimeout(() => callback(this.env.blobFails ? null : { type, edge: this.width, height: this.height, size }), 0);
    }
}

class FakeFile {
    constructor(parts, name, options) {
        this.parts = parts;
        this.name = name;
        this.type = options.type;
    }
}

class FakeDataTransfer {
    constructor() {
        const files = [];
        this.items = { add: (file) => files.push(file) };
        this.files = files;
    }
}

/**
 * Fuehrt das Skript aus. image: { width, height, shape } oder { fails: true }, images: abweichende Bilder je Adresse;
 * fields: Werte der Felder; signature: Signatur des gespeicherten Satzes, launch: Abweichungen von LAUNCH;
 * blobFails: die Leinwand liefert kein PNG, blobSize: Groesse der PNG-Datei je Leinwand.
 */
async function setup({ image = { width: 200, height: 200, shape: "round" }, images = {}, fields = {}, signature = "", launch = {}, blobFails = false, blobSize = null } = {}) {
    const env = { canvases: [], shape: SHAPES[image.shape] || SHAPES.round, submits: 0, blobFails, blobSize, loads: [] };
    const form = new FakeElement("form");
    const field = (id, value) => {
        const element = new FakeElement("input");
        element.id = id;
        element.value = value;
        element.form = form;
        return element;
    };
    const icon = field("icon", fields.icon === undefined ? "4" : fields.icon);
    icon.dataset.url = fields.url === undefined ? "https://example.org/logo.svg" : fields.url;
    const bg = field("bg", fields.bg || "");
    const size = field("size", fields.size || "auto");
    size.cell = new FakeElement("td");
    const start = field("start", fields.start || "");
    const logo = field("launch", fields.launch || "");
    logo.dataset.url = fields.launchUrl || "";
    const share = field("share", fields.share || "30%");
    share.cell = new FakeElement("td");
    const byId = { icon, bg, size, start, launch: logo, share };

    class FakeImage {
        set src(url) {
            this.url = url;
            env.loads.push(url);
            const own = images[url] || image;
            setTimeout(() => {
                if (own.fails) {
                    this.onerror();
                } else {
                    this.naturalWidth = own.width;
                    this.naturalHeight = own.height;
                    this.onload();
                }
            }, 0);
        }
    }
    class HTMLFormElement {}
    HTMLFormElement.prototype.submit = function () {
        assert.equal(this, form, "abgeschickt wird das Formular des Felds");
        env.submits++;
    };

    const window = {
        devicePixelRatio: 1,
        djsAppIcon: {
            fields: { icon: "icon", bg: "bg", size: "size", background: "start", launch: "launch", launchSize: "share" },
            icons: ICONS,
            themeBackground: fields.theme === undefined ? "#24262d" : fields.theme,
            signature,
            launch: { ...LAUNCH, ...launch },
            labels: {
                preview: "Vorschau",
                android: "Android",
                apple: "iPhone",
                computer: "Computer",
                building: "Baue ...",
                error: "Fehler",
                launchPreview: "Ladebildschirm",
                launchBuilding: "Bereite vor ...",
                launchError: "Fehler beim Logo",
            },
        },
    };
    const document = {
        getElementById: (id) => byId[id] || null,
        createElement: (tag) => (tag === "canvas" ? new FakeCanvas(env) : new FakeElement(tag)),
    };
    vm.runInNewContext(SOURCE, { window, document, Image: FakeImage, HTMLFormElement, File: FakeFile, DataTransfer: FakeDataTransfer, Map, setTimeout, clearTimeout, Promise, Math, Object, String, parseInt, Boolean, Error, console });
    // Die Vorschau laedt nacheinander Symbol und Logo - jedes Bild kommt mit eigenem Zeitgeber
    await tick();
    await tick();
    await tick();

    const box = size.cell.children[0];
    const loading = share.cell.children[0];
    const edges = Object.values(ICONS);
    return {
        env,
        form,
        fields: byId,
        box,
        status: box.children[2],
        loading,
        loadingStatus: loading.children[2],
        // Telefone der Vorschau des Ladebildschirms: Android, iPhone
        phones: () => loading.children[1].children.map((figure) => figure.children[0]),
        // Zuletzt gebauter Satz: Name => Leinwand (die Kante sagt den Namen, any-512 und maskable-512 nach Reihenfolge)
        built: () => {
            const sets = env.canvases.filter((canvas) => edges.includes(canvas.width) && canvas.height === canvas.width);
            const last = sets.slice(-4);
            return Object.fromEntries(Object.keys(ICONS).map((name, index) => [name, last[index]]));
        },
        submit: async () => {
            const event = { prevented: false, submitter: { disabled: false }, preventDefault() { this.prevented = true; } };
            await form.fire("submit", event);
            await tick();
            return event;
        },
    };
}

// Anteil des Bilds an der Kante des Symbols: gezeichnete Breite oder Hoehe, je nachdem, welche groesser ist
const scaleOf = (canvas) => {
    const draw = canvas.context.draws[0];
    return Math.max(draw.width, draw.height) / canvas.width;
};

test("Vorschau: drei Kacheln, beim Laden gebaut", async () => {
    const page = await setup();
    assert.equal(page.box.hidden, false);
    const tiles = page.box.children[1].children;
    assert.equal(tiles.length, 3);
    const views = tiles.map((tile) => tile.children[0]);
    assert.ok(views.every((view) => view.context && view.context.draws.length === 1), "jede Kachel zeigt ihr Symbol");
    assert.equal(page.status.textContent, "");
});

test("Ohne Bild bleibt die Vorschau verborgen", async () => {
    const page = await setup({ fields: { icon: "", url: "" } });
    assert.equal(page.box.hidden, true);
});

test("Automatisch: rundes Logo - Android so, dass auch der Ladebildschirm es ganz zeigt (60 %), iPhone 80 %", async () => {
    const page = await setup({ image: { width: 200, height: 200, shape: "round" } });
    const set = page.built();
    assert.ok(Math.abs(scaleOf(set["maskable-512"]) - 0.6) < 0.02, "maskable: " + scaleOf(set["maskable-512"]));
    assert.ok(Math.abs(scaleOf(set["apple-180"]) - 0.8) < 0.02, "apple: " + scaleOf(set["apple-180"]));
    assert.equal(scaleOf(set["any-512"]), 1, "Computer: ganz, ohne Rand");
});

test("Automatisch: deckendes quadratisches Foto fuellt das Symbol", async () => {
    const page = await setup({ image: { width: 800, height: 800, shape: "opaque" } });
    assert.equal(scaleOf(page.built()["maskable-512"]), 1);
});

test("Automatisch: deckendes Querformat reicht bis an den Rand, nicht nur bis an den Kreis", async () => {
    const page = await setup({ image: { width: 800, height: 600, shape: "opaque" } });
    const draw = page.built()["maskable-512"].context.draws[0];
    assert.equal(draw.width, 512);
    assert.equal(draw.height, 384);
    assert.equal(draw.y, 64, "mittig, oben und unten der Hintergrund");
});

test("Automatisch: eckiges Logo bis in die Ecken wird so klein, dass die Ecken im Kreis liegen", async () => {
    const page = await setup({ image: { width: 300, height: 300, shape: "square" } });
    const set = page.built();
    assert.ok(Math.abs(scaleOf(set["maskable-512"]) - 0.6 / Math.SQRT2) < 0.02, "maskable " + scaleOf(set["maskable-512"]));
    assert.ok(Math.abs(scaleOf(set["apple-180"]) - 0.8 / Math.SQRT2) < 0.02, "apple " + scaleOf(set["apple-180"]));
});

test("Feste Groesse gilt fuer iPhone, iPad und Android, nicht fuer den Computer", async () => {
    const page = await setup({ fields: { size: "70%" } });
    const set = page.built();
    assert.ok(Math.abs(scaleOf(set["maskable-512"]) - 0.7) < 1e-9);
    assert.ok(Math.abs(scaleOf(set["apple-180"]) - 0.7) < 1e-9);
    assert.equal(scaleOf(set["any-192"]), 1);
});

test("Hintergrund: eigene Farbe, sonst Start, sonst Theme, sonst Weiss; Computer ohne Hintergrund", async () => {
    const fill = (page) => page.built()["apple-180"].context.fills.map((entry) => entry.color);
    assert.deepEqual(fill(await setup({ fields: { bg: "#20364B", start: "#112233" } })), ["#20364b"]);
    assert.deepEqual(fill(await setup({ fields: { start: "#112233" } })), ["#112233"]);
    assert.deepEqual(fill(await setup({ fields: { bg: "kaputt" } })), ["#24262d"]);
    assert.deepEqual(fill(await setup({ fields: { theme: "" } })), ["#ffffff"]);
    const page = await setup({ fields: { bg: "#20364b" } });
    assert.deepEqual(page.built()["maskable-512"].context.fills.map((entry) => entry.color), ["#20364b"]);
    assert.deepEqual(page.built()["any-512"].context.fills, []);
});

test("Speichern baut alle Symbole, laedt sie als PNG-Dateien mit der Signatur hoch und sendet einmal ab", async () => {
    const page = await setup({ fields: { bg: "#20364b" } });
    const event = await page.submit();
    assert.equal(event.prevented, true);
    assert.equal(event.submitter.disabled, true);
    const sent = Object.fromEntries(page.form.children.map((node) => [node.name, node]));
    assert.deepEqual(Object.keys(sent).sort(), ["djs_app_icon[any-192]", "djs_app_icon[any-512]", "djs_app_icon[apple-180]", "djs_app_icon[maskable-512]", "djs_app_icon_signature", "djs_app_launch", "djs_app_launch_signature"]);
    for (const [name, edge] of Object.entries(ICONS)) {
        const field = sent["djs_app_icon[" + name + "]"];
        assert.equal(field.type, "file", name);
        assert.equal(field.hidden, true, name);
        assert.equal(field.files.length, 1, name);
        assert.equal(field.files[0].name, name + ".png");
        assert.equal(field.files[0].type, "image/png");
        assert.equal(field.files[0].parts[0].type, "image/png", name);
        assert.equal(field.files[0].parts[0].edge, edge, name);
    }
    assert.equal(sent["djs_app_icon_signature"].type, "hidden");
    assert.equal(sent["djs_app_icon_signature"].value, "2|4|https://example.org/logo.svg|#20364b|auto");
    assert.equal(page.form.enctype, "multipart/form-data", "Dateien gehen nur mit multipart mit");
    assert.equal(page.env.submits, 1);
    // Das erneute Absenden durch submit() geht ohne Neubau durch
    const again = await page.submit();
    assert.equal(again.prevented, false);
});

test("Unveraendert gespeichert: kein Neubau, das Formular geht wie gewohnt ab", async () => {
    const page = await setup({ fields: { bg: "#20364b" }, signature: "2|4|https://example.org/logo.svg|#20364b|auto", launch: { signature: "1|https://example.org/logo.svg|30%" } });
    const event = await page.submit();
    assert.equal(event.prevented, false);
    assert.equal(page.form.children.length, 0);
    assert.equal(page.form.enctype, undefined);
    assert.equal(page.env.submits, 0);
});

test("Geaenderte Groesse oder Farbe baut neu", async () => {
    const page = await setup({ fields: { bg: "#20364b" }, signature: "2|4|https://example.org/logo.svg|#20364b|auto", launch: { signature: "1|https://example.org/logo.svg|30%" } });
    page.fields.size.value = "60%";
    assert.equal((await page.submit()).prevented, true);
    assert.equal(page.env.submits, 1);
});

test("Ohne Bild schickt das Formular keine Symbole", async () => {
    const page = await setup({ fields: { icon: "", url: "" }, launch: { siteIcon: "" } });
    const event = await page.submit();
    assert.equal(event.prevented, false);
    assert.equal(page.form.children.length, 0);
});

test("Laesst sich das Bild nicht laden, bleibt das Formular stehen und meldet den Fehler", async () => {
    const page = await setup({ image: { fails: true } });
    assert.equal(page.status.textContent, "Fehler", "schon die Vorschau meldet ihn");
    const event = await page.submit();
    assert.equal(event.prevented, true);
    assert.equal(event.submitter.disabled, false, "der Knopf ist wieder frei");
    assert.equal(page.status.textContent, "Fehler");
    assert.equal(page.env.submits, 0);
    assert.equal(page.form.children.length, 0);
});

test("Liefert die Leinwand kein PNG, bleibt das Formular unveraendert stehen", async () => {
    const page = await setup({ blobFails: true });
    const event = await page.submit();
    assert.equal(event.prevented, true);
    assert.equal(event.submitter.disabled, false);
    assert.equal(page.status.textContent, "Fehler");
    assert.equal(page.form.children.length, 0);
    assert.equal(page.form.enctype, undefined);
    assert.equal(page.env.submits, 0);
});

// ---------- Ladebildschirm ----------

// Sent fields of the form: name => field
const sentOf = (page) => Object.fromEntries(page.form.children.map((node) => [node.name, node]));

test("Vorschau Symbol: Android zeigt den Ausschnitt seines Startbildschirms (72 von 83 dp)", async () => {
    const page = await setup();
    const android = page.box.children[1].children[0].children[0];
    const [sx, sy, sw, sh] = android.context.draws[0].crop;
    assert.ok(Math.abs(sw - (512 * 72) / 83) < 1e-9, "Ausschnitt " + sw);
    assert.equal(sw, sh);
    assert.ok(Math.abs(sx - (512 - sw) / 2) < 1e-9 && sx === sy, "mittig");
    const apple = page.box.children[1].children[1].children[0];
    assert.deepEqual(apple.context.draws[0].crop, [0, 0, 180, 180], "iPhone ganz");
});

test("Vorschau Ladebildschirm: Android zeigt zwei Drittel des Symbols im Kreis, iPhone das Logo am Anteil", async () => {
    const page = await setup({ fields: { bg: "#20364b", start: "#112233" } });
    assert.equal(page.loading.children[0].textContent, "Ladebildschirm");
    const [android, apple] = page.phones();
    assert.equal(android.width, PHONE.width);
    assert.equal(android.height, PHONE.height);
    assert.deepEqual(android.context.fills.map((fill) => fill.color), ["#112233"], "Hintergrund beim Start, nicht der des Symbols");
    const symbol = android.context.draws[0];
    assert.ok(Math.abs(symbol.crop[2] - (512 * 2) / 3) < 1e-9, "zwei Drittel des Symbols");
    assert.ok(Math.abs(symbol.width - (PHONE.width * 128) / 412) < 1e-9, "Kreis von 128 dp an 412 dp Breite: " + symbol.width);
    assert.ok(Math.abs(symbol.y + symbol.height / 2 - PHONE.height / 2) < 1e-9, "mittig");
    assert.equal(android.context.clips, 2, "Telefon und Kreis");
    assert.deepEqual(apple.context.fills.map((fill) => fill.color), ["#112233"]);
    const logo = apple.context.draws[0];
    assert.ok(Math.abs(logo.width - PHONE.width * 0.3) < 1e-9, "30 % der Breite: " + logo.width);
    assert.equal(logo.source.url, "https://example.org/logo.svg", "ohne eigenes Logo das Bild des Symbols");
    assert.equal(page.loadingStatus.textContent, "");
});

test("Vorschau Ladebildschirm: eigenes Logo und Groesse, Querformat eingepasst", async () => {
    const page = await setup({ fields: { launch: "9", launchUrl: "https://example.org/schrift.png", share: "60%" }, images: { "https://example.org/schrift.png": { width: 400, height: 100 } } });
    const logo = page.phones()[1].context.draws[0];
    assert.equal(logo.source.url, "https://example.org/schrift.png");
    const wide = PHONE.width * 0.6;
    assert.ok(Math.abs(logo.width - wide) < 1e-9 && Math.abs(logo.height - wide / 4) < 1e-9, logo.width + " x " + logo.height);
    assert.ok(Math.abs(logo.x - (PHONE.width - wide) / 2) < 1e-9 && Math.abs(logo.y - (PHONE.height - wide / 4) / 2) < 1e-9, "mittig");
});

test("Vorschau Ladebildschirm ohne Symbol: Android zeigt das Website-Icon eingerueckt, iPhone als Logo", async () => {
    const page = await setup({ fields: { icon: "", url: "", theme: "" } });
    const [android, apple] = page.phones();
    assert.deepEqual(android.context.fills.map((fill) => fill.color), ["#ffffff"]);
    const plain = android.context.draws[0];
    assert.equal(plain.source.url, LAUNCH.siteIcon);
    assert.ok(Math.abs(plain.width - (PHONE.width * 192 * (1 - 0.53)) / 412) < 1e-9, "um 26,5 % je Seite eingerueckt: " + plain.width);
    assert.equal(apple.context.draws[0].source.url, LAUNCH.siteIcon);
});

test("Vorschau Ladebildschirm ohne jedes Bild: nur der Hintergrund", async () => {
    const page = await setup({ fields: { icon: "", url: "" }, launch: { siteIcon: "" } });
    const [android, apple] = page.phones();
    assert.deepEqual(android.context.draws, []);
    assert.deepEqual(apple.context.draws, []);
    assert.deepEqual(apple.context.fills.map((fill) => fill.color), ["#24262d"]);
});

test("Speichern: Logo so gross, wie das groesste Startbild es braucht, als Datei mit Signatur", async () => {
    const page = await setup({ signature: "2|4|https://example.org/logo.svg|#24262d|auto" });
    const event = await page.submit();
    assert.equal(event.prevented, true);
    const sent = sentOf(page);
    assert.deepEqual(Object.keys(sent).sort(), ["djs_app_launch", "djs_app_launch_signature"], "Symbole unveraendert, nur das Logo");
    const file = sent.djs_app_launch.files[0];
    assert.equal(sent.djs_app_launch.type, "file");
    assert.equal(file.name, "launch.png");
    assert.equal(file.type, "image/png");
    assert.equal(file.parts[0].edge, Math.ceil(2064 * 0.3), "kuerzeste Seite des groessten Bildschirms mal 30 %");
    assert.equal(file.parts[0].height, 620);
    assert.equal(sent.djs_app_launch_signature.value, "1|https://example.org/logo.svg|30%");
    assert.equal(page.form.enctype, "multipart/form-data");
    assert.equal(page.env.submits, 1);
});

test("Speichern: groesster Anteil hoechstens bis zur erlaubten Kante, Querformat behaelt die Form", async () => {
    const page = await setup({
        fields: { launch: "9", launchUrl: "https://example.org/schrift.png", share: "80%" },
        images: { "https://example.org/schrift.png": { width: 400, height: 100 } },
        signature: "2|4|https://example.org/logo.svg|#24262d|auto",
    });
    await page.submit();
    const sent = sentOf(page);
    assert.deepEqual([sent.djs_app_launch.files[0].parts[0].edge, sent.djs_app_launch.files[0].parts[0].height], [1024, 256]);
    assert.equal(sent.djs_app_launch_signature.value, "1|https://example.org/schrift.png|80%");
});

test("Speichern: zu grosse Datei wird kleiner gebaut, bis sie passt", async () => {
    const page = await setup({ signature: "2|4|https://example.org/logo.svg|#24262d|auto", blobSize: (canvas) => (canvas.width > 500 ? LAUNCH.bytes + 1 : 1000) });
    await page.submit();
    assert.equal(sentOf(page).djs_app_launch.files[0].parts[0].edge, Math.floor(620 * 0.75));
    assert.equal(page.env.submits, 1);
});

test("Speichern: Logo, das nie klein genug wird, meldet den Fehler unter dem Ladebildschirm", async () => {
    const page = await setup({ signature: "2|4|https://example.org/logo.svg|#24262d|auto", blobSize: () => LAUNCH.bytes + 1 });
    const event = await page.submit();
    assert.equal(event.prevented, true);
    assert.equal(event.submitter.disabled, false);
    assert.equal(page.loadingStatus.textContent, "Fehler beim Logo");
    assert.equal(page.env.submits, 0);
    assert.equal(page.form.children.length, 0);
});

test("Speichern: Logo laesst sich nicht laden - Meldung beim Ladebildschirm, Symbole bleiben unberuehrt", async () => {
    const page = await setup({
        fields: { launch: "9", launchUrl: "https://example.org/weg.png" },
        images: { "https://example.org/weg.png": { fails: true } },
    });
    assert.equal(page.loadingStatus.textContent, "Fehler beim Logo", "schon die Vorschau meldet es");
    assert.equal(page.status.textContent, "", "das Symbol ist in Ordnung");
    const event = await page.submit();
    assert.equal(event.prevented, true);
    assert.equal(event.submitter.disabled, false);
    assert.equal(page.status.textContent, "", "kein Baue ... bleibt stehen");
    assert.equal(page.loadingStatus.textContent, "Fehler beim Logo");
    assert.equal(page.env.submits, 0);
    assert.equal(page.form.children.length, 0);
});

test("Speichern ohne Symbol: Logo aus dem Website-Icon, keine Symbole", async () => {
    const page = await setup({ fields: { icon: "", url: "" } });
    await page.submit();
    const sent = sentOf(page);
    assert.deepEqual(Object.keys(sent).sort(), ["djs_app_launch", "djs_app_launch_signature"]);
    assert.equal(sent.djs_app_launch_signature.value, "1|" + LAUNCH.siteIcon + "|30%");
});

test("Speichern: eigenes Logo geht vor, geaenderte Groesse baut neu, Gleiches nicht", async () => {
    const fields = { launch: "9", launchUrl: "https://example.org/schrift.png" };
    const stored = { signature: "2|4|https://example.org/logo.svg|#24262d|auto", launch: { signature: "1|https://example.org/schrift.png|30%" } };
    const same = await setup({ fields, ...stored });
    assert.equal((await same.submit()).prevented, false, "nichts geaendert");
    assert.equal(same.form.children.length, 0);
    const bigger = await setup({ fields: { ...fields, share: "40%" }, ...stored });
    assert.equal((await bigger.submit()).prevented, true);
    assert.equal(sentOf(bigger).djs_app_launch_signature.value, "1|https://example.org/schrift.png|40%");
    // Ein Wechsel des Symbols aendert das Logo nicht, solange ein eigenes gewaehlt ist
    const other = await setup({ fields: { ...fields, url: "https://example.org/neu.svg" }, ...stored });
    await other.submit();
    assert.deepEqual(Object.keys(sentOf(other)).filter((name) => name.indexOf("djs_app_launch") === 0), []);
});
