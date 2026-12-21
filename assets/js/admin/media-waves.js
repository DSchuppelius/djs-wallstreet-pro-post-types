/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : media-waves.js
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */

// Wellenform der Tonaufnahmen (functions/media/waves.php): Berechnet alle, die noch fehlen, solange die Seite offen ist,
// zwei Dateien zugleich. Gespeichert wird in Paketen, denn danach baut der Server das Verzeichnis neu. Wer die Seite
// verlaesst, verliert nichts: Das angefangene Paket geht noch hinaus, der Rest kommt beim naechsten Mal.
(function () {
    "use strict";
    const config = window.djsMediaWaves;
    if (!config || !window.djsMediaWave) {
        return;
    }

    // Was dieser Browser schon einmal nicht lesen konnte, holt er nicht bei jedem Besuch wieder
    const KEY = "djs-media-wave-unreadable";
    let skip = [];
    try {
        skip = JSON.parse(localStorage.getItem(KEY)) || [];
    } catch {
        // Kein Speicher: dann versucht er es wieder
    }
    const items = config.items.filter((item) => !skip.includes(item.url));
    if (!items.length) {
        return;
    }
    const total = items.length;

    const notice = document.createElement("div");
    notice.className = "notice notice-info";
    const line = (parent) => parent.appendChild(document.createElement("p"));
    const count = line(notice);
    // Vorgelesen wird nur, dass es losgeht, und das Ergebnis - nicht jede Zahl
    const note = line(notice);
    note.setAttribute("role", "status");
    document.querySelector(".wrap .wp-header-end, .wrap h1")?.after(notice);
    note.textContent = config.wait;

    let done = 0;
    let ready = [];
    const failed = [];
    const show = () => (count.textContent = config.progress.replace("%1$d", String(done)).replace("%2$d", String(total)));
    show();

    const save = async (last) => {
        const pack = ready;
        ready = [];
        if (!pack.length) {
            return;
        }
        try {
            const response = await fetch(config.url, {
                method: "POST",
                keepalive: Boolean(last),
                headers: { "Content-Type": "application/json", "X-WP-Nonce": config.nonce },
                body: JSON.stringify({ items: pack }),
            });
            done += response.ok ? (await response.json()).saved.length : 0;
        } catch {
            // Nicht gespeichert: Die Aufnahmen stehen beim naechsten Besuch wieder in der Liste
        }
        show();
    };

    const work = async () => {
        for (let item = items.shift(); item; item = items.shift()) {
            try {
                const { seconds, wave } = await window.djsMediaWave.read(item.url, config.bars);
                ready.push({ id: item.id, file: item.url, seconds: Math.round(seconds), wave });
            } catch (error) {
                failed.push(item.url);
                if (error.message === "unreadable") {
                    skip.push(item.url);
                }
            }
            if (ready.length >= config.pack) {
                await save();
            }
        }
    };
    window.addEventListener("pagehide", () => save(true));

    Promise.all([work(), work()])
        .then(() => save())
        .then(() => {
            notice.classList.replace("notice-info", done === total ? "notice-success" : "notice-warning");
            note.textContent = done === total ? config.done : failed.length ? config.failed.replace("%s", failed.map((url) => decodeURIComponent(url.split("/").pop())).sort().join(", ")) : config.again;
            try {
                localStorage.setItem(KEY, JSON.stringify(skip));
            } catch {
                // Kein Speicher
            }
        });
})();
