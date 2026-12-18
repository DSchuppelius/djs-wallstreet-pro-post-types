<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : paths.test.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 *
 * Prueft, dass hinter einer Pfad-Konstante mit Schraegstrich am Ende kein zweiter folgt:
 *   php tests/paths.test.php
 * DJS_POSTTYPE_PLUGIN_ASSETS_PATH_URI . "/images/..." ergab ".../assets//images/..." - die Vorgabe
 * fuer das Hintergrundbild der Testimonials stand so im HTML, die Menuesymbole ebenso. Welche
 * Konstanten auf "/" enden, liest der Test aus functions.php (trailingslashit, plugin_dir_path,
 * plugin_dir_url).
 * Rueckgabewert 1, wenn eine Pruefung fehlschlaegt.
 */
if (PHP_SAPI !== "cli") {
    exit;
}

$wurzel = dirname(__DIR__);
$fehler = [];
preg_match_all('~define\(\s*["\'](\w+)["\']\s*,\s*(?:trailingslashit|plugin_dir_path|plugin_dir_url)\(~', file_get_contents($wurzel . "/functions.php"), $treffer);
$konstanten = $treffer[1];
if (count($konstanten) < 4) {
    $fehler[] = "Nur " . count($konstanten) . " Konstanten mit Schraegstrich am Ende in functions.php gefunden - erkennt der Test sie noch?";
}
$muster = '~\b(' . implode("|", $konstanten) . ')\s*\.\s*["\']/~';
$dateien = 0;
$dateiliste = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($wurzel, FilesystemIterator::SKIP_DOTS));
foreach ($dateiliste as $datei) {
    $pfad = substr($datei->getPathname(), strlen($wurzel) + 1);
    if ($datei->getExtension() !== "php" || preg_match('~^(tests|vendor|node_modules|\.git)/~', $pfad)) {
        continue;
    }
    $dateien++;
    foreach (file($datei->getPathname()) as $nr => $zeile) {
        if (preg_match($muster, $zeile, $m)) {
            $fehler[] = "$pfad:" . ($nr + 1) . ": {$m[1]} endet schon auf \"/\" - der Pfad dahinter beginnt ohne";
        }
    }
}

if ($fehler) {
    echo "paths.test.php: " . count($fehler) . " Fehler\n- " . implode("\n- ", $fehler) . "\n";
    exit(1);
}
echo "paths.test.php: " . count($konstanten) . " Konstanten, $dateien Dateien in Ordnung\n";
