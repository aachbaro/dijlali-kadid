<?php
if (!defined('WP_CLI') || !WP_CLI) exit;
require_once ABSPATH . 'wp-admin/includes/plugin.php';
$extensions = [];
foreach (get_plugins() as $fichier => $extension) {
    $extensions[$fichier] = ['version' => $extension['Version'], 'active' => is_plugin_active($fichier)];
}
ksort($extensions);
$themes = [];
foreach (wp_get_themes() as $nom => $theme) {
    $themes[$nom] = ['version' => $theme->get('Version'), 'actif' => get_stylesheet() === $nom];
}
ksort($themes);
echo wp_json_encode([
    'date_verification' => (new DateTimeImmutable('now', new DateTimeZone('Europe/Paris')))->format('Y-m-d'),
    'wordpress' => get_bloginfo('version'),
    'extensions' => $extensions,
    'themes' => $themes,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
