<?php
/*
 * Created on   : Wed Jun 22 2022
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : custom-post-types.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */
defined('ABSPATH') or die('Hm, Are you ok?');

define("CLIENT_POST_TYPE", "wallstreet_client");
define("GUIDE_POST_TYPE", "wallstreet_guide");
define("MEDIA_POST_TYPE", "wallstreet_media");
define("PARTNER_POST_TYPE", "wallstreet_partner");
define("PORTFOLIO_POST_TYPE", "wallstreet_portfolio");
define("SERVICE_POST_TYPE", "wallstreet_service");
define("SLIDER_POST_TYPE", "wallstreet_slider");
define("SOLUTION_POST_TYPE", "wallstreet_solution");
define("TEAM_POST_TYPE", "wallstreet_team");
define("TESTIMONIAL_POST_TYPE", "wallstreet_testi");
define("TOOL_POST_TYPE", "wallstreet_tool");

define("GUIDE_TAXONOMY", "wallstreet_guide_area");
define("MEDIA_TAXONOMY", "wallstreet_media_topic");
define("PORTFOLIO_TAXONOMY", "portfolio_categories");
define("SOLUTION_TAXONOMY", "wallstreet_solution_system");
define("TOOL_TAXONOMY", "wallstreet_tool_area");

require_once __DIR__ . "/client.php";
require_once __DIR__ . "/partner.php";
require_once __DIR__ . "/portfolio.php";
require_once __DIR__ . "/service.php";
require_once __DIR__ . "/slider.php";
require_once __DIR__ . "/team.php";
require_once __DIR__ . "/testimonial.php";
require_once __DIR__ . "/tool.php";
require_once __DIR__ . "/solution.php";
require_once __DIR__ . "/guide.php";
require_once __DIR__ . "/media.php";
?>
