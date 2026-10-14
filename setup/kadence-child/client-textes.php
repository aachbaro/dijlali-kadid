<?php
/**
 * client-textes.php — Page « Les textes du site » du mode client.
 *
 * Le site compte pres de 300 textes modifiables. Les presenter d'un seul
 * tenant rendait la page inutilisable : on navigue donc section par section,
 * une page du site a la fois, avec une recherche qui traverse l'ensemble.
 *
 * L'analyse et l'ecriture vivent dans l'extension djilali-suggestions
 * (inc/textes.php) : ici on ne fait que presenter et appeler.
 *
 * @package kadence-child
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Adresse de la page, avec les parametres demandes. */
function galerie_textes_lien( array $args = [] ): string {
	return add_query_arg(
		array_merge( [ 'page' => 'galerie-textes' ], $args ),
		admin_url( 'admin.php' )
	);
}

/** Affiche un champ modifiable. */
function galerie_textes_champ( array $u ): void {
	$dernier = function_exists( 'djs_journal_dernier' ) ? djs_journal_dernier( $u['ref'] ) : null;
	?>
	<div class="galerie-texte" data-ref="<?php echo esc_attr( $u['ref'] ); ?>">
		<div class="galerie-texte-entete">
			<span class="galerie-texte-type"><?php echo esc_html( $u['libelle'] ); ?></span>
			<?php if ( $dernier ) : ?>
				<span class="galerie-texte-modifie">
					modifie le <?php echo esc_html( mysql2date( 'j F Y \à H\hi', $dernier['quand'] ) ); ?>
				</span>
			<?php endif; ?>
		</div>

		<div class="galerie-texte-zone" contenteditable="true"
		     role="textbox" aria-multiline="true"
		     aria-label="<?php echo esc_attr( $u['libelle'] . ' : ' . mb_substr( $u['texte'], 0, 60 ) ); ?>"
		     data-origine="<?php echo esc_attr( $u['html'] ); ?>"
		     data-empreinte="<?php echo esc_attr( $u['empreinte'] ); ?>"><?php
			echo wp_kses( $u['html'], djs_balises_autorisees() );
		?></div>

		<div class="galerie-texte-actions">
			<button type="button" class="button button-primary galerie-texte-enregistrer" disabled>Enregistrer</button>
			<button type="button" class="button galerie-texte-annuler" disabled>Annuler ma saisie</button>
			<?php if ( $u['lien'] ) : ?>
				<a class="button" href="<?php echo esc_url( $u['lien'] ); ?>" target="_blank" rel="noopener">Voir sur le site ↗</a>
			<?php endif; ?>
			<?php if ( $dernier ) : ?>
				<button type="button" class="button galerie-texte-restaurer">Retablir le texte precedent</button>
			<?php endif; ?>
			<span class="galerie-texte-retour" role="status"></span>
		</div>
	</div>
	<?php
}

/** Page « Les textes du site ». */
function galerie_client_textes_page(): void {
	if ( ! function_exists( 'djs_catalogue_sections' ) || ! function_exists( 'djs_peut_editer_textes' ) ) {
		echo '<div class="wrap"><h1>Les textes du site</h1><div class="notice notice-error"><p>'
		   . 'Le module d edition des textes n est pas charge.</p></div></div>';
		return;
	}
	if ( ! djs_peut_editer_textes() ) {
		wp_die( 'Acces refuse.' );
	}

	$sections  = djs_catalogue_sections();
	$recherche = trim( (string) sanitize_text_field( wp_unslash( $_GET['s'] ?? '' ) ) );
	$demandee  = sanitize_key( wp_unslash( $_GET['section'] ?? '' ) );

	$total = 0;
	foreach ( $sections as $s ) { $total += count( $s['unites'] ); }

	// Correspondances de la recherche, section par section.
	$resultats = [];
	if ( '' !== $recherche ) {
		$besoin = mb_strtolower( $recherche );
		foreach ( $sections as $s ) {
			$trouves = array_values( array_filter(
				$s['unites'],
				fn( $u ) => false !== mb_strpos( mb_strtolower( $u['texte'] ), $besoin )
			) );
			if ( $trouves ) {
				$resultats[] = array_merge( $s, [ 'unites' => $trouves ] );
			}
		}
	}

	// Section affichee : celle demandee, sinon la premiere.
	$courante = null;
	if ( '' === $recherche ) {
		foreach ( $sections as $s ) {
			if ( $s['cle'] === $demandee ) { $courante = $s; break; }
		}
		if ( ! $courante && $sections ) { $courante = $sections[0]; }
	}

	// Regroupement pour le volet de gauche.
	$groupes = [];
	foreach ( $sections as $s ) { $groupes[ $s['groupe'] ][] = $s; }
	?>
	<div class="wrap galerie-client-page galerie-textes">
		<h1>Les textes du site</h1>
		<p class="galerie-client-intro">
			Choisissez une page a gauche, modifiez le texte, puis cliquez sur
			<strong>Enregistrer</strong> : le site est mis a jour immediatement.
			<strong>Voir sur le site</strong> ouvre la page dans un nouvel onglet,
			a l endroit exact du texte.
		</p>

		<form method="get" class="galerie-textes-recherche">
			<input type="hidden" name="page" value="galerie-textes">
			<label for="galerie-textes-s" class="screen-reader-text">Rechercher un texte</label>
			<input type="search" id="galerie-textes-s" name="s" class="regular-text"
			       value="<?php echo esc_attr( $recherche ); ?>"
			       placeholder="Rechercher dans les <?php echo (int) $total; ?> textes du site…">
			<button type="submit" class="button">Rechercher</button>
			<?php if ( '' !== $recherche ) : ?>
				<a class="button-link" href="<?php echo esc_url( galerie_textes_lien() ); ?>">Effacer la recherche</a>
			<?php endif; ?>
		</form>

		<div class="galerie-textes-colonnes">

			<nav class="galerie-textes-volet" aria-label="Pages du site">
				<?php foreach ( $groupes as $nom => $liste ) : ?>
					<p class="galerie-textes-groupe"><?php echo esc_html( $nom ); ?></p>
					<ul>
						<?php foreach ( $liste as $s ) :
							$actif = ( $courante && $s['cle'] === $courante['cle'] );
							?>
							<li>
								<a class="<?php echo $actif ? 'est-actif' : ''; ?>"
								   href="<?php echo esc_url( galerie_textes_lien( [ 'section' => $s['cle'] ] ) ); ?>">
									<span class="galerie-textes-nom"><?php echo esc_html( $s['titre'] ); ?></span>
									<span class="galerie-textes-nb"><?php echo count( $s['unites'] ); ?></span>
								</a>
							</li>
						<?php endforeach; ?>
					</ul>
				<?php endforeach; ?>
			</nav>

			<div class="galerie-textes-contenu">
				<?php if ( '' !== $recherche ) : ?>

					<?php
					$nb = 0;
					foreach ( $resultats as $r ) { $nb += count( $r['unites'] ); }
					?>
					<h2>
						<?php printf(
							esc_html( _n( '%1$d texte contenant « %2$s »', '%1$d textes contenant « %2$s »', $nb, 'kadence-child' ) ),
							(int) $nb,
							esc_html( $recherche )
						); ?>
					</h2>

					<?php if ( ! $nb ) : ?>
						<p>Aucun texte ne correspond. Essayez un mot plus court.</p>
					<?php endif; ?>

					<?php foreach ( $resultats as $r ) : ?>
						<h3 class="galerie-textes-origine">
							<?php echo esc_html( $r['titre'] ); ?>
							<a class="button button-small"
							   href="<?php echo esc_url( galerie_textes_lien( [ 'section' => $r['cle'] ] ) ); ?>">
								Ouvrir cette page
							</a>
						</h3>
						<?php foreach ( $r['unites'] as $u ) { galerie_textes_champ( $u ); } ?>
					<?php endforeach; ?>

				<?php elseif ( $courante ) : ?>

					<h2 class="galerie-textes-titre-section">
						<?php echo esc_html( $courante['titre'] ); ?>
						<span class="galerie-textes-compte"><?php echo count( $courante['unites'] ); ?> textes</span>
						<?php if ( $courante['url'] ) : ?>
							<a class="button button-small" href="<?php echo esc_url( $courante['url'] ); ?>"
							   target="_blank" rel="noopener">Voir la page ↗</a>
						<?php endif; ?>
					</h2>

					<?php foreach ( $courante['unites'] as $u ) { galerie_textes_champ( $u ); } ?>

				<?php else : ?>
					<p><strong>Aucun texte modifiable n a ete trouve.</strong></p>
				<?php endif; ?>
			</div>
		</div>
	</div>

	<script>
	( function () {
		'use strict';

		var API   = <?php echo wp_json_encode( rest_url( 'djilali/v1/' ) ); ?>;
		var NONCE = <?php echo wp_json_encode( wp_create_nonce( 'wp_rest' ) ); ?>;

		function retour( bloc, message, type ) {
			var el = bloc.querySelector( '.galerie-texte-retour' );
			el.textContent = message;
			el.className   = 'galerie-texte-retour' + ( type ? ' est-' + type : '' );
		}

		function appeler( route, charge, bloc, apresSucces ) {
			fetch( API + route, {
				method:  'POST',
				headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': NONCE },
				body:    JSON.stringify( charge ),
			} )
			.then( function ( r ) { return r.json().then( function ( d ) { return { ok: r.ok, d: d }; } ); } )
			.then( function ( res ) {
				if ( ! res.ok || ! res.d.success ) {
					throw new Error( ( res.d && res.d.message ) || 'Echec de l enregistrement.' );
				}
				apresSucces( res.d );
			} )
			.catch( function ( e ) { retour( bloc, '✗ ' + e.message, 'erreur' ); } );
		}

		var enCours = 0;

		document.querySelectorAll( '.galerie-texte' ).forEach( function ( bloc ) {
			var zone        = bloc.querySelector( '.galerie-texte-zone' );
			var enregistrer = bloc.querySelector( '.galerie-texte-enregistrer' );
			var annuler     = bloc.querySelector( '.galerie-texte-annuler' );
			var restaurer   = bloc.querySelector( '.galerie-texte-restaurer' );

			function modifie() {
				return zone.innerHTML.trim() !== ( zone.dataset.origine || '' ).trim();
			}
			function rafraichir() {
				var avant = bloc.classList.contains( 'est-modifie' );
				var m = modifie();
				enregistrer.disabled = ! m;
				annuler.disabled     = ! m;
				bloc.classList.toggle( 'est-modifie', m );
				if ( avant !== m ) { enCours += m ? 1 : -1; }
			}

			zone.addEventListener( 'input', function () { rafraichir(); retour( bloc, '', '' ); } );

			// Le collage arrive en texte brut : pas de mise en forme parasite.
			zone.addEventListener( 'paste', function ( e ) {
				e.preventDefault();
				var t = ( e.clipboardData || window.clipboardData ).getData( 'text' );
				document.execCommand( 'insertText', false, t );
			} );

			annuler.addEventListener( 'click', function () {
				zone.innerHTML = zone.dataset.origine || '';
				rafraichir();
				retour( bloc, '', '' );
			} );

			enregistrer.addEventListener( 'click', function () {
				enregistrer.disabled = true;
				retour( bloc, 'Enregistrement…', '' );
				appeler( 'texte', {
					ref:       bloc.dataset.ref,
					html:      zone.innerHTML,
					empreinte: zone.dataset.empreinte,
				}, bloc, function ( d ) {
					zone.innerHTML         = d.html;
					zone.dataset.origine   = d.html;
					zone.dataset.empreinte = d.empreinte;
					rafraichir();
					retour( bloc, '✓ Enregistre', 'ok' );
				} );
			} );

			if ( restaurer ) {
				restaurer.addEventListener( 'click', function () {
					retour( bloc, 'Restauration…', '' );
					appeler( 'texte-annuler', { ref: bloc.dataset.ref }, bloc, function ( d ) {
						zone.innerHTML         = d.html;
						zone.dataset.origine   = d.html;
						zone.dataset.empreinte = d.empreinte;
						rafraichir();
						retour( bloc, '✓ Texte precedent retabli', 'ok' );
					} );
				} );
			}
		} );

		// Changer de page en laissant une saisie non enregistree la perdrait.
		window.addEventListener( 'beforeunload', function ( e ) {
			if ( enCours > 0 ) { e.preventDefault(); e.returnValue = ''; }
		} );
	}() );
	</script>
	<?php
}

// ─────────────────────────────────────────────────────────────────────────────
// Enregistrement du menu et habillage
// ─────────────────────────────────────────────────────────────────────────────

add_action( 'admin_menu', function (): void {
	add_submenu_page(
		'galerie-client',
		'Les textes du site',
		'Les textes du site',
		'edit_posts',
		'galerie-textes',
		'galerie_client_textes_page'
	);
}, 11 );

add_action( 'admin_head', function (): void {
	$ecran = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	if ( ! $ecran || false === strpos( (string) $ecran->id, 'galerie-textes' ) ) { return; }
	echo '<style>
		.galerie-textes-recherche { align-items: center; display: flex; gap: 8px; margin: 16px 0 20px; }
		.galerie-textes-recherche input[type=search] { max-width: 420px; width: 100%; }

		.galerie-textes-colonnes { align-items: start; display: grid; gap: 22px;
			grid-template-columns: minmax(200px, 260px) minmax(0, 1fr); }
		@media (max-width: 782px) { .galerie-textes-colonnes { grid-template-columns: 1fr; } }

		.galerie-textes-volet { background: #fff; border: 1px solid #dcdcde; max-height: calc(100vh - 200px);
			overflow-y: auto; padding: 6px 0 10px; position: sticky; top: 46px; }
		.galerie-textes-groupe { color: #646970; font-size: 11px; font-weight: 600; letter-spacing: .06em;
			margin: 12px 14px 4px; text-transform: uppercase; }
		.galerie-textes-volet ul { margin: 0; }
		.galerie-textes-volet li { margin: 0; }
		.galerie-textes-volet a { align-items: baseline; color: #2c3338; display: flex; gap: 8px;
			padding: 6px 14px; text-decoration: none; }
		.galerie-textes-volet a:hover { background: #f6f7f7; }
		.galerie-textes-volet a.est-actif { background: #2271b1; color: #fff; font-weight: 600; }
		.galerie-textes-volet a.est-actif .galerie-textes-nb { background: rgba(255,255,255,.25); color: #fff; }
		.galerie-textes-nom { flex: 1; }
		.galerie-textes-nb { background: #f0f0f1; border-radius: 9px; color: #646970;
			font-size: 11px; padding: 1px 7px; }

		.galerie-textes-contenu { min-width: 0; }
		.galerie-textes-titre-section, .galerie-textes-origine { align-items: center; display: flex;
			flex-wrap: wrap; gap: 12px; margin-top: 0; }
		.galerie-textes-origine { border-top: 1px solid #dcdcde; margin-top: 26px; padding-top: 18px; }
		.galerie-textes-compte { color: #646970; font-size: 12px; font-weight: 400; }

		.galerie-texte { background: #fff; border: 1px solid #dcdcde; margin-bottom: 10px; padding: 12px 14px; }
		.galerie-texte.est-modifie { background: #fcf9e8; border-color: #dba617; }
		.galerie-texte-entete { align-items: baseline; display: flex; gap: 10px; margin-bottom: 6px; }
		.galerie-texte-type { color: #646970; font-size: 11px; letter-spacing: .04em; text-transform: uppercase; }
		.galerie-texte-modifie { color: #996800; font-size: 11px; }
		.galerie-texte-zone { background: #fff; border: 1px solid #8c8f94; border-radius: 3px;
			line-height: 1.6; min-height: 40px; padding: 8px 10px; }
		.galerie-texte-zone:focus { border-color: #2271b1; box-shadow: 0 0 0 1px #2271b1; outline: 2px solid transparent; }
		.galerie-texte-actions { align-items: center; display: flex; flex-wrap: wrap; gap: 8px; margin-top: 8px; }
		.galerie-texte-retour { font-size: 12px; }
		.galerie-texte-retour.est-ok { color: #007017; }
		.galerie-texte-retour.est-erreur { color: #b32d2e; }
	</style>';
} );
