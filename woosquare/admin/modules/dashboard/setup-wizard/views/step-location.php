<?php
/**
 * Setup wizard — Location step.
 *
 * @package Woosquare_Plus
 * @var array $wizard_data
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$locations = $wizard_data['locations'];
$selected  = $wizard_data['locationId'];
$img       = WooSquare_Dashboard::images_url();
?>
<div class="woosquare-wizard-step" data-step="location">
	<div class="woosquare-wizard-step__head-row">
		<div>
			<p class="woosquare-wizard-step__eyebrow"><?php esc_html_e( 'STEP', 'woosquare' ); ?> <span class="woosquare-wizard-step-num"></span> · <?php esc_html_e( 'LOCATION', 'woosquare' ); ?></p>
			<h2 class="woosquare-wizard-step__title"><?php esc_html_e( 'Select the Square location to use', 'woosquare' ); ?></h2>
			<p class="woosquare-wizard-step__desc"><?php esc_html_e( 'Select the Square location you want to use for syncing. You can change it later.', 'woosquare' ); ?></p>
		</div>
		<button type="button" class="woosquare-wizard__btn woosquare-wizard__btn--outline woosquare-wizard__btn--refresh" id="woosquare-wizard-refresh-locations">
			<span class="woosquare-wizard__btn-icon woosquare-wizard__btn-icon--refresh" aria-hidden="true"></span>
			<?php esc_html_e( 'Refresh', 'woosquare' ); ?>
		</button>
	</div>

	<div class="woosquare-wizard-location-picker">
		<?php if ( count( $locations ) === 1 ) : ?>
			<?php $loc = $locations[0]; ?>
			<button type="button" class="woosquare-wizard-location-card is-selected" data-location-id="<?php echo esc_attr( $loc['id'] ); ?>">
				<span class="woosquare-wizard-location-card__icon">
					<img
						src="<?php echo esc_url( $img . 'location-dropdown-icon.png' ); ?>"
						alt=""
						width="24"
						height="24"
						loading="lazy"
						decoding="async"
					/>
				</span>
				<span class="woosquare-wizard-location-card__info">
					<strong><?php echo esc_html( $loc['name'] ); ?></strong>
				</span>
				<?php if ( ! empty( $loc['currency'] ) ) : ?>
					<span class="woosquare-wizard-location-card__currency"><?php echo esc_html( $loc['currency'] ); ?></span>
				<?php endif; ?>
			</button>
		<?php else : ?>
			<div class="woosquare-wizard-location-select-wrap">
				<span class="woosquare-wizard-location-select-wrap__icon" aria-hidden="true">
					<img
						src="<?php echo esc_url( $img . 'location-dropdown-icon.png' ); ?>"
						alt=""
						width="24"
						height="24"
						loading="lazy"
						decoding="async"
					/>
				</span>
				<select id="woosquare-wizard-location-select" class="woosquare-wizard-location-select<?php echo $selected ? ' has-value' : ''; ?>">
					<option value=""><?php esc_html_e( 'Select the location', 'woosquare' ); ?></option>
					<?php foreach ( $locations as $loc ) : ?>
						<option value="<?php echo esc_attr( $loc['id'] ); ?>" <?php selected( $selected, $loc['id'] ); ?>><?php echo esc_html( $loc['name'] ); ?></option>
					<?php endforeach; ?>
				</select>
				<img
					class="woosquare-wizard-location-select-wrap__chevron"
					src="<?php echo esc_url( $img . 'location-dropdown-arrow.png' ); ?>"
					alt=""
					width="12"
					height="12"
					aria-hidden="true"
				/>
			</div>
		<?php endif; ?>
	</div>

	<?php if ( ! empty( $wizard_data['currencyMismatch'] ) ) : ?>
		<div class="woosquare-wizard-notice woosquare-wizard-notice--currency">
			<div class="woosquare-wizard-notice__head">
				<img
					class="woosquare-wizard-notice__icon"
					src="<?php echo esc_url( $img . 'warning-icon-currency.png' ); ?>"
					alt=""
					width="20"
					height="20"
					loading="lazy"
					decoding="async"
				/>
				<strong><?php esc_html_e( 'Currency mismatch!', 'woosquare' ); ?></strong>
			</div>
			<p class="woosquare-wizard-notice__body">
				<?php
				printf(
					wp_kses(
						/* translators: 1: Square currency, 2: WooCommerce currency */
						__( 'Your Square account uses %1$s, but your WooCommerce store uses %2$s. Please use the same currency.', 'woosquare' ),
						array( 'strong' => array() )
					),
					'<strong>' . esc_html( $wizard_data['squareCurrency'] ) . '</strong>',
					'<strong>' . esc_html( $wizard_data['wooCurrency'] ) . '</strong>'
				);
				?>
			</p>
		</div>
	<?php endif; ?>

	<div class="woosquare-wizard-notice woosquare-wizard-notice--multiloc">
		<div class="woosquare-wizard-notice__head">
			<img
				class="woosquare-wizard-notice__icon"
				src="<?php echo esc_url( $img . 'location-pin-icon.png' ); ?>"
				alt=""
				width="20"
				height="20"
				loading="lazy"
				decoding="async"
			/>
			<strong><?php esc_html_e( 'Multiple locations', 'woosquare' ); ?></strong>
		</div>
		<p class="woosquare-wizard-notice__body"><?php esc_html_e( 'Managing multiple Square locations? Want to sync inventory, orders, and customers across every location?', 'woosquare' ); ?></p>
		<a class="woosquare-wizard-notice__link" href="<?php echo esc_url( WooSquare_Dashboard::get_upgrade_url() ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Request to Multi-Store Integration Today', 'woosquare' ); ?></a>
	</div>
</div>
