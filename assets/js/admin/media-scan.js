/*
 * Created on   : Sun Dec 20 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : media-scan.js
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */

// Mediathek > Dateien finden (functions/media/scan.php): Anhoeren, Wellenform und Laenge je Zeile, Thema fuer alle
// gewaehlten, Filter "nur ohne Eintrag". Beim Abschicken gehen nur die gewaehlten Zeilen mit.
(function () {
    "use strict";
    const config = window.djsMediaScan;
    const form = document.querySelector("[data-djs-media-scan]");
    if (!config || !form) {
        return;
    }
    form.closest(".wrap").querySelectorAll("[data-script-only]").forEach((node) => node.removeAttribute("hidden"));

    const rows = [...form.querySelectorAll("[data-djs-scan-row]")];
    const picks = () => rows.map((row) => row.querySelector('input[name="pick[]"]')).filter(Boolean);
    const create = form.querySelector("[data-djs-scan-create]");
    const every = form.querySelector("[data-djs-scan-every]");

    // ---- Auswahl ------------------------------------------------------------
    const count = () => {
        const picked = picks().filter((box) => box.checked).length;
        create.disabled = picked === 0;
        create.textContent = picked ? config.create.replace("%d", String(picked)) : config.none;
        const visible = picks().filter((box) => !box.closest("tr").hidden);
        every.checked = visible.length > 0 && visible.every((box) => box.checked);
        every.indeterminate = !every.checked && visible.some((box) => box.checked);
    };
    form.addEventListener("change", (event) => {
        if (event.target === every) {
            picks().filter((box) => !box.closest("tr").hidden).forEach((box) => (box.checked = every.checked));
        }
        if (event.target.matches('select[name^="topic["]')) {
            // Wer ein Thema waehlt, will die Datei auch anlegen
            const box = event.target.closest("tr").querySelector('input[name="pick[]"]');
            box.checked = box.checked || event.target.value !== "0";
        }
        count();
    });
    form.addEventListener("input", (event) => {
        if (event.target.matches('input[name^="title["]')) {
            event.target.closest("tr").querySelector('input[name="pick[]"]').checked = true;
            count();
        }
    });

    const bulk = form.querySelector("[data-djs-scan-bulk]");
    form.querySelector("[data-djs-scan-apply]").addEventListener("click", () => {
        if (bulk.value === "") {
            return;
        }
        picks().filter((box) => box.checked).forEach((box) => (box.closest("tr").querySelector('select[name^="topic["]').value = bulk.value));
    });

    // Erfasste Dateien sind zuerst ausgeblendet; ohne Skript stehen alle da. Ausgeblendete Zeilen laden auch keine
    // Wellenform.
    const fresh = form.querySelector("[data-djs-scan-fresh]");
    const filter = () => rows.filter((row) => row.dataset.djsScanRow === "used").forEach((row) => (row.hidden = fresh.checked));
    fresh.addEventListener("change", () => {
        filter();
        count();
    });
    filter();

    // Nicht gewaehlte Zeilen schicken nichts mit: Titel und Thema von hundert Zeilen kaemen sonst an die Grenze
    // max_input_vars des Servers.
    form.addEventListener("submit", () => {
        rows.forEach((row) => {
            const box = row.querySelector('input[name="pick[]"]');
            if (box && !box.checked) {
                row.querySelectorAll('input[name^="title["], select[name^="topic["]').forEach((field) => (field.disabled = true));
            }
        });
    });
    count();

    // ---- Anhoeren -----------------------------------------------------------
    let playing = null;
    const audio = new Audio();
    audio.preload = "none";
    const show = (button, on) => {
        button.setAttribute("aria-pressed", on ? "true" : "false");
        button.querySelector(".dashicons").className = "dashicons dashicons-controls-" + (on ? "pause" : "play");
        button.title = on ? config.stop : config.play;
    };
    const stop = () => {
        audio.pause();
        if (playing) {
            show(playing, false);
            playing = null;
        }
    };
    audio.addEventListener("ended", stop);
    audio.addEventListener("error", stop);
    form.querySelectorAll("[data-djs-scan-play]").forEach((button) => {
        button.title = config.play;
        button.addEventListener("click", () => {
            const again = playing === button;
            stop();
            if (again) {
                return;
            }
            audio.src = button.dataset.djsScanPlay;
            audio.play().then(() => {
                playing = button;
                show(button, true);
            }, stop);
        });
    });

    // ---- Wellenform und Laenge ----------------------------------------------
    // Wie media-waves.js: einmal einlesen mit 8 kHz, je Abschnitt der lauteste Wert, Wurzelkurve
    const Context = window.OfflineAudioContext || window.webkitOfflineAudioContext;
    const decoder = () => {
        try {
            return new Context(1, 1, 8000);
        } catch {
            return new Context(1, 1, 44100);
        }
    };
    const measure = (buffer) => {
        const channels = Array.from({ length: buffer.numberOfChannels }, (_, n) => buffer.getChannelData(n));
        const size = Math.max(1, Math.floor(buffer.length / config.bars));
        const peaks = Array.from({ length: config.bars }, (_, bar) => {
            let peak = 0;
            for (let i = bar * size; i < Math.min(buffer.length, (bar + 1) * size); i++) {
                for (const data of channels) {
                    peak = Math.max(peak, Math.abs(data[i]));
                }
            }
            return peak;
        });
        const top = Math.max(...peaks) || 1;
        return peaks.map((peak) => Math.max(6, Math.round(100 * Math.pow(peak / top, 0.7))));
    };
    const draw = (svg, bars) => {
        svg.replaceChildren(
            ...bars.map((height, n) => {
                const bar = document.createElementNS("http://www.w3.org/2000/svg", "rect");
                bar.setAttribute("x", String(n * 4 + 0.5));
                bar.setAttribute("y", String((100 - height) / 2));
                bar.setAttribute("width", "3");
                bar.setAttribute("height", String(height));
                bar.setAttribute("rx", "1.5");
                return bar;
            })
        );
    };
    const clock = (seconds) => {
        const s = Math.round(seconds);
        const h = Math.floor(s / 3600);
        const m = Math.floor((s % 3600) / 60);
        const rest = String(s % 60).padStart(2, "0");
        return h ? h + ":" + String(m).padStart(2, "0") + ":" + rest : m + ":" + rest;
    };
    // Nur die Laenge, ohne die Datei ganz zu laden: fuer sehr grosse Dateien und Formate, die der Browser nicht
    // einlesen kann
    const length = (url) =>
        new Promise((resolve) => {
            const probe = new Audio();
            probe.preload = "metadata";
            probe.addEventListener("loadedmetadata", () => resolve(probe.duration), { once: true });
            probe.addEventListener("error", () => resolve(NaN), { once: true });
            probe.src = url;
        });
    // Groesser als das liest der Browser nicht fuer die Wellenform ein (ein Mitschnitt von Stunden)
    const largest = 80 * 1024 * 1024;

    const queue = [];
    let running = 0;
    const next = () => {
        while (running < 2 && queue.length) {
            const row = queue.shift();
            running++;
            read(row).finally(() => {
                running--;
                next();
            });
        }
    };
    const read = async (row) => {
        const url = row.querySelector("[data-djs-scan-play]").dataset.djsScanPlay;
        const out = row.querySelector("[data-djs-scan-length]");
        try {
            const response = await fetch(url);
            if (!response.ok) {
                throw new Error(String(response.status));
            }
            if (!Context || Number(response.headers.get("Content-Length")) > largest) {
                response.body?.cancel();
                throw new Error("large");
            }
            const buffer = await decoder().decodeAudioData(await response.arrayBuffer());
            draw(row.querySelector("[data-djs-scan-wave]"), measure(buffer));
            out.textContent = clock(buffer.duration);
        } catch {
            const seconds = await length(url);
            out.textContent = Number.isFinite(seconds) ? clock(seconds) : "–";
        }
    };
    const watch = new IntersectionObserver(
        (entries) => {
            entries
                .filter((entry) => entry.isIntersecting)
                .forEach((entry) => {
                    watch.unobserve(entry.target);
                    queue.push(entry.target);
                });
            next();
        },
        { rootMargin: "200px 0px" }
    );
    rows.forEach((row) => watch.observe(row));
})();
