<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
?>
<div class="wrap blogai-pro-wrap">
	<div class="blogai-pro-header">
		<h1><?php esc_html_e( 'Agendamentos', 'blogai-pro' ); ?></h1>
		<button id="blogai-pro-scheduled-refresh" class="button"><?php esc_html_e( 'Atualizar', 'blogai-pro' ); ?></button>
	</div>
	<p class="blogai-pro-muted"><?php esc_html_e( 'Publicações futuras deste WordPress e agendamentos registrados no BlogAI Pro. Cancelar um agendamento do WordPress volta o post para rascunho, sem apagar o conteúdo.', 'blogai-pro' ); ?></p>
	<p id="blogai-pro-scheduled-message" class="blogai-pro-form__message" role="status" aria-live="polite"></p>
	<table class="wp-list-table widefat fixed striped">
		<thead>
			<tr>
				<th><?php esc_html_e( 'Título', 'blogai-pro' ); ?></th>
				<th><?php esc_html_e( 'Quando', 'blogai-pro' ); ?></th>
				<th><?php esc_html_e( 'Origem', 'blogai-pro' ); ?></th>
				<th><?php esc_html_e( 'Status', 'blogai-pro' ); ?></th>
				<th><?php esc_html_e( 'Ações', 'blogai-pro' ); ?></th>
			</tr>
		</thead>
		<tbody id="blogai-pro-scheduled-tbody">
			<tr><td colspan="5" class="blogai-pro-muted"><?php esc_html_e( 'Carregando...', 'blogai-pro' ); ?></td></tr>
		</tbody>
	</table>
</div>
