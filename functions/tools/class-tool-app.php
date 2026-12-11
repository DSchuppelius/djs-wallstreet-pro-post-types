<?php
/*
 * Created on   : Fri Dec 11 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : class-tool-app.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 *
 * Web-App der Website: der Teil ohne WordPress - Manifest aus den Angaben der Seite bauen, den
 * Service Worker mit seinen Einstellungen zusammensetzen. Die Anbindung an WordPress steht in
 * app.php, die Anleitung in docs/APP.md. Tests: php tests/tool-app.test.php
 */
defined('ABSPATH') or die('Hm, Are you ok?');

final class DJS_Tool_App {
    /** Parameter der drei Adressen: ?djs_app=manifest|sw|offline */
    const QUERY = "djs_app";
    /** Antwort-Header fuer Seiten, die der Service Worker nicht speichern darf (Wert "no") */
    const HEADER = "X-DJS-App-Cache";
    /** Laenge, die ein Startbildschirm unter dem Symbol sicher zeigt */
    const SHORT_NAME = 12;

    /**
     * Manifest aus den Angaben der Seite. $site:
     *   root        Wurzel der Website (absolut, mit Schraegstrich): Wirkungsbereich von App und Service Worker
     *   base        Startadresse der Sprache (absolut, mit Schraegstrich) - daraus die Kennung der App
     *   start       erste Seite der App (absolut), z. B. die Toolbox
     *   name, short_name, description, lang, dir
     *   theme_color, background_color   "#rrggbb" oder leer
     *   icons       [[src, sizes, type, purpose], ...]
     *   shortcuts   [[name, url], ...]
     * Adressen ausserhalb von root fallen heraus (Browser verwerfen sonst das ganze Manifest oder den
     * Eintrag); start faellt auf root zurueck.
     */
    public static function manifest(array $site): array {
        $root = self::directory((string) ($site["root"] ?? ""));
        $base = self::directory((string) ($site["base"] ?? "")) ?: $root;
        $start = (string) ($site["start"] ?? "");
        if (!self::within($start, $root)) {
            $start = $root;
        }
        $name = self::text((string) ($site["name"] ?? ""));
        $short = self::text((string) ($site["short_name"] ?? ""));

        $manifest = [
            // Die Kennung bleibt, auch wenn sich die Adresse der Toolbox aendert: sonst saehe der Browser eine neue App
            "id" => self::path($base),
            "name" => $name,
            "short_name" => self::short_name($short !== "" ? $short : $name),
            "description" => self::text((string) ($site["description"] ?? "")),
            "lang" => (string) ($site["lang"] ?? ""),
            "dir" => ($site["dir"] ?? "") === "rtl" ? "rtl" : "ltr",
            "start_url" => self::path($start),
            "scope" => self::path($root),
            "display" => "standalone",
            "theme_color" => self::color((string) ($site["theme_color"] ?? "")),
            "background_color" => self::color((string) ($site["background_color"] ?? "")),
            "categories" => ["utilities", "productivity"],
            "icons" => [],
            "shortcuts" => [],
        ];

        foreach ((array) ($site["icons"] ?? []) as $icon) {
            $src = (string) ($icon[0] ?? "");
            if ($src === "" || !preg_match('~^https?://~i', $src)) {
                continue;
            }
            $entry = ["src" => $src, "sizes" => (string) ($icon[1] ?? "") ?: "any", "type" => (string) ($icon[2] ?? "") ?: self::image_type($src)];
            if (!empty($icon[3]) && $icon[3] !== "any") {
                $entry["purpose"] = (string) $icon[3];
            }
            $manifest["icons"][] = $entry;
        }

        $seen = [$manifest["start_url"] => true];
        foreach ((array) ($site["shortcuts"] ?? []) as $shortcut) {
            $label = self::text((string) ($shortcut[0] ?? ""));
            $url = (string) ($shortcut[1] ?? "");
            if ($label === "" || !self::within($url, $root) || isset($seen[self::path($url)])) {
                continue;
            }
            $seen[self::path($url)] = true;
            $manifest["shortcuts"][] = ["name" => $label, "url" => self::path($url)];
        }

        // Leere Angaben weglassen: Ein leerer Name oder eine leere Farbe ist im Manifest ein Fehler
        return array_filter($manifest, static fn($value) => $value !== "" && $value !== []);
    }

    /**
     * Service Worker: die Einstellungen als erste Anweisung, dann das Skript (assets/js/djs-app-sw.js).
     * JSON_HEX_TAG und die Zeilentrenner U+2028/2029 maskiert: Texte aus den Einstellungen koennen
     * das Skript nicht beenden oder zerbrechen.
     */
    public static function service_worker(array $config, string $source): string {
        $json = json_encode($config, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        return "self.DJS_APP = " . ($json === false ? "{}" : $json) . ";\n" . $source;
    }

    /** Name fuer den Startbildschirm: hoechstens SHORT_NAME Zeichen, an einer Wortgrenze gekuerzt. */
    public static function short_name(string $name, int $max = self::SHORT_NAME): string {
        $name = self::text($name);
        if (mb_strlen($name) <= $max) {
            return $name;
        }
        // Zuerst den Teil vor einem Trenner ("Toolbox – Daniel Schuppelius" -> "Toolbox")
        $parts = preg_split('~\s+[–—|·:-]\s+~u', $name);
        if ($parts && mb_strlen($parts[0]) <= $max && $parts[0] !== "") {
            return $parts[0];
        }
        $cut = mb_substr($name, 0, $max + 1);
        $space = mb_strrpos($cut, " ");
        return (string) preg_replace('~[\s–—-]+$~u', "", $space !== false && $space >= 4 ? mb_substr($cut, 0, $space) : mb_substr($name, 0, $max));
    }

    /** Pfad mit Abfrage einer absoluten Adresse ("/toolbox/?x=1"). */
    public static function path(string $url): string {
        $parts = parse_url($url);
        if (!is_array($parts)) {
            return "/";
        }
        return ($parts["path"] ?? "/") . (isset($parts["query"]) && $parts["query"] !== "" ? "?" . $parts["query"] : "");
    }

    /** Adresse als Verzeichnis: ohne Abfrage und Anker, mit Schraegstrich am Ende. */
    public static function directory(string $url): string {
        $url = (string) preg_replace('~[?#].*$~s', "", trim($url));
        return $url === "" ? "" : rtrim($url, "/") . "/";
    }

    /** Liegt $url auf derselben Herkunft wie $root und in dessen Pfad? */
    public static function within(string $url, string $root): bool {
        if ($url === "" || $root === "") {
            return false;
        }
        $a = parse_url($url);
        $b = parse_url($root);
        if (!is_array($a) || !is_array($b) || empty($a["host"]) || empty($b["host"])) {
            return false;
        }
        $origin = static fn(array $p): string => strtolower(($p["scheme"] ?? "") . "://" . $p["host"] . (isset($p["port"]) ? ":" . $p["port"] : ""));
        if ($origin($a) !== $origin($b)) {
            return false;
        }
        $path = ($a["path"] ?? "/") === "" ? "/" : ($a["path"] ?? "/");
        $scope = rtrim($b["path"] ?? "", "/") . "/";
        return str_starts_with(rtrim($path, "/") . "/", $scope);
    }

    /** "#rrggbb" oder "#rgb", sonst leer. */
    public static function color(string $color): string {
        $color = trim($color);
        if ($color !== "" && $color[0] !== "#") {
            $color = "#" . $color;
        }
        return preg_match('~^#(?:[0-9a-f]{3}|[0-9a-f]{6})$~i', $color) ? strtolower($color) : "";
    }

    /** Bildtyp nach der Endung der Adresse. */
    public static function image_type(string $src): string {
        $ext = strtolower((string) pathinfo((string) parse_url($src, PHP_URL_PATH), PATHINFO_EXTENSION));
        return ["png" => "image/png", "jpg" => "image/jpeg", "jpeg" => "image/jpeg", "webp" => "image/webp", "svg" => "image/svg+xml", "ico" => "image/x-icon", "gif" => "image/gif"][$ext] ?? "image/png";
    }

    /** Einzeiliger Text ohne Tags und HTML-Zeichen. */
    private static function text(string $text): string {
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, "UTF-8");
        return trim((string) preg_replace('~\s+~u', " ", $text));
    }
}
