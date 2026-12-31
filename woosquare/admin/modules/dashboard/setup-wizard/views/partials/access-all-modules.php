<?php
/**
 * Pro modules grid partial.
 *
 * @package Woosquare_Plus
 * @var array $wizard_data
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$suffix         = get_transient( 'is_sandbox' );
$plugin_modules = get_option( 'activate_modules_woosquare_plus' . $suffix, array() );
if ( ! is_array( $plugin_modules ) ) {
	$plugin_modules = array();
}
unset( $plugin_modules['module_page'] );

$skip_keys = array( 'items_sync', 'woosquare_payment' );
?>
<div class="woosquare-wizard-partial woosquare-wizard-partial--wide">
	<button type="button" class="woosquare-wizard-partial__close" data-partial-close aria-label="<?php esc_attr_e( 'Close', 'woosquare' ); ?>">&times;</button>
	<h3 class="woosquare-wizard-partial__title"><?php esc_html_e( 'All Modules', 'woosquare' ); ?></h3>
	<p class="woosquare-wizard-partial__desc"><?php esc_html_e( 'Manage additional WC Shop Sync modules from their settings pages.', 'woosquare' ); ?></p>

	<div class="woosquare-wizard-modules-grid">
		<?php foreach ( $plugin_modules as $module_id => $module ) : ?>
			<?php
			if ( in_array( $module_id, $skip_keys, true ) || empty( $module['module_title'] ) ) {
				continue;
			}
			$page_slug = ! empty( $module['menu_slug'] ) ? $module['menu_slug'] : 'woosquare-plus-module';
			$url       = admin_url( 'admin.php?page=' . $page_slug );
			if ( ! empty( $module['module_setting_page'] ) ) {
				$url = admin_url( 'admin.php?page=' . $module['module_setting_page'] );
			}
			$active = ! empty( $module['module_activate'] );
			?>
			<a href="<?php echo esc_url( $url ); ?>" class="woosquare-wizard-modules-grid__item" target="_blank" rel="noopener noreferrer">
				<strong><?php echo esc_html( $module['module_title'] ); ?></strong>
				<?php if ( ! empty( $module['module_description'] ) ) : ?>
					<p><?php echo esc_html( wp_strip_all_tags( $module['module_description'] ) ); ?></p>
				<?php endif; ?>
				<span class="woosquare-wizard-badge <?php echo $active ? 'woosquare-wizard-badge--success' : 'woosquare-wizard-badge--muted'; ?>">
					<?php echo $active ? esc_html__( 'Active', 'woosquare' ) : esc_html__( 'Inactive', 'woosquare' ); ?>
				</span>
			</a>
		<?php endforeach; ?>
	</div>

	<a href="<?php echo esc_url( admin_url( 'admin.php?page=woosquare-plus-module' ) ); ?>" class="woosquare-wizard__btn woosquare-wizard__btn--outline woosquare-wizard__btn--block" target="_blank" rel="noopener noreferrer">
		<?php esc_html_e( 'Open Module Manager', 'woosquare' ); ?>
	</a>
</div>
