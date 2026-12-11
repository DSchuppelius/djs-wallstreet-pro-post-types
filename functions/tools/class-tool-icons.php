<?php
/*
 * Created on   : Fri Dec 11 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : class-tool-icons.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */
defined('ABSPATH') or die('Hm, Are you ok?');

// Symbolnamen der Tools und Bereiche. Gezeigt werden sie mit der Schrift Material Icons des Themes:
// Ein Name ist dort eine Ligatur, und ein Name, den die Schrift nicht kennt, bleibt ein leeres Kaestchen.
// Das passiert mit Namen aus Material Symbols (neuer, mit Namen wie "pulmonology") und aus Font Awesome
// ("fa-lightbulb"). Hier wird jeder Name auf einen der Schrift gebracht - oder auf "", dann gilt das
// Standard-Symbol der Art.
//
// Wissen als Daten, beide Dateien liegen daneben:
//   material-icons.json  alle Namen der Schrift; erzeugt aus ihr mit bin/material-icons.js
//   icon-aliases.json    fremder Name => Name der Schrift (jedes Ziel steht in der Schrift)
// Dieselbe Aufloesung laeuft im Editor (assets/js/admin/tool-admin.js, djsToolIcons); beide pruefen die
// Faelle in tests/icon-cases.json. Ohne WordPress-Aufrufe (tests/tool-icons.test.php).

final class DJS_Tool_Icons {
    // Vorsilben aus Font Awesome: "fa-solid fa-house", "fas fa-house", "fa-house" ...
    const FA_PREFIX = '~^(?:fa[srlbdt]?_(?:(?:solid|regular|light|thin|duotone|brands|sharp)_)*)+~';
    // dieselben ohne Trennzeichen, wie sie die alte Bereinigung gespeichert hat ("falightbulb")
    const FA_SQUASHED = ["fa", "fas", "far", "fal", "fab", "fad", "fat"];
    // Stil-Endungen aus Material Symbols und anderen Sammlungen: "home_outlined", "star_rounded"
    const STYLE_SUFFIX = '~_(?:outlined|outline|rounded|round|sharp|filled|two_tone|twotone)$~';

    private static ?array $names = null;
    private static ?array $aliases = null;
    private static ?array $squashed = null;
    private static array $resolved = [];

    /** Alle Namen der Schrift, sortiert. */
    public static function names(): array {
        return array_keys(self::name_set());
    }

    /** Die Ersatztabelle: [fremder Name => Name der Schrift]. */
    public static function aliases(): array {
        if (self::$aliases === null) {
            $data = self::read("icon-aliases.json");
            self::$aliases = [];
            foreach ($data as $from => $to) {
                if (is_string($to)) {
                    self::$aliases[(string) $from] = $to;
                }
            }
        }
        return self::$aliases;
    }

    /**
     * Schreibweise vereinheitlichen: klein, Leer- und Bindestriche als _, nur a-z 0-9 _.
     * Die Zeichen stehen ausgeschrieben da: \s und \v meinen in PCRE und JavaScript nicht dasselbe.
     */
    public static function clean(string $name): string {
        $name = strtolower($name);
        $name = preg_replace('~[\x09-\x0d\x20-]+~', "_", $name);
        $name = preg_replace('~[^a-z0-9_]~', "", $name);
        return trim(preg_replace('~_+~', "_", $name), "_");
    }

    /** Kennt die Schrift diesen Namen genau so? */
    public static function known(string $name): bool {
        return isset(self::name_set()[$name]);
    }

    /**
     * Ein Name der Schrift fuer die Eingabe, oder "" (kein Name / nichts Passendes).
     * Reihenfolge: genau so in der Schrift -> Ersatztabelle -> ohne Font-Awesome-Vorsilbe ->
     * ohne Stil-Endung -> ohne Unterstriche verglichen (alte Speicherung "satellitedish").
     */
    public static function resolve(string $name): string {
        if (isset(self::$resolved[$name])) {
            return self::$resolved[$name];
        }
        $clean = self::clean($name);
        $found = "";
        if ($clean !== "") {
            $found = self::find($clean);
        }
        return self::$resolved[$name] = $found;
    }

    private static function find(string $clean): string {
        $candidates = [$clean];
        $bare = preg_replace(self::FA_PREFIX, "", $clean);
        if ($bare !== $clean && $bare !== "") {
            $candidates[] = $bare;
        }
        foreach ($candidates as $candidate) {
            $plain = preg_replace(self::STYLE_SUFFIX, "", $candidate);
            if ($plain !== $candidate && $plain !== "") {
                $candidates[] = $plain;
            }
        }
        foreach ($candidates as $candidate) {
            $hit = self::direct($candidate);
            if ($hit !== "") {
                return $hit;
            }
        }
        $squashed = self::squashed();
        foreach ($candidates as $candidate) {
            $key = str_replace("_", "", $candidate);
            if (isset($squashed[$key])) {
                return $squashed[$key];
            }
        }
        $key = str_replace("_", "", $clean);
        foreach (self::FA_SQUASHED as $prefix) {
            $rest = substr($key, strlen($prefix));
            if (str_starts_with($key, $prefix) && $rest !== "" && isset($squashed[$rest])) {
                return $squashed[$rest];
            }
        }
        return "";
    }

    private static function direct(string $name): string {
        if (self::known($name)) {
            return $name;
        }
        return self::aliases()[$name] ?? "";
    }

    // [Name ohne Unterstriche => Name der Schrift], aus der Schrift und der Ersatztabelle. Namen der
    // Schrift gehen vor; doppelte Schreibweisen der Schrift ("add_chart"/"addchart") sind dasselbe Symbol.
    private static function squashed(): array {
        if (self::$squashed === null) {
            self::$squashed = [];
            foreach (self::names() as $name) {
                self::$squashed[str_replace("_", "", $name)] ??= $name;
            }
            foreach (self::aliases() as $from => $to) {
                self::$squashed[str_replace("_", "", $from)] ??= $to;
            }
        }
        return self::$squashed;
    }

    private static function name_set(): array {
        if (self::$names === null) {
            $list = self::read("material-icons.json");
            self::$names = [];
            foreach ($list as $name) {
                if (is_string($name)) {
                    self::$names[$name] = true;
                }
            }
            ksort(self::$names, SORT_STRING);
        }
        return self::$names;
    }

    private static function read(string $file): array {
        $json = @file_get_contents(__DIR__ . "/" . $file);
        $data = is_string($json) ? json_decode($json, true) : null;
        return is_array($data) ? $data : [];
    }
}
