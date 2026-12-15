<?php
if ( ! defined( 'ABSPATH' ) ) exit;

// Connexion de transition uniquement ; les ecrans et les donnees V2 sont dans Django.
add_action( 'rest_api_init', function () {
    register_rest_route( 'djilali/v2', '/auth', [
        'methods' => 'POST',
        'permission_callback' => function ( $r ) {
            $cle = (string) get_option( 'djs_v2_auth_key', '' );
            return $cle !== '' && hash_equals( $cle, (string) $r->get_header( 'x-admin-key' ) );
        },
        'callback' => function ( $r ) {
            $identifiant = $r->get_param( 'identifiant' ); $mot = $r->get_param( 'mot_de_passe' ); $code = $r->get_param( 'code' );
            if ( ! is_string( $identifiant ) || ! is_string( $mot ) || ! is_string( $code ) || $identifiant === '' || $mot === '' || strlen( $mot ) > 4096 ) return new WP_Error( 'invalide', 'Identifiants incorrects.', [ 'status' => 401 ] );
            $ancien = $_POST['wfls-token'] ?? null; $_POST['wfls-token'] = $code;
            try {
                if ( class_exists( '\WordfenceLS\Controller_WordfenceLS' ) ) {
                    $test = \WordfenceLS\Controller_WordfenceLS::shared()->authenticate_preflight( $identifiant, $mot );
                    $u = $test['user'];
                } else { $u = wp_authenticate( $identifiant, $mot ); }
            } finally {
                if ( $ancien === null ) unset( $_POST['wfls-token'] ); else $_POST['wfls-token'] = $ancien;
            }
            if ( ! ( $u instanceof WP_User ) || ! user_can( $u, 'edit_products' ) || ! user_can( $u, 'upload_files' ) ) return new WP_Error( 'invalide', 'Identifiants incorrects.', [ 'status' => 401 ] );
            $verification = false;
            if ( class_exists( '\WordfenceLS\Controller_Users' ) ) {
                $controle = \WordfenceLS\Controller_Users::shared();
                $verification = $controle->has_2fa_active( $u );
                if ( $verification && ! \WordfenceLS\Controller_TOTP::shared()->validate_2fa( $u, $code ) ) return new WP_Error( 'code', 'Code de vérification incorrect.', [ 'status' => 401 ] );
                if ( ! $verification && $controle->requires_additional_auth( $u, $delai, $date ) ) return new WP_Error( 'verification', 'Activez la vérification de sécurité de votre compte avant de continuer.', [ 'status' => 401 ] );
            }
            $reponse = new WP_REST_Response( [ 'autorise' => true, 'identifiant' => $u->user_login, 'nom' => $u->display_name, 'email' => $u->user_email, 'verification_supplementaire' => $verification ] );
            $reponse->header( 'Cache-Control', 'private, no-store' ); return $reponse;
        },
    ] );
} );
