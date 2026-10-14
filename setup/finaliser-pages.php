<?php
// Execute seulement en ligne de commande, apres deploiement des modules.
if (!defined('WP_CLI') || !WP_CLI) exit;
if (!function_exists('djs_enregistrer_post')) throw new RuntimeException('Ecriture protegee indisponible');
$dossier='/tmp/djilali-finalisation-content';
$sauvegarde=[];
$pages=['mentions-legales'=>17,'politique-confidentialite'=>156,'politique-cookies'=>157,'cgv'=>155,'legal-notice'=>18,'about'=>20,'contact-en'=>260,'services'=>259,'accueil-english'=>175,'gallery'=>24];
foreach($pages as $nom=>$id){
    $page=get_post($id);
    if (!$page || $page->post_name!==$nom) throw new RuntimeException('Page inattendue: '.$nom);
    $sauvegarde[$id]=['titre'=>$page->post_title,'contenu'=>$page->post_content];
}
$contact=get_post(16);$contenu=$contact->post_content;
$debut=strpos($contenu,'<form id="djilali-contact-form"');
if ($debut===false) throw new RuntimeException('Formulaire de contact introuvable');
$fin=strpos($contenu,'</form>',$debut);
if ($fin===false) throw new RuntimeException('Formulaire incomplet');
$contenu=substr_replace($contenu,'[djilali_formulaire_contact]',$debut,$fin+7-$debut);
$contenu=preg_replace_callback('~<script\b[^>]*>.*?</script>~si',static fn($m)=>str_contains($m[0],'djilali-contact-form')?'':$m[0],$contenu);
$sauvegarde[16]=['titre'=>$contact->post_title,'contenu'=>$contact->post_content];
file_put_contents('/tmp/djilali-pages-avant-finalisation.json',wp_json_encode($sauvegarde,JSON_UNESCAPED_UNICODE));
chmod('/tmp/djilali-pages-avant-finalisation.json',0600);
foreach($pages as $nom=>$id){
    $texte=file_get_contents($dossier.'/'.$nom.'.html');
    if (!$texte) throw new RuntimeException('Contenu manquant');
    $r=djs_enregistrer_post(['ID'=>$id,'post_content'=>wp_slash($texte)]);
    if(is_wp_error($r))throw new RuntimeException($r->get_error_message());
}
djs_enregistrer_post(['ID'=>16,'post_content'=>wp_slash($contenu)]);
foreach(['privacy-policy'=>['Privacy policy',156],'cookie-policy'=>['Cookie policy',157]] as $nom=>[$titre,$fr]){
    $page=get_page_by_path($nom);
    $nouveau=$page?$page->ID:wp_insert_post(['post_type'=>'page','post_status'=>'publish','post_name'=>$nom,'post_title'=>$titre],true);
    if(is_wp_error($nouveau))throw new RuntimeException($nouveau->get_error_message());
    $id=djs_enregistrer_post(['ID'=>$nouveau,'post_content'=>wp_slash(file_get_contents($dossier.'/'.$nom.'.html'))]);
    if(is_wp_error($id))throw new RuntimeException($id->get_error_message());
    pll_set_post_language($id,'en');pll_save_post_translations(['fr'=>$fr,'en'=>$id]);
}
update_option('wp_page_for_privacy_policy',156);
$cookies=get_option('cookie_notice_options',[]);
$cookies['message_text']='Ce site utilise des cookies nécessaires à son fonctionnement. Consultez notre politique de cookies pour en savoir plus.';
$cookies['accept_text']='Compris';$cookies['refuse_opt']=false;
update_option('cookie_notice_options',$cookies);
flush_rewrite_rules(false);
echo "Pages et formulaires finalises.\n";
