<?php
/**
 * Gerencia autenticação com a API oficial do BlogAI Pro.
 *
 * @package BlogAI_Pro
 */

namespace BlogAI_Pro\Modules\Authentication;

use BlogAI_Pro\Modules\API\Client;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Auth_Manager {

	public function __construct( private Client $api ) {}

	public function register_hooks(): void {
		add_action( 'blogai_pro_refresh_token', [ $this, 'maybe_refresh_token' ] );
	}

	public function is_authenticated(): bool {
		return (bool) get_option( 'blogai_pro_auth_token' );
	}

	public function current_user(): array {
		return (array) get_option( 'blogai_pro_user', [] );
	}

	public function login( string $email, string $password ): array {
		$res = $this->api->login( $email, $password );
		if ( is_wp_error( $res ) ) {
			return [ 'ok' => false, 'message' => $res->get_error_message() ];
		}

		// Token nunca é logado, senha nunca é armazenada.
		update_option( 'blogai_pro_auth_token', $res['token'], false );
		update_option( 'blogai_pro_refresh_token', $res['refresh_token'] ?? '', false );
		update_option( 'blogai_pro_token_expires_at', time() + (int) ( $res['expires_in'] ?? 3600 ), false );
		update_option( 'blogai_pro_user', $res['user'] ?? [], false );

		return [ 'ok' => true, 'user' => $res['user'] ?? [] ];
	}

	public function logout(): void {
		$token = (string) get_option( 'blogai_pro_auth_token', '' );
		if ( $token ) {
			$this->api->logout( $token );
		}
		delete_option( 'blogai_pro_auth_token' );
		delete_option( 'blogai_pro_refresh_token' );
		delete_option( 'blogai_pro_token_expires_at' );
		delete_option( 'blogai_pro_user' );
	}

	public function maybe_refresh_token(): void {
		$expires = (int) get_option( 'blogai_pro_token_expires_at', 0 );
		$refresh = (string) get_option( 'blogai_pro_refresh_token', '' );
		if ( ! $refresh || ( $expires - time() ) > 5 * MINUTE_IN_SECONDS ) {
			return;
		}

		$res = $this->api->refresh_token( $refresh );
		if ( is_wp_error( $res ) ) {
			return;
		}
		update_option( 'blogai_pro_auth_token', $res['token'], false );
		update_option( 'blogai_pro_token_expires_at', time() + (int) ( $res['expires_in'] ?? 3600 ), false );
	}
}
