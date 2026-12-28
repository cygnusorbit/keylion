<?php
/**
 * Red dot on the KeyLion menus and the Licenses tab while any license is flagged.
 *
 * @package KeyLion
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class KeyLion_Flag_Dot {

	public static function boot() {
		add_action( 'admin_head', array( __CLASS__, 'style' ) );
	}

	/** Prints the dot styles only when there is something to look at. */
	public static function style() {
		if ( ! class_exists( 'KeyLion_Licenses', false ) || ! current_user_can( KeyLion_Admin::cap() ) ) {
			return;
		}
		$stats = KeyLion_Licenses::stats();
		if ( empty( $stats['flagged'] ) ) {
			return;
		}
		?>
<style id="keylion-flag-dot">
#adminmenu #toplevel_page_keylion .wp-menu-name::after,
#adminmenu #toplevel_page_keylion .wp-submenu a[href$="page=keylion-licenses"]::after,
.kl-nav a[href$="page=keylion-licenses"]::after,
.kl-side-link[href$="page=keylion-licenses"] .kl-side-link__title::after,
.kl-mobilebar__toggle::after {
	content: "";
	display: inline-block;
	width: 8px;
	height: 8px;
	margin-inline-start: 6px;
	border-radius: 50%;
	background: #dc2626;
	vertical-align: middle;
}
/* Folded WordPress menu: the name is hidden, so the dot sits on the icon. */
.folded #adminmenu #toplevel_page_keylion .wp-menu-image { position: relative; }
.folded #adminmenu #toplevel_page_keylion .wp-menu-image::after { content: ""; position: absolute; top: 5px; right: 5px; width: 8px; height: 8px; border-radius: 50%; background: #dc2626; }
@media only screen and (min-width: 783px) and (max-width: 960px) {
	.auto-fold #adminmenu #toplevel_page_keylion .wp-menu-image { position: relative; }
	.auto-fold #adminmenu #toplevel_page_keylion .wp-menu-image::after { content: ""; position: absolute; top: 5px; right: 5px; width: 8px; height: 8px; border-radius: 50%; background: #dc2626; }
}
</style>
		<?php
	}
}
