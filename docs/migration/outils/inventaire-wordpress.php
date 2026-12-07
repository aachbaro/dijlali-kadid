<?php
if(!defined('WP_CLI')||!WP_CLI)exit;
global $wpdb;
$types=$wpdb->get_results("SELECT post_type, post_status, COUNT(*) AS nombre FROM {$wpdb->posts} GROUP BY post_type, post_status ORDER BY post_type,post_status",ARRAY_A);
$meta=$wpdb->get_results("SELECT pm.meta_key,COUNT(*) AS nombre FROM {$wpdb->postmeta} pm JOIN {$wpdb->posts} p ON p.ID=pm.post_id WHERE p.post_type IN ('djs_suggestion','djs_apport','djs_message','artwork','product') GROUP BY pm.meta_key ORDER BY pm.meta_key",ARRAY_A);
$tables=$wpdb->get_col('SHOW TABLES');$comptages=[];$schemas=[];
foreach($tables as $table){
 if(!preg_match('/^[a-zA-Z0-9_]+$/D',$table))continue;
 if(str_starts_with($table,$wpdb->prefix.'wc_')||str_starts_with($table,$wpdb->prefix.'amelia')||in_array($table,[$wpdb->users,$wpdb->usermeta,$wpdb->comments,$wpdb->commentmeta,$wpdb->terms,$wpdb->term_taxonomy,$wpdb->term_relationships,$wpdb->prefix.'woocommerce_order_items',$wpdb->prefix.'woocommerce_order_itemmeta'],true)){
  $comptages[$table]=(int)$wpdb->get_var("SELECT COUNT(*) FROM `$table`");
  $schemas[$table]=$wpdb->get_results("SHOW COLUMNS FROM `$table`",ARRAY_A);
 }
}
$public=[];
foreach(get_posts(['post_type'=>'page','post_status'=>'publish','numberposts'=>-1,'suppress_filters'=>true])as $p){$public[]=['id'=>$p->ID,'slug'=>$p->post_name,'url'=>get_permalink($p->ID),'langue'=>function_exists('pll_get_post_language')?pll_get_post_language($p->ID):null,'octets'=>strlen($p->post_content)];}
$produits=['oeuvres'=>0,'prestations'=>0,'variations'=>0,'statuts'=>[],'stock'=>[]];
foreach(wc_get_products(['limit'=>-1,'status'=>['publish','draft','private','pending']])as $p){$service=get_post_meta($p->get_id(),'_service_type',true)==='cultural_service';$produits[$service?'prestations':'oeuvres']++;$s=get_post_meta($p->get_id(),'_artwork_status',true)?:'available';$produits['statuts'][$s]=($produits['statuts'][$s]??0)+1;$stock=$p->get_stock_status();$produits['stock'][$stock]=($produits['stock'][$stock]??0)+1;}
$manquants=0;$originaux=0;$horsuploads=0;
foreach($wpdb->get_col("SELECT ID FROM {$wpdb->posts} WHERE post_type='attachment'")as $id){$f=get_attached_file($id);if(!$f||!is_file($f))$manquants++;else $originaux++;}
$comptes=$wpdb->get_results("SELECT status,COUNT(*) AS nombre FROM {$wpdb->prefix}wc_orders GROUP BY status",ARRAY_A);
$taxonomies=$wpdb->get_results("SELECT taxonomy,COUNT(*) AS nombre FROM {$wpdb->term_taxonomy} GROUP BY taxonomy",ARRAY_A);
echo wp_json_encode(['date'=>(new DateTimeImmutable('now',new DateTimeZone('Europe/Paris')))->format('Y-m-d'),'wordpress'=>get_bloginfo('version'),'types'=>$types,'produits'=>$produits,'medias'=>['originaux_presents'=>$originaux,'fichiers_principaux_absents'=>$manquants],'pages_publiques'=>$public,'meta_cles'=>$meta,'nombre_tables'=>count($tables),'tables'=>$comptages,'schemas'=>$schemas,'commandes_statuts'=>$comptes,'taxonomies'=>$taxonomies],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
