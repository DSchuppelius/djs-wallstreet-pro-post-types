<?php
/*
 * Created on   : Sat Dec 12 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : customizer-defaults.test.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 *
 * Tests fuer die Vorgaben der Customizer-Einstellungen, ohne WordPress:
 *   php tests/customizer-defaults.test.php
 * Der Customizer soll zeigen, was die Website zeigt, solange nichts gespeichert ist. Bisher brachte
 * jede Einstellung eine eigene Vorgabe mit; vier widersprachen dem Setup (Knopftext des Callouts,
 * Partnertext, Link "Alle Projekte", Symbol des zweiten Merkmals).
 *   - Jede Option in wallstreet_pro_options kommt ueber option_setting() und hat genau den Wert des
 *     Setups als Vorgabe: des Plugins, fuer call_out_* des Themes.
 *   - Den Call-out (Schluessel des Themes) bietet das Plugin nur fuer Themes vor 3.48.3 an: nicht,
 *     wenn das Theme ihn selbst anbietet (Theme-Support djs-wallstreet-pro-callout), nicht ohne Theme.
 *   - Schalter haben true/false als Vorgabe, Auswahlen eine ihrer Optionen.
 *   - Nur die Hilfen des Customizers haben keinen Setup-Schluessel.
 * Rueckgabewert 1, wenn eine Pruefung fehlschlaegt.
 */
PHP_SAPI === "cli" || exit;

$plugin = dirname(__DIR__);
define("ABSPATH", __DIR__ . "/");
define("DJS_POSTTYPE_PLUGIN", "djs-wallstreet-pro-post-types");
define("DJS_POSTTYPE_PLUGIN_DIR", $plugin . "/");
define("DJS_POSTTYPE_PLUGIN_FUNCTIONS_PATH", $plugin . "/functions/");
define("DJS_POSTTYPE_PLUGIN_ASSETS_PATH_URI", "https://example.org/wp-content/plugins/djs-wallstreet-pro-post-types/assets/");

// --- WordPress-Ersatz -------------------------------------------------------------------------
$hooks = [];
function add_action(string $hook, $callback, int $priority = 10, int $args = 1): bool {
    $GLOBALS["hooks"][$hook][$priority][] = $callback;
    return true;
}
function add_filter(string $hook, $callback, int $priority = 10, int $args = 1): bool {
    return add_action($hook, $callback, $priority, $args);
}
function __($text, $domain = "") { return $text; }
function esc_html__($text, $domain = "") { return $text; }
function esc_attr__($text, $domain = "") { return $text; }
function _x($text, $context, $domain = "") { return $text; }
function esc_html($text) { return $text; }
function esc_attr($text) { return $text; }
function esc_url($url) { return $url; }
function _doing_it_wrong($function, $message, $version) {}
// Plugin_Customizer vergleicht das aktive Theme mit DJS-Wallstreet-Pro
function wp_get_theme($stylesheet = null) { return (object) ["Name" => $stylesheet === null ? "DJS-Wallstreet-Pro" : $stylesheet]; }
$theme_supports = [];
function current_theme_supports(string $feature): bool { return in_array($feature, $GLOBALS["theme_supports"], true); }

// Setup-Basis aus dem Core-Plugin, verkleinert: Vorgaben samt Uebersetzung ueber __isset/__get
abstract class DJS_Setup {
    protected $data = [];
    abstract protected function get_initial_setup();
    abstract protected function get_translated_setup();
    protected function load_current_setup() {
        $initial = $this->get_initial_setup();
        $this->data = array_merge($initial, array_intersect_key($this->get_translated_setup(), $initial));
    }
    public function __isset($key) { return isset($this->data[$key]); }
    public function __get($key) { return $this->data[$key] ?? null; }
    public function get($key) { return $this->__get($key); }
}

// Setup des Themes: fuehrt die Schluessel des Callouts. Abschaltbar, als waere das Theme nicht aktiv.
class DJS_Wallstreet_Pro_Theme_Setup {
    public static bool $aktiv = true;
    private array $data = [
        "call_out_area_enabled" => true,
        "call_out_title" => "Titel aus dem Theme",
        "call_out_text" => "Text aus dem Theme",
        "call_out_button_text" => "Knopf aus dem Theme",
        "call_out_button_link" => "#",
        "call_out_button_link_target" => true,
        "slideroundcorner" => "100",
    ];
    public static function instance(): self {
        static $instance = null;
        return $instance ??= new self();
    }
    public function __isset($key) { return self::$aktiv && isset($this->data[$key]); }
    public function __get($key) { return self::$aktiv ? ($this->data[$key] ?? null) : null; }
}

class WP_Customize_Control {
    public $id;
    public $args;
    public function __construct($manager, $id, $args = []) {
        $this->id = $id;
        $this->args = $args;
    }
}
class WP_Customize_Image_Control extends WP_Customize_Control {}
class WP_Customize_Color_Control extends WP_Customize_Control {}

// Nimmt auf, was angemeldet wird
class Customizer_Recorder {
    public $settings = [];
    public $controls = [];
    public function add_setting($id, $args = []) {
        $this->settings[$id] = $args;
    }
    public function add_control($id, $args = []) {
        if ($id instanceof WP_Customize_Control) {
            $this->controls[$id->id] = $id->args;
        } else {
            $this->controls[$id] = $args;
        }
    }
    public function __call($name, $args) { return null; } // add_section, add_panel ...
}

$failed = 0;
$passed = 0;
function check(string $name, bool $ok, string $detail = ""): void {
    global $failed, $passed;
    if ($ok) {
        $passed++;
        return;
    }
    $failed++;
    echo "FEHLER: $name" . ($detail !== "" ? "\n  $detail" : "") . "\n";
}

// --- Plugin laden wie functions.php und post-type.php -----------------------------------------
// Namen der Beitragstypen (die Steuerelemente der Bereiche verlinken dorthin)
preg_match_all('~define\("(\w+_POST_TYPE)", "(\w+)"\)~', file_get_contents($plugin . "/functions/post-type/custom-post-types.php"), $typen, PREG_SET_ORDER);
foreach ($typen as [, $name, $wert]) {
    define($name, $wert);
}
require $plugin . "/functions/plugin/plugin_setup.php";
$functions = file_get_contents($plugin . "/functions.php");
preg_match_all('~"(customizer/[a-z0-9_/-]+\.php)"~', $functions, $dateien);
check("functions.php nennt die Customizer-Dateien", count($dateien[1]) > 10, implode(", ", $dateien[1]));
foreach ($dateien[1] as $datei) {
    require_once DJS_POSTTYPE_PLUGIN_FUNCTIONS_PATH . $datei;
}
preg_match_all('~new (Plugin_\w+_Customizer)\(\)~', file_get_contents($plugin . "/post-type.php"), $klassen);
check("post-type.php meldet die Customizer an", count($klassen[1]) > 8, implode(", ", $klassen[1]));
foreach ($klassen[1] as $klasse) {
    check("$klasse: Basis Plugin_PostTypes_Customizer", is_subclass_of($klasse, "Plugin_PostTypes_Customizer"));
    (new $klasse())->register();
}

function anmelden(): Customizer_Recorder {
    $wp_customize = new Customizer_Recorder();
    $register = $GLOBALS["hooks"]["customize_register"] ?? [];
    ksort($register);
    foreach ($register as $callbacks) {
        foreach ($callbacks as $callback) {
            $callback($wp_customize);
        }
    }
    return $wp_customize;
}

// Hilfen des Customizers ohne Wert auf der Website: Zieh-Liste des Layout-Managers, ihr Gegenstueck,
// der Hinweis zu den Slugs (ein Theme-Mod, keine Option)
$hilfen = ["layout_manager", "layout_textbox_disable", "wallstreet_slug_setting"];

$setup = PostTypes_Plugin_Setup::instance();
$theme = DJS_Wallstreet_Pro_Theme_Setup::instance();
$wp_customize = anmelden();
$optionen = 0;
$vom_theme = [];
foreach ($wp_customize->settings as $id => $args) {
    if (!preg_match('/^wallstreet_pro_options\[(.+)\]$/', $id, $m)) {
        continue;
    }
    $key = $m[1];
    $optionen++;
    $control = $wp_customize->controls[$id] ?? [];
    if (in_array($key, $hilfen, true)) {
        check("$key: Hilfe ohne Setup-Schluessel", !isset($setup->$key) && !isset($theme->$key));
        continue;
    }
    check("$key: Option", ($args["type"] ?? "") === "option");
    if (isset($setup->$key)) {
        $wert = $setup->$key;
    } else {
        check("$key: Schluessel im Setup des Plugins oder des Themes", isset($theme->$key));
        $wert = $theme->$key;
        $vom_theme[] = $key;
    }
    check("$key: Vorgabe aus dem Setup", array_key_exists("default", $args) && $args["default"] === $wert, var_export($args["default"] ?? null, true) . " statt " . var_export($wert, true));
    $typ = $control["type"] ?? "";
    if ($typ === "checkbox") {
        check("$key: Schalter mit true/false", is_bool($wert), var_export($wert, true));
    }
    if (in_array($typ, ["select", "radio"], true)) {
        check("$key: Vorgabe ist eine der Optionen", in_array((string) $wert, array_map("strval", array_keys($control["choices"] ?? [])), true), var_export($wert, true));
    }
}
check("alle Optionen erfasst", $optionen > 80, "$optionen");
sort($vom_theme);
check("nur das Callout aus dem Theme-Setup", $vom_theme === ["call_out_area_enabled", "call_out_button_link", "call_out_button_link_target", "call_out_button_text", "call_out_text", "call_out_title"], implode(", ", $vom_theme));
check("Titel der Kunden aus dem Setup", ($wp_customize->settings["wallstreet_pro_options[home_client_title]"]["default"] ?? null) === $setup->home_client_title);
check("Text der Partner aus dem Setup", ($wp_customize->settings["wallstreet_pro_options[home_partner_description]"]["default"] ?? null) === $setup->home_partner_description);
check("Knopf des Callouts aus dem Theme", ($wp_customize->settings["wallstreet_pro_options[call_out_button_text]"]["default"] ?? null) === "Knopf aus dem Theme");
check("Link 'Alle Projekte' ohne Vorgabe-Link", ($wp_customize->settings["wallstreet_pro_options[portfolio_more_link]"]["default"] ?? null) === "");

// Symbole der Merkmale: Namen, die Font Awesome ohne die nachgeladenen v4-Shims kennt
foreach (["first", "second", "third"] as $n) {
    $icon = (string) $setup->{"theme_{$n}_feature_icon"};
    check("theme_{$n}_feature_icon: ohne v4-Endung -o", !preg_match('/-o$/', $icon), $icon);
}

// Call-out: oben ein Theme vor 3.48.3. Bietet das Theme ihn selbst an, oder fehlt es (anderes Theme
// aktiv), meldet das Plugin ihn nicht an; der Rest bleibt
$callout = static fn(Customizer_Recorder $r): array => array_values(array_filter(array_keys($r->settings), static fn(string $id): bool => str_contains($id, "[call_out_")));
check("altes Theme: Call-out vom Plugin", count($callout($wp_customize)) === 6);
$theme_supports = ["djs-wallstreet-pro-callout"];
$neu = anmelden();
check("Theme bietet den Call-out an: Plugin nicht", $callout($neu) === [], implode(", ", $callout($neu)));
check("Theme bietet den Call-out an: Rest bleibt", count($neu->settings) === count($wp_customize->settings) - 6);
$theme_supports = [];
DJS_Wallstreet_Pro_Theme_Setup::$aktiv = false;
$ohne = anmelden();
check("ohne Theme: kein Call-out", $callout($ohne) === [], implode(", ", $callout($ohne)));
check("ohne Theme: Plugin-Vorgaben bleiben", ($ohne->settings["wallstreet_pro_options[home_team_title]"]["default"] ?? null) === $setup->home_team_title);
DJS_Wallstreet_Pro_Theme_Setup::$aktiv = true;

// Im Quelltext: Optionen nur ueber option_setting() - eine Vorgabe direkt bei add_setting() waere
// wieder eine zweite Quelle neben dem Setup
foreach (glob($plugin . "/functions/customizer/{,childs/}*.php", GLOB_BRACE) as $datei) {
    preg_match_all('~add_setting\(\$this->theme_options_name \. "\[(\w+)\]"~', file_get_contents($datei), $direkt);
    $direkt = array_diff($direkt[1], $hilfen);
    check(basename($datei) . ": Optionen nur ueber option_setting()", $direkt === [], implode(", ", $direkt));
}

echo "$passed Pruefungen bestanden, $failed fehlgeschlagen\n";
exit($failed ? 1 : 0);
