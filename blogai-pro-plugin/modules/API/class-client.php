<?php
/**
 * Cliente HTTP oficial do BlogAI Pro (v1.1.1).
 *
 * Contrato esperado da API do app (ver docs/api-contract.md):
 *   GET    /dashboard                          plano, créditos, contagens, tráfego
 *   GET    /articles, GET /articles/{id}
 *   POST   /articles                           gerar (Idempotency-Key)
 *   PATCH  /articles/{id}                      editar
 *   POST   /articles/{id}/duplicate            duplicar
 *   DELETE /articles/{id}
 *   POST   /articles/{id}/wordpress            callback de publicação no WP
 *   GET    /pages, POST /pages                 páginas (listar/gerar)
 *   GET    /seo/performance?site_url=          desempenho (Search Console)
 *   GET/POST /scheduling, DELETE /scheduling/{id}
 *
 * Cliente tolerante: endpoint ainda ausente (404/405) vira WP_Error com
 * data['status'] e quem chama aplica fallback local honesto, sem fatal.
 * Autenticação: Authorization: Bearer <API key>. Envelope: { data, error, meta }.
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

	public function auth_me( ?string $token = null ): array|WP_Error {
		return $this->get( '/auth/me', [], $token );
	}

	public function refresh_token( string $refresh_token ): array|WP_Error {
		unset( $refresh_token );
		return new WP_Error( 'blogai_pro_not_implemented', __( 'Refresh de token não disponível na API oficial ainda.', 'blogai-pro' ), [ 'status' => 501 ] );
	}

	public function logout( string $token ): bool {
		unset( $token ); // Sem endpoint dedicado — logout é local.
		return true;
	}

	// =====================================================================
	// DASHBOARD / PROFILE / CREDITS
	// =====================================================================

	public function get_profile(): array|WP_Error {
		return $this->get( '/profile' );
	}

	public function get_credits(): array|WP_Error {
		return $this->get( '/credits' );
	}

	/**
	 * GET /dashboard; se o app ainda não expõe, compõe de profile+credits
	 * (+ contagem da biblioteca) e marca traffic como null (honesto:
	 * sem fonte de tráfego conectada, não inventa número).
	 */
	public function get_dashboard(): array|WP_Error {
		$res = $this->get( '/dashboard', [ 'site_url' => home_url() ] );
		if ( ! is_wp_error( $res ) ) {
			return $this->normalize_dashboard( $res );
		}
		if ( ! $this->is_missing_endpoint( $res ) ) {
			return $res;
		}
		$profile = $this->get_profile();
		if ( is_wp_error( $profile ) ) {
			return $profile;
		}
		$credits = $this->get_credits();
		$library = $this->list_library( [ 'per_page' => 1 ] );
		return [
			'plan'               => $profile['plan'] ?? '—',
			'credits'            => is_wp_error( $credits ) ? (int) ( $profile['credits'] ?? 0 ) : (int) ( $credits['credits'] ?? $credits['balance'] ?? $profile['credits'] ?? 0 ),
			'credits_used'       => is_wp_error( $credits ) ? 0 : (int) ( $credits['used'] ?? $credits['credits_used'] ?? 0 ),
			'articles_generated' => (int) ( $profile['articles_generated'] ?? ( is_wp_error( $library ) ? 0 : $library['total'] ) ),
			'articles_published' => (int) ( $profile['articles_published'] ?? 0 ),
			'renews_at'          => $profile['renews_at'] ?? null,
			'traffic'            => null,
			'source'             => 'composed',
		];
	}

	/** Compat: dashboard antigo consome "account". */
	public function get_account(): array|WP_Error {
		return $this->get_dashboard();
	}

	private function normalize_dashboard( array $res ): array {
		$d        = isset( $res['dashboard'] ) && is_array( $res['dashboard'] ) ? $res['dashboard'] : $res;
		$traffic  = $d['traffic'] ?? null;
		// API atual devolve contagens aninhadas: articles{total,draft,
		// published,wordpress}, pages{total,published}, scheduling{pending}.
		$articles = isset( $d['articles'] ) && is_array( $d['articles'] ) ? $d['articles'] : [];
		$pages    = isset( $d['pages'] ) && is_array( $d['pages'] ) ? $d['pages'] : [];
		$sched    = isset( $d['scheduling'] ) && is_array( $d['scheduling'] ) ? $d['scheduling'] : [];
		return [
			'plan'               => $d['plan'] ?? $d['profile']['plan'] ?? '—',
			'credits'            => (int) ( $d['credits'] ?? $d['credits_balance'] ?? $d['balance'] ?? 0 ),
			'credits_used'       => (int) ( $d['credits_used'] ?? $d['used'] ?? 0 ),
			'articles_generated' => (int) ( $articles['total'] ?? $d['articles_generated'] ?? $d['articles_total'] ?? $d['total_articles'] ?? 0 ),
			'articles_published' => (int) ( $articles['published'] ?? $d['articles_published'] ?? $d['published_articles'] ?? 0 ),
			'articles_draft'     => (int) ( $articles['draft'] ?? 0 ),
			'articles_wordpress' => (int) ( $articles['wordpress'] ?? 0 ),
			'pages_total'        => (int) ( $pages['total'] ?? $d['pages_total'] ?? 0 ),
			'pages_published'    => (int) ( $pages['published'] ?? 0 ),
			'scheduling_pending' => (int) ( $sched['pending'] ?? $d['scheduling_pending'] ?? 0 ),
			'renews_at'          => $d['renews_at'] ?? null,
			'traffic'            => is_array( $traffic ) ? $traffic : null,
			'source'             => 'api',
		];
	}

	// =====================================================================
	// ARTICLES
	// =====================================================================

	public function list_articles( array $args = [] ): array|WP_Error {
		return $this->get( '/articles', $args );
	}

	public function get_article( string $id ): array|WP_Error {
		$res = $this->get( '/articles/' . rawurlencode( $id ) );
		return is_wp_error( $res ) ? $res : self::normalize_article( $res );
	}

	public function generate_article( array $params ): array|WP_Error {
		$key = (string) ( $params['_idempotency_key'] ?? 'wp-gen-' . wp_generate_uuid4() );
		unset( $params['_idempotency_key'] );
		// Foto da biblioteca antes: se a resposta se perder (502/vazia/
		// cURL 52) mas o servidor concluir, o retry NÃO gera de novo —
		// primeiro procura artigo novo (id fora da foto) e reaproveita.
		$keyword = (string) ( $params['keyword'] ?? $params['topic'] ?? '' );
		$before  = $this->library_ids( $keyword );
		$last    = null;
		for ( $attempt = 0; $attempt < 4; $attempt++ ) {
			if ( $attempt > 0 ) {
				$found = $this->find_new_article( $keyword, $before );
				if ( $found ) {
					return $found;
				}
				sleep( [ 2, 5, 10 ][ $attempt - 1 ] );
				$found = $this->find_new_article( $keyword, $before );
				if ( $found ) {
					return $found;
				}
			}
			$res = $this->request( 'POST', '/articles', [
				'body'    => $params,
				'timeout' => 180,
				'headers' => [ 'Idempotency-Key' => $key ],
			] );
			if ( ! is_wp_error( $res ) ) {
				return self::normalize_article( $res );
			}
			$last = $res;
			if ( ! $this->is_ambiguous_failure( $res ) ) {
				return $res;
			}
			Helpers::log( 'Generate ambiguous failure, checking library before retry', [ 'attempt' => $attempt, 'error' => $res->get_error_message() ] );
		}
		$found = $this->find_new_article( $keyword, $before );
		return $found ?: $last;
	}

	/** Ids atuais da biblioteca p/ a palavra-chave (best-effort). */
	private function library_ids( string $keyword ): array {
		if ( '' === $keyword ) {
			return [];
		}
		$res = $this->list_library( [ 'search' => $keyword, 'per_page' => 50 ] );
		if ( is_wp_error( $res ) ) {
			return [];
		}
		return array_map( static fn( $i ) => (string) ( $i['id'] ?? '' ), $res['items'] );
	}

	/** Artigo criado depois da foto inicial, se a geração concluiu no servidor. */
	private function find_new_article( string $keyword, array $before ): ?array {
		if ( '' === $keyword ) {
			return null;
		}
		$res = $this->list_library( [ 'search' => $keyword, 'per_page' => 50 ] );
		if ( is_wp_error( $res ) ) {
			return null;
		}
		foreach ( $res['items'] as $item ) {
			$id = (string) ( $item['id'] ?? '' );
			if ( '' !== $id && ! in_array( $id, $before, true ) ) {
				$full = $this->get_article( $id );
				return is_wp_error( $full ) ? self::normalize_article( $item ) : $full;
			}
		}
		return null;
	}

	/**
	 * Falha ambígua: o servidor pode ter concluído (transporte, 502/503/
	 * 504, resposta vazia ou idempotência ainda em andamento). Só nesses
	 * casos repetir é cogitado — e sempre checando o estado antes.
	 */
	private function is_ambiguous_failure( WP_Error $err ): bool {
		$status = (int) ( $err->get_error_data()['status'] ?? 0 );
		if ( in_array( $status, [ 502, 503, 504 ], true ) ) {
			return true;
		}
		if ( 409 === $status ) {
			$code = (string) ( $err->get_error_data()['response']['error']['code'] ?? '' );
			return 'idempotency_in_progress' === $code;
		}
		return 0 === $status;
	}

	public function analyze_topic( array $params ): array|WP_Error {
		return $this->post( '/articles/analyze', $params );
	}

	public function delete_article( string $id ): array|WP_Error {
		return $this->request( 'DELETE', '/articles/' . rawurlencode( $id ) );
	}

	/** PATCH /articles/{id} — 404/405 = endpoint ausente (fallback local). */
	public function update_article( string $id, array $data ): array|WP_Error {
		$res = $this->request( 'PATCH', '/articles/' . rawurlencode( $id ), [ 'body' => $data ] );
		return is_wp_error( $res ) ? $res : self::normalize_article( $res );
	}

	/** POST /articles/{id}/duplicate — 404/405 = endpoint ausente. */
	public function duplicate_article( string $id ): array|WP_Error {
		$res = $this->post( '/articles/' . rawurlencode( $id ) . '/duplicate' );
		return is_wp_error( $res ) ? $res : self::normalize_article( $res );
	}

	/**
	 * Callback: avisa o app que o artigo foi publicado neste WordPress.
	 * POST /articles/{id}/wordpress no contrato do app
	 * { wordpress_post_id, wordpress_post_url, status, site_url,
	 *   published_at } + aliases wp_* (app aceita os dois conjuntos).
	 */
	public function wordpress_callback( string $id, array $payload ): array|WP_Error {
		$post_id = (int) ( $payload['wordpress_post_id'] ?? $payload['wp_post_id'] ?? 0 );
		$url     = (string) ( $payload['wordpress_post_url'] ?? $payload['wp_url'] ?? '' );
		$status  = (string) ( $payload['status'] ?? $payload['wp_status'] ?? '' );
		$when    = $payload['published_at'] ?? $payload['scheduled_at'] ?? null;
		$body    = [
			'wordpress_post_id'  => $post_id,
			'wordpress_post_url' => $url,
			'status'             => $status,
			'wp_post_id'         => $post_id,
			'wp_url'             => $url,
			'wp_status'          => $status,
			'site_url'           => $payload['site_url'] ?? home_url(),
			'published_at'       => $when,
			'scheduled_at'       => $when,
		];
		// Chave única por evento: os retries desta chamada reusam a
		// mesma chave (replay seguro), mas uma transição nova
		// (rascunho -> agendado -> rascunho) precisa executar de novo,
		// não receber replay da primeira vez.
		$key = 'wp-pub-' . wp_generate_uuid4();
		return $this->request( 'POST', '/articles/' . rawurlencode( $id ) . '/wordpress', [
			'body'             => $body,
			'timeout'          => 20,
			'headers'          => [ 'Idempotency-Key' => $key ],
			'idempotent_retry' => true,
		] );
	}

	public function publish_article( string $id, array $params = [] ): array|WP_Error {
		return $this->wordpress_callback( $id, $params );
	}

	public function list_library( array $args = [] ): array|WP_Error {
		$res = $this->list_articles( $args );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$items = self::normalize_list( $res );
		return [
			'items' => array_map( [ self::class, 'normalize_article' ], $items ),
			'total' => (int) ( $res['meta']['pagination']['total'] ?? $res['total'] ?? count( $items ) ),
		];
	}

	// =====================================================================
	// PAGES
	// =====================================================================

	/** GET /pages — 404/405 = app ainda sem páginas (fallback: WP nativo). */
	public function list_pages( array $args = [] ): array|WP_Error {
		$res = $this->get( '/pages', $args );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$items = self::normalize_list( $res );
		return [
			'items' => array_map( [ self::class, 'normalize_article' ], $items ),
			'total' => (int) ( $res['meta']['pagination']['total'] ?? $res['total'] ?? count( $items ) ),
		];
	}

	/** POST /pages — gera página no app. 404/405 = fallback gerar artigo tipo página. */
	public function generate_page( array $params ): array|WP_Error {
		$key  = 'wp-page-' . wp_generate_uuid4();
		$page = null;
		for ( $attempt = 0; $attempt < 3; $attempt++ ) {
			if ( $attempt > 0 ) {
				sleep( [ 3, 8 ][ $attempt - 1 ] );
			}
			$res = $this->request( 'POST', '/pages', [
				'body'    => $params,
				'timeout' => 180,
				'headers' => [ 'Idempotency-Key' => $key ],
			] );
			if ( ! is_wp_error( $page ) || ! $this->is_ambiguous_failure( $page ) ) {
				break;
			}
		}
		return is_wp_error( $res ) ? $res : self::normalize_article( $res );
	}

	public function page_wordpress_callback( string $id, array $payload ): array|WP_Error {
		$page_id = (int) ( $payload['wordpress_page_id'] ?? $payload['wordpress_post_id'] ?? $payload['wp_post_id'] ?? 0 );
		$url     = (string) ( $payload['wordpress_page_url'] ?? $payload['wordpress_post_url'] ?? $payload['wp_url'] ?? '' );
		$status  = (string) ( $payload['status'] ?? $payload['wp_status'] ?? '' );
		$when    = $payload['published_at'] ?? $payload['scheduled_at'] ?? null;
		$body    = [
			'wordpress_page_id'  => $page_id,
			'wordpress_page_url' => $url,
			'status'             => $status,
			'wp_post_id'         => $page_id,
			'wp_url'             => $url,
			'wp_status'          => $status,
			'site_url'           => $payload['site_url'] ?? home_url(),
			'published_at'       => $when,
			'scheduled_at'       => $when,
		];
		$key = 'wp-page-pub-' . wp_generate_uuid4(); // única por evento (ver wordpress_callback)
		return $this->request( 'POST', '/pages/' . rawurlencode( $id ) . '/wordpress', [
			'body'             => $body,
			'timeout'          => 20,
			'headers'          => [ 'Idempotency-Key' => $key ],
			'idempotent_retry' => true,
		] );
	}

	// =====================================================================
	// SCHEDULING
	// =====================================================================

	public function list_scheduled(): array|WP_Error {
		$res = $this->get( '/scheduling' );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		return [ 'items' => self::normalize_list( $res ) ];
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
	// SEO PERFORMANCE
	// =====================================================================

	/**
	 * GET /seo/performance?site_url= — se ausente, cai para /seo/status
	 * (propriedades conectadas) e devolve estado honesto sem métricas.
	 */
	public function seo_performance( array $args = [] ): array|WP_Error {
		$args = array_merge( [ 'site_url' => home_url() ], $args );
		$res  = $this->get( '/seo/performance', $args );
		if ( ! is_wp_error( $res ) ) {
			return $res;
		}
		if ( ! $this->is_missing_endpoint( $res ) ) {
			return $res;
		}
		$status = $this->get( '/seo/status' );
		if ( is_wp_error( $status ) ) {
			return $status;
		}
		return [
			'connected'            => (int) ( $status['connected_properties'] ?? 0 ) > 0,
			'connected_properties' => (int) ( $status['connected_properties'] ?? 0 ),
			'properties'           => $status['properties'] ?? [],
			'metrics'              => null,
			'note'                 => 'endpoint_performance_ausente',
		];
	}

	// =====================================================================
	// PAYMENTS / BLOGGER (compat)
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
	// Normalização
	// =====================================================================

	public function is_missing_endpoint( WP_Error $err ): bool {
		$status = (int) ( $err->get_error_data()['status'] ?? 0 );
		return in_array( $status, [ 404, 405, 501 ], true );
	}

	/** Extrai a lista de qualquer envelope conhecido, sem vazar 'meta' como item. */
	public static function normalize_list( array $res ): array {
		foreach ( [ 'items', 'articles', 'pages', 'scheduled', 'results' ] as $key ) {
			if ( isset( $res[ $key ] ) && is_array( $res[ $key ] ) ) {
				return array_values( array_filter( $res[ $key ], 'is_array' ) );
			}
		}
		$numeric = [];
		foreach ( $res as $k => $v ) {
			if ( is_int( $k ) && is_array( $v ) ) {
				$numeric[] = $v;
			}
		}
		return $numeric;
	}

	/** Desembrulha {article}/{page} e uniformiza nomes de campo. */
	public static function normalize_article( array $res ): array {
		$a = $res;
		foreach ( [ 'article', 'page', 'item' ] as $key ) {
			if ( isset( $res[ $key ] ) && is_array( $res[ $key ] ) ) {
				$a = $res[ $key ];
				break;
			}
		}
		$a['id']                 = (string) ( $a['id'] ?? '' );
		$a['title']              = (string) ( $a['title'] ?? '' );
		$a['content']            = (string) ( $a['content'] ?? $a['body'] ?? $a['html'] ?? '' );
		$a['excerpt']            = (string) ( $a['excerpt'] ?? $a['meta_description'] ?? $a['seo_description'] ?? '' );
		$a['meta_description']   = (string) ( $a['meta_description'] ?? $a['seo_description'] ?? $a['excerpt'] ?? '' );
		$a['meta_title']         = (string) ( $a['meta_title'] ?? $a['seo_title'] ?? $a['title'] ?? '' );
		$a['slug']               = (string) ( $a['slug'] ?? '' );
		$a['keyword']            = (string) ( $a['keyword'] ?? $a['focus_keyword'] ?? '' );
		$a['category']           = is_array( $a['category'] ?? null ) ? (string) ( $a['category']['name'] ?? '' ) : (string) ( $a['category'] ?? '' );
		$tags                    = $a['tags'] ?? $a['secondary_keywords'] ?? $a['secondaryKeywords'] ?? [];
		$a['tags']               = is_array( $tags ) ? array_values( array_map( 'strval', $tags ) ) : array_values( array_filter( array_map( 'trim', explode( ',', (string) $tags ) ) ) );
		$a['featured_image_url'] = (string) ( $a['featured_image_url'] ?? $a['image_url'] ?? $a['cover_url'] ?? $a['cover_image_url'] ?? $a['og_image'] ?? '' );
		$a['status']             = (string) ( $a['status'] ?? '' );
		$a['wordpress_post_id']  = isset( $a['wordpress_post_id'] ) ? (int) $a['wordpress_post_id'] : null;
		$a['wordpress_post_url'] = (string) ( $a['wordpress_post_url'] ?? '' );
		$a['wordpress_status']   = (string) ( $a['wordpress_status'] ?? '' );
		return $a;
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
			'Accept'        => 'application/json',
			'Content-Type'  => 'application/json',
			'X-Plugin'      => 'blogai-pro-wp/' . BLOGAI_PRO_VERSION,
			'X-Plugin-Site' => home_url(),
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
		// Retry com espera só onde repetir é seguro: GET (leitura) ou
		// escrita com Idempotency-Key tratada por quem chama. Cobre
		// transporte (cURL 52/18: resposta vazia/fechada) e 502/503/504
		// intermitentes do Worker — sem espera, as tentativas caíam na
		// mesma janela de falha.
		$can_retry = 'GET' === strtoupper( $method ) || ! empty( $args['idempotent_retry'] );
		$response  = wp_remote_request( $url, $request_args );
		for ( $attempt = 0; $can_retry && $attempt < 5; $attempt++ ) {
			$code_now = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
			$empty_ok = ! is_wp_error( $response ) && $code_now < 400
				&& '' === trim( (string) wp_remote_retrieve_body( $response ) );
			if ( ! is_wp_error( $response ) && ! in_array( $code_now, [ 502, 503, 504 ], true ) && ! $empty_ok ) {
				break;
			}
			sleep( [ 1, 2, 4, 8, 8 ][ $attempt ] );
			$response = wp_remote_request( $url, $request_args );
		}

		if ( is_wp_error( $response ) ) {
			Helpers::log( 'API request error', [ 'endpoint' => $endpoint, 'error' => $response->get_error_message() ] );
			return new WP_Error( $response->get_error_code(), $response->get_error_message(), [ 'status' => 502 ] );
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( 401 === $code ) {
			delete_option( 'blogai_pro_auth_token' );
			return new WP_Error( 'blogai_pro_unauthorized', __( 'Sessão expirada. Faça login novamente.', 'blogai-pro' ), [ 'status' => 401 ] );
		}

		if ( $code >= 400 ) {
			$msg = is_array( $body )
				? ( $body['error']['message'] ?? $body['message'] ?? __( 'Erro na API.', 'blogai-pro' ) )
				: __( 'Erro na API.', 'blogai-pro' );
			return new WP_Error( 'blogai_pro_api_error', is_string( $msg ) ? $msg : __( 'Erro na API.', 'blogai-pro' ), [ 'status' => $code, 'response' => $body ] );
		}

		if ( ! is_array( $body ) || [] === $body ) {
			// 2xx com corpo vazio/inválido: o servidor pode ter concluído
			// e a resposta se perdido. Tratar como sucesso gerava artigo
			// vazio e retry duplicado; vira erro ambíguo (502) p/ quem
			// chama checar o estado antes de repetir.
			if ( 'DELETE' === strtoupper( $method ) ) {
				return [ 'ok' => true ];
			}
			Helpers::log( 'API empty response', [ 'endpoint' => $endpoint, 'status' => $code ] );
			return new WP_Error( 'blogai_pro_empty_response', __( 'Resposta vazia da API; verifique a biblioteca antes de repetir.', 'blogai-pro' ), [ 'status' => 502 ] );
		}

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
