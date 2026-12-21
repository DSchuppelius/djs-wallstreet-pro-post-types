/*
 * Created on   : Mon Dec 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : media-wave.js
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */

// Wellenform einer Tondatei: einmal einlesen, in gleich lange Abschnitte teilen, je Abschnitt der lauteste Wert.
// Fuer media-waves.js (Liste der Eintraege) und media-scan.js ("Dateien finden").
(function () {
    "use strict";
    const Context = window.OfflineAudioContext || window.webkitOfflineAudioContext;
    // Groesser als das liest der Browser nicht ein (ein Mitschnitt von Stunden)
    const LARGEST = 80 * 1024 * 1024;

    // Beim Einlesen rechnet der Browser auf die Abtastrate des Kontexts um. 8 kHz reichen fuer die Balken und brauchen fuer
    // eine halbe Stunde rund 100 MB statt gut 600 MB mit 44,1 kHz. Aeltere Browser nehmen so kleine Raten nicht an.
    const decoder = () => {
        try {
            return new Context(1, 1, 8000);
        } catch {
            return new Context(1, 1, 44100);
        }
    };

    const measure = (buffer, bars) => {
        const channels = Array.from({ length: buffer.numberOfChannels }, (_, n) => buffer.getChannelData(n));
        const size = Math.max(1, Math.floor(buffer.length / bars));
        const peaks = Array.from({ length: bars }, (_, bar) => {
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

    // Liest eine Datei: {seconds, wave}. Fehler: "missing" (der Server liefert sie nicht) oder "unreadable" (zu gross,
    // Format unbekannt).
    const read = async (url, bars) => {
        let response;
        try {
            response = await fetch(url);
        } catch {
            throw new Error("missing");
        }
        if (!response.ok) {
            throw new Error("missing");
        }
        if (!Context || Number(response.headers.get("Content-Length")) > LARGEST) {
            response.body?.cancel();
            throw new Error("unreadable");
        }
        let buffer;
        try {
            buffer = await decoder().decodeAudioData(await response.arrayBuffer());
        } catch {
            throw new Error("unreadable");
        }
        return { seconds: buffer.duration, wave: measure(buffer, bars) };
    };

    window.djsMediaWave = { measure, read };
})();
