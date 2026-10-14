<?php
/**
 * apports.php — Ce que le client veut voir ajoute sur une page.
 *
 * Distinct des suggestions de modification : ici le client depose de la
 * matiere brute (un enregistrement audio, une photo, un document, une note)
 * rattachee a une page ou a une prestation. Adam l'integre et la met en forme
 * plus tard. Rien n'est publie automatiquement.
 *
 * @package djilali-suggestions
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

const DJS_APPORT_TYPE = 'djs_apport';

// ─────────────────────────────────────────────────────────────────────────────
// 1. Stockage
// ─────────────────────────────────────────────────────────────────────────────

add_action( 'init', function () {
	register_post_type( DJS_APPORT_TYPE, [
		'labels'       => [ 'name' => 'Apports', 'singular_name' => 'Apport' ],
		'public'       => false,
		'show_ui'      => false,
		'show_in_menu' => false,
		'supports'     => [ 'title', 'editor', 'author' ],
		'capabilities' => [ 'create_posts' => 'do_not_allow' ],
		'map_meta_cap' => true,
	] );
} );

/** Qui peut deposer et relire les apports. */
function djs_apport_peut(): bool {
	return current_user_can( 'upload_files' ) && current_user_can( 'edit_posts' );
}

// ─────────────────────────────────────────────────────────────────────────────
// 2. Cibles : a quoi un apport peut se rattacher
// ─────────────────────────────────────────────────────────────────────────────

/**
 * Liste des cibles, groupees pour un menu deroulant.
 *
 * @return array<string,array<string,string>> groupe => [ cle => libelle ]
 */
function djs_apport_cibles(): array {
	$groupes = [ 'Pages du site' => [], 'Prestations' => [], 'Autre' => [] ];

	if ( function_exists( 'djs_pages_editables' ) ) {
		foreach ( djs_pages_editables() as $p ) {
			$suffixe = ( function_exists( 'djs_langue' ) && 'en' === djs_langue( (int) $p->ID ) )
				? ' (version anglaise)' : '';
			$groupes['Pages du site'][ 'page:' . $p->ID ] = $p->post_title . $suffixe;
		}
	}

	$prestations = get_posts( [
		'post_type'   => 'product',
		'post_status' => 'publish',
		'numberposts' => -1,
		'orderby'     => 'title',
		'order'       => 'ASC',
		'meta_query'  => [ [ 'key' => '_service_type', 'value' => 'cultural_service' ] ],
	] );
	foreach ( $prestations as $p ) {
		$groupes['Prestations'][ 'prestation:' . $p->ID ] = $p->post_title;
	}

	$groupes['Autre']['global:0'] = 'Pas lie a une page precise';

	return array_filter( $groupes );
}

/** Libelle et adresse publique d'une cible. */
function djs_apport_cible_info( string $cible ): array {
	$parts = explode( ':', $cible, 2 );
	$type  = $parts[0] ?? 'global';
	$id    = (int) ( $parts[1] ?? 0 );

	if ( 'global' === $type || ! $id ) {
		return [ 'label' => 'Pas lie a une page precise', 'url' => '', 'type' => 'global' ];
	}

	$post = get_post( $id );
	if ( ! $post ) {
		return [ 'label' => 'Page supprimee', 'url' => '', 'type' => $type ];
	}

	return [
		'label' => ( 'prestation' === $type ? 'Prestation : ' : '' ) . $post->post_title,
		'url'   => (string) get_permalink( $post ),
		'type'  => $type,
	];
}

/** Une cible soumise est-elle legitime ? */
function djs_apport_cible_valide( string $cible ): bool {
	foreach ( djs_apport_cibles() as $entrees ) {
		if ( isset( $entrees[ $cible ] ) ) { return true; }
	}
	return false;
}

// ─────────────────────────────────────────────────────────────────────────────
// 3. Fichiers joints
// ─────────────────────────────────────────────────────────────────────────────

/** Identifiants des fichiers joints a un apport. */
function djs_apport_fichiers( int $apport_id ): array {
	$brut = (string) get_post_meta( $apport_id, '_apport_fichiers', true );
	return array_values( array_filter( array_map( 'absint', explode( ',', $brut ) ) ) );
}

function djs_apport_definir_fichiers( int $apport_id, array $ids ): void {
	$ids = array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) );
	update_post_meta( $apport_id, '_apport_fichiers', implode( ',', $ids ) );
}

/**
 * Televerse les fichiers d'un champ « multiple ».
 *
 * @param array $champ Entree de $_FILES pour un input name="x[]".
 * @return array{ids:array<int>, erreurs:array<string>}
 */
function djs_apport_televerser( array $champ, string $etiquette ): array {
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/media.php';
	require_once ABSPATH . 'wp-admin/includes/image.php';

	$ids     = [];
	$erreurs = [];

	if ( ! isset( $champ['name'] ) || ! is_array( $champ['name'] ) ) {
		return [ 'ids' => $ids, 'erreurs' => $erreurs ];
	}

	$nb = count( $champ['name'] );
	for ( $i = 0; $i < $nb; $i++ ) {
		$code = (int) ( $champ['error'][ $i ] ?? UPLOAD_ERR_NO_FILE );
		if ( UPLOAD_ERR_NO_FILE === $code ) { continue; }

		$nom = sanitize_text_field( (string) $champ['name'][ $i ] );

		if ( UPLOAD_ERR_OK !== $code ) {
			$erreurs[] = sprintf(
				'%s : %s',
				$nom,
				UPLOAD_ERR_INI_SIZE === $code || UPLOAD_ERR_FORM_SIZE === $code
					? 'fichier trop lourd (maximum ' . size_format( wp_max_upload_size() ) . ')'
					: 'envoi interrompu'
			);
			continue;
		}

		// media_handle_upload lit $_FILES : on lui presente un fichier a la fois.
		$_FILES['djs_apport_fichier'] = [
			'name'     => $champ['name'][ $i ],
			'type'     => $champ['type'][ $i ],
			'tmp_name' => $champ['tmp_name'][ $i ],
			'error'    => $code,
			'size'     => $champ['size'][ $i ],
		];

		$id = media_handle_upload( 'djs_apport_fichier', 0, [
			'post_title' => $etiquette . ' — ' . $nom,
		] );

		if ( is_wp_error( $id ) ) {
			$erreurs[] = $nom . ' : ' . $id->get_error_message();
		} else {
			$ids[] = (int) $id;
		}
	}
	unset( $_FILES['djs_apport_fichier'] );

	return [ 'ids' => $ids, 'erreurs' => $erreurs ];
}

// ─────────────────────────────────────────────────────────────────────────────
// 4. Lecture
// ─────────────────────────────────────────────────────────────────────────────

/** Tous les apports, groupes par cible, du plus recent au plus ancien. */
function djs_apports_par_cible(): array {
	$apports = get_posts( [
		'post_type'      => DJS_APPORT_TYPE,
		'post_status'    => 'publish',
		'posts_per_page' => 300,
		'orderby'        => 'date',
		'order'          => 'DESC',
	] );

	$groupes = [];
	foreach ( $apports as $a ) {
		$cible = (string) get_post_meta( $a->ID, '_apport_cible', true ) ?: 'global:0';
		if ( ! isset( $groupes[ $cible ] ) ) {
			$groupes[ $cible ] = [ 'info' => djs_apport_cible_info( $cible ), 'apports' => [] ];
		}
		$groupes[ $cible ]['apports'][] = $a;
	}
	return $groupes;
}

/** Statut lisible. */
function djs_apport_statuts(): array {
	return [ 'a_traiter' => 'A integrer', 'integre' => 'Integre au site' ];
}

/**
 * Fichiers deposes via les apports, pour que le gestionnaire de photos
 * ne les presente pas comme inutilises — et donc supprimables par megarde.
 *
 * @return array<int,int> identifiant du fichier => identifiant de l'apport
 */
function djs_apport_fichiers_utilises(): array {
	global $wpdb;

	$carte = [];
	$lignes = $wpdb->get_results(
		"SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = '_apport_fichiers' AND meta_value != ''"
	);
	foreach ( $lignes as $l ) {
		foreach ( explode( ',', (string) $l->meta_value ) as $id ) {
			$id = (int) trim( $id );
			if ( $id ) { $carte[ $id ] = (int) $l->post_id; }
		}
	}
	return $carte;
}
