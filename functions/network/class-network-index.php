<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : class-network-index.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */
defined('ABSPATH') or die('Hm, Are you ok?');

if (!class_exists('DJS_Network_Index')) {
    /**
     * Verzeichnis der Eintraege eines Inhaltstyps ueber alle Seiten des Netzwerks.
     *
     * Dasselbe Prinzip wie beim Katalog der Tools: Jede Seite schreibt ihre eigenen Eintraege fertig
     * aufgeloest (Titel, Adresse, Bereich ...) in eine Netzwerk-Option, gelesen werden nur diese
     * Optionen - ohne switch_to_blog(), denn get_permalink() liefert dort fuer eigene Inhaltstypen
     * nicht verlaesslich die richtige Adresse. Ohne Netzwerk sind es normale Optionen.
     *
     * Ein neuer Inhaltstyp braucht nur: einen Namen, die Version des Aufbaus, eine Funktion, die die
     * Eintraege der Seite liefert, eine fuer die Angaben zur Seite - und watch().
     * Mehrsprachigkeit haengt sich einmal fuer alle Verzeichnisse ein:
     *   Aktionen djs_network_index_before_build, djs_network_index_after_build (Name),
     *   Filter djs_network_index_i18n (Sprachfelder eines Beitrags), djs_network_index_site_i18n.
     */
    final class DJS_Network_Index {
        private string $name;
        private string $post_type = "";
        private int $version;
        /** @var callable(): array */
        private $build_entries;
        /** @var callable(): array */
        private $build_site;
        private bool $scheduled = false;
        private ?array $network = null;

        // Alle Verzeichnisse dieser Anfrage: [Name => Verzeichnis]
        private static array $all = [];

        // $version: aendert sich der Aufbau der Eintraege, baut jede Seite ihren Index neu.
        public function __construct(string $name, int $version, callable $build_entries, callable $build_site) {
            $this->name = $name;
            $this->version = $version;
            $this->build_entries = $build_entries;
            $this->build_site = $build_site;
            self::$all[$name] = $this;
        }

        public static function all(): array {
            return self::$all;
        }

        public function name(): string {
            return $this->name;
        }

        // Der Inhaltstyp, den watch() beobachtet; "" davor.
        public function post_type(): string {
            return $this->post_type;
        }

        public function key(?int $blog_id = null): string {
            return "djs_index_" . $this->name . "_" . ($blog_id ?? get_current_blog_id());
        }

        public function cache_key(): string {
            return "djs_index_" . $this->name . "_network";
        }

        // Kopf aller Indexe: [Seite => ["n" => Zahl der Eintraege, "site" => Angaben zur Seite]]. Jede Seite des
        // Netzwerks fragt bei jedem Aufruf, ob es Eintraege gibt und wohin die Uebersicht gehoert - dafuer muss sie
        // die Eintraege selbst (bei einer grossen Mediathek ein Megabyte) nicht lesen.
        private function heads_key(): string {
            return "djs_index_" . $this->name . "_heads";
        }

        private function heads(): array {
            $heads = get_site_option($this->heads_key(), []);
            return is_array($heads) ? $heads : [];
        }

        // Baut den Index neu, sobald sich ein Eintrag, ein Bereich oder eins der Felder aendert. $meta_prefixes: ein
        // Anfang der Feldnamen oder mehrere.
        public function watch(string $post_type, string $taxonomy, string|array $meta_prefixes, string|array $term_meta = ""): void {
            $this->post_type = $post_type;
            foreach (["save_post_" . $post_type, "edited_" . $taxonomy, "delete_" . $taxonomy, "update_option_blogname"] as $hook) {
                add_action($hook, [$this, "schedule"]);
            }
            add_action("before_delete_post", function ($post_id) use ($post_type): void {
                if (get_post_type((int) $post_id) === $post_type) {
                    $this->schedule();
                }
            });
            add_action("set_object_terms", function ($object_id, $terms, $tt_ids, $changed) use ($taxonomy): void {
                if ($changed === $taxonomy) {
                    $this->schedule();
                }
            }, 10, 4);
            foreach (["added", "updated", "deleted"] as $event) {
                add_action($event . "_post_meta", function ($meta_id, $post_id, $key) use ($post_type, $meta_prefixes): void {
                    // Das Beitragsbild gehoert nicht dazu - die Eintraege tragen keins.
                    if (is_string($key) && array_filter((array) $meta_prefixes, static fn(string $prefix): bool => str_starts_with($key, $prefix)) && get_post_type((int) $post_id) === $post_type) {
                        $this->schedule();
                    }
                }, 10, 3);
                if ($term_meta !== "" && $term_meta !== []) {
                    add_action($event . "_term_meta", function ($meta_id, $term_id, $key) use ($term_meta): void {
                        if (in_array($key, (array) $term_meta, true)) {
                            $this->schedule();
                        }
                    }, 10, 3);
                }
            }
        }

        // Ein Neubau je Aufruf, am Ende - dann sind Begriffe und Felder gespeichert, gleich ob sie
        // ueber den Block-Editor (REST) oder die klassische Maske kommen.
        public function schedule(...$ignored): void {
            if (!$this->scheduled) {
                $this->scheduled = true;
                add_action("shutdown", [$this, "rebuild"], 5);
            }
        }

        // Baut und speichert den Index dieser Seite. Rueckgabe: ihre Eintraege.
        public function rebuild(): array {
            // Der Index gilt fuer alle Sprachen: Zwischen den beiden Aktionen liefert ein Plugin fuer
            // Mehrsprachigkeit Titel und Adressen der Hauptsprache.
            do_action("djs_network_index_before_build", $this->name);
            $entries = array_values(array_filter((array) ($this->build_entries)(), "is_array"));
            $site = (array) ($this->build_site)();
            // "i18n" (nur wenn vorhanden): [sprache => Angaben der Seite in dieser Sprache]
            $i18n = array_filter((array) apply_filters("djs_network_index_site_i18n", [], $site, $this->name), "is_array");
            $site += $i18n ? ["i18n" => $i18n] : [];
            do_action("djs_network_index_after_build", $this->name);

            $before = get_site_option($this->key());
            update_site_option($this->key(), ["built" => time(), "v" => $this->version, "site" => $site, "entries" => $entries]);
            $head = ["v" => $this->version, "n" => count($entries), "site" => $site];
            $heads = $this->heads();
            if (($heads[get_current_blog_id()] ?? null) !== $head) {
                update_site_option($this->heads_key(), [get_current_blog_id() => $head] + $heads);
            }
            $this->forget();
            // Speichern ohne Aenderung laesst den Seiten-Cache stehen. Streng verglichen: "0709" und "709"
            // sind fuer PHP sonst gleich.
            if (!is_array($before) || ($before["entries"] ?? null) !== $entries || ($before["site"] ?? null) !== $site) {
                djs_tools_catalog_changed();
            }
            return $entries;
        }

        // Sprachfelder eines Beitrags: [sprache => [Feld => Text]], leer ohne Uebersetzung.
        public function post_i18n(WP_Post $post): array {
            return array_filter((array) apply_filters("djs_network_index_i18n", [], $post, $this->name), "is_array");
        }

        // Eintraege dieser Seite. Fehlt der Index oder ist sein Aufbau veraltet, wird er gebaut -
        // nicht vor init, da ist der Inhaltstyp noch nicht registriert.
        public function entries(): array {
            $index = get_site_option($this->key());
            $usable = is_array($index) && is_array($index["entries"] ?? null);
            if ($usable && (int) ($index["v"] ?? 0) === $this->version) {
                return $index["entries"];
            }
            if (did_action("init")) {
                return $this->rebuild();
            }
            return $usable ? $index["entries"] : [];
        }

        // Eintraege aller Seiten des Netzwerks, wie sie in deren Index stehen.
        public function network(): array {
            if (!is_multisite()) {
                return $this->entries();
            }
            if ($this->network !== null) {
                return $this->network;
            }
            // Baut den eigenen Index zuerst, wenn er fehlt oder veraltet ist.
            $this->entries();
            $all = get_site_transient($this->cache_key());
            if (!is_array($all)) {
                $all = [];
                foreach (get_sites(["fields" => "ids", "number" => 500, "deleted" => 0, "archived" => 0, "spam" => 0]) as $blog_id) {
                    $index = get_site_option($this->key((int) $blog_id));
                    // Andere Fassungen des Aufbaus kommen dazu, sobald ihre Seite sie neu gebaut hat.
                    if (is_array($index) && (int) ($index["v"] ?? 0) === $this->version && is_array($index["entries"] ?? null)) {
                        $all = array_merge($all, array_values(array_filter($index["entries"], "is_array")));
                    }
                }
                set_site_transient($this->cache_key(), $all, DAY_IN_SECONDS);
            }
            return $this->network = $all;
        }

        // Gibt es Eintraege - auf dieser Seite oder im ganzen Netzwerk?
        public function any(bool $network = false): bool {
            $heads = $this->heads();
            // Fehlt der Kopf oder ist der Index veraltet, baut entries() beides
            if ((int) ($heads[get_current_blog_id()]["v"] ?? 0) !== $this->version && did_action("init")) {
                $this->rebuild();
                $heads = $this->heads();
            }
            $counts = array_map(static fn($head): int => (int) ($head["n"] ?? 0), $heads);
            return $network ? array_sum($counts) > 0 : ($counts[get_current_blog_id()] ?? 0) > 0;
        }

        // Angaben einer Seite des Netzwerks, wie build_site sie geliefert hat; leer ohne Index.
        public function site(int $blog_id): array {
            $site = $this->heads()[$blog_id]["site"] ?? null;
            if (is_array($site)) {
                return $site;
            }
            $index = get_site_option($this->key($blog_id));
            return is_array($index) && is_array($index["site"] ?? null) ? $index["site"] : [];
        }

        private function forget(): void {
            $this->network = null;
            delete_site_transient($this->cache_key());
        }

        // Verwirft Indexe, die der jeweils naechste Aufruf ihrer Seite neu baut (z. B. andere Sprachen
        // oder andere Adressen). Ohne Angabe der Index dieser Seite.
        public function drop(array $blog_ids = []): void {
            $heads = $this->heads();
            foreach ($blog_ids ?: [get_current_blog_id()] as $blog_id) {
                delete_site_option($this->key((int) $blog_id));
                unset($heads[(int) $blog_id]);
            }
            update_site_option($this->heads_key(), $heads);
            $this->forget();
        }
    }
}
