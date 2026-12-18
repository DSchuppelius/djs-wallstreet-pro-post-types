/*
 * Created on   : Fri Dec 11 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : djs-app.js
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 *
 * Web-App der Website (functions/tools/app.php, Anleitung: docs/APP.md): installieren und Seiten
 * fuer unterwegs speichern. Das Skript zeigt selbst nichts an - die Knoepfe baut das Theme und ruft
 * window.djsApp auf. Jede Aenderung meldet das Ereignis "djs-app:change" an document (detail: der
 * Zustand), ohne Netz traegt <html> die Klasse djs-app-offline. Kann der Browser die App, traegt <html>
 * djs-app-capable - gesetzt schon vom Inline-Skript im <head> (functions/tools/app.php), hier nur
 * bestaetigt (eine Seite aus dem Cache kann noch das Inline-Skript ohne die Klasse tragen).
 *
 * Der Service Worker startet erst, wenn jemand die App installiert, sie installiert oeffnet oder
 * "Offline speichern" einschaltet. Vorher legt die Website nichts auf dem Geraet ab. Wer es im
 * Browser oder in der App wieder ausschaltet, dem bleibt es aus ("0" im localStorage).
 *
 * Nimmt der Browser den Service Worker nicht an, bleibt alles aus und die Antwort sagt warum:
 * { ok: false, error: "blocked" } - die Website verbietet ihn (Content-Security-Policy worker-src,
 * docs/APP.md), "failed" - er liess sich nicht starten (ohne Netz, Installation abgebrochen).
 */
(function () {
    "use strict";

    const config = window.djsAppConfig || null;
    const KEY = "djs-app-offline";
    const doc = document;
    const storage = {
        get(key) {
            try {
                return window.localStorage.getItem(key);
            } catch (e) {
                return null;
            }
        },
        set(key, value) {
            try {
                if (value === null) window.localStorage.removeItem(key);
                else window.localStorage.setItem(key, value);
            } catch (e) {
                // privater Modus oder gesperrter Speicher: gilt dann nur fuer diesen Aufruf
            }
        },
    };
    const media = (query) => !!(window.matchMedia && window.matchMedia(query).matches);
    const standalone = media("(display-mode: standalone)") || media("(display-mode: minimal-ui)") || media("(display-mode: fullscreen)") || navigator.standalone === true;
    // iPadOS meldet sich als Mac - mit Touch
    const apple = /iPhone|iPad|iPod/.test(navigator.userAgent) || (/Macintosh/.test(navigator.userAgent) && navigator.maxTouchPoints > 1);
    const supported = !!(config && config.sw && "serviceWorker" in navigator && window.isSecureContext && window.caches && window.MessageChannel);

    const state = {
        supported,
        // Laeuft als installierte App
        standalone,
        // Der Browser bietet die Installation an (install() zeigt seinen Dialog)
        installable: false,
        // iPhone/iPad im Browser: Installation nur ueber "Teilen > Zum Home-Bildschirm"
        ios: apple && !standalone,
        // Seiten werden gespeichert
        offline: false,
        // Netz vorhanden
        online: navigator.onLine !== false,
    };
    let prompt = null;

    const emit = () => {
        doc.documentElement.classList.toggle("djs-app-offline", !state.online);
        doc.documentElement.classList.toggle("djs-app-standalone", state.standalone);
        doc.documentElement.classList.toggle("djs-app-capable", state.supported);
        doc.dispatchEvent(new CustomEvent("djs-app:change", { detail: Object.assign({}, state) }));
    };

    const same = (href) => {
        try {
            const url = new URL(href, window.location.href);
            return url.origin === window.location.origin ? url.href.split("#")[0] : null;
        } catch (e) {
            return null;
        }
    };
    const base = () => [config.start, config.offline].map(same).filter(Boolean);

    function registration() {
        return navigator.serviceWorker.getRegistration(config.scope).then((found) => (found && found.active && same(found.scope) === same(config.scope) ? found : null));
    }

    /** Warum der Browser den Service Worker nicht angenommen hat: "blocked" (verboten) oder "failed". */
    const reason = (error) => (error && error.name === "SecurityError" ? "blocked" : "failed");

    /**
     * Service Worker anmelden und warten, bis er laeuft. Scheitert seine Installation (er wird
     * "redundant"), lehnt das Versprechen ab - navigator.serviceWorker.ready wartete dann ewig.
     */
    function register() {
        // updateViaCache "all": Der Browser fragt hoechstens stuendlich nach einem neuen Service Worker (app.php)
        return navigator.serviceWorker.register(config.sw, { scope: config.scope, updateViaCache: "all" }).then((found) => {
            if (found.active) return found;
            const worker = found.installing || found.waiting;
            if (!worker) throw new Error("no service worker");
            return new Promise((resolve, reject) => {
                const check = () => {
                    if (worker.state === "activating" || worker.state === "activated") resolve(found);
                    else if (worker.state === "redundant") reject(new Error("installation failed"));
                    else return;
                    worker.removeEventListener("statechange", check);
                };
                worker.addEventListener("statechange", check);
                check();
            });
        });
    }

    /** Nachricht an den Service Worker, Antwort ueber einen eigenen Kanal. Ohne aktiven Service Worker: { ok: false }. */
    function send(message) {
        return registration().then(
            (found) =>
                new Promise((resolve) => {
                    const worker = found && found.active;
                    if (!worker) {
                        resolve({ ok: false });
                        return;
                    }
                    const channel = new MessageChannel();
                    // Viele gemerkte Seiten ueber ein langsames Netz brauchen eine Weile
                    const timer = window.setTimeout(() => resolve({ ok: false, error: "timeout" }), 180000);
                    channel.port1.onmessage = (event) => {
                        window.clearTimeout(timer);
                        resolve(event.data || { ok: false });
                    };
                    worker.postMessage(message, [channel.port2]);
                }),
            () => ({ ok: false }),
        );
    }

    /** Dateien, die diese Seite schon geladen hat - damit sie ohne Netz genauso aussieht. */
    function loaded() {
        if (!window.performance || !performance.getEntriesByType) return [];
        return performance
            .getEntriesByType("resource")
            .map((entry) => entry.name)
            .filter((name) => /^https?:/.test(name));
    }

    /** Offline speichern einschalten: Service Worker starten, diese Seite, Start- und Ersatzseite ablegen. */
    function enable() {
        if (!supported) return Promise.resolve({ ok: false, error: "unsupported" });
        const before = storage.get(KEY);
        storage.set(KEY, "1");
        state.offline = true;
        emit();
        return register()
            .then(
                () => {
                    // Bitte, den Speicher nicht bei Platzmangel zu raeumen (Chrome und Safari entscheiden selbst, Firefox fragt)
                    if (navigator.storage && navigator.storage.persist) navigator.storage.persist().catch(() => false);
                    return send({ type: "store", base: base(), pages: [same(window.location.href)].filter(Boolean), assets: loaded() });
                },
                (error) => {
                    // Nichts laeuft: wieder aus, wie vorher
                    storage.set(KEY, before);
                    state.offline = false;
                    return { ok: false, error: reason(error) };
                },
            )
            .then((result) => {
                emit();
                return result;
            });
    }

    /** Ausschalten: Speicher loeschen, Service Worker abmelden. Bleibt aus, auch in der installierten App. */
    function disable() {
        storage.set(KEY, "0");
        state.offline = false;
        emit();
        if (!supported) return Promise.resolve({ ok: true });
        return send({ type: "clear" })
            .then(() => navigator.serviceWorker.getRegistrations())
            .then((found) => Promise.all(found.filter((item) => same(item.scope) === same(config.scope)).map((item) => item.unregister())))
            .then(
                () => ({ ok: true }),
                () => ({ ok: false }),
            );
    }

    /** Den Dialog des Browsers zur Installation zeigen. Wer installiert, speichert auch offline. */
    function install() {
        if (!prompt) return Promise.resolve(false);
        const event = prompt;
        prompt = null;
        state.installable = false;
        event.prompt();
        return event.userChoice.then(
            (choice) => {
                const accepted = !!choice && choice.outcome === "accepted";
                if (accepted && storage.get(KEY) !== "0") enable();
                emit();
                return accepted;
            },
            () => {
                emit();
                return false;
            },
        );
    }

    /**
     * Die gemerkten Seiten (vollstaendige Liste): neue holt der Service Worker, nicht mehr gemerkte
     * werden zu besuchten und fallen irgendwann heraus. Nur, solange offline gespeichert wird.
     */
    function pin(urls) {
        if (!state.offline) return Promise.resolve({ ok: false });
        const list = Array.from(new Set((Array.isArray(urls) ? urls : []).map(same).filter(Boolean)));
        return send({ type: "store", base: base(), pin: list });
    }

    /** Gespeicherte Seiten ({ url, title, stored, pinned }), Anzahl der Dateien und belegter Speicher in Bytes. */
    function status() {
        const usage = navigator.storage && navigator.storage.estimate ? navigator.storage.estimate().then((estimate) => estimate.usage || 0, () => 0) : Promise.resolve(0);
        return Promise.all([send({ type: "status" }), usage]).then(([result, bytes]) => ({
            pages: result.ok && Array.isArray(result.pages) ? result.pages : [],
            assets: result.ok ? result.assets || 0 : 0,
            bytes: result.ok ? bytes : 0,
        }));
    }

    window.djsApp = {
        get state() {
            return Object.assign({}, state);
        },
        install,
        enable,
        disable,
        pin,
        status,
    };

    if (supported) {
        window.addEventListener("beforeinstallprompt", (event) => {
            // Kein Hinweis des Browsers von sich aus: Installiert wird ueber den Knopf der Seite
            event.preventDefault();
            prompt = event;
            state.installable = true;
            emit();
        });
        window.addEventListener("appinstalled", () => {
            prompt = null;
            state.installable = false;
            if (storage.get(KEY) !== "0" && !state.offline) enable();
            else emit();
        });

        // Eingeschaltet - oder als installierte App geoeffnet, ohne dass jemand es ausgeschaltet hat
        const flag = storage.get(KEY);
        if (flag === "1" || (flag !== "0" && standalone)) {
            state.offline = true;
            // Start- und Ersatzseite frisch halten (der Service Worker holt sie hoechstens einmal am Tag)
            register().then(
                () => send({ type: "store", base: base() }),
                () => {
                    // Startet nicht (verboten, ohne Netz): als aus zeigen. Der Wunsch bleibt - erlaubt
                    // die Website ihn spaeter, laeuft er beim naechsten Aufruf.
                    state.offline = false;
                    emit();
                },
            );
        }
    }
    window.addEventListener("online", () => {
        state.online = true;
        emit();
    });
    window.addEventListener("offline", () => {
        state.online = false;
        emit();
    });

    emit();
})();
