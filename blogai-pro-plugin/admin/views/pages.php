<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
?>
<div class="wrap blogai-pro-wrap">
	<h1><?php esc_html_e( 'Páginas', 'blogai-pro' ); ?></h1>
	<p class="blogai-pro-muted"><?php esc_html_e( 'Gere uma página com IA e crie como página nativa deste WordPress (rascunho, publicada ou agendada), ou crie manualmente.', 'blogai-pro' ); ?></p>
	<p id="blogai-pro-pages-message" class="blogai-pro-form__message" role="status" aria-live="polite"></p>

	<div class="blogai-pro-grid blogai-pro-grid--2">
		<form id="blogai-pro-page-generate-form" class="blogai-pro-card blogai-pro-form">
			<h2><?php esc_html_e( 'Gerar página com IA', 'blogai-pro' ); ?></h2>
			<label><span><?php esc_html_e( 'Tema da página', 'blogai-pro' ); ?></span><input type="text" name="topic" required maxlength="120" placeholder="<?php esc_attr_e( 'Ex.: Sobre nós, Serviços, Contato', 'blogai-pro' ); ?>" /></label>
			<label><span><?php esc_html_e( 'Tom de voz', 'blogai-pro' ); ?></span>
				<select name="tone">
					<option value="profissional"><?php esc_html_e( 'Profissional', 'blogai-pro' ); ?></option>
					<option value="casual"><?php esc_html_e( 'Casual', 'blogai-pro' ); ?></option>
					<option value="tecnico"><?php esc_html_e( 'Técnico', 'blogai-pro' ); ?></option>
				</select></label>
			<label><span><?php esc_html_e( 'Slug (URL)', 'blogai-pro' ); ?></span><input type="text" name="slug" /></label>
			<label><span><?php esc_html_e( 'Meta descrição (SEO)', 'blogai-pro' ); ?></span><textarea name="meta_description" rows="2" maxlength="260"></textarea></label>
			<label class="blogai-pro-form__inline"><input type="checkbox" name="include_images" value="1" /><span><?php esc_html_e( 'Gerar imagens com IA', 'blogai-pro' ); ?></span></label>
			<button type="submit" class="button button-primary"><?php esc_html_e( 'Gerar página', 'blogai-pro' ); ?></button>
		</form>

		<form id="blogai-pro-page-form" class="blogai-pro-card blogai-pro-form">
			<h2><?php esc_html_e( 'Página neste WordPress', 'blogai-pro' ); ?></h2>
			<input type="hidden" name="app_page_id" />
			<label><span><?php esc_html_e( 'Título', 'blogai-pro' ); ?></span><input type="text" name="title" required /></label>
			<label><span><?php esc_html_e( 'Conteúdo', 'blogai-pro' ); ?></span><textarea name="content" rows="10"></textarea></label>
			<label><span><?php esc_html_e( 'Slug (URL)', 'blogai-pro' ); ?></span><input type="text" name="slug" /></label>
			<label><span><?php esc_html_e( 'Meta descrição (SEO)', 'blogai-pro' ); ?></span><textarea name="meta_description" rows="2"></textarea></label>
			<label><span><?php esc_html_e( 'Imagem destacada (URL)', 'blogai-pro' ); ?></span><input type="url" name="featured_image_url" /></label>
			<label><span><?php esc_html_e( 'Status', 'blogai-pro' ); ?></span>
				<select name="status">
					<option value="draft"><?php esc_html_e( 'Rascunho', 'blogai-pro' ); ?></option>
					<option value="publish"><?php esc_html_e( 'Publicar agora', 'blogai-pro' ); ?></option>
					<option value="future"><?php esc_html_e( 'Agendar', 'blogai-pro' ); ?></option>
				</select></label>
			<label><span><?php esc_html_e( 'Data do agendamento', 'blogai-pro' ); ?></span><input type="datetime-local" name="publish_at" /></label>
			<button type="submit" class="button button-primary"><?php esc_html_e( 'Criar página', 'blogai-pro' ); ?></button>
		</form>
	</div>

	<div class="blogai-pro-card blogai-pro-card--wide">
		<div class="blogai-pro-header">
			<h2><?php esc_html_e( 'Páginas existentes', 'blogai-pro' ); ?></h2>
			<button id="blogai-pro-pages-refresh" class="button"><?php esc_html_e( 'Atualizar', 'blogai-pro' ); ?></button>
		</div>
		<table class="wp-list-table widefat fixed striped">
			<thead><tr>
				<th><?php esc_html_e( 'Título', 'blogai-pro' ); ?></th>
				<th><?php esc_html_e( 'Status', 'blogai-pro' ); ?></th>
				<th><?php esc_html_e( 'Origem', 'blogai-pro' ); ?></th>
				<th><?php esc_html_e( 'Ações', 'blogai-pro' ); ?></th>
			</tr></thead>
			<tbody id="blogai-pro-pages-tbody">
				<tr><td colspan="4" class="blogai-pro-muted"><?php esc_html_e( 'Carregando...', 'blogai-pro' ); ?></td></tr>
			</tbody>
		</table>
	</div>
</div>
