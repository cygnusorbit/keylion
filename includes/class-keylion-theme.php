<?php
/**
 * Theme: brand colors, shape, type and logo for every KeyLion screen.
 * One saved set of values becomes CSS variables that override keylion-theme.css,
 * so the admin screens, My Account and add-ons all follow it.
 *
 * @package KeyLion
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class KeyLion_Theme {

	const OPTION = 'keylion_theme';

	/** @var array|null */
	private static $cache = null;

	public static function boot() {
		add_filter( 'keylion_admin_pages', array( __CLASS__, 'register_page' ) );
		add_filter( 'keylion_notice_messages', array( __CLASS__, 'notice_messages' ) );
		add_action( 'admin_post_keylion_save_theme', array( __CLASS__, 'handle_save' ) );
		add_action( 'admin_post_keylion_reset_theme', array( __CLASS__, 'handle_reset' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'admin_assets' ), 20 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'front_assets' ), 20 );
	}

	/** Color settings: key => array( default, label, description, group ). */
	public static function colors() {
		return array(
			'primary' => array( '#3b82f6', __( 'Brand color', 'keylion' ), __( 'Buttons, switches, links and the current tab.', 'keylion' ), 'brand' ),
			'sidebar' => array( '#09090b', __( 'Sidebar color', 'keylion' ), __( 'The panel on the left. Light text is chosen to match.', 'keylion' ), 'brand' ),
			'text'    => array( '#09090b', __( 'Text', 'keylion' ), '', 'surface' ),
			'muted'   => array( '#71717a', __( 'Muted text', 'keylion' ), __( 'Descriptions and table headings.', 'keylion' ), 'surface' ),
			'bg'      => array( '#fafafa', __( 'Page background', 'keylion' ), '', 'surface' ),
			'card'    => array( '#ffffff', __( 'Card background', 'keylion' ), '', 'surface' ),
			'border'  => array( '#ececef', __( 'Borders', 'keylion' ), '', 'surface' ),
			'ok'      => array( '#15803d', __( 'Success', 'keylion' ), __( 'Active keys and confirmations.', 'keylion' ), 'status' ),
			'warn'    => array( '#a16207', __( 'Warning', 'keylion' ), __( 'Expired keys and cautions.', 'keylion' ), 'status' ),
			'bad'     => array( '#b91c1c', __( 'Error', 'keylion' ), __( 'Disabled keys, errors and delete buttons.', 'keylion' ), 'status' ),
			'info'    => array( '#6d28d9', __( 'Info', 'keylion' ), __( 'Inactive keys and log details.', 'keylion' ), 'status' ),
		);
	}

	/** Font choices: key => array( label, CSS font stack; empty keeps the KeyLion default ). */
	public static function fonts() {
		return array(
			'inter'   => array( __( 'KeyLion default', 'keylion' ), '' ),
			'system'  => array( __( 'System font', 'keylion' ), '-apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif' ),
			'inherit' => array( __( 'Same as the site or WordPress admin', 'keylion' ), 'inherit' ),
			'serif'   => array( __( 'Serif', 'keylion' ), 'Georgia, "Times New Roman", serif' ),
			'mono'    => array( __( 'Monospace', 'keylion' ), 'ui-monospace, SFMono-Regular, Menlo, Consolas, "Liberation Mono", monospace' ),
		);
	}

	public static function defaults() {
		$out = array();
		foreach ( self::colors() as $key => $def ) {
			$out[ $key ] = $def[0];
		}
		return $out + array(
			'radius'         => 8,
			'font'           => 'inter',
			'font_size'      => 13,
			'logo_id'        => 0,
			'logo_height'    => 36,
			'logo_in_header' => 1,
			'apply_account'  => 1,
			'fullscreen'     => 1,
		);
	}

	public static function all() {
		if ( null === self::$cache ) {
			$saved       = get_option( self::OPTION, array() );
			self::$cache = array_merge( self::defaults(), is_array( $saved ) ? $saved : array() );
		}
		return self::$cache;
	}

	public static function get( $key, $fallback = null ) {
		$all = self::all();
		return array_key_exists( $key, $all ) ? $all[ $key ] : $fallback;
	}

	public static function flush_cache() {
		self::$cache = null;
	}

	/* ---------- Sanitizing ---------- */

	/** A valid #rrggbb value, or the fallback. */
	private static function hex( $value, $fallback ) {
		$color = sanitize_hex_color( (string) $value );
		if ( ! $color ) {
			return $fallback;
		}
		if ( 4 === strlen( $color ) ) {
			$color = '#' . $color[1] . $color[1] . $color[2] . $color[2] . $color[3] . $color[3];
		}
		return strtolower( $color );
	}

	private static function clamp( $value, $min, $max ) {
		return max( $min, min( $max, (int) $value ) );
	}

	public static function sanitize( $input ) {
		$defaults = self::defaults();
		$input    = is_array( $input ) ? wp_unslash( $input ) : array();
		$clean    = array();

		foreach ( self::colors() as $key => $def ) {
			$clean[ $key ] = self::hex( isset( $input[ $key ] ) ? $input[ $key ] : '', $def[0] );
		}

		$clean['radius']      = self::clamp( isset( $input['radius'] ) ? $input['radius'] : $defaults['radius'], 0, 20 );
		$clean['font_size']   = self::clamp( isset( $input['font_size'] ) ? $input['font_size'] : $defaults['font_size'], 12, 16 );
		$clean['logo_height'] = self::clamp( isset( $input['logo_height'] ) ? $input['logo_height'] : $defaults['logo_height'], 24, 64 );

		$fonts         = self::fonts();
		$font          = isset( $input['font'] ) ? sanitize_key( $input['font'] ) : 'inter';
		$clean['font'] = isset( $fonts[ $font ] ) ? $font : 'inter';

		$logo_id          = isset( $input['logo_id'] ) ? absint( $input['logo_id'] ) : 0;
		$clean['logo_id'] = ( $logo_id && wp_attachment_is_image( $logo_id ) ) ? $logo_id : 0;

		$clean['logo_in_header'] = empty( $input['logo_in_header'] ) ? 0 : 1;
		$clean['apply_account']  = empty( $input['apply_account'] ) ? 0 : 1;
		$clean['fullscreen']     = empty( $input['fullscreen'] ) ? 0 : 1;
		return $clean;
	}

	/* ---------- Color math (the preview script uses the same formulas) ---------- */

	private static function rgb( $hex ) {
		$n = hexdec( substr( $hex, 1 ) );
		return array( ( $n >> 16 ) & 255, ( $n >> 8 ) & 255, $n & 255 );
	}

	/** Blend $a toward $b by $t (0 to 1). */
	private static function mix( $a, $b, $t ) {
		$x   = self::rgb( $a );
		$y   = self::rgb( $b );
		$out = '#';
		for ( $i = 0; $i < 3; $i++ ) {
			$out .= str_pad( dechex( (int) round( $x[ $i ] + ( $y[ $i ] - $x[ $i ] ) * $t ) ), 2, '0', STR_PAD_LEFT );
		}
		return $out;
	}

	/** White or near-black text, whichever reads better on $hex. */
	private static function readable_on( $hex ) {
		$c = self::rgb( $hex );
		return ( ( 0.299 * $c[0] + 0.587 * $c[1] + 0.114 * $c[2] ) / 255 ) > 0.62 ? '#09090b' : '#ffffff';
	}

	/* ---------- CSS output ---------- */

	/**
	 * CSS that overrides the tokens in keylion-theme.css. Only values that differ from the defaults are written.
	 * Every value is validated in sanitize(), so nothing user-typed reaches the stylesheet unchecked.
	 *
	 * @param bool $for_front True on the storefront, where the My Account switch applies.
	 */
	public static function css( $for_front = false ) {
		$v = self::all();
		$d = self::defaults();
		if ( $for_front && empty( $v['apply_account'] ) ) {
			return '';
		}

		$vars = array();
		if ( $v['primary'] !== $d['primary'] ) {
			$p                               = $v['primary'];
			$rgb                             = self::rgb( $p );
			$vars['--kl-primary']            = $p;
			$vars['--kl-primary-dark']       = self::mix( $p, '#000000', 0.15 );
			$vars['--kl-primary-soft']       = self::mix( $p, '#ffffff', 0.92 );
			$vars['--kl-primary-foreground'] = self::readable_on( $p );
			$vars['--kl-ring']               = 'rgba(' . $rgb[0] . ', ' . $rgb[1] . ', ' . $rgb[2] . ', 0.35)';
		}

		$direct = array(
			'text'   => array( '--kl-foreground' ),
			'muted'  => array( '--kl-muted-fg' ),
			'bg'     => array( '--kl-bg' ),
			'card'   => array( '--kl-card', '--kl-background' ),
			'border' => array( '--kl-border' ),
		);
		foreach ( $direct as $key => $names ) {
			if ( $v[ $key ] !== $d[ $key ] ) {
				foreach ( $names as $name ) {
					$vars[ $name ] = $v[ $key ];
				}
			}
		}
		if ( $v['border'] !== $d['border'] ) {
			$vars['--kl-input'] = self::mix( $v['border'], '#000000', 0.04 );
		}

		foreach ( array( 'ok', 'warn', 'bad', 'info' ) as $key ) {
			if ( $v[ $key ] !== $d[ $key ] ) {
				$vars[ '--kl-' . $key ]           = $v[ $key ];
				$vars[ '--kl-' . $key . '-soft' ] = self::mix( $v[ $key ], '#ffffff', 0.88 );
			}
		}
		if ( $v['bad'] !== $d['bad'] ) {
			$vars['--kl-destructive'] = $v['bad'];
		}

		if ( $v['sidebar'] !== $d['sidebar'] ) {
			$side                     = $v['sidebar'];
			$side_fg                  = self::readable_on( $side );
			$vars['--kl-side']        = $side;
			$vars['--kl-side-fg']     = $side_fg;
			$vars['--kl-side-muted']  = self::mix( $side_fg, $side, 0.35 );
			$vars['--kl-side-hover']  = self::mix( $side, $side_fg, 0.10 );
			$vars['--kl-side-active'] = self::mix( $side, $side_fg, 0.16 );
			$vars['--kl-side-border'] = self::mix( $side, $side_fg, 0.14 );
		}

		if ( (int) $v['radius'] !== (int) $d['radius'] ) {
			$radius                 = (int) $v['radius'];
			$vars['--kl-radius']    = $radius . 'px';
			$vars['--kl-radius-lg'] = ( $radius + 4 ) . 'px';
			$vars['--kl-radius-sm'] = max( 0, $radius - 2 ) . 'px';
		}

		$fonts = self::fonts();
		if ( isset( $fonts[ $v['font'] ] ) && '' !== $fonts[ $v['font'] ][1] ) {
			$vars['--kl-font'] = $fonts[ $v['font'] ][1];
		}

		$selector = '.kl-wrap, .kl-account, .kl-account-licenses, .kl-modal';
		$css      = '';
		if ( $vars ) {
			$decl = '';
			foreach ( $vars as $name => $value ) {
				$decl .= $name . ': ' . $value . '; ';
			}
			$css .= '.kl-wrap, .kl-account, .kl-account-licenses, .kl-modal, body.kl-app { ' . $decl . '}';
		}
		if ( (int) $v['font_size'] !== (int) $d['font_size'] ) {
			$css .= $selector . ' { font-size: ' . (int) $v['font_size'] . 'px; }';
		}
		return wp_strip_all_tags( $css );
	}

	/* ---------- Logo ---------- */

	/** True when a store logo (chosen image or the older Logo URL setting) will show in the header. */
	public static function has_logo() {
		return self::get( 'logo_in_header' ) && '' !== self::logo_url();
	}

	/** Store logo URL: the chosen image, else the older "Logo URL" setting, else empty. */
	public static function logo_url( $size = 'medium' ) {
		$id = (int) self::get( 'logo_id', 0 );
		if ( $id ) {
			$url = wp_get_attachment_image_url( $id, $size );
			if ( $url ) {
				return $url;
			}
		}
		return class_exists( 'KeyLion_Settings', false ) ? (string) KeyLion_Settings::get( 'brand_logo', '' ) : '';
	}

	/** Markup for the logo in the KeyLion admin header (the "K" mark when no logo is set). */
	public static function header_logo() {
		$url = self::get( 'logo_in_header' ) ? self::logo_url() : '';
		if ( '' === $url ) {
			return '<span class="kl-header__logo" aria-hidden="true">K</span>';
		}
		return '<img class="kl-header__logo-img" src="' . esc_url( $url ) . '" alt="' . esc_attr( get_bloginfo( 'name' ) ) . '" style="height:' . (int) self::get( 'logo_height', 36 ) . 'px" />';
	}

	/* ---------- Assets ---------- */

	public static function admin_assets() {
		if ( ! class_exists( 'KeyLion_Admin', false ) || ! KeyLion_Admin::is_keylion_screen() ) {
			return;
		}
		$css = self::css();
		if ( $css ) {
			wp_add_inline_style( 'keylion-theme', $css );
		}

		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		if ( KeyLion_Admin::page_slug( 'theme' ) !== $page ) {
			return;
		}

		$deps = array();
		if ( current_user_can( 'upload_files' ) ) {
			wp_enqueue_media();
			$deps[] = 'media-editor';
		}
		wp_enqueue_script( 'keylion-theme-admin', KEYLION_URL . 'assets/js/theme.js', $deps, KEYLION_VERSION, true );

		$stacks = array();
		foreach ( self::fonts() as $key => $font ) {
			$stacks[ $key ] = $font[1];
		}
		wp_localize_script(
			'keylion-theme-admin',
			'KeyLionTheme',
			array(
				'defaults' => self::defaults(),
				'fonts'    => $stacks,
				'i18n'     => array(
					'title'  => __( 'Choose store logo', 'keylion' ),
					'button' => __( 'Use this logo', 'keylion' ),
					'none'   => __( 'No logo chosen', 'keylion' ),
				),
			)
		);
	}

	public static function front_assets() {
		if ( ! wp_style_is( 'keylion-theme', 'enqueued' ) ) {
			return;
		}
		$css = self::css( true );
		if ( $css ) {
			wp_add_inline_style( 'keylion-theme', $css );
		}
	}

	/* ---------- Admin page ---------- */

	public static function register_page( $pages ) {
		$pages['theme'] = array(
			'title' => __( 'Theme', 'keylion' ),
			'cb'    => array( __CLASS__, 'render' ),
			'order' => 85,
		);
		return $pages;
	}

	public static function notice_messages( $messages ) {
		$messages['theme_reset'] = __( 'Theme reset to the KeyLion defaults.', 'keylion' );
		return $messages;
	}

	public static function handle_save() {
		KeyLion_Admin::verify( 'save_theme' );
		$post = isset( $_POST['keylion_theme'] ) && is_array( $_POST['keylion_theme'] ) ? $_POST['keylion_theme'] : array(); // phpcs:ignore WordPress.Security.NonceVerification,WordPress.Security.ValidatedSanitizedInput
		update_option( self::OPTION, self::sanitize( $post ), false );
		self::flush_cache();
		KeyLion_Admin::redirect( 'theme', array( 'kl_notice' => 'saved' ) );
	}

	public static function handle_reset() {
		KeyLion_Admin::verify( 'reset_theme' );
		delete_option( self::OPTION );
		self::flush_cache();
		KeyLion_Admin::redirect( 'theme', array( 'kl_notice' => 'theme_reset' ) );
	}

	private static function color_field( $key, $value, $label, $desc ) {
		$name = 'keylion_theme[' . $key . ']';
		$id   = KeyLion_UI::id( $name );
		echo '<div class="kl-field"' . ( $desc ? ' title="' . esc_attr( $desc ) . '"' : '' ) . '>';
		echo '<label class="kl-label" for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label>';
		echo '<div class="kl-color">';
		echo '<input type="color" class="kl-color__swatch" value="' . esc_attr( $value ) . '" data-kl-color-for="' . esc_attr( $id ) . '" aria-label="' . esc_attr( $label ) . '" />';
		echo '<input type="text" class="kl-input kl-color__hex" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '" maxlength="7" spellcheck="false" autocomplete="off" data-kl-color="' . esc_attr( $key ) . '" />';
		echo '</div>';
		if ( $desc ) {
			echo '<span class="kl-desc">' . esc_html( $desc ) . '</span>';
		}
		echo '</div>';
	}

	public static function render() {
		$v          = self::all();
		$can_upload = current_user_can( 'upload_files' );
		$picked     = $v['logo_id'] ? wp_get_attachment_image_url( (int) $v['logo_id'], 'medium' ) : '';
		$groups     = array(
			'brand'   => __( 'Brand color', 'keylion' ),
			'surface' => __( 'Text and surfaces', 'keylion' ),
			'status'  => __( 'Status colors', 'keylion' ),
		);
		$font_options = array();
		foreach ( self::fonts() as $key => $font ) {
			$font_options[ $key ] = $font[0];
		}

		echo '<div class="kl-theme-grid">';
		echo '<form id="kl-theme-form" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		KeyLion_Admin::nonce_fields( 'save_theme' );

		// Store logo.
		echo '<div class="kl-card"><h2 class="kl-card__title">' . esc_html__( 'Store logo', 'keylion' ) . '</h2>';
		echo '<div class="kl-logo-picker"><div class="kl-logo-picker__preview" data-kl-logo-box>';
		if ( $picked ) {
			echo '<img src="' . esc_url( $picked ) . '" alt="" />';
		} else {
			echo '<span class="kl-muted">' . esc_html__( 'No logo chosen', 'keylion' ) . '</span>';
		}
		echo '</div>';
		echo '<input type="hidden" name="keylion_theme[logo_id]" value="' . esc_attr( (int) $v['logo_id'] ) . '" data-kl-logo-id />';
		if ( $can_upload ) {
			echo '<div class="kl-toolbar__actions"><button type="button" class="kl-btn" data-kl-logo-pick>' . esc_html__( 'Choose logo', 'keylion' ) . '</button>';
			echo '<button type="button" class="kl-btn kl-btn--danger" data-kl-logo-remove' . ( $picked ? '' : ' hidden="hidden"' ) . '>' . esc_html__( 'Remove', 'keylion' ) . '</button></div>';
		} else {
			KeyLion_UI::notice( esc_html__( 'Your account cannot upload files, so the logo cannot be changed here.', 'keylion' ), 'warn' );
		}
		echo '</div>';
		KeyLion_UI::input( 'keylion_theme[logo_height]', $v['logo_height'], __( 'Logo height in the KeyLion header (px)', 'keylion' ), '', array( 'type' => 'number', 'min' => 24, 'max' => 64, 'small' => true ) );
		KeyLion_UI::toggle( 'keylion_theme[logo_in_header]', $v['logo_in_header'], __( 'Show the logo in the KeyLion header', 'keylion' ), __( 'Off shows the KeyLion mark instead.', 'keylion' ) );
		echo '</div>';

		// Colors.
		foreach ( $groups as $group => $title ) {
			echo '<div class="kl-card"><h2 class="kl-card__title">' . esc_html( $title ) . '</h2><div class="kl-color-grid">';
			foreach ( self::colors() as $key => $def ) {
				if ( $group === $def[3] ) {
					self::color_field( $key, $v[ $key ], $def[1], $def[2] );
				}
			}
			echo '</div></div>';
		}

		// Shape and type.
		echo '<div class="kl-card"><h2 class="kl-card__title">' . esc_html__( 'Shape and type', 'keylion' ) . '</h2>';
		KeyLion_UI::input( 'keylion_theme[radius]', $v['radius'], __( 'Corner radius (px)', 'keylion' ), __( '0 is square. The default is 8.', 'keylion' ), array( 'type' => 'number', 'min' => 0, 'max' => 20, 'small' => true ) );
		KeyLion_UI::select( 'keylion_theme[font]', $v['font'], $font_options, __( 'Font', 'keylion' ) );
		KeyLion_UI::input( 'keylion_theme[font_size]', $v['font_size'], __( 'Text size (px)', 'keylion' ), __( 'Between 12 and 16. The default is 13.', 'keylion' ), array( 'type' => 'number', 'min' => 12, 'max' => 16, 'small' => true ) );
		echo '</div>';

		// Where it applies.
		echo '<div class="kl-card"><h2 class="kl-card__title">' . esc_html__( 'Where it applies', 'keylion' ) . '</h2>';
		echo '<p class="kl-muted">' . esc_html__( 'The theme always applies to the KeyLion admin screens and to add-ons.', 'keylion' ) . '</p>';
		KeyLion_UI::toggle( 'keylion_theme[fullscreen]', $v['fullscreen'], __( 'Full-screen layout', 'keylion' ), __( 'Shows KeyLion with its own sidebar and hides the WordPress menu on KeyLion screens. A Back to WordPress link stays at the bottom of the sidebar.', 'keylion' ) );
		KeyLion_UI::toggle( 'keylion_theme[apply_account]', $v['apply_account'], __( 'Apply the theme to the My Account license keys tab', 'keylion' ), __( 'Turn off to leave that tab in KeyLion default styling.', 'keylion' ) );
		echo '</div>';

		echo '<p class="kl-toolbar__actions"><button type="submit" class="kl-btn kl-btn--primary">' . esc_html__( 'Save theme', 'keylion' ) . '</button>';
		echo '<a class="kl-btn kl-btn--danger" href="' . esc_url( KeyLion_Admin::action_url( 'reset_theme' ) ) . '" data-kl-confirm="' . esc_attr__( 'Reset every theme setting, including the logo, to the KeyLion defaults?', 'keylion' ) . '">' . esc_html__( 'Reset to defaults', 'keylion' ) . '</a></p>';
		echo '</form>';

		self::render_preview();
		echo '</div>';
	}

	private static function render_preview() {
		$logo = self::logo_url();
		echo '<aside class="kl-theme-preview"><div class="kl-card" id="kl-theme-preview">';
		echo '<h2 class="kl-card__title">' . esc_html__( 'Live preview', 'keylion' ) . '</h2>';
		echo '<div class="kl-logo-picker__preview" data-kl-preview-logo>';
		if ( $logo ) {
			echo '<img src="' . esc_url( $logo ) . '" alt="" />';
		} else {
			echo '<span class="kl-header__logo" aria-hidden="true">K</span>';
		}
		echo '</div>';
		echo '<h3 class="kl-account__name">' . esc_html__( 'Pro License', 'keylion' ) . '</h3>';
		echo '<p class="kl-muted">' . esc_html__( 'Changes show here before you save.', 'keylion' ) . '</p>';
		echo '<p>' . KeyLion_UI::badge( 'active', __( 'Active', 'keylion' ) ) . ' ' . KeyLion_UI::badge( 'expired', __( 'Expired', 'keylion' ) ) . ' ' . KeyLion_UI::badge( 'disabled', __( 'Disabled', 'keylion' ) ) . ' ' . KeyLion_UI::badge( 'inactive', __( 'Inactive', 'keylion' ) ) . ' ' . KeyLion_UI::badge( 'primary', __( 'New', 'keylion' ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<div class="kl-field"><label class="kl-label">' . esc_html__( 'License key', 'keylion' ) . '</label><input class="kl-input" type="text" value="KL-XXXX-XXXX-XXXX" readonly="readonly" /></div>';
		echo '<div class="kl-field"><label class="kl-toggle"><input type="checkbox" role="switch" checked="checked" /><span class="kl-toggle__track" aria-hidden="true"><span class="kl-toggle__thumb"></span></span><span class="kl-toggle__text"><span class="kl-toggle__label">' . esc_html__( 'Auto-renew', 'keylion' ) . '</span></span></label></div>';
		echo '<div class="kl-toolbar__actions"><button type="button" class="kl-btn kl-btn--primary">' . esc_html__( 'Activate', 'keylion' ) . '</button> <button type="button" class="kl-btn">' . esc_html__( 'Details', 'keylion' ) . '</button> <button type="button" class="kl-btn kl-btn--danger">' . esc_html__( 'Revoke', 'keylion' ) . '</button></div>';
		echo '</div></aside>';
	}
}
