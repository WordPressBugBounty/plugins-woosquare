<?php
/**
 * Setup wizard — Modules step.
 *
 * @package Woosquare_Plus
 * @var array $wizard_data
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$is_pro = ! empty( $wizard_data['isPro'] );
$mods   = $wizard_data['modules'];
$img    = WooSquare_Dashboard::images_url();

$free_modules = array(
	'items_sync'        => array(
		'title' => __( 'Product Synchronization', 'woosquare' ),
		'desc'  => __( 'Sync products, prices, categories, images, and inventory between WooCommerce and Square.', 'woosquare' ),
		'icon'  => 'product-sync-icon.png',
	),
	'woosquare_payment' => array(
		'title' => __( 'Payment Gateway', 'woosquare' ),
		'desc'  => __( 'Accept Square payments on your WooCommerce checkout with support for cards and digital wallets.', 'woosquare' ),
		'icon'  => 'payment-gateway-icon.png',
	),
);

$pro_modules = array(
	'sales_sync'          => array(
		'title' => __( 'Order sync', 'woosquare' ),
		'desc'  => __( 'Automatically sync Square orders with your WooCommerce store.', 'woosquare' ),
		'icon'  => 'order-sync-icon.png',
	),
	'customer_sync'       => array(
		'title' => __( 'Customer sync', 'woosquare' ),
		'desc'  => __( 'Keep customer profiles synchronized between WooCommerce and Square.', 'woosquare' ),
		'icon'  => 'customer-sync-icon.png',
	),
	'woosquare_loyalty'   => array(
		'title' => __( 'Square Loyalty', 'woosquare' ),
		'desc'  => __( 'Let customers earn and redeem Square Loyalty points at checkout.', 'woosquare' ),
		'icon'  => 'square-loyalty-icon.png',
	),
	'woosquare_modifiers' => array(
		'title' => __( 'Square Modifiers', 'woosquare' ),
		'desc'  => __( 'Sync Square product modifiers with your WooCommerce products.', 'woosquare' ),
		'icon'  => 'square-modifier-icon.png',
	),
);

$module_map = array(
	'items_sync'        => 'products',
	'woosquare_payment' => 'payments',
);
?>
<div class="woosquare-wizard-step" data-step="modules">
	<p class="woosquare-wizard-step__eyebrow"><?php esc_html_e( 'STEP', 'woosquare' ); ?> <span class="woosquare-wizard-step-num"></span> · <?php esc_html_e( 'MODULES', 'woosquare' ); ?></p>
	<h2 class="woosquare-wizard-step__title"><?php esc_html_e( 'Choose the modules to configure', 'woosquare' ); ?></h2>
	<p class="woosquare-wizard-step__desc"><?php esc_html_e( "Turn on the modules you'd like to set up now. Enabled modules will get their own configuration step next — you can always change these later from the plugin settings.", 'woosquare' ); ?></p>

	<div class="woosquare-wizard-modules">
		<?php foreach ( $free_modules as $module_key => $module ) : ?>
			<?php $on = ! empty( $mods[ $module_map[ $module_key ] ] ); ?>
			<div class="woosquare-wizard-module-card<?php echo $on ? ' woosquare-wizard-module-card--highlight' : ''; ?>">
				<span class="woosquare-wizard-module-card__icon" aria-hidden="true">
					<img
						src="<?php echo esc_url( $img . $module['icon'] ); ?>"
						alt=""
						width="24"
						height="24"
						loading="lazy"
						decoding="async"
					/>
				</span>
				<div class="woosquare-wizard-module-card__text">
					<strong><?php echo esc_html( $module['title'] ); ?></strong>
					<p><?php echo esc_html( $module['desc'] ); ?></p>
				</div>
				<label class="woosquare-wizard-toggle">
					<input type="checkbox" class="woosquare-wizard-module-toggle" data-module-id="<?php echo esc_attr( $module_key ); ?>" <?php checked( $on ); ?> />
					<span class="woosquare-wizard-toggle__slider"></span>
				</label>
			</div>
		<?php endforeach; ?>

		<?php if ( ! $is_pro ) : ?>
			<?php foreach ( $pro_modules as $module ) : ?>
				<div class="woosquare-wizard-module-card woosquare-wizard-module-card--pro" data-pro-link>
					<span class="woosquare-wizard-module-card__icon" aria-hidden="true">
						<img
							src="<?php echo esc_url( $img . $module['icon'] ); ?>"
							alt=""
							width="24"
							height="24"
							loading="lazy"
							decoding="async"
						/>
					</span>
					<div class="woosquare-wizard-module-card__text">
						<strong>
							<?php echo esc_html( $module['title'] ); ?>
							<span class="woosquare-wizard-badge woosquare-wizard-badge--pro">PRO</span>
						</strong>
						<p><?php echo esc_html( $module['desc'] ); ?></p>
					</div>
					<label class="woosquare-wizard-toggle">
						<input type="checkbox" disabled />
						<span class="woosquare-wizard-toggle__slider"></span>
					</label>
				</div>
			<?php endforeach; ?>
		<?php else : ?>
			<button type="button" class="woosquare-wizard__btn woosquare-wizard__btn--outline woosquare-wizard__btn--block woosquare-wizard__btn--modules-access" id="woosquare-wizard-access-modules" data-wizard-exit-settings-url="<?php echo esc_url( admin_url( 'admin.php?page=woosquare-plus-module' ) ); ?>"><?php esc_html_e( 'Access all modules', 'woosquare' ); ?></button>
		<?php endif; ?>
	</div>
</div>
