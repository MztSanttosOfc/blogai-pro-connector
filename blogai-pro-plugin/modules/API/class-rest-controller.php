<?php
/**
 * Rotas REST internas expostas ao front-end do plugin (admin).
 *
 * @package BlogAI_Pro
 */

namespace BlogAI_Pro\Modules\API;

use BlogAI_Pro\Modules\Authentication\Auth_Manager;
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
		register_rest_route( self::NAMESPACE, '/login', [
			'methods'             => 'POST',
			'permission_callback' => [ $this, 'permissions' ],
			'callback'            => [ $this, 'login' ],
			'args'                => [
				'email'    => [ 'required' => true, 'sanitize_callback' => 'sanitize_email' ],
				'password' => [ 'required' => true ],
			],
		] );

		register_rest_route( self::NAMESPACE, '/logout', [
			'methods'             => 'POST',
			'permission_callback' => [ $this, 'permissions' ],
			'callback'            => [ $this, 'logout' ],
		] );

		register_rest_route( self::NAMESPACE, '/account', [
			'methods'             => 'GET',
			'permission_callback' => [ $this, 'permissions' ],
			'callback'            => [ $this, 'account' ],
		] );

		register_rest_route( self::NAMESPACE, '/generate', [
			'methods'             => 'POST',
			'permission_callback' => [ $this, 'permissions' ],
			'callback'            => [ $this, 'generate' ],
		] );

		register_rest_route( self::NAMESPACE, '/library', [
			'methods'             => 'GET',
			'permission_callback' => [ $this, 'permissions' ],
			'callback'            => [ $this, 'library' ],
		] );
	}

	public function login( WP_REST_Request $r ): WP_REST_Response {
		$res = $this->auth->login( (string) $r['email'], (string) $r['password'] );
		return rest_ensure_response( $res );
	}

	public function logout(): WP_REST_Response {
		$this->auth->logout();
		return rest_ensure_response( [ 'ok' => true ] );
	}

	public function account(): WP_REST_Response {
		return rest_ensure_response( $this->api->get_account() );
	}

	public function generate( WP_REST_Request $r ): WP_REST_Response {
		$params = [
			'topic'    => sanitize_text_field( (string) $r->get_param( 'topic' ) ),
			'tone'     => sanitize_text_field( (string) $r->get_param( 'tone' ) ),
			'language' => sanitize_text_field( (string) $r->get_param( 'language' ) ?: 'pt-BR' ),
			'length'   => sanitize_text_field( (string) $r->get_param( 'length' ) ?: 'medium' ),
		];
		return rest_ensure_response( $this->api->generate_article( $params ) );
	}

	public function library(): WP_REST_Response {
		return rest_ensure_response( $this->api->list_library() );
	}
}
