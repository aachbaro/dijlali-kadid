<?php
defined('ABSPATH') || exit;

// Les formulaires sont publics, mais ne doivent pas devenir un relais d'envoi automatise.
add_filter('rest_pre_dispatch', function ($resultat, $serveur, $requete) {
    if (null !== $resultat || 'POST' !== $requete->get_method()) return $resultat;
    if (!in_array($requete->get_route(), ['/djilali/v1/contact', '/djilali/v1/prestation', '/djilali/v1/collaboration'], true)) return $resultat;
    if (strlen($requete->get_body()) > 24000) return new WP_REST_Response(['success'=>false, 'message'=>'Votre message est trop long.'], 413);
    $origine = $requete->get_header('origin');
    if ($origine && wp_parse_url($origine, PHP_URL_HOST) !== wp_parse_url(home_url(), PHP_URL_HOST)) {
        return new WP_REST_Response(['success'=>false, 'message'=>'Veuillez utiliser le formulaire du site.'], 403);
    }
    if ($requete->get_param('website')) return new WP_REST_Response(['success'=>true, 'message'=>'Votre demande a bien été prise en compte.'], 200);
    foreach (['name'=>120, 'email'=>254, 'subject'=>200, 'org'=>200, 'type'=>120, 'dates'=>200, 'people'=>8, 'message'=>10000, 'description'=>10000, 'prestation'=>200] as $champ=>$maximum) {
        $valeur = $requete->get_param($champ);
        if (null !== $valeur && (!is_scalar($valeur) || strlen((string)$valeur) > $maximum)) {
            return new WP_REST_Response(['success'=>false, 'message'=>'Un champ est trop long ou invalide.'], 400);
        }
    }
    $email = sanitize_email($requete->get_param('email') ?? '');
    $message = $requete->get_param('message') ?: $requete->get_param('description');
    if (!is_email($email) || !$requete->get_param('name') || !$message) return $resultat;
    // Cloudflare renseigne ce champ ; le conteneur WordPress n'est pas expose directement.
    $ip = $_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['REMOTE_ADDR'] ?? 'local';
    if (!filter_var($ip, FILTER_VALIDATE_IP)) $ip = $_SERVER['REMOTE_ADDR'] ?? 'local';
    $compteurs = ['ip'=>[$ip, 10], 'email'=>[strtolower($email), 5]];
    $cles = [];
    foreach ($compteurs as $type=>[$identifiant, $maximum]) {
        $cle = 'djilali_limite_' . $type . '_' . hash_hmac('sha256', $identifiant, wp_salt('auth'));
        $compteur = get_transient($cle) ?: ['nombre'=>0, 'fin'=>time()+HOUR_IN_SECONDS];
        if ($compteur['nombre'] >= $maximum) {
            return new WP_REST_Response(['success'=>false, 'message'=>'Vous avez envoyé plusieurs messages. Merci de réessayer un peu plus tard.'], 429, ['Retry-After'=>(string)max(1, $compteur['fin']-time())]);
        }
        $cles[$cle] = $compteur;
    }
    foreach ($cles as $cle=>$compteur) {
        $compteur['nombre']++;
        set_transient($cle, $compteur, max(1, $compteur['fin']-time()));
    }
    return $resultat;
}, 10, 3);

// Un premier niveau d'information reste visible pres de chaque formulaire.
add_action('wp_footer', function () {
    $en=function_exists('pll_current_language') && pll_current_language()==='en';
    ?>
    <script>
    document.querySelectorAll('#djilali-contact-form, #djilali-prestation-form, #djilali-collaboration-form').forEach(form => {
        if (form.querySelector('.djilali-confidentialite-formulaire')) return;
        const notice = document.createElement('p');
        notice.className = 'djilali-confidentialite-formulaire';
        notice.style.cssText = 'font-size:.85rem;line-height:1.6;margin-top:1rem';
        const link = document.createElement('a');
        link.href = <?php echo wp_json_encode(home_url($en?'/en/privacy-policy/':'/politique-confidentialite/')); ?>;
        link.textContent = <?php echo wp_json_encode($en?'Privacy policy':'Politique de confidentialité'); ?>;
        notice.append(<?php echo wp_json_encode($en?'Your contact details are used to reply to your request. You may ask for their deletion. ':'Vos coordonnées servent à répondre à votre demande. Vous pouvez demander leur suppression. '); ?>, link, '.');
        form.append(notice);
    });
    </script>
    <?php
});
