<?php
/**
 * Menu do admin e renderização das páginas.
 * Nenhuma tela quebra por erro da API: erro vira aviso na tela.
 *
 * @package BlogAI_Pro
 */

namespace BlogAI_Pro\Modules\Admin;

use BlogAI_Pro\Includes\Helpers;
use BlogAI_Pro\Includes\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Admin_Menu {

	public function register_hooks(): void {
		add_action( 'admin_menu', [ $this, 'register_menu' ] );
	}

	public function register_menu(): void {
		$cap = 'manage_options';
		add_menu_page( __( 'BlogAI Pro', 'blogai-pro' ), __( 'BlogAI Pro', 'blogai-pro' ), $cap, 'blogai-pro', [ $this, 'render_dashboard' ], 'dashicons-edit-page', 26 );
		add_submenu_page( 'blogai-pro', __( 'Dashboard', 'blogai-pro' ), __( 'Dashboard', 'blogai-pro' ), $cap, 'blogai-pro', [ $this, 'render_dashboard' ] );
		add_submenu_page( 'blogai-pro', __( 'Gerador', 'blogai-pro' ), __( 'Gerador', 'blogai-pro' ), $cap, 'blogai-pro-generator', [ $this, 'render_generator' ] );
		add_submenu_page( 'blogai-pro', __( 'Biblioteca', 'blogai-pro' ), __( 'Biblioteca', 'blogai-pro' ), $cap, 'blogai-pro-library', [ $this, 'render_library' ] );
		add_submenu_page( 'blogai-pro', __( 'Páginas', 'blogai-pro' ), __( 'Páginas', 'blogai-pro' ), $cap, 'blogai-pro-pages', [ $this, 'render_pages' ] );
		add_submenu_page( 'blogai-pro', __( 'Agendamentos', 'blogai-pro' ), __( 'Agendamentos', 'blogai-pro' ), $cap, 'blogai-pro-scheduler', [ $this, 'render_scheduler' ] );
		add_submenu_page( 'blogai-pro', __( 'Desempenho', 'blogai-pro' ), __( 'Desempenho', 'blogai-pro' ), $cap, 'blogai-pro-performance', [ $this, 'render_performance' ] );
		add_submenu_page( 'blogai-pro', __( 'Configurações', 'blogai-pro' ), __( 'Configurações', 'blogai-pro' ), $cap, 'blogai-pro-settings', [ $this, 'render_settings' ] );
		add_submenu_page( 'blogai-pro', __( 'Conta', 'blogai-pro' ), __( 'Conta', 'blogai-pro' ), $cap, 'blogai-pro-account', [ $this, 'render_account' ] );
	}

	private function guard(): void {
		if ( ! Helpers::current_user_can_manage() ) {
			wp_die( esc_html__( 'Você não tem permissão para acessar esta página.', 'blogai-pro' ) );
		}
	}

	/** Sem token, qualquer tela mostra a conexão (menos Configurações). */
	private function needs_login(): bool {
		if ( Plugin::instance()->auth->is_authenticated() ) {
			return false;
		}
		Helpers::view( 'login' );
		return true;
	}

	public function render_dashboard(): void {
		$this->guard();
		if ( $this->needs_login() ) {
			return;
		}
		$account = Plugin::instance()->api->get_dashboard();
		if ( is_wp_error( $account ) ) {
			// Antes isto era fatal (WP_Error usado como array na view).
			Helpers::view( 'dashboard', [
				'account' => [ 'plan' => '—', 'credits' => 0, 'credits_used' => 0, 'articles_generated' => 0, 'articles_published' => 0, 'traffic' => null ],
				'error'   => $account->get_error_message(),
			] );
			return;
		}
		Helpers::view( 'dashboard', [ 'account' => $account, 'error' => null ] );
	}

	public function render_generator(): void {
		$this->guard();
		if ( ! $this->needs_login() ) {
			Helpers::view( 'generator', [ 'settings' => (array) get_option( 'blogai_pro_settings', [] ) ] );
		}
	}

	public function render_library(): void {
		$this->guard();
		if ( ! $this->needs_login() ) {
			Helpers::view( 'library' );
		}
	}

	public function render_pages(): void {
		$this->guard();
		if ( ! $this->needs_login() ) {
			Helpers::view( 'pages' );
		}
	}

	public function render_scheduler(): void {
		$this->guard();
		if ( ! $this->needs_login() ) {
			Helpers::view( 'scheduler' );
		}
	}

	public function render_performance(): void {
		$this->guard();
		if ( ! $this->needs_login() ) {
			Helpers::view( 'performance' );
		}
	}

	public function render_settings(): void {
		$this->guard();
		Helpers::view( 'settings' );
	}

	public function render_account(): void {
		$this->guard();
		if ( ! $this->needs_login() ) {
			Helpers::view( 'account', [ 'user' => Plugin::instance()->auth->current_user() ] );
		}
	}
}
