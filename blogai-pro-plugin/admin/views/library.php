<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
?>
<div class="wrap blogai-pro-wrap">
	<div class="blogai-pro-header">
		<h1><?php esc_html_e( 'Biblioteca', 'blogai-pro' ); ?></h1>
		<button id="blogai-pro-sync" class="button"><?php esc_html_e( 'Sincronizar agora', 'blogai-pro' ); ?></button>
	</div>
	<p id="blogai-pro-library-message" class="blogai-pro-form__message" role="status" aria-live="polite"></p>

	<table class="wp-list-table widefat fixed striped">
		<thead>
			<tr>
				<th><?php esc_html_e( 'Título', 'blogai-pro' ); ?></th>
				<th><?php esc_html_e( 'Status no app', 'blogai-pro' ); ?></th>
				<th><?php esc_html_e( 'Neste WordPress', 'blogai-pro' ); ?></th>
				<th><?php esc_html_e( 'Atualizado', 'blogai-pro' ); ?></th>
				<th><?php esc_html_e( 'Ações', 'blogai-pro' ); ?></th>
			</tr>
		</thead>
		<tbody id="blogai-pro-library-tbody">
			<tr><td colspan="5" class="blogai-pro-muted"><?php esc_html_e( 'Carregando...', 'blogai-pro' ); ?></td></tr>
		</tbody>
	</table>

	<div id="blogai-pro-editor" class="blogai-pro-card blogai-pro-card--wide" hidden>
		<h2><?php esc_html_e( 'Editar artigo', 'blogai-pro' ); ?></h2>
		<form id="blogai-pro-editor-form" class="blogai-pro-form">
			<input type="hidden" name="id" />
			<label><span><?php esc_html_e( 'Título', 'blogai-pro' ); ?></span><input type="text" name="title" required /></label>
			<label><span><?php esc_html_e( 'Conteúdo', 'blogai-pro' ); ?></span><textarea name="content" rows="14"></textarea></label>
			<label><span><?php esc_html_e( 'Categoria', 'blogai-pro' ); ?></span><input type="text" name="category" /></label>
			<label><span><?php esc_html_e( 'Tags (separadas por vírgula)', 'blogai-pro' ); ?></span><input type="text" name="tags" /></label>
			<label><span><?php esc_html_e( 'Slug (URL)', 'blogai-pro' ); ?></span><input type="text" name="slug" /></label>
			<label><span><?php esc_html_e( 'Meta título (SEO)', 'blogai-pro' ); ?></span><input type="text" name="meta_title" /></label>
			<label><span><?php esc_html_e( 'Meta descrição (SEO)', 'blogai-pro' ); ?></span><textarea name="meta_description" rows="2"></textarea></label>
			<label><span><?php esc_html_e( 'Imagem destacada (URL)', 'blogai-pro' ); ?></span><input type="url" name="featured_image_url" /></label>
			<div class="blogai-pro-actions">
				<button type="submit" class="button button-primary"><?php esc_html_e( 'Salvar edição', 'blogai-pro' ); ?></button>
				<button type="button" class="button" id="blogai-pro-editor-cancel"><?php esc_html_e( 'Fechar', 'blogai-pro' ); ?></button>
			</div>
			<p class="blogai-pro-form__message" role="status" aria-live="polite"></p>
		</form>
	</div>
</div>
