<?php
/**
 * Exit setup wizard confirmation (View All Settings).
 *
 * @package Woosquare_Plus
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="woosquare-wizard-confirm">
	<img
		class="woosquare-wizard-confirm__icon"
		src="<?php echo esc_url( WooSquare_Dashboard::images_url() . 'message-question.png' ); ?>"
		alt=""
		width="48"
		height="48"
		loading="lazy"
		decoding="async"
		aria-hidden="true"
	/>
	<p class="woosquare-wizard-confirm__text"><?php esc_html_e( 'Are you sure you want to exit the setup wizard?', 'woosquare' ); ?></p>
	<div class="woosquare-wizard-confirm__actions">
		<button type="button" class="woosquare-wizard__btn woosquare-wizard__btn--outline" id="woosquare-wizard-exit-wizard-yes"><?php esc_html_e( 'Yes', 'woosquare' ); ?></button>
		<button type="button" class="woosquare-wizard__btn woosquare-wizard__btn--primary" id="woosquare-wizard-exit-wizard-no"><?php esc_html_e( 'No', 'woosquare' ); ?></button>
	</div>
</div>