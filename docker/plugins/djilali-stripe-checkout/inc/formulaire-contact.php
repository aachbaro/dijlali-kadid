<?php
defined('ABSPATH') || exit;
add_action('wp_enqueue_scripts', function () {
    $page=get_queried_object();
    if (!$page instanceof WP_Post || !has_shortcode($page->post_content,'djilali_formulaire_contact')) return;
    $racine=dirname(__DIR__);$plugin=$racine.'/djilali-stripe-checkout.php';
    wp_enqueue_style('djilali-formulaire-contact',plugins_url('assets/formulaire-prestation.css',$plugin),[],(string)filemtime($racine.'/assets/formulaire-prestation.css'));
    wp_enqueue_script('djilali-formulaire-contact',plugins_url('assets/formulaire-contact.js',$plugin),[],(string)filemtime($racine.'/assets/formulaire-contact.js'),true);
});
add_shortcode('djilali_formulaire_contact',function(){
    $anglais=function_exists('pll_current_language')&&pll_current_language()==='en';
    $t=static fn($fr,$en)=>$anglais?$en:$fr;
    ob_start(); ?>
    <form id="djilali-contact-form" class="djilali-formulaire" data-url="<?php echo esc_url(rest_url('djilali/v1/contact')); ?>">
        <div class="djilali-formulaire__piege" aria-hidden="true"><label>Website<input name="website" type="text" tabindex="-1" autocomplete="off"></label></div>
        <div class="djilali-formulaire__champ"><label for="dcf-name"><?php echo esc_html($t('Votre nom','Your name')); ?> <span aria-hidden="true">*</span></label><input id="dcf-name" name="name" autocomplete="name" required maxlength="120"></div>
        <div class="djilali-formulaire__champ"><label for="dcf-email">Email <span aria-hidden="true">*</span></label><input id="dcf-email" name="email" type="email" autocomplete="email" required maxlength="254"></div>
        <div class="djilali-formulaire__champ"><label for="dcf-subject"><?php echo esc_html($t('Sujet','Subject')); ?></label><input id="dcf-subject" name="subject" maxlength="200"></div>
        <div class="djilali-formulaire__champ"><label for="dcf-message">Message <span aria-hidden="true">*</span></label><textarea id="dcf-message" name="message" rows="6" required maxlength="10000"></textarea></div>
        <div id="djilali-contact-msg" class="djilali-formulaire__message" role="status" aria-live="polite" hidden></div>
        <button type="submit" id="dcf-submit"><?php echo esc_html($t('Envoyer le message','Send message')); ?></button>
    </form>
    <?php return ob_get_clean();
});
