<?php
/**
 * Exit wizard confirmation partial.
 *
 * @package Woosquare_Plus
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="woosquare-wizard-confirm woosquare-wizard-confirm--exit">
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
	<p class="woosquare-wizard-confirm__text"><?php esc_html_e( 'You have unsaved changes. What would you like to do?', 'woosquare' ); ?></p>
	<div class="woosquare-wizard-confirm__actions woosquare-wizard-confirm__actions--stack">
		<button type="button" class="woosquare-wizard__btn woosquare-wizard__btn--primary" id="woosquare-wizard-exit-stay"><?php esc_html_e( 'Stay', 'woosquare' ); ?></button>
		<button type="button" class="woosquare-wizard__btn woosquare-wizard__btn--outline" id="woosquare-wizard-exit-save"><?php esc_html_e( 'Save & exit', 'woosquare' ); ?></button>
		<button type="button" class="woosquare-wizard__btn woosquare-wizard__btn--outline" id="woosquare-wizard-exit-discard"><?php esc_html_e( 'Discard', 'woosquare' ); ?></button>
	</div>
</div>
