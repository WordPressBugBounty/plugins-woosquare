<?php
/**
 * Setup wizard — Connect step.
 *
 * @package Woosquare_Plus
 * @var array $wizard_data
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$is_sandbox = ( 'sandbox' === $wizard_data['environment'] );
?>
<div class="woosquare-wizard-step" data-step="connect">
	<p class="woosquare-wizard-step__eyebrow"><?php esc_html_e( 'STEP', 'woosquare' ); ?> <span class="woosquare-wizard-step-num"></span> · <?php esc_html_e( 'CONNECT', 'woosquare' ); ?></p>
	<h2 id="woosquare-wizard-title" class="woosquare-wizard-step__title"><?php esc_html_e( 'Connect your Square account', 'woosquare' ); ?></h2>
	<p class="woosquare-wizard-step__desc"><?php esc_html_e( 'Pick your environment, then authorize WC Shop Sync using secure OAuth.', 'woosquare' ); ?></p>

	<div class="woosquare-wizard-env">
		<button type="button" class="woosquare-wizard-env__btn<?php echo $is_sandbox ? '' : ' is-active'; ?>" data-env="production"><?php esc_html_e( 'Production', 'woosquare' ); ?></button>
		<button type="button" class="woosquare-wizard-env__btn<?php echo $is_sandbox ? ' is-active' : ''; ?>" data-env="sandbox"><?php esc_html_e( 'Sandbox', 'woosquare' ); ?></button>
	</div>
	<p class="woosquare-wizard-env__note" data-env-note="production"<?php echo $is_sandbox ? ' hidden' : ''; ?>><?php esc_html_e( 'Use your live Square account. Real transactions and inventory changes.', 'woosquare' ); ?></p>
	<p class="woosquare-wizard-env__note" data-env-note="sandbox"<?php echo $is_sandbox ? '' : ' hidden'; ?>><?php esc_html_e( 'Use your Square Sandbox account for testing without affecting real transactions or inventory.', 'woosquare' ); ?></p>

	<?php if ( ! empty( $wizard_data['connectError'] ) && empty( $wizard_data['connected'] ) ) : ?>
		<div class="woosquare-wizard-notice woosquare-wizard-notice--error woosquare-wizard-connect-error">
			<strong><?php esc_html_e( 'Connection failed', 'woosquare' ); ?></strong>
			<p><?php echo esc_html( $wizard_data['connectError'] ); ?></p>
			<a href="<?php echo esc_url( $wizard_data['connectUrl'] ); ?>" class="woosquare-wizard__btn woosquare-wizard__btn--outline"><?php esc_html_e( 'Retry', 'woosquare' ); ?></a>
		</div>
	<?php endif; ?>

	<div class="woosquare-wizard-card" id="woosquare-wizard-connect-card">
		<?php if ( ! empty( $wizard_data['connected'] ) ) : ?>
			<div class="woosquare-wizard-connected">
				<div class="woosquare-wizard-connected__icon" aria-hidden="true"></div>
				<div class="woosquare-wizard-connected__body">
					<p class="woosquare-wizard-connected__name">
						<?php
						$connect_business_name = ! empty( $wizard_data['businessName'] )
							? $wizard_data['businessName']
							: __( 'Square account', 'woosquare' );
						echo esc_html( $connect_business_name );
						?>
						<span class="woosquare-wizard-badge woosquare-wizard-badge--success"><?php esc_html_e( 'Connected', 'woosquare' ); ?></span>
					</p>
					<p class="woosquare-wizard-connected__meta">
						<?php
						$env_label = $is_sandbox ? __( 'sandbox', 'woosquare' ) : __( 'production', 'woosquare' );
						if ( ! empty( $wizard_data['maskedConnectionId'] ) ) {
							printf(
								/* translators: 1: environment label, 2: masked connection ID */
								esc_html__( 'Authorized %1$s access · ID %2$s', 'woosquare' ),
								esc_html( $env_label ),
								esc_html( $wizard_data['maskedConnectionId'] )
							);
						} else {
							printf(
								/* translators: %s: environment label */
								esc_html__( 'Authorized %s access', 'woosquare' ),
								esc_html( $env_label )
							);
						}
						?>
					</p>
				</div>
				<button type="button" class="woosquare-wizard__btn woosquare-wizard__btn--outline" id="woosquare-wizard-disconnect"><?php esc_html_e( 'Disconnect', 'woosquare' ); ?></button>
			</div>
		<?php else : ?>
			<div class="woosquare-wizard-idle">
				<img
					class="woosquare-wizard-idle__icon"
					src="<?php echo esc_url( WooSquare_Dashboard::images_url() . 'ready-to-connect.png' ); ?>"
					alt=""
					width="48"
					height="48"
					loading="lazy"
					decoding="async"
				/>
				<h3 class="woosquare-wizard-idle__title"><?php esc_html_e( 'Ready to connect', 'woosquare' ); ?></h3>
				<p class="woosquare-wizard-idle__text"><?php esc_html_e( "You'll be redirected to Square to authorize this store.", 'woosquare' ); ?></p>
				<?php if ( $is_sandbox ) : ?>
					<div class="woosquare-wizard-notice woosquare-wizard-notice--sandbox">
						<?php
						echo wp_kses_post(
							sprintf(
								/* translators: %s: link to seller test account */
								__( 'Make sure to launch a %s from the developer dashboard before connecting your Square Sandbox account.', 'woosquare' ),
								'<a href="https://developer.squareup.com/console/en/sandbox-test-accounts" target="_blank" rel="noopener noreferrer">' . esc_html__( 'seller test account', 'woosquare' ) . '</a>'
							)
						);
						?>
					</div>
				<?php endif; ?>
				<a href="<?php echo esc_url( $wizard_data['connectUrl'] ); ?>" class="woosquare-wizard__btn woosquare-wizard__btn--dark" id="woosquare-wizard-connect-link">
					<?php echo $is_sandbox ? esc_html__( 'Connect Now', 'woosquare' ) : esc_html__( 'Connect with Square', 'woosquare' ); ?>
				</a>
			</div>
		<?php endif; ?>
	</div>
</div>
