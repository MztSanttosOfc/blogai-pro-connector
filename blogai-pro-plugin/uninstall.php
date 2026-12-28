<?php
/**
 * Executado quando o plugin é desinstalado pelo WordPress.
 *
 * @package BlogAI_Pro
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'blogai_pro_settings' );
delete_option( 'blogai_pro_auth_token' );
delete_option( 'blogai_pro_refresh_token' );
delete_option( 'blogai_pro_token_expires_at' );
delete_option( 'blogai_pro_user' );
delete_option( 'blogai_pro_last_sync' );
delete_option( 'blogai_pro_library_cache' );
delete_option( 'blogai_pro_article_overrides' );

wp_clear_scheduled_hook( 'blogai_pro_sync_library' );
wp_clear_scheduled_hook( 'blogai_pro_refresh_token' );
wp_clear_scheduled_hook( 'blogai_pro_publish_scheduled' );
wp_clear_scheduled_hook( 'blogai_pro_retry_callbacks' );
