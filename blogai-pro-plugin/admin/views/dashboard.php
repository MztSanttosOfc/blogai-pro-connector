<?php
/** @var array $account @var string|null $error */
if ( ! defined( 'ABSPATH' ) ) { exit; }
$account = is_array( $account ?? null ) ? $account : [];
$traffic = $account['traffic'] ?? null;
?>
<div class="wrap blogai-pro-wrap">
	<div class="blogai-pro-header">
		<h1><?php esc_html_e( 'Dashboard', 'blogai-pro' ); ?></h1>
		<span class="blogai-pro-status blogai-pro-status--ok"><?php esc_html_e( 'Conectado', 'blogai-pro' ); ?></span>
	</div>

	<?php if ( ! empty( $error ) ) : ?>
		<div class="notice notice-error"><p>
			<?php esc_html_e( 'Não foi possível carregar os dados da sua conta agora:', 'blogai-pro' ); ?>
			<?php echo esc_html( (string) $error ); ?>
		</p></div>
	<?php endif; ?>

	<div class="blogai-pro-grid blogai-pro-grid--4">
		<div class="blogai-pro-card">
			<span class="blogai-pro-card__label"><?php esc_html_e( 'Plano atual', 'blogai-pro' ); ?></span>
			<strong class="blogai-pro-card__value"><?php echo esc_html( (string) ( $account['plan'] ?? '—' ) ); ?></strong>
			<?php if ( ! empty( $account['renews_at'] ) ) : ?>
				<p class="blogai-pro-muted"><?php printf( esc_html__( 'Renova em %s', 'blogai-pro' ), esc_html( wp_date( get_option( 'date_format' ), strtotime( (string) $account['renews_at'] ) ) ) ); ?></p>
			<?php endif; ?>
		</div>
		<div class="blogai-pro-card">
			<span class="blogai-pro-card__label"><?php esc_html_e( 'Créditos disponíveis', 'blogai-pro' ); ?></span>
			<strong class="blogai-pro-card__value"><?php echo esc_html( number_format_i18n( (int) ( $account['credits'] ?? 0 ) ) ); ?></strong>
		</div>
		<div class="blogai-pro-card">
			<span class="blogai-pro-card__label"><?php esc_html_e( 'Artigos gerados', 'blogai-pro' ); ?></span>
			<strong class="blogai-pro-card__value"><?php echo esc_html( number_format_i18n( (int) ( $account['articles_generated'] ?? 0 ) ) ); ?></strong>
		</div>
		<div class="blogai-pro-card">
			<span class="blogai-pro-card__label"><?php esc_html_e( 'Artigos publicados', 'blogai-pro' ); ?></span>
			<strong class="blogai-pro-card__value"><?php echo esc_html( number_format_i18n( (int) ( $account['articles_published'] ?? 0 ) ) ); ?></strong>
		</div>
	</div>

	<div class="blogai-pro-card blogai-pro-card--wide">
		<h2><?php esc_html_e( 'Consumo de créditos', 'blogai-pro' ); ?></h2>
		<?php
		$used  = (int) ( $account['credits_used'] ?? 0 );
		$total = $used + (int) ( $account['credits'] ?? 0 );
		$pct   = $total > 0 ? min( 100, round( $used * 100 / $total ) ) : 0;
		?>
		<div class="blogai-pro-progress">
			<div class="blogai-pro-progress__bar" style="width: <?php echo esc_attr( (string) $pct ); ?>%"></div>
		</div>
		<p class="blogai-pro-muted">
			<?php printf( esc_html__( '%1$s de %2$s créditos utilizados', 'blogai-pro' ), esc_html( (string) $used ), esc_html( (string) $total ) ); ?>
		</p>
	</div>

	<div class="blogai-pro-card blogai-pro-card--wide">
		<h2><?php esc_html_e( 'Tráfego do site', 'blogai-pro' ); ?></h2>
		<?php if ( is_array( $traffic ) && $traffic ) : ?>
			<div class="blogai-pro-grid blogai-pro-grid--4">
				<?php foreach ( [ 'clicks' => __( 'Cliques', 'blogai-pro' ), 'impressions' => __( 'Impressões', 'blogai-pro' ), 'ctr' => 'CTR', 'position' => __( 'Posição média', 'blogai-pro' ) ] as $key => $label ) : ?>
					<?php if ( isset( $traffic[ $key ] ) ) : ?>
						<div>
							<span class="blogai-pro-card__label"><?php echo esc_html( $label ); ?></span>
							<strong class="blogai-pro-card__value"><?php echo esc_html( (string) $traffic[ $key ] ); ?></strong>
						</div>
					<?php endif; ?>
				<?php endforeach; ?>
			</div>
			<p class="blogai-pro-muted"><?php esc_html_e( 'Fonte: Google Search Console conectado no BlogAI Pro. Veja detalhes em Desempenho.', 'blogai-pro' ); ?></p>
		<?php else : ?>
			<p class="blogai-pro-muted">
				<?php esc_html_e( 'Sem dados de tráfego ainda. Conecte o Google Search Console no BlogAI Pro (Desempenho SEO) para ver cliques e impressões deste site aqui — nenhum número é estimado.', 'blogai-pro' ); ?>
			</p>
			<p><a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=blogai-pro-performance' ) ); ?>"><?php esc_html_e( 'Abrir Desempenho', 'blogai-pro' ); ?></a></p>
		<?php endif; ?>
	</div>
</div>
