<?php
/**
 * client-gestion.php - Gestion simplifiee des medias et des commandes
 * pour le role "Client Galerie". Inclus depuis functions.php.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/* ==========================================================================
   1. DROITS
   ========================================================================== */

/**
 * Le site appartient a Djilali : il peut supprimer et remplacer n'importe
 * quel media, y compris ceux televerses par un autre compte.
 *
 * On passe par map_meta_cap plutot que par delete_others_posts, qui
 * l'autoriserait aussi a supprimer les articles des autres.
 */
add_filter( 'map_meta_cap', function ( array $caps, string $cap, int $user_id, array $args ): array {
    if ( ! in_array( $cap, [ 'delete_post', 'edit_post' ], true ) || empty( $args[0] ) ) {
        return $caps;
    }
    $post = get_post( (int) $args[0] );
    if ( ! $post || 'attachment' !== $post->post_type ) {
        return $caps;
    }
    $user = get_userdata( $user_id );
    if ( ! $user || ! in_array( 'galerie_client', (array) $user->roles, true ) ) {
        return $caps;
    }
    return [ 'upload_files' ];
}, 10, 4 );

/* ==========================================================================
   2. ANALYSE D'USAGE
   ========================================================================== */

function galerie_medias_categories(): array {
    return [
        'oeuvre'     => 'Oeuvres',
        'article'    => 'Articles',
        'page'       => 'Pages du site',
        'reglage'    => 'Apparence',
        'apport'     => 'En attente d integration',
        'libre'      => 'Pas utilisees',
    ];
}

/**
 * Decrit le contenu qui utilise une image.
 *
 * @return array{categorie:string, titre:string, url:string}
 */
function galerie_media_contexte_post( int $post_id ): array {
    $p = get_post( $post_id );
    if ( ! $p ) {
        return [ 'categorie' => 'libre', 'titre' => 'Contenu introuvable', 'url' => '' ];
    }
    $titre = '' !== trim( $p->post_title ) ? $p->post_title : '(sans titre)';
    $url   = 'publish' === $p->post_status ? (string) get_permalink( $p ) : '';

    if ( 'product' === $p->post_type ) {
        /*
         * Les prestations ne sont plus gerees par le client : elles font
         * partie de la structure du site au meme titre qu'une page. Leurs
         * photos sont donc classees avec celles des pages.
         */
        $prestation = 'cultural_service' === get_post_meta( $post_id, '_service_type', true );
        return [
            'categorie' => $prestation ? 'page' : 'oeuvre',
            'titre'     => $prestation ? 'Prestation : ' . $titre : $titre,
            'url'       => $url,
        ];
    }
    if ( 'post' === $p->post_type ) {
        return [ 'categorie' => 'article', 'titre' => $titre, 'url' => $url ];
    }
    return [ 'categorie' => 'page', 'titre' => $titre, 'url' => $url ];
}

/**
 * Toutes les utilisations de chaque image, et non seulement la premiere.
 *
 * Une meme photo peut servir a plusieurs endroits : la remplacer les
 * changerait tous d'un coup, d'ou l'interet de les lister.
 *
 * @return array<int, array<int, array>>
 */
/**
 * Motif reconnaissant l'URL d'un fichier et celles de ses tailles derivees.
 *
 * On compare le chemin complet (annee/mois/nom.ext) et jamais le seul nom :
 * chercher « photo » comme sous-chaine faisait passer pour utilisee toute
 * image dont le nom est un mot courant figurant dans le texte d'une page.
 * A l'inverse, une image citee par URL en dur dans du HTML ecrit a la main
 * est maintenant reconnue, alors qu'elle pouvait passer pour inutilisee.
 */
function galerie_media_motif_fichier( string $relatif ): string {
    $ext = pathinfo( $relatif, PATHINFO_EXTENSION );
    if ( '' === $ext ) {
        return '';
    }
    $sans_ext = substr( $relatif, 0, - ( strlen( $ext ) + 1 ) );

    // WordPress range l'original sous « nom-scaled.ext » mais nomme les
    // vignettes « nom-768x512.ext » : on repart donc du nom nu.
    $racine = preg_replace( '/-(scaled|rotated)$/', '', $sans_ext );

    return '#' . preg_quote( $racine, '#' )
         . '(-scaled|-rotated|-\d+x\d+)?\.'
         . preg_quote( $ext, '#' ) . '#i';
}

function galerie_medias_usages(): array {
    global $wpdb;

    $usages = [];
    $ajoute = function ( int $id, array $u ) use ( &$usages ): void {
        $usages[ $id ][] = $u;
    };

    // Photo principale d'une oeuvre, d'une prestation ou d'un article.
    foreach ( $wpdb->get_results( "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = '_thumbnail_id'" ) as $r ) {
        $c = galerie_media_contexte_post( (int) $r->post_id );
        $ajoute( (int) $r->meta_value, array_merge( $c, [
            'ref'       => 'thumbnail',
            'objet_id'  => (int) $r->post_id,
            'role'      => 'Photo principale',
        ] ) );
    }

    // Galerie d'un produit.
    foreach ( $wpdb->get_results( "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = '_product_image_gallery'" ) as $r ) {
        foreach ( explode( ',', (string) $r->meta_value ) as $i ) {
            if ( '' === trim( $i ) ) {
                continue;
            }
            $c = galerie_media_contexte_post( (int) $r->post_id );
            $ajoute( (int) trim( $i ), array_merge( $c, [
                'ref'      => 'gallery',
                'objet_id' => (int) $r->post_id,
                'role'     => 'Galerie',
            ] ) );
        }
    }

    // Logo, favicon, apparence.
    $options = [ 'site_icon' => 'Icone du site (favicon)', 'site_logo' => 'Logo du site' ];
    foreach ( $options as $opt => $lib ) {
        $v = (int) get_option( $opt );
        if ( $v ) {
            $ajoute( $v, [
                'categorie' => 'reglage',
                'titre'     => $lib,
                'url'       => home_url( '/' ),
                'ref'       => 'option:' . $opt,
                'objet_id'  => 0,
                'role'      => 'Reglage',
            ] );
        }
    }

    // Inseree dans le contenu d'une page, d'un article ou d'une fiche.
    $fichiers = [];
    foreach ( $wpdb->get_results( "SELECT p.ID, m.meta_value AS file FROM {$wpdb->posts} p
        LEFT JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_wp_attached_file'
        WHERE p.post_type = 'attachment'" ) as $a ) {
        $fichiers[ (int) $a->ID ] = (string) $a->file;   // ex. 2026/06/nom.jpg
    }

    $contenus = $wpdb->get_results( "SELECT ID, post_content FROM {$wpdb->posts}
        WHERE post_content != '' AND post_status NOT IN ('trash','auto-draft')
        AND post_type IN ('page','post','product')" );

    foreach ( $fichiers as $id => $base ) {
        foreach ( $contenus as $c ) {
            $hit = false;
            foreach ( [ 'wp-image-' . $id, '"id":' . $id, 'wp-att-' . $id ] as $f ) {
                if ( false !== strpos( $c->post_content, $f ) ) {
                    $hit = true;
                    break;
                }
            }
            if ( ! $hit && '' !== $base ) {
                $motif = galerie_media_motif_fichier( $base );
                if ( '' !== $motif && preg_match( $motif, $c->post_content ) ) {
                    $hit = true;
                }
            }
            if ( $hit ) {
                $ctx = galerie_media_contexte_post( (int) $c->ID );
                $ajoute( $id, array_merge( $ctx, [
                    'ref'      => 'contenu',
                    'objet_id' => (int) $c->ID,
                    'role'     => 'Inseree dans le contenu',
                ] ) );
            }
        }
    }

    // Images systeme : on les marque pour ne jamais les proposer a la suppression.
    foreach ( $fichiers as $id => $base ) {
        if ( empty( $usages[ $id ] ) && '' !== $base && false !== strpos( basename( $base ), 'woocommerce-placeholder' ) ) {
            $ajoute( $id, [
                'categorie' => 'reglage',
                'titre'     => 'Image par defaut de la boutique',
                'url'       => '',
                'ref'       => 'systeme',
                'objet_id'  => 0,
                'role'      => 'Systeme',
            ] );
        }
    }

    // Fichiers deposes depuis « Ce que je veux ajouter ». Ils ne sont pas
    // encore poses sur une page, mais les presenter comme inutilises
    // inviterait a les supprimer par megarde.
    if ( function_exists( 'djs_apport_fichiers_utilises' ) ) {
        foreach ( djs_apport_fichiers_utilises() as $fid => $apport_id ) {
            $cible = djs_apport_cible_info( (string) get_post_meta( $apport_id, '_apport_cible', true ) );
            $ajoute( (int) $fid, [
                'categorie' => 'apport',
                'titre'     => 'A integrer : ' . ( $cible['label'] ?: 'page non precisee' ),
                'url'       => $cible['url'],
                'ref'       => 'apport',
                'objet_id'  => (int) $apport_id,
                'role'      => 'Depose pour un ajout',
            ] );
        }
    }

    return $usages;
}

/* ==========================================================================
   3. REMPLACER UNE IMAGE
   ========================================================================== */

/**
 * Remplace le fichier d'un media en conservant son identifiant.
 *
 * En gardant le meme identifiant, toutes les utilisations suivent
 * automatiquement. Quand l'extension est identique on ecrit par-dessus
 * l'ancien chemin, ce qui evite de reecrire quoi que ce soit.
 *
 * @return array{ok:bool, message:string}
 */
function galerie_media_remplacer( int $attachment_id, array $fichier ): array {
    if ( ! current_user_can( 'upload_files' ) || ! current_user_can( 'edit_post', $attachment_id ) ) {
        return [ 'ok' => false, 'message' => 'Vous n avez pas le droit de modifier cette photo.' ];
    }
    if ( empty( $fichier['tmp_name'] ) || ! empty( $fichier['error'] ) ) {
        return [ 'ok' => false, 'message' => 'Aucun fichier recu.' ];
    }

    $ancien = get_attached_file( $attachment_id );
    if ( ! $ancien ) {
        return [ 'ok' => false, 'message' => 'Photo introuvable.' ];
    }

    $verif = wp_check_filetype_and_ext( $fichier['tmp_name'], $fichier['name'] );
    if ( empty( $verif['type'] ) || 0 !== strpos( (string) $verif['type'], 'image/' ) ) {
        return [ 'ok' => false, 'message' => 'Le fichier doit etre une image.' ];
    }

    require_once ABSPATH . 'wp-admin/includes/image.php';

    $ext_ancienne = strtolower( pathinfo( $ancien, PATHINFO_EXTENSION ) );
    $ext_nouvelle = strtolower( (string) $verif['ext'] );
    $ancienne_url = wp_get_attachment_url( $attachment_id );
    $dir          = dirname( $ancien );

    $meta = wp_get_attachment_metadata( $attachment_id );
    if ( ! empty( $meta['sizes'] ) ) {
        foreach ( $meta['sizes'] as $s ) {
            if ( ! empty( $s['file'] ) && file_exists( $dir . '/' . $s['file'] ) ) {
                @unlink( $dir . '/' . $s['file'] );
            }
        }
    }
    if ( ! empty( $meta['original_image'] ) && file_exists( $dir . '/' . $meta['original_image'] ) ) {
        @unlink( $dir . '/' . $meta['original_image'] );
    }

    if ( $ext_ancienne === $ext_nouvelle ) {
        $cible = $ancien;
    } else {
        $cible = $dir . '/' . wp_unique_filename( $dir, pathinfo( $ancien, PATHINFO_FILENAME ) . '.' . $ext_nouvelle );
        @unlink( $ancien );
    }

    if ( ! @move_uploaded_file( $fichier['tmp_name'], $cible ) && ! @copy( $fichier['tmp_name'], $cible ) ) {
        return [ 'ok' => false, 'message' => 'Impossible d enregistrer le fichier sur le serveur.' ];
    }
    @chmod( $cible, 0644 );

    update_attached_file( $attachment_id, $cible );
    wp_update_post( [ 'ID' => $attachment_id, 'post_mime_type' => $verif['type'] ] );
    wp_update_attachment_metadata( $attachment_id, wp_generate_attachment_metadata( $attachment_id, $cible ) );

    $message = 'Photo remplacee.';
    if ( $ext_ancienne !== $ext_nouvelle ) {
        global $wpdb;
        $nouvelle_url = wp_get_attachment_url( $attachment_id );
        $n            = $wpdb->query( $wpdb->prepare(
            "UPDATE {$wpdb->posts} SET post_content = REPLACE(post_content, %s, %s) WHERE post_content LIKE %s",
            $ancienne_url, $nouvelle_url, '%' . $wpdb->esc_like( $ancienne_url ) . '%'
        ) );
        $message .= sprintf( ' Le format a change, %d contenu(s) mis a jour.', (int) $n );
    }

    clean_post_cache( $attachment_id );
    return [ 'ok' => true, 'message' => $message ];
}

/* ==========================================================================
   4. SEPARER UN USAGE : UNE IMAGE PROPRE A CHAQUE ENDROIT
   ========================================================================== */

/**
 * Duplique une image et rattache la copie a un seul de ses usages.
 *
 * Sans cela, une photo qui sert a deux endroits ne peut pas etre changee
 * a un seul des deux : le remplacement les modifierait tous les deux.
 *
 * @return array{ok:bool, message:string}
 */
function galerie_media_separer_usage( int $attachment_id, string $ref, int $objet_id ): array {
    if ( ! current_user_can( 'upload_files' ) ) {
        return [ 'ok' => false, 'message' => 'Droits insuffisants.' ];
    }

    $source = get_attached_file( $attachment_id );
    if ( ! $source || ! file_exists( $source ) ) {
        return [ 'ok' => false, 'message' => 'Fichier source introuvable.' ];
    }

    require_once ABSPATH . 'wp-admin/includes/image.php';

    $dir     = dirname( $source );
    $nom     = wp_unique_filename( $dir, basename( $source ) );
    $copie   = $dir . '/' . $nom;
    if ( ! @copy( $source, $copie ) ) {
        return [ 'ok' => false, 'message' => 'Copie du fichier impossible.' ];
    }
    @chmod( $copie, 0644 );

    $src = get_post( $attachment_id );
    $new = wp_insert_attachment( [
        'post_mime_type' => $src ? $src->post_mime_type : '',
        'post_title'     => ( $src ? $src->post_title : 'Image' ) . ' (copie)',
        'post_content'   => '',
        'post_status'    => 'inherit',
    ], $copie );

    if ( is_wp_error( $new ) || ! $new ) {
        @unlink( $copie );
        return [ 'ok' => false, 'message' => 'Creation de la copie impossible.' ];
    }
    wp_update_attachment_metadata( $new, wp_generate_attachment_metadata( $new, $copie ) );

    // On rebranche l'usage choisi sur la copie.
    if ( 'thumbnail' === $ref && $objet_id ) {
        set_post_thumbnail( $objet_id, $new );
    } elseif ( 'gallery' === $ref && $objet_id ) {
        $ids = array_filter( array_map( 'trim', explode( ',', (string) get_post_meta( $objet_id, '_product_image_gallery', true ) ) ) );
        $ids = array_map( fn( $i ) => (int) $i === $attachment_id ? (string) $new : $i, $ids );
        update_post_meta( $objet_id, '_product_image_gallery', implode( ',', $ids ) );
    } elseif ( 'contenu' === $ref && $objet_id ) {
        $p = get_post( $objet_id );
        if ( $p ) {
            $ancienne_url = wp_get_attachment_url( $attachment_id );
            $nouvelle_url = wp_get_attachment_url( $new );
            $contenu      = str_replace(
                [ 'wp-image-' . $attachment_id, '"id":' . $attachment_id, $ancienne_url ],
                [ 'wp-image-' . $new, '"id":' . $new, $nouvelle_url ],
                $p->post_content
            );
            wp_update_post( [ 'ID' => $objet_id, 'post_content' => $contenu ] );
        }
    } elseif ( 0 === strpos( $ref, 'option:' ) ) {
        update_option( substr( $ref, 7 ), $new );
    } else {
        wp_delete_attachment( $new, true );
        return [ 'ok' => false, 'message' => 'Type d usage inconnu, rien n a ete modifie.' ];
    }

    return [ 'ok' => true, 'message' => 'Une copie independante a ete creee pour cet emplacement. Vous pouvez maintenant la remplacer sans toucher aux autres.' ];
}

/* ==========================================================================
   5. PAGE : MES PHOTOS
   ========================================================================== */

function galerie_client_medias_page(): void {
    if ( ! current_user_can( 'upload_files' ) ) {
        wp_die( 'Acces refuse.' );
    }

    $avis = [];

    if ( isset( $_POST['galerie_remplacer_media'] ) ) {
        check_admin_referer( 'galerie_medias' );
        $res    = galerie_media_remplacer( absint( $_POST['galerie_remplacer_media'] ), $_FILES['galerie_nouveau_fichier'] ?? [] );
        $avis[] = [ $res['ok'] ? 'success' : 'error', $res['message'] ];
    }

    if ( isset( $_POST['galerie_separer_media'] ) ) {
        check_admin_referer( 'galerie_medias' );
        $res    = galerie_media_separer_usage(
            absint( $_POST['galerie_separer_media'] ),
            sanitize_text_field( wp_unslash( $_POST['galerie_ref'] ?? '' ) ),
            absint( $_POST['galerie_objet'] ?? 0 )
        );
        $avis[] = [ $res['ok'] ? 'success' : 'error', $res['message'] ];
    }

    if ( isset( $_POST['galerie_supprimer_media'] ) ) {
        check_admin_referer( 'galerie_medias' );
        $id = absint( $_POST['galerie_supprimer_media'] );
        if ( $id && current_user_can( 'delete_post', $id ) ) {
            $titre = get_the_title( $id );
            wp_delete_attachment( $id, true );
            $avis[] = [ 'success', sprintf( 'Photo %s supprimee.', $titre ) ];
        } else {
            $avis[] = [ 'error', 'Suppression impossible.' ];
        }
    }

    foreach ( $avis as [ $type, $texte ] ) {
        printf( '<div class="notice notice-%s is-dismissible"><p>%s</p></div>', esc_attr( $type ), esc_html( $texte ) );
    }

    $usages     = galerie_medias_usages();
    $categories = galerie_medias_categories();
    $filtre     = isset( $_GET['cat'] ) ? sanitize_key( wp_unslash( $_GET['cat'] ) ) : 'toutes';

    $atts   = get_posts( [ 'post_type' => 'attachment', 'post_status' => 'inherit', 'posts_per_page' => -1, 'orderby' => 'date', 'order' => 'DESC' ] );
    $compte = array_fill_keys( array_keys( $categories ), 0 );
    foreach ( $atts as $a ) {
        $u = $usages[ $a->ID ] ?? [];
        if ( ! $u ) {
            $compte['libre']++;
            continue;
        }
        foreach ( array_unique( array_column( $u, 'categorie' ) ) as $c ) {
            if ( isset( $compte[ $c ] ) ) {
                $compte[ $c ]++;
            }
        }
    }
    ?>
    <div class="wrap galerie-client-page">
        <h1>Mes photos</h1>
        <?php
        // Les emplacements du site d'abord : c'est la qu'il y a des trous a combler.
        if ( function_exists( 'galerie_client_emplacements_bloc' ) ) {
            galerie_client_emplacements_bloc();
        }
        ?>

        <h2>Toute la bibliotheque</h2>
        <p class="galerie-client-intro">
            Chaque photo indique ou elle sert sur le site.
            <strong>Voir la page</strong> l ouvre dans un nouvel onglet.
            <strong>Remplacer</strong> met une autre image a sa place, partout ou celle-ci apparait.
        </p>

        <ul class="galerie-medias-filtres">
            <li><a class="<?php echo 'toutes' === $filtre ? 'actif' : ''; ?>"
                   href="<?php echo esc_url( admin_url( 'admin.php?page=galerie-medias' ) ); ?>">Toutes <span><?php echo (int) count( $atts ); ?></span></a></li>
            <?php foreach ( $categories as $cle => $lib ) : ?>
                <?php if ( $compte[ $cle ] > 0 ) : ?>
                    <li><a class="<?php echo $filtre === $cle ? 'actif' : ''; ?> <?php echo 'libre' === $cle ? 'libre' : ''; ?>"
                           href="<?php echo esc_url( admin_url( 'admin.php?page=galerie-medias&cat=' . $cle ) ); ?>">
                           <?php echo esc_html( $lib ); ?> <span><?php echo (int) $compte[ $cle ]; ?></span></a></li>
                <?php endif; ?>
            <?php endforeach; ?>
        </ul>

        <div class="galerie-medias-grille">
            <?php
            $affichees = 0;
            foreach ( $atts as $a ) :
                $u = $usages[ $a->ID ] ?? [];
                $cats = $u ? array_unique( array_column( $u, 'categorie' ) ) : [ 'libre' ];
                if ( 'toutes' !== $filtre && ! in_array( $filtre, $cats, true ) ) {
                    continue;
                }
                $affichees++;
                $file    = get_attached_file( $a->ID );
                $ko      = ( $file && file_exists( $file ) ) ? (int) round( filesize( $file ) / 1024 ) : 0;
                $meta    = wp_get_attachment_metadata( $a->ID );
                $img     = wp_get_attachment_image( $a->ID, 'medium' );
                $partage = count( $u ) > 1;
                ?>
                <div class="galerie-media cat-<?php echo esc_attr( $cats[0] ); ?> <?php echo $partage ? 'partagee' : ''; ?>">
                    <div class="galerie-media-vignette">
                        <?php echo $img ? $img : '<span class="galerie-no-image">Pas d apercu</span>'; ?>
                    </div>
                    <div class="galerie-media-infos">
                        <?php if ( ! $u ) : ?>
                            <span class="galerie-media-badge badge-libre">Pas utilisee</span>
                            <strong>Cette photo ne sert nulle part sur le site.</strong>
                        <?php else : ?>
                            <?php if ( $partage ) : ?>
                                <div class="galerie-media-alerte">
                                    Utilisee a <?php echo (int) count( $u ); ?> endroits. La remplacer les changera tous.
                                    Utilisez <strong>Separer</strong> pour donner une image propre a un emplacement.
                                </div>
                            <?php endif; ?>
                            <?php foreach ( $u as $i => $usage ) : ?>
                                <div class="galerie-media-usage">
                                    <span class="galerie-media-badge"><?php echo esc_html( $categories[ $usage['categorie'] ] ?? 'Autre' ); ?></span>
                                    <strong><?php echo esc_html( $usage['role'] . ' : ' . $usage['titre'] ); ?></strong>
                                    <div class="galerie-media-actions">
                                        <?php if ( ! empty( $usage['url'] ) ) : ?>
                                            <a class="button button-small" target="_blank" rel="noopener"
                                               href="<?php echo esc_url( $usage['url'] ); ?>">Voir la page</a>
                                        <?php endif; ?>
                                        <?php if ( $partage && 'systeme' !== $usage['ref'] ) : ?>
                                            <form method="post" style="display:inline;"
                                                  onsubmit="return confirm('Creer une copie de cette image reservee a cet emplacement ?');">
                                                <?php wp_nonce_field( 'galerie_medias' ); ?>
                                                <input type="hidden" name="galerie_ref" value="<?php echo esc_attr( $usage['ref'] ); ?>">
                                                <input type="hidden" name="galerie_objet" value="<?php echo (int) $usage['objet_id']; ?>">
                                                <button type="submit" name="galerie_separer_media" value="<?php echo (int) $a->ID; ?>"
                                                        class="button button-small">Separer</button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>

                        <span class="galerie-media-poids">
                            <?php
                            echo esc_html( basename( (string) $file ) );
                            echo ' - ' . esc_html( number_format_i18n( $ko ) ) . ' Ko';
                            if ( ! empty( $meta['width'] ) ) {
                                echo ' - ' . (int) $meta['width'] . 'x' . (int) $meta['height'];
                            }
                            ?>
                        </span>

                        <div class="galerie-media-actions">
                            <button type="button" class="button button-small galerie-btn-remplacer"
                                    data-cible="remplacer-<?php echo (int) $a->ID; ?>">Remplacer</button>
                            <form method="post" style="display:inline;"
                                  onsubmit="return confirm('Supprimer definitivement cette photo ?');">
                                <?php wp_nonce_field( 'galerie_medias' ); ?>
                                <button type="submit" name="galerie_supprimer_media" value="<?php echo (int) $a->ID; ?>"
                                        class="button button-small galerie-delete-artwork">Supprimer</button>
                            </form>
                        </div>

                        <form method="post" enctype="multipart/form-data" class="galerie-media-remplacement"
                              id="remplacer-<?php echo (int) $a->ID; ?>">
                            <?php wp_nonce_field( 'galerie_medias' ); ?>
                            <input type="file" name="galerie_nouveau_fichier" accept="image/*" required>
                            <button type="submit" name="galerie_remplacer_media" value="<?php echo (int) $a->ID; ?>"
                                    class="button button-primary button-small">Valider le remplacement</button>
                        </form>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <?php if ( 0 === $affichees ) : ?>
            <p>Aucune photo dans cette categorie.</p>
        <?php endif; ?>
    </div>

    <script>
    document.querySelectorAll('.galerie-btn-remplacer').forEach(function (b) {
        b.addEventListener('click', function () {
            var f = document.getElementById(b.dataset.cible);
            if (f) { f.classList.toggle('ouvert'); }
        });
    });
    </script>
    <?php
}

/* ==========================================================================
   6. PAGE : MES COMMANDES
   ========================================================================== */

function galerie_client_commandes_page(): void {
    if ( ! current_user_can( 'read_shop_orders' ) && ! current_user_can( 'edit_shop_orders' ) ) {
        wp_die( 'Acces refuse.' );
    }
    if ( ! function_exists( 'wc_get_orders' ) ) {
        echo '<div class="wrap"><h1>Mes commandes</h1><p>WooCommerce n est pas actif.</p></div>';
        return;
    }

    if ( isset( $_POST['galerie_supprimer_commande'] ) ) {
        check_admin_referer( 'galerie_commandes' );
        $id = absint( $_POST['galerie_supprimer_commande'] );
        $o  = $id ? wc_get_order( $id ) : null;
        if ( $o && current_user_can( 'delete_shop_orders' ) ) {
            $o->delete( true );
            printf( '<div class="notice notice-success is-dismissible"><p>Commande numero %d supprimee.</p></div>', (int) $id );
        } else {
            echo '<div class="notice notice-error is-dismissible"><p>Suppression impossible.</p></div>';
        }
    }

    $commandes = wc_get_orders( [ 'limit' => 100, 'status' => 'any', 'orderby' => 'date', 'order' => 'DESC' ] );
    ?>
    <div class="wrap galerie-client-page">
        <h1>Mes commandes</h1>
        <p class="galerie-client-intro">
            Les ventes realisees sur le site. La suppression est definitive :
            ne l utilisez que pour des commandes d essai.
        </p>

        <?php if ( ! $commandes ) : ?>
            <p><strong>Aucune commande pour le moment.</strong></p>
        <?php else : ?>
            <table class="widefat striped galerie-artworks-table">
                <thead><tr><th>Numero</th><th>Date</th><th>Client</th><th>Etat</th><th>Total</th><th>Actions</th></tr></thead>
                <tbody>
                <?php
                foreach ( $commandes as $o ) :
                    $nom  = trim( $o->get_billing_first_name() . ' ' . $o->get_billing_last_name() );
                    $date = $o->get_date_created();
                    ?>
                    <tr>
                        <td><strong>#<?php echo (int) $o->get_id(); ?></strong></td>
                        <td><?php echo esc_html( $date ? $date->date_i18n( 'd/m/Y H:i' ) : '' ); ?></td>
                        <td>
                            <?php echo esc_html( '' !== $nom ? $nom : 'Client' ); ?><br>
                            <span class="galerie-media-poids"><?php echo esc_html( (string) $o->get_billing_email() ); ?></span>
                        </td>
                        <td><?php echo esc_html( wc_get_order_status_name( $o->get_status() ) ); ?></td>
                        <td><?php echo wp_kses_post( $o->get_formatted_order_total() ); ?></td>
                        <td>
                            <a class="button button-small" href="<?php echo esc_url( $o->get_edit_order_url() ); ?>">Voir le detail</a>
                            <?php if ( current_user_can( 'delete_shop_orders' ) ) : ?>
                                <form method="post" style="display:inline;"
                                      onsubmit="return confirm('Supprimer definitivement cette commande ?');">
                                    <?php wp_nonce_field( 'galerie_commandes' ); ?>
                                    <button type="submit" name="galerie_supprimer_commande" value="<?php echo (int) $o->get_id(); ?>"
                                            class="button button-small galerie-delete-artwork">Supprimer</button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
    <?php
}

/* ==========================================================================
   7. PAGE : MESSAGES RECUS
   ========================================================================== */

function galerie_client_messages_page(): void {
    if ( ! current_user_can( 'edit_posts' ) ) {
        wp_die( 'Acces refuse.' );
    }

    if ( isset( $_POST['galerie_message_action'] ) ) {
        check_admin_referer( 'galerie_messages' );
        $id     = absint( $_POST['galerie_message_id'] ?? 0 );
        $action = sanitize_key( wp_unslash( $_POST['galerie_message_action'] ) );
        $p      = $id ? get_post( $id ) : null;

        if ( $p && 'djs_message' === $p->post_type ) {
            if ( 'supprimer' === $action ) {
                wp_delete_post( $id, true );
                echo '<div class="notice notice-success is-dismissible"><p>Message supprime.</p></div>';
            } elseif ( 'lu' === $action ) {
                update_post_meta( $id, '_msg_lu', '1' );
            } elseif ( 'non_lu' === $action ) {
                update_post_meta( $id, '_msg_lu', '0' );
            }
        }
    }

    $messages = get_posts( [
        'post_type'      => 'djs_message',
        'post_status'    => 'publish',
        'posts_per_page' => 100,
        'orderby'        => 'date',
        'order'          => 'DESC',
    ] );

    $libelles = [ 'contact' => 'Contact', 'prestation' => 'Demande de prestation', 'collaboration' => 'Collaboration' ];
    ?>
    <div class="wrap galerie-client-page">
        <h1>Messages recus</h1>
        <p class="galerie-client-intro">
            Tout ce qui vous a ete envoye depuis les formulaires du site.
            Cliquez sur <strong>Repondre</strong> pour ouvrir votre messagerie avec l adresse deja remplie.
        </p>

        <?php if ( ! $messages ) : ?>
            <p><strong>Aucun message pour le moment.</strong></p>
            <p class="galerie-media-poids">
                Les messages envoyes avant aujourd hui n apparaissent pas ici : le site
                se contentait de les transferer par email sans les conserver.
            </p>
        <?php else : ?>
            <div class="galerie-messages">
                <?php
                foreach ( $messages as $m ) :
                    $type = (string) get_post_meta( $m->ID, '_msg_type', true );
                    $nom  = (string) get_post_meta( $m->ID, '_msg_nom', true );
                    $mail = (string) get_post_meta( $m->ID, '_msg_email', true );
                    $lu   = '1' === get_post_meta( $m->ID, '_msg_lu', true );
                    ?>
                    <div class="galerie-message <?php echo $lu ? 'lu' : 'non-lu'; ?>">
                        <div class="galerie-message-tete">
                            <span class="galerie-media-badge"><?php echo esc_html( $libelles[ $type ] ?? 'Message' ); ?></span>
                            <?php if ( ! $lu ) : ?><span class="galerie-message-pastille">Nouveau</span><?php endif; ?>
                            <span class="galerie-media-poids"><?php echo esc_html( get_the_date( 'd/m/Y H:i', $m ) ); ?></span>
                        </div>
                        <strong><?php echo esc_html( $m->post_title ); ?></strong>
                        <span class="galerie-media-poids">
                            <?php echo esc_html( $nom ); ?>
                            <?php if ( $mail ) : ?> &ndash; <?php echo esc_html( $mail ); ?><?php endif; ?>
                        </span>
                        <pre class="galerie-message-corps"><?php echo esc_html( $m->post_content ); ?></pre>
                        <div class="galerie-media-actions">
                            <?php if ( $mail ) : ?>
                                <a class="button button-small button-primary"
                                   href="<?php echo esc_url( 'mailto:' . $mail . '?subject=' . rawurlencode( 'Re: ' . $m->post_title ) ); ?>">Repondre</a>
                            <?php endif; ?>
                            <form method="post" style="display:inline;">
                                <?php wp_nonce_field( 'galerie_messages' ); ?>
                                <input type="hidden" name="galerie_message_id" value="<?php echo (int) $m->ID; ?>">
                                <button type="submit" name="galerie_message_action" value="<?php echo $lu ? 'non_lu' : 'lu'; ?>"
                                        class="button button-small"><?php echo $lu ? 'Marquer non lu' : 'Marquer comme lu'; ?></button>
                            </form>
                            <form method="post" style="display:inline;"
                                  onsubmit="return confirm('Supprimer definitivement ce message ?');">
                                <?php wp_nonce_field( 'galerie_messages' ); ?>
                                <input type="hidden" name="galerie_message_id" value="<?php echo (int) $m->ID; ?>">
                                <button type="submit" name="galerie_message_action" value="supprimer"
                                        class="button button-small galerie-delete-artwork">Supprimer</button>
                            </form>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
    <?php
}

/* ==========================================================================
   8. PAGE : MES DEMANDES DE MODIFICATION
   ========================================================================== */

function galerie_client_suggestions_page(): void {
    if ( ! current_user_can( 'edit_posts' ) ) {
        wp_die( 'Acces refuse.' );
    }

    if ( isset( $_POST['galerie_suggestion_action'] ) ) {
        check_admin_referer( 'galerie_suggestions' );
        $id     = absint( $_POST['galerie_suggestion_id'] ?? 0 );
        $action = sanitize_key( wp_unslash( $_POST['galerie_suggestion_action'] ) );
        $p      = $id ? get_post( $id ) : null;

        if ( $p && 'djs_suggestion' === $p->post_type ) {
            if ( 'supprimer' === $action ) {
                wp_delete_post( $id, true );
                echo '<div class="notice notice-success is-dismissible"><p>Demande annulee.</p></div>';
            } elseif ( 'modifier' === $action ) {
                $texte = wp_kses_post( wp_unslash( $_POST['galerie_suggestion_texte'] ?? '' ) );
                wp_update_post( [ 'ID' => $id, 'post_content' => $texte ] );
                echo '<div class="notice notice-success is-dismissible"><p>Demande mise a jour. Adam verra la nouvelle version.</p></div>';
            }
        }
    }

    $suggestions = get_posts( [
        'post_type'      => 'djs_suggestion',
        'post_status'    => 'publish',
        'posts_per_page' => 100,
        'orderby'        => 'date',
        'order'          => 'DESC',
    ] );
    ?>
    <div class="wrap galerie-client-page">
        <h1>Mes demandes de modification</h1>
        <p class="galerie-client-intro">
            Les changements que vous avez proposes depuis le site.
            Vous pouvez corriger votre texte tant qu Adam ne l a pas applique,
            ou annuler la demande.
        </p>

        <?php if ( ! $suggestions ) : ?>
            <p><strong>Aucune demande en cours.</strong></p>
            <p class="galerie-media-poids">
                Pour en creer une, parcourez le site en etant connecte : un bouton
                de modification apparait sur les textes et les images.
            </p>
        <?php else : ?>
            <?php
            foreach ( $suggestions as $s ) :
                $type    = (string) get_post_meta( $s->ID, '_djs_type', true );
                $actuel  = (string) get_post_meta( $s->ID, '_djs_current', true );
                $note    = (string) get_post_meta( $s->ID, '_djs_note', true );
                $url     = (string) get_post_meta( $s->ID, '_djs_page_url', true );
                $att     = absint( get_post_meta( $s->ID, '_djs_attachment', true ) );
                ?>
                <div class="galerie-suggestion">
                    <div class="galerie-message-tete">
                        <span class="galerie-media-badge"><?php echo esc_html( 'image' === $type ? 'Image' : ( 'global' === $type ? 'Ajout libre' : 'Texte' ) ); ?></span>
                        <span class="galerie-media-poids"><?php echo esc_html( get_the_date( 'd/m/Y H:i', $s ) ); ?></span>
                    </div>
                    <strong><?php echo esc_html( $s->post_title ); ?></strong>

                    <?php if ( '' !== $actuel ) : ?>
                        <div class="galerie-suggestion-bloc">
                            <span class="galerie-media-poids">Texte actuel sur le site</span>
                            <div class="galerie-suggestion-actuel"><?php echo esc_html( $actuel ); ?></div>
                        </div>
                    <?php endif; ?>

                    <?php if ( $att ) : ?>
                        <div class="galerie-suggestion-bloc">
                            <span class="galerie-media-poids">Image proposee</span>
                            <?php echo wp_get_attachment_image( $att, 'medium' ); ?>
                        </div>
                    <?php endif; ?>

                    <?php if ( '' !== $note ) : ?>
                        <div class="galerie-suggestion-bloc">
                            <span class="galerie-media-poids">Votre note</span>
                            <div class="galerie-suggestion-actuel"><?php echo esc_html( $note ); ?></div>
                        </div>
                    <?php endif; ?>

                    <form method="post">
                        <?php wp_nonce_field( 'galerie_suggestions' ); ?>
                        <input type="hidden" name="galerie_suggestion_id" value="<?php echo (int) $s->ID; ?>">
                        <span class="galerie-media-poids">Votre proposition</span>
                        <textarea name="galerie_suggestion_texte" rows="4" class="large-text"><?php echo esc_textarea( $s->post_content ); ?></textarea>
                        <div class="galerie-media-actions">
                            <button type="submit" name="galerie_suggestion_action" value="modifier"
                                    class="button button-primary button-small">Enregistrer ma correction</button>
                            <?php if ( $url ) : ?>
                                <a class="button button-small" target="_blank" rel="noopener"
                                   href="<?php echo esc_url( $url ); ?>">Voir la page</a>
                            <?php endif; ?>
                        </div>
                    </form>

                    <form method="post" onsubmit="return confirm('Annuler cette demande ?');">
                        <?php wp_nonce_field( 'galerie_suggestions' ); ?>
                        <input type="hidden" name="galerie_suggestion_id" value="<?php echo (int) $s->ID; ?>">
                        <button type="submit" name="galerie_suggestion_action" value="supprimer"
                                class="button button-small galerie-delete-artwork">Annuler la demande</button>
                    </form>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
    <?php
}

/* ==========================================================================
   9. MENUS ET STYLES
   ========================================================================== */

add_action( 'admin_menu', function (): void {
    add_submenu_page( 'galerie-client', 'Mes photos', 'Mes photos', 'upload_files', 'galerie-medias', 'galerie_client_medias_page' );
    add_submenu_page( 'galerie-client', 'Mes commandes', 'Mes commandes', 'read_shop_orders', 'galerie-commandes', 'galerie_client_commandes_page' );
    add_submenu_page( 'galerie-client', 'Messages recus', 'Messages recus', 'edit_posts', 'galerie-messages', 'galerie_client_messages_page' );
    add_submenu_page( 'galerie-client', 'Mes demandes', 'Mes demandes', 'edit_posts', 'galerie-suggestions', 'galerie_client_suggestions_page' );
}, 11 );

add_action( 'admin_enqueue_scripts', function (): void {
    wp_add_inline_style(
        'common',
        '
        .galerie-medias-filtres { display: flex; flex-wrap: wrap; gap: 8px; list-style: none; margin: 18px 0 8px; padding: 0; }
        .galerie-medias-filtres a { background: #fff; border: 1px solid #dcdcde; border-radius: 3px; color: #1d2327; display: inline-block; padding: 6px 12px; text-decoration: none; }
        .galerie-medias-filtres a:hover { border-color: #8B7355; }
        .galerie-medias-filtres a.actif { background: #8B7355; border-color: #8B7355; color: #fff; }
        .galerie-medias-filtres a.libre { border-color: #e3b6b6; }
        .galerie-medias-filtres a.libre.actif { background: #b32d2e; border-color: #b32d2e; }
        .galerie-medias-filtres span { color: #646970; font-size: 12px; margin-left: 4px; }
        .galerie-medias-filtres a.actif span { color: #f0e6d8; }
        .galerie-medias-grille { display: grid; gap: 16px; grid-template-columns: repeat(auto-fill, minmax(300px, 1fr)); margin-top: 18px; }
        .galerie-media { background: #fff; border: 1px solid #dcdcde; border-left: 4px solid #8B7355; display: flex; flex-direction: column; }
        .galerie-media.cat-libre { border-left-color: #b32d2e; }
        .galerie-media.cat-oeuvre { border-left-color: #2e5c2e; }
        .galerie-media.cat-prestation { border-left-color: #1159af; }
        .galerie-media.cat-page { border-left-color: #b3541e; }
        .galerie-media.partagee { border-left-color: #f5a524; }
        .galerie-media-vignette { align-items: center; background: #f6f7f7; display: flex; height: 170px; justify-content: center; overflow: hidden; }
        .galerie-media-vignette img { height: 100%; object-fit: cover; width: 100%; }
        .galerie-media-infos { display: flex; flex-direction: column; gap: 8px; padding: 12px; }
        .galerie-media-alerte { background: #fdf6e6; border: 1px solid #f0d9a8; color: #6b5325; font-size: 12px; line-height: 1.45; padding: 8px 10px; }
        .galerie-media-usage { border-top: 1px solid #f0f0f1; display: flex; flex-direction: column; gap: 5px; padding-top: 8px; }
        .galerie-media-usage:first-of-type { border-top: 0; padding-top: 0; }
        .galerie-media-usage strong { font-size: 13px; line-height: 1.4; word-break: break-word; }
        .galerie-media-badge { align-self: flex-start; background: #f0ece5; border-radius: 3px; color: #6b5a45; font-size: 11px; font-weight: 600; letter-spacing: .03em; padding: 2px 8px; text-transform: uppercase; }
        .galerie-media-badge.badge-libre { background: #fbeaea; color: #b32d2e; }
        .galerie-media-poids { border-top: 1px solid #f0f0f1; color: #646970; font-size: 12px; padding-top: 8px; word-break: break-all; }
        .galerie-media-actions { display: flex; flex-wrap: wrap; gap: 6px; }
        .galerie-media-remplacement { border-top: 1px dashed #dcdcde; display: none; flex-direction: column; gap: 8px; margin-top: 4px; padding-top: 10px; }
        .galerie-media-remplacement.ouvert { display: flex; }
        '
    );
} );

add_action( 'admin_enqueue_scripts', function (): void {
    wp_add_inline_style(
        'common',
        '
        .galerie-messages { display: flex; flex-direction: column; gap: 12px; margin-top: 18px; max-width: 900px; }
        .galerie-message, .galerie-suggestion { background: #fff; border: 1px solid #dcdcde; border-left: 4px solid #8B7355; display: flex; flex-direction: column; gap: 7px; padding: 14px 16px; }
        .galerie-message.non-lu { border-left-color: #1159af; }
        .galerie-message.lu { opacity: .75; }
        .galerie-message-tete { align-items: center; display: flex; flex-wrap: wrap; gap: 10px; }
        .galerie-message-pastille { background: #1159af; border-radius: 99px; color: #fff; font-size: 11px; font-weight: 600; padding: 2px 9px; }
        .galerie-message-corps { background: #f6f7f7; border: 1px solid #eee; font-family: inherit; font-size: 13px; margin: 4px 0 0; max-height: 260px; overflow: auto; padding: 10px 12px; white-space: pre-wrap; word-break: break-word; }
        .galerie-suggestion { margin-bottom: 14px; max-width: 900px; }
        .galerie-suggestion-bloc { display: flex; flex-direction: column; gap: 4px; }
        .galerie-suggestion-actuel { background: #f6f7f7; border-left: 3px solid #dcdcde; font-size: 13px; padding: 8px 12px; white-space: pre-wrap; }
        .galerie-suggestion img { border: 1px solid #dcdcde; height: auto; max-width: 260px; }
        .galerie-suggestion textarea { margin: 4px 0 8px; }
        '
    );
} );
