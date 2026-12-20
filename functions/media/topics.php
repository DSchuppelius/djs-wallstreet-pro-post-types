<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : topics.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */
defined('ABSPATH') or die('Hm, Are you ok?');

// Vorschlaege fuer das Thema beim Uebernehmen von Beitraegen (functions/media/migration.php), je Form des Eintrags
// (djs_media_facts: video, sound, stream). Je Thema die Kurznamen der Kategorien und Schlagwoerter, die dafuer
// sprechen; die Reihenfolge entscheidet, wenn mehrere passen. "rest": Kategorien, deren Beitraege dort landen, wenn
// sonst nichts passt. "Oben > Unten" legt ein Unterthema an - die Musik steht so in zwei Regalen. Erweitern: Filter
// djs_media_topic_rules.
return [
    "video" => [
        "Zum Zuhören > DJ-Sets und Live" => ["categories" => [], "tags" => ["mixed"]],
        "Satire" => ["categories" => ["satire", "die-anstalt", "maithink-x", "zdf-magazin-royale"], "tags" => []],
        "Universum" => ["categories" => ["universum", "das-universum"], "tags" => ["universum", "weltraum", "mond", "mars", "raumfahrt", "schwarze-loecher"]],
        "Energie" => ["categories" => ["energie"], "tags" => ["energie", "energiewende", "atomkraft", "kernkraft", "akw", "super-gau", "gau", "tschernobyl", "fukushima"]],
        "Tiere" => ["categories" => ["tiere"], "tags" => ["tierwelt", "tiere"]],
        "Geschichte" => ["categories" => ["geschichte", "ein-moment-in-der-geschichte"], "tags" => ["geschichte", "2-weltkrieg", "1-weltkrieg", "mittelalter", "sowjetische-union", "ddr"]],
        "Mathe und Physik" => ["categories" => ["mathe", "mathewelten", "physik"], "tags" => ["physik", "mathematik", "albert-einstein", "quantenphysik"]],
        "Technik" => ["categories" => ["technik", "datentechnik", "meilensteine-der-technik"], "tags" => ["kuenstliche-intelligenz", "technik", "informatik", "datenschutz"]],
        "Umwelt" => ["categories" => ["umwelt", "umwelt-wissen"], "tags" => ["umwelt", "klimawandel", "klima", "meer", "suesswasser", "natur", "plastik"]],
        "Wirtschaft" => ["categories" => ["wirtschaft", "finanzsystem"], "tags" => ["wirtschaft", "kapitalismus", "grosskapital", "finanzsystem"]],
        "Filme" => ["categories" => ["filmempfehlungen", "serienempfehlungen", "videoaufnahmen"], "tags" => []],
        "Gesellschaft" => ["categories" => ["gesellschaft"], "tags" => [], "rest" => ["wissen"]],
    ],
    "sound" => [
        "Zum Zuhören > DJ-Sets und Live" => ["categories" => [], "tags" => ["mixed"]],
        "Draußen" => ["categories" => ["white-noise"], "tags" => ["white-noise", "regen", "gewitter", "meer", "rauschen"]],
        "Unterwegs" => ["categories" => [], "tags" => ["oepnv", "oeffentlicher-nahverkehr", "deutsche-bahn", "aufzug", "fahrstuhl"]],
        "Tiere" => ["categories" => [], "tags" => ["tiergeraeusche", "wildtiere", "voegel"]],
    ],
    "stream" => [
        "Mit dem Rad > Beats 4 Critical Mass" => ["categories" => ["beats-4-critical-mass"], "tags" => []],
        "Mit dem Rad > Lounge 4 Biking" => ["categories" => ["lounge"], "tags" => []],
        "Mit dem Rad > Meine Tourenplaylists" => ["categories" => ["fahrrad"], "tags" => []],
        "Mit dem Rad > Hip Hop 4 Biking" => ["categories" => ["hip-hop"], "tags" => []],
        "Mit dem Rad > Classics 4 Biking" => ["categories" => ["classics"], "tags" => []],
        "Zum Zuhören > Klassik und mehr" => ["categories" => ["playlists"], "tags" => []],
    ],
];
