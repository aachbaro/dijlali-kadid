<?php
/**
 * client-apports.php — Page « Ce que je veux ajouter » du mode client.
 *
 * Le client depose de la matiere pour une page donnee : un enregistrement
 * audio, une photo, un document, et une note qui explique ce qu'il voudrait
 * en faire. Rien ne part en ligne : Adam integre et met en forme ensuite.
 *
 * @package kadence-child
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Presente un fichier joint : lecteur audio, vignette ou lien. */
function galerie_apport_apercu_fichier( int $id ): string {
	$url  = wp_get_attachment_url( $id );
	$mime = (string) get_post_mime_type( $id );
	$nom  = basename( (string) get_attached_file( $id ) );
	$taille = '';
	$chemin = get_attached_file( $id );
	if ( $chemin && file_exists( $chemin ) ) {
		$taille = ' <span class="galerie-apport-poids">' . esc_html( size_format( (int) filesize( $chemin ) ) ) . '</span>';
	}

	if ( ! $url ) {
		return '<p class="galerie-apport-manquant">Fichier introuvable (#' . (int) $id . ')</p>';
	}

	if ( 0 === strpos( $mime, 'image/' ) ) {
		return '<figure class="galerie-apport-fichier">'
			. wp_get_attachment_image( $id, 'medium', false, [ 'alt' => $nom ] )
			. '<figcaption><a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">'
			. esc_html( $nom ) . '</a>' . $taille . '</figcaption></figure>';
	}

	if ( 0 === strpos( $mime, 'audio/' ) ) {
		return '<div class="galerie-apport-fichier">'
			. '<audio controls preload="none" src="' . esc_url( $url ) . '"></audio>'
			. '<div><a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">'
			. esc_html( $nom ) . '</a>' . $taille . '</div></div>';
	}

	if ( 0 === strpos( $mime, 'video/' ) ) {
		return '<div class="galerie-apport-fichier">'
			. '<video controls preload="none" src="' . esc_url( $url ) . '"></video>'
			. '<div><a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">'
			. esc_html( $nom ) . '</a>' . $taille . '</div></div>';
	}

	return '<div class="galerie-apport-fichier galerie-apport-doc">'
		. '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">'
		. esc_html( $nom ) . '</a>' . $taille . '</div>';
}

/** Page « Ce que je veux ajouter ». */
function galerie_client_apports_page(): void {
	if ( ! function_exists( 'djs_apport_peut' ) ) {
		echo '<div class="wrap"><h1>Ce que je veux ajouter</h1><div class="notice notice-error"><p>'
		   . 'Le module des apports n est pas charge.</p></div></div>';
		return;
	}
	if ( ! djs_apport_peut() ) {
		wp_die( 'Acces refuse.' );
	}

	$avis = [];

	// ── Traitement des formulaires ──────────────────────────────────────────
	if ( isset( $_POST['galerie_apport_action'] ) ) {
		check_admin_referer( 'galerie_apports' );
		$action = sanitize_key( wp_unslash( $_POST['galerie_apport_action'] ) );

		if ( 'ajouter' === $action ) {
			$cible = sanitize_text_field( wp_unslash( $_POST['apport_cible'] ?? '' ) );
			$note  = trim( (string) wp_unslash( $_POST['apport_note'] ?? '' ) );
			$note  = wp_kses_post( $note );

			$a_des_fichiers = isset( $_FILES['apport_fichiers']['name'] )
				&& is_array( $_FILES['apport_fichiers']['name'] )
				&& '' !== implode( '', $_FILES['apport_fichiers']['name'] );

			if ( ! djs_apport_cible_valide( $cible ) ) {
				$avis[] = [ 'error', 'Choisissez d abord la page concernee.' ];
			} elseif ( '' === $note && ! $a_des_fichiers ) {
				$avis[] = [ 'error', 'Ecrivez une note ou joignez au moins un fichier.' ];
			} else {
				$info = djs_apport_cible_info( $cible );

				$apport_id = wp_insert_post( [
					'post_type'    => DJS_APPORT_TYPE,
					'post_status'  => 'publish',
					'post_title'   => $info['label'],
					'post_content' => $note,
					'post_author'  => get_current_user_id(),
					'meta_input'   => [
						'_apport_cible'  => $cible,
						'_apport_statut' => 'a_traiter',
					],
				], true );

				if ( is_wp_error( $apport_id ) ) {
					$avis[] = [ 'error', 'Enregistrement impossible : ' . $apport_id->get_error_message() ];
				} else {
					$ids = [];
					if ( $a_des_fichiers ) {
						$envoi = djs_apport_televerser( $_FILES['apport_fichiers'], $info['label'] );
						$ids   = $envoi['ids'];
						foreach ( $envoi['erreurs'] as $e ) {
							$avis[] = [ 'error', $e ];
						}
					}
					djs_apport_definir_fichiers( (int) $apport_id, $ids );

					$avis[] = [ 'success', sprintf(
						'Enregistre pour « %s »%s.',
						$info['label'],
						$ids ? sprintf( ' avec %d fichier%s', count( $ids ), count( $ids ) > 1 ? 's' : '' ) : ''
					) ];
				}
			}
		}

		$id = absint( $_POST['apport_id'] ?? 0 );
		$ap = $id ? get_post( $id ) : null;

		if ( $ap && DJS_APPORT_TYPE === $ap->post_type ) {
			if ( 'modifier_note' === $action ) {
				wp_update_post( [
					'ID'           => $id,
					'post_content' => wp_kses_post( (string) wp_unslash( $_POST['apport_note'] ?? '' ) ),
				] );
				$avis[] = [ 'success', 'Note mise a jour.' ];

			} elseif ( 'ajouter_fichiers' === $action ) {
				$info  = djs_apport_cible_info( (string) get_post_meta( $id, '_apport_cible', true ) );
				$envoi = djs_apport_televerser( $_FILES['apport_fichiers'] ?? [], $info['label'] );
				foreach ( $envoi['erreurs'] as $e ) { $avis[] = [ 'error', $e ]; }
				if ( $envoi['ids'] ) {
					djs_apport_definir_fichiers( $id, array_merge( djs_apport_fichiers( $id ), $envoi['ids'] ) );
					$avis[] = [ 'success', count( $envoi['ids'] ) . ' fichier(s) ajoute(s).' ];
				}

			} elseif ( 'retirer_fichier' === $action ) {
				$fid     = absint( $_POST['apport_fichier_id'] ?? 0 );
				$restant = array_values( array_diff( djs_apport_fichiers( $id ), [ $fid ] ) );
				djs_apport_definir_fichiers( $id, $restant );
				if ( $fid ) { wp_delete_attachment( $fid, true ); }
				$avis[] = [ 'success', 'Fichier retire.' ];

			} elseif ( 'statut' === $action ) {
				$s = sanitize_key( wp_unslash( $_POST['apport_statut'] ?? 'a_traiter' ) );
				if ( isset( djs_apport_statuts()[ $s ] ) ) {
					update_post_meta( $id, '_apport_statut', $s );
				}

			} elseif ( 'supprimer' === $action ) {
				foreach ( djs_apport_fichiers( $id ) as $fid ) {
					wp_delete_attachment( $fid, true );
				}
				wp_delete_post( $id, true );
				$avis[] = [ 'success', 'Element supprime, fichiers compris.' ];
			}
		}
	}

	$cibles  = djs_apport_cibles();
	$groupes = djs_apports_par_cible();
	$statuts = djs_apport_statuts();
	$maxi    = size_format( wp_max_upload_size() );

	$total = 0;
	foreach ( $groupes as $g ) { $total += count( $g['apports'] ); }
	?>
	<div class="wrap galerie-client-page galerie-apports">
		<h1>Ce que je veux ajouter</h1>

		<?php foreach ( $avis as $a ) : ?>
			<div class="notice notice-<?php echo esc_attr( $a[0] ); ?> is-dismissible"><p><?php echo esc_html( $a[1] ); ?></p></div>
		<?php endforeach; ?>

		<p class="galerie-client-intro">
			Deposez ici tout ce que vous aimeriez voir apparaitre sur une page :
			un enregistrement audio, une photo, un document, et une note qui explique
			ce que vous en attendez. <strong>Rien n est publie automatiquement</strong> :
			Adam s en sert pour construire la page et vous previent quand c est en ligne.
		</p>

		<h2>Ajouter quelque chose</h2>
		<form method="post" enctype="multipart/form-data" class="galerie-apport-form">
			<?php wp_nonce_field( 'galerie_apports' ); ?>
			<input type="hidden" name="galerie_apport_action" value="ajouter">

			<p>
				<label for="apport_cible"><strong>Pour quelle page ?</strong></label><br>
				<select name="apport_cible" id="apport_cible" required>
					<option value="">— Choisissez une page —</option>
					<?php foreach ( $cibles as $groupe => $entrees ) : ?>
						<optgroup label="<?php echo esc_attr( $groupe ); ?>">
							<?php foreach ( $entrees as $cle => $libelle ) : ?>
								<option value="<?php echo esc_attr( $cle ); ?>"><?php echo esc_html( $libelle ); ?></option>
							<?php endforeach; ?>
						</optgroup>
					<?php endforeach; ?>
				</select>
			</p>

			<p>
				<label for="apport_note"><strong>Votre note</strong></label><br>
				<span class="galerie-apport-aide">
					Ce que vous voulez ajouter, ou le placer, pourquoi. Ecrivez librement.
				</span>
				<textarea name="apport_note" id="apport_note" rows="5" class="large-text"
				          placeholder="Par exemple : voici un extrait sonore de la prestation Poesie sonore, j aimerais qu on puisse l ecouter sur la page."></textarea>
			</p>

			<p>
				<label for="apport_fichiers"><strong>Fichiers</strong></label><br>
				<span class="galerie-apport-aide">
					Audio, photos, videos, PDF, documents. Plusieurs a la fois.
					Maximum <?php echo esc_html( $maxi ); ?> par fichier, 20 fichiers par envoi.
				</span>
				<input type="file" name="apport_fichiers[]" id="apport_fichiers" multiple>
			</p>

			<p><button type="submit" class="button button-primary button-hero">Enregistrer</button></p>
		</form>

		<h2>
			Ce que vous avez deja depose
			<?php if ( $total ) : ?><span class="galerie-apport-total"><?php echo (int) $total; ?></span><?php endif; ?>
		</h2>

		<?php if ( ! $groupes ) : ?>
			<p><strong>Rien pour le moment.</strong> Utilisez le formulaire ci-dessus.</p>
		<?php endif; ?>

		<?php foreach ( $groupes as $cible => $groupe ) : ?>
			<section class="galerie-apport-groupe">
				<h3>
					<?php echo esc_html( $groupe['info']['label'] ); ?>
					<span class="galerie-apport-nb"><?php echo count( $groupe['apports'] ); ?></span>
					<?php if ( $groupe['info']['url'] ) : ?>
						<a class="button button-small" href="<?php echo esc_url( $groupe['info']['url'] ); ?>"
						   target="_blank" rel="noopener">Voir la page ↗</a>
					<?php endif; ?>
				</h3>

				<?php foreach ( $groupe['apports'] as $ap ) :
					$fichiers = djs_apport_fichiers( $ap->ID );
					$statut   = (string) get_post_meta( $ap->ID, '_apport_statut', true ) ?: 'a_traiter';
					?>
					<article class="galerie-apport est-<?php echo esc_attr( $statut ); ?>">
						<header class="galerie-apport-entete">
							<span class="galerie-apport-date">
								<?php echo esc_html( mysql2date( 'j F Y \à H\hi', $ap->post_date ) ); ?>
							</span>
							<span class="galerie-apport-statut"><?php echo esc_html( $statuts[ $statut ] ); ?></span>
						</header>

						<form method="post" class="galerie-apport-note">
							<?php wp_nonce_field( 'galerie_apports' ); ?>
							<input type="hidden" name="galerie_apport_action" value="modifier_note">
							<input type="hidden" name="apport_id" value="<?php echo (int) $ap->ID; ?>">
							<textarea name="apport_note" rows="3" class="large-text"><?php
								echo esc_textarea( $ap->post_content );
							?></textarea>
							<button type="submit" class="button button-small">Enregistrer la note</button>
						</form>

						<?php if ( $fichiers ) : ?>
							<div class="galerie-apport-fichiers">
								<?php foreach ( $fichiers as $fid ) : ?>
									<div class="galerie-apport-bloc">
										<?php echo galerie_apport_apercu_fichier( (int) $fid ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
										<form method="post" onsubmit="return confirm('Retirer definitivement ce fichier ?');">
											<?php wp_nonce_field( 'galerie_apports' ); ?>
											<input type="hidden" name="galerie_apport_action" value="retirer_fichier">
											<input type="hidden" name="apport_id" value="<?php echo (int) $ap->ID; ?>">
											<input type="hidden" name="apport_fichier_id" value="<?php echo (int) $fid; ?>">
											<button type="submit" class="button-link galerie-apport-retirer">Retirer</button>
										</form>
									</div>
								<?php endforeach; ?>
							</div>
						<?php endif; ?>

						<footer class="galerie-apport-actions">
							<form method="post" enctype="multipart/form-data" class="galerie-apport-enligne">
								<?php wp_nonce_field( 'galerie_apports' ); ?>
								<input type="hidden" name="galerie_apport_action" value="ajouter_fichiers">
								<input type="hidden" name="apport_id" value="<?php echo (int) $ap->ID; ?>">
								<input type="file" name="apport_fichiers[]" multiple>
								<button type="submit" class="button button-small">Joindre</button>
							</form>

							<?php if ( current_user_can( 'edit_pages' ) ) : ?>
								<form method="post" class="galerie-apport-enligne">
									<?php wp_nonce_field( 'galerie_apports' ); ?>
									<input type="hidden" name="galerie_apport_action" value="statut">
									<input type="hidden" name="apport_id" value="<?php echo (int) $ap->ID; ?>">
									<select name="apport_statut" onchange="this.form.submit()">
										<?php foreach ( $statuts as $cle => $lib ) : ?>
											<option value="<?php echo esc_attr( $cle ); ?>" <?php selected( $cle, $statut ); ?>>
												<?php echo esc_html( $lib ); ?>
											</option>
										<?php endforeach; ?>
									</select>
								</form>
							<?php endif; ?>

							<form method="post" class="galerie-apport-enligne"
							      onsubmit="return confirm('Supprimer definitivement cet element et ses fichiers ?');">
								<?php wp_nonce_field( 'galerie_apports' ); ?>
								<input type="hidden" name="galerie_apport_action" value="supprimer">
								<input type="hidden" name="apport_id" value="<?php echo (int) $ap->ID; ?>">
								<button type="submit" class="button-link galerie-apport-supprimer">Supprimer</button>
							</form>
						</footer>
					</article>
				<?php endforeach; ?>
			</section>
		<?php endforeach; ?>
	</div>
	<?php
}

// ─────────────────────────────────────────────────────────────────────────────
// Menu et habillage
// ─────────────────────────────────────────────────────────────────────────────

add_action( 'admin_menu', function (): void {
	add_submenu_page(
		'galerie-client',
		'Ce que je veux ajouter',
		'Ce que je veux ajouter',
		'upload_files',
		'galerie-apports',
		'galerie_client_apports_page'
	);
}, 11 );

add_action( 'admin_head', function (): void {
	$ecran = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	if ( ! $ecran || false === strpos( (string) $ecran->id, 'galerie-apports' ) ) { return; }
	echo '<style>
		.galerie-apports h2 { margin-top: 32px; }
		.galerie-apport-total, .galerie-apport-nb { background: #2271b1; border-radius: 10px; color: #fff;
			font-size: 12px; font-weight: 600; margin-left: 8px; padding: 2px 9px; vertical-align: middle; }
		.galerie-apport-nb { background: #646970; }
		.galerie-apport-form { background: #fff; border: 1px solid #dcdcde; max-width: 820px; padding: 18px 20px; }
		.galerie-apport-form select { max-width: 100%; }
		.galerie-apport-aide { color: #646970; display: block; font-size: 12px; margin-bottom: 4px; }
		.galerie-apport-groupe { margin-bottom: 26px; }
		.galerie-apport-groupe > h3 { align-items: center; display: flex; flex-wrap: wrap; gap: 10px;
			font-size: 15px; margin-bottom: 8px; }
		.galerie-apport { background: #fff; border: 1px solid #dcdcde; border-left: 4px solid #dba617;
			margin-bottom: 12px; padding: 14px 16px; }
		.galerie-apport.est-integre { border-left-color: #00a32a; opacity: .75; }
		.galerie-apport-entete { align-items: baseline; display: flex; gap: 12px; margin-bottom: 8px; }
		.galerie-apport-date { color: #646970; font-size: 12px; }
		.galerie-apport-statut { background: #f6f7f7; border-radius: 3px; color: #50575e;
			font-size: 11px; padding: 2px 8px; text-transform: uppercase; }
		.galerie-apport-note textarea { margin-bottom: 6px; }
		.galerie-apport-fichiers { display: flex; flex-wrap: wrap; gap: 16px; margin: 12px 0; }
		.galerie-apport-bloc { border: 1px solid #f0f0f1; max-width: 300px; padding: 10px; }
		.galerie-apport-fichier img { height: auto; max-width: 100%; }
		.galerie-apport-fichier audio, .galerie-apport-fichier video { max-width: 100%; width: 280px; }
		.galerie-apport-fichier figcaption, .galerie-apport-doc { font-size: 12px; word-break: break-word; }
		.galerie-apport-poids { color: #646970; }
		.galerie-apport-actions { align-items: center; border-top: 1px solid #f0f0f1; display: flex;
			flex-wrap: wrap; gap: 14px; margin-top: 12px; padding-top: 10px; }
		.galerie-apport-enligne { align-items: center; display: flex; gap: 6px; }
		.galerie-apport-retirer, .galerie-apport-supprimer { color: #b32d2e; }
		.galerie-apport-manquant { color: #b32d2e; font-size: 12px; }
	</style>';
} );
