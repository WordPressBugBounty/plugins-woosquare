<?php
/**
 * Setup wizard — Products step.
 *
 * @package Woosquare_Plus
 * @var array $wizard_data
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$sync_running = ! empty( $wizard_data['syncRunning'] );
$img          = WooSquare_Dashboard::images_url();
?>
<div class="woosquare-wizard-step" data-step="products">
	<p class="woosquare-wizard-step__eyebrow"><?php esc_html_e( 'STEP', 'woosquare' ); ?> <span class="woosquare-wizard-step-num"></span> · <?php esc_html_e( 'PRODUCTS', 'woosquare' ); ?></p>
	<h2 class="woosquare-wizard-step__title"><?php esc_html_e( 'Product Sync', 'woosquare' ); ?></h2>
	<p class="woosquare-wizard-step__desc"><?php esc_html_e( 'Choose where you want to sync your products. Select a direction, then choose the categories or products to synchronize.', 'woosquare' ); ?></p>

	<p class="woosquare-wizard-step__label"><?php esc_html_e( 'Choose your sync direction', 'woosquare' ); ?></p>
	<div class="woosquare-wizard-direction">
		<button type="button" class="woosquare-wizard-direction__btn is-active" data-direction="wootosqu"><?php esc_html_e( 'Synchronize Woo to Square', 'woosquare' ); ?></button>
		<button type="button" class="woosquare-wizard-direction__btn" data-direction="squtowoo"><?php esc_html_e( 'Synchronize Square to Woo', 'woosquare' ); ?></button>
	</div>

	<div class="woosquare-wizard-sync-error" id="woosquare-wizard-sync-error" hidden></div>

	<div class="woosquare-wizard-sync-workspace" id="woosquare-wizard-sync-workspace">
		<div class="woosquare-wizard-sync-status" id="woosquare-wizard-sync-status" <?php echo $sync_running ? '' : 'hidden'; ?>>
			<div class="woosquare-wizard-sync-status__head">
				<div class="woosquare-wizard-sync-status__title-wrap">
					<img
						class="woosquare-wizard-sync-status__icon"
						src="<?php echo esc_url( $img . 'retrieving-products.png' ); ?>"
						alt=""
						width="28"
						height="28"
						loading="lazy"
						decoding="async"
						aria-hidden="true"
					/>
					<strong><?php esc_html_e( 'Retrieving Products', 'woosquare' ); ?></strong>
				</div>
				<span class="woosquare-wizard-badge woosquare-wizard-badge--processing"><?php esc_html_e( 'Processing', 'woosquare' ); ?></span>
			</div>
			<p><?php esc_html_e( 'Sync job queued, processing will begin shortly...', 'woosquare' ); ?></p>
			<button type="button" class="woosquare-wizard-sync-status__cancel" id="woosquare-wizard-cancel-sync"><?php esc_html_e( 'Cancel Sync', 'woosquare' ); ?></button>
		</div>

		<div class="woosquare-wizard-sync-panel" id="woosquare-wizard-sync-panel" <?php echo $sync_running ? 'hidden' : ''; ?>>
			<div class="woosquare-wizard-sync-panel__head">
				<div class="woosquare-wizard-sync-panel__head-text">
					<strong id="woosquare-wizard-sync-title"><?php esc_html_e( 'Items to synchronize', 'woosquare' ); ?></strong>
					<p id="woosquare-wizard-sync-subtitle" class="woosquare-wizard-sync-panel__subtitle"><?php esc_html_e( 'Pick a sync direction above to load categories and products.', 'woosquare' ); ?></p>
				</div>
				<span class="woosquare-wizard-sync-count-badge" id="woosquare-wizard-sync-count">0 <?php esc_html_e( 'selected', 'woosquare' ); ?></span>
			</div>

			<div class="woosquare-wizard-sync-picker" id="woosquare-wizard-sync-picker">
				<div class="woosquare-wizard-sync-columns woosquare-wizard-sync-columns--empty" id="woosquare-wizard-sync-empty">
					<div class="woosquare-wizard-sync-column">
						<div class="woosquare-wizard-sync-column__head">
							<span><?php esc_html_e( 'Categories', 'woosquare' ); ?></span>
						</div>
						<div class="woosquare-wizard-sync-column__body">
							<p><?php esc_html_e( 'Uncategorized', 'woosquare' ); ?></p>
							<p class="woosquare-wizard-sync-column__hint"><?php esc_html_e( 'Pick a sync direction above to load categories.', 'woosquare' ); ?></p>
						</div>
					</div>
					<div class="woosquare-wizard-sync-column">
						<div class="woosquare-wizard-sync-column__head">
							<span><?php esc_html_e( 'Products', 'woosquare' ); ?></span>
						</div>
						<div class="woosquare-wizard-sync-column__body">
							<p><?php esc_html_e( 'No products yet', 'woosquare' ); ?></p>
							<p class="woosquare-wizard-sync-column__hint"><?php esc_html_e( 'Pick a sync direction above to load products.', 'woosquare' ); ?></p>
						</div>
					</div>
				</div>
				<div class="woosquare-wizard-sync-results" id="woosquare-wizard-sync-results" hidden></div>
			</div>

			<div class="woosquare-wizard-sync-panel__footer">
				<span id="woosquare-wizard-sync-footer-hint"><?php esc_html_e( 'Select a direction to fetch your latest products.', 'woosquare' ); ?></span>
				<button type="button" class="woosquare-wizard__btn woosquare-wizard__btn--sync-start" id="woosquare-wizard-start-sync" disabled><?php esc_html_e( 'Start Synchronization', 'woosquare' ); ?></button>
			</div>
		</div>
	</div>

	<button type="button" class="woosquare-wizard__btn woosquare-wizard__btn--outline woosquare-wizard__btn--block" data-wizard-exit-settings-url="<?php echo esc_url( admin_url( 'admin.php?page=square-item-sync' ) ); ?>"><?php esc_html_e( 'View All Settings', 'woosquare' ); ?></button>
</div>
