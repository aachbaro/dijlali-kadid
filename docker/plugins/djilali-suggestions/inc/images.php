<?php
/**
 * images.php — Les emplacements de photo du site.
 *
 * Les pages sont du HTML ecrit a la main : leurs images sont citees par URL,
 * soit dans un <img src>, soit dans un background-image. Elles ne sont donc
 * rattachees a rien et ne peuvent pas se changer depuis la bibliotheque.
 *
 * On repere ici chaque emplacement avec les bornes exactes de son URL, ce qui
 * permet d'y poser une autre photo sans toucher au reste de la page. Les
 * photos principales des prestations sont traitees au meme endroit, pour que
 * le client ait une seule liste des « trous a remplir ».
 *
 * @package djilali-suggestions
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Delimiteurs possibles autour d'une URL dans un url(...). */
function djs_delimiteurs_url(): array {
	return [ "'", '"', '&#039;', '&#39;', '&quot;', '&apos;' ];
}

/**
 * Emplacements d'image trouves dans le contenu d'une page.
 *
 * @return array<int,array{index:int,genre:string,url:string,debut:int,longueur:int,alt:string}>
 */
function djs_emplacements_contenu( string $contenu ): array {
	$bruts = [];

	// <img ... src="URL" ...>
	if ( preg_match_all( '#<img\b[^>]*?\bsrc\s*=\s*"([^"]*)"#i', $contenu, $m, PREG_OFFSET_CAPTURE | PREG_SET_ORDER ) ) {
		foreach ( $m as $jeu ) {
			$alt = '';
			if ( preg_match( '#\balt\s*=\s*"([^"]*)"#i', $jeu[0][0], $a ) ) { $alt = $a[1]; }
			$bruts[] = [
				'genre'    => 'img',
				'url'      => $jeu[1][0],
				'debut'    => $jeu[1][1],
				'longueur' => strlen( $jeu[1][0] ),
				'alt'      => $alt,
			];
		}
	}

	// url( ... ) d'un background, avec ou sans guillemets, echappes ou non.
	if ( preg_match_all( '#url\(\s*([^)]*?)\s*\)#i', $contenu, $m2, PREG_OFFSET_CAPTURE | PREG_SET_ORDER ) ) {
		foreach ( $m2 as $jeu ) {
			$interne = $jeu[1][0];
			$debut   = $jeu[1][1];

			// On retire les delimiteurs en ajustant les bornes en consequence.
			foreach ( djs_delimiteurs_url() as $d ) {
				if ( 0 === strpos( $interne, $d ) ) {
					$interne = substr( $interne, strlen( $d ) );
					$debut  += strlen( $d );
					break;
				}
			}
			foreach ( djs_delimiteurs_url() as $d ) {
				if ( $d === substr( $interne, -strlen( $d ) ) ) {
					$interne = substr( $interne, 0, -strlen( $d ) );
					break;
				}
			}
			if ( '' === trim( $interne ) || 0 === strpos( $interne, 'data:' ) ) { continue; }

			$bruts[] = [
				'genre'    => 'fond',
				'url'      => $interne,
				'debut'    => $debut,
				'longueur' => strlen( $interne ),
				'alt'      => '',
			];
		}
	}

	usort( $bruts, fn( $a, $b ) => $a['debut'] <=> $b['debut'] );
	foreach ( array_keys( $bruts ) as $i ) { $bruts[ $i ]['index'] = $i; }
	return $bruts;
}

/** Le fichier vise par cette URL existe-t-il encore ? */
function djs_fichier_present( string $url ): bool {
	if ( false === strpos( $url, '/uploads/' ) ) { return true; }   // hors bibliotheque : on ne juge pas
	$rel = substr( $url, strpos( $url, '/uploads/' ) + 9 );
	$rel = rawurldecode( preg_replace( '/[?#].*$/', '', $rel ) );
	return file_exists( WP_CONTENT_DIR . '/uploads/' . $rel );
}

/** Pages susceptibles de contenir des emplacements. */
function djs_pages_avec_images(): array {
	return function_exists( 'djs_pages_editables' ) ? djs_pages_editables() : [];
}

/**
 * Tous les emplacements de photo du site.
 *
 * @return array<int,array{ref:string,libelle:string,contexte:string,url:string,
 *                          attachment:int,present:bool,page_url:string,vide:bool}>
 */
function djs_emplacements(): array {
	$liste = [];

	// ── Images citees dans le contenu des pages ─────────────────────────
	foreach ( djs_pages_avec_images() as $p ) {
		$contenu = $p->post_content;
		$page_url = (string) get_permalink( $p );

		foreach ( djs_emplacements_contenu( $contenu ) as $e ) {
			if ( false === strpos( $e['url'], '/uploads/' ) ) { continue; }

			$nature = 'fond' === $e['genre'] ? 'Grande photo de fond' : 'Photo';
			if ( '' !== $e['alt'] ) { $nature .= ' : ' . $e['alt']; }

			$present = djs_fichier_present( $e['url'] );
			$liste[] = [
				'ref'        => 'imgp:' . $p->ID . ':' . $e['index'],
				'libelle'    => $nature,
				'contexte'   => $p->post_title,
				'url'        => $present ? $e['url'] : '',
				'attachment' => $present ? (int) attachment_url_to_postid( $e['url'] ) : 0,
				'present'    => $present,
				'page_url'   => $page_url,
				'vide'       => ! $present,
			];
		}
	}

	// ── Photo principale des prestations ────────────────────────────────
	$prestations = get_posts( [
		'post_type'   => 'product',
		'post_status' => 'publish',
		'numberposts' => -1,
		'orderby'     => 'title',
		'order'       => 'ASC',
		'meta_query'  => [ [ 'key' => '_service_type', 'value' => 'cultural_service' ] ],
	] );

	foreach ( $prestations as $s ) {
		$tid     = (int) get_post_thumbnail_id( $s->ID );
		$fichier = $tid ? get_attached_file( $tid ) : '';
		$present = $tid && $fichier && file_exists( $fichier );

		$liste[] = [
			'ref'        => 'vignette:' . $s->ID,
			'libelle'    => 'Photo principale',
			'contexte'   => 'Prestation : ' . $s->post_title,
			'url'        => $present ? (string) wp_get_attachment_url( $tid ) : '',
			'attachment' => $present ? $tid : 0,
			'present'    => $present,
			'page_url'   => (string) get_permalink( $s ),
			'vide'       => ! $present,
		];
	}

	// Les trous d'abord : c'est ce qu'il y a a reparer.
	usort( $liste, function ( $a, $b ) {
		if ( $a['vide'] !== $b['vide'] ) { return $a['vide'] ? -1 : 1; }
		return strcmp( $a['contexte'], $b['contexte'] );
	} );

	return $liste;
}

/** Retrouve un emplacement par sa reference. */
function djs_emplacement( string $ref ): ?array {
	foreach ( djs_emplacements() as $e ) {
		if ( $e['ref'] === $ref ) { return $e; }
	}
	return null;
}

/**
 * Pose une photo de la bibliotheque dans un emplacement.
 *
 * @return array{ok:bool, message:string}
 */
function djs_emplacement_definir( string $ref, int $attachment_id ): array {
	if ( ! current_user_can( 'upload_files' ) ) {
		return [ 'ok' => false, 'message' => 'Droits insuffisants.' ];
	}

	$piece = get_post( $attachment_id );
	if ( ! $piece || 'attachment' !== $piece->post_type ) {
		return [ 'ok' => false, 'message' => 'Cette photo n existe pas.' ];
	}
	if ( 0 !== strpos( (string) get_post_mime_type( $attachment_id ), 'image/' ) ) {
		return [ 'ok' => false, 'message' => 'Ce fichier n est pas une image.' ];
	}

	// ── Photo principale d'une prestation ───────────────────────────────
	if ( preg_match( '/^vignette:(\d+)$/', $ref, $m ) ) {
		$post_id = (int) $m[1];
		$cible   = get_post( $post_id );
		if ( ! $cible || 'product' !== $cible->post_type
			|| 'cultural_service' !== get_post_meta( $post_id, '_service_type', true ) ) {
			return [ 'ok' => false, 'message' => 'Cet emplacement n est pas modifiable ici.' ];
		}
		set_post_thumbnail( $post_id, $attachment_id );
		return [ 'ok' => true, 'message' => sprintf( 'Photo posee sur « %s ».', $cible->post_title ) ];
	}

	// ── Image citee dans le contenu d'une page ──────────────────────────
	if ( ! preg_match( '/^imgp:(\d+):(\d+)$/', $ref, $m ) ) {
		return [ 'ok' => false, 'message' => 'Emplacement inconnu.' ];
	}
	$post_id = (int) $m[1];
	$index   = (int) $m[2];

	$autorisees = array_map( 'intval', wp_list_pluck( djs_pages_avec_images(), 'ID' ) );
	if ( ! in_array( $post_id, $autorisees, true ) ) {
		return [ 'ok' => false, 'message' => 'Cette page n est pas modifiable ici.' ];
	}

	$page = get_post( $post_id );
	$emp  = null;
	foreach ( djs_emplacements_contenu( $page->post_content ) as $e ) {
		if ( $e['index'] === $index ) { $emp = $e; break; }
	}
	if ( ! $emp ) {
		return [ 'ok' => false, 'message' => 'Cet emplacement n existe plus sur la page.' ];
	}

	$nouvelle = wp_get_attachment_url( $attachment_id );
	if ( ! $nouvelle ) {
		return [ 'ok' => false, 'message' => 'Adresse de la photo introuvable.' ];
	}

	// Le contenu est echappe en HTML : l'URL doit l'etre aussi.
	$nouvelle_html = esc_url( $nouvelle );

	$contenu = substr_replace( $page->post_content, $nouvelle_html, $emp['debut'], $emp['longueur'] );

	// djs_enregistrer_post met les filtres kses de cote : sans quoi les
	// <style> en ligne de la page disparaitraient a chaque enregistrement.
	$r = function_exists( 'djs_enregistrer_post' )
		? djs_enregistrer_post( [ 'ID' => $post_id, 'post_content' => $contenu ] )
		: wp_update_post( [ 'ID' => $post_id, 'post_content' => $contenu ], true );

	if ( is_wp_error( $r ) ) {
		return [ 'ok' => false, 'message' => $r->get_error_message() ];
	}

	// Un <img> garde son texte alternatif a jour pour les lecteurs d'ecran.
	if ( 'img' === $emp['genre'] && '' === trim( (string) get_post_meta( $attachment_id, '_wp_attachment_image_alt', true ) ) && '' !== $emp['alt'] ) {
		update_post_meta( $attachment_id, '_wp_attachment_image_alt', $emp['alt'] );
	}

	return [ 'ok' => true, 'message' => sprintf( 'Photo posee sur « %s ».', $page->post_title ) ];
}

/** Retire la photo d'un emplacement de prestation. */
function djs_emplacement_vider( string $ref ): array {
	if ( ! current_user_can( 'upload_files' ) ) {
		return [ 'ok' => false, 'message' => 'Droits insuffisants.' ];
	}
	if ( preg_match( '/^vignette:(\d+)$/', $ref, $m ) ) {
		delete_post_thumbnail( (int) $m[1] );
		return [ 'ok' => true, 'message' => 'Photo retiree.' ];
	}
	return [ 'ok' => false, 'message' => 'Seules les photos de prestation peuvent etre retirees.' ];
}
