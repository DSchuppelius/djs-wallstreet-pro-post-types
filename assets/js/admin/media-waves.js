/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : media-waves.js
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */

// Wellenform der Tonaufnahmen (functions/media/waves.php): liest jede Datei einmal, teilt sie in gleich lange
// Abschnitte und speichert je Abschnitt den lautesten Wert. Laeuft im Hintergrund, eine Datei nach der anderen.
(function () {
    "use strict";
    const config = window.djsMediaWaves;
    const Context = window.OfflineAudioContext || window.webkitOfflineAudioContext;
    if (!config || !Context) {
        return;
    }

    // Beim Einlesen rechnet der Browser auf die Abtastrate des Kontexts um. 8 kHz reichen fuer die Balken und brauchen fuer
    // eine halbe Stunde rund 100 MB statt gut 600 MB mit 44,1 kHz. Aeltere Browser nehmen so kleine Raten nicht an.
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
        // Leise Stellen bleiben sichtbar: Wurzelkurve statt gerader, mindestens ein kleiner Balken
        return peaks.map((peak) => Math.max(6, Math.round(100 * Math.pow(peak / top, 0.7))));
    };

    const notice = document.createElement("div");
    notice.className = "notice notice-info";
    notice.setAttribute("role", "status");
    const text = document.createElement("p");
    notice.append(text);
    const anchor = document.querySelector(".wrap h1");
    if (anchor) {
        anchor.after(notice);
    }

    const run = async () => {
        const context = decoder();
        let done = 0;
        for (const item of config.items) {
            text.textContent = config.progress.replace("%1$d", String(done)).replace("%2$d", String(config.items.length));
            try {
                const response = await fetch(item.url);
                if (!response.ok) {
                    continue;
                }
                const buffer = await context.decodeAudioData(await response.arrayBuffer());
                const saved = await fetch(config.url, {
                    method: "POST",
                    headers: { "Content-Type": "application/json", "X-WP-Nonce": config.nonce },
                    body: JSON.stringify({ id: item.id, file: item.url, seconds: Math.round(buffer.duration), wave: measure(buffer) }),
                });
                done += saved.ok ? 1 : 0;
            } catch {
                // Datei fehlt oder der Browser kennt das Format nicht: Die Aufnahme behaelt gleich hohe Balken
            }
        }
        text.textContent = config.progress.replace("%1$d", String(done)).replace("%2$d", String(config.items.length));
    };
    run();
})();
