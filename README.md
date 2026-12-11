# DJS-Wallstreet-Pro Post-Types

![Plugin](assets/images/screenshot.png)


## Developing

-   **Contributors:** DSchuppelius
-   **Version:** 1.25.1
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

## Web app

Visitors can install the website like an app (it opens in the toolbox) and save pages for use
without a network. Nothing is stored on a device before a visitor asks for it. The theme builds the
buttons from `window.djsApp`. Setting: Toolbox > Settings > Web app. A Content-Security-Policy has to allow
`worker-src 'self'` and `manifest-src 'self'` - Tools > Site Health checks it. Guide (German): [docs/APP.md](docs/APP.md).

Tests: `node --test "tests/*.test.js"`, `php tests/tool-numbers.test.php` and `php tests/tool-app.test.php`.
