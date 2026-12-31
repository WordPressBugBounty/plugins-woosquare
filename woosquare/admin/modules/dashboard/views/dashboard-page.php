<?php
/**
 * WC Shop Sync Dashboard view.
 *
 * @package Woosquare_Plus
 * @var array $dashboard_data Dashboard template data.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$is_connected    = ! empty( $dashboard_data['is_connected'] );
$show_pro_banner = ! empty( $dashboard_data['show_pro_banner'] );
?>
<div class="wrap woosquare-dashboard-wrap">
	<h1 class="screen-reader-text"><?php esc_html_e( 'WC Shop Sync Dashboard', 'woosquare' ); ?></h1>
	<div id="woosquare-dashboard-admin-notices" class="woosquare-dashboard-admin-notices" aria-live="polite"></div>
	<div class="woosquare-dashboard">
		<section class="woosquare-dashboard-card woosquare-dashboard-card--overview" aria-label="<?php esc_attr_e( 'Dashboard overview', 'woosquare' ); ?>">
			<header class="woosquare-dashboard__header">
				<div class="woosquare-dashboard__heading-group">
					<p class="woosquare-dashboard__eyebrow"><?php esc_html_e( 'OVERVIEW', 'woosquare' ); ?></p>
					<h2 class="woosquare-dashboard__title"><?php esc_html_e( 'WC Shop Sync Dashboard', 'woosquare' ); ?></h2>
					<p class="woosquare-dashboard__description">
						<?php esc_html_e( 'Manage your Square connection, product synchronization and payments from one place.', 'woosquare' ); ?>
					</p>
				</div>
				<button type="button" class="woosquare-dashboard__wizard-btn" id="woosquare-open-setup-wizard">
					<img src="<?php echo esc_url( $dashboard_data['images_url'] . 'setup-wizard-btn-icon.png' ); ?>" alt="" width="16" height="16" />
					<?php esc_html_e( 'Run Setup Wizard', 'woosquare' ); ?>
				</button>
			</header>
		</section>

		<section class="woosquare-dashboard-stats" aria-label="<?php esc_attr_e( 'Dashboard summary', 'woosquare' ); ?>">
			<?php foreach ( $dashboard_data['stat_cards'] as $stat_card ) : ?>
				<article class="woosquare-dashboard-stat-card">
					<div class="woosquare-dashboard-stat-card__head">
						<span class="woosquare-dashboard-stat-card__icon">
							<img src="<?php echo esc_url( $stat_card['icon'] ); ?>" alt="" width="18" height="18" />
						</span>
						<h2 class="woosquare-dashboard-stat-card__title"><?php echo esc_html( $stat_card['title'] ); ?></h2>
					</div>
					<?php if ( ! empty( $stat_card['gateways'] ) ) : ?>
						<div class="woosquare-dashboard-stat-card__gateways">
							<?php foreach ( $stat_card['gateways'] as $payment_gateway ) : ?>
								<img src="<?php echo esc_url( $payment_gateway['icon'] ); ?>" alt="<?php echo esc_attr( $payment_gateway['label'] ); ?>" title="<?php echo esc_attr( $payment_gateway['label'] ); ?>" />
							<?php endforeach; ?>
						</div>
					<?php else : ?>
						<p class="woosquare-dashboard-stat-card__value"><?php echo esc_html( $stat_card['value'] ); ?></p>
					<?php endif; ?>
					<p class="woosquare-dashboard-stat-card__subtext"><?php echo esc_html( $stat_card['subtext'] ); ?></p>
				</article>
			<?php endforeach; ?>
		</section>

		<div class="woosquare-dashboard__grid">
			<section class="woosquare-dashboard-card woosquare-dashboard-card--health">
				<div class="woosquare-dashboard-card__top">
					<div>
						<h2 class="woosquare-dashboard-card__title"><?php esc_html_e( 'Square Connection health', 'woosquare' ); ?></h2>
						<p class="woosquare-dashboard-card__env-note">
							<?php
							echo esc_html(
								( 'Sandbox' === $dashboard_data['environment'] )
									? __( 'Sandbox environment', 'woosquare' )
									: __( 'Production environment', 'woosquare' )
							);
							?>
						</p>
					</div>
					<?php if ( $is_connected ) : ?>
						<span class="woosquare-dashboard-badge woosquare-dashboard-badge--connected"><?php esc_html_e( 'Connected', 'woosquare' ); ?></span>
					<?php else : ?>
						<span class="woosquare-dashboard-badge woosquare-dashboard-badge--disconnected"><?php esc_html_e( 'Not Connected', 'woosquare' ); ?></span>
					<?php endif; ?>
				</div>

				<?php if ( $is_connected ) : ?>
					<dl class="woosquare-dashboard-health-list">
						<?php foreach ( $dashboard_data['health_rows'] as $health_row ) : ?>
							<div class="woosquare-dashboard-health-list__row">
								<dt><?php echo esc_html( $health_row['label'] ); ?></dt>
								<dd>
									<?php if ( ! empty( $health_row['pill'] ) ) : ?>
										<span class="woosquare-dashboard-pill"><?php echo esc_html( $health_row['value'] ); ?></span>
									<?php else : ?>
										<?php echo esc_html( $health_row['value'] ); ?>
									<?php endif; ?>
								</dd>
							</div>
						<?php endforeach; ?>
					</dl>
				<?php else : ?>
					<div class="woosquare-dashboard-connect-panel">
						<div class="woosquare-dashboard-connect-prompt">
							<div class="woosquare-dashboard-connect-prompt__icon">
								<img src="<?php echo esc_url( $dashboard_data['square_logo'] ); ?>" alt="" width="40" height="40" />
							</div>
							<h3 class="woosquare-dashboard-connect-prompt__title"><?php esc_html_e( 'Ready to connect', 'woosquare' ); ?></h3>
							<p class="woosquare-dashboard-connect-prompt__text">
								<?php esc_html_e( 'You’ll be redirected to Square to authorize this store.', 'woosquare' ); ?>
							</p>
							<a href="<?php echo esc_url( $dashboard_data['wc_settings_url'] ); ?>" class="woosquare-dashboard-connect-btn">
								<?php esc_html_e( 'Connect with Square', 'woosquare' ); ?>
							</a>
						</div>
					</div>
				<?php endif; ?>
			</section>

			<section class="woosquare-dashboard-card woosquare-dashboard-card--support">
				<h2 class="woosquare-dashboard-card__title"><?php esc_html_e( 'Support and resources', 'woosquare' ); ?></h2>
				<p class="woosquare-dashboard-card__subtitle"><?php esc_html_e( 'Guides and help channels', 'woosquare' ); ?></p>
				<ul class="woosquare-dashboard-support-links">
					<?php foreach ( $dashboard_data['support_links'] as $support_link ) : ?>
						<li>
							<a href="<?php echo esc_url( $support_link['url'] ); ?>" target="_blank" rel="noopener noreferrer">
								<span><?php echo esc_html( $support_link['label'] ); ?></span>
								<span class="woosquare-dashboard-support-links__chevron" aria-hidden="true">›</span>
							</a>
						</li>
					<?php endforeach; ?>
				</ul>
			</section>
		</div>

		<?php if ( $show_pro_banner ) : ?>
			<div class="woosquare-dashboard__grid">
				<section class="woosquare-dashboard-pro">
					<div class="woosquare-dashboard-pro__header">
						<div class="woosquare-dashboard-pro__intro">
							<h2 class="woosquare-dashboard-pro__title"><?php esc_html_e( 'Automate more with WC Shop Sync Pro', 'woosquare' ); ?></h2>
							<p class="woosquare-dashboard-pro__text">
								<?php esc_html_e( 'These capabilities are part of Pro. Nothing here is active on your current plan.', 'woosquare' ); ?>
							</p>
						</div>
						<a href="<?php echo esc_url( $dashboard_data['upgrade_url'] ); ?>" class="woosquare-dashboard-pro__cta" target="_blank" rel="noopener noreferrer">
							<img src="<?php echo esc_url( $dashboard_data['images_url'] . 'pro-upgrade-btn-icon.png' ); ?>" alt="" width="14" height="14" />
							<?php esc_html_e( 'Upgrade to Pro', 'woosquare' ); ?>
						</a>
					</div>
					<div class="woosquare-dashboard-pro__features">
						<?php foreach ( $dashboard_data['pro_features'] as $feature ) : ?>
							<article class="woosquare-dashboard-pro-feature">
								<div class="woosquare-dashboard-pro-feature__icon">
									<img src="<?php echo esc_url( $feature['icon'] ); ?>" alt="" width="20" height="20" />
								</div>
								<h3 class="woosquare-dashboard-pro-feature__title"><?php echo esc_html( $feature['title'] ); ?></h3>
								<p class="woosquare-dashboard-pro-feature__text"><?php echo esc_html( $feature['description'] ); ?></p>
							</article>
						<?php endforeach; ?>
					</div>
				</section>
				<section></section>
			</div>
		<?php endif; ?>
	</div>
</div>
