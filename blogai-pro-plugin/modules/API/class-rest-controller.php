<?php
/**
 * Rotas REST internas do plugin (namespace blogai-pro/v1).
 * Thin-adapter sobre a API oficial + WordPress nativo (publicar/agendar).
 * Fallbacks honestos quando o app ainda não expõe o endpoint:
 *  - editar sem PATCH  -> override local aplicado ao publicar
 *  - duplicar sem POST -> cópia como rascunho WP (avisado na resposta)
 *  - páginas sem /pages -> gerar via /articles e criar página nativa
 *
 * @package BlogAI_Pro
 */

namespace BlogAI_Pro\Modules\API;

use BlogAI_Pro\Includes\Helpers;
use BlogAI_Pro\Modules\Authentication\Auth_Manager;
use BlogAI_Pro\Modules\Publisher\Publisher;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class REST_Controller {

	private const NAMESPACE       = 'blogai-pro/v1';
	private const OVERRIDES_OPTION = 'blogai_pro_article_overrides';

	public function __construct( private Auth_Manager $auth, private Client $api ) {}

	public function register_hooks(): void {
		add_action( 'rest_api_init', [ $this, 'register_routes' ] );
		add_action( 'blogai_pro_retry_callbacks', [ $this, 'retry_callbacks' ] );
	}

	public function permissions(): bool {
		return current_user_can( 'manage_options' );
	}

	public function register_routes(): void {
		$ns   = self::NAMESPACE;
		$perm = [ $this, 'permissions' ];
		$r    = static fn( string $route, string $methods, string $cb ) => [
			'methods' => $methods, 'permission_callback' => $perm, 'callback' => $cb,
		];
		unset( $r );

		$routes = [
			[ '/login', 'POST', 'login' ],
			[ '/logout', 'POST', 'logout' ],
			[ '/me', 'GET', 'me' ],
			[ '/dashboard', 'GET', 'dashboard' ],
			[ '/account', 'GET', 'dashboard' ],
			[ '/profile', 'GET', 'profile' ],
			[ '/credits', 'GET', 'credits' ],
			[ '/library', 'GET', 'library' ],
			[ '/generate', 'POST', 'generate' ],
			[ '/articles/(?P<id>[^/]+)', 'GET', 'get_article' ],
			[ '/articles/(?P<id>[^/]+)', 'PATCH', 'update_article' ],
			[ '/articles/(?P<id>[^/]+)', 'DELETE', 'delete_article' ],
			[ '/articles/(?P<id>[^/]+)/duplicate', 'POST', 'duplicate_article' ],
			[ '/articles/(?P<id>[^/]+)/publish', 'POST', 'publish_article' ],
			[ '/articles/(?P<id>[^/]+)/wordpress', 'POST', 'publish_article' ],
			[ '/pages', 'GET', 'pages_list' ],
			[ '/pages', 'POST', 'pages_create' ],
			[ '/pages/generate', 'POST', 'pages_generate' ],
			[ '/scheduled', 'GET', 'scheduled_list' ],
			[ '/scheduled', 'POST', 'scheduled_create' ],
			[ '/scheduled/(?P<id>[^/]+)', 'DELETE', 'scheduled_cancel' ],
			[ '/seo/performance', 'GET', 'seo_performance' ],
			[ '/payments/overview', 'GET', 'payments_overview' ],
			[ '/payments/pix', 'POST', 'payments_pix' ],
		];
		foreach ( $routes as [ $route, $methods, $cb ] ) {
			register_rest_route( $ns, $route, [
				'methods'             => $methods,
				'permission_callback' => $perm,
				'callback'            => [ $this, $cb ],
			] );
		}
	}

	private function respond( mixed $res, int $ok_status = 200 ): WP_REST_Response {
		if ( is_wp_error( $res ) ) {
			$status = (int) ( $res->get_error_data()['status'] ?? 400 );
			if ( $status < 400 || $status > 599 ) {
				$status = 400;
			}
			return new WP_REST_Response( [ 'ok' => false, 'message' => $res->get_error_message() ], $status );
		}
		return new WP_REST_Response( $res, $ok_status );
	}

	// ----------------------------------------------------------------- Auth
	public function login( WP_REST_Request $r ): WP_REST_Response {
		return rest_ensure_response( $this->auth->login( (string) $r->get_param( 'email' ), (string) $r->get_param( 'password' ) ) );
	}

	public function logout(): WP_REST_Response {
		$this->auth->logout();
		return rest_ensure_response( [ 'ok' => true ] );
	}

	public function me(): WP_REST_Response {
		return $this->respond( $this->api->auth_me() );
	}

	// ------------------------------------------------------------ Dashboard
	public function dashboard(): WP_REST_Response {
		$res = $this->api->get_dashboard();
		if ( is_wp_error( $res ) ) {
			// Dashboard nunca quebra: devolve erro estruturado p/ a tela mostrar.
			return new WP_REST_Response( [
				'ok' => false, 'message' => $res->get_error_message(),
				'plan' => '—', 'credits' => 0, 'traffic' => null,
			], 200 );
		}
		return rest_ensure_response( array_merge( [ 'ok' => true ], $res ) );
	}

	public function profile(): WP_REST_Response { return $this->respond( $this->api->get_profile() ); }
	public function credits(): WP_REST_Response { return $this->respond( $this->api->get_credits() ); }

	// -------------------------------------------------------------- Artigos
	public function library( WP_REST_Request $r ): WP_REST_Response {
		$args = array_filter( [
			'page'     => (int) $r->get_param( 'page' ) ?: null,
			'per_page' => (int) $r->get_param( 'per_page' ) ?: 50,
			'status'   => sanitize_text_field( (string) $r->get_param( 'status' ) ) ?: null,
			'search'   => sanitize_text_field( (string) $r->get_param( 'search' ) ) ?: null,
		] );
		$res = $this->api->list_library( $args );
		if ( is_wp_error( $res ) ) {
			return $this->respond( $res );
		}
		$publisher = new Publisher();
		foreach ( $res['items'] as &$item ) {
			$item = $this->apply_override( $item );
			$wp_id = $publisher->find_existing( (string) $item['id'] );
			// Vínculo local (meta) ou o registrado no app pelo callback.
			$item['wp_post_id'] = $wp_id ?: ( $item['wordpress_post_id'] ?? null );
			$item['wp_status']  = $wp_id ? get_post_status( $wp_id ) : ( $item['wordpress_status'] ?? null );
			$item['wp_edit_url'] = $wp_id ? get_edit_post_link( $wp_id, 'raw' ) : null;
		}
		unset( $item );
		return rest_ensure_response( $res );
	}

	public function generate( WP_REST_Request $r ): WP_REST_Response {
		$tags = $this->sanitize_tags( $r->get_param( 'tags' ) );
		$params = array_filter( [
			'topic'             => sanitize_text_field( (string) $r->get_param( 'topic' ) ),
			'keyword'           => sanitize_text_field( (string) ( $r->get_param( 'keyword' ) ?: $r->get_param( 'topic' ) ) ),
			'tone'              => sanitize_text_field( (string) ( $r->get_param( 'tone' ) ?: 'profissional' ) ),
			'language'          => sanitize_text_field( (string) ( $r->get_param( 'language' ) ?: 'pt-BR' ) ),
			'length'            => sanitize_text_field( (string) ( $r->get_param( 'length' ) ?: 'medium' ) ),
			'category'          => sanitize_text_field( (string) $r->get_param( 'category' ) ),
			'secondaryKeywords' => $tags ?: null,
			'slug'              => sanitize_title( (string) $r->get_param( 'slug' ) ),
			'metaHint'          => sanitize_text_field( (string) $r->get_param( 'meta_description' ) ),
			'includeImages'     => $r->get_param( 'include_images' ) ? true : null,
		], static fn( $v ) => null !== $v && '' !== $v );
		if ( '' === ( $params['topic'] ?? '' ) ) {
			return $this->respond( new WP_Error( 'blogai_pro_validation', __( 'Informe o tópico do artigo.', 'blogai-pro' ), [ 'status' => 422 ] ) );
		}
		$article = $this->api->generate_article( $params );
		if ( is_wp_error( $article ) ) {
			return $this->respond( $article );
		}
		// Campos da tela que o app pode não devolver: preserva p/ publicar.
		// Escolhas da tela vencem o retorno genérico do app.
		$article['category'] = ( $params['category'] ?? '' ) ?: $article['category'];
		$article['tags']     = array_values( array_unique( array_merge( $tags, (array) $article['tags'] ) ) );
		$article['slug']     = ( $params['slug'] ?? '' ) ?: $article['slug'];
		if ( empty( $article['meta_description'] ) && ! empty( $params['metaHint'] ) ) {
			$article['meta_description'] = $params['metaHint'];
		}
		$image = esc_url_raw( (string) $r->get_param( 'featured_image_url' ) );
		if ( '' !== $image ) {
			$article['featured_image_url'] = $image;
		}
		return rest_ensure_response( $article );
	}

	public function get_article( WP_REST_Request $r ): WP_REST_Response {
		$article = $this->api->get_article( (string) $r['id'] );
		return is_wp_error( $article ) ? $this->respond( $article ) : rest_ensure_response( $this->apply_override( $article ) );
	}

	public function update_article( WP_REST_Request $r ): WP_REST_Response {
		$id   = (string) $r['id'];
		$data = $this->sanitize_article_payload( $r );
		if ( ! $data ) {
			return $this->respond( new WP_Error( 'blogai_pro_validation', __( 'Nada para atualizar.', 'blogai-pro' ), [ 'status' => 422 ] ) );
		}
		$res = $this->api->update_article( $id, $data );
		if ( ! is_wp_error( $res ) ) {
			$this->clear_override( $id );
			return rest_ensure_response( array_merge( $this->apply_override( $res ), [ 'saved_to' => 'app' ] ) );
		}
		if ( ! $this->api->is_missing_endpoint( $res ) ) {
			return $this->respond( $res );
		}
		// App sem PATCH: guarda edição local, aplicada ao publicar neste WP.
		$overrides        = (array) get_option( self::OVERRIDES_OPTION, [] );
		$overrides[ $id ] = array_merge( (array) ( $overrides[ $id ] ?? [] ), $data );
		update_option( self::OVERRIDES_OPTION, $overrides, false );
		$article = $this->api->get_article( $id );
		$merged  = is_wp_error( $article ) ? array_merge( [ 'id' => $id ], $data ) : $this->apply_override( $article );
		return rest_ensure_response( array_merge( $merged, [
			'saved_to' => 'local',
			'message'  => __( 'Edição salva neste WordPress (o app ainda não expõe PATCH /articles/{id}); será aplicada ao publicar.', 'blogai-pro' ),
		] ) );
	}

	public function delete_article( WP_REST_Request $r ): WP_REST_Response {
		$id  = (string) $r['id'];
		$res = $this->api->delete_article( $id );
		if ( ! is_wp_error( $res ) ) {
			$this->clear_override( $id );
		}
		return $this->respond( $res );
	}

	public function duplicate_article( WP_REST_Request $r ): WP_REST_Response {
		$id  = (string) $r['id'];
		$res = $this->api->duplicate_article( $id );
		if ( ! is_wp_error( $res ) ) {
			return rest_ensure_response( array_merge( $res, [ 'duplicated_to' => 'app' ] ) );
		}
		if ( ! $this->api->is_missing_endpoint( $res ) ) {
			return $this->respond( $res );
		}
		// Sem endpoint: cópia real como rascunho WP, sem regenerar nem cobrar.
		$article = $this->api->get_article( $id );
		if ( is_wp_error( $article ) ) {
			return $this->respond( $article );
		}
		$article          = $this->apply_override( $article );
		$article['id']    = ''; // cópia nova, não amarra à idempotência do original
		$article['title'] = ( $article['title'] ?: __( 'Artigo', 'blogai-pro' ) ) . ' ' . __( '(cópia)', 'blogai-pro' );
		$article['slug']  = '';
		$published = ( new Publisher() )->publish( $article, [ 'status' => 'draft', 'force_new' => true ] );
		if ( is_wp_error( $published ) ) {
			return $this->respond( $published );
		}
		return rest_ensure_response( [
			'ok'            => true,
			'duplicated_to' => 'wordpress_draft',
			'post_id'       => $published['post_id'],
			'edit_url'      => get_edit_post_link( $published['post_id'], 'raw' ),
			'message'       => __( 'O app ainda não expõe POST /articles/{id}/duplicate; a cópia foi criada como rascunho neste WordPress, sem custo de créditos.', 'blogai-pro' ),
		] );
	}

	/**
	 * Publicar rascunho / publicar / agendar neste WP + callback ao app.
	 * Idempotente: mesmo artigo atualiza o mesmo post.
	 */
	public function publish_article( WP_REST_Request $r ): WP_REST_Response {
		$id      = (string) $r['id'];
		$article = $this->api->get_article( $id );
		if ( is_wp_error( $article ) ) {
			return $this->respond( $article );
		}
		$article = $this->apply_override( $article );
		// Edições vindas da tela têm prioridade sobre o salvo.
		$article = array_merge( $article, $this->sanitize_article_payload( $r ) );

		$resolved = $this->resolve_schedule(
			sanitize_text_field( (string) $r->get_param( 'status' ) ),
			sanitize_text_field( (string) ( $r->get_param( 'publish_at' ) ?: $r->get_param( 'scheduled_at' ) ) )
		);
		if ( is_wp_error( $resolved ) ) {
			return $this->respond( $resolved );
		}
		$opts = [
			'status'             => $resolved['status'],
			'category_id'        => (int) $r->get_param( 'category_id' ),
			'category'           => sanitize_text_field( (string) $r->get_param( 'category' ) ),
			'tags'               => $this->sanitize_tags( $r->get_param( 'tags' ) ) ?: ( $article['tags'] ?? [] ),
			'featured_image_url' => esc_url_raw( (string) ( $r->get_param( 'featured_image_url' ) ?: $article['featured_image_url'] ?? '' ) ),
			'publish_at'         => $resolved['publish_at'],
		];
		$result = ( new Publisher() )->publish( $article, $opts );
		if ( is_wp_error( $result ) ) {
			return $this->respond( $result );
		}
		$post_id = $result['post_id'];

		$callback = $this->send_callback( $id, $post_id, $result['status'], $opts['publish_at'] );

		// Agendamento também registrado no app quando o endpoint existe.
		$app_schedule = null;
		if ( 'future' === $result['status'] && $opts['publish_at'] ) {
			$sched = $this->api->schedule_post( [
				'article_id'   => $id,
				'scheduled_at' => gmdate( 'c', (int) Publisher::parse_schedule( $opts['publish_at'] ) ),
			] );
			$app_schedule = is_wp_error( $sched ) ? false : true;
		}

		return rest_ensure_response( [
			'ok'            => true,
			'post_id'       => $post_id,
			'reused'        => $result['reused'],
			'status'        => $result['status'],
			'edit_url'      => get_edit_post_link( $post_id, 'raw' ),
			'permalink'     => get_permalink( $post_id ),
			'callback_ok'   => $callback,
			'app_scheduled' => $app_schedule,
		] );
	}

	private function send_callback( string $article_id, int $post_id, string $status, string $publish_at = '' ): bool {
		$when    = 'future' === $status && $publish_at ? gmdate( 'c', (int) Publisher::parse_schedule( $publish_at ) ) : null;
		$payload = [
			'wordpress_post_id'  => $post_id,
			'wordpress_post_url' => get_permalink( $post_id ) ?: '',
			'status'             => $status,
			'wp_post_id'         => $post_id,
			'wp_url'             => get_permalink( $post_id ) ?: '',
			'wp_status'          => $status,
			'site_url'           => home_url(),
			'published_at'       => $when,
			'scheduled_at'       => $when,
		];
		$res = $this->api->wordpress_callback( $article_id, $payload );
		if ( is_wp_error( $res ) ) {
			// Não perde o aviso: guarda pendente e agenda nova tentativa.
			update_post_meta( $post_id, '_blogai_pro_callback_pending', [ 'article_id' => $article_id, 'payload' => $payload ] );
			if ( ! wp_next_scheduled( 'blogai_pro_retry_callbacks' ) ) {
				wp_schedule_single_event( time() + HOUR_IN_SECONDS, 'blogai_pro_retry_callbacks' );
			}
			Helpers::log( 'WordPress callback pending', [ 'article_id' => $article_id, 'error' => $res->get_error_message() ] );
			return false;
		}
		delete_post_meta( $post_id, '_blogai_pro_callback_pending' );
		return true;
	}

	public function retry_callbacks(): void {
		$posts = get_posts( [
			'post_type' => [ 'post', 'page' ], 'post_status' => 'any', 'posts_per_page' => 20,
			'meta_key' => '_blogai_pro_callback_pending', // phpcs:ignore WordPress.DB.SlowDBQuery
		] );
		foreach ( $posts as $post ) {
			$pending = get_post_meta( $post->ID, '_blogai_pro_callback_pending', true );
			if ( is_array( $pending ) && ! empty( $pending['article_id'] ) ) {
				$this->send_callback( (string) $pending['article_id'], (int) $post->ID, (string) get_post_status( $post->ID ) );
			}
		}
	}

	// --------------------------------------------------------------- Páginas
	public function pages_list(): WP_REST_Response {
		$wp_pages = array_map( static fn( $p ) => [
			'id'         => (string) $p->ID,
			'title'      => $p->post_title,
			'status'     => $p->post_status,
			'updated_at' => $p->post_modified_gmt,
			'edit_url'   => get_edit_post_link( $p->ID, 'raw' ),
			'permalink'  => get_permalink( $p->ID ),
			'source'     => get_post_meta( $p->ID, Publisher::META_SOURCE, true ) ? 'blogai-pro' : 'wordpress',
		], get_posts( [ 'post_type' => 'page', 'post_status' => [ 'publish', 'draft', 'future', 'private' ], 'posts_per_page' => 100 ] ) );

		$app = $this->api->list_pages();
		return rest_ensure_response( [
			'wordpress' => $wp_pages,
			'app'       => is_wp_error( $app ) ? [] : $app['items'],
			'app_pages_endpoint' => ! is_wp_error( $app ),
		] );
	}

	/** Cria página nativa WP a partir de título/conteúdo (ou página do app). */
	public function pages_create( WP_REST_Request $r ): WP_REST_Response {
		$article = [
			'id'               => sanitize_text_field( (string) $r->get_param( 'app_page_id' ) ),
			'title'            => sanitize_text_field( (string) $r->get_param( 'title' ) ),
			'content'          => wp_kses_post( (string) $r->get_param( 'content' ) ),
			'excerpt'          => sanitize_textarea_field( (string) $r->get_param( 'meta_description' ) ),
			'meta_title'       => sanitize_text_field( (string) $r->get_param( 'meta_title' ) ),
			'meta_description' => sanitize_text_field( (string) $r->get_param( 'meta_description' ) ),
			'slug'             => sanitize_title( (string) $r->get_param( 'slug' ) ),
			'featured_image_url' => esc_url_raw( (string) $r->get_param( 'featured_image_url' ) ),
		];
		if ( '' === $article['title'] ) {
			return $this->respond( new WP_Error( 'blogai_pro_validation', __( 'Informe o título da página.', 'blogai-pro' ), [ 'status' => 422 ] ) );
		}
		$resolved = $this->resolve_schedule(
			sanitize_text_field( (string) $r->get_param( 'status' ) ),
			sanitize_text_field( (string) ( $r->get_param( 'publish_at' ) ?: $r->get_param( 'scheduled_at' ) ) ),
			'draft'
		);
		if ( is_wp_error( $resolved ) ) {
			return $this->respond( $resolved );
		}
		$result = ( new Publisher() )->publish( $article, [
			'post_type'  => 'page',
			'status'     => $resolved['status'],
			'publish_at' => $resolved['publish_at'],
		] );
		if ( is_wp_error( $result ) ) {
			return $this->respond( $result );
		}
		$callback = null;
		if ( '' !== $article['id'] ) {
			$cb       = $this->api->page_wordpress_callback( $article['id'], [
				'wordpress_page_id' => $result['post_id'], 'wordpress_page_url' => get_permalink( $result['post_id'] ) ?: '',
				'status' => $result['status'], 'wp_post_id' => $result['post_id'],
				'wp_url' => get_permalink( $result['post_id'] ) ?: '', 'wp_status' => $result['status'],
				'site_url' => home_url(),
			] );
			$callback = ! is_wp_error( $cb );
		}
		return rest_ensure_response( [
			'ok' => true, 'post_id' => $result['post_id'], 'reused' => $result['reused'],
			'status' => $result['status'], 'edit_url' => get_edit_post_link( $result['post_id'], 'raw' ),
			'permalink' => get_permalink( $result['post_id'] ), 'callback_ok' => $callback,
		] );
	}

	/** Gera página com IA: POST /pages do app; sem endpoint, gera via /articles. */
	public function pages_generate( WP_REST_Request $r ): WP_REST_Response {
		$topic = sanitize_text_field( (string) $r->get_param( 'topic' ) );
		if ( '' === $topic ) {
			return $this->respond( new WP_Error( 'blogai_pro_validation', __( 'Informe o tema da página.', 'blogai-pro' ), [ 'status' => 422 ] ) );
		}
		$params = array_filter( [
			'topic'         => $topic,
			'keyword'       => $topic,
			'type'          => 'page',
			'tone'          => sanitize_text_field( (string) ( $r->get_param( 'tone' ) ?: 'profissional' ) ),
			'language'      => sanitize_text_field( (string) ( $r->get_param( 'language' ) ?: 'pt-BR' ) ),
			'length'        => sanitize_text_field( (string) ( $r->get_param( 'length' ) ?: 'medium' ) ),
			'slug'          => sanitize_title( (string) $r->get_param( 'slug' ) ),
			'metaHint'      => sanitize_text_field( (string) $r->get_param( 'meta_description' ) ),
			'includeImages' => $r->get_param( 'include_images' ) ? true : null,
		], static fn( $v ) => null !== $v && '' !== $v );

		$page = $this->api->generate_page( $params );
		$via  = 'app_pages';
		if ( is_wp_error( $page ) && $this->api->is_missing_endpoint( $page ) ) {
			$page = $this->api->generate_article( $params );
			$via  = 'app_articles_fallback';
		}
		if ( is_wp_error( $page ) ) {
			return $this->respond( $page );
		}
		return rest_ensure_response( array_merge( $page, [ 'generated_via' => $via ] ) );
	}

	// ----------------------------------------------------------- Agendamento
	public function scheduled_list(): WP_REST_Response {
		$wp_future = array_map( static fn( $p ) => [
			'id'           => 'wp:' . $p->ID,
			'post_id'      => (int) $p->ID,
			'title'        => $p->post_title,
			'status'       => $p->post_status,
			'scheduled_at' => get_post_time( 'c', true, $p ),
			'edit_url'     => get_edit_post_link( $p->ID, 'raw' ),
			'source'       => 'wordpress',
			'article_id'   => get_post_meta( $p->ID, Publisher::META_ARTICLE_ID, true ) ?: null,
		], get_posts( [
			'post_type' => [ 'post', 'page' ], 'post_status' => 'future',
			'posts_per_page' => 100, 'orderby' => 'date', 'order' => 'ASC',
		] ) );

		$app = $this->api->list_scheduled();
		$app_items = [];
		if ( ! is_wp_error( $app ) ) {
			foreach ( $app['items'] as $item ) {
				$app_items[] = [
					'id'           => 'app:' . ( $item['id'] ?? '' ),
					'title'        => $item['title'] ?? $item['article_title'] ?? __( '(artigo do app)', 'blogai-pro' ),
					'status'       => $item['status'] ?? 'scheduled',
					'scheduled_at' => $item['scheduled_at'] ?? $item['publish_at'] ?? null,
					'source'       => 'app',
					'article_id'   => $item['article_id'] ?? null,
				];
			}
		}
		return rest_ensure_response( [ 'items' => array_merge( $wp_future, $app_items ), 'app_error' => is_wp_error( $app ) ? $app->get_error_message() : null ] );
	}

	public function scheduled_create( WP_REST_Request $r ): WP_REST_Response {
		// Agendar de verdade = post futuro nativo (+ registro no app).
		if ( empty( $r['id'] ) && $r->get_param( 'article_id' ) ) {
			$r->set_param( 'id', sanitize_text_field( (string) $r->get_param( 'article_id' ) ) );
		}
		$r->set_param( 'status', 'future' );
		return $this->publish_article( $r );
	}

	/**
	 * Normaliza status+data de agendamento. Regras (nunca publica na
	 * hora por ambiguidade):
	 *  - status 'scheduled'/'future' exige data futura válida;
	 *  - data presente (publish_at/scheduled_at) com status vazio ou
	 *    'publish' vira agendamento ('future'); com 'draft' é 422;
	 *  - formato não reconhecido ou data passada é 422;
	 *  - status desconhecido é 422 (antes caía no padrão e publicava).
	 * Formatos: ISO 8601 com fuso, "Y-m-d H:i:s" em UTC e
	 * datetime-local (horário do site). Retorna publish_at em ISO UTC.
	 *
	 * @return array{status:string,publish_at:string}|WP_Error
	 */
	private function resolve_schedule( string $status, string $publish_at, string $empty_status = '' ): array|WP_Error {
		$status = strtolower( trim( $status ) );
		if ( 'scheduled' === $status ) {
			$status = 'future';
		}
		if ( '' !== $status && ! in_array( $status, [ 'draft', 'publish', 'future' ], true ) ) {
			return new WP_Error( 'blogai_pro_bad_status', __( 'Status inválido; use draft, publish ou future (agendar). Nada foi publicado.', 'blogai-pro' ), [ 'status' => 422 ] );
		}
		if ( '' !== trim( $publish_at ) ) {
			$when = Publisher::parse_schedule( $publish_at );
			if ( ! $when ) {
				return new WP_Error( 'blogai_pro_bad_schedule', __( 'Formato de data não reconhecido; use ISO 8601 ou Y-m-d H:i:s (UTC). Nada foi publicado.', 'blogai-pro' ), [ 'status' => 422 ] );
			}
			if ( $when <= time() ) {
				return new WP_Error( 'blogai_pro_bad_schedule', __( 'A data de agendamento precisa estar no futuro. Nada foi publicado.', 'blogai-pro' ), [ 'status' => 422 ] );
			}
			if ( 'draft' === $status ) {
				return new WP_Error( 'blogai_pro_bad_schedule', __( 'Rascunho com data de agendamento é ambíguo; escolha agendar ou remover a data.', 'blogai-pro' ), [ 'status' => 422 ] );
			}
			return [ 'status' => 'future', 'publish_at' => gmdate( 'c', $when ) ];
		}
		if ( 'future' === $status ) {
			return new WP_Error( 'blogai_pro_bad_schedule', __( 'Informe a data futura do agendamento. Nada foi publicado.', 'blogai-pro' ), [ 'status' => 422 ] );
		}
		return [ 'status' => '' === $status ? $empty_status : $status, 'publish_at' => '' ];
	}

	public function scheduled_cancel( WP_REST_Request $r ): WP_REST_Response {
		$id = (string) $r['id'];
		if ( str_starts_with( $id, 'wp:' ) ) {
			$post_id = (int) substr( $id, 3 );
			if ( ! get_post( $post_id ) ) {
				return $this->respond( new WP_Error( 'blogai_pro_not_found', __( 'Agendamento não encontrado.', 'blogai-pro' ), [ 'status' => 404 ] ) );
			}
			// Cancelar = voltar para rascunho (não apaga conteúdo).
			wp_update_post( [ 'ID' => $post_id, 'post_status' => 'draft' ] );
			return rest_ensure_response( [ 'ok' => true, 'cancelled' => $id, 'new_status' => 'draft' ] );
		}
		$app_id = str_starts_with( $id, 'app:' ) ? substr( $id, 4 ) : $id;
		return $this->respond( $this->api->cancel_scheduled( $app_id ) );
	}

	// ------------------------------------------------------------------- SEO
	public function seo_performance( WP_REST_Request $r ): WP_REST_Response {
		$site = esc_url_raw( (string) ( $r->get_param( 'site_url' ) ?: home_url() ) );
		$res  = $this->api->seo_performance( [ 'site_url' => $site ] );
		if ( is_wp_error( $res ) ) {
			return new WP_REST_Response( [
				'ok' => false, 'connected' => false, 'metrics' => null,
				'message' => $res->get_error_message(), 'site_url' => $site,
			], 200 );
		}
		return rest_ensure_response( array_merge( [ 'ok' => true, 'site_url' => $site ], $res ) );
	}

	// -------------------------------------------------------------- Pagamentos
	public function payments_overview(): WP_REST_Response { return $this->respond( $this->api->payments_overview() ); }

	public function payments_pix( WP_REST_Request $r ): WP_REST_Response {
		return $this->respond( $this->api->create_pix( [
			'plan_id' => sanitize_text_field( (string) $r->get_param( 'plan_id' ) ),
			'amount'  => (float) $r->get_param( 'amount' ),
		] ) );
	}

	// ---------------------------------------------------------------- Helpers
	private function sanitize_tags( mixed $raw ): array {
		if ( is_string( $raw ) ) {
			$raw = explode( ',', $raw );
		}
		if ( ! is_array( $raw ) ) {
			return [];
		}
		return array_values( array_filter( array_map( static fn( $t ) => sanitize_text_field( (string) $t ), $raw ) ) );
	}

	private function sanitize_article_payload( WP_REST_Request $r ): array {
		$data = [];
		$map  = [
			'title' => 'sanitize_text_field', 'keyword' => 'sanitize_text_field',
			'meta_title' => 'sanitize_text_field', 'meta_description' => 'sanitize_text_field',
			'category' => 'sanitize_text_field',
		];
		foreach ( $map as $field => $fn ) {
			if ( null !== $r->get_param( $field ) && '' !== (string) $r->get_param( $field ) ) {
				$data[ $field ] = $fn( (string) $r->get_param( $field ) );
			}
		}
		if ( null !== $r->get_param( 'content' ) && '' !== (string) $r->get_param( 'content' ) ) {
			$data['content'] = wp_kses_post( (string) $r->get_param( 'content' ) );
		}
		if ( null !== $r->get_param( 'excerpt' ) ) {
			$data['excerpt'] = sanitize_textarea_field( (string) $r->get_param( 'excerpt' ) );
		}
		if ( null !== $r->get_param( 'slug' ) && '' !== (string) $r->get_param( 'slug' ) ) {
			$data['slug'] = sanitize_title( (string) $r->get_param( 'slug' ) );
		}
		if ( null !== $r->get_param( 'featured_image_url' ) && '' !== (string) $r->get_param( 'featured_image_url' ) ) {
			$data['featured_image_url'] = esc_url_raw( (string) $r->get_param( 'featured_image_url' ) );
		}
		$tags = $this->sanitize_tags( $r->get_param( 'tags' ) );
		if ( $tags ) {
			$data['tags'] = $tags;
		}
		return $data;
	}

	private function apply_override( array $article ): array {
		$overrides = (array) get_option( self::OVERRIDES_OPTION, [] );
		$id        = (string) ( $article['id'] ?? '' );
		if ( '' !== $id && ! empty( $overrides[ $id ] ) && is_array( $overrides[ $id ] ) ) {
			$article = array_merge( $article, $overrides[ $id ] );
			$article['has_local_edits'] = true;
		}
		return $article;
	}

	private function clear_override( string $id ): void {
		$overrides = (array) get_option( self::OVERRIDES_OPTION, [] );
		if ( isset( $overrides[ $id ] ) ) {
			unset( $overrides[ $id ] );
			update_option( self::OVERRIDES_OPTION, $overrides, false );
		}
	}
}
