<?php
/**
 * Product sync advanced settings partial (read-only summary + link).
 *
 * @package Woosquare_Plus
 * @var array $wizard_data
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$auto_sync       = (bool) get_option( 'woo_square_auto_sync' );
$duration        = get_option( 'woo_square_auto_sync_duration', '1440' );
$merging         = get_option( 'woo_square_merging_option', '1' );
$preference      = get_option( 'woo_square_sync_preference' );
$duration_labels = array(
	'60'   => __( '1 hour', 'woosquare' ),
	'720'  => __( '12 hours', 'woosquare' ),
	'1440' => __( '24 hours', 'woosquare' ),
);
?>
<div class="woosquare-wizard-partial">
	<button type="button" class="woosquare-wizard-partial__close" data-partial-close aria-label="<?php esc_attr_e( 'Close', 'woosquare' ); ?>">&times;</button>
	<h3 class="woosquare-wizard-partial__title"><?php esc_html_e( 'Product Sync Settings', 'woosquare' ); ?></h3>
	<p class="woosquare-wizard-partial__desc"><?php esc_html_e( 'These settings are shared with the Product Sync module page.', 'woosquare' ); ?></p>

	<dl class="woosquare-wizard-partial__list">
		<?php if ( ! empty( $wizard_data['isPro'] ) ) : ?>
			<div class="woosquare-wizard-partial__row">
				<dt><?php esc_html_e( 'Auto Synchronize', 'woosquare' ); ?></dt>
				<dd><?php echo $auto_sync ? esc_html__( 'On', 'woosquare' ) : esc_html__( 'Off', 'woosquare' ); ?></dd>
			</div>
			<?php if ( $auto_sync ) : ?>
				<div class="woosquare-wizard-partial__row">
					<dt><?php esc_html_e( 'Auto Sync Interval', 'woosquare' ); ?></dt>
					<dd><?php echo esc_html( $duration_labels[ (string) $duration ] ?? $duration ); ?></dd>
				</div>
			<?php endif; ?>
			<div class="woosquare-wizard-partial__row">
				<dt><?php esc_html_e( 'Merging Option', 'woosquare' ); ?></dt>
				<dd>
					<?php
					echo '2' === (string) $merging
						? esc_html__( 'Square Product Override', 'woosquare' )
						: esc_html__( 'WooCommerce Product Override', 'woosquare' );
					?>
				</dd>
			</div>
		<?php endif; ?>
		<div class="woosquare-wizard-partial__row">
			<dt><?php esc_html_e( 'Sync Preference', 'woosquare' ); ?></dt>
			<dd><?php echo $preference ? esc_html__( 'All products', 'woosquare' ) : esc_html__( 'Selected only', 'woosquare' ); ?></dd>
		</div>
	</dl>

	<a href="<?php echo esc_url( admin_url( 'admin.php?page=square-item-sync' ) ); ?>" class="woosquare-wizard__btn woosquare-wizard__btn--primary woosquare-wizard__btn--block" target="_blank" rel="noopener noreferrer">
		<?php esc_html_e( 'Open Full Product Sync Settings', 'woosquare' ); ?>
	</a>
</div>
