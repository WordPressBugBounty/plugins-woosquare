<?php
/**
 * Setup wizard placeholder until full wizard ships.
 *
 * @package Woosquare_Plus
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap woosquare-dashboard-wrap">
	<h1 class="screen-reader-text"><?php esc_html_e( 'Setup Wizard', 'woosquare' ); ?></h1>
	<div id="woosquare-dashboard-admin-notices" class="woosquare-dashboard-admin-notices" aria-live="polite"></div>
	<div class="woosquare-dashboard woosquare-dashboard--wizard-placeholder">
		<section class="woosquare-dashboard-card woosquare-dashboard-card--overview" aria-label="<?php esc_attr_e( 'Setup wizard overview', 'woosquare' ); ?>">
			<header class="woosquare-dashboard__header">
				<div class="woosquare-dashboard__heading-group">
					<p class="woosquare-dashboard__eyebrow"><?php esc_html_e( 'SETUP', 'woosquare' ); ?></p>
					<h2 class="woosquare-dashboard__title"><?php esc_html_e( 'Setup Wizard', 'woosquare' ); ?></h2>
				</div>
				<a href="<?php echo esc_url( $dashboard_url ); ?>" class="woosquare-dashboard__wizard-btn woosquare-dashboard__wizard-btn--secondary">
					<?php esc_html_e( 'Back to Dashboard', 'woosquare' ); ?>
				</a>
			</header>
		</section>

		<section class="woosquare-dashboard-card">
			<?php if ( ! $is_connected ) : ?>
				<h2 class="woosquare-dashboard-card__title"><?php esc_html_e( 'Step 1 — Connect Square', 'woosquare' ); ?></h2>
				<p class="woosquare-dashboard-card__subtitle">
					<?php esc_html_e( 'Square is not connected yet. Start by authorizing your store with Square.', 'woosquare' ); ?>
				</p>
				<a href="<?php echo esc_url( $wc_settings_url ); ?>" class="woosquare-dashboard-connect-btn">
					<?php esc_html_e( 'Connect with Square', 'woosquare' ); ?>
				</a>
			<?php else : ?>
				<h2 class="woosquare-dashboard-card__title"><?php esc_html_e( 'Square connection complete', 'woosquare' ); ?></h2>
				<p class="woosquare-dashboard-card__subtitle">
					<?php esc_html_e( 'The full setup wizard experience is coming soon. Your Square account is already connected.', 'woosquare' ); ?>
				</p>
				<a href="<?php echo esc_url( $wc_settings_url ); ?>" class="woosquare-dashboard-connect-btn woosquare-dashboard-connect-btn--outline">
					<?php esc_html_e( 'Open WC Settings', 'woosquare' ); ?>
				</a>
			<?php endif; ?>
		</section>
	</div>
</div>
