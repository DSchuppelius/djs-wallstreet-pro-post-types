# DJS-Wallstreet-Pro Post-Types

![Plugin](assets/images/screenshot.png)


## Developing

-   **Contributors:** DSchuppelius
-   **Version:** 1.24.4
-   **Requires at least:** 5.3
-   **Tested up to:** 6.0
-   **Requires PHP:** 5.6
-   **Requires MySQL:** 5.0
-   **License:** GNU General Public License v3 or later
-   **License URI:** http://www.gnu.org/licenses/gpl.html

## Description

A Plugin to load Post-Types for the theme DJS-Wallstreet-Pro.

## Numbers in the language of the page

`assets/js/djs-number.js` (`window.djsNumber`) reads and writes numbers the way the language of the
page writes them. Tools use it wherever they keep working with a number they have formatted. Guide (German):
[docs/ZAHLEN.md](docs/ZAHLEN.md). Existing tools are switched over under Tools > Numbers in tools.

Tests: `node --test "tests/*.test.js"` and `php tests/tool-numbers.test.php`.
