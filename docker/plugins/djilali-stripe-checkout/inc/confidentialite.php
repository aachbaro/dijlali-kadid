<?php
defined('ABSPATH') || exit;
add_action('init', function () {
    if (!wp_next_scheduled('djilali_entretien_messages')) wp_schedule_event(time()+DAY_IN_SECONDS,'daily','djilali_entretien_messages');
});
add_action('djilali_entretien_messages', function () {
    $ids=get_posts(['post_type'=>'djs_message','post_status'=>'publish','posts_per_page'=>100,'fields'=>'ids','date_query'=>[['before'=>gmdate('Y-m-d H:i:s',time()-YEAR_IN_SECONDS),'column'=>'post_date_gmt']]]);
    foreach($ids as $id)wp_trash_post($id);
});
add_action('wp_footer', function () {
    $en=function_exists('pll_current_language')&&pll_current_language()==='en';
    $liens=$en?['/en/legal-notice/'=>'Legal notice','/en/privacy-policy/'=>'Privacy policy','/en/cookie-policy/'=>'Cookies']:['/mentions-legales/'=>'Mentions légales','/politique-confidentialite/'=>'Confidentialité','/politique-cookies/'=>'Cookies'];
    echo '<nav class="djilali-liens-legaux" aria-label="'.esc_attr($en?'Legal information':'Informations légales').'" style="display:flex;justify-content:center;gap:1.4rem;flex-wrap:wrap;padding:1rem;font-size:.85rem;border-top:1px solid #e5e5e5">';
    foreach($liens as $chemin=>$libelle)echo '<a href="'.esc_url(home_url($chemin)).'">'.esc_html($libelle).'</a>';
    echo '</nav>';
});
