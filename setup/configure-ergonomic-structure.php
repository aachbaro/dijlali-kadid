<?php
/**
 * Simplifie l'architecture publique sans supprimer de contenu.
 * Usage : wp eval-file setup/configure-ergonomic-structure.php
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit( 1 );
}

function galerie_ux_log( string $message ): void {
    echo "  - {$message}\n";
}

function galerie_ux_page( string $slug ): ?WP_Post {
    $posts = get_posts( [
        'name'             => $slug,
        'post_type'        => 'page',
        'post_status'      => [ 'publish', 'draft', 'pending', 'private' ],
        'posts_per_page'   => 1,
        'suppress_filters' => false,
    ] );

    return isset( $posts[0] ) && $posts[0] instanceof WP_Post ? $posts[0] : null;
}

function galerie_ux_draft( string $slug ): void {
    $page = galerie_ux_page( $slug );
    if ( ! $page || 'draft' === $page->post_status ) {
        return;
    }

    wp_update_post( [ 'ID' => $page->ID, 'post_status' => 'draft' ] );
    galerie_ux_log( "Page conservee en brouillon : {$page->post_title}" );
}

function galerie_ux_rebuild_menu( string $name, array $items ): void {
    $menu = wp_get_nav_menu_object( $name );
    if ( ! $menu || is_wp_error( $menu ) ) {
        galerie_ux_log( "Menu introuvable : {$name}" );
        return;
    }

    foreach ( wp_get_nav_menu_items( $menu->term_id ) ?: [] as $item ) {
        wp_delete_post( (int) $item->ID, true );
    }

    foreach ( $items as $slug => $label ) {
        $page = galerie_ux_page( $slug );
        if ( ! $page ) {
            continue;
        }

        wp_update_nav_menu_item( $menu->term_id, 0, [
            'menu-item-title'     => $label,
            'menu-item-object-id' => $page->ID,
            'menu-item-object'    => 'page',
            'menu-item-type'      => 'post_type',
            'menu-item-status'    => 'publish',
        ] );
    }

    galerie_ux_log( "Menu simplifie : {$name}" );
}

echo "> Simplification ergonomique\n";

// L'oeuvre de test n'est pas supprimee : elle reste recuperable en brouillon.
$test_product = get_page_by_path( 'test', OBJECT, 'product' );
if ( $test_product instanceof WP_Post && 'publish' === $test_product->post_status ) {
    wp_update_post( [ 'ID' => $test_product->ID, 'post_status' => 'draft' ] );
    galerie_ux_log( "Oeuvre de test retiree de la galerie" );
}

// Anciennes pages, doublons et contenus explicitement fictifs.
foreach ( [
    'cours', 'conferences', 'coaching-artistique', 'commande-personnalisee',
    'redaction-culturelle', 'collaborations', 'contact-2', 'blog-2', 'shop-2',
    'home', 'page-d-exemple', 'conditions-generales-de-vente',
] as $slug ) {
    galerie_ux_draft( $slug );
}

// La page A propos conserve les informations reelles mais masque les sections
// encore marquees "a completer" ou "prochainement".
$about = galerie_ux_page( 'a-propos' );
if ( $about ) {
    $content = (string) $about->post_content;
    $content = preg_replace(
        '#<h2>Expositions.*?<div class="djilali-about-cta">#su',
        '<div class="djilali-about-cta">',
        $content
    );
    wp_update_post( [ 'ID' => $about->ID, 'post_content' => $content ] );
    galerie_ux_log( "A propos nettoye des informations non confirmees" );
}

// Prestations devient l'unique point d'entree pour prestations et collaborations.
$services = galerie_ux_page( 'prestations' );
if ( $services ) {
    $content = (string) $services->post_content;
    $content = preg_replace(
        '#<section class="mvp-section mvp-section--intro">.*?</section>#su',
        '<section class="mvp-section mvp-section--intro"><p class="mvp-kicker">Prestations</p><h1>Prestations artistiques</h1><p>Djilali Kadid propose des interventions vocales, poetiques et artistiques adaptees a chaque projet. Consultez les trois formats ci-dessous ou presentez une collaboration sur mesure.</p></section>',
        $content,
        1
    );
    if ( false === strpos( $content, 'mvp-collaboration-note' ) ) {
        $note = '<section class="mvp-section mvp-collaboration-note"><div class="mvp-split"><div><p class="mvp-kicker">Projets sur mesure</p><h2>Collaborations</h2></div><div><p>Galeries, institutions, festivals et partenaires culturels peuvent proposer une exposition, une residence, une commande ou un projet commun.</p><p><a class="button mvp-page-button" href="#demande-prestation">Presenter un projet</a></p></div></div></section>';
        $content = str_replace( '<section class="mvp-section" id="demande-prestation"', $note . '<section class="mvp-section" id="demande-prestation"', $content );
    }
    wp_update_post( [ 'ID' => $services->ID, 'post_content' => $content ] );
    galerie_ux_log( "Collaborations regroupees avec les prestations" );
}

// Contact reste un formulaire universel, sans information provisoire.
$contact = galerie_ux_page( 'contact' );
if ( $contact ) {
    $content = str_replace(
        [
            'Une question sur une œuvre, une commande personnalisée, une réservation ou une collaboration ?',
            'Modalités à préciser<br>Sur demande',
        ],
        [
            'Une question sur une œuvre, un achat, une prestation ou une collaboration ?',
            'Sur rendez-vous',
        ],
        (string) $contact->post_content
    );
    wp_update_post( [ 'ID' => $contact->ID, 'post_content' => $content ] );
    galerie_ux_log( "Contact simplifie" );
}

// La home garde un apercu court. Le Journal apparait automatiquement au premier article.
$home_id = (int) get_option( 'page_on_front' );
$home    = $home_id ? get_post( $home_id ) : null;
if ( $home instanceof WP_Post ) {
    $content = preg_replace(
        '#<section class="mvp-section">\s*<div class="mvp-section__head">\s*<div>\s*<p class="mvp-kicker">Journal</p>.*?</section>#su',
        '[galerie_journal_if_posts]',
        (string) $home->post_content,
        1
    );
    if ( false === strpos( $content, '[galerie_journal_if_posts]' ) ) {
        $content .= "\n[galerie_journal_if_posts]";
    }
    wp_update_post( [ 'ID' => $home->ID, 'post_content' => $content ] );
    galerie_ux_log( "Journal conditionnel active sur l'accueil" );
}

galerie_ux_rebuild_menu( 'Menu principal', [
    'galerie' => 'Galerie', 'prestations' => 'Prestations', 'a-propos' => 'À propos',
    'blog' => 'Journal', 'contact' => 'Contact',
] );
galerie_ux_rebuild_menu( 'Menu principal (EN)', [
    'gallery' => 'Gallery', 'services' => 'Services', 'about' => 'About',
    'blog-en' => 'Journal', 'contact-en' => 'Contact',
] );

flush_rewrite_rules();
galerie_ux_log( 'Termine' );
