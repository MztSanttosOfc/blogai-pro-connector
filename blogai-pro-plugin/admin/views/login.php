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
		<h1><?php esc_html_e( 'Conectar sua conta BlogAI Pro', 'blogai-pro' ); ?></h1>
		<p class="blogai-pro-muted">
			<?php esc_html_e( 'Cole o API Token gerado em app.monzart.com.br → Conta → API Keys. Login por e-mail e senha ainda não está disponível na API oficial.', 'blogai-pro' ); ?>
		</p>

		<form id="blogai-pro-login-form" class="blogai-pro-form">
			<?php wp_nonce_field( 'blogai_pro_login', 'blogai_pro_nonce' ); ?>
			<input type="hidden" name="email" value="token" />
			<label>
				<span><?php esc_html_e( 'API Token (Bearer)', 'blogai-pro' ); ?></span>
				<input type="password" name="password" required autocomplete="off" placeholder="eyJhbGciOi..." />
			</label>
			<button type="submit" class="button button-primary button-hero">
				<?php esc_html_e( 'Conectar', 'blogai-pro' ); ?>
			</button>
			<p class="blogai-pro-form__message" role="status" aria-live="polite"></p>
		</form>
	</div>
</div>
