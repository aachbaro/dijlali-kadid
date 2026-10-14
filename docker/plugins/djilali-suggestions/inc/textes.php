<?php
/**
 * textes.php — Edition directe des textes du site.
 *
 * Le contenu des pages est du HTML ecrit a la main : pas de blocs Gutenberg
 * exploitables, des balises HTML5 que libxml ne sait pas lire, et des <style>
 * en ligne. Un aller-retour DOMDocument restructure ce contenu (mesure : 228
 * octets perdus sur la page Prestations, « Tag section invalid » x5). On
 * procede donc par reperage de bornes dans la chaine brute, et on ne reecrit
 * que les octets du texte vise : le reste de la page reste identique.
 *
 * @package djilali-suggestions
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

// ─────────────────────────────────────────────────────────────────────────────
// 1. Vocabulaire HTML
// ─────────────────────────────────────────────────────────────────────────────

/** Elements qui portent a eux seuls un texte editable. */
function djs_tags_blocs(): array {
	return [ 'p', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'li', 'blockquote',
	         'figcaption', 'dt', 'dd', 'td', 'th', 'label', 'button', 'summary' ];
}

/** Conteneurs : editables seulement s'ils n'enferment aucun bloc. */
function djs_tags_conteneurs(): array {
	return [ 'div', 'section', 'article', 'aside', 'figure', 'header', 'footer', 'main', 'nav' ];
}

/** Elements sans balise fermante. */
function djs_tags_vides(): array {
	return [ 'area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input',
	         'link', 'meta', 'param', 'source', 'track', 'wbr' ];
}

/** Elements dont le contenu n'est pas du HTML : on saute jusqu'a la fermeture. */
function djs_tags_opaques(): array {
	return [ 'script', 'style', 'textarea', 'svg', 'iframe', 'noscript' ];
}

/** Balises tolerees dans un texte modifie par le client. */
function djs_balises_autorisees(): array {
	return [
		'a'      => [ 'href' => [], 'title' => [], 'target' => [], 'rel' => [], 'class' => [] ],
		'strong' => [], 'b'   => [], 'em'    => [], 'i' => [], 'u' => [],
		'br'     => [], 'sup' => [], 'sub'   => [], 'small' => [],
		'span'   => [ 'class' => [] ],
	];
}

/**
 * Le fragment contient-il un code court reellement enregistre ?
 *
 * Un simple « [quelque chose] » ne suffit pas : les pages legales contiennent
 * des mentions a completer comme « [Prenom NOM de l'artiste] », qui doivent
 * rester modifiables. Seuls les codes connus de WordPress sont proteges.
 */
function djs_contient_code_court( string $html ): bool {
	global $shortcode_tags;
	if ( empty( $shortcode_tags ) || ! is_array( $shortcode_tags ) ) { return false; }
	if ( ! preg_match_all( '/\[([a-zA-Z0-9_-]+)/', $html, $m ) ) { return false; }
	foreach ( $m[1] as $tag ) {
		if ( isset( $shortcode_tags[ $tag ] ) ) { return true; }
	}
	return false;
}

// ─────────────────────────────────────────────────────────────────────────────
// 2. Analyseur : repere chaque texte et ses bornes exactes
// ─────────────────────────────────────────────────────────────────────────────

/**
 * Parcourt un fragment HTML et renvoie les unites de texte modifiables.
 *
 * Chaque unite porte les decalages d'octets de son contenu interne, ce qui
 * autorise une reecriture chirurgicale par substr_replace().
 */
function djs_scanner( string $html ): array {
	$blocs      = array_flip( djs_tags_blocs() );
	$conteneurs = array_flip( djs_tags_conteneurs() );
	$vides      = array_flip( djs_tags_vides() );
	$opaques    = array_flip( djs_tags_opaques() );

	$pile    = [];
	$trouves = [];
	$i       = 0;
	$n       = strlen( $html );

	// Les attributs peuvent contenir « > » : on consomme les valeurs entre guillemets.
	$re_ouvre = '/<([a-zA-Z][a-zA-Z0-9:_-]*)((?:[^>"\']|"[^"]*"|\'[^\']*\')*)>/A';
	$re_ferme = '/<\/\s*([a-zA-Z][a-zA-Z0-9:_-]*)\s*>/A';

	while ( $i < $n ) {
		$lt = strpos( $html, '<', $i );
		if ( false === $lt ) { break; }

		// Commentaire HTML, delimiteurs de blocs Gutenberg compris.
		if ( 0 === substr_compare( $html, '<!--', $lt, 4 ) ) {
			$fin = strpos( $html, '-->', $lt );
			$i   = ( false === $fin ) ? $n : $fin + 3;
			continue;
		}

		// Doctype ou autre declaration.
		if ( $lt + 1 < $n && '!' === $html[ $lt + 1 ] ) {
			$fin = strpos( $html, '>', $lt );
			$i   = ( false === $fin ) ? $n : $fin + 1;
			continue;
		}

		// Balise fermante.
		if ( $lt + 1 < $n && '/' === $html[ $lt + 1 ] ) {
			if ( ! preg_match( $re_ferme, $html, $m, 0, $lt ) ) {
				$i = $lt + 1;
				continue;
			}
			$tag = strtolower( $m[1] );
			$fin = $lt + strlen( $m[0] );

			$cible = -1;
			for ( $k = count( $pile ) - 1; $k >= 0; $k-- ) {
				if ( $pile[ $k ]['tag'] === $tag ) { $cible = $k; break; }
			}
			if ( $cible < 0 ) { $i = $fin; continue; }   // fermeture orpheline

			// Depile jusqu'a l'ouverture correspondante ; les elements laisses
			// ouverts en chemin sont abandonnes, faute de bornes fiables.
			while ( count( $pile ) > $cible ) {
				$el = array_pop( $pile );
				if ( count( $pile ) === $cible ) {
					$el['inner_fin'] = $lt;
					djs_retenir_unite( $el, $html, $trouves, $blocs, $conteneurs );
				}
			}
			$i = $fin;
			continue;
		}

		// Balise ouvrante.
		if ( ! preg_match( $re_ouvre, $html, $m, 0, $lt ) ) {
			$i = $lt + 1;
			continue;
		}
		$tag       = strtolower( $m[1] );
		$attrs     = $m[2];
		$ouvre_fin = $lt + strlen( $m[0] );

		// Contenu opaque : on saute d'un bloc.
		if ( isset( $opaques[ $tag ] ) ) {
			$fermeture = stripos( $html, '</' . $tag, $ouvre_fin );
			if ( false === $fermeture ) { $i = $ouvre_fin; continue; }
			$apres = strpos( $html, '>', $fermeture );
			$i     = ( false === $apres ) ? $n : $apres + 1;
			continue;
		}

		// Element vide ou auto-ferme : rien a empiler.
		if ( isset( $vides[ $tag ] ) || '/' === substr( rtrim( $attrs ), -1 ) ) {
			$i = $ouvre_fin;
			continue;
		}

		// Un bloc ou un conteneur rend ses ancetres ineligibles.
		$est_bloc      = isset( $blocs[ $tag ] );
		$est_conteneur = isset( $conteneurs[ $tag ] );
		if ( $est_bloc || $est_conteneur ) {
			foreach ( array_keys( $pile ) as $idx ) {
				if ( $est_bloc )      { $pile[ $idx ]['bloc_enfant'] = true; }
				if ( $est_conteneur ) { $pile[ $idx ]['conteneur_enfant'] = true; }
			}
		}

		$pile[] = [
			'tag'              => $tag,
			'ouvre_debut'      => $lt,
			'ouvre_fin'        => $ouvre_fin,
			'inner_debut'      => $ouvre_fin,
			'inner_fin'        => $ouvre_fin,
			'bloc_enfant'      => false,
			'conteneur_enfant' => false,
		];
		$i = $ouvre_fin;
	}

	usort( $trouves, fn( $a, $b ) => $a['ouvre_debut'] <=> $b['ouvre_debut'] );
	foreach ( array_keys( $trouves ) as $rang ) {
		$trouves[ $rang ]['rang'] = $rang;
	}
	return $trouves;
}

/** Decide si un element depile constitue une unite editable. */
function djs_retenir_unite( array $el, string $html, array &$trouves, array $blocs, array $conteneurs ): void {
	$tag = $el['tag'];

	if ( isset( $blocs[ $tag ] ) ) {
		if ( $el['bloc_enfant'] ) { return; }            // on ne garde que le plus profond
	} elseif ( isset( $conteneurs[ $tag ] ) ) {
		if ( $el['bloc_enfant'] || $el['conteneur_enfant'] ) { return; }
	} else {
		return;
	}

	$longueur = $el['inner_fin'] - $el['inner_debut'];
	if ( $longueur <= 0 ) { return; }

	$interne = substr( $html, $el['inner_debut'], $longueur );
	$texte   = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $interne ) ) );
	if ( '' === $texte ) { return; }

	// Un code court pilote un affichage dynamique : le modifier casserait la page.
	if ( djs_contient_code_court( $interne ) ) { return; }

	$trouves[] = [
		'rang'        => 0,
		'tag'         => $tag,
		'ouvre_debut' => $el['ouvre_debut'],
		'ouvre_fin'   => $el['ouvre_fin'],
		'inner_debut' => $el['inner_debut'],
		'inner_fin'   => $el['inner_fin'],
		'html'        => $interne,
		'texte'       => $texte,
	];
}

// ─────────────────────────────────────────────────────────────────────────────
// 3. Catalogue des textes du site
// ─────────────────────────────────────────────────────────────────────────────

/** Pages dont les textes sont confies au client. */
function djs_pages_editables(): array {
	$pages = get_posts( [
		'post_type'   => 'page',
		'post_status' => 'publish',
		'numberposts' => -1,
		'orderby'     => 'menu_order title',
		'order'       => 'ASC',
		'suppress_filters' => true,
	] );

	// Les pages pilotees par WooCommerce n'ont pas de texte propre a editer.
	$exclues = array_filter( [
		(int) get_option( 'woocommerce_cart_page_id' ),
		(int) get_option( 'woocommerce_checkout_page_id' ),
		(int) get_option( 'woocommerce_myaccount_page_id' ),
		(int) get_option( 'woocommerce_shop_page_id' ),
	] );

	return array_values( array_filter(
		$pages,
		fn( $p ) => ! in_array( (int) $p->ID, $exclues, true )
	) );
}

/** Reference stable d'une unite : « p15-7 ». */
function djs_ref( int $post_id, int $rang ): string {
	return 'p' . $post_id . '-' . $rang;
}

/** Decode une reference. Renvoie null si elle est mal formee. */
function djs_ref_decoder( string $ref ): ?array {
	if ( ! preg_match( '/^p(\d+)-(\d+)$/', $ref, $m ) ) { return null; }
	return [ 'post_id' => (int) $m[1], 'rang' => (int) $m[2] ];
}

/** Empreinte du contenu, pour detecter une modification concurrente. */
function djs_empreinte( string $html ): string {
	return substr( md5( $html ), 0, 12 );
}

/** Langue d'une page, si Polylang est actif. */
function djs_langue( int $post_id ): string {
	return function_exists( 'pll_get_post_language' )
		? (string) pll_get_post_language( $post_id, 'slug' )
		: '';
}

/** Unites editables d'une page donnee. */
function djs_unites_page( int $post_id ): array {
	$post = get_post( $post_id );
	if ( ! $post || ! in_array( $post->post_type, djs_types_annotes(), true ) ) { return []; }

	$unites = [];
	foreach ( djs_scanner( $post->post_content ) as $u ) {
		$unites[] = [
			'ref'       => djs_ref( $post_id, $u['rang'] ),
			'rang'      => $u['rang'],
			'tag'       => $u['tag'],
			'html'      => $u['html'],
			'texte'     => $u['texte'],
			'empreinte' => djs_empreinte( $u['html'] ),
			'riche'     => (bool) preg_match( '/<[a-z]/i', $u['html'] ),
		];
	}
	return $unites;
}

/** Catalogue complet, groupe par page. */
function djs_catalogue(): array {
	$catalogue = [];
	foreach ( djs_pages_editables() as $page ) {
		$unites = djs_unites_page( (int) $page->ID );
		if ( ! $unites ) { continue; }
		$catalogue[] = [
			'post_id' => (int) $page->ID,
			'titre'   => $page->post_title,
			'url'     => get_permalink( $page ),
			'langue'  => djs_langue( (int) $page->ID ),
			'unites'  => $unites,
		];
	}
	return $catalogue;
}

// ─────────────────────────────────────────────────────────────────────────────
// 4. Ecriture
// ─────────────────────────────────────────────────────────────────────────────

/**
 * Enregistre un contenu sans le soumettre au filtrage kses.
 *
 * wp_update_post repasse l'integralite du contenu dans wp_filter_post_kses
 * des que l'utilisateur n'a pas unfiltered_html. Les pages de ce site sont
 * du HTML ecrit a la main avec des <style> en ligne : une simple correction
 * de titre suffisait a les faire disparaitre, et la feuille de style
 * s'affichait alors en texte au milieu de la page.
 *
 * Le fragment fourni par le client est deja filtre en amont par wp_kses avec
 * une liste blanche stricte ; le reste du contenu est existant et doit etre
 * reecrit tel quel.
 */
function djs_enregistrer_post( array $donnees ) {
	$kses = has_filter( 'content_save_pre', 'wp_filter_post_kses' );
	if ( $kses ) { kses_remove_filters(); }
	$resultat = wp_update_post( $donnees, true );
	if ( $kses ) { kses_init_filters(); }
	return $resultat;
}

/** Le client peut-il reecrire les textes du site ? */
function djs_peut_editer_textes(): bool {
	if ( current_user_can( 'edit_pages' ) ) { return true; }
	$u = wp_get_current_user();
	return $u && in_array( 'galerie_client', (array) $u->roles, true ) && user_can( $u, 'edit_posts' );
}

/**
 * Remplace le texte designe par $ref.
 *
 * L'empreinte fournie doit correspondre au contenu actuel : si le texte a
 * change entre-temps, on refuse plutot que d'ecraser.
 *
 * @return array|WP_Error
 */
function djs_appliquer_contenu( string $ref, string $nouveau, string $empreinte ) {
	$cible = djs_ref_decoder( $ref );
	if ( ! $cible ) {
		return new WP_Error( 'djs_ref', 'Reference de texte invalide.', [ 'status' => 400 ] );
	}

	// On n'ecrit que dans les pages du catalogue : jamais dans un contenu arbitraire.
	$autorisees = wp_list_pluck( djs_pages_editables(), 'ID' );
	if ( ! in_array( $cible['post_id'], array_map( 'intval', $autorisees ), true ) ) {
		return new WP_Error( 'djs_page', 'Cette page n est pas modifiable ici.', [ 'status' => 403 ] );
	}

	$post = get_post( $cible['post_id'] );
	$unites = djs_scanner( $post->post_content );

	$unite = null;
	foreach ( $unites as $u ) {
		if ( $u['rang'] === $cible['rang'] ) { $unite = $u; break; }
	}
	if ( ! $unite ) {
		return new WP_Error( 'djs_introuvable', 'Ce texte n existe plus sur la page.', [ 'status' => 404 ] );
	}

	$actuelle = djs_empreinte( $unite['html'] );
	if ( $empreinte && $empreinte !== $actuelle ) {
		return new WP_Error(
			'djs_conflit',
			'Ce texte a change depuis l affichage. Rechargez la page avant de le modifier.',
			[ 'status' => 409 ]
		);
	}

	$propre = wp_kses( $nouveau, djs_balises_autorisees() );
	$propre = trim( $propre );

	if ( '' === trim( wp_strip_all_tags( $propre ) ) ) {
		return new WP_Error( 'djs_vide', 'Le texte ne peut pas etre vide.', [ 'status' => 400 ] );
	}
	if ( djs_contient_code_court( $propre ) ) {
		return new WP_Error( 'djs_shortcode', 'Ce texte contient un code reserve a l affichage du site.', [ 'status' => 400 ] );
	}
	if ( $propre === $unite['html'] ) {
		return [ 'modifie' => false, 'ref' => $ref, 'html' => $propre, 'empreinte' => $actuelle ];
	}

	$nouveau_contenu = substr_replace(
		$post->post_content,
		$propre,
		$unite['inner_debut'],
		$unite['inner_fin'] - $unite['inner_debut']
	);

	$resultat = djs_enregistrer_post( [
		'ID'           => $post->ID,
		'post_content' => $nouveau_contenu,
	] );

	if ( is_wp_error( $resultat ) ) { return $resultat; }

	djs_journaliser( $post->ID, $ref, $unite['html'], $propre );

	return [
		'modifie'   => true,
		'ref'       => $ref,
		'html'      => $propre,
		'empreinte' => djs_empreinte( $propre ),
	];
}

// ─────────────────────────────────────────────────────────────────────────────
// 5. Journal des modifications (permet de revenir en arriere)
// ─────────────────────────────────────────────────────────────────────────────

const DJS_JOURNAL_MAX = 60;

function djs_journaliser( int $post_id, string $ref, string $avant, string $apres ): void {
	$journal = get_option( 'djs_journal_textes', [] );
	if ( ! is_array( $journal ) ) { $journal = []; }

	array_unshift( $journal, [
		'ref'     => $ref,
		'post_id' => $post_id,
		'avant'   => $avant,
		'apres'   => $apres,
		'par'     => get_current_user_id(),
		'quand'   => current_time( 'mysql' ),
	] );

	update_option( 'djs_journal_textes', array_slice( $journal, 0, DJS_JOURNAL_MAX ), false );
}

/** Derniere modification enregistree pour une reference. */
function djs_journal_dernier( string $ref ): ?array {
	foreach ( (array) get_option( 'djs_journal_textes', [] ) as $e ) {
		if ( isset( $e['ref'] ) && $e['ref'] === $ref ) { return $e; }
	}
	return null;
}

/** Restaure le texte precedent d'une reference. */
function djs_restaurer_texte( string $ref ) {
	$entree = djs_journal_dernier( $ref );
	if ( ! $entree ) {
		return new WP_Error( 'djs_rien', 'Aucune modification a annuler pour ce texte.', [ 'status' => 404 ] );
	}
	$actuel = djs_valeur_actuelle( $ref );
	if ( null === $actuel ) {
		return new WP_Error( 'djs_introuvable', 'Ce texte n existe plus.', [ 'status' => 404 ] );
	}

	return djs_appliquer_texte( $ref, $entree['avant'], djs_empreinte( $actuel ) );
}

// ─────────────────────────────────────────────────────────────────────────────
// 6. Annotation du contenu affiche
// ─────────────────────────────────────────────────────────────────────────────

/**
 * Injecte data-djs-ref sur chaque texte editable.
 *
 * Priorite 8 : avant do_blocks (9), wpautop (10) et do_shortcode (11), donc
 * sur le contenu brut — exactement celui qu'analyse le catalogue. Les rangs
 * des deux cotes sont ainsi garantis identiques.
 */
function djs_annoter_contenu( string $contenu ): string {
	if ( is_admin() || ! in_the_loop() || ! is_main_query() ) { return $contenu; }
	if ( ! djs_peut_editer_textes() ) { return $contenu; }

	$post_id = get_the_ID();
	if ( ! $post_id || ! in_array( get_post_type( $post_id ), djs_types_annotes(), true ) ) {
		return $contenu;
	}
	if ( ! djs_contenu_modifiable( (int) $post_id ) ) { return $contenu; }

	$unites = djs_scanner( $contenu );
	if ( ! $unites ) { return $contenu; }

	// De la fin vers le debut : les decalages des unites precedentes restent valides.
	foreach ( array_reverse( $unites ) as $u ) {
		$attributs = sprintf(
			' data-djs-ref="%s" data-djs-sig="%s"',
			esc_attr( djs_ref( (int) $post_id, $u['rang'] ) ),
			esc_attr( djs_empreinte( $u['html'] ) )
		);
		// Juste avant le « > » de la balise ouvrante.
		$contenu = substr_replace( $contenu, $attributs, $u['ouvre_fin'] - 1, 0 );
	}
	return $contenu;
}
add_filter( 'the_content', 'djs_annoter_contenu', 8 );

// ─────────────────────────────────────────────────────────────────────────────
// 7. Routes REST
// ─────────────────────────────────────────────────────────────────────────────

add_action( 'rest_api_init', function () {

	register_rest_route( 'djilali/v1', '/texte', [
		'methods'             => 'POST',
		'permission_callback' => 'djs_peut_editer_textes',
		'callback'            => function ( WP_REST_Request $req ) {
			$resultat = djs_appliquer_texte(
				(string) $req->get_param( 'ref' ),
				(string) $req->get_param( 'html' ),
				(string) ( $req->get_param( 'empreinte' ) ?? '' )
			);
			if ( is_wp_error( $resultat ) ) { return $resultat; }
			return new WP_REST_Response( [ 'success' => true ] + $resultat, 200 );
		},
		'args'                => [
			'ref'       => [ 'required' => true, 'sanitize_callback' => 'sanitize_text_field' ],
			'html'      => [ 'required' => true ],
			'empreinte' => [ 'required' => false, 'sanitize_callback' => 'sanitize_text_field' ],
		],
	] );

	register_rest_route( 'djilali/v1', '/texte-annuler', [
		'methods'             => 'POST',
		'permission_callback' => 'djs_peut_editer_textes',
		'callback'            => function ( WP_REST_Request $req ) {
			$resultat = djs_restaurer_texte( (string) $req->get_param( 'ref' ) );
			if ( is_wp_error( $resultat ) ) { return $resultat; }
			return new WP_REST_Response( [ 'success' => true ] + $resultat, 200 );
		},
		'args'                => [
			'ref' => [ 'required' => true, 'sanitize_callback' => 'sanitize_text_field' ],
		],
	] );
} );

// ─────────────────────────────────────────────────────────────────────────────
// 8. Les textes qui ne passent pas par le_content
//
// Titres, entrees de menu, fiches d'oeuvre et phrases ecrites dans les
// gabarits du theme sont rendus hors du contenu : ils n'ont pas de bornes
// dans post_content. Chacun recoit donc un repere d'un autre genre, et
// l'editeur les reconnait soit par un attribut pose a la source, soit par
// une accroche transmise au navigateur.
// ─────────────────────────────────────────────────────────────────────────────

/** Types de contenu dont le corps est annote. */
function djs_types_annotes(): array {
	return [ 'page', 'post' ];
}

/** Le corps de ce contenu est-il confie au client ? */
function djs_contenu_modifiable( int $post_id ): bool {
	$post = get_post( $post_id );
	if ( ! $post || 'publish' !== $post->post_status ) { return false; }
	if ( 'post' === $post->post_type ) { return true; }
	$ids = array_map( 'intval', wp_list_pluck( djs_pages_editables(), 'ID' ) );
	return in_array( (int) $post_id, $ids, true );
}

/** Phrases ecrites dans les gabarits, rendues modifiables. */
function djs_textes_theme(): array {
	// Ces valeurs sont affichees telles quelles sur le site public : elles
	// doivent reproduire a l'identique le texte d'origine des gabarits.
	return [
		'oeuvre_livraison'   => [
			'libelle' => "Fiche d'œuvre — mention de livraison",
			'defaut'  => "Emballage soigné adapté aux œuvres d'art, expédition sécurisée.",
		],
		'presta_livraison'   => [
			'libelle' => 'Fiche de prestation — mention de réservation',
			'defaut'  => 'Prestation réservable selon disponibilités. Les créneaux définitifs seront gérés avec Amelia.',
		],
		'oeuvre_certificat'  => [
			'libelle' => "Fiche d'œuvre — certificat",
			'defaut'  => "Livré avec certificat d'authenticité signé",
		],
		'oeuvre_similaires'  => [
			'libelle' => "Fiche d'œuvre — titre des suggestions",
			'defaut'  => 'Vous aimerez aussi',
		],
		'presta_similaires'  => [
			'libelle' => 'Fiche de prestation — titre des suggestions',
			'defaut'  => 'Autres prestations',
		],
		'oeuvre_vendue'      => [
			'libelle' => "Fiche d'œuvre — message si vendue",
			'defaut'  => "Cette œuvre n'est plus disponible.",
		],
	];
}

/** Valeur courante d'une phrase de gabarit. */
function djs_texte_theme( string $cle ): string {
	$defs = djs_textes_theme();
	if ( ! isset( $defs[ $cle ] ) ) { return ''; }
	$stock = (array) get_option( 'djs_textes_theme', [] );
	$v     = isset( $stock[ $cle ] ) ? (string) $stock[ $cle ] : '';
	return '' !== trim( $v ) ? $v : $defs[ $cle ]['defaut'];
}

/** Nature d'un repere. */
function djs_ref_type( string $ref ): array {
	if ( preg_match( '/^p(\d+)-(\d+)$/', $ref, $m ) ) {
		return [ 'genre' => 'contenu', 'post_id' => (int) $m[1], 'rang' => (int) $m[2] ];
	}
	if ( preg_match( '/^(titre|extrait|menu):(\d+)$/', $ref, $m ) ) {
		return [ 'genre' => $m[1], 'post_id' => (int) $m[2] ];
	}
	if ( preg_match( '/^theme:([a-z0-9_]+)$/', $ref, $m ) ) {
		return [ 'genre' => 'theme', 'cle' => $m[1] ];
	}
	return [ 'genre' => '' ];
}

/** Ce repere designe-t-il quelque chose que le client a le droit de reecrire ? */
function djs_ref_autorise( string $ref ): bool {
	$t = djs_ref_type( $ref );

	switch ( $t['genre'] ) {
		case 'contenu':
			return djs_contenu_modifiable( $t['post_id'] );

		case 'titre':
			$p = get_post( $t['post_id'] );
			if ( ! $p || 'publish' !== $p->post_status ) { return false; }
			return in_array( $p->post_type, [ 'page', 'post', 'product' ], true )
				&& ( 'product' === $p->post_type || djs_contenu_modifiable( $t['post_id'] ) );

		case 'extrait':
			$p = get_post( $t['post_id'] );
			return $p && 'product' === $p->post_type && 'publish' === $p->post_status;

		case 'menu':
			$p = get_post( $t['post_id'] );
			return $p && 'nav_menu_item' === $p->post_type;

		case 'theme':
			return isset( djs_textes_theme()[ $t['cle'] ] );
	}
	return false;
}

/** Valeur actuelle designee par un repere, en HTML. */
function djs_valeur_actuelle( string $ref ): ?string {
	$t = djs_ref_type( $ref );

	switch ( $t['genre'] ) {
		case 'contenu':
			foreach ( djs_unites_page( $t['post_id'] ) as $u ) {
				if ( $u['rang'] === $t['rang'] ) { return $u['html']; }
			}
			return null;

		case 'titre':
			$p = get_post( $t['post_id'] );
			return $p ? $p->post_title : null;

		case 'extrait':
			$p = get_post( $t['post_id'] );
			return $p ? $p->post_excerpt : null;

		case 'menu':
			$p = get_post( $t['post_id'] );
			if ( ! $p ) { return null; }
			return '' !== $p->post_title ? $p->post_title : get_the_title( (int) get_post_meta( $p->ID, '_menu_item_object_id', true ) );

		case 'theme':
			return djs_texte_theme( $t['cle'] );
	}
	return null;
}

/**
 * Applique une modification, quel que soit le genre de repere.
 *
 * Le contenu de page garde son chemin dedie (chirurgie par bornes) ; les
 * autres genres ecrivent dans un champ ou une option.
 */
function djs_appliquer_texte( string $ref, string $nouveau, string $empreinte ) {
	$t = djs_ref_type( $ref );
	if ( '' === $t['genre'] ) {
		return new WP_Error( 'djs_ref', 'Reference de texte invalide.', [ 'status' => 400 ] );
	}
	if ( ! djs_ref_autorise( $ref ) ) {
		return new WP_Error( 'djs_page', 'Ce texte n est pas modifiable ici.', [ 'status' => 403 ] );
	}
	if ( 'contenu' === $t['genre'] ) {
		return djs_appliquer_contenu( $ref, $nouveau, $empreinte );
	}

	$actuel = djs_valeur_actuelle( $ref );
	if ( null === $actuel ) {
		return new WP_Error( 'djs_introuvable', 'Ce texte n existe plus.', [ 'status' => 404 ] );
	}
	if ( $empreinte && $empreinte !== djs_empreinte( $actuel ) ) {
		return new WP_Error(
			'djs_conflit',
			'Ce texte a change depuis l affichage. Rechargez la page avant de le modifier.',
			[ 'status' => 409 ]
		);
	}

	// Un titre ou une entree de menu n'accueille pas de mise en forme.
	$sans_balise = in_array( $t['genre'], [ 'titre', 'menu' ], true );
	$propre      = $sans_balise
		? sanitize_text_field( wp_strip_all_tags( $nouveau ) )
		: trim( wp_kses( $nouveau, djs_balises_autorisees() ) );

	if ( '' === trim( wp_strip_all_tags( $propre ) ) ) {
		return new WP_Error( 'djs_vide', 'Le texte ne peut pas etre vide.', [ 'status' => 400 ] );
	}
	if ( djs_contient_code_court( $propre ) ) {
		return new WP_Error( 'djs_shortcode', 'Ce texte contient un code reserve a l affichage du site.', [ 'status' => 400 ] );
	}
	if ( $propre === $actuel ) {
		return [ 'modifie' => false, 'ref' => $ref, 'html' => $propre, 'empreinte' => djs_empreinte( $propre ) ];
	}

	switch ( $t['genre'] ) {
		case 'titre':
		case 'menu':
			$r = djs_enregistrer_post( [ 'ID' => $t['post_id'], 'post_title' => $propre ] );
			if ( is_wp_error( $r ) ) { return $r; }
			break;

		case 'extrait':
			$r = djs_enregistrer_post( [ 'ID' => $t['post_id'], 'post_excerpt' => $propre ] );
			if ( is_wp_error( $r ) ) { return $r; }
			break;

		case 'theme':
			$stock              = (array) get_option( 'djs_textes_theme', [] );
			$stock[ $t['cle'] ] = $propre;
			update_option( 'djs_textes_theme', $stock, false );
			break;
	}

	djs_journaliser( isset( $t['post_id'] ) ? (int) $t['post_id'] : 0, $ref, $actuel, $propre );

	return [ 'modifie' => true, 'ref' => $ref, 'html' => $propre, 'empreinte' => djs_empreinte( $propre ) ];
}

/**
 * Accroches transmises au navigateur.
 *
 * Pour ce qui n'est pas dans post_content, on ne peut pas poser l'attribut
 * a la source sans risquer d'abimer d'autres usages du meme texte (un titre
 * sert aussi d'attribut title, de balise <title>, de fil d'Ariane…). On
 * indique donc a l'editeur ou trouver l'element dans la page.
 */
function djs_ancrages(): array {
	$ancrages = [];
	$pose = function ( string $selecteur, string $ref ) use ( &$ancrages ): void {
		$valeur = djs_valeur_actuelle( $ref );
		if ( null === $valeur || ! djs_ref_autorise( $ref ) ) { return; }
		$ancrages[] = [
			'selecteur' => $selecteur,
			'ref'       => $ref,
			'sig'       => djs_empreinte( $valeur ),
		];
	};

	if ( is_singular() ) {
		$id   = (int) get_queried_object_id();
		$type = get_post_type( $id );

		if ( in_array( $type, [ 'page', 'post' ], true ) ) {
			$pose( '.entry-title', 'titre:' . $id );
		}

		if ( 'product' === $type ) {
			$pose( '.artwork-single__title', 'titre:' . $id );
			$pose( '.artwork-single__description-lead', 'extrait:' . $id );
		}
	}

	return $ancrages;
}

/**
 * Entrees de menu : l'attribut se pose directement sur le lien.
 *
 * Le libellé affiche vit dans post_title de l'entree de menu, pas dans la
 * page vers laquelle elle pointe.
 */
add_filter( 'nav_menu_link_attributes', function ( $atts, $item ) {
	if ( ! djs_peut_editer_textes() || empty( $item->ID ) ) { return $atts; }
	$ref = 'menu:' . (int) $item->ID;
	if ( ! djs_ref_autorise( $ref ) ) { return $atts; }
	$valeur = djs_valeur_actuelle( $ref );
	if ( null === $valeur ) { return $atts; }
	$atts['data-djs-ref'] = $ref;
	$atts['data-djs-sig'] = djs_empreinte( $valeur );
	return $atts;
}, 10, 2 );

// ─────────────────────────────────────────────────────────────────────────────
// 9. Catalogue en sections, pour une navigation page par page
// ─────────────────────────────────────────────────────────────────────────────

/** Nom lisible d'un genre de repere, pour un lecteur non technique. */
function djs_libelle_unite( string $ref, string $tag = '' ): string {
	$t = djs_ref_type( $ref );
	switch ( $t['genre'] ) {
		case 'titre':
			return 'Titre de la page';
		case 'menu':
			return 'Entree du menu';
		case 'extrait':
			return "Description de l'oeuvre";
		case 'theme':
			$defs = djs_textes_theme();
			return $defs[ $t['cle'] ]['libelle'] ?? 'Phrase du site';
	}
	$noms = [
		'p' => 'Paragraphe', 'h1' => 'Grand titre', 'h2' => 'Titre',
		'h3' => 'Sous-titre', 'h4' => 'Sous-titre', 'h5' => 'Sous-titre', 'h6' => 'Sous-titre',
		'li' => 'Point de liste', 'blockquote' => 'Citation', 'figcaption' => 'Legende',
		'label' => 'Etiquette de formulaire', 'button' => 'Bouton', 'summary' => 'Resume depliable',
		'td' => 'Cellule', 'th' => 'En-tete de tableau', 'dt' => 'Terme', 'dd' => 'Definition',
	];
	return $noms[ $tag ] ?? 'Bloc';
}

/** Fabrique une entree de catalogue a partir d'un repere. */
function djs_unite_depuis_ref( string $ref, string $url_page, string $tag = '' ): ?array {
	$valeur = djs_valeur_actuelle( $ref );
	if ( null === $valeur || '' === trim( wp_strip_all_tags( (string) $valeur ) ) ) { return null; }
	return [
		'ref'       => $ref,
		'libelle'   => djs_libelle_unite( $ref, $tag ),
		'html'      => (string) $valeur,
		'texte'     => trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( (string) $valeur ) ) ),
		'empreinte' => djs_empreinte( (string) $valeur ),
		'lien'      => $url_page ? $url_page . '#djs-' . rawurlencode( $ref ) : '',
	];
}

/**
 * Catalogue groupe en sections navigables.
 *
 * Une section = un ecran de la page d'administration. Les 276 textes du site
 * tiennent ainsi en une quinzaine d'ecrans courts plutot qu'en un seul
 * rouleau interminable.
 */
function djs_catalogue_sections(): array {
	$sections = [];

	// ── Pages et articles ───────────────────────────────────────────────
	$contenus = djs_pages_editables();
	$articles = get_posts( [
		'post_type'   => 'post',
		'post_status' => 'publish',
		'numberposts' => -1,
		'orderby'     => 'date',
		'order'       => 'DESC',
	] );

	foreach ( array_merge( $contenus, $articles ) as $p ) {
		$id     = (int) $p->ID;
		$url    = (string) get_permalink( $p );
		$unites = [];

		$titre = djs_unite_depuis_ref( 'titre:' . $id, $url );
		if ( $titre ) { $unites[] = $titre; }

		foreach ( djs_unites_page( $id ) as $u ) {
			$e = djs_unite_depuis_ref( $u['ref'], $url, $u['tag'] );
			if ( $e ) { $unites[] = $e; }
		}
		if ( ! $unites ) { continue; }

		$langue = djs_langue( $id );
		$sections[] = [
			'cle'    => 'c' . $id,
			'groupe' => 'post' === $p->post_type
				? 'Articles du blog'
				: ( 'en' === $langue ? 'Pages en anglais' : 'Pages du site' ),
			'titre'  => $p->post_title,
			'url'    => $url,
			'unites' => $unites,
		];
	}

	// ── Menu de navigation ──────────────────────────────────────────────
	$unites = [];
	foreach ( wp_get_nav_menus() as $menu ) {
		foreach ( (array) wp_get_nav_menu_items( $menu->term_id ) as $item ) {
			$e = djs_unite_depuis_ref( 'menu:' . (int) $item->ID, home_url( '/' ) );
			if ( $e ) { $unites[] = $e; }
		}
	}
	if ( $unites ) {
		$sections[] = [
			'cle'    => 'menu',
			'groupe' => 'Navigation',
			'titre'  => 'Menu du site',
			'url'    => home_url( '/' ),
			'unites' => $unites,
		];
	}

	// ── Phrases ecrites dans les gabarits ───────────────────────────────
	$exemple = get_posts( [ 'post_type' => 'product', 'post_status' => 'publish', 'numberposts' => 1 ] );
	$url_ex  = $exemple ? (string) get_permalink( $exemple[0] ) : '';
	$unites  = [];
	foreach ( array_keys( djs_textes_theme() ) as $cle ) {
		$e = djs_unite_depuis_ref( 'theme:' . $cle, $url_ex );
		if ( $e ) { $unites[] = $e; }
	}
	if ( $unites ) {
		$sections[] = [
			'cle'    => 'theme',
			'groupe' => 'Navigation',
			'titre'  => "Phrases des fiches d'oeuvre",
			'url'    => $url_ex,
			'unites' => $unites,
		];
	}

	return $sections;
}
