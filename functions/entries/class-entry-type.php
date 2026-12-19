<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : class-entry-type.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */
defined('ABSPATH') or die('Hm, Are you ok?');

if (!class_exists('DJS_Entry_Type')) {
    /**
     * Verhalten eines Inhaltstyps, dessen Uebersicht aus einem Netzwerk-Verzeichnis entsteht (Fehler und
     * Loesungen, Ratgeber, Mediathek): Adressen, Uebersicht, Kommentare, Suche. Was der Typ traegt, steht bei ihm.
     *
     * Angaben:
     *   type, taxonomy    Inhaltstyp und Bereiche
     *   slug, area_slug   [Einstellung, Vorgabe] der beiden Adressen
     *   feature           Unterstuetzung des Themes (add_theme_support), die Uebersicht zu gestalten
     *   sum               Option, in der die zuletzt geschriebenen Adressen stehen
     *   comments          Einstellung "Kommentare bei allen oeffnen"
     *   index, catalog    Funktionen: das Verzeichnis, die Eintraege dieser Seite
     *   search            Funktion: die Felder, in denen die Suche von WordPress mitsucht
     *   rules             auf Wunsch eine Funktion: weitere Adressen des Typs (Text) - aendert er sich, werden die
     *                     Rewrite-Regeln neu geschrieben
     */
    final class DJS_Entry_Type {
        private array $config;

        public function __construct(array $config) {
            $this->config = $config;
        }

        public function slug(): string {
            return djs_tool_slug(...$this->config["slug"]);
        }

        public function area_slug(): string {
            return djs_tool_slug(...$this->config["area_slug"]);
        }

        // Adresse der Uebersicht, auf Wunsch mit Parameter; $filter: Anschluss fuer Mehrsprachigkeit
        public function archive_url(string $filter, string $parameter = "", string $value = ""): string {
            $url = (string) apply_filters($filter, (string) get_post_type_archive_link($this->config["type"]));
            return $value !== "" ? add_query_arg($parameter, $value, $url) : $url;
        }

        // Was beide Anmeldungen (register_post_type, register_taxonomy) gemeinsam haben. with_front = false: die
        // Adressen bleiben kurz, auch wenn die Permalink-Struktur der Beitraege einen festen Vorsatz hat.
        public function register(array $type, array $taxonomy): void {
            register_post_type($this->config["type"], $type + [
                "public" => true,
                "has_archive" => $this->slug(),
                "show_in_rest" => true,
                "show_in_nav_menus" => true,
                "menu_position" => 20,
                "supports" => ["title", "editor", "excerpt", "thumbnail", "author", "revisions", "comments"],
                "rewrite" => ["slug" => $this->slug(), "with_front" => false],
            ]);
            register_taxonomy($this->config["taxonomy"], $this->config["type"], $taxonomy + [
                "public" => true,
                "hierarchical" => true,
                "show_in_rest" => true,
                "show_admin_column" => true,
                "show_in_nav_menus" => true,
                "rewrite" => ["slug" => $this->area_slug(), "with_front" => false, "hierarchical" => true],
            ]);
        }

        public function hooks(): void {
            add_action("init", [$this, "maybe_flush_rewrite"], 99);
            add_filter("request", [$this, "keep_page"]);
            add_action("wp", [$this, "no_empty_overview"]);
            add_action("pre_get_posts", [$this, "slim_query"]);
            add_filter("posts_search", [$this, "search"], 20, 2);
            // Kommentare sind hier Rueckfragen und Ergaenzungen - das automatische Schliessen nach x Tagen gilt nie.
            add_filter("close_comments_for_post_types", fn($types) => array_values(array_diff((array) $types, [$this->config["type"]])));
            add_filter("comments_open", fn($open, $post_id) => !$open && get_post_type($post_id) === $this->config["type"] && djs_tool_setting($this->config["comments"], false) ? true : $open, 20, 2);
            add_filter("jetpack_sitemap_post_types", fn($types) => array_values(array_unique(array_merge((array) $types, [$this->config["type"]]))));
        }

        // Aendert sich eine der Adressen, werden die Rewrite-Regeln einmal neu geschrieben und der Index mit
        // den neuen Links gebaut.
        public function maybe_flush_rewrite(): void {
            $sum = md5(implode("|", array_filter([$this->slug(), $this->area_slug(), "v1", isset($this->config["rules"]) ? ($this->config["rules"])() : ""])));
            if (get_option($this->config["sum"]) === $sum) {
                return;
            }
            update_option($this->config["sum"], $sum, true);
            flush_rewrite_rules(false);
            ($this->config["index"])()->schedule();
        }

        // Gibt es unter der Adresse schon eine Seite (/loesungen/ oder eine Unterseite), behaelt sie den
        // Aufruf, solange es dort keinen Eintrag gibt - das Einspielen des Plugins aendert an ihr nichts.
        public function keep_page(array $vars): array {
            $type = $this->config["type"];
            if (is_admin() || ($vars["post_type"] ?? "") !== $type) {
                return $vars;
            }
            $name = (string) ($vars["name"] ?? ($vars[$type] ?? ""));
            $taken = $name !== "" ? (bool) get_page_by_path($name, OBJECT, $type) : (bool) ($this->config["catalog"])();
            $path = $this->slug() . ($name !== "" ? "/" . $name : "");
            return !$taken && get_page_by_path($path) ? ["pagename" => $path] : $vars;
        }

        // Eine Uebersicht ohne Eintraege gibt es nicht: 404 statt einer leeren Seite.
        public function no_empty_overview(): void {
            if (is_admin() || !is_post_type_archive($this->config["type"]) || ($this->config["catalog"])()) {
                return;
            }
            global $wp_query;
            $wp_query->set_404();
            status_header(404);
            nocache_headers();
        }

        // Uebersicht und Bereiche gestaltet das Theme aus dem Katalog; die Hauptabfrage braucht dann nur einen
        // Eintrag. Andere Themes zeigen ihre gewohnte Liste.
        public function slim_query(WP_Query $query): void {
            if (is_admin() || !$query->is_main_query() || !current_theme_supports($this->config["feature"])) {
                return;
            }
            if ($query->is_post_type_archive($this->config["type"]) || $query->is_tax($this->config["taxonomy"])) {
                $query->set("posts_per_page", 1);
                $query->set("no_found_rows", true);
            }
        }

        public function search($search, WP_Query $query) {
            if (!$query->is_search() || !is_string($search)) {
                return $search;
            }
            $types = (array) $query->get("post_type");
            $wanted = in_array("any", $types, true) || in_array($this->config["type"], $types, true) || array_filter($types) === [];
            return $wanted ? djs_entry_search_sql($this->config["type"], ($this->config["search"])(), $search, (array) ($query->query_vars["search_terms"] ?? [])) : $search;
        }
    }
}
