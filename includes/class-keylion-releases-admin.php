<?php
/**
 * Releases admin page: upload a zip, confirm the detected version, see history, roll back.
 *
 * @package KeyLion
 */

defined( 'ABSPATH' ) || exit;

class KeyLion_Releases_Admin {

	public static function boot() {
		add_filter( 'keylion_admin_pages', array( __CLASS__, 'register_page' ) );
		add_filter( 'keylion_notice_messages', array( __CLASS__, 'messages' ) );
		foreach ( array( 'release_upload', 'release_confirm', 'release_cancel', 'release_current', 'release_delete', 'release_wait' ) as $action ) {
			add_action( 'admin_post_keylion_' . $action, array( __CLASS__, 'handle_' . $action ) );
		}
	}

	public static function messages( $m ) {
		$m['release_added']   = __( 'Version published. It is now the current release.', 'keylion' );
		$m['release_stored']  = __( 'Version saved. It is not the current release, so customers keep getting the stable version.', 'keylion' );
		$m['release_current'] = __( 'That version is now the current release.', 'keylion' );
		$m['release_removed'] = __( 'Version removed.', 'keylion' );
		$m['release_cancel']  = __( 'Upload cancelled.', 'keylion' );
		$m['release_wait']    = __( 'Update check wait time saved.', 'keylion' );
		return $m;
	}

	public static function register_page( $pages ) {
		$pages['releases'] = array(
			'title' => __( 'Releases', 'keylion' ),
			'cb'    => array( __CLASS__, 'render_page' ),
			'order' => 40,
		);
		return $pages;
	}

	private static function products() {
		$out = array();
		foreach ( KeyLion_Products::managed() as $row ) {
			if ( 'archived' === $row['status'] || (int) $row['parent_id'] ) {
				continue;
			}
			$product = wc_get_product( $row['product_id'] );
			if ( $product ) {
				$out[ (int) $row['product_id'] ] = $product->get_name();
			}
		}
		return $out;
	}

	private static function back( $product_id, $args = array() ) {
		KeyLion_Admin::redirect( 'releases', array_merge( array( 'product_id' => (int) $product_id ), $args ) );
	}

	/* ------------------------------------------------------------------ page */

	public static function render_page() {
		$products = self::products();
		if ( ! $products ) {
			echo '<div class="kl-card">';
			KeyLion_UI::empty_state( __( 'Add a product first. Releases are uploaded per product.', 'keylion' ) );
			echo '</div>';
			return;
		}
		$product_id = isset( $_GET['product_id'] ) ? (int) $_GET['product_id'] : (int) key( $products ); // phpcs:ignore WordPress.Security.NonceVerification
		if ( ! isset( $products[ $product_id ] ) ) {
			$product_id = (int) key( $products );
		}
		$pending_token = isset( $_GET['pending'] ) ? sanitize_key( wp_unslash( $_GET['pending'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$pending       = $pending_token ? get_transient( 'keylion_pending_' . $pending_token ) : false;
		$current       = KeyLion_Releases::current_version( $product_id );

		echo '<div class="kl-toolbar"><form method="get" class="kl-inline"><input type="hidden" name="page" value="keylion-releases" />';
		echo '<label class="kl-label" for="kl-release-product" style="margin:0;white-space:nowrap">' . esc_html__( 'Select Product:', 'keylion' ) . '</label>';
		echo '<select class="kl-select" id="kl-release-product" name="product_id" onchange="this.form.submit()">';
		foreach ( $products as $id => $name ) {
			echo '<option value="' . (int) $id . '"' . selected( $product_id, $id, false ) . '>' . esc_html( $name ) . '</option>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '</select></form></div>';

		echo '<div class="kl-card"><h2 class="kl-card__title">' . esc_html__( 'Update check wait time', 'keylion' ) . '</h2>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		KeyLion_Admin::nonce_fields( 'release_wait' );
		echo '<input type="hidden" name="product_id" value="' . (int) $product_id . '" />';
		echo '<div class="kl-field"><label class="kl-label" for="kl-update-wait">' . esc_html__( 'Minutes between update checks', 'keylion' ) . '</label>';
		echo '<div class="kl-inline"><input class="kl-input kl-input--sm" type="number" id="kl-update-wait" name="update_wait" value="' . esc_attr( KeyLion_Releases::update_wait() ) . '" min="5" max="1440" step="1" required="required" />';
		echo '<button type="submit" class="kl-btn kl-btn--primary">' . esc_html__( 'Save', 'keylion' ) . '</button></div>';
		echo '<span class="kl-desc">' . esc_html__( 'How long a customer site waits before asking this store for the latest version again. From 5 to 1440 minutes (24 hours). It applies to every product. KeyLion Pro 0.1.09 and later follow it; older versions use their own built-in wait.', 'keylion' ) . '</span></div></form></div>';

		echo '<div class="kl-card"><h2 class="kl-card__title">' . esc_html__( 'Upload a new version', 'keylion' ) . '</h2>';
		echo '<form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		KeyLion_Admin::nonce_fields( 'release_upload' );
		echo '<input type="hidden" name="product_id" value="' . (int) $product_id . '" />';
		echo '<div class="kl-field"><label class="kl-label" for="kl-release-zip">' . esc_html__( 'Plugin or theme zip', 'keylion' ) . '</label>';
		echo '<div class="kl-filebox"><input type="file" id="kl-release-zip" name="release_zip" accept=".zip,application/zip" required />';
		echo '<button type="submit" class="kl-btn kl-btn--primary">' . esc_html__( 'Upload and review', 'keylion' ) . '</button></div>';
		/* translators: %s: maximum upload size. */
		echo '<span class="kl-desc">' . esc_html( sprintf( __( 'KeyLion reads the version and changelog from the file. Largest upload allowed here: %s.', 'keylion' ), size_format( wp_max_upload_size() ) ) ) . '</span></div>';
		echo '</form></div>';

		echo '<div class="kl-card kl-card--table"><h2 class="kl-card__title">' . esc_html__( 'Version history', 'keylion' ) . '</h2>';
		$history = KeyLion_Releases::history( $product_id );
		$total   = count( (array) $history );
		$per     = KeyLion_UI::per_page( 10 );
		$page    = KeyLion_UI::clamp_page( KeyLion_UI::page_number(), $total, $per );
		$history = KeyLion_UI::slice( $history, $page, $per );
		if ( ! $history ) {
			KeyLion_UI::empty_state( __( 'No versions uploaded yet.', 'keylion' ) );
		} else {
			echo '<div class="kl-table-wrap"><table class="kl-table"><thead><tr>';
			foreach ( array( __( 'Name', 'keylion' ), __( 'Version', 'keylion' ), __( 'Uploaded (UTC)', 'keylion' ), __( 'Size', 'keylion' ), __( 'Requires', 'keylion' ), '' ) as $heading ) {
				echo '<th>' . esc_html( $heading ) . '</th>';
			}
			echo '</tr></thead><tbody>';
			foreach ( $history as $row ) {
				$folder_name = KeyLion_Releases::folder_of( $row );
				echo '<tr><td>' . ( '' !== $folder_name ? '<code>' . esc_html( $folder_name ) . '</code>' : '&mdash;' ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput
				echo '<td><strong>' . esc_html( $row['version'] ) . '</strong> ' . ( $row['is_current'] ? KeyLion_UI::badge( 'active', __( 'Current', 'keylion' ) ) : '' ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput
				echo '<td>' . esc_html( $row['uploaded_at'] ) . '</td><td>' . esc_html( size_format( (int) $row['file_size'] ) ) . '</td>';
				echo '<td>' . esc_html( trim( ( $row['requires_wp'] ? 'WP ' . $row['requires_wp'] : '' ) . ' ' . ( $row['requires_php'] ? 'PHP ' . $row['requires_php'] : '' ) ) ) . '</td><td>';
				if ( ! $row['is_current'] ) {
					echo '<a class="kl-btn kl-btn--sm" data-kl-confirm="' . esc_attr__( 'Make this the current version? Sites will be offered it as their update.', 'keylion' ) . '" href="' . esc_url( KeyLion_Admin::action_url( 'release_current', array( 'id' => (int) $row['id'] ) ) ) . '">' . esc_html__( 'Roll back to this', 'keylion' ) . '</a> ';
				}
				if ( $row['is_current'] ) {
					$delete_note = $total > 1
						? __( 'Delete the current version and its file? The newest remaining version becomes current and sites will be offered it as their update.', 'keylion' )
						: __( 'Delete the only version and its file? Sites will be offered no update until you upload a new one.', 'keylion' );
				} else {
					$delete_note = __( 'Delete this version and its file?', 'keylion' );
				}
				echo '<a class="kl-btn kl-btn--sm kl-btn--danger" data-kl-confirm="' . esc_attr( $delete_note ) . '" href="' . esc_url( KeyLion_Admin::action_url( 'release_delete', array( 'id' => (int) $row['id'] ) ) ) . '">' . esc_html__( 'Delete', 'keylion' ) . '</a>';
				echo '</td></tr>';
			}
			echo '</tbody></table></div>';
			KeyLion_UI::pager( $total, $page, $per );
		}
		echo '</div>';

		if ( is_array( $pending ) && (int) $pending['product_id'] === $product_id ) {
			self::render_confirm( $pending_token, $pending, $current );
		}
	}

	private static function render_confirm( $token, $pending, $current ) {
		$info    = $pending['info'];
		$is_new  = ! $current || version_compare( $info['version'], $current['version'], '>' );
		KeyLion_UI::modal_start( 'kl-release-confirm', __( 'Publish this version?', 'keylion' ), true );
		echo '<table class="kl-table"><tbody>';
		echo '<tr><th>' . esc_html__( 'Detected name', 'keylion' ) . '</th><td>' . esc_html( $info['name'] ) . ' (' . esc_html( $info['type'] ) . ')</td></tr>';
		echo '<tr><th>' . esc_html__( 'Detected version', 'keylion' ) . '</th><td><strong>' . esc_html( $info['version'] ) . '</strong></td></tr>';
		echo '<tr><th>' . esc_html__( 'Current version', 'keylion' ) . '</th><td>' . ( $current ? esc_html( $current['version'] ) : '&mdash;' ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<tr><th>' . esc_html__( 'Size', 'keylion' ) . '</th><td>' . esc_html( size_format( (int) $info['size'] ) ) . '</td></tr></tbody></table>';
		if ( ! $is_new ) {
			KeyLion_UI::notice( esc_html__( 'This version is not higher than the current one. Sites will not see it as an update unless you publish it anyway and they are on an older version.', 'keylion' ), 'warn' );
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		KeyLion_Admin::nonce_fields( 'release_confirm' );
		echo '<input type="hidden" name="pending" value="' . esc_attr( $token ) . '" />';
		echo '<div class="kl-modal__actions"><button type="submit" class="kl-btn kl-btn--primary">' . esc_html__( 'Publish', 'keylion' ) . '</button>';
		echo '<a class="kl-btn" href="' . esc_url( KeyLion_Admin::action_url( 'release_cancel', array( 'pending' => $token ) ) ) . '">' . esc_html__( 'Cancel', 'keylion' ) . '</a></div></form>';
		KeyLion_UI::modal_end();
	}

	/* -------------------------------------------------------------- handlers */

	public static function handle_release_upload() {
		KeyLion_Admin::verify( 'release_upload' );
		$product_id = isset( $_POST['product_id'] ) ? (int) $_POST['product_id'] : 0;
		$fail       = static function ( $message ) use ( $product_id ) {
			self::back( $product_id, array( 'kl_error' => $message ) );
		};
		if ( ! KeyLion_Releases::ensure_storage() ) {
			$fail( __( 'The release folder could not be created.', 'keylion' ) );
		}
		$file = isset( $_FILES['release_zip'] ) ? $_FILES['release_zip'] : null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		if ( ! $file || ! empty( $file['error'] ) || empty( $file['tmp_name'] ) || ! is_uploaded_file( $file['tmp_name'] ) ) {
			$fail( __( 'The upload failed. Check the file size limit and try again.', 'keylion' ) );
		}
		$name = isset( $file['name'] ) ? sanitize_file_name( wp_unslash( $file['name'] ) ) : '';
		if ( '.zip' !== strtolower( substr( $name, -4 ) ) ) {
			$fail( __( 'Please choose a .zip file.', 'keylion' ) );
		}
		$token = strtolower( wp_generate_password( 20, false, false ) );
		$temp  = KeyLion_Releases::dir() . '/pending-' . $token . '.zip';
		if ( ! move_uploaded_file( $file['tmp_name'], $temp ) ) {
			$fail( __( 'The file could not be stored.', 'keylion' ) );
		}
		$info = KeyLion_Releases::inspect( $temp );
		if ( is_wp_error( $info ) ) {
			wp_delete_file( $temp );
			$fail( $info->get_error_message() );
		}
		$same = KeyLion_Releases::check_folder( $product_id, $info );
		if ( is_wp_error( $same ) ) {
			wp_delete_file( $temp );
			$fail( $same->get_error_message() );
		}
		set_transient( 'keylion_pending_' . $token, array( 'product_id' => $product_id, 'info' => $info, 'file' => $temp ), HOUR_IN_SECONDS );
		self::back( $product_id, array( 'pending' => $token ) );
	}

	private static function take_pending( $token ) {
		$token   = sanitize_key( $token );
		$pending = get_transient( 'keylion_pending_' . $token );
		delete_transient( 'keylion_pending_' . $token );
		return is_array( $pending ) ? $pending : null;
	}

	public static function handle_release_confirm() {
		KeyLion_Admin::verify( 'release_confirm' );
		$pending = self::take_pending( isset( $_POST['pending'] ) ? wp_unslash( $_POST['pending'] ) : '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		if ( ! $pending || ! is_file( $pending['file'] ) ) {
			KeyLion_Admin::redirect( 'releases', array( 'kl_error' => __( 'That upload expired. Please upload the file again.', 'keylion' ) ) );
		}
		$same = KeyLion_Releases::check_folder( $pending['product_id'], $pending['info'] );
		if ( is_wp_error( $same ) ) {
			wp_delete_file( $pending['file'] );
			self::back( $pending['product_id'], array( 'kl_error' => $same->get_error_message() ) );
		}
		$result = KeyLion_Releases::add( $pending['product_id'], $pending['file'], $pending['info'] );
		if ( is_wp_error( $result ) ) {
			self::back( $pending['product_id'], array( 'kl_error' => $result->get_error_message() ) );
		}
		$added = KeyLion_Releases::get( (int) $result );
		$kept = is_array( $added ) && empty( $added['is_current'] );
		self::back( $pending['product_id'], array( 'kl_notice' => $kept ? 'release_stored' : 'release_added' ) );
	}

	public static function handle_release_cancel() {
		KeyLion_Admin::verify( 'release_cancel' );
		$pending = self::take_pending( isset( $_GET['pending'] ) ? wp_unslash( $_GET['pending'] ) : '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		if ( $pending && is_file( $pending['file'] ) ) {
			wp_delete_file( $pending['file'] );
		}
		self::back( $pending ? $pending['product_id'] : 0, array( 'kl_notice' => 'release_cancel' ) );
	}

	public static function handle_release_wait() {
		KeyLion_Admin::verify( 'release_wait' );
		// phpcs:disable WordPress.Security.NonceVerification -- verified in KeyLion_Admin::verify() above.
		$minutes    = isset( $_POST['update_wait'] ) ? (int) $_POST['update_wait'] : 15;
		$product_id = isset( $_POST['product_id'] ) ? (int) $_POST['product_id'] : 0;
		// phpcs:enable
		update_option( 'keylion_update_wait', max( 5, min( 1440, $minutes ) ), false );
		self::back( $product_id, array( 'kl_notice' => 'release_wait' ) );
	}

	public static function handle_release_current() {
		KeyLion_Admin::verify( 'release_current' );
		$id  = isset( $_GET['id'] ) ? (int) $_GET['id'] : 0;
		$row = KeyLion_Releases::get( $id );
		KeyLion_Releases::make_current( $id );
		self::back( $row ? $row['product_id'] : 0, array( 'kl_notice' => 'release_current' ) );
	}

	public static function handle_release_delete() {
		KeyLion_Admin::verify( 'release_delete' );
		$id  = isset( $_GET['id'] ) ? (int) $_GET['id'] : 0;
		$row = KeyLion_Releases::get( $id );
		KeyLion_Releases::delete( $id );
		self::back( $row ? $row['product_id'] : 0, array( 'kl_notice' => 'release_removed' ) );
	}
}
