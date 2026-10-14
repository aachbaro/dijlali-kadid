<?php
// Sauvegarder la page et ne modifier que la photo et le premier paragraphe.
$page = get_page_by_path('a-propos');
if (!$page instanceof WP_Post || !function_exists('djs_enregistrer_post')) {
    throw new RuntimeException('Page ou sauvegarde protegee introuvable.');
}
$contenu = $page->post_content;
$ancien = home_url('/wp-content/uploads/2026/06/djilali-kadid-photo.jpg');
$photo = wp_get_attachment_url(413);
if (!$photo || !is_file(get_attached_file(413))) throw new RuntimeException('Portrait valide introuvable.');
if (false === strpos($contenu, $ancien)) {
    echo "Photo deja corrigee : aucune modification.\n";
    return;
}
$intro = strpos($contenu, '<div class="djilali-about-intro">');
$debut = false !== $intro ? strpos($contenu, '<p>', $intro) : false;
$fin = false !== $debut ? strpos($contenu, '</p>', $debut) : false;
if (false === $debut || false === $fin) throw new RuntimeException('Bornes de la biographie introuvables.');
$texte = substr($contenu, $debut + 3, $fin - $debut - 3);
$texte = str_replace(['&nbsp;', "\xc2\xa0"], ' ', $texte);
$texte = preg_replace('/[ \t]+/', ' ', $texte);
$parties = array_values(array_filter(array_map('trim', preg_split('/<br\s*\/?\s*>/i', $texte)), 'strlen'));
if (8 !== count($parties)) throw new RuntimeException('Structure de la biographie modifiee.');
$paragraphes = [implode(' ', array_slice($parties, 0, 3)), $parties[3], implode(' ', array_slice($parties, 4, 2)), implode(' ', array_slice($parties, 6, 2))];
$replacement = '<p>' . implode("</p>\n        <p>", $paragraphes) . '</p>';
$nouveau = substr_replace($contenu, $replacement, $debut, $fin + 4 - $debut);
$nouveau = str_replace('src="' . $ancien . '"', 'src="' . esc_url($photo) . '" width="200" height="200"', $nouveau);
if (defined('DJILALI_REPARATION_SIMULATION') && DJILALI_REPARATION_SIMULATION) {
    file_put_contents('/tmp/djilali-about-preview.html', $nouveau);
    echo "Simulation valide : portrait restaure et huit passages regroupes en quatre paragraphes.\n";
    return;
}
$sauvegarde = '/tmp/djilali-about-' . $page->ID . '.avant-biographie-' . date('Ymd-His') . '.html';
if (false === file_put_contents($sauvegarde, $contenu)) throw new RuntimeException('Sauvegarde impossible.');
$resultat = djs_enregistrer_post(['ID'=>$page->ID, 'post_content'=>wp_slash($nouveau)]);
if (is_wp_error($resultat)) throw new RuntimeException($resultat->get_error_message());
if (get_post($page->ID)->post_content !== $nouveau) throw new RuntimeException('Contenu sauvegarde different du contenu attendu.');
echo "Biographie corrigee. Sauvegarde : $sauvegarde\n";
