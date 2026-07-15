<?php
/**
 * Cliente HTTP para a API oficial do BlogAI Pro.
 * Nesta primeira fase retornamos dados MOCK — a assinatura pública
 * (get/post/put/delete + endpoints em métodos dedicados) já é
 * a versão final, para facilitar o plug da API real.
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

	// ---------------------------------------------------------------------
	// Endpoints de alto nível (todos MOCK enquanto a API real não é ligada).
	// ---------------------------------------------------------------------

	public function login( string $email, string $password ): array|WP_Error {
		// TODO: substituir por chamada real POST /auth/login.
		return [
			'token'         => 'mock-token-' . wp_generate_password( 24, false ),
			'refresh_token' => 'mock-refresh-' . wp_generate_password( 24, false ),
			'expires_in'    => 3600,
			'user'          => [
				'id'    => 1,
				'name'  => 'Usuário Demo',
				'email' => $email,
				'plan'  => 'Pro',
			],
		];
	}

	public function refresh_token( string $refresh_token ): array|WP_Error {
		// TODO: POST /auth/refresh.
		return [
			'token'      => 'mock-token-' . wp_generate_password( 24, false ),
			'expires_in' => 3600,
		];
	}

	public function logout( string $token ): bool {
		// TODO: POST /auth/logout.
		return true;
	}

	public function get_account(): array|WP_Error {
		// TODO: GET /account.
		return [
			'plan'              => 'Pro',
			'credits'           => 1250,
			'credits_used'      => 340,
			'articles_generated'=> 42,
			'articles_published'=> 18,
			'renews_at'         => gmdate( 'c', time() + 15 * DAY_IN_SECONDS ),
		];
	}

	public function generate_article( array $params ): array|WP_Error {
		// TODO: POST /articles/generate.
		return [
			'id'      => wp_generate_uuid4(),
			'title'   => $params['topic'] ?? 'Artigo gerado pelo BlogAI Pro',
			'content' => "<p>Conteúdo de exemplo gerado a partir do tópico: <strong>" .
				esc_html( $params['topic'] ?? '' ) . "</strong>.</p>",
			'excerpt' => 'Resumo de exemplo gerado pelo BlogAI Pro.',
			'seo'     => [
				'title'       => $params['topic'] ?? '',
				'description' => 'Meta description de exemplo.',
				'slug'        => sanitize_title( $params['topic'] ?? 'artigo' ),
				'og_image'    => '',
			],
			'tags'       => [ 'ia', 'blogai', 'wordpress' ],
			'categories' => [],
		];
	}

	public function list_library( array $args = [] ): array|WP_Error {
		// TODO: GET /library.
		return [
			'items' => [
				[ 'id' => 'a1', 'title' => 'Como escrever com IA', 'status' => 'draft', 'updated_at' => gmdate( 'c' ) ],
				[ 'id' => 'a2', 'title' => 'SEO em 2026', 'status' => 'published', 'updated_at' => gmdate( 'c' ) ],
			],
			'total' => 2,
		];
	}

	public function get_article( string $id ): array|WP_Error {
		// TODO: GET /library/{id}.
		return [
			'id'      => $id,
			'title'   => 'Artigo ' . $id,
			'content' => '<p>Conteúdo do artigo ' . esc_html( $id ) . '.</p>',
			'excerpt' => '',
			'seo'     => [ 'title' => '', 'description' => '', 'slug' => '', 'og_image' => '' ],
			'tags'    => [],
			'categories' => [],
		];
	}

	public function delete_article( string $id ): bool|WP_Error {
		// TODO: DELETE /library/{id}.
		return true;
	}

	public function duplicate_article( string $id ): array|WP_Error {
		// TODO: POST /library/{id}/duplicate.
		return $this->get_article( $id . '-copy' );
	}

	// ---------------------------------------------------------------------
	// Baixo nível — método HTTP genérico (usado quando a API real chegar).
	// ---------------------------------------------------------------------

	public function request( string $method, string $endpoint, array $args = [] ): array|WP_Error {
		$url  = $this->base_url . '/' . ltrim( $endpoint, '/' );
		$auth = get_option( 'blogai_pro_auth_token', '' );

		$headers = [
			'Accept'       => 'application/json',
			'Content-Type' => 'application/json',
		];
		if ( $auth ) {
			$headers['Authorization'] = 'Bearer ' . $auth;
		}

		$response = wp_remote_request( $url, [
			'method'  => strtoupper( $method ),
			'timeout' => 30,
			'headers' => $headers,
			'body'    => isset( $args['body'] ) ? wp_json_encode( $args['body'] ) : null,
		] );

		if ( is_wp_error( $response ) ) {
			Helpers::log( 'API request error', [ 'endpoint' => $endpoint, 'error' => $response->get_error_message() ] );
			return $response;
		}

		$code = wp_remote_retrieve_response_code( $response );
		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( $code >= 400 ) {
			return new WP_Error( 'blogai_pro_api_error', $body['message'] ?? __( 'Erro na API.', 'blogai-pro' ), [ 'status' => $code ] );
		}

		return is_array( $body ) ? $body : [];
	}
}
