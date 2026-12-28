<?php
/**
 * Módulo Publisher — cria/atualiza posts e páginas nativos do WordPress.
 *
 * Idempotência anti-duplicar: cada artigo do app vira no máximo UM post
 * neste site (meta _blogai_pro_article_id). Publicar de novo atualiza o
 * mesmo post (status/conteúdo), nunca cria cópia — salvo force_new.
 * Trava transitória por artigo evita corrida de clique duplo.
 *
 * @package BlogAI_Pro
 */

namespace BlogAI_Pro\Modules\Publisher;

use BlogAI_Pro\Includes\Helpers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Publisher {

	public const META_ARTICLE_ID = '_blogai_pro_article_id';
	public const META_PAGE_ID    = '_blogai_pro_page_id';
	public const META_SOURCE     = '_blogai_pro_source';

	public function register_hooks(): void {
		add_action( 'blogai_pro_publish_scheduled', [ $this, 'process_scheduled' ], 10, 1 );
	}

	/** Post WP já criado para este artigo/página do app, se existir. */
	public function find_existing( string $app_id, string $post_type = 'post' ): int {
		if ( '' === $app_id ) {
			return 0;
		}
		$meta_key = 'page' === $post_type ? self::META_PAGE_ID : self::META_ARTICLE_ID;
		$ids      = get_posts( [
			'post_type'      => $post_type,
			'post_status'    => [ 'publish', 'draft', 'future', 'pending', 'private' ],
			'posts_per_page' => 1,
			'fields'         => 'ids',
			'meta_key'       => $meta_key, // phpcs:ignore WordPress.DB.SlowDBQuery
			'meta_value'     => $app_id,   // phpcs:ignore WordPress.DB.SlowDBQuery
		] );
		return $ids ? (int) $ids[0] : 0;
	}

	/**
	 * Publica/salva/agenda.
	 *
	 * @param array $article Artigo/página normalizado da API.
	 * @param array $opts    status|post_type|category_id|category|tags|
	 *                       featured_image_url|publish_at|force_new
	 * @return array{post_id:int,reused:bool,status:string}|\WP_Error
	 */
	public function publish( array $article, array $opts = [] ): array|\WP_Error {
		$settings  = (array) get_option( 'blogai_pro_settings', [] );
		$post_type = in_array( $opts['post_type'] ?? 'post', [ 'post', 'page' ], true ) ? ( $opts['post_type'] ?? 'post' ) : 'post';
		$status    = in_array( $opts['status'] ?? '', [ 'draft', 'publish', 'future' ], true )
			? $opts['status']
			: ( in_array( $settings['default_status'] ?? 'draft', [ 'draft', 'publish' ], true ) ? $settings['default_status'] : 'draft' );
		$app_id    = (string) ( $article['id'] ?? '' );

		// Trava curta anti clique-duplo simultâneo.
		$lock_key = 'blogai_pro_pub_' . md5( $post_type . '|' . $app_id . '|' . ( $article['title'] ?? '' ) );
		if ( '' !== $app_id && get_transient( $lock_key ) ) {
			$existing = $this->find_existing( $app_id, $post_type );
			if ( $existing ) {
				return [ 'post_id' => $existing, 'reused' => true, 'status' => (string) get_post_status( $existing ) ];
			}
		}
		set_transient( $lock_key, 1, 30 );

		try {
			$existing_id = empty( $opts['force_new'] ) ? $this->find_existing( $app_id, $post_type ) : 0;

			$postarr = [
				'post_title'   => sanitize_text_field( $article['title'] ?? '' ),
				'post_content' => wp_kses_post( $this->markdown_to_html( (string) ( $article['content'] ?? '' ) ) ),
				'post_excerpt' => sanitize_textarea_field( $article['excerpt'] ?? $article['meta_description'] ?? '' ),
				'post_status'  => $status,
				'post_type'    => $post_type,
			];
			if ( ! empty( $article['slug'] ) ) {
				$postarr['post_name'] = sanitize_title( $article['slug'] );
			}
			// Agendamento é estrito: data presente exige status future e
			// formato reconhecido; qualquer ambiguidade é 422, nunca
			// publica imediatamente por engano de formato/status.
			if ( ! empty( $opts['publish_at'] ) && 'future' !== $status ) {
				return new \WP_Error( 'blogai_pro_bad_schedule', __( 'Data de agendamento informada sem status de agendamento; nada foi publicado.', 'blogai-pro' ), [ 'status' => 422 ] );
			}
			if ( 'future' === $status ) {
				$when = ! empty( $opts['publish_at'] ) ? self::parse_schedule( (string) $opts['publish_at'] ) : false;
				if ( ! $when || $when <= time() ) {
					return new \WP_Error( 'blogai_pro_bad_schedule', __( 'Informe uma data futura válida para agendar (ISO 8601 ou Y-m-d H:i:s em UTC).', 'blogai-pro' ), [ 'status' => 422 ] );
				}
				$postarr['post_date']     = get_date_from_gmt( gmdate( 'Y-m-d H:i:s', $when ) );
				$postarr['post_date_gmt'] = gmdate( 'Y-m-d H:i:s', $when );
			}

			// Categoria: escolha da tela > categoria do artigo > padrão das configurações.
			if ( 'post' === $post_type ) {
				$category_id = (int) ( $opts['category_id'] ?? 0 );
				if ( ! $category_id && ! empty( $opts['category'] ) ) {
					$category_id = $this->category_id_by_name( (string) $opts['category'] );
				}
				if ( ! $category_id && ! empty( $article['category'] ) ) {
					$category_id = $this->category_id_by_name( (string) $article['category'] );
				}
				if ( ! $category_id ) {
					$category_id = (int) ( $settings['default_category'] ?? 0 );
				}
				if ( $category_id ) {
					$postarr['post_category'] = [ $category_id ];
				}
			}

			if ( $existing_id ) {
				$postarr['ID'] = $existing_id;
				$post_id       = wp_update_post( $postarr, true );
			} else {
				$post_id = wp_insert_post( $postarr, true );
			}
			if ( is_wp_error( $post_id ) ) {
				return $post_id;
			}
			$post_id = (int) $post_id;

			if ( '' !== $app_id ) {
				update_post_meta( $post_id, 'page' === $post_type ? self::META_PAGE_ID : self::META_ARTICLE_ID, $app_id );
			}
			update_post_meta( $post_id, self::META_SOURCE, 'blogai-pro' );
			if ( ! empty( $article['keyword'] ) ) {
				update_post_meta( $post_id, '_blogai_pro_keyword', sanitize_text_field( $article['keyword'] ) );
			}

			$tags = $opts['tags'] ?? $article['tags'] ?? [];
			if ( 'post' === $post_type && is_array( $tags ) && $tags ) {
				wp_set_post_tags( $post_id, array_map( 'sanitize_text_field', $tags ) );
			}

			// Imagem destacada: URL da tela/artigo, respeitando a configuração.
			$image_url = (string) ( $opts['featured_image_url'] ?? $article['featured_image_url'] ?? '' );
			$auto      = ! isset( $settings['auto_featured'] ) || ! empty( $settings['auto_featured'] );
			if ( '' !== $image_url && ( $auto || ! empty( $opts['featured_image_url'] ) ) && ! has_post_thumbnail( $post_id ) ) {
				$this->attach_featured_image( $post_id, $image_url, (string) ( $article['title'] ?? '' ) );
			}

			$article['seo'] = [
				'title'       => $article['meta_title'] ?? $article['title'] ?? '',
				'description' => $article['meta_description'] ?? $article['excerpt'] ?? '',
				'slug'        => $article['slug'] ?? '',
				'og_image'    => $image_url,
			];
			do_action( 'blogai_pro_after_publish', $post_id, $article, $opts );

			return [ 'post_id' => $post_id, 'reused' => (bool) $existing_id, 'status' => (string) get_post_status( $post_id ) ];
		} finally {
			delete_transient( $lock_key );
		}
	}

	/**
	 * Parse estrito de data de agendamento -> timestamp UTC, ou false.
	 * Aceitos: ISO 8601 com fuso (2026-12-29T15:00:00Z / -03:00),
	 * "Y-m-d H:i:s" (interpretado em UTC, com sufixo UTC opcional) e
	 * "Y-m-d\\TH:i[:s]" sem fuso (horário do site, campo datetime-local).
	 * Qualquer outro formato retorna false para a rota rejeitar (422).
	 */
	public static function parse_schedule( string $raw ): int|false {
		$raw = trim( $raw );
		if ( '' === $raw ) {
			return false;
		}
		$utc = new \DateTimeZone( 'UTC' );
		// Y-m-d H:i:s [UTC]
		if ( preg_match( '/^(\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2})(?:\s*UTC)?$/i', $raw, $m ) ) {
			$dt = \DateTimeImmutable::createFromFormat( '!Y-m-d H:i:s', $m[1], $utc );
			return ( $dt && $dt->format( 'Y-m-d H:i:s' ) === $m[1] ) ? $dt->getTimestamp() : false;
		}
		// ISO 8601 com fuso explícito.
		if ( preg_match( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(:\d{2})?(\.\d+)?(Z|[+-]\d{2}:?\d{2})$/i', $raw ) ) {
			try {
				return ( new \DateTimeImmutable( $raw ) )->getTimestamp();
			} catch ( \Exception ) {
				return false;
			}
		}
		// datetime-local sem fuso: horário configurado do site.
		if ( preg_match( '/^(\d{4}-\d{2}-\d{2}T\d{2}:\d{2})(:\d{2})?$/', $raw, $m ) ) {
			$fmt = isset( $m[2] ) && '' !== $m[2] ? '!Y-m-d\\TH:i:s' : '!Y-m-d\\TH:i';
			$dt  = \DateTimeImmutable::createFromFormat( $fmt, $raw, wp_timezone() );
			return $dt ? $dt->getTimestamp() : false;
		}
		return false;
	}

	private function category_id_by_name( string $name ): int {
		$name = sanitize_text_field( $name );
		if ( '' === $name ) {
			return 0;
		}
		$term = get_term_by( 'name', $name, 'category' );
		if ( $term ) {
			return (int) $term->term_id;
		}
		$created = wp_insert_term( $name, 'category' );
		return is_wp_error( $created ) ? 0 : (int) $created['term_id'];
	}

	private function markdown_to_html( string $md ): string {
		if ( preg_match( '/<(p|h2|h3|ul|ol|blockquote)[\s>]/i', $md ) ) {
			return $md;
		}
		$lines = preg_split( '/\R/', $md );
		$html  = '';
		$in_list = false;
		foreach ( (array) $lines as $line ) {
			$line = trim( $line );
			if ( preg_match( '/^[-*]\s+(.*)$/', $line, $m ) ) {
				if ( ! $in_list ) {
					$html   .= '<ul>';
					$in_list = true;
				}
				$html .= '<li>' . $this->inline( $m[1] ) . '</li>';
				continue;
			}
			if ( $in_list ) {
				$html   .= '</ul>';
				$in_list = false;
			}
			if ( '' === $line || '---' === $line ) {
				continue;
			}
			if ( preg_match( '/^###\s+(.*)$/', $line, $m ) ) {
				$html .= '<h3>' . $this->inline( $m[1] ) . '</h3>';
			} elseif ( preg_match( '/^##\s+(.*)$/', $line, $m ) ) {
				$html .= '<h2>' . $this->inline( $m[1] ) . '</h2>';
			} elseif ( preg_match( '/^#\s+(.*)$/', $line, $m ) ) {
				$html .= '<h2>' . $this->inline( $m[1] ) . '</h2>';
			} else {
				$html .= '<p>' . $this->inline( $line ) . '</p>';
			}
		}
		if ( $in_list ) {
			$html .= '</ul>';
		}
		return $html;
	}

	private function inline( string $text ): string {
		$text = esc_html( $text );
		$text = preg_replace( '/\*\*(.+?)\*\*/', '<strong>$1</strong>', $text );
		$text = preg_replace( '/(?<!\*)\*([^*]+)\*(?!\*)/', '<em>$1</em>', $text );
		return (string) preg_replace_callback(
			'/\[([^\]]+)\]\((https?:[^)\s]+)\)/',
			static fn( $m ) => '<a href="' . esc_url( html_entity_decode( $m[2], ENT_QUOTES ) ) . '">' . $m[1] . '</a>',
			(string) $text
		);
	}

	private function attach_featured_image( int $post_id, string $url, string $alt = '' ): void {
		$url = esc_url_raw( $url );
		if ( '' === $url || ! preg_match( '#^https?://#i', $url ) ) {
			return;
		}
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$attachment_id = media_sideload_image( $url, $post_id, $alt ?: null, 'id' );
		if ( ! is_wp_error( $attachment_id ) ) {
			set_post_thumbnail( $post_id, (int) $attachment_id );
			if ( '' !== $alt ) {
				update_post_meta( (int) $attachment_id, '_wp_attachment_image_alt', sanitize_text_field( $alt ) );
			}
		} else {
			Helpers::log( 'Featured image failed', [ 'post_id' => $post_id, 'error' => $attachment_id->get_error_message() ] );
		}
	}

	public function process_scheduled( int $post_id ): void {
		unset( $post_id ); // Publicação agendada nativa é tratada pelo WP.
	}
}
