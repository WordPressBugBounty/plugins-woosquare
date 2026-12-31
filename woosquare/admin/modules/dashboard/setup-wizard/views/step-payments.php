<?php
/**
 * Setup wizard — Payments step.
 *
 * @package Woosquare_Plus
 * @var array $wizard_data
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$pay    = $wizard_data['payments'];
$is_pro = ! empty( $wizard_data['isPro'] );
$img    = WooSquare_Dashboard::images_url();

$methods = array(
	'google_pay'   => array(
		'label' => 'Google Pay',
		'icon'  => 'google-pay.png',
	),
	'apple_pay'    => array(
		'label' => 'Apple Pay',
		'icon'  => 'apply-pay.png',
	),
	'ach_payment'  => array(
		'label' => 'ACH Payment',
		'icon'  => 'ach-pay.png',
	),
	'after_pay'    => array(
		'label' => 'After Pay',
		'icon'  => 'after-pay.png',
	),
	'cash_app_pay' => array(
		'label' => 'Cash App Pay',
		'icon'  => 'cashapp.png',
	),
);

$pro_methods = array(
	'express_checkout' => array(
		'label' => __( 'Express Checkout', 'woosquare' ),
		'icon'  => 'express-checkout.png',
	),
	'gift_card'        => array(
		'label' => __( 'Square Gift Card', 'woosquare' ),
		'icon'  => 'gift-card-pay.png',
	),
);
?>
<div class="woosquare-wizard-step" data-step="payments">
	<p class="woosquare-wizard-step__eyebrow"><?php esc_html_e( 'STEP', 'woosquare' ); ?> <span class="woosquare-wizard-step-num"></span> · <?php esc_html_e( 'PAYMENTS', 'woosquare' ); ?></p>
	<h2 class="woosquare-wizard-step__title"><?php esc_html_e( 'Set Up Your Payment Gateway', 'woosquare' ); ?></h2>
	<p class="woosquare-wizard-step__desc"><?php esc_html_e( "Accept secure payments through Square at your WooCommerce checkout. Choose the additional payment methods you'd like to offer.", 'woosquare' ); ?></p>

	<div class="woosquare-wizard-module-card woosquare-wizard-module-card--highlight">
		<span class="woosquare-wizard-module-card__icon" aria-hidden="true">
			<img
				src="<?php echo esc_url( $img . 'square-payment-gateway.png' ); ?>"
				alt=""
				width="48"
				height="48"
				loading="lazy"
				decoding="async"
			/>
		</span>
		<div class="woosquare-wizard-module-card__text">
			<strong><?php esc_html_e( 'Square Credit/Debit Card', 'woosquare' ); ?></strong>
		</div>
		<label class="woosquare-wizard-toggle">
			<input type="checkbox" class="woosquare-wizard-payment-toggle" data-payment-key="square" <?php checked( ! empty( $pay['square'] ) ); ?> />
			<span class="woosquare-wizard-toggle__slider"></span>
		</label>
	</div>

	<div class="woosquare-wizard-card woosquare-wizard-card--payments">
		<h3 class="woosquare-wizard-card__subtitle"><?php esc_html_e( 'Additional Payment Methods', 'woosquare' ); ?></h3>
		<p class="woosquare-wizard-card__hint"><?php esc_html_e( 'These methods require the Square payment gateway to be enabled.', 'woosquare' ); ?></p>

		<?php foreach ( $methods as $key => $method ) : ?>
			<div class="woosquare-wizard-payment-row">
				<span class="woosquare-wizard-payment-row__icon" aria-hidden="true">
					<img
						src="<?php echo esc_url( $img . $method['icon'] ); ?>"
						alt=""
						width="24"
						height="24"
						loading="lazy"
						decoding="async"
					/>
				</span>
				<span class="woosquare-wizard-payment-row__label"><?php echo esc_html( $method['label'] ); ?></span>
				<label class="woosquare-wizard-toggle">
					<input type="checkbox" class="woosquare-wizard-payment-toggle" data-payment-key="<?php echo esc_attr( $key ); ?>" <?php checked( ! empty( $pay[ $key ] ) ); ?> <?php disabled( empty( $pay['square'] ) ); ?> />
					<span class="woosquare-wizard-toggle__slider"></span>
				</label>
			</div>
		<?php endforeach; ?>

		<?php foreach ( $pro_methods as $key => $method ) : ?>
			<div class="woosquare-wizard-payment-row<?php echo $is_pro ? '' : ' woosquare-wizard-payment-row--pro'; ?>" <?php echo $is_pro ? '' : 'data-pro-link'; ?>>
				<span class="woosquare-wizard-payment-row__icon" aria-hidden="true">
					<img
						src="<?php echo esc_url( $img . $method['icon'] ); ?>"
						alt=""
						width="24"
						height="24"
						loading="lazy"
						decoding="async"
					/>
				</span>
				<span class="woosquare-wizard-payment-row__label">
					<?php echo esc_html( $method['label'] ); ?>
					<?php if ( ! $is_pro ) : ?>
						<span class="woosquare-wizard-badge woosquare-wizard-badge--pro">PRO</span>
					<?php endif; ?>
				</span>
				<label class="woosquare-wizard-toggle">
					<input type="checkbox" class="woosquare-wizard-payment-toggle" data-payment-key="<?php echo esc_attr( $key ); ?>" <?php checked( ! empty( $pay[ $key ] ) ); ?> <?php disabled( ! $is_pro || empty( $pay['square'] ) ); ?> />
					<span class="woosquare-wizard-toggle__slider"></span>
				</label>
			</div>
		<?php endforeach; ?>
	</div>

	<button type="button" class="woosquare-wizard__btn woosquare-wizard__btn--outline woosquare-wizard__btn--block woosquare-wizard__btn--payments-settings" data-wizard-exit-settings-url="<?php echo esc_url( admin_url( 'admin.php?page=square-payment-gateway' ) ); ?>"><?php esc_html_e( 'View All Settings', 'woosquare' ); ?></button>
</div>
