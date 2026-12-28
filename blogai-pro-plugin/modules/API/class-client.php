<?php
/**
 * Cliente HTTP oficial do BlogAI Pro.
 *
 * Todos os endpoints seguem docs/api/openapi.yaml (fonte de verdade).
 * Autenticação: Authorization: Bearer <token>.
 * Envelope de resposta padrão: { data, error, meta }.
 *
 * @package BlogAI_Pro
 */

namespace BlogAI_Pro\Modules\API;

use BlogAI_Pro\Includes\Helpers;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Client {

	private string $base_url;

	public function __construct() {
		$this->base_url = untrailingslashit(
			(string) Helpers::get_setting( 'api_base_url', BLOGAI_PRO_API_BASE_URL )
		);
	}

	// =====================================================================
	// AUTH  (docs/api/openapi.yaml → /api/v1/auth/me)
	// Observação: a API oficial NÃO expõe /auth/login com e-mail e senha.
	// Autenticação é feita via Bearer token emitido pelo BlogAI Pro
	// (usuário cola o token no plugin — igual ao padrão do WP.com/Jetpack).
	// =====================================================================

	/**
	 * Valida o token atual chamando GET /api/v1/auth/me.
	 */
	public function auth_me( ?string $token = null ): array|WP_Error {
		return $this->get( '/auth/me', [], $token );
	}

	/**
	 * Refresh de token — endpoint ainda não documentado na API oficial.
	 * Deixado como stub para futura integração (docs/api/openapi.yaml
	 * hoje só descreve o Bearer; Fase 3 introduzirá api_keys).
	 */
	public function refresh_token( string $refresh_token ): array|WP_Error {
		return new WP_Error( 'blogai_pro_not_implemented', __( 'Refresh de token não disponível na API oficial ainda.', 'blogai-pro' ) );
	}

	public function logout( string $token ): bool {
		// Sem endpoint dedicado — logout é local (descarta o token).
		return true;
	}

	// =====================================================================
	// PROFILE / CREDITS
	// =====================================================================

	public function get_profile(): array|WP_Error {
		return $this->get( '/profile' );
	}

	public function get_credits(): array|WP_Error {
		return $this->get( '/credits' );
	}

	// Compat alias — o dashboard consome "account" (composição de profile + credits).
	public function get_account(): array|WP_Error {
		$profile = $this->get_profile();
		$credits = $this->get_credits();
		if ( is_wp_error( $profile ) ) return $profile;
		if ( is_wp_error( $credits ) ) return $credits;
		return [
			'plan'               => $profile['plan'] ?? '—',
			'credits'            => (int) ( $credits['credits'] ?? $credits['balance'] ?? $profile['credits'] ?? 0 ),
			'credits_used'       => (int) ( $credits['used'] ?? 0 ),
			'articles_generated' => (int) ( $profile['articles_generated'] ?? 0 ),
			'articles_published' => (int) ( $profile['articles_published'] ?? 0 ),
			'renews_at'          => $profile['renews_at'] ?? null,
		];
	}

	// =====================================================================
	// ARTICLES  (/api/v1/articles*)
	// =====================================================================

	public function list_articles( array $args = [] ): array|WP_Error {
		return $this->get( '/articles', $args );
	}

	public function get_article( string $id ): array|WP_Error {
		return $this->get( '/articles/' . rawurlencode( $id ) );
	}

	public function generate_article( array $params ): array|WP_Error {
		// Geração com IA pode passar de 60s: timeout maior + idempotência
		// para um retry não gerar (nem cobrar) duas vezes.
		return $this->request( 'POST', '/articles', [
			'body'    => $params,
			'timeout' => 180,
			'headers' => [ 'Idempotency-Key' => 'wp-gen-' . wp_generate_uuid4() ],
			'idempotent_retry' => true,
		] );
	}

	public function analyze_topic( array $params ): array|WP_Error {
		return $this->post( '/articles/analyze', $params );
	}

	public function delete_article( string $id ): array|WP_Error {
		return $this->request( 'DELETE', '/articles/' . rawurlencode( $id ) );
	}

	public function update_article( string $id, array $data ): array|WP_Error {
		return $this->request( 'PATCH', '/articles/' . rawurlencode( $id ), [ 'body' => $data ] );
	}

	public function publish_article( string $id, array $params = [] ): array|WP_Error {
		return $this->post( '/articles/' . rawurlencode( $id ) . '/publish', $params );
	}

	// Compat com o mock antigo.
	public function list_library( array $args = [] ): array|WP_Error {
		$res = $this->list_articles( $args );
		if ( is_wp_error( $res ) ) return $res;
		$items = $res['items'] ?? $res['data'] ?? array_values( array_filter( $res, 'is_array' ) );
		if ( isset( $items['meta'] ) ) unset( $items['meta'] );
		return [
			'items' => array_values( (array) $items ),
			'total' => (int) ( $res['total'] ?? $res['meta']['pagination']['total'] ?? count( (array) $items ) ),
		];
	}

	public function duplicate_article( string $id ): array|WP_Error {
		// Endpoint ainda não documentado — aguardando futura integração.
		return new WP_Error( 'blogai_pro_not_implemented', __( 'Duplicação de artigos aguardando endpoint oficial.', 'blogai-pro' ) );
	}

	// =====================================================================
	// SCHEDULING  (/api/v1/scheduled-posts*)
	// =====================================================================

	public function list_scheduled(): array|WP_Error {
		return $this->get( '/scheduling' );
	}

	public function schedule_post( array $params ): array|WP_Error {
		return $this->post( '/scheduling', $params );
	}

	public function reschedule_post( string $id, array $params ): array|WP_Error {
		return $this->request( 'PATCH', '/scheduling/' . rawurlencode( $id ), [ 'body' => $params ] );
	}

	public function cancel_scheduled( string $id ): array|WP_Error {
		return $this->request( 'DELETE', '/scheduling/' . rawurlencode( $id ) );
	}

	public function scheduled_logs( string $id ): array|WP_Error {
		return $this->get( '/scheduling/' . rawurlencode( $id ) . '/logs' );
	}

	// =====================================================================
	// SEO  (/api/v1/seo/performance)
	// =====================================================================

	public function seo_performance( array $args = [] ): array|WP_Error {
		return $this->get( '/seo/status', $args );
	}

	// =====================================================================
	// PAYMENTS  (/api/v1/payments*)
	// =====================================================================

	public function create_pix( array $params ): array|WP_Error {
		return $this->post( '/payments/checkout', $params );
	}

	public function payment_status( string $id ): array|WP_Error {
		return $this->get( '/payments/' . rawurlencode( $id ) . '/status' );
	}

	public function payments_overview(): array|WP_Error {
		return $this->get( '/subscriptions/current' );
	}

	// =====================================================================
	// PUBLISHING PROVIDERS (Blogger — documentado)
	// =====================================================================

	public function blogger_status(): array|WP_Error {
		return $this->get( '/blogger/status' );
	}

	public function blogger_auth_url(): array|WP_Error {
		return $this->get( '/blogger/auth-url' );
	}

	public function blogger_blogs(): array|WP_Error {
		return $this->get( '/blogger/blogs' );
	}

	public function blogger_select( string $blog_id ): array|WP_Error {
		return $this->post( '/blogger/select', [ 'blog_id' => $blog_id ] );
	}

	public function blogger_disconnect(): array|WP_Error {
		return $this->post( '/blogger/disconnect' );
	}

	// =====================================================================
	// HTTP baixo nível
	// =====================================================================

	private function get( string $endpoint, array $query = [], ?string $token = null ): array|WP_Error {
		if ( ! empty( $query ) ) {
			$endpoint .= ( str_contains( $endpoint, '?' ) ? '&' : '?' ) . http_build_query( $query );
		}
		return $this->request( 'GET', $endpoint, [], $token );
	}

	private function post( string $endpoint, array $body = [], ?string $token = null ): array|WP_Error {
		return $this->request( 'POST', $endpoint, [ 'body' => $body ], $token );
	}

	public function request( string $method, string $endpoint, array $args = [], ?string $token = null ): array|WP_Error {
		$url  = $this->base_url . '/' . ltrim( $endpoint, '/' );
		$auth = $token ?? (string) get_option( 'blogai_pro_auth_token', '' );

		$headers = array_merge( [
			'Accept'          => 'application/json',
			'Content-Type'    => 'application/json',
			'X-Plugin'        => 'blogai-pro-wp/' . BLOGAI_PRO_VERSION,
			'X-Plugin-Site'   => home_url(),
		], (array) ( $args['headers'] ?? [] ) );
		if ( $auth ) {
			$headers['Authorization'] = 'Bearer ' . $auth;
		}

		$request_args = [
			'method'      => strtoupper( $method ),
			'timeout'     => (int) ( $args['timeout'] ?? 60 ),
			'httpversion' => '1.1',
			'headers'     => $headers,
			'body'        => isset( $args['body'] ) ? wp_json_encode( $args['body'] ) : null,
		];
		$response = wp_remote_request( $url, $request_args );
		// Retry só em GET ou POST idempotente (mesma Idempotency-Key):
		// repetir não gera nem cobra duas vezes.
		$can_retry = 'GET' === strtoupper( $method ) || ! empty( $args['idempotent_retry'] );
		for ( $attempt = 0; is_wp_error( $response ) && $can_retry && $attempt < 3; $attempt++ ) {
			$response = wp_remote_request( $url, $request_args );
		}

		if ( is_wp_error( $response ) ) {
			Helpers::log( 'API request error', [ 'endpoint' => $endpoint, 'error' => $response->get_error_message() ] );
			return $response;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$raw  = wp_remote_retrieve_body( $response );
		$body = json_decode( $raw, true );

		if ( $code === 401 ) {
			// Token inválido/expirado — limpa credenciais para forçar novo login.
			delete_option( 'blogai_pro_auth_token' );
			return new WP_Error( 'blogai_pro_unauthorized', __( 'Sessão expirada. Faça login novamente.', 'blogai-pro' ), [ 'status' => 401 ] );
		}

		if ( $code >= 400 ) {
			$msg = is_array( $body ) ? ( $body['error']['message'] ?? $body['message'] ?? __( 'Erro na API.', 'blogai-pro' ) ) : __( 'Erro na API.', 'blogai-pro' );
			return new WP_Error( 'blogai_pro_api_error', $msg, [ 'status' => $code, 'response' => $body ] );
		}

		if ( ! is_array( $body ) ) {
			return [];
		}

		// Envelope oficial: { data, meta, error } — desempacota "data" quando presente.
		if ( array_key_exists( 'data', $body ) ) {
			$data = is_array( $body['data'] ) ? $body['data'] : [ 'value' => $body['data'] ];
			if ( isset( $body['meta'] ) ) {
				$data['meta'] = $body['meta'];
			}
			return $data;
		}

		return $body;
	}
}
