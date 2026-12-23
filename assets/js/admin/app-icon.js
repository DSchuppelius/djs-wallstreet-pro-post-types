/*
 * Created on   : Wed Dec 23 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : app-icon.js
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */

// Symbol der App (Toolbox > Einstellungen > Web-App, functions/tools/settings.php): zeigt, wie das gewaehlte Bild auf
// den Geraeten aussieht, und baut beim Speichern daraus die Symbole (DJS_Tool_App::ICONS), die das Formular als
// PNG-Dateien hochlaedt. Gebaut wird im Browser, weil er jedes Bild der Mediathek zeichnen kann, auch ein SVG.
//   any-*       das Bild ohne Hintergrund, eingepasst (Computer)
//   maskable-*  auf dem Hintergrund des Symbols, so gross, dass jede Form von Android es ganz zeigt (Android)
//   apple-*     wie maskable, ohne durchsichtige Stelle - iPhone und iPad zeigen sie schwarz (iPhone, iPad)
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
    if (!icon || !size || !icon.form) {
        return;
    }
    const form = icon.form;
    const labels = config.labels || {};

    // Sicherer Bereich der Formen von Android: ein Kreis, dessen Durchmesser 80 % der Kante misst
    const SAFE = 0.8;
    // Fassung des Verfahrens: Aendert sich das Zeichnen, baut das naechste Speichern die Symbole neu
    const METHOD = "1";

    const hex = (value) => {
        const text = String(value || "").trim();
        return /^#(?:[0-9a-f]{3}){1,2}$/i.test(text) ? text.toLowerCase() : "";
    };
    // Hintergrund des Symbols: eigene Farbe, sonst der Hintergrund beim Start (Einstellung, Theme), sonst Weiss
    const background = () => hex(bg && bg.value) || hex(start && start.value) || hex(config.themeBackground) || "#ffffff";

    const canvas = (edge) => {
        const element = document.createElement("canvas");
        element.width = edge;
        element.height = edge;
        return element;
    };

    // Das Bild einmal je Adresse laden
    let image = { url: "", promise: null };
    const load = (url) => {
        if (image.url !== url) {
            image = {
                url,
                promise: new Promise((resolve, reject) => {
                    const element = new Image();
                    // Liegt die Mediathek auf anderer Herkunft (CDN), darf die Leinwand das Bild nur mit CORS lesen
                    element.crossOrigin = "anonymous";
                    element.onload = () => resolve(element);
                    element.onerror = () => reject(new Error("load"));
                    element.src = url;
                }),
            };
        }
        return image.promise;
    };

    // Zeichnet das Bild eingepasst und mittig in ein Quadrat der Kante edge, mit dem Anteil scale an der Kante;
    // gibt die Flaeche zurueck, die es bedeckt
    const draw = (ctx, element, edge, scale) => {
        const width = element.naturalWidth || 512;
        const height = element.naturalHeight || 512;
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
    // sicheren Bereich - ein rundes Logo also auf 80 %.
    const scaleFor = (shape) => {
        const chosen = parseInt(size.value, 10);
        if (chosen > 0) {
            return chosen / 100;
        }
        return shape.opaque ? 1 : Math.min(2, SAFE / Math.max(shape.radius, 0.05));
    };

    // Alle Symbole als Leinwand: Name => <canvas>
    const build = async () => {
        const element = await load(icon.dataset.url || "");
        const shape = measure(element);
        const scale = scaleFor(shape);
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
                draw(ctx, element, edge, scale);
            }
            result[name] = target;
        });
        return result;
    };

    // ---------- Vorschau ----------

    const box = document.createElement("div");
    box.className = "djs-app-icon";
    const heading = document.createElement("p");
    heading.className = "djs-app-icon__heading";
    heading.textContent = labels.preview || "";
    const tiles = document.createElement("div");
    tiles.className = "djs-app-icon__tiles";
    const status = document.createElement("p");
    status.className = "djs-app-icon__status";
    status.setAttribute("role", "status");
    // Form, mit der das Geraet das Symbol zeigt: Android (Kreis, haeufigste Form), iPhone/iPad (abgerundetes Quadrat)
    const views = [
        ["android", "maskable-512", "circle"],
        ["apple", "apple-180", "rounded"],
        ["computer", "any-192", "square"],
    ].map(([label, source, outline]) => {
        const figure = document.createElement("figure");
        figure.className = "djs-app-icon__tile djs-app-icon__tile--" + label;
        const view = canvas(Math.round(96 * Math.min(window.devicePixelRatio || 1, 3)));
        view.setAttribute("aria-hidden", "true");
        const caption = document.createElement("figcaption");
        caption.textContent = labels[label] || label;
        figure.append(view, caption);
        tiles.appendChild(figure);
        return { view, source, outline };
    });
    box.append(heading, tiles, status);
    (size.closest("td") || size.parentNode).appendChild(box);

    const paint = ({ view, source, outline }, canvases) => {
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
        ctx.imageSmoothingQuality = "high";
        ctx.drawImage(canvases[source], 0, 0, edge, edge);
        ctx.restore();
    };

    let run = 0;
    const update = async () => {
        const current = ++run;
        const chosen = Boolean(icon.value && icon.dataset.url);
        box.hidden = !chosen;
        if (!chosen) {
            return;
        }
        try {
            const canvases = await build();
            if (current === run) {
                views.forEach((view) => paint(view, canvases));
                tiles.hidden = false;
                status.textContent = "";
            }
        } catch (error) {
            if (current === run) {
                tiles.hidden = true;
                status.textContent = labels.error || "";
            }
        }
    };
    let timer = 0;
    const later = () => {
        clearTimeout(timer);
        timer = setTimeout(update, 120);
    };
    [icon, bg, size, start].forEach((field) => {
        if (field) {
            field.addEventListener("input", later);
            field.addEventListener("change", later);
        }
    });
    update();

    // ---------- Speichern ----------

    const png = (target) =>
        new Promise((resolve, reject) => {
            target.toBlob((data) => (data ? resolve(data) : reject(new Error("png"))), "image/png");
        });

    // Woraus die Symbole entstehen. Gleicht er dem des gespeicherten Satzes, baut das Speichern nichts neu.
    const signature = () => [METHOD, icon.value, icon.dataset.url || "", background(), size.value].join("|");
    let ready = false;
    form.addEventListener("submit", async (event) => {
        if (ready || !icon.value || (config.signature && signature() === config.signature)) {
            return;
        }
        event.preventDefault();
        const button = event.submitter;
        if (button) {
            button.disabled = true;
        }
        status.textContent = labels.building || "";
        try {
            const canvases = await build();
            const files = await Promise.all(Object.entries(canvases).map(([name, target]) => png(target).then((data) => [name, data])));
            form.querySelectorAll('input[name^="djs_app_icon"]').forEach((old) => old.remove());
            // Als Dateien, nicht als Text im Formular: kleiner, und eine Firewall vor dem Server begrenzt
            // Formulartext oft auf 128 KB, Dateien nicht - wie beim Hochladen in die Mediathek
            files.forEach(([name, data]) => {
                const field = document.createElement("input");
                field.type = "file";
                field.name = "djs_app_icon[" + name + "]";
                field.hidden = true;
                const transfer = new DataTransfer();
                transfer.items.add(new File([data], name + ".png", { type: "image/png" }));
                field.files = transfer.files;
                form.appendChild(field);
            });
            const field = document.createElement("input");
            field.type = "hidden";
            field.name = "djs_app_icon_signature";
            field.value = signature();
            form.appendChild(field);
            form.enctype = "multipart/form-data";
            ready = true;
            // form.submit waere der Knopf namens "submit" (submit_button), nicht die Methode
            HTMLFormElement.prototype.submit.call(form);
        } catch (error) {
            status.textContent = labels.error || "";
            if (button) {
                button.disabled = false;
            }
            box.hidden = false;
            status.scrollIntoView({ block: "center" });
        }
    });
})();
