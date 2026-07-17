<?php
/**
 * Autenticação com a API oficial do BlogAI Pro.
 *
 * A API oficial usa Bearer token (Supabase JWT). O plugin recebe o token
 * gerado no painel do BlogAI Pro (docs/api/openapi.yaml §Auth) e valida
 * chamando GET /api/v1/auth/me. Não há endpoint de e-mail/senha; qualquer
 * tentativa de login por credenciais fica marcada como "aguardando
 * endpoint futuro".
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

	/**
	 * Autenticação por API Token (Bearer).
	 * O parâmetro $email é aceito por compatibilidade com a UI antiga,
	 * mas o valor efetivamente usado é $token (campo password no form).
	 */
	public function login( string $email_or_token, string $token_or_password ): array {
		// Aceita tanto ("", "<token>") quanto ("<token>", "").
		$token = trim( $token_or_password ?: $email_or_token );
		if ( '' === $token ) {
			return [ 'ok' => false, 'message' => __( 'Informe seu API Token do BlogAI Pro.', 'blogai-pro' ) ];
		}

		$res = $this->api->auth_me( $token );
		if ( is_wp_error( $res ) ) {
			return [ 'ok' => false, 'message' => $res->get_error_message() ];
		}

		update_option( 'blogai_pro_auth_token', $token, false );
		update_option( 'blogai_pro_user', $res['user'] ?? $res, false );
		update_option( 'blogai_pro_token_expires_at', 0, false );

		return [ 'ok' => true, 'user' => $res['user'] ?? $res ];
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
		// Endpoint de refresh ainda não existe na API oficial (aguardando Fase 3).
		// Mantido como hook para plugar quando `/auth/refresh` for publicado.
	}
}
