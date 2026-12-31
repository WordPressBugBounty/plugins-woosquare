<?php
/**
 * Payment gateway advanced settings partial (read-only summary + link).
 *
 * @package Woosquare_Plus
 * @var array $wizard_data
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$suffix = get_transient( 'is_sandbox' );
$main   = get_option( 'woocommerce_square_plus' . $suffix . '_settings', array() );
if ( ! is_array( $main ) ) {
	$main = array();
}
?>
<div class="woosquare-wizard-partial">
	<button type="button" class="woosquare-wizard-partial__close" data-partial-close aria-label="<?php esc_attr_e( 'Close', 'woosquare' ); ?>">&times;</button>
	<h3 class="woosquare-wizard-partial__title"><?php esc_html_e( 'Payment Gateway Settings', 'woosquare' ); ?></h3>
	<p class="woosquare-wizard-partial__desc"><?php esc_html_e( 'These settings are shared with the Payment Gateway module page.', 'woosquare' ); ?></p>

	<dl class="woosquare-wizard-partial__list">
		<div class="woosquare-wizard-partial__row">
			<dt><?php esc_html_e( 'Gateway Title', 'woosquare' ); ?></dt>
			<dd><?php echo esc_html( $main['title'] ?? __( 'Credit card (Square)', 'woosquare' ) ); ?></dd>
		</div>
		<div class="woosquare-wizard-partial__row">
			<dt><?php esc_html_e( 'Delay Capture', 'woosquare' ); ?></dt>
			<dd>
				<?php
				echo ! empty( $main['capture'] ) && 'yes' === $main['capture']
					? esc_html__( 'Enabled', 'woosquare' )
					: esc_html__( 'Disabled', 'woosquare' );
				?>
			</dd>
		</div>
		<div class="woosquare-wizard-partial__row">
			<dt><?php esc_html_e( 'Create Customer', 'woosquare' ); ?></dt>
			<dd>
				<?php
				echo ! empty( $main['create_customer'] ) && 'yes' === $main['create_customer']
					? esc_html__( 'Enabled', 'woosquare' )
					: esc_html__( 'Disabled', 'woosquare' );
				?>
			</dd>
		</div>
		<div class="woosquare-wizard-partial__row">
			<dt><?php esc_html_e( 'Logging', 'woosquare' ); ?></dt>
			<dd>
				<?php
				echo ! empty( $main['logging'] ) && 'yes' === $main['logging']
					? esc_html__( 'Enabled', 'woosquare' )
					: esc_html__( 'Disabled', 'woosquare' );
				?>
			</dd>
		</div>
	</dl>

	<a href="<?php echo esc_url( admin_url( 'admin.php?page=square-payment-gateway' ) ); ?>" class="woosquare-wizard__btn woosquare-wizard__btn--primary woosquare-wizard__btn--block" target="_blank" rel="noopener noreferrer">
		<?php esc_html_e( 'Open Full Payment Settings', 'woosquare' ); ?>
	</a>
</div>
