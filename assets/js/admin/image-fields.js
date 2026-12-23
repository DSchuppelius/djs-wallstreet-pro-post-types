/*
 * Created on   : Wed Dec 23 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : image-fields.js
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */

// Bildfelder der Einstellungsseiten (class "djs-image-field", functions/plugin/settings-fields.php): Auswahl aus der
// Mediathek von WordPress. Im versteckten Feld steht die ID des Bilds, in data-url die Adresse der Datei. Jede Aenderung
// meldet das versteckte Feld als "change" (fuer Vorschauen).
jQuery(function ($) {
    "use strict";
    const text = window.djsImageFields || {};

    $(".djs-image-field").each(function () {
        const box = this;
        const input = box.querySelector("input[type=hidden]");
        const preview = box.querySelector(".djs-image-field__preview");
        const choose = box.querySelector(".djs-image-field__choose");
        const remove = box.querySelector(".djs-image-field__remove");
        let frame = null;

        const set = (id, url, thumb) => {
            input.value = id ? String(id) : "";
            input.dataset.url = url || "";
            preview.src = thumb || url || "";
            preview.hidden = !url;
            remove.hidden = !url;
            input.dispatchEvent(new Event("change", { bubbles: true }));
        };

        choose.addEventListener("click", () => {
            if (!frame) {
                frame = wp.media({
                    title: text.title || "",
                    button: { text: text.button || "" },
                    library: { type: "image" },
                    multiple: false,
                });
                frame.on("open", () => {
                    const selection = frame.state().get("selection");
                    const current = parseInt(input.value, 10);
                    selection.reset(current ? [wp.media.attachment(current)] : []);
                });
                frame.on("select", () => {
                    const image = frame.state().get("selection").first().toJSON();
                    const sizes = image.sizes || {};
                    set(image.id, image.url, (sizes.medium || sizes.full || {}).url || image.url);
                    choose.focus();
                });
            }
            frame.open();
        });

        remove.addEventListener("click", () => {
            set(0, "", "");
            choose.focus();
        });
    });
});
