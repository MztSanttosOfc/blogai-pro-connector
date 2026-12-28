<?php
/**
 * Rotas REST internas do plugin (namespace blogai-pro/v1).
 * Cada rota é um thin-adapter que chama a API oficial via Client
 * e devolve o JSON já normalizado para o JS do admin.
 *
 * @package BlogAI_Pro
 */

namespace BlogAI_Pro\Modules\API;

use BlogAI_Pro\Modules\Authentication\Auth_Manager;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class REST_Controller {

	private const NAMESPACE = 'blogai-pro/v1';

	public function __construct( private Auth_Manager $auth, private Client $api ) {}

	public function register_hooks(): void {
		add_action( 'rest_api_init', [ $this, 'register_routes' ] );
	}

	public function permissions(): bool {
		return current_user_can( 'manage_options' );
	}

	public function register_routes(): void {
		$ns = self::NAMESPACE;
		$perm = [ $this, 'permissions' ];

		// Auth.
		register_rest_route( $ns, '/login',   [ 'methods' => 'POST', 'permission_callback' => $perm, 'callback' => [ $this, 'login' ] ] );
		register_rest_route( $ns, '/logout',  [ 'methods' => 'POST', 'permission_callback' => $perm, 'callback' => [ $this, 'logout' ] ] );
		register_rest_route( $ns, '/me',      [ 'methods' => 'GET',  'permission_callback' => $perm, 'callback' => [ $this, 'me' ] ] );

		// Dashboard / perfil / créditos.
		register_rest_route( $ns, '/account', [ 'methods' => 'GET',  'permission_callback' => $perm, 'callback' => [ $this, 'account' ] ] );
		register_rest_route( $ns, '/profile', [ 'methods' => 'GET',  'permission_callback' => $perm, 'callback' => [ $this, 'profile' ] ] );
		register_rest_route( $ns, '/credits', [ 'methods' => 'GET',  'permission_callback' => $perm, 'callback' => [ $this, 'credits' ] ] );

		// Artigos / biblioteca / gerador.
		register_rest_route( $ns, '/library',        [ 'methods' => 'GET',    'permission_callback' => $perm, 'callback' => [ $this, 'library' ] ] );
		register_rest_route( $ns, '/generate',       [ 'methods' => 'POST',   'permission_callback' => $perm, 'callback' => [ $this, 'generate' ] ] );
		register_rest_route( $ns, '/articles/(?P<id>[^/]+)',         [ 'methods' => 'GET',    'permission_callback' => $perm, 'callback' => [ $this, 'get_article' ] ] );
		register_rest_route( $ns, '/articles/(?P<id>[^/]+)',         [ 'methods' => 'DELETE', 'permission_callback' => $perm, 'callback' => [ $this, 'delete_article' ] ] );
		register_rest_route( $ns, '/articles/(?P<id>[^/]+)/publish', [ 'methods' => 'POST',   'permission_callback' => $perm, 'callback' => [ $this, 'publish_article' ] ] );

		// Agendamento.
		register_rest_route( $ns, '/scheduled',       [ 'methods' => 'GET',    'permission_callback' => $perm, 'callback' => [ $this, 'scheduled_list' ] ] );
		register_rest_route( $ns, '/scheduled',       [ 'methods' => 'POST',   'permission_callback' => $perm, 'callback' => [ $this, 'scheduled_create' ] ] );
		register_rest_route( $ns, '/scheduled/(?P<id>[^/]+)',         [ 'methods' => 'DELETE', 'permission_callback' => $perm, 'callback' => [ $this, 'scheduled_cancel' ] ] );

		// SEO.
		register_rest_route( $ns, '/seo/performance', [ 'methods' => 'GET', 'permission_callback' => $perm, 'callback' => [ $this, 'seo_performance' ] ] );

		// Pagamentos / planos.
		register_rest_route( $ns, '/payments/overview', [ 'methods' => 'GET',  'permission_callback' => $perm, 'callback' => [ $this, 'payments_overview' ] ] );
		register_rest_route( $ns, '/payments/pix',      [ 'methods' => 'POST', 'permission_callback' => $perm, 'callback' => [ $this, 'payments_pix' ] ] );
	}

	// -----------------------------------------------------------------
	// Helpers
	// -----------------------------------------------------------------
	private function respond( mixed $res ): WP_REST_Response {
		if ( is_wp_error( $res ) ) {
			$status = (int) ( $res->get_error_data()['status'] ?? 400 );
			return new WP_REST_Response( [ 'ok' => false, 'message' => $res->get_error_message() ], $status );
		}
		return rest_ensure_response( $res );
	}

	// -----------------------------------------------------------------
	// Auth
	// -----------------------------------------------------------------
	public function login( WP_REST_Request $r ): WP_REST_Response {
		$res = $this->auth->login( (string) $r->get_param( 'email' ), (string) $r->get_param( 'password' ) );
		return rest_ensure_response( $res );
	}

	public function logout(): WP_REST_Response {
		$this->auth->logout();
		return rest_ensure_response( [ 'ok' => true ] );
	}

	public function me(): WP_REST_Response {
		return $this->respond( $this->api->auth_me() );
	}

	// -----------------------------------------------------------------
	// Dashboard
	// -----------------------------------------------------------------
	public function account(): WP_REST_Response { return $this->respond( $this->api->get_account() ); }
	public function profile(): WP_REST_Response { return $this->respond( $this->api->get_profile() ); }
	public function credits(): WP_REST_Response { return $this->respond( $this->api->get_credits() ); }

	// -----------------------------------------------------------------
	// Artigos
	// -----------------------------------------------------------------
	public function library( WP_REST_Request $r ): WP_REST_Response {
		$args = array_filter( [
			'page'   => (int) $r->get_param( 'page' ) ?: null,
			'status' => sanitize_text_field( (string) $r->get_param( 'status' ) ) ?: null,
			'search' => sanitize_text_field( (string) $r->get_param( 'search' ) ) ?: null,
		] );
		return $this->respond( $this->api->list_library( $args ) );
	}

	public function generate( WP_REST_Request $r ): WP_REST_Response {
		$params = [
			'topic'    => sanitize_text_field( (string) $r->get_param( 'topic' ) ),
			'tone'     => sanitize_text_field( (string) $r->get_param( 'tone' ) ),
			'language' => sanitize_text_field( (string) $r->get_param( 'language' ) ?: 'pt-BR' ),
			'length'   => sanitize_text_field( (string) $r->get_param( 'length' ) ?: 'medium' ),
		];
		return $this->respond( $this->api->generate_article( $params ) );
	}

	public function get_article( WP_REST_Request $r ): WP_REST_Response {
		return $this->respond( $this->api->get_article( (string) $r['id'] ) );
	}

	public function delete_article( WP_REST_Request $r ): WP_REST_Response {
		return $this->respond( $this->api->delete_article( (string) $r['id'] ) );
	}

	public function publish_article( WP_REST_Request $r ): WP_REST_Response {
		$article = $this->api->get_article( (string) $r['id'] );
		if ( is_wp_error( $article ) ) return $this->respond( $article );
		$status = sanitize_text_field( (string) $r->get_param( 'status' ) ?: 'draft' );
		$opts = [ 'status' => $status, 'tags' => (array) ( $article['tags'] ?? [] ) ];
		if ( 'future' === $status ) $opts['publish_at'] = sanitize_text_field( (string) ( $r->get_param( 'publish_at' ) ?: $r->get_param( 'scheduled_at' ) ) );
		$article['excerpt'] = $article['meta_description'] ?? '';
		$article['seo'] = [ 'title' => $article['title'] ?? '', 'description' => $article['meta_description'] ?? '', 'slug' => sanitize_title( $article['keyword'] ?? $article['title'] ?? '' ) ];
		$post_id = ( new \BlogAI_Pro\Modules\Publisher\Publisher() )->publish( $article, $opts );
		if ( is_wp_error( $post_id ) ) return $this->respond( $post_id );
		return rest_ensure_response( [ 'ok' => true, 'post_id' => $post_id, 'status' => get_post_status( $post_id ), 'edit_url' => get_edit_post_link( $post_id, 'raw' ) ] );
	}

	// -----------------------------------------------------------------
	// Agendamento
	// -----------------------------------------------------------------
	public function scheduled_list(): WP_REST_Response { return $this->respond( $this->api->list_scheduled() ); }

	public function scheduled_create( WP_REST_Request $r ): WP_REST_Response {
		$params = [
			'article_id' => sanitize_text_field( (string) $r->get_param( 'article_id' ) ),
			'scheduled_at' => sanitize_text_field( (string) ( $r->get_param( 'scheduled_at' ) ?: $r->get_param( 'publish_at' ) ) ),
		];
		return $this->respond( $this->api->schedule_post( $params ) );
	}

	public function scheduled_cancel( WP_REST_Request $r ): WP_REST_Response {
		return $this->respond( $this->api->cancel_scheduled( (string) $r['id'] ) );
	}

	// -----------------------------------------------------------------
	// SEO & Pagamentos
	// -----------------------------------------------------------------
	public function seo_performance(): WP_REST_Response { return $this->respond( $this->api->seo_performance() ); }
	public function payments_overview(): WP_REST_Response { return $this->respond( $this->api->payments_overview() ); }

	public function payments_pix( WP_REST_Request $r ): WP_REST_Response {
		$params = [
			'plan_id' => sanitize_text_field( (string) $r->get_param( 'plan_id' ) ),
			'amount'  => (float) $r->get_param( 'amount' ),
		];
		return $this->respond( $this->api->create_pix( $params ) );
	}
}
