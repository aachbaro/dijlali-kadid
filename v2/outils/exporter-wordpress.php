<?php
if (!defined('WP_CLI') || !WP_CLI) exit;
if (wp_get_environment_type() !== 'staging') throw new RuntimeException('Exporter uniquement depuis la copie isolee.');
$destination = $args[0] ?? '';
if ($destination !== '/export' || !is_dir($destination) || file_exists($destination.'/manifest.json')) throw new RuntimeException('Destination privee neuve requise.');
global $wpdb;
$flux=fopen($destination.'/records.jsonl','xb');$comptes=[];
$ecrire=static function($type,$id,$donnees)use($flux,&$comptes){
    $ligne=wp_json_encode(['type'=>$type,'id'=>(string)$id,'data'=>$donnees],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
    fwrite($flux,$ligne."\n");$comptes[$type]=($comptes[$type]??0)+1;
};
$nettoyer=function($valeur)use(&$nettoyer){
    if(is_array($valeur)){foreach($valeur as $k=>$v){if(preg_match('/password|passwd|secret|token|api.?key|authorization|webhook|salt|private.?key|user_activation_key/i',(string)$k))unset($valeur[$k]);else $valeur[$k]=$nettoyer($v);}return $valeur;}
    if(is_string($valeur)&&in_array(substr(trim($valeur),0,1),['{','['],true)){$j=json_decode($valeur,true);if(is_array($j))return $nettoyer($j);}
    return $valeur;
};
$chemin=static fn($id)=>wp_parse_url(get_permalink($id),PHP_URL_PATH)?:'';
$types=['product','product_variation','artwork','page','post','attachment','djs_message','djs_suggestion','djs_apport','nav_menu_item','revision','shop_order','shop_order_refund'];
$ids=$wpdb->get_col("SELECT ID FROM {$wpdb->posts} WHERE post_type IN ('".implode("','",$types)."') ORDER BY ID");
foreach($ids as $id){
    $p=get_post($id);
    $brut=$nettoyer((array)$p);$meta=$wpdb->get_results($wpdb->prepare("SELECT meta_key,meta_value FROM {$wpdb->postmeta} WHERE post_id=%d ORDER BY meta_id",$id),ARRAY_A);
    $groupe=[];foreach($meta as $m)if(!preg_match('/password|secret|token|api.?key|authorization|salt/i',$m['meta_key']))$groupe[$m['meta_key']][]=$m['meta_value'];
    $d=['post'=>$brut,'meta'=>$groupe,'langue'=>function_exists('pll_get_post_language')?(pll_get_post_language($id)?:''):'',
        'traductions'=>function_exists('pll_get_post_translations')?pll_get_post_translations($id):[],
        'chemin'=>$p->post_status==='publish'?$chemin($id):'','termes'=>[]];
    $termes=wp_get_object_terms($id,get_object_taxonomies($p->post_type));
    if(!is_wp_error($termes))$d['termes']=array_map(static fn($t)=>(int)$t->term_taxonomy_id,$termes);
    if($p->post_type==='attachment'){
        $rel=get_post_meta($id,'_wp_attached_file',true);$m=get_post_meta($id,'_wp_attachment_metadata',true);$fichiers=$rel?['files/'.$rel]:[];
        if(is_array($m)){
            foreach(($m['sizes']??[])as $taille)if(!empty($taille['file']))$fichiers[]='files/'.(dirname($rel)==='.'?'':dirname($rel).'/').$taille['file'];
            if(!empty($m['original_image']))$fichiers[]='files/'.(dirname($rel)==='.'?'':dirname($rel).'/').$m['original_image'];
        }
        $d['media']=['path'=>$rel?'files/'.$rel:'','files'=>array_values(array_unique($fichiers)),'alt'=>(string)get_post_meta($id,'_wp_attachment_image_alt',true)];
    }
    if($p->post_type==='product'){
        $produit=wc_get_product($id);
        $d['catalogue']=['nature'=>get_post_meta($id,'_service_type',true)==='cultural_service'?'prestation':'oeuvre',
          'prix'=>$produit->get_price()===''?null:$produit->get_price(),'devise'=>get_woocommerce_currency(),
          'stock_gere'=>$produit->get_manage_stock(),'quantite'=>$produit->get_stock_quantity(),
          'etat_stock'=>$produit->get_stock_status(),'etat_oeuvre'=>get_post_meta($id,'_artwork_status',true)?:'available',
          'exposition_seule'=>get_post_meta($id,'_exhibition_only',true)==='yes'];
    }
    $ecrire($p->post_type,$id,$d);
}
foreach($wpdb->get_results("SELECT tt.*,t.name,t.slug,t.term_group FROM {$wpdb->term_taxonomy} tt JOIN {$wpdb->terms} t USING(term_id) ORDER BY term_taxonomy_id",ARRAY_A)as $t)$ecrire('terme',$t['term_taxonomy_id'],$t);
foreach(['djs_textes_theme','djs_journal_textes','galerie_legacy_redirects','polylang','theme_mods_kadence','kadence_theme_options','page_on_front','show_on_front','woocommerce_shop_page_id','rank-math-options-titles','rank-math-options-general']as $nom){
    $v=get_option($nom,null);if($v!==null)$ecrire('option',$nom,$nettoyer($v));
}
foreach($wpdb->get_results("SELECT ID,user_login,user_email,display_name,user_registered FROM {$wpdb->users} ORDER BY ID",ARRAY_A)as $u){
    $u['roles']=(new WP_User($u['ID']))->roles;$ecrire('compte',$u['ID'],$u);
}
$tables=$wpdb->get_col('SHOW TABLES');
foreach($tables as $table){
    $court=substr($table,strlen($wpdb->prefix));
    $retenu=str_starts_with($court,'amelia_') || in_array($court,[
       'wc_orders','wc_orders_meta','wc_order_addresses','wc_order_operational_data','woocommerce_order_items','woocommerce_order_itemmeta',
       'comments','commentmeta','rank_math_redirections','rank_math_redirections_cache'],true);
    if(!$retenu||!preg_match('/^[a-zA-Z0-9_]+$/D',$table)||preg_match('/cache|_log$|sms_history|calendar_sync|mobile_devices|notification_prefs|views$/',$court))continue;
    $colonnes=$wpdb->get_results("SHOW COLUMNS FROM `$table`",ARRAY_A);
    $primaires=array_column(array_filter($colonnes,static fn($c)=>$c['Key']==='PRI'),'Field');
    $lignes=$wpdb->get_results("SELECT * FROM `$table`",ARRAY_A);
    foreach($lignes as $ligne){
        // Les configurations opaques restent dans l'archive chiffree, pas dans les donnees V2 actives.
        foreach(['settings','actionsCompleted','qrCodes','zoomMeeting','googleCalendar','outlookCalendar','appleCalendar']as $cle)unset($ligne[$cle]);
        $ligne=$nettoyer($ligne);$ident=[];
        foreach($primaires as $cle)$ident[$cle]=$ligne[$cle]??null;
        $ecrire('table:'.$court,$primaires?wp_json_encode($ident):hash('sha256',wp_json_encode($ligne)),$ligne);
    }
}
fclose($flux);
$uploads=wp_upload_dir()['basedir'];$racine=realpath($uploads);$fichiers=[];
$autorisées=['jpg','jpeg','png','gif','webp','avif','svg','pdf','doc','docx','odt','txt','mp3','mp4','wav','ogg','m4a','zip'];
$it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($racine,FilesystemIterator::SKIP_DOTS));
foreach($it as $f){
    if(!$f->isFile()||$f->isLink()||!in_array(strtolower($f->getExtension()),$autorisées,true))continue;
    $reel=realpath($f->getPathname());if(!str_starts_with($reel,$racine.DIRECTORY_SEPARATOR))throw new RuntimeException('Chemin hors uploads.');
    $rel=substr($reel,strlen($racine)+1);$cible=$destination.'/files/'.$rel;
    if(!is_dir(dirname($cible)))mkdir(dirname($cible),0700,true);
    if(!copy($reel,$cible))throw new RuntimeException('Copie de media impossible.');
    chmod($cible,0600);
    $fichiers[]=['path'=>'files/'.$rel,'sha256'=>hash_file('sha256',$cible),'size'=>filesize($cible)];
}
usort($fichiers,static fn($a,$b)=>strcmp($a['path'],$b['path']));ksort($comptes);
$manifeste=['format'=>1,'source_uuid'=>'6aabc21b-0aa6-5946-8e9e-4aed6864d24a','source_url'=>'https://galerie-djilali-kadid.com',
 'wordpress'=>get_bloginfo('version'),'capture'=>'archive_chiffree','counts'=>$comptes,
 'records'=>['path'=>'records.jsonl','sha256'=>hash_file('sha256',$destination.'/records.jsonl')],
 'files'=>$fichiers,'omissions_volontaires'=>['secrets_et_sessions','configurations_opaques_Amelia','caches_et_journaux']];
file_put_contents($destination.'/manifest.json',wp_json_encode($manifeste,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE));
chmod($destination.'/records.jsonl',0600);chmod($destination.'/manifest.json',0600);
echo wp_json_encode(['objets'=>array_sum($comptes),'comptes'=>$comptes,'fichiers'=>count($fichiers)])."\n";
