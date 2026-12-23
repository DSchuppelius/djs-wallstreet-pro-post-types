/*
 * Created on   : Wed Dec 23 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : color-fields.js
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */

// Farbfelder der Metaboxen und Einstellungsseiten (class "djs-color-field", functions/plugin/settings-fields.php):
// der Farbwaehler von WordPress wie im Customizer des Themes. "Leeren" laesst das Feld leer, dann gilt keine Farbe.
// Jede Aenderung meldet das Feld als "input" und "change", wie ein gewoehnliches Eingabefeld (fuer Vorschauen).
jQuery(function ($) {
    "use strict";
    $(".djs-color-field").each(function () {
        const input = this;
        // Der Farbwaehler ruft bei leerem Feld auf jedes "change" hin "clear" auf - ohne Sperre meldete sich das
        // Feld darauf endlos selbst
        let notifying = false;
        const notify = () => {
            if (notifying) {
                return;
            }
            notifying = true;
            try {
                input.dispatchEvent(new Event("input", { bubbles: true }));
                input.dispatchEvent(new Event("change", { bubbles: true }));
            } finally {
                notifying = false;
            }
        };
        $(input).wpColorPicker({
            // Waehrend des Ziehens meldet Iris den neuen Wert, bevor er im Feld steht
            change: (event, ui) => {
                input.value = ui.color.toString();
                notify();
            },
            clear: () => {
                input.value = "";
                notify();
            },
        });
    });
});
