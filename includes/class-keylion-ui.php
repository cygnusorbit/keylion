<?php
/**
 * Output helpers so every screen uses the same markup (and the same toggle-slide switch).
 *
 * @package KeyLion
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class KeyLion_UI {

	/** Element id from a field name such as keylion[abuse_detection]. */
	public static function id( $name ) {
		return 'kl-' . trim( preg_replace( '/[^a-z0-9_-]+/i', '-', (string) $name ), '-' );
	}

	private static function depends_attr( $args ) {
		return empty( $args['depends'] ) ? '' : ' data-kl-depends="' . esc_attr( $args['depends'] ) . '"';
	}

	/**
	 * Toggle-slide switch. Posts 1 when on and 0 when off.
	 */
	public static function toggle( $name, $checked, $label, $desc = '', $args = array() ) {
		$id       = self::id( $name );
		$disabled = ! empty( $args['disabled'] );
		echo '<div class="kl-field kl-field--toggle"' . self::depends_attr( $args ) . '>'; // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<label class="kl-toggle" for="' . esc_attr( $id ) . '">';
		echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="0" />';
		echo '<input type="checkbox" role="switch" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="1"' . checked( ! empty( $checked ), true, false ) . ( $disabled ? ' disabled="disabled"' : '' ) . ' />'; // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<span class="kl-toggle__track" aria-hidden="true"><span class="kl-toggle__thumb"></span></span>';
		echo '<span class="kl-toggle__text"><span class="kl-toggle__label">' . esc_html( $label ) . '</span>';
		if ( $desc ) {
			echo '<span class="kl-desc">' . esc_html( $desc ) . '</span>';
		}
		echo '</span></label></div>';
	}

	public static function input( $name, $value, $label, $desc = '', $args = array() ) {
		$id   = self::id( $name );
		$type = isset( $args['type'] ) ? $args['type'] : 'text';
		$attr = '';
		foreach ( array( 'min', 'max', 'step', 'placeholder', 'maxlength' ) as $key ) {
			if ( isset( $args[ $key ] ) && '' !== $args[ $key ] ) {
				$attr .= ' ' . $key . '="' . esc_attr( $args[ $key ] ) . '"';
			}
		}
		if ( ! empty( $args['required'] ) ) {
			$attr .= ' required="required"';
		}
		if ( ! empty( $args['readonly'] ) ) {
			$attr .= ' readonly="readonly"';
		}
		$class = 'kl-input' . ( ! empty( $args['small'] ) ? ' kl-input--sm' : '' );
		echo '<div class="kl-field"' . self::depends_attr( $args ) . '>'; // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<label class="kl-label" for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label>';
		echo '<input class="' . esc_attr( $class ) . '" type="' . esc_attr( $type ) . '" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '"' . $attr . ' />'; // phpcs:ignore WordPress.Security.EscapeOutput
		if ( $desc ) {
			echo '<span class="kl-desc">' . esc_html( $desc ) . '</span>';
		}
		echo '</div>';
	}

	public static function select( $name, $value, $options, $label, $desc = '', $args = array() ) {
		$id = self::id( $name );
		echo '<div class="kl-field"' . self::depends_attr( $args ) . '>'; // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<label class="kl-label" for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label>';
		echo '<select class="kl-select" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '">';
		foreach ( $options as $key => $text ) {
			echo '<option value="' . esc_attr( $key ) . '"' . selected( (string) $value, (string) $key, false ) . '>' . esc_html( $text ) . '</option>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '</select>';
		if ( $desc ) {
			echo '<span class="kl-desc">' . esc_html( $desc ) . '</span>';
		}
		echo '</div>';
	}

	public static function textarea( $name, $value, $label, $desc = '', $args = array() ) {
		$id = self::id( $name );
		echo '<div class="kl-field"' . self::depends_attr( $args ) . '>'; // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<label class="kl-label" for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label>';
		echo '<textarea class="kl-textarea" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" rows="' . esc_attr( isset( $args['rows'] ) ? $args['rows'] : 5 ) . '">' . esc_textarea( $value ) . '</textarea>';
		if ( $desc ) {
			echo '<span class="kl-desc">' . esc_html( $desc ) . '</span>';
		}
		echo '</div>';
	}

	/** Status badge. $status is a key such as active, expired, disabled, inactive, ok, warn, bad. */
	public static function badge( $status, $text = '' ) {
		$text = '' === $text ? ucfirst( str_replace( '_', ' ', (string) $status ) ) : $text;
		return '<span class="kl-badge kl-badge--' . esc_attr( sanitize_html_class( (string) $status ) ) . '">' . esc_html( $text ) . '</span>';
	}

	public static function notice( $message, $type = 'info' ) {
		echo '<div class="kl-notice kl-notice--' . esc_attr( $type ) . '" role="status">' . wp_kses_post( $message ) . '</div>';
	}

	public static function empty_state( $message ) {
		echo '<div class="kl-empty">' . esc_html( $message ) . '</div>';
	}

	/** Open a modal (closed by default). Close it with self::modal_end(). */
	public static function modal_start( $id, $title, $open = false ) {
		echo '<div class="kl-modal" id="' . esc_attr( $id ) . '" role="dialog" aria-modal="true" aria-labelledby="' . esc_attr( $id ) . '-title"' . ( $open ? ' data-kl-autoopen="1"' : ' hidden="hidden"' ) . '>'; // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<div class="kl-modal__box"><div class="kl-modal__head"><h2 class="kl-modal__title" id="' . esc_attr( $id ) . '-title">' . esc_html( $title ) . '</h2>';
		echo '<button type="button" class="kl-modal__close" data-kl-close="1" aria-label="' . esc_attr__( 'Close', 'keylion' ) . '"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true" focusable="false"><path d="M6 6l12 12M18 6L6 18"/></svg></button></div>';
		echo '<div class="kl-modal__body">';
	}

	public static function modal_end() {
		echo '</div></div></div>';
	}

	/** A masked key with reveal and copy buttons. */
	public static function key( $key, $obscure = true, $icons = false ) {
		if ( $icons ) {
			self::key_icons( $key, $obscure );
			return;
		}
		$mask = str_repeat( '•', 8 ) . substr( $key, -4 );
		if ( ! $obscure ) {
			echo '<span class="kl-key"><code class="kl-code">' . esc_html( $key ) . '</code> <button type="button" class="kl-btn kl-btn--sm" data-kl-copy="' . esc_attr( $key ) . '" data-kl-copied="' . esc_attr__( 'Copied', 'keylion' ) . '">' . esc_html__( 'Copy', 'keylion' ) . '</button></span>';
			return;
		}
		echo '<span class="kl-key"><code class="kl-code kl-key__value kl-key__mask" data-shown="0" data-mask="' . esc_attr( $mask ) . '" data-key="' . esc_attr( $key ) . '">' . esc_html( $mask ) . '</code> ';
		echo '<button type="button" class="kl-btn kl-btn--sm" data-kl-reveal="1" data-kl-label-on="' . esc_attr__( 'Hide', 'keylion' ) . '" data-kl-label-off="' . esc_attr__( 'Show', 'keylion' ) . '" aria-pressed="false">' . esc_html__( 'Show', 'keylion' ) . '</button> ';
		echo '<button type="button" class="kl-btn kl-btn--sm" data-kl-copy="' . esc_attr( $key ) . '" data-kl-copied="' . esc_attr__( 'Copied', 'keylion' ) . '">' . esc_html__( 'Copy', 'keylion' ) . '</button></span>';
	}

	/** Inline SVG for the key buttons (stroke icons, inherit the text colour). */
	private static function icon( $name ) {
		$paths = array(
			'eye'     => '<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>',
			'eye-off' => '<path d="M17.94 17.94A10.07 10.07 0 0 1 12 19c-6.5 0-10-7-10-7a18.5 18.5 0 0 1 5.06-5.94M9.9 4.24A9.1 9.1 0 0 1 12 4c6.5 0 10 7 10 7a18.5 18.5 0 0 1-2.16 3.19M14.12 14.12a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/>',
			'copy'    => '<rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/>',
			'check'   => '<polyline points="20 6 9 17 4 12"/>',
		);
		return '<svg class="kl-i kl-i--' . esc_attr( $name ) . '" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $paths[ $name ] . '</svg>';
	}

	/** The key with icon buttons (show/hide and copy), each as tall as the key field. */
	private static function key_icons( $key, $obscure ) {
		$copy = '<button type="button" class="kl-btn kl-btn--icon" data-kl-copy="' . esc_attr( $key ) . '" data-kl-icon="1" data-kl-copied="' . esc_attr__( 'Copied', 'keylion' ) . '" aria-label="' . esc_attr__( 'Copy key', 'keylion' ) . '" title="' . esc_attr__( 'Copy key', 'keylion' ) . '">' . self::icon( 'copy' ) . self::icon( 'check' ) . '</button>';
		if ( ! $obscure ) {
			echo '<span class="kl-key"><code class="kl-code">' . esc_html( $key ) . '</code>' . $copy . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput
			return;
		}
		$mask = str_repeat( '•', 8 ) . substr( $key, -4 );
		echo '<span class="kl-key"><code class="kl-code kl-key__value kl-key__mask" data-shown="0" data-mask="' . esc_attr( $mask ) . '" data-key="' . esc_attr( $key ) . '">' . esc_html( $mask ) . '</code>';
		echo '<button type="button" class="kl-btn kl-btn--icon" data-kl-reveal="1" data-kl-icon="1" data-kl-label-on="' . esc_attr__( 'Hide key', 'keylion' ) . '" data-kl-label-off="' . esc_attr__( 'Show key', 'keylion' ) . '" aria-pressed="false" aria-label="' . esc_attr__( 'Show key', 'keylion' ) . '" title="' . esc_attr__( 'Show key', 'keylion' ) . '">' . self::icon( 'eye' ) . self::icon( 'eye-off' ) . '</button>'; // phpcs:ignore WordPress.Security.EscapeOutput
		echo $copy . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput
	}

	/* ------------------------------------------------------------ pagination */

	/** Page sizes offered by the footer menu. */
	public static function per_page_choices() {
		return array( 10, 25, 50, 100 );
	}

	/** Page size from the request (validated against the menu), or $default. */
	public static function per_page( $default = 20, $key = 'per_page' ) {
		$value = isset( $_GET[ $key ] ) ? absint( wp_unslash( $_GET[ $key ] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
		return in_array( $value, self::per_page_choices(), true ) ? $value : max( 1, (int) $default );
	}

	/** Current page number from the request, 1 or higher. */
	public static function page_number( $key = 'paged' ) {
		return isset( $_GET[ $key ] ) ? max( 1, absint( wp_unslash( $_GET[ $key ] ) ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification
	}

	/** Keeps a page number inside 1..last page. */
	public static function clamp_page( $page, $total, $per_page ) {
		$last = max( 1, (int) ceil( (int) $total / max( 1, (int) $per_page ) ) );
		return max( 1, min( (int) $page, $last ) );
	}

	/** One page of an in-memory list. */
	public static function slice( $items, $page, $per_page ) {
		return array_slice( array_values( (array) $items ), max( 0, ( (int) $page - 1 ) * (int) $per_page ), max( 1, (int) $per_page ) );
	}

	/**
	 * Card footer: "Show [n] per page", "x-y of N" and page buttons. Keeps every other query argument.
	 * Prints nothing while the list fits on the smallest page size.
	 *
	 * @param int   $total    Rows in the whole list.
	 * @param int   $page     Current page.
	 * @param int   $per_page Rows per page.
	 * @param array $args     page_key (default paged), size_key (default per_page).
	 */
	public static function pager( $total, $page, $per_page, $args = array() ) {
		$args    = wp_parse_args( $args, array( 'page_key' => 'paged', 'size_key' => 'per_page' ) );
		$total   = max( 0, (int) $total );
		$per     = max( 1, (int) $per_page );
		$choices = self::per_page_choices();
		if ( $total <= min( $choices ) ) {
			return;
		}
		$choices[] = $per;
		$choices   = array_values( array_unique( $choices ) );
		sort( $choices );
		$pages = (int) ceil( $total / $per );
		$page  = max( 1, min( (int) $page, $pages ) );
		$from  = ( $page - 1 ) * $per + 1;
		$to    = min( $total, $page * $per );

		$uri   = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		$base  = remove_query_arg( array( $args['page_key'], 'kl_notice', 'kl_error' ), $uri );
		$sizes = add_query_arg( $args['size_key'], '__KLPP__', remove_query_arg( array( $args['page_key'], $args['size_key'] ), $base ) );

		$chevron = static function ( $path ) {
			return '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="' . $path . '"/></svg>';
		};

		$menu = '<select class="kl-select" data-kl-perpage="' . esc_attr( $sizes ) . '" aria-label="' . esc_attr__( 'Rows per page', 'keylion' ) . '">';
		foreach ( $choices as $choice ) {
			$menu .= '<option value="' . (int) $choice . '"' . selected( $per, $choice, false ) . '>' . (int) $choice . '</option>';
		}
		$menu .= '</select>';

		echo '<div class="kl-card__footer kl-pager">';
		/* translators: %s: drop-down menu with the page size. */
		echo '<label class="kl-pager__size">' . sprintf( esc_html__( 'Show %s per page', 'keylion' ), $menu ) . '</label>'; // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<div class="kl-pager__nav"><span class="kl-pager__info">';
		/* translators: 1: first row on this page, 2: last row on this page, 3: total rows. */
		echo esc_html( sprintf( __( '%1$s–%2$s of %3$s', 'keylion' ), number_format_i18n( $from ), number_format_i18n( $to ), number_format_i18n( $total ) ) );
		echo '</span>';

		if ( $pages > 1 ) {
			echo '<nav class="kl-pager__pages" aria-label="' . esc_attr__( 'Pagination', 'keylion' ) . '">';
			if ( $page > 1 ) {
				echo '<a class="kl-pager__btn" rel="prev" aria-label="' . esc_attr__( 'Previous page', 'keylion' ) . '" href="' . esc_url( add_query_arg( $args['page_key'], $page - 1, $base ) ) . '">' . $chevron( 'M19 12H5m6-6-6 6 6 6' ) . '</a>'; // phpcs:ignore WordPress.Security.EscapeOutput
			} else {
				echo '<span class="kl-pager__btn is-disabled" aria-hidden="true">' . $chevron( 'M19 12H5m6-6-6 6 6 6' ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput
			}
			$shown = array();
			foreach ( array( 1, $page - 1, $page, $page + 1, $pages ) as $n ) {
				if ( $n >= 1 && $n <= $pages ) {
					$shown[ $n ] = $n;
				}
			}
			ksort( $shown );
			$last = 0;
			foreach ( $shown as $n ) {
				if ( $last && $n - $last > 1 ) {
					echo '<span class="kl-pager__gap" aria-hidden="true">&hellip;</span>';
				}
				if ( $n === $page ) {
					echo '<span class="kl-pager__btn is-active" aria-current="page">' . esc_html( number_format_i18n( $n ) ) . '</span>';
				} else {
					/* translators: %s: page number. */
					echo '<a class="kl-pager__btn" aria-label="' . esc_attr( sprintf( __( 'Page %s', 'keylion' ), number_format_i18n( $n ) ) ) . '" href="' . esc_url( add_query_arg( $args['page_key'], $n, $base ) ) . '">' . esc_html( number_format_i18n( $n ) ) . '</a>';
				}
				$last = $n;
			}
			if ( $page < $pages ) {
				echo '<a class="kl-pager__btn" rel="next" aria-label="' . esc_attr__( 'Next page', 'keylion' ) . '" href="' . esc_url( add_query_arg( $args['page_key'], $page + 1, $base ) ) . '">' . $chevron( 'M5 12h14m-6-6 6 6-6 6' ) . '</a>'; // phpcs:ignore WordPress.Security.EscapeOutput
			} else {
				echo '<span class="kl-pager__btn is-disabled" aria-hidden="true">' . $chevron( 'M5 12h14m-6-6 6 6-6 6' ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput
			}
			echo '</nav>';
		}
		echo '</div></div>';
	}

	/**
	 * Searchable multi-select: a dropdown with a search field on top; chosen items show as chips with an x.
	 * Every option posts its own hidden input (1 when chosen, 0 when not), so it works with the keys-as-ids
	 * format the toggles used. With 'targets' the chosen items also show or hide any [data-kl-ms-target="id"] block.
	 *
	 * @param string $label    Field label.
	 * @param array  $options  id => label.
	 * @param array  $selected Chosen ids.
	 * @param string $name_tpl Field name with one %d for the id, e.g. pass[%d][enabled].
	 * @param array  $args     add, search, none, empty, remove, desc, targets, depends.
	 */
	public static function multiselect( $label, $options, $selected, $name_tpl, $args = array() ) {
		$args     = wp_parse_args(
			$args,
			array(
				'add'     => __( 'Add', 'keylion' ),
				'search'  => __( 'Search...', 'keylion' ),
				'none'    => __( 'Nothing left to add.', 'keylion' ),
				'remove'  => __( 'Remove', 'keylion' ),
				'empty'   => '',
				'desc'    => '',
				'targets' => false,
			)
		);
		$selected = array_map( 'intval', (array) $selected );
		echo '<div class="kl-field kl-ms" data-kl-ms="1"' . ( $args['targets'] ? ' data-kl-ms-targets="1"' : '' ) . self::depends_attr( $args ) // phpcs:ignore WordPress.Security.EscapeOutput
			. ' data-remove="' . esc_attr( $args['remove'] ) . '" data-none="' . esc_attr( $args['none'] ) . '">';
		echo '<span class="kl-label">' . esc_html( $label ) . '</span>';
		echo '<div class="kl-ms__box"><ul class="kl-ms__chips"></ul>';
		echo '<button type="button" class="kl-btn kl-btn--sm kl-ms__add" aria-haspopup="listbox" aria-expanded="false">+ ' . esc_html( $args['add'] ) . '</button></div>';
		if ( $args['empty'] ) {
			echo '<p class="kl-desc kl-ms__empty" hidden>' . esc_html( $args['empty'] ) . '</p>';
		}
		echo '<div class="kl-ms__pop" hidden>';
		echo '<input type="search" class="kl-input kl-ms__search" placeholder="' . esc_attr( $args['search'] ) . '" aria-label="' . esc_attr( $args['search'] ) . '" autocomplete="off" />';
		echo '<ul class="kl-ms__list" role="listbox"></ul><p class="kl-ms__nomatch" hidden></p></div>';
		echo '<div class="kl-ms__data" hidden>';
		foreach ( $options as $id => $text ) {
			$on = in_array( (int) $id, $selected, true );
			echo '<span data-kl-ms-opt="' . (int) $id . '" data-label="' . esc_attr( $text ) . '">';
			echo '<input type="hidden" name="' . esc_attr( sprintf( $name_tpl, (int) $id ) ) . '" value="' . ( $on ? '1' : '0' ) . '" data-on="' . ( $on ? '1' : '0' ) . '" /></span>';
		}
		echo '</div>';
		if ( $args['desc'] ) {
			echo '<span class="kl-desc">' . esc_html( $args['desc'] ) . '</span>';
		}
		echo '</div>';
	}
}
