<?php
/**
 * client-emplacements.php — Les emplacements de photo du site.
 *
 * Bloc affiche en tete de « Mes photos » : chaque endroit du site ou une
 * photo est attendue, avec son etat et un bouton pour en choisir une dans la
 * bibliotheque. Les emplacements vides sont presentes en premier.
 *
 * @package kadence-child
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Le selecteur de la bibliotheque n'est charge que sur la page des photos. */
add_action( 'admin_enqueue_scripts', function ( $hook ): void {
	if ( false === strpos( (string) $hook, 'galerie-medias' ) ) { return; }
	if ( ! current_user_can( 'upload_files' ) ) { return; }
	wp_enqueue_media();
} );

/** Traite les formulaires du bloc. Renvoie les avis a afficher. */
function galerie_emplacements_traiter(): array {
	$avis = [];

	if ( isset( $_POST['galerie_emplacement_ref'] ) ) {
		check_admin_referer( 'galerie_emplacements' );
		$ref    = sanitize_text_field( wp_unslash( $_POST['galerie_emplacement_ref'] ) );
		$action = sanitize_key( wp_unslash( $_POST['galerie_emplacement_action'] ?? 'definir' ) );

		if ( 'vider' === $action ) {
			$res = djs_emplacement_vider( $ref );
		} else {
			$id  = absint( $_POST['galerie_emplacement_photo'] ?? 0 );
			$res = $id
				? djs_emplacement_definir( $ref, $id )
				: [ 'ok' => false, 'message' => 'Choisissez d abord une photo.' ];
		}
		$avis[] = [ $res['ok'] ? 'success' : 'error', $res['message'] ];
	}

	return $avis;
}

/** Affiche le bloc des emplacements. */
function galerie_client_emplacements_bloc(): void {
	if ( ! function_exists( 'djs_emplacements' ) ) { return; }
	if ( ! current_user_can( 'upload_files' ) ) { return; }

	foreach ( galerie_emplacements_traiter() as [ $type, $texte ] ) {
		printf( '<div class="notice notice-%s is-dismissible"><p>%s</p></div>', esc_attr( $type ), esc_html( $texte ) );
	}

	$emplacements = djs_emplacements();
	if ( ! $emplacements ) { return; }

	$vides = count( array_filter( $emplacements, fn( $e ) => $e['vide'] ) );
	?>
	<section class="galerie-emplacements">
		<h2>
			Les photos des pages du site
			<?php if ( $vides ) : ?>
				<span class="galerie-emplacements-alerte"><?php
					printf( esc_html( _n( '%d emplacement vide', '%d emplacements vides', $vides, 'kadence-child' ) ), (int) $vides );
				?></span>
			<?php endif; ?>
		</h2>
		<p class="galerie-emplacements-aide">
			Ce sont les endroits du site qui attendent une photo : le bandeau de l accueil,
			le portrait de la page A propos, les prestations.
			<strong>Choisir une photo</strong> ouvre votre bibliotheque, ou vous pouvez aussi
			en televerser une nouvelle. Le site est mis a jour aussitot.
		</p>

		<div class="galerie-emplacements-grille">
			<?php foreach ( $emplacements as $e ) : ?>
				<article class="galerie-emplacement <?php echo $e['vide'] ? 'est-vide' : ''; ?>">

					<div class="galerie-emplacement-apercu">
						<?php if ( $e['attachment'] ) : ?>
							<?php echo wp_get_attachment_image( $e['attachment'], 'medium', false, [ 'alt' => '' ] ); ?>
						<?php elseif ( $e['url'] ) : ?>
							<img src="<?php echo esc_url( $e['url'] ); ?>" alt="">
						<?php else : ?>
							<span class="galerie-emplacement-trou">Aucune photo</span>
						<?php endif; ?>
					</div>

					<h3><?php echo esc_html( $e['contexte'] ); ?></h3>
					<p class="galerie-emplacement-nature"><?php echo esc_html( $e['libelle'] ); ?></p>

					<?php if ( $e['vide'] ) : ?>
						<p class="galerie-emplacement-etat">
							L image attendue ici n existe plus : l emplacement s affiche vide sur le site.
						</p>
					<?php endif; ?>

					<form method="post" class="galerie-emplacement-form">
						<?php wp_nonce_field( 'galerie_emplacements' ); ?>
						<input type="hidden" name="galerie_emplacement_ref" value="<?php echo esc_attr( $e['ref'] ); ?>">
						<input type="hidden" name="galerie_emplacement_action" value="definir">
						<input type="hidden" name="galerie_emplacement_photo" value="" class="galerie-emplacement-photo">
						<button type="button" class="button button-primary galerie-emplacement-choisir">
							<?php echo $e['vide'] ? 'Choisir une photo' : 'Changer la photo'; ?>
						</button>
					</form>

					<div class="galerie-emplacement-liens">
						<?php if ( $e['page_url'] ) : ?>
							<a href="<?php echo esc_url( $e['page_url'] ); ?>" target="_blank" rel="noopener">Voir la page ↗</a>
						<?php endif; ?>
						<?php if ( ! $e['vide'] && 0 === strpos( $e['ref'], 'vignette:' ) ) : ?>
							<form method="post" onsubmit="return confirm('Retirer la photo de cette prestation ?');">
								<?php wp_nonce_field( 'galerie_emplacements' ); ?>
								<input type="hidden" name="galerie_emplacement_ref" value="<?php echo esc_attr( $e['ref'] ); ?>">
								<input type="hidden" name="galerie_emplacement_action" value="vider">
								<button type="submit" class="button-link galerie-emplacement-retirer">Retirer</button>
							</form>
						<?php endif; ?>
					</div>
				</article>
			<?php endforeach; ?>
		</div>
	</section>

	<script>
	( function () {
		'use strict';
		if ( ! window.wp || ! wp.media ) { return; }

		document.querySelectorAll( '.galerie-emplacement-choisir' ).forEach( function ( bouton ) {
			var form   = bouton.closest( 'form' );
			var champ  = form.querySelector( '.galerie-emplacement-photo' );
			var cadre  = null;

			bouton.addEventListener( 'click', function () {
				if ( ! cadre ) {
					cadre = wp.media( {
						title:    'Choisir une photo pour cet emplacement',
						library:  { type: 'image' },
						button:   { text: 'Mettre cette photo' },
						multiple: false,
					} );
					cadre.on( 'select', function () {
						var choix = cadre.state().get( 'selection' ).first();
						if ( ! choix ) { return; }
						champ.value = choix.id;
						bouton.disabled    = true;
						bouton.textContent = 'Enregistrement…';
						form.submit();
					} );
				}
				cadre.open();
			} );
		} );
	}() );
	</script>
	<?php
}

add_action( 'admin_head', function (): void {
	$ecran = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	if ( ! $ecran || false === strpos( (string) $ecran->id, 'galerie-medias' ) ) { return; }
	echo '<style>
		.galerie-emplacements { margin: 18px 0 30px; }
		.galerie-emplacements h2 { align-items: center; display: flex; flex-wrap: wrap; gap: 12px; margin-bottom: 4px; }
		.galerie-emplacements-alerte { background: #b32d2e; border-radius: 10px; color: #fff;
			font-size: 12px; font-weight: 600; padding: 2px 10px; }
		.galerie-emplacements-aide { color: #50575e; margin: 0 0 14px; max-width: 760px; }
		.galerie-emplacements-grille { display: grid; gap: 16px;
			grid-template-columns: repeat(auto-fill, minmax(230px, 1fr)); }
		.galerie-emplacement { background: #fff; border: 1px solid #dcdcde; padding: 12px; }
		.galerie-emplacement.est-vide { border-color: #b32d2e; border-left-width: 4px; }
		.galerie-emplacement-apercu { align-items: center; background: #f6f7f7; display: flex;
			height: 150px; justify-content: center; margin-bottom: 10px; overflow: hidden; }
		.galerie-emplacement-apercu img { height: 100%; object-fit: cover; width: 100%; }
		.galerie-emplacement-trou { color: #b32d2e; font-size: 13px; }
		.galerie-emplacement h3 { font-size: 14px; margin: 0 0 2px; }
		.galerie-emplacement-nature { color: #646970; font-size: 12px; margin: 0 0 8px; }
		.galerie-emplacement-etat { background: #fcf0f1; border-radius: 3px; color: #8a2424;
			font-size: 12px; margin: 0 0 10px; padding: 7px 9px; }
		.galerie-emplacement-form { margin-bottom: 8px; }
		.galerie-emplacement-liens { align-items: center; display: flex; flex-wrap: wrap; gap: 12px; font-size: 12px; }
		.galerie-emplacement-retirer { color: #b32d2e; }
	</style>';
} );
