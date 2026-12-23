/*
 * Created on   : Wed Dec 23 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : color-fields.js
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */

// Farbfelder der Metaboxen (class "djs-color-field", functions/meta-box/post-meta.php): der Farbwaehler von
// WordPress wie im Customizer des Themes. "Leeren" laesst das Feld leer, dann gilt keine Farbe.
jQuery(function ($) {
    "use strict";
    $(".djs-color-field").wpColorPicker();
});
