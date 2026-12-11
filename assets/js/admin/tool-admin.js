/* Admin-Oberflaeche des Inhaltstyps "Tool": Icon-Auswahl mit Vorschau (am Tool und an den Bereichen),
   Menue-Schalter in der Liste, Schnellbearbeitung, Auswahlzaehler und Rueckfrage auf der Umzugsseite.
   Symbolnamen loest tool-icons.js auf wie das Speichern (djsToolIconData: Namen der Schrift, Ersatz). */
(function () {
    "use strict";
    var cfg = window.djsToolAdmin || {};
    var doc = document;

    // Platzhalter wie in sprintf: %s, %1$s, %2$s - in einem Durchgang und mit einer Funktion als Ersatz,
    // damit Zeichen wie "$&" oder "%s" in der Eingabe nicht selbst als Platzhalter gelten.
    function format(template, a, b) {
        var values = { 1: a, 2: b };
        return String(template || "").replace(/%(?:([12])\$)?s/g, function (match, n) { return n ? values[n] : a; });
    }

    /* ---- Symbolfeld (djs_tool_icon_field): Eingabe, Auswahl, Vorschau, Hinweis ---- */
    var resolver;
    function icons() {
        if (resolver === undefined) {
            var data = window.djsToolIconData;
            resolver = window.djsToolIcons && data && data.names ? window.djsToolIcons.create(data.names, data.aliases) : null;
        }
        return resolver;
    }

    // field: [data-djs-tool-iconfield]; Vorschauen [data-djs-tool-icon] stehen in scope.
    // fallback(): Symbol ohne Eintrag (Standard: data-djs-tool-icon-default am Feld).
    // Rueckgabe: refresh() - fuer Aenderungen, die das Feld nicht selbst bemerkt.
    function initIconField(field, scope, fallback) {
        var input = field.querySelector('input[type="text"]');
        if (!input) return function () {};
        var picks = Array.prototype.slice.call(field.querySelectorAll("[data-djs-tool-icon-pick]"));
        var shown = scope.querySelectorAll("[data-djs-tool-icon]");
        var note = field.querySelector("[data-djs-tool-icon-note]");
        fallback = fallback || function () { return field.getAttribute("data-djs-tool-icon-default") || "calculate"; };

        function refresh() {
            var raw = input.value.trim();
            var resolve = icons();
            // Ohne die Daten (Skript fehlt): nur bereinigen wie frueher
            var cleaned = resolve ? resolve.clean(raw) : raw.toLowerCase().replace(/[^a-z0-9_]/g, "");
            var name = resolve ? resolve.resolve(raw) : cleaned;
            var standard = fallback();
            input.placeholder = standard;
            Array.prototype.forEach.call(shown, function (el) { el.textContent = name || standard; });
            picks.forEach(function (button) {
                var on = button.getAttribute("data-djs-tool-icon-pick") === name;
                button.classList.toggle("is-active", on);
                button.setAttribute("aria-pressed", String(on));
            });
            if (note) {
                // Wie djs_tool_icon_note() in PHP
                var message = cleaned !== "" && name !== cleaned ? format(name ? cfg.iconAlias : cfg.iconUnknown, raw, name) : "";
                if (note.textContent !== message) note.textContent = message;
                note.hidden = message === "";
            }
        }

        picks.forEach(function (button) {
            button.addEventListener("click", function () {
                var name = button.getAttribute("data-djs-tool-icon-pick");
                input.value = input.value === name ? "" : name;
                refresh();
            });
        });
        input.addEventListener("input", refresh);
        var reset = field.querySelector("[data-djs-tool-icon-reset]");
        if (reset) reset.addEventListener("click", function () { input.value = ""; refresh(); input.focus(); });
        refresh();
        return refresh;
    }

    /* ---- Angaben am Tool: Icon waehlen, Vorschau aktuell halten -------- */
    function initFields() {
        var root = doc.querySelector("[data-djs-tool-fields]");
        if (!root) return;
        var title = root.querySelector("[data-djs-tool-preview-title]");
        var text = root.querySelector("[data-djs-tool-preview-text]");

        function kind() {
            var checked = root.querySelector('input[name="djs_tool_kind"]:checked');
            return checked ? checked.value : "";
        }

        var field = root.querySelector("[data-djs-tool-iconfield]");
        if (field) {
            var refresh = initIconField(field, root, function () { return (cfg.defaults || {})[kind()] || "calculate"; });
            Array.prototype.forEach.call(root.querySelectorAll('input[name="djs_tool_kind"]'), function (radio) {
                radio.addEventListener("change", refresh);
            });
        }

        // Titel und Auszug: klassischer Editor ueber die Felder, Block-Editor ueber wp.data
        function setPreview(newTitle, newText) {
            if (title && newTitle !== null) title.textContent = newTitle || cfg.untitled || "";
            if (text && newText !== null) text.textContent = newText || "";
        }
        var classicTitle = doc.getElementById("title");
        var classicExcerpt = doc.getElementById("excerpt");
        if (classicTitle) classicTitle.addEventListener("input", function () { setPreview(classicTitle.value, null); });
        if (classicExcerpt) classicExcerpt.addEventListener("input", function () { setPreview(null, classicExcerpt.value); });
        if (window.wp && wp.data && wp.data.select && wp.data.select("core/editor")) {
            var last = "";
            wp.data.subscribe(function () {
                var editor = wp.data.select("core/editor");
                if (!editor || !editor.getEditedPostAttribute) return;
                var t = editor.getEditedPostAttribute("title") || "";
                var e = editor.getEditedPostAttribute("excerpt") || "";
                if (t + "\u0000" + e === last) return;
                last = t + "\u0000" + e;
                setPreview(t, e);
            });
        }
    }

    /* ---- Bereiche: Symbol beim Anlegen und Bearbeiten ------------------ */
    function initAreaIcons() {
        var refreshers = [];
        Array.prototype.forEach.call(doc.querySelectorAll("[data-djs-tool-iconfield]"), function (field) {
            if (field.closest("[data-djs-tool-fields]")) return;
            refreshers.push(initIconField(field, field));
        });
        // "Neuen Bereich hinzufuegen" sendet per Ajax und leert danach die Textfelder (tags.js) -
        // Vorschau und Hinweis muessen nachziehen.
        if (refreshers.length && window.jQuery) {
            window.jQuery(doc).on("ajaxComplete", function () {
                refreshers.forEach(function (refresh) { refresh(); });
            });
        }
    }

    /* ---- Liste: Menue-Haekchen per Klick -------------------------------- */
    function initToggles() {
        doc.addEventListener("click", function (event) {
            var button = event.target.closest ? event.target.closest("[data-djs-tool-toggle]") : null;
            if (!button || button.getAttribute("aria-busy") === "true") return;
            var before = button.getAttribute("aria-checked") === "true";
            button.setAttribute("aria-busy", "true");
            button.setAttribute("aria-checked", String(!before));

            var body = new URLSearchParams();
            body.set("action", "djs_tool_toggle_menu");
            body.set("nonce", cfg.nonce || "");
            body.set("post", button.getAttribute("data-djs-tool-toggle"));
            fetch(cfg.ajax, { method: "POST", credentials: "same-origin", body: body })
                .then(function (response) { return response.json(); })
                .then(function (result) {
                    if (!result || !result.success) throw new Error("failed");
                    button.setAttribute("aria-checked", String(!!result.data.in_menu));
                    // Die Schnellbearbeitung liest den Stand aus der Zeile
                    var row = button.closest("tr");
                    var data = row ? row.querySelector("[data-djs-tool-menu]") : null;
                    if (data) data.setAttribute("data-djs-tool-menu", result.data.in_menu ? "1" : "0");
                })
                .catch(function () { button.setAttribute("aria-checked", String(before)); })
                .then(function () { button.removeAttribute("aria-busy"); });
        });
    }

    /* ---- Liste: Schnellbearbeitung mit den Werten der Zeile fuellen ----- */
    function initQuickEdit() {
        if (!window.inlineEditPost || !inlineEditPost.edit) return;
        var original = inlineEditPost.edit;
        inlineEditPost.edit = function (id) {
            original.apply(this, arguments);
            var postId = typeof id === "object" ? parseInt(this.getId(id), 10) : parseInt(id, 10);
            if (!postId) return;
            var row = doc.getElementById("post-" + postId);
            var edit = doc.getElementById("edit-" + postId);
            var data = row ? row.querySelector("[data-djs-tool-kind]") : null;
            if (!edit || !data) return;
            var select = edit.querySelector('select[name="djs_tool_kind"]');
            var check = edit.querySelector('input[name="djs_tool_in_menu"]');
            if (select) select.value = data.getAttribute("data-djs-tool-kind");
            if (check) check.checked = data.getAttribute("data-djs-tool-menu") === "1";
        };
    }

    /* ---- Umzug: Auswahl zaehlen, vor dem Umstellen nachfragen ----------- */
    function initMigration() {
        Array.prototype.forEach.call(doc.querySelectorAll("[data-djs-tool-batch]"), function (form) {
            var counter = form.querySelector("[data-djs-tool-selected]");
            var submit = form.querySelector('[type="submit"]');
            function boxes() { return form.querySelectorAll('tbody input[type="checkbox"]:checked'); }
            function update() {
                var n = boxes().length;
                if (counter) counter.textContent = (cfg.selected || "%d").replace("%d", n);
                if (submit) submit.disabled = n === 0;
            }
            form.addEventListener("change", update);
            // "Alle auswaehlen" setzt WordPress per Klick - danach neu zaehlen
            form.addEventListener("click", function () { window.setTimeout(update, 0); });
            form.addEventListener("submit", function (event) {
                var message = cfg[form.getAttribute("data-djs-tool-batch")] || "";
                if (message && !window.confirm(message.replace("%d", boxes().length))) event.preventDefault();
            });
            update();
        });
    }

    function init() {
        initFields();
        initAreaIcons();
        initToggles();
        initQuickEdit();
        initMigration();
    }

    if (doc.readyState === "loading") {
        doc.addEventListener("DOMContentLoaded", init);
    } else {
        init();
    }
})();
