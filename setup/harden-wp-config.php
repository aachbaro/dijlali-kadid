<?php
// Ne jamais afficher le contenu de cette configuration ni les valeurs de ses secrets.
$path = '/var/www/html/wp-config.php';
$source = file_get_contents($path);
$nouveau = preg_replace('/define\s*\(\s*([\'\"])WP_DEBUG\1\s*,\s*[^;]+;/', "define('WP_DEBUG', false);", $source, 1, $nombre);
if ($nombre !== 1) throw new RuntimeException('Definition WP_DEBUG introuvable.');
if (preg_match('/define\s*\(\s*([\'\"])WP_DEBUG_DISPLAY\1\s*,\s*[^;]+;/', $nouveau)) {
    $nouveau = preg_replace('/define\s*\(\s*([\'\"])WP_DEBUG_DISPLAY\1\s*,\s*[^;]+;/', "define('WP_DEBUG_DISPLAY', false);", $nouveau, 1);
} else {
    $nouveau = str_replace("define('WP_DEBUG', false);", "define('WP_DEBUG', false);\ndefine('WP_DEBUG_DISPLAY', false);", $nouveau);
}
$stage = '/tmp/djilali-wp-config-securise.php';
file_put_contents($stage, $nouveau);
chmod($stage, 0600);
echo "Configuration preparee sans affichage des secrets.\n";
