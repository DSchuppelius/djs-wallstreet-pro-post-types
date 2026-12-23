/*
 * Created on   : Wed Dec 23 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : app-icon.js
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */

// Symbol und Ladebildschirm der App (Toolbox > Einstellungen > Web-App, functions/tools/settings.php): zeigt, wie die
// gewaehlten Bilder auf den Geraeten aussehen, und baut beim Speichern daraus, was das Formular als PNG-Dateien
// hochlaedt. Gebaut wird im Browser, weil er jedes Bild der Mediathek zeichnen kann, auch ein SVG.
//   any-*       das Bild ohne Hintergrund, eingepasst (Computer)
//   maskable-*  auf dem Hintergrund des Symbols, so gross, dass Android es auch auf dem Ladebildschirm ganz zeigt
//   apple-*     wie maskable, ohne durchsichtige Stelle - iPhone und iPad zeigen sie schwarz (iPhone, iPad)
//   Logo        fuer den Ladebildschirm von iPhone und iPad, ohne Hintergrund - die Startbilder in allen
//               Bildschirmgroessen setzt der Server daraus zusammen (DJS_Tool_App::launch_png)
(function () {
    "use strict";
    const config = window.djsAppIcon;
    if (!config) {
        return;
    }
    const byId = (id) => document.getElementById(id);
    const icon = byId(config.fields.icon);
    const bg = byId(config.fields.bg);
    const size = byId(config.fields.size);
    const start = byId(config.fields.background);
    const launch = byId(config.fields.launch);
    const launchSize = byId(config.fields.launchSize);
    if (!icon || !size || !icon.form) {
        return;
    }
    const form = icon.form;
    const labels = config.labels || {};
    const launchConfig = config.launch || {};

    // Wie viel Android vom Symbol (maskable) zeigt, als Anteil an der Kante - so baut Chromium die installierte App:
    // Auf dem Startbildschirm steckt das Bild mit Rand im adaptiven Symbol (83 von 108 dp), dessen Form die inneren
    // 72 dp zeigt. Auf dem Ladebildschirm (ab Android 12) zeigt die Form nur die inneren zwei Drittel des Bilds.
    const ANDROID_HOME = 72 / 83;
    const ANDROID_LAUNCH = 2 / 3;
    // Sicherer Bereich fuer "Automatisch", als Durchmesser eines Kreises an der Kante: Jede Form auf dem
    // Ladebildschirm von Android zeigt einen Kreis von 61 % (66 von 108 dp) - 60 % laesst dem Bild einen Hauch Rand.
    // iPhone und iPad schneiden nichts ab, nur die Ecken runden sie: 80 %, der sichere Kreis des Manifests.
    const SAFE = { maskable: 0.6, apple: 0.8 };
    // Fassung des Verfahrens: Aendert sich das Zeichnen, baut das naechste Speichern neu
    const METHOD = "2";
    const LAUNCH_METHOD = "1";
    // Ladebildschirm im Hochformat eines Telefons fuer die Vorschau (CSS-Pixel, etwa 9 : 19,5)
    const PHONE = { width: 120, height: 260 };
    // Android, an der Breite eines Telefons (412 dp): Das Symbol fuellt eine Flaeche von 192 dp, sichtbar sind deren
    // zwei Drittel. Ein Symbol ohne maskable rueckt Chromium um 26,5 % je Seite ein, damit es ganz zu sehen ist.
    const ANDROID_SPLASH = (192 * ANDROID_LAUNCH) / 412;
    const ANDROID_PLAIN = (192 * (1 - 2 * 0.265)) / 412;

    const hex = (value) => {
        const text = String(value || "").trim();
        return /^#(?:[0-9a-f]{3}){1,2}$/i.test(text) ? text.toLowerCase() : "";
    };
    // Hintergrund beim Start (Einstellung, Theme), sonst Weiss - auch der der Startbilder
    const launchBackground = () => hex(start && start.value) || hex(config.themeBackground) || "#ffffff";
    // Hintergrund des Symbols: eigene Farbe, sonst der Hintergrund beim Start
    const background = () => hex(bg && bg.value) || launchBackground();

    const canvas = (width, height = width) => {
        const element = document.createElement("canvas");
        element.width = width;
        element.height = height;
        return element;
    };

    // Jedes Bild einmal je Adresse laden
    const images = new Map();
    const load = (url) => {
        if (!images.has(url)) {
            images.set(
                url,
                new Promise((resolve, reject) => {
                    const element = new Image();
                    // Liegt die Mediathek auf anderer Herkunft (CDN), darf die Leinwand das Bild nur mit CORS lesen
                    element.crossOrigin = "anonymous";
                    element.onload = () => resolve(element);
                    element.onerror = () => reject(new Error("load"));
                    element.src = url;
                })
            );
        }
        return images.get(url);
    };

    const naturalSize = (element) => ({ width: element.naturalWidth || 512, height: element.naturalHeight || 512 });

    // Zeichnet das Bild eingepasst und mittig in ein Quadrat der Kante edge, mit dem Anteil scale an der Kante;
    // gibt die Flaeche zurueck, die es bedeckt
    const draw = (ctx, element, edge, scale) => {
        const { width, height } = naturalSize(element);
        const fit = (edge * scale) / Math.max(width, height);
        const area = { x: (edge - width * fit) / 2, y: (edge - height * fit) / 2, width: width * fit, height: height * fit };
        ctx.imageSmoothingEnabled = true;
        ctx.imageSmoothingQuality = "high";
        ctx.drawImage(element, area.x, area.y, area.width, area.height);
        return area;
    };

    // Wie weit reicht das Bild? opaque: ohne durchsichtige Stelle - gemessen auf dem Bild selbst, nicht auf den
    // Raendern, die ein Querformat beim Einpassen bekommt. radius: der sichtbare Punkt, der am weitesten von der
    // Mitte liegt - 1 ist die Mitte einer Kante (rundes Logo), 1,41 eine Ecke (eckiges Bild).
    const measure = (element) => {
        const edge = 128;
        const ctx = canvas(edge).getContext("2d", { willReadFrequently: true });
        const area = draw(ctx, element, edge, 1);
        // Die Randpixel der Flaeche sind beim Verkleinern halb durchsichtig geglaettet und zaehlen nicht
        const left = Math.ceil(area.x) + 1;
        const right = Math.floor(area.x + area.width) - 1;
        const top = Math.ceil(area.y) + 1;
        const bottom = Math.floor(area.y + area.height) - 1;
        const data = ctx.getImageData(0, 0, edge, edge).data;
        let opaque = true;
        let radius = 0;
        for (let y = 0; y < edge; y++) {
            for (let x = 0; x < edge; x++) {
                const alpha = data[(y * edge + x) * 4 + 3];
                if (alpha < 250 && x >= left && x < right && y >= top && y < bottom) {
                    opaque = false;
                }
                if (alpha > 24) {
                    radius = Math.max(radius, Math.hypot(x + 0.5 - edge / 2, y + 0.5 - edge / 2));
                }
            }
        }
        return { opaque, radius: radius / (edge / 2) };
    };

    // Anteil des Bilds an der Kante des Symbols (iPhone, iPad, Android). "Automatisch": Ein Bild ohne durchsichtige
    // Stelle reicht bis an den Rand (ein Querformat mit dem Hintergrund oben und unten), jedes andere bis an den
    // sicheren Bereich safe - ein rundes Logo also auf genau dessen Durchmesser.
    const scaleFor = (shape, safe) => {
        const chosen = parseInt(size.value, 10);
        if (chosen > 0) {
            return chosen / 100;
        }
        return shape.opaque ? 1 : Math.min(2, safe / Math.max(shape.radius, 0.05));
    };

    // Alle Symbole als Leinwand: Name => <canvas>
    const build = async () => {
        const element = await load(icon.dataset.url || "");
        const shape = measure(element);
        const fill = background();
        const result = {};
        Object.entries(config.icons).forEach(([name, edge]) => {
            const target = canvas(edge);
            const ctx = target.getContext("2d");
            if (name.indexOf("any-") === 0) {
                draw(ctx, element, edge, 1);
            } else {
                ctx.fillStyle = fill;
                ctx.fillRect(0, 0, edge, edge);
                draw(ctx, element, edge, scaleFor(shape, name.indexOf("maskable-") === 0 ? SAFE.maskable : SAFE.apple));
            }
            result[name] = target;
        });
        return result;
    };

    // Bild des Ladebildschirms: das eigene, sonst das des Symbols, sonst das Website-Icon
    const launchUrl = () => (launch && launch.value && launch.dataset.url) || (icon.value && icon.dataset.url) || launchConfig.siteIcon || "";
    // Anteil des Logos an der kuerzeren Seite des Bildschirms ("30%"), wie DJS_Tool_App::launch_share
    const launchShare = () => {
        const chosen = parseInt(launchSize && launchSize.value, 10);
        return chosen >= 10 && chosen <= 90 ? chosen / 100 : 0.3;
    };

    const png = (target) =>
        new Promise((resolve, reject) => {
            target.toBlob((data) => (data ? resolve(data) : reject(new Error("png"))), "image/png");
        });

    // Logo fuer die Startbilder: das Bild ohne Hintergrund, so gross, wie es das groesste Startbild braucht (die
    // kuerzeste Seite des groessten Bildschirms mal dem Anteil, hoechstens launch.edge). Wird die Datei groesser, als
    // der Server annimmt (ein Foto als PNG), kleiner - der Server vergroessert es dann ein wenig.
    const buildLaunch = async () => {
        const element = await load(launchUrl());
        const { width, height } = naturalSize(element);
        let edge = Math.min(launchConfig.edge || 1024, Math.ceil((launchConfig.screen || 2064) * launchShare()));
        for (let round = 0; round < 6; round++) {
            const fit = edge / Math.max(width, height);
            const target = canvas(Math.max(1, Math.round(width * fit)), Math.max(1, Math.round(height * fit)));
            const ctx = target.getContext("2d");
            ctx.imageSmoothingEnabled = true;
            ctx.imageSmoothingQuality = "high";
            ctx.drawImage(element, 0, 0, target.width, target.height);
            const data = await png(target);
            if (!launchConfig.bytes || !(data.size > launchConfig.bytes)) {
                return data;
            }
            edge = Math.floor(edge * 0.75);
        }
        throw new Error("size");
    };

    // ---------- Vorschau ----------

    // Kasten mit Ueberschrift, Kacheln und Meldung unter einem Feld
    const preview = (heading, field) => {
        const element = document.createElement("div");
        element.className = "djs-app-icon";
        const title = document.createElement("p");
        title.className = "djs-app-icon__heading";
        title.textContent = heading || "";
        const tiles = document.createElement("div");
        tiles.className = "djs-app-icon__tiles";
        const status = document.createElement("p");
        status.className = "djs-app-icon__status";
        status.setAttribute("role", "status");
        element.append(title, tiles, status);
        (field.closest("td") || field.parentNode).appendChild(element);
        return { element, tiles, status };
    };
    const tile = (tiles, label, modifier, width, height = width) => {
        const figure = document.createElement("figure");
        figure.className = "djs-app-icon__tile djs-app-icon__tile--" + modifier;
        const scale = Math.min(window.devicePixelRatio || 1, 3);
        const view = canvas(Math.round(width * scale), Math.round(height * scale));
        view.setAttribute("aria-hidden", "true");
        const caption = document.createElement("figcaption");
        caption.textContent = labels[label] || label;
        figure.append(view, caption);
        tiles.appendChild(figure);
        return view;
    };

    // Symbol, wie das Geraet es zeigt: Android als Kreis (haeufigste Form) im Ausschnitt des Startbildschirms,
    // iPhone/iPad als abgerundetes Quadrat, der Computer ganz
    const symbol = preview(labels.preview, size);
    const views = [
        ["android", "maskable-512", "circle", ANDROID_HOME],
        ["apple", "apple-180", "rounded", 1],
        ["computer", "any-192", "square", 1],
    ].map(([label, source, outline, crop]) => ({ view: tile(symbol.tiles, label, label, 96), source, outline, crop }));

    // Zeichnet den mittleren Ausschnitt crop (Anteil an der Kante) der Leinwand source in das Quadrat x, y, edge
    const drawCrop = (ctx, source, crop, x, y, edge) => {
        const part = source.width * crop;
        const offset = (source.width - part) / 2;
        ctx.imageSmoothingQuality = "high";
        ctx.drawImage(source, offset, offset, part, part, x, y, edge, edge);
    };

    const paint = ({ view, source, outline, crop }, canvases) => {
        const edge = view.width;
        const ctx = view.getContext("2d");
        ctx.clearRect(0, 0, edge, edge);
        ctx.save();
        ctx.beginPath();
        if (outline === "circle") {
            ctx.arc(edge / 2, edge / 2, edge / 2, 0, Math.PI * 2);
        } else if (outline === "rounded" && ctx.roundRect) {
            ctx.roundRect(0, 0, edge, edge, edge * 0.225);
        } else {
            ctx.rect(0, 0, edge, edge);
        }
        ctx.clip();
        drawCrop(ctx, canvases[source], crop, 0, 0, edge);
        ctx.restore();
    };

    // Ladebildschirm: Android aus dem Symbol, iPhone/iPad mit dem Logo
    const loading = launch && launchSize ? preview(labels.launchPreview, launchSize) : null;
    const phones = loading
        ? { android: tile(loading.tiles, "android", "phone", PHONE.width, PHONE.height), apple: tile(loading.tiles, "apple", "phone", PHONE.width, PHONE.height) }
        : null;

    const phone = (view, fill, content) => {
        const ctx = view.getContext("2d");
        const { width, height } = view;
        ctx.clearRect(0, 0, width, height);
        ctx.save();
        ctx.beginPath();
        if (ctx.roundRect) {
            ctx.roundRect(0, 0, width, height, width * 0.14);
        } else {
            ctx.rect(0, 0, width, height);
        }
        ctx.clip();
        ctx.fillStyle = fill;
        ctx.fillRect(0, 0, width, height);
        content(ctx, width, height);
        ctx.restore();
    };
    // Bild eingepasst in ein Quadrat der Kante edge um die Mitte des Telefons
    const centered = (ctx, element, width, height, edge) => {
        const natural = naturalSize(element);
        const fit = edge / Math.max(natural.width, natural.height);
        const w = natural.width * fit;
        const h = natural.height * fit;
        ctx.imageSmoothingQuality = "high";
        ctx.drawImage(element, (width - w) / 2, (height - h) / 2, w, h);
    };

    const paintLaunch = (canvases, logo, plain) => {
        const fill = launchBackground();
        phone(phones.android, fill, (ctx, width, height) => {
            if (canvases) {
                const edge = width * ANDROID_SPLASH;
                ctx.beginPath();
                ctx.arc(width / 2, height / 2, edge / 2, 0, Math.PI * 2);
                ctx.clip();
                drawCrop(ctx, canvases["maskable-512"], ANDROID_LAUNCH, (width - edge) / 2, (height - edge) / 2, edge);
            } else if (plain) {
                centered(ctx, plain, width, height, width * ANDROID_PLAIN);
            }
        });
        phone(phones.apple, fill, (ctx, width, height) => {
            if (logo) {
                centered(ctx, logo, width, height, Math.min(width, height) * launchShare());
            }
        });
    };

    let run = 0;
    const update = async () => {
        const current = ++run;
        const chosen = Boolean(icon.value && icon.dataset.url);
        symbol.element.hidden = !chosen;
        let canvases = null;
        if (chosen) {
            try {
                canvases = await build();
                if (current === run) {
                    views.forEach((view) => paint(view, canvases));
                    symbol.tiles.hidden = false;
                    symbol.status.textContent = "";
                }
            } catch (error) {
                canvases = null;
                if (current === run) {
                    symbol.tiles.hidden = true;
                    symbol.status.textContent = labels.error || "";
                }
            }
        }
        if (!loading || current !== run) {
            return;
        }
        let failed = false;
        const url = launchUrl();
        const logo = url
            ? await load(url).catch(() => {
                  failed = true;
                  return null;
              })
            : null;
        // Ohne eigenes Symbol zeigt Android das Website-Icon, eingerueckt
        const plain = !canvases && launchConfig.siteIcon ? await load(launchConfig.siteIcon).catch(() => null) : null;
        if (current === run) {
            paintLaunch(canvases, logo, plain);
            loading.status.textContent = failed ? labels.launchError || "" : "";
        }
    };
    let timer = 0;
    const later = () => {
        clearTimeout(timer);
        timer = setTimeout(update, 120);
    };
    [icon, bg, size, start, launch, launchSize].forEach((field) => {
        if (field) {
            field.addEventListener("input", later);
            field.addEventListener("change", later);
        }
    });
    update();

    // ---------- Speichern ----------

    // Woraus Symbole und Logo entstehen. Gleichen sie denen des Gespeicherten, baut das Speichern nichts neu.
    const signature = () => [METHOD, icon.value, icon.dataset.url || "", background(), size.value].join("|");
    const launchSignature = () => [LAUNCH_METHOD, launchUrl(), launchSize ? launchSize.value : ""].join("|");

    // Haengt eine Datei als verstecktes Upload-Feld an das Formular
    const attach = (name, file, data) => {
        const field = document.createElement("input");
        field.type = "file";
        field.name = name;
        field.hidden = true;
        const transfer = new DataTransfer();
        transfer.items.add(new File([data], file, { type: "image/png" }));
        field.files = transfer.files;
        form.appendChild(field);
    };
    const hidden = (name, value) => {
        const field = document.createElement("input");
        field.type = "hidden";
        field.name = name;
        field.value = value;
        form.appendChild(field);
    };
    // Baut einen Teil; schlaegt es fehl, steht die Meldung unter seiner Vorschau
    const step = async (task, box, message) => {
        try {
            return await task();
        } catch (error) {
            box.element.hidden = false;
            box.status.textContent = message || "";
            box.status.scrollIntoView({ block: "center" });
            throw error;
        }
    };

    let ready = false;
    form.addEventListener("submit", async (event) => {
        if (ready) {
            return;
        }
        const icons = Boolean(icon.value) && !(config.signature && signature() === config.signature);
        const logo = Boolean(loading) && launchUrl() !== "" && launchSignature() !== launchConfig.signature;
        if (!icons && !logo) {
            return;
        }
        event.preventDefault();
        const button = event.submitter;
        if (button) {
            button.disabled = true;
        }
        const busy = [];
        if (icons) {
            symbol.status.textContent = labels.building || "";
            busy.push(symbol.status);
        }
        if (logo) {
            loading.status.textContent = labels.launchBuilding || "";
            busy.push(loading.status);
        }
        try {
            const files = [];
            if (icons) {
                const canvases = await step(build, symbol, labels.error);
                for (const [name, target] of Object.entries(canvases)) {
                    files.push(["djs_app_icon[" + name + "]", name + ".png", await step(() => png(target), symbol, labels.error)]);
                }
            }
            if (logo) {
                files.push(["djs_app_launch", "launch.png", await step(buildLaunch, loading, labels.launchError)]);
            }
            form.querySelectorAll('input[name^="djs_app_icon"], input[name^="djs_app_launch"]').forEach((old) => old.remove());
            // Als Dateien, nicht als Text im Formular: kleiner, und eine Firewall vor dem Server begrenzt
            // Formulartext oft auf 128 KB, Dateien nicht - wie beim Hochladen in die Mediathek
            files.forEach(([name, file, data]) => attach(name, file, data));
            if (icons) {
                hidden("djs_app_icon_signature", signature());
            }
            if (logo) {
                hidden("djs_app_launch_signature", launchSignature());
            }
            form.enctype = "multipart/form-data";
            ready = true;
            // form.submit waere der Knopf namens "submit" (submit_button), nicht die Methode
            HTMLFormElement.prototype.submit.call(form);
        } catch (error) {
            // "Baue ..." bleibt nicht stehen, wo nichts mehr gebaut wird
            busy.forEach((status) => {
                if (status.textContent === labels.building || status.textContent === labels.launchBuilding) {
                    status.textContent = "";
                }
            });
            if (button) {
                button.disabled = false;
            }
        }
    });
})();
