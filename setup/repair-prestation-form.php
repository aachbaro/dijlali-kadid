<?php
// Execution via wp eval-file, avec sauvegarde du contenu avant modification.
$page = get_page_by_path('prestations');
if (!$page instanceof WP_Post) throw new RuntimeException('Page Prestations introuvable.');
$contenu = $page->post_content;
if (has_shortcode($contenu, 'djilali_formulaire_prestation')) {
    echo "Formulaire deja repare.\n";
    return;
}
if (!function_exists('djs_enregistrer_post') || !shortcode_exists('djilali_formulaire_prestation')) {
    throw new RuntimeException('Les modules de sauvegarde et de formulaire doivent etre actifs.');
}
$section = strpos($contenu, 'id="demande-prestation"');
$debut = false !== $section ? strpos($contenu, '        <div style="margin-bottom:1.4rem">', $section) : false;
$fin = false !== $debut ? strpos($contenu, '</section>', $debut) : false;
if (false === $debut || false === $fin) throw new RuntimeException('Bornes du formulaire introuvables.');
$fragment = substr($contenu, $debut, $fin - $debut);
if (false === strpos($fragment, 'djilali-prestation-form') || false === strpos($fragment, '(function(){')) {
    throw new RuntimeException('Le contenu a change : intervention manuelle necessaire.');
}
if (defined('DJILALI_REPARATION_SIMULATION') && DJILALI_REPARATION_SIMULATION) {
    echo 'Simulation valide : remplacement de ' . strlen($fragment) . " octets du formulaire uniquement.\n";
    return;
}
$sauvegarde = '/tmp/djilali-prestations-' . $page->ID . '.avant-formulaire-' . date('Ymd-His') . '.html';
if (false === file_put_contents($sauvegarde, $contenu)) throw new RuntimeException('Sauvegarde impossible.');
$nouveau = substr_replace($contenu, "[djilali_formulaire_prestation]\n", $debut, $fin - $debut);
$resultat = djs_enregistrer_post(['ID'=>$page->ID, 'post_content'=>wp_slash($nouveau)]);
if (is_wp_error($resultat)) throw new RuntimeException($resultat->get_error_message());
if (get_post($page->ID)->post_content !== $nouveau) throw new RuntimeException('Contenu sauvegarde different du contenu attendu.');
echo "Formulaire repare. Sauvegarde : $sauvegarde\n";
