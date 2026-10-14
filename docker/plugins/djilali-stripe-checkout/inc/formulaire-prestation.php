<?php
defined('ABSPATH') || exit;

// Le contenu d'une page editable ne doit pas porter des balises form/input/script.
add_action('wp_enqueue_scripts', function () {
    $page = get_queried_object();
    if (!$page instanceof WP_Post || !has_shortcode($page->post_content, 'djilali_formulaire_prestation')) return;
    $racine = dirname(__DIR__);
    $plugin = $racine . '/djilali-stripe-checkout.php';
    wp_enqueue_style('djilali-formulaire-prestation', plugins_url('assets/formulaire-prestation.css', $plugin), [], (string) filemtime($racine . '/assets/formulaire-prestation.css'));
    wp_enqueue_script('djilali-formulaire-prestation', plugins_url('assets/formulaire-prestation.js', $plugin), [], (string) filemtime($racine . '/assets/formulaire-prestation.js'), true);
});

add_shortcode('djilali_formulaire_prestation', function () {
    $anglais=function_exists('pll_current_language') && pll_current_language()==='en';
    $t=static fn($fr,$en)=>$anglais?$en:$fr;
    ob_start();
    ?>
    <form id="djilali-prestation-form" class="djilali-formulaire" data-url="<?php echo esc_url(rest_url('djilali/v1/prestation')); ?>">
        <div class="djilali-formulaire__piege" aria-hidden="true"><label>Votre site web<input name="website" type="text" tabindex="-1" autocomplete="off"></label></div>
        <fieldset>
            <legend><?php echo esc_html($t('Prestation souhaitée','Requested service')); ?> <span aria-hidden="true">*</span></legend>
            <?php foreach (['Chansons françaises et arabo-orientales', 'Poésie sonore', 'Portraits, cinéma, littérature, chanson', 'Autre / Projet sur mesure'] as $prestation) : ?>
                <label class="djilali-formulaire__choix"><input type="radio" name="prestation" value="<?php echo esc_attr($prestation); ?>" required> <?php echo esc_html($anglais ? (['Chansons françaises et arabo-orientales'=>'French and Arabic songs','Poésie sonore'=>'Sound poetry','Portraits, cinéma, littérature, chanson'=>'Portraits, cinema, literature and song','Autre / Projet sur mesure'=>'Other / Custom project'][$prestation]) : $prestation); ?></label>
            <?php endforeach; ?>
        </fieldset>
        <div class="djilali-formulaire__ligne">
            <div><label for="dp-dates"><?php echo esc_html($t('Dates souhaitées','Preferred dates')); ?></label><input id="dp-dates" name="dates" type="text" placeholder="<?php echo esc_html($t('Vos dates ou votre période souhaitée','Preferred dates or period')); ?>"></div>
            <div><label for="dp-people"><?php echo esc_html($t('Nombre de personnes','Number of guests')); ?></label><input id="dp-people" name="people" type="number" min="1" step="1"></div>
        </div>
        <div class="djilali-formulaire__champ"><label for="dp-description"><?php echo esc_html($t('Description du projet','Project description')); ?> <span aria-hidden="true">*</span></label><textarea id="dp-description" name="description" rows="5" required></textarea></div>
        <div class="djilali-formulaire__ligne">
            <div><label for="dp-name"><?php echo esc_html($t('Votre nom','Your name')); ?> <span aria-hidden="true">*</span></label><input id="dp-name" name="name" type="text" autocomplete="name" required></div>
            <div><label for="dp-email">Email <span aria-hidden="true">*</span></label><input id="dp-email" name="email" type="email" autocomplete="email" required></div>
        </div>
        <div id="djilali-prestation-msg" class="djilali-formulaire__message" role="status" aria-live="polite" hidden></div>
        <button type="submit" id="dp-submit"><?php echo esc_html($t('Envoyer ma demande','Send request')); ?></button>
    </form>
    <?php
    return ob_get_clean();
});
