<?php
/**
 * Setup wizard modal shell.
 *
 * @package Woosquare_Plus
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$wizard_footer_img = WooSquare_Dashboard::images_url();
?>
<div id="woosquare-setup-wizard" class="woosquare-wizard" hidden aria-hidden="true">
	<div class="woosquare-wizard__overlay" data-wizard-close></div>
	<div class="woosquare-wizard__dialog" role="dialog" aria-modal="true" aria-labelledby="woosquare-wizard-title">
		<button type="button" class="woosquare-wizard__close" data-wizard-close aria-label="<?php esc_attr_e( 'Close', 'woosquare' ); ?>">&times;</button>
		<div class="woosquare-wizard__progress" id="woosquare-wizard-progress"></div>
		<div class="woosquare-wizard__content" id="woosquare-wizard-content"></div>
		<div id="woosquare-wizard-loader" class="woosquare-wizard-loader" hidden aria-hidden="true">
			<span class="woosquare-wizard-loader__spinner" aria-hidden="true"></span>
		</div>
		<div class="woosquare-wizard__footer">
			<button type="button" class="woosquare-wizard__btn woosquare-wizard__btn--back woosquare-wizard__btn--outline" id="woosquare-wizard-back">
				<img
					class="woosquare-wizard__btn-arrow woosquare-wizard__btn-arrow--back"
					src="<?php echo esc_url( $wizard_footer_img . 'back-left-arrow.png' ); ?>"
					alt=""
					width="16"
					height="16"
					aria-hidden="true"
				/>
				<span class="woosquare-wizard__btn-label"><?php esc_html_e( 'Back', 'woosquare' ); ?></span>
			</button>
			<div class="woosquare-wizard__footer-right">
				<button type="button" class="woosquare-wizard__skip" id="woosquare-wizard-skip" hidden><?php esc_html_e( 'skip', 'woosquare' ); ?></button>
				<button type="button" class="woosquare-wizard__btn woosquare-wizard__btn--primary woosquare-wizard__btn--continue" id="woosquare-wizard-continue">
					<span class="woosquare-wizard__btn-label" id="woosquare-wizard-continue-label"><?php esc_html_e( 'Continue', 'woosquare' ); ?></span>
					<img
						class="woosquare-wizard__btn-arrow woosquare-wizard__btn-arrow--continue"
						src="<?php echo esc_url( $wizard_footer_img . 'continue-right-arrow.png' ); ?>"
						alt=""
						width="16"
						height="16"
						aria-hidden="true"
					/>
				</button>
			</div>
		</div>
	</div>
	<div id="woosquare-wizard-submodal" class="woosquare-wizard-submodal" hidden></div>
</div>
