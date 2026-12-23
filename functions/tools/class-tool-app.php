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
    /** Parameter der Adressen: ?djs_app=manifest|sw|offline|icon|launch */
    const QUERY = "djs_app";
    /** Antwort-Header fuer Seiten, die der Service Worker nicht speichern darf (Wert "no") */
    const HEADER = "X-DJS-App-Cache";
    /** Laenge, die ein Startbildschirm unter dem Symbol sicher zeigt */
    const SHORT_NAME = 12;
    /**
     * Symbole, die die Einstellungsseite aus dem gewaehlten Bild baut (assets/js/admin/app-icon.js):
     * Name => Kantenlaenge. "any" ohne Hintergrund (Computer), "maskable" mit Rand fuer die Formen von
     * Android, "apple" ohne durchsichtige Stellen (iPhone und iPad zeigen sie schwarz).
     */
    const ICONS = ["any-192" => 192, "any-512" => 512, "maskable-512" => 512, "apple-180" => 180];
    /** Groesste angenommene Datei je Symbol (Bytes) */
    const ICON_BYTES = 1048576;
    /**
     * Ladebildschirm auf iPhone und iPad (apple-touch-startup-image): Safari zeigt ein Startbild nur, wenn es genau
     * so gross ist wie der Bildschirm - je Geraetegroesse und Ausrichtung eines. Die Groessen stehen in dieser Datei
     * (CSS-Pixel im Hochformat, Pixeldichte, ob das Geraet auch quer startet, welche Geraete es sind). Die Bilder
     * setzt der Server bei Abruf aus Hintergrund und Logo zusammen (launch_png); gespeichert wird nur das Logo.
     */
    const LAUNCH_FILE = "app-launch-screens.json";
    /** Laengste Seite des Logos, das die Einstellungsseite hochlaedt (Pixel) */
    const LAUNCH_EDGE = 1024;
    /** Groesste angenommene Datei des Logos (Bytes) - unter den 2 MB, die PHP ohne eigene Einstellung annimmt */
    const LAUNCH_BYTES = 1572864;
    /** Anteil des Logos an der kuerzeren Seite des Bildschirms, ohne Wahl: etwa so gross, wie Android das Symbol zeigt */
    const LAUNCH_SHARE = 0.3;
    /** Fassung des Zusammensetzens: Aendert es sich, kommen die Startbilder unter neuer Adresse */
    const LAUNCH_METHOD = "1";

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

    /**
     * PNG eines Symbols, wie die Einstellungsseite es hochlaedt. Nur ein PNG bis ICON_BYTES mit genau der
     * erwarteten Kantenlaenge, sonst null.
     */
    public static function icon_png(string $png, int $size): ?string {
        if ($size < 1 || strlen($png) > self::ICON_BYTES || strncmp($png, "\x89PNG\r\n\x1a\n", 8) !== 0) {
            return null;
        }
        $info = @getimagesizefromstring($png);
        return is_array($info) && $info[0] === $size && $info[1] === $size && $info[2] === IMAGETYPE_PNG ? $png : null;
    }

    /** Alle Symbole aus den hochgeladenen (Name => PNG) - nur vollstaendig und gueltig, sonst null. */
    public static function icon_set(array $posted): ?array {
        $set = [];
        foreach (self::ICONS as $name => $size) {
            $png = self::icon_png(is_string($posted[$name] ?? null) ? $posted[$name] : "", $size);
            if ($png === null) {
                return null;
            }
            $set[$name] = $png;
        }
        return $set;
    }

    /**
     * Hochgeladene Symbole aus dem Upload-Feld djs_app_icon[Name], so wie PHP es in $_FILES ablegt
     * (name, tmp_name, error, size je Name): Name => Inhalt. Nur bekannte Namen, ohne Fehler, bis ICON_BYTES.
     * $read liest eine hochgeladene Datei (is_uploaded_file) oder gibt null. null, wenn das Feld fehlt -
     * ein leeres Array, wenn es kam, aber keine Datei durchging (das ist ein Fehler, kein "nichts geschickt").
     */
    public static function icon_uploads($files, callable $read): ?array {
        if (!is_array($files) || !is_array($files["tmp_name"] ?? null) || !$files["tmp_name"]) {
            return null;
        }
        $uploads = [];
        foreach ($files["tmp_name"] as $name => $tmp) {
            if (!is_string($name) || !isset(self::ICONS[$name]) || !is_string($tmp) || $tmp === "") {
                continue;
            }
            if ((int) ($files["error"][$name] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || (int) ($files["size"][$name] ?? 0) > self::ICON_BYTES) {
                continue;
            }
            $content = $read($tmp);
            if (is_string($content)) {
                $uploads[$name] = $content;
            }
        }
        return $uploads;
    }

    /** Kennung eines Satzes Symbole, Teil ihrer Adresse: Neue Symbole haben eine neue Adresse, alte bleiben im Cache. */
    public static function icon_version(array $set): string {
        return substr(md5(implode("\n", $set)), 0, 12);
    }

    /**
     * Signatur eines Satzes, wie die Einstellungsseite sie schickt (Verfahren|Bild|Adresse|Hintergrund|Groesse):
     * ohne Steuerzeichen, hoechstens 500 Zeichen, sonst unveraendert - sie muss beim naechsten Speichern wieder
     * gleichen. sanitize_text_field taugt nicht: Es entfernt %xx aus Adressen (Umlaute im Dateinamen).
     * Ausgegeben wird sie nur als JSON. Kein gueltiges UTF-8: leer, dann baut das naechste Speichern neu.
     */
    public static function icon_signature(string $signature): string {
        $clean = preg_replace('/[\x00-\x1F\x7F]+/u', "", $signature);
        return is_string($clean) ? mb_substr($clean, 0, 500, "UTF-8") : "";
    }

    /**
     * Bildschirme aus LAUNCH_FILE (oder $data): [["width", "height", "ratio", "landscape"], ...], Breite und Hoehe in
     * CSS-Pixeln im Hochformat. Eintraege ohne ganze Zahlen, quer statt hoch oder mit unmoeglicher Dichte fallen heraus.
     */
    public static function launch_screens(?array $data = null): array {
        if ($data === null) {
            $json = @file_get_contents(__DIR__ . "/" . self::LAUNCH_FILE);
            $data = is_string($json) ? json_decode($json, true) : null;
        }
        $screens = [];
        foreach (is_array($data) ? $data : [] as $entry) {
            $width = is_array($entry) ? $entry["width"] ?? null : null;
            $height = is_array($entry) ? $entry["height"] ?? null : null;
            $ratio = is_array($entry) ? $entry["ratio"] ?? null : null;
            if (!is_int($width) || !is_int($height) || !is_int($ratio) || $width < 1 || $height < $width || $ratio < 1 || $ratio > 4) {
                continue;
            }
            $screens[] = ["width" => $width, "height" => $height, "ratio" => $ratio, "landscape" => !empty($entry["landscape"])];
        }
        return $screens;
    }

    /**
     * Startbilder fuer die Bildschirme: [["size" => "1290x2796", "width", "height" (Pixel), "media"], ...]. media ist die
     * Abfrage, mit der Safari das Bild waehlt; quer gilt dieselbe mit orientation: landscape - device-width und
     * device-height bleiben dabei die des Hochformats. Jede Groesse einmal (die erste Abfrage gewinnt).
     */
    public static function launch_images(array $screens): array {
        $images = [];
        foreach ($screens as $screen) {
            $media = sprintf("screen and (device-width: %dpx) and (device-height: %dpx) and (-webkit-device-pixel-ratio: %d)", $screen["width"], $screen["height"], $screen["ratio"]);
            $width = $screen["width"] * $screen["ratio"];
            $height = $screen["height"] * $screen["ratio"];
            $variants = [[$width, $height, "portrait"]];
            if ($screen["landscape"]) {
                $variants[] = [$height, $width, "landscape"];
            }
            foreach ($variants as [$w, $h, $orientation]) {
                $size = $w . "x" . $h;
                if (!isset($images[$size])) {
                    $images[$size] = ["size" => $size, "width" => $w, "height" => $h, "media" => $media . " and (orientation: " . $orientation . ")"];
                }
            }
        }
        return array_values($images);
    }

    /** Das Startbild der Groesse $size ("1290x2796") aus $images (launch_images) - oder null, wenn es keins dafuer gibt. */
    public static function launch_image(string $size, array $images): ?array {
        foreach ($images as $image) {
            if ($image["size"] === $size) {
                return $image;
            }
        }
        return null;
    }

    /** Anteil des Logos aus der Einstellung ("30%"): 0,1 bis 0,9, sonst LAUNCH_SHARE. */
    public static function launch_share(string $setting): float {
        if (!preg_match('~^(\d{1,2})\s*%$~', trim($setting), $match)) {
            return self::LAUNCH_SHARE;
        }
        $share = (int) $match[1] / 100;
        return $share >= 0.1 && $share <= 0.9 ? $share : self::LAUNCH_SHARE;
    }

    /** Logo des Ladebildschirms, wie die Einstellungsseite es hochlaedt: PNG bis LAUNCH_BYTES, laengste Seite bis LAUNCH_EDGE, sonst null. */
    public static function launch_logo(string $png): ?string {
        if (strlen($png) > self::LAUNCH_BYTES || strncmp($png, "\x89PNG\r\n\x1a\n", 8) !== 0) {
            return null;
        }
        $info = @getimagesizefromstring($png);
        return is_array($info) && $info[2] === IMAGETYPE_PNG && $info[0] >= 1 && $info[1] >= 1 && max($info[0], $info[1]) <= self::LAUNCH_EDGE ? $png : null;
    }

    /**
     * Hochgeladenes Logo aus dem Upload-Feld djs_app_launch, so wie PHP es in $_FILES ablegt. $read liest die Datei
     * (is_uploaded_file) oder gibt null. null, wenn das Feld fehlt (nichts geschickt) - "", wenn es kam, die Datei
     * aber nicht durchging (Fehler beim Hochladen, zu gross, nicht lesbar), sonst ihr Inhalt.
     */
    public static function launch_upload($file, callable $read): ?string {
        if (!is_array($file) || !array_key_exists("tmp_name", $file)) {
            return null;
        }
        $tmp = $file["tmp_name"];
        if (!is_string($tmp) || $tmp === "" || (int) ($file["error"] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || (int) ($file["size"] ?? 0) > self::LAUNCH_BYTES) {
            return "";
        }
        $content = $read($tmp);
        return is_string($content) ? $content : "";
    }

    /**
     * Kennung der Startbilder, Teil ihrer Adresse: Aendern sich Logo ($logo: dessen Kennung, leer ohne Logo),
     * Hintergrund oder Groesse, kommen sie unter neuer Adresse - Safari holt sie beim naechsten Hinzufuegen neu.
     */
    public static function launch_version(string $logo, string $background, float $share): string {
        return substr(md5(self::LAUNCH_METHOD . "|" . $logo . "|" . self::color($background) . "|" . sprintf("%.2f", $share)), 0, 12);
    }

    /** Kann der Server Startbilder zusammensetzen? Dafuer braucht er GD mit PNG. */
    public static function launch_supported(): bool {
        return function_exists("imagecreatetruecolor") && function_exists("imagecreatefromstring") && function_exists("imagecopyresampled") && function_exists("imagepng");
    }

    /**
     * Startbild $width x $height Pixel als PNG: der Hintergrund, darauf das Logo mittig, eingepasst in ein Quadrat
     * mit dem Anteil $share an der kuerzeren Seite. Ohne Logo - oder wenn es sich nicht lesen laesst - nur der
     * Hintergrund: Auch das ist besser als der weisse Bildschirm, den iPhone und iPad sonst zeigen. null ohne GD.
     */
    public static function launch_png(int $width, int $height, string $background, string $logo, float $share): ?string {
        if (!self::launch_supported() || $width < 1 || $height < 1) {
            return null;
        }
        $canvas = imagecreatetruecolor($width, $height);
        if ($canvas === false) {
            return null;
        }
        [$red, $green, $blue] = self::rgb(self::color($background) ?: "#ffffff");
        imagefilledrectangle($canvas, 0, 0, $width - 1, $height - 1, (int) imagecolorallocate($canvas, $red, $green, $blue));
        $source = $logo !== "" ? @imagecreatefromstring($logo) : false;
        if ($source !== false) {
            $fit = (min($width, $height) * max(0.0, min(1.0, $share))) / max(imagesx($source), imagesy($source));
            $w = max(1, (int) round(imagesx($source) * $fit));
            $h = max(1, (int) round(imagesy($source) * $fit));
            imagealphablending($canvas, true);
            imagecopyresampled($canvas, $source, intdiv($width - $w, 2), intdiv($height - $h, 2), 0, 0, $w, $h, imagesx($source), imagesy($source));
        }
        ob_start();
        $written = imagepng($canvas, null, 6);
        $png = (string) ob_get_clean();
        return $written && $png !== "" ? $png : null;
    }

    /**
     * Eintraege des Manifests fuer ein Website-Icon: [[src, sizes, type, purpose], ...]. $urls: Kantenlaenge =>
     * Adresse, wie WordPress sie liefert. Ein SVG hat keine Groessen - WordPress gibt fuer jede dieselbe Datei:
     * ein Eintrag mit "any" statt Groessen, die nicht stimmen.
     */
    public static function site_icons(array $urls): array {
        $icons = [];
        foreach ($urls as $size => $src) {
            $src = (string) $src;
            if ($src === "") {
                continue;
            }
            if (self::image_type($src) === "image/svg+xml") {
                return [[$src, "any", "image/svg+xml", "any"]];
            }
            $icons[] = [$src, $size . "x" . $size, self::image_type($src), "any"];
        }
        return $icons;
    }

    /** Bildtyp nach der Endung der Adresse. */
    public static function image_type(string $src): string {
        $ext = strtolower((string) pathinfo((string) parse_url($src, PHP_URL_PATH), PATHINFO_EXTENSION));
        return ["png" => "image/png", "jpg" => "image/jpeg", "jpeg" => "image/jpeg", "webp" => "image/webp", "svg" => "image/svg+xml", "ico" => "image/x-icon", "gif" => "image/gif"][$ext] ?? "image/png";
    }

    /**
     * Direktiven der Content-Security-Policy, nach denen der Browser die Teile der App prueft - es gilt
     * die erste vorhandene (CSP Level 3).
     *   worker    Service Worker anmelden (Richtlinie der Seite)
     *   manifest  Manifest laden (Richtlinie der Seite)
     *   connect   Abrufe des Service Workers (Richtlinie, mit der sein Skript kam)
     */
    const CSP = [
        "worker" => ["worker-src", "child-src", "script-src", "default-src"],
        "manifest" => ["manifest-src", "default-src"],
        "connect" => ["connect-src", "default-src"],
    ];

    /**
     * Erlaubt die Content-Security-Policy $header (mehrere Richtlinien durch Kommas getrennt, wie
     * zusammengefasste Kopfzeilen) der Seite $self die Adresse $url fuer $kind (Schluessel von CSP)?
     * Jede Richtlinie muss sie erlauben; eine ohne passende Direktive schraenkt nichts ein.
     */
    public static function csp_allows(string $header, string $kind, string $url, string $self): bool {
        $chain = self::CSP[$kind] ?? [];
        foreach (explode(",", $header) as $policy) {
            $directives = [];
            foreach (explode(";", $policy) as $part) {
                $tokens = preg_split('~\s+~', trim($part), -1, PREG_SPLIT_NO_EMPTY) ?: [];
                $name = strtolower((string) ($tokens[0] ?? ""));
                // Doppelte Direktive: die erste gilt
                if ($name !== "" && !isset($directives[$name])) {
                    $directives[$name] = array_slice($tokens, 1);
                }
            }
            foreach ($chain as $name) {
                if (!isset($directives[$name])) {
                    continue;
                }
                $allowed = false;
                foreach ($directives[$name] as $source) {
                    if (self::csp_source((string) $source, $url, $self)) {
                        $allowed = true;
                        break;
                    }
                }
                if (!$allowed) {
                    return false;
                }
                break;
            }
        }
        return true;
    }

    /**
     * Erlaubt eine Quelle (CSP Level 3: 'self', *, Schema, Host mit Wildcard, Port und Pfad) die
     * Adresse $url auf der Seite $self? Gegenstueck zu sourceMatches in assets/js/djs-app-sw.js.
     */
    public static function csp_source(string $source, string $url, string $self): bool {
        $target = self::origin_parts($url);
        $page = self::origin_parts($self);
        if ($target === null || $page === null) {
            return false;
        }
        $token = strtolower($source);
        if ($token === "'self'") {
            return [$target["scheme"], $target["host"], $target["port"]] === [$page["scheme"], $page["host"], $page["port"]];
        }
        if ($token === "*") {
            return in_array($target["scheme"], ["http", "https", "ws", "wss"], true);
        }
        if (preg_match('~^([a-z][a-z0-9+.-]*):$~', $token, $match)) {
            return self::csp_scheme($match[1], $target["scheme"]);
        }
        // Sonst ein Host - 'none', 'unsafe-inline', Nonces und Hashes erlauben nichts
        if (!preg_match('~^(?:([a-z][a-z0-9+.-]*)://)?(\*|(?:\*\.)?[a-z0-9_-]+(?:\.[a-z0-9_-]+)*)(?::(\*|\d+))?(/[^?#]*)?$~i', $source, $match)) {
            return false;
        }
        // Ohne Schema: das der Seite
        if (!self::csp_scheme(($match[1] ?? "") !== "" ? strtolower($match[1]) : $page["scheme"], $target["scheme"])) {
            return false;
        }
        $host = strtolower($match[2]);
        // *.example.org: nur Subdomains, nicht example.org selbst
        if ($host !== "*" && !(str_starts_with($host, "*.") ? str_ends_with($target["host"], substr($host, 1)) : $target["host"] === $host)) {
            return false;
        }
        // Ohne Port nur der uebliche des Schemas
        $port = (string) ($match[3] ?? "");
        if ($port === "" ? !$target["default_port"] : $port !== "*" && $port !== $target["port"]) {
            return false;
        }
        // Pfad mit Schraegstrich am Ende: alles darunter; sonst genau diese Datei
        $path = (string) ($match[4] ?? "");
        return $path === "" || (str_ends_with($path, "/") ? str_starts_with($target["path"], $path) : $target["path"] === $path);
    }

    /** Deckt das Schema der Quelle das der Adresse ab? http auch https, ws auch wss/http/https, wss auch https. */
    private static function csp_scheme(string $source, string $actual): bool {
        $covers = ["http" => ["https"], "ws" => ["wss", "http", "https"], "wss" => ["https"]];
        return $source === $actual || in_array($actual, $covers[$source] ?? [], true);
    }

    /** Schema, Host, Port (ausgeschrieben), ob es der uebliche ist, und Pfad einer Adresse - oder null. */
    private static function origin_parts(string $url): ?array {
        $parts = parse_url($url);
        if (!is_array($parts) || empty($parts["scheme"]) || empty($parts["host"])) {
            return null;
        }
        $scheme = strtolower($parts["scheme"]);
        $default = ["http" => "80", "https" => "443", "ws" => "80", "wss" => "443"][$scheme] ?? "";
        $port = isset($parts["port"]) ? (string) $parts["port"] : $default;
        return [
            "scheme" => $scheme,
            "host" => strtolower($parts["host"]),
            "port" => $port,
            "default_port" => $port === $default,
            "path" => ($parts["path"] ?? "") === "" ? "/" : $parts["path"],
        ];
    }

    /** Rot, Gruen, Blau einer Farbe "#rrggbb" oder "#rgb" (wie color sie liefert). */
    private static function rgb(string $hex): array {
        $hex = ltrim($hex, "#");
        if (strlen($hex) === 3) {
            $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
        }
        return [(int) hexdec(substr($hex, 0, 2)), (int) hexdec(substr($hex, 2, 2)), (int) hexdec(substr($hex, 4, 2))];
    }

    /** Einzeiliger Text ohne Tags und HTML-Zeichen. */
    private static function text(string $text): string {
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, "UTF-8");
        return trim((string) preg_replace('~\s+~u', " ", $text));
    }
}
