<?php
/*
 * Created on   : Wed Jun 22 2022
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : post-meta.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */
defined('ABSPATH') or die('Hm, Are you ok?');

function wallstreet_init() {
    add_meta_box("home_slider_meta", esc_html__("Slider Details", DJS_POSTTYPE_PLUGIN), "wallstreet_meta_slider", SLIDER_POST_TYPE, "normal", "high");
    add_meta_box("home_service_meta", esc_html__("Service Details", DJS_POSTTYPE_PLUGIN), "wallstreet_meta_service", SERVICE_POST_TYPE, "normal", "high");
    add_meta_box("home_portfolio_meta", esc_html__("Portfolio Details", DJS_POSTTYPE_PLUGIN), "wallstreet_meta_portfolio", PORTFOLIO_POST_TYPE, "normal", "high");
    add_meta_box("home_portfolio_meta_details", esc_html__("Portfolio Featured Details", DJS_POSTTYPE_PLUGIN), "wallstreet_meta_portfolio_details", PORTFOLIO_POST_TYPE, "normal", "high");

    add_meta_box("team", esc_html__("Team Details", DJS_POSTTYPE_PLUGIN), "wallstreet_meta_team", TEAM_POST_TYPE, "normal", "high");
    add_meta_box("client", esc_html__("Client Details", DJS_POSTTYPE_PLUGIN), "wallstreet_meta_client", CLIENT_POST_TYPE, "normal", "high");
    add_meta_box("partner", esc_html__("Partner Details", DJS_POSTTYPE_PLUGIN), "wallstreet_meta_partner", PARTNER_POST_TYPE, "normal", "high");
    add_meta_box("testimonial", esc_html__("Testimonial Detail", DJS_POSTTYPE_PLUGIN), "wallstreet_meta_testimonial", TESTIMONIAL_POST_TYPE, "normal", "high");

    add_action("save_post", "wallstreet_meta_save");
}
add_action("admin_init", "wallstreet_init");

function wallstreet_meta_slider() {
    global $post;
    wallstreet_meta_nonce_field();
    $slider_title = sanitize_text_field(get_post_meta(get_the_ID(), "slider_title", true));
    $slider_description = sanitize_text_field(get_post_meta(get_the_ID(), "slider_description", true));
    $slider_button_text = sanitize_text_field(get_post_meta(get_the_ID(), "slider_button_text", true));
    $slider_button_link = sanitize_text_field(get_post_meta(get_the_ID(), "slider_button_link", true));
    $slider_button_target = sanitize_text_field(get_post_meta(get_the_ID(), "slider_button_target", true)); ?>
    <p><h4 class="heading"><?php esc_html_e("Title", DJS_POSTTYPE_PLUGIN); ?></h4></p> 
    <p><input class="inputwidth" name="slider_title" id="slider_title" placeholder="<?php esc_attr_e("Title", DJS_POSTTYPE_PLUGIN); ?> " type="text" value="<?php if (!empty($slider_title)) { echo esc_attr($slider_title); } ?>"> </input></p>		
    <p><h4 class="heading"><?php esc_html_e("Description", DJS_POSTTYPE_PLUGIN); ?> </h4>
    <p><input class="inputwidth" name="slider_description" id="slider_description" placeholder="<?php esc_attr_e("Description", DJS_POSTTYPE_PLUGIN); ?>" type="text" value="<?php if (!empty($slider_description)) { echo esc_attr($slider_description); } ?>"> </input></p>	
    <p><h4 class="heading"><?php esc_html_e("Button Text", DJS_POSTTYPE_PLUGIN); ?> </h4>
    <p><input class="inputwidth" name="slider_button_text" id="slider_button_text" placeholder="<?php esc_attr_e("Text", DJS_POSTTYPE_PLUGIN); ?>" type="text" value="<?php if (!empty($slider_button_text)) { echo esc_attr($slider_button_text); } ?>"> </input></p>	
    <p><h4 class="heading"><?php esc_html_e("Button Link", DJS_POSTTYPE_PLUGIN); ?></h4>
    <p><input class="inputwidth" name="slider_button_link" id="slider_button_link" placeholder="<?php esc_attr_e("Link", DJS_POSTTYPE_PLUGIN); ?>" type="text" value="<?php if (!empty($slider_button_link)) { echo esc_attr($slider_button_link); } ?>"> </input></p>
    <p><input type="checkbox" id="slider_button_target" name="slider_button_target" <?php if ($slider_button_target) { echo "checked"; } ?> ><?php esc_html_e("Open link in new tab", DJS_POSTTYPE_PLUGIN); ?></p>
<?php }

function wallstreet_meta_service() {
    global $post;
    wallstreet_meta_nonce_field();
    $service_icon_image = sanitize_text_field(get_post_meta(get_the_ID(), "service_icon_image", true));
    $service_icon_target = sanitize_text_field(get_post_meta(get_the_ID(), "service_icon_target", true));
    $meta_service_link = sanitize_text_field(get_post_meta(get_the_ID(), "meta_service_link", true));
    $meta_service_target = sanitize_text_field(get_post_meta(get_the_ID(), "meta_service_target", true));
    $service_description_text = sanitize_text_field(get_post_meta(get_the_ID(), "service_description_text", true));
    $service_readmore_text = sanitize_text_field(get_post_meta(get_the_ID(), "service_readmore_text", true));
    $service_image_bg = (string) sanitize_hex_color((string) get_post_meta(get_the_ID(), "service_image_bg", true));
    ?>
    <p><h4 class="heading">
        <?php esc_html_e("Icon", DJS_POSTTYPE_PLUGIN); echo " " . esc_html__("(Using font awesome icons name) like:", DJS_POSTTYPE_PLUGIN) . " fa-rub."; ?>
        <label style="margin-left:10px;"><a target="_blank" href="http://fontawesome.io/icons/"><?php esc_html_e("Get your Font Awesome icons.", DJS_POSTTYPE_PLUGIN); ?></a></label>
    </h4></p>
    <p><input type="checkbox" id="service_icon_target" name="service_icon_target" <?php if ($service_icon_target) { echo "checked"; } ?> ><?php esc_html_e("To enable service icon check mark the checkbox", DJS_POSTTYPE_PLUGIN); ?></p>
    <p><input class="inputwidth" name="service_icon_image" id="service_icon_image" placeholder="<?php esc_attr_e("Icon", DJS_POSTTYPE_PLUGIN); ?>" type="text" value="<?php if (!empty($service_icon_image)) { echo esc_attr($service_icon_image); } ?>"></input></p>

    <?php /* Farbe hinter dem Beitragsbild der Karte: fuer Bilder mit durchsichtigen Stellen, etwa ein Logo */ ?>
    <p><h4 class="heading"><label for="service_image_bg"><?php esc_html_e("Image background", DJS_POSTTYPE_PLUGIN); ?></label></h4></p>
    <p><input class="djs-color-field" name="service_image_bg" id="service_image_bg" type="text" value="<?php echo esc_attr($service_image_bg); ?>" aria-describedby="service_image_bg_desc"></p>
    <p class="description" id="service_image_bg_desc"><?php esc_html_e("Fills the image of the card where the featured image is transparent, for example behind a logo. Empty: the card shows through.", DJS_POSTTYPE_PLUGIN); ?></p>

    <p><h4 class="heading"><?php esc_html_e("Link", DJS_POSTTYPE_PLUGIN); ?></h4></p>
    <p><input class="inputwidth" name="meta_service_link" id="meta_service_link" placeholder="<?php esc_attr_e("Link", DJS_POSTTYPE_PLUGIN); ?>" type="text" value="<?php if (!empty($meta_service_link)) { echo esc_attr($meta_service_link); } ?>"></input></p>
    <p><input type="checkbox" id="meta_service_target" name="meta_service_target" <?php if ($meta_service_target) { echo "checked"; } ?> ><?php esc_html_e("Open link in new tab", DJS_POSTTYPE_PLUGIN); ?></p>

    <p><h4 class="heading"><?php esc_html_e("Description", DJS_POSTTYPE_PLUGIN); ?></h4></p>
    <p><textarea name="service_description_text" id="service_description_text" style="width: 480px; height: 56px; padding: 0px;" placeholder="<?php esc_attr_e("Description", DJS_POSTTYPE_PLUGIN); ?>" rows="3" cols="10" ><?php if (!empty($service_description_text)) { echo esc_textarea($service_description_text); } ?></textarea></p>

    <p><h4 class="heading"><?php esc_html_e("Button Text", DJS_POSTTYPE_PLUGIN); ?></h4></p>
    <p><input class="inputwidth" name="service_readmore_text" id="service_readmore_text" placeholder="<?php esc_attr_e("Button Text", DJS_POSTTYPE_PLUGIN); ?>" type="text" value="<?php if (!empty($service_readmore_text)) { echo esc_attr($service_readmore_text); } ?>"></input></p>
<?php }

function wallstreet_meta_portfolio() {
    global $post;
    wallstreet_meta_nonce_field();
    $show_project_picture_link = sanitize_text_field(get_post_meta(get_the_ID(), "show_project_picture_link", true));
    $meta_project_target = sanitize_text_field(get_post_meta(get_the_ID(), "meta_project_target", true));
    $portfolio_project_summary = sanitize_text_field(get_post_meta(get_the_ID(), "portfolio_project_summary", true));
    $meta_project_link = sanitize_text_field(get_post_meta(get_the_ID(), "meta_project_link", true));
    ?>
    <p><h4 class="heading"><?php esc_html_e("Link", DJS_POSTTYPE_PLUGIN); ?></h4></p>
    <p><input class="inputwidth" name="meta_project_link" id="meta_project_link" placeholder="<?php esc_attr_e("Link", DJS_POSTTYPE_PLUGIN); ?>" type="text" value="<?php if (!empty($meta_project_link)) { echo esc_attr($meta_project_link); } ?>"> </input></p>	
    <p><input type="checkbox" id="meta_project_target" name="meta_project_target" <?php if ($meta_project_target) { echo "checked"; } ?> ><?php esc_html_e("Open link in new tab", DJS_POSTTYPE_PLUGIN); ?></p>
    <p><input type="checkbox" id="show_project_picture_link" name="show_project_picture_link" <?php if ($show_project_picture_link) { echo "checked"; } ?> ><?php esc_html_e("Show picture link", DJS_POSTTYPE_PLUGIN); ?></p>
    <p><h4 class="heading"><?php esc_html_e("Page Info", DJS_POSTTYPE_PLUGIN); ?></h4></p>
    <p><input class="inputwidth" name="portfolio_project_summary" id="portfolio_project_summary" placeholder="<?php esc_attr_e("Page Info", DJS_POSTTYPE_PLUGIN); ?>" type="text" value="<?php if (!empty($portfolio_project_summary)) { echo esc_attr($portfolio_project_summary); } ?>"> </input></p>	
<?php }

function wallstreet_meta_portfolio_details() {
    global $post;
    wallstreet_meta_nonce_field();
    $portfolio_client_project_title = sanitize_text_field(get_post_meta(get_the_ID(), "portfolio_client_project_title", true));
    $portfolio_project_visit_site = sanitize_text_field(get_post_meta(get_the_ID(), "portfolio_project_visit_site", true));
    $portfolio_project_button_text = sanitize_text_field(get_post_meta(get_the_ID(), "portfolio_project_button_text", true));
    $meta_button_link = sanitize_text_field(get_post_meta(get_the_ID(), "meta_button_link", true));
    $meta_button_target = sanitize_text_field(get_post_meta(get_the_ID(), "meta_button_target", true));
    ?>
    <p><h4 class="heading"><?php esc_html_e("Clients", DJS_POSTTYPE_PLUGIN); ?></h4></p>
    <p><input class="inputwidth" name="portfolio_client_project_title" id="portfolio_client_project_title" placeholder="<?php esc_attr_e("Clients", DJS_POSTTYPE_PLUGIN); ?>" type="text" value="<?php if (!empty($portfolio_client_project_title)) { echo esc_attr($portfolio_client_project_title); } ?>"> </input></p>	
    <p><h4 class="heading"><?php esc_html_e("Website", DJS_POSTTYPE_PLUGIN); ?></h4></p>
    <p><input class="inputwidth" name="portfolio_project_visit_site" id="portfolio_project_visit_site" placeholder="<?php esc_attr_e("Website", DJS_POSTTYPE_PLUGIN); ?>: https://schuppelius.org" type="text" value="<?php if (!empty($portfolio_project_visit_site)) { echo esc_attr($portfolio_project_visit_site); } ?>"> </input></p>
    <p><h4 class="heading"><?php esc_html_e("Button Text", DJS_POSTTYPE_PLUGIN); ?></h4></p>
    <p><input class="inputwidth" name="portfolio_project_button_text" id="portfolio_project_button_text" placeholder="<?php esc_attr_e("Button Text", DJS_POSTTYPE_PLUGIN); ?>" type="text" value="<?php if (!empty($portfolio_project_button_text)) { echo esc_attr($portfolio_project_button_text); } ?>"> </input></p>	
    <p><h4 class="heading"><?php esc_html_e("Button Link", DJS_POSTTYPE_PLUGIN); ?></h4></p>
    <p><input class="inputwidth" name="meta_button_link" id="meta_button_link" placeholder="<?php esc_attr_e("Button Link", DJS_POSTTYPE_PLUGIN); ?>" type="text" value="<?php if (!empty($meta_button_link)) { echo esc_attr($meta_button_link); } ?>"> </input></p>	
    <p><input type="checkbox" id="meta_button_target" name="meta_button_target" <?php if ($meta_button_target) { echo "checked"; } ?> ><?php esc_html_e("Open link in new tab", DJS_POSTTYPE_PLUGIN); ?></p>
<?php }

function wallstreet_meta_testimonial() {
    global $post;
    wallstreet_meta_nonce_field();
    $testimonial_description_text = sanitize_text_field(get_post_meta(get_the_ID(), "testimonial_description_text", true)); ?>	
    <p><label><?php esc_html_e("Description", DJS_POSTTYPE_PLUGIN); ?></label></p>
    <p><textarea name="testimonial_description_text" id="testimonial_description_text" style="width: 550px; height: 100px; padding: 0px;" placeholder="<?php esc_attr_e("Description", DJS_POSTTYPE_PLUGIN); ?>"  rows="3" cols="10" ><?php if (!empty($testimonial_description_text)) { echo esc_textarea($testimonial_description_text); } ?></textarea></p>
<?php }

function wallstreet_meta_team() {
    global $post;
    wallstreet_meta_nonce_field();
    $designation_meta_save = sanitize_text_field(get_post_meta(get_the_ID(), "designation_meta_save", true));
    $description_meta_save = sanitize_text_field(get_post_meta(get_the_ID(), "description_meta_save", true));
    $fb_meta_save = sanitize_text_field(get_post_meta(get_the_ID(), "fb_meta_save", true));
    $fb_meta_save_chkbx = sanitize_text_field(get_post_meta(get_the_ID(), "fb_meta_save_chkbx", true));
    $skype_meta_save = sanitize_text_field(get_post_meta(get_the_ID(), "skype_meta_save", true));
    $skype_meta_save_chkbx = sanitize_text_field(get_post_meta(get_the_ID(), "skype_meta_save_chkbx", true));
    $rss_meta_save = sanitize_text_field(get_post_meta(get_the_ID(), "rss_meta_save", true));
    $rss_meta_save_chkbx = sanitize_text_field(get_post_meta(get_the_ID(), "rss_meta_save_chkbx", true));
    $lnkd_meta_save = sanitize_text_field(get_post_meta(get_the_ID(), "lnkd_meta_save", true));
    $lnkd_meta_save_chkbx = sanitize_text_field(get_post_meta(get_the_ID(), "lnkd_meta_save_chkbx", true));
    $twt_meta_save = sanitize_text_field(get_post_meta(get_the_ID(), "twt_meta_save", true));
    $twt_meta_save_chkbx = sanitize_text_field(get_post_meta(get_the_ID(), "twt_meta_save_chkbx", true));
    ?>

    <p><h4 class="heading"><?php esc_html_e("Designation", DJS_POSTTYPE_PLUGIN); ?></h4></p>
    <p><input class="inputwidth" name="designation_meta_save" id="designation_meta_save" placeholder="<?php esc_attr_e("Designation", DJS_POSTTYPE_PLUGIN); ?>" type="text" value="<?php if (!empty($designation_meta_save)) { echo esc_attr($designation_meta_save); } ?>"></input></p>
    <p><h4 class="heading"><?php esc_html_e("Description", DJS_POSTTYPE_PLUGIN); ?></h4></p>
    <p><textarea name="description_meta_save" id="description_meta_save" style="width: 480px; height: 56px; padding: 0px;" placeholder="<?php esc_attr_e("Description", DJS_POSTTYPE_PLUGIN); ?>"  rows="3" cols="10" ><?php if (!empty($description_meta_save)) { echo esc_textarea($description_meta_save); } ?></textarea></p>	
    
    <p><h4 class="heading"><span><?php esc_html_e("Social Media Settings", DJS_POSTTYPE_PLUGIN); ?></span></h4></p>
    
    <p><h4 class="heading"><label><?php esc_html_e("Facebook URL", DJS_POSTTYPE_PLUGIN); ?></label></h4></p>
    <input style="width:70%;padding: 10px;" name="fb_meta_save" id="fb_meta_save" placeholder="<?php esc_attr_e("Facebook URL", DJS_POSTTYPE_PLUGIN); ?>" value="<?php if (!empty($fb_meta_save)) { echo esc_attr($fb_meta_save); } ?>"/>
    <input type="checkbox" name="fb_meta_save_chkbx" id="fb_meta_save_chkbx" <?php if ($fb_meta_save_chkbx) { echo "checked"; } ?> /><?php esc_html_e("Open link in new tab", DJS_POSTTYPE_PLUGIN); ?></p>
    
    <p><h4 class="heading"><label><?php esc_html_e("Skype URL", DJS_POSTTYPE_PLUGIN); ?></label></h4></p>
    <input style="width:70%;padding: 10px;" name="skype_meta_save" id="skype_meta_save" placeholder="<?php esc_attr_e("Skype URL", DJS_POSTTYPE_PLUGIN); ?>" value="<?php if (!empty($skype_meta_save)) { echo esc_attr($skype_meta_save); } ?>"/>
    <input type="checkbox" name="skype_meta_save_chkbx" id="skype_meta_save_chkbx" <?php if ($skype_meta_save_chkbx) { echo "checked"; } ?> /><?php esc_html_e("Open link in new tab", DJS_POSTTYPE_PLUGIN); ?></p>

    <p><h4 class="heading"><label><?php esc_html_e("RSS URL", DJS_POSTTYPE_PLUGIN); ?></label></h4></p>
    <input style="width:70%; padding: 10px;" name="rss_meta_save" id="rss_meta_save" placeholder="<?php esc_attr_e("RSS URL", DJS_POSTTYPE_PLUGIN); ?>" value="<?php if (!empty($rss_meta_save)) { echo esc_attr($rss_meta_save); } ?>"/>
    <input type="checkbox" name="rss_meta_save_chkbx" id="rss_meta_save_chkbx" <?php if ($rss_meta_save_chkbx) { echo "checked"; } ?> /><?php esc_html_e("Open link in new tab", DJS_POSTTYPE_PLUGIN); ?></p>
    
    <p><h4 class="heading"><label><?php esc_html_e("LinkedIn URL", DJS_POSTTYPE_PLUGIN); ?></label></h4></p>
    <input style="width:70%;padding: 10px;" name="lnkd_meta_save" id="lnkd_meta_save" placeholder="<?php esc_attr_e("LinkedIn URL", DJS_POSTTYPE_PLUGIN); ?>" value="<?php if (!empty($lnkd_meta_save)) { echo esc_attr($lnkd_meta_save); } ?>"/>
    <input type="checkbox" name="lnkd_meta_save_chkbx" id="lnkd_meta_save_chkbx" <?php if ($lnkd_meta_save_chkbx) { echo "checked"; } ?> /><?php esc_html_e("Open link in new tab", DJS_POSTTYPE_PLUGIN); ?></p>
    
    <p><h4 class="heading"><?php esc_html_e("Twitter URL", DJS_POSTTYPE_PLUGIN); ?></h4></p>
    <p><input style="width:70%; padding: 10px;" name="twt_meta_save" id="twt_meta_save" placeholder="<?php esc_attr_e("Twitter URL", DJS_POSTTYPE_PLUGIN); ?>"  value="<?php if (!empty($twt_meta_save)) { echo esc_attr($twt_meta_save); } ?>"/>	
    <input type="checkbox" name="twt_meta_save_chkbx" id="twt_meta_save_chkbx" <?php if ($twt_meta_save_chkbx) { echo "checked"; } ?> /><?php esc_html_e("Open link in new tab", DJS_POSTTYPE_PLUGIN); ?></p>
<?php }

function wallstreet_meta_client() {
    global $post;
    wallstreet_meta_nonce_field();
    $client_link = sanitize_text_field(get_post_meta(get_the_ID(), "clientstrip_link", true));
    $meta_client_target = sanitize_text_field(get_post_meta(get_the_ID(), "meta_client_target", true)); ?>

    <p><h4 class="heading"><?php esc_html_e("Link", DJS_POSTTYPE_PLUGIN); ?></h4>
    <p><input class="inputwidth" name="client_link" id="client_link" placeholder="<?php esc_attr_e("Link", DJS_POSTTYPE_PLUGIN); ?>" type="text" value="<?php if (!empty($client_link)) { echo esc_attr($client_link); } ?>"></input></p>
    <p><input type="checkbox" id="meta_client_target" name="meta_client_target" <?php if ($meta_client_target) { echo "checked"; } ?> > <?php esc_html_e("Open link in new tab", DJS_POSTTYPE_PLUGIN); ?></p>	
    <p><label><?php esc_html_e("Upload client image using feature image. Best fit scenario is using 130 X 130 px image.", DJS_POSTTYPE_PLUGIN); ?></label></p>
<?php }

function wallstreet_meta_partner() {
    global $post;
    wallstreet_meta_nonce_field();
    $partner_link = sanitize_text_field(get_post_meta(get_the_ID(), "partnerstrip_link", true));
    $meta_partner_target = sanitize_text_field(get_post_meta(get_the_ID(), "meta_partner_target", true)); ?>

    <p><h4 class="heading"><?php esc_html_e("Link", DJS_POSTTYPE_PLUGIN); ?></h4>
    <p><input class="inputwidth" name="partner_link" id="partner_link" placeholder="<?php esc_attr_e("Link", DJS_POSTTYPE_PLUGIN); ?>" type="text" value="<?php if (!empty($partner_link)) { echo esc_attr($partner_link); } ?>"></input></p>
    <p><input type="checkbox" id="meta_partner_target" name="meta_partner_target" <?php if ($meta_partner_target) { echo "checked"; } ?> > <?php esc_html_e("Open link in new tab", DJS_POSTTYPE_PLUGIN); ?></p>	
    <p><label><?php esc_html_e("Upload partner image using feature image. Best fit scenario is using 130 X 130 px image.", DJS_POSTTYPE_PLUGIN); ?></label></p>
<?php }

// Felder der Metaboxen je Inhaltstyp: Meta-Schluessel => [Formularfeld, Art]. Arten: "text", "box"
// (Kaestchen), "color" (Hex-Farbe aus dem Farbwaehler, sonst leer).
function wallstreet_meta_fields(): array {
    $text = static fn(string $field): array => [$field, "text"];
    $box = static fn(string $field): array => [$field, "box"];
    $color = static fn(string $field): array => [$field, "color"];
    return [
        SLIDER_POST_TYPE => [
            "slider_title" => $text("slider_title"),
            "slider_description" => $text("slider_description"),
            "slider_button_text" => $text("slider_button_text"),
            "slider_button_link" => $text("slider_button_link"),
            "slider_button_target" => $box("slider_button_target"),
        ],
        SERVICE_POST_TYPE => [
            "service_icon_image" => $text("service_icon_image"),
            "service_icon_target" => $box("service_icon_target"),
            "meta_service_link" => $text("meta_service_link"),
            "meta_service_target" => $box("meta_service_target"),
            "service_description_text" => $text("service_description_text"),
            "service_readmore_text" => $text("service_readmore_text"),
            "service_image_bg" => $color("service_image_bg"),
        ],
        PORTFOLIO_POST_TYPE => [
            "portfolio_client_project_title" => $text("portfolio_client_project_title"),
            "show_project_picture_link" => $box("show_project_picture_link"),
            "meta_project_target" => $box("meta_project_target"),
            "meta_project_link" => $text("meta_project_link"),
            "portfolio_project_visit_site" => $text("portfolio_project_visit_site"),
            "portfolio_project_button_text" => $text("portfolio_project_button_text"),
            "portfolio_project_summary" => $text("portfolio_project_summary"),
            "meta_button_target" => $box("meta_button_target"),
            "meta_button_link" => $text("meta_button_link"),
        ],
        TESTIMONIAL_POST_TYPE => [
            "testimonial_description_text" => $text("testimonial_description_text"),
        ],
        TEAM_POST_TYPE => [
            "designation_meta_save" => $text("designation_meta_save"),
            "description_meta_save" => $text("description_meta_save"),
            "fb_meta_save" => $text("fb_meta_save"),
            "fb_meta_save_chkbx" => $box("fb_meta_save_chkbx"),
            "skype_meta_save" => $text("skype_meta_save"),
            "skype_meta_save_chkbx" => $box("skype_meta_save_chkbx"),
            "rss_meta_save" => $text("rss_meta_save"),
            "rss_meta_save_chkbx" => $box("rss_meta_save_chkbx"),
            "lnkd_meta_save" => $text("lnkd_meta_save"),
            "lnkd_meta_save_chkbx" => $box("lnkd_meta_save_chkbx"),
            "twt_meta_save" => $text("twt_meta_save"),
            "twt_meta_save_chkbx" => $box("twt_meta_save_chkbx"),
        ],
        CLIENT_POST_TYPE => [
            "clientstrip_link" => $text("client_link"),
            "meta_client_target" => $box("meta_client_target"),
        ],
        PARTNER_POST_TYPE => [
            "partnerstrip_link" => $text("partner_link"),
            "meta_partner_target" => $box("meta_partner_target"),
        ],
    ];
}

// Nonce der Metaboxen, gebunden an den bearbeiteten Beitrag - einmal je Seite, auch wenn ein
// Inhaltstyp (Portfolio) zwei Metaboxen hat.
function wallstreet_meta_nonce_field(): void {
    static $printed = false;
    if ($printed) {
        return;
    }
    $printed = true;
    wp_nonce_field("wallstreet_meta_save_" . (int) get_the_ID(), "wallstreet_meta_nonce", false);
}

// Speichert die Felder der Metaboxen. Nur fuer den Beitrag, dessen Formular abgeschickt wurde:
// Der Nonce gehoert zu genau diesem Beitrag, und geschrieben wird nur $post_id des Hooks - nie eine
// Adresse aus dem Formular. Fruehere Versionen schrieben in $_POST["post_ID"] und prueften die Rechte
// am Beitrag des Hooks: Wer einen eigenen Beitrag (z. B. per Mehrfachaktion "In den Papierkorb")
// speicherte, konnte so die Felder fremder Beitraege ueberschreiben.
// Ohne Metabox im Formular (Schnellbearbeitung, REST, Papierkorb, Import) bleibt alles, wie es ist.
function wallstreet_meta_save($post_id) {
    $post_id = (int) $post_id;
    if ((defined("DOING_AUTOSAVE") && DOING_AUTOSAVE) || wp_is_post_autosave($post_id) || wp_is_post_revision($post_id)) {
        return;
    }
    $nonce = isset($_POST["wallstreet_meta_nonce"]) && is_string($_POST["wallstreet_meta_nonce"]) ? sanitize_key(wp_unslash($_POST["wallstreet_meta_nonce"])) : "";
    if ($nonce === "" || !wp_verify_nonce($nonce, "wallstreet_meta_save_" . $post_id) || !current_user_can("edit_post", $post_id)) {
        return;
    }
    foreach (wallstreet_meta_fields()[get_post_type($post_id)] ?? [] as $meta_key => [$field, $kind]) {
        $sent = isset($_POST[$field]) && is_string($_POST[$field]);
        // Textfelder schickt das Formular immer mit - fehlt eines, bleibt der Wert stehen. Ein nicht
        // angehaktes Kaestchen schickt der Browser nie: Dann ist es aus.
        if (!$sent && $kind !== "box") {
            continue;
        }
        $value = $sent ? sanitize_text_field(wp_unslash($_POST[$field])) : "";
        // Farben nur als Hex-Wert ("#rgb", "#rrggbb"); alles andere, auch "Leeren" im Farbwaehler, heisst: keine Farbe
        if ($kind === "color") {
            $value = (string) sanitize_hex_color($value);
        }
        update_post_meta($post_id, $meta_key, $value);
    }
}

// Farbfelder der Metaboxen (class "djs-color-field"): der Farbwaehler von WordPress, wie im Customizer
// des Themes. Nur beim Bearbeiten eines Services, dem einzigen Typ mit Farbfeld.
add_action("admin_enqueue_scripts", function (string $hook): void {
    $screen = function_exists("get_current_screen") ? get_current_screen() : null;
    if (!in_array($hook, ["post.php", "post-new.php"], true) || !$screen || $screen->post_type !== SERVICE_POST_TYPE) {
        return;
    }
    $js = "js/admin/color-fields.js";
    wp_enqueue_style("wp-color-picker");
    wp_enqueue_script("djs-color-fields", DJS_POSTTYPE_PLUGIN_ASSETS_PATH_URI . $js, ["wp-color-picker"], (string) @filemtime(DJS_POSTTYPE_PLUGIN_ASSETS_PATH . $js), true);
}); ?>
