<?php
/**
 * Setup wizard — Review step.
 *
 * @package Woosquare_Plus
 * @var array $wizard_data
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$mods = $wizard_data['modules'];
$pay  = $wizard_data['payments'];
$img  = WooSquare_Dashboard::images_url();
$env  = ( 'sandbox' === $wizard_data['environment'] ) ? __( 'Sandbox', 'woosquare' ) : __( 'Production', 'woosquare' );

$review_business_name = ! empty( $wizard_data['businessName'] )
	? $wizard_data['businessName']
	: __( 'your Square account', 'woosquare' );
$review_location_name = ! empty( $wizard_data['locationName'] )
	? $wizard_data['locationName']
	: __( 'your location', 'woosquare' );
?>
<div class="woosquare-wizard-step" data-step="review">
	<p class="woosquare-wizard-step__eyebrow"><?php esc_html_e( 'STEP', 'woosquare' ); ?> <span class="woosquare-wizard-step-num"></span> · <?php esc_html_e( 'REVIEW', 'woosquare' ); ?></p>

	<div class="woosquare-wizard-review-hero">
		<img
			class="woosquare-wizard-review-hero__icon"
			src="<?php echo esc_url( $img . 'connected-store-icon.png' ); ?>"
			alt=""
			width="48"
			height="48"
			loading="lazy"
			decoding="async"
			aria-hidden="true"
		/>
		<h2 class="woosquare-wizard-review-hero__title"><?php esc_html_e( 'Your store is connected!', 'woosquare' ); ?></h2>
		<p class="woosquare-wizard-review-hero__desc">
			<?php
			printf(
				wp_kses(
					/* translators: 1: business name, 2: location name */
					__( 'WC Shop Sync is linked to %1$s at %2$s. Nothing has synced yet — take a next step when you\'re ready.', 'woosquare' ),
					array( 'strong' => array() )
				),
				'<strong>' . esc_html( $review_business_name ) . '</strong>',
				'<strong>' . esc_html( $review_location_name ) . '</strong>'
			);
			?>
		</p>
		<div class="woosquare-wizard-review-badges">
			<span><?php echo esc_html( '✓ ' . strtoupper( $env ) ); ?></span>
			<?php if ( ! empty( $mods['products'] ) ) : ?>
				<span><?php esc_html_e( '✓ Product Sync Ready', 'woosquare' ); ?></span>
			<?php endif; ?>
			<?php if ( ! empty( $mods['payments'] ) && ! empty( $pay['square'] ) ) : ?>
				<span><?php esc_html_e( '✓ Payments Enabled', 'woosquare' ); ?></span>
			<?php endif; ?>
		</div>
	</div>

	<div class="woosquare-wizard-review-table-wrap">
		<table class="woosquare-wizard-review-table">
			<tr>
				<th><?php esc_html_e( 'Environment', 'woosquare' ); ?></th>
				<td><?php echo esc_html( $env ); ?></td>
			</tr>
			<tr>
				<th class="woosquare-wizard-review-table__label-row">
					<span><?php esc_html_e( 'Square Account', 'woosquare' ); ?></span>
					<?php if ( ! empty( $wizard_data['connected'] ) ) : ?>
						<span class="woosquare-wizard-badge woosquare-wizard-badge--success"><?php esc_html_e( 'Connected', 'woosquare' ); ?></span>
					<?php endif; ?>
				</th>
				<td><?php echo esc_html( $wizard_data['businessName'] ); ?></td>
			</tr>
			<tr>
				<th><?php esc_html_e( 'Location', 'woosquare' ); ?></th>
				<td>
					<?php echo esc_html( $wizard_data['locationName'] ); ?>
					<?php if ( ! empty( $wizard_data['squareCurrency'] ) ) : ?>
						<span class="woosquare-wizard-badge woosquare-wizard-badge--muted"><?php echo esc_html( $wizard_data['squareCurrency'] ); ?></span>
					<?php endif; ?>
				</td>
			</tr>
			<tr>
				<th><?php esc_html_e( 'Enabled Modules', 'woosquare' ); ?></th>
				<td>
					<?php if ( empty( $mods['products'] ) && empty( $mods['payments'] ) ) : ?>
						<?php esc_html_e( 'No modules selected', 'woosquare' ); ?>
					<?php else : ?>
						<?php if ( ! empty( $mods['payments'] ) ) : ?>
							<span class="woosquare-wizard-badge woosquare-wizard-badge--muted"><?php esc_html_e( 'Payments', 'woosquare' ); ?></span>
						<?php endif; ?>
						<?php if ( ! empty( $mods['products'] ) ) : ?>
							<span class="woosquare-wizard-badge woosquare-wizard-badge--muted"><?php esc_html_e( 'Product Sync', 'woosquare' ); ?></span>
						<?php endif; ?>
					<?php endif; ?>
				</td>
			</tr>
			<tr>
				<th class="woosquare-wizard-review-table__label-row">
					<span><?php esc_html_e( 'Payment Gateway', 'woosquare' ); ?></span>
					<?php if ( ! empty( $pay['square'] ) ) : ?>
						<span class="woosquare-wizard-badge woosquare-wizard-badge--success"><?php esc_html_e( 'Enabled', 'woosquare' ); ?></span>
					<?php endif; ?>
				</th>
				<td>
					<?php if ( ! empty( $pay['square'] ) ) : ?>
						<span class="woosquare-wizard-review-pay-icons">
							<img src="<?php echo esc_url( $img . 'Debit-Card.png' ); ?>" alt="Square" width="20" height="20" />
							<?php if ( ! empty( $pay['google_pay'] ) ) : ?>
								<img src="<?php echo esc_url( $img . 'google-pay.png' ); ?>" alt="Google Pay" width="20" height="20" />
							<?php endif; ?>
							<?php if ( ! empty( $pay['apple_pay'] ) ) : ?>
								<img src="<?php echo esc_url( $img . 'apply-pay.png' ); ?>" alt="Apple Pay" width="20" height="20" />
							<?php endif; ?>
							<?php if ( ! empty( $pay['ach_payment'] ) ) : ?>
								<img src="<?php echo esc_url( $img . 'ach-pay.png' ); ?>" alt="ACH Payment" width="20" height="20" />
							<?php endif; ?>
							<?php if ( ! empty( $pay['after_pay'] ) ) : ?>
								<img src="<?php echo esc_url( $img . 'after-pay.png' ); ?>" alt="After Pay" width="20" height="20" />
							<?php endif; ?>
							<?php if ( ! empty( $pay['cash_app_pay'] ) ) : ?>
								<img src="<?php echo esc_url( $img . 'cashapp.png' ); ?>" alt="Cash App Pay" width="20" height="20" />
							<?php endif; ?>
							<?php if ( ! empty( $pay['express_checkout'] ) ) : ?>
								<img src="<?php echo esc_url( $img . 'express-checkout.png' ); ?>" alt="Express Checkout" width="20" height="20" />
							<?php endif; ?>
							<?php if ( ! empty( $pay['gift_card'] ) ) : ?>
								<img src="<?php echo esc_url( $img . 'gift-card-pay.png' ); ?>" alt="Square Gift Card" width="20" height="20" />
							<?php endif; ?>
						</span>
					<?php else : ?>
						<?php esc_html_e( 'Disabled', 'woosquare' ); ?>
					<?php endif; ?>
				</td>
			</tr>
		</table>
	</div>
</div>
