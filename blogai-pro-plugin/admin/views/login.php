<?php
/** @var array $user */
if ( ! defined( 'ABSPATH' ) ) { exit; }
?>
<div class="wrap blogai-pro-wrap blogai-pro-login">
	<div class="blogai-pro-card blogai-pro-card--auth">
		<div class="blogai-pro-brand">
			<span class="blogai-pro-brand__logo">BlogAI</span>
			<span class="blogai-pro-brand__pro">Pro</span>
		</div>
		<h1><?php esc_html_e( 'Entrar com sua conta BlogAI Pro', 'blogai-pro' ); ?></h1>
		<p class="blogai-pro-muted">
			<?php esc_html_e( 'Use as credenciais da sua conta em monzart.com.br. Sua senha nunca é armazenada.', 'blogai-pro' ); ?>
		</p>

		<form id="blogai-pro-login-form" class="blogai-pro-form">
			<?php wp_nonce_field( 'blogai_pro_login', 'blogai_pro_nonce' ); ?>
			<label>
				<span><?php esc_html_e( 'E-mail', 'blogai-pro' ); ?></span>
				<input type="email" name="email" required autocomplete="username" />
			</label>
			<label>
				<span><?php esc_html_e( 'Senha', 'blogai-pro' ); ?></span>
				<input type="password" name="password" required autocomplete="current-password" />
			</label>
			<button type="submit" class="button button-primary button-hero">
				<?php esc_html_e( 'Entrar', 'blogai-pro' ); ?>
			</button>
			<p class="blogai-pro-form__message" role="status" aria-live="polite"></p>
		</form>
	</div>
</div>
