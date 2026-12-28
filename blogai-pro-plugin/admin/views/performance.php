<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
?>
<div class="wrap blogai-pro-wrap">
	<div class="blogai-pro-header">
		<h1><?php esc_html_e( 'Desempenho', 'blogai-pro' ); ?></h1>
		<button id="blogai-pro-performance-refresh" class="button"><?php esc_html_e( 'Atualizar', 'blogai-pro' ); ?></button>
	</div>
	<p class="blogai-pro-muted">
		<?php printf( esc_html__( 'Site analisado: %s', 'blogai-pro' ), esc_html( home_url() ) ); ?>
	</p>
	<div id="blogai-pro-performance-body">
		<div class="blogai-pro-card"><p class="blogai-pro-muted"><?php esc_html_e( 'Carregando dados do Google Search Console...', 'blogai-pro' ); ?></p></div>
	</div>
</div>
