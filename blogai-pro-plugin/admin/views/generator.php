<?php
/** @var array $settings */
if ( ! defined( 'ABSPATH' ) ) { exit; }
$settings = is_array( $settings ?? null ) ? $settings : [];
$categories = get_categories( [ 'hide_empty' => false ] );
?>
<div class="wrap blogai-pro-wrap">
	<h1><?php esc_html_e( 'Gerador de Artigos', 'blogai-pro' ); ?></h1>

	<div class="blogai-pro-grid blogai-pro-grid--2">
		<form id="blogai-pro-generator-form" class="blogai-pro-card blogai-pro-form">
			<label>
				<span><?php esc_html_e( 'Tópico ou título', 'blogai-pro' ); ?></span>
				<input type="text" name="topic" required maxlength="120" />
			</label>
			<label>
				<span><?php esc_html_e( 'Palavra-chave (SEO)', 'blogai-pro' ); ?></span>
				<input type="text" name="keyword" maxlength="120" placeholder="<?php esc_attr_e( 'Igual ao tópico se ficar vazio', 'blogai-pro' ); ?>" />
			</label>
			<label>
				<span><?php esc_html_e( 'Tom de voz', 'blogai-pro' ); ?></span>
				<select name="tone">
					<option value="profissional"><?php esc_html_e( 'Profissional', 'blogai-pro' ); ?></option>
					<option value="casual"><?php esc_html_e( 'Casual', 'blogai-pro' ); ?></option>
					<option value="tecnico"><?php esc_html_e( 'Técnico', 'blogai-pro' ); ?></option>
				</select>
			</label>
			<label>
				<span><?php esc_html_e( 'Idioma', 'blogai-pro' ); ?></span>
				<select name="language">
					<option value="pt-BR">Português (BR)</option>
					<option value="en-US">English (US)</option>
					<option value="es-ES">Español</option>
				</select>
			</label>
			<label>
				<span><?php esc_html_e( 'Tamanho', 'blogai-pro' ); ?></span>
				<select name="length">
					<option value="short"><?php esc_html_e( 'Curto', 'blogai-pro' ); ?></option>
					<option value="medium" selected><?php esc_html_e( 'Médio', 'blogai-pro' ); ?></option>
					<option value="long"><?php esc_html_e( 'Longo', 'blogai-pro' ); ?></option>
				</select>
			</label>
			<label>
				<span><?php esc_html_e( 'Categoria', 'blogai-pro' ); ?></span>
				<select name="category">
					<option value=""><?php esc_html_e( '— Padrão das configurações —', 'blogai-pro' ); ?></option>
					<?php foreach ( $categories as $cat ) : ?>
						<option value="<?php echo esc_attr( $cat->name ); ?>" <?php selected( (int) ( $settings['default_category'] ?? 0 ), $cat->term_id ); ?>><?php echo esc_html( $cat->name ); ?></option>
					<?php endforeach; ?>
				</select>
			</label>
			<label>
				<span><?php esc_html_e( 'Tags (separadas por vírgula)', 'blogai-pro' ); ?></span>
				<input type="text" name="tags" placeholder="wordpress, seo, blog" />
			</label>
			<label>
				<span><?php esc_html_e( 'Slug (URL)', 'blogai-pro' ); ?></span>
				<input type="text" name="slug" placeholder="meu-artigo" />
			</label>
			<label>
				<span><?php esc_html_e( 'Meta descrição (SEO)', 'blogai-pro' ); ?></span>
				<textarea name="meta_description" rows="2" maxlength="260"></textarea>
			</label>
			<label>
				<span><?php esc_html_e( 'Imagem destacada (URL)', 'blogai-pro' ); ?></span>
				<input type="url" name="featured_image_url" placeholder="https://…" />
			</label>
			<label class="blogai-pro-form__inline">
				<input type="checkbox" name="include_images" value="1" />
				<span><?php esc_html_e( 'Gerar imagens com IA (consome créditos do plano)', 'blogai-pro' ); ?></span>
			</label>
			<button type="submit" class="button button-primary button-hero">
				<?php esc_html_e( 'Gerar artigo', 'blogai-pro' ); ?>
			</button>
			<p class="blogai-pro-form__message" role="status" aria-live="polite"></p>
		</form>

		<div class="blogai-pro-card">
			<h2><?php esc_html_e( 'Prévia', 'blogai-pro' ); ?></h2>
			<div id="blogai-pro-preview" class="blogai-pro-preview">
				<p class="blogai-pro-muted"><?php esc_html_e( 'A prévia do artigo aparecerá aqui após a geração.', 'blogai-pro' ); ?></p>
			</div>

			<div id="blogai-pro-preview-actions" class="blogai-pro-actions" hidden>
				<button type="button" class="button" data-action="draft"><?php esc_html_e( 'Salvar como rascunho', 'blogai-pro' ); ?></button>
				<button type="button" class="button button-primary" data-action="publish"><?php esc_html_e( 'Publicar agora', 'blogai-pro' ); ?></button>
				<label class="blogai-pro-schedule-inline">
					<input type="datetime-local" id="blogai-pro-schedule-at" />
					<button type="button" class="button" data-action="schedule"><?php esc_html_e( 'Agendar', 'blogai-pro' ); ?></button>
				</label>
			</div>
			<p id="blogai-pro-preview-message" class="blogai-pro-form__message" role="status" aria-live="polite"></p>
		</div>
	</div>
</div>
