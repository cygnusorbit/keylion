<?php
/**
 * Releases: private storage for update zips, version records and signed download links.
 *
 * Versions belong to the main (parent) product, so every tier of a product shares one zip.
 *
 * @package KeyLion
 */

defined( 'ABSPATH' ) || exit;

class KeyLion_Releases {

	/** Add-ons check for this to know the release hooks (keylion_release_is_current, keylion_update_release) exist. */
	const FILTERS = 1;

	const LINK_TTL = 900; // A download link works for 15 minutes.

	public static function boot() {
		if ( is_admin() && KeyLion_Plugin::load_class( 'KeyLion_Releases_Admin' ) ) {
			KeyLion_Releases_Admin::boot();
		}
	}

	/* ---------------------------------------------------------------- storage */

	public static function dir() {
		$upload = wp_upload_dir( null, false );
		return trailingslashit( $upload['basedir'] ) . 'keylion-releases';
	}

	/** Create the folder with files that stop web servers listing or serving it. */
	public static function ensure_storage() {
		$dir = self::dir();
		if ( ! wp_mkdir_p( $dir ) ) {
			return false;
		}
		$files = array(
			'index.php'  => "<?php\n// Silence is golden.\n",
			'.htaccess'  => "# KeyLion: release files are only served by the plugin.\n<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nOrder allow,deny\nDeny from all\n</IfModule>\n",
			'web.config' => "<?xml version=\"1.0\"?>\n<configuration><system.webServer><authorization><deny users=\"*\" /></authorization></system.webServer></configuration>\n",
		);
		foreach ( $files as $name => $content ) {
			if ( ! file_exists( $dir . '/' . $name ) ) {
				file_put_contents( $dir . '/' . $name, $content ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			}
		}
		return true;
	}

	public static function storage_ready() {
		$dir = self::dir();
		return is_dir( $dir ) && is_writable( $dir ) && file_exists( $dir . '/.htaccess' ) && file_exists( $dir . '/index.php' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	}

	/* ---------------------------------------------------------------- records */

	/** Minutes a customer site waits before asking this store for the latest version again (set on the Releases page). */
	public static function update_wait() {
		return max( 5, min( 1440, (int) get_option( 'keylion_update_wait', 15 ) ) );
	}

	public static function current_version( $product_id ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . KeyLion_DB::t( 'versions' ) . ' WHERE product_id = %d AND is_current = 1 ORDER BY id DESC LIMIT 1', (int) $product_id ), ARRAY_A ); // phpcs:ignore WordPress.DB
		return $row ? $row : null;
	}

	public static function get( $id ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . KeyLion_DB::t( 'versions' ) . ' WHERE id = %d', (int) $id ), ARRAY_A ); // phpcs:ignore WordPress.DB
		return $row ? $row : null;
	}

	public static function history( $product_id ) {
		global $wpdb;
		return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . KeyLion_DB::t( 'versions' ) . ' WHERE product_id = %d ORDER BY id DESC', (int) $product_id ), ARRAY_A ); // phpcs:ignore WordPress.DB
	}

	public static function file_of( $row ) {
		return self::dir() . '/' . basename( $row['file_path'] );
	}

	/** The single top folder inside a stored release zip, or '' when the zip has none or several. */
	public static function folder_of( $row ) {
		$file = self::file_of( $row );
		if ( ! is_file( $file ) || ! class_exists( 'ZipArchive' ) ) {
			return '';
		}
		$zip = new ZipArchive();
		if ( true !== $zip->open( $file ) ) {
			return '';
		}
		$folders    = array();
		$root_files = false;
		for ( $i = 0; $i < $zip->numFiles; $i++ ) {
			$name    = (string) $zip->getNameIndex( $i );
			$trimmed = trim( $name, '/' );
			if ( '' === $trimmed || 0 === strpos( $trimmed, '__MACOSX' ) ) {
				continue;
			}
			$slash = strpos( $trimmed, '/' );
			if ( false !== $slash ) {
				$folders[ substr( $trimmed, 0, $slash ) ] = true;
			} elseif ( '/' === substr( $name, -1 ) ) {
				$folders[ $trimmed ] = true;
			} else {
				$root_files = true;
				break;
			}
		}
		$zip->close();
		return ( ! $root_files && 1 === count( $folders ) ) ? sanitize_text_field( (string) key( $folders ) ) : '';
	}

	/**
	 * The folder name every zip of this product must use: the product's plugin path or theme folder
	 * when it is set, otherwise the folder of the version already published. '' means nothing to compare yet.
	 */
	public static function expected_folder( $product_id ) {
		$settings = KeyLion_Products::get_settings( $product_id );
		$slug     = isset( $settings['software_slug'] ) ? trim( (string) $settings['software_slug'], '/' ) : '';
		if ( '' !== $slug ) {
			$slash = strpos( $slug, '/' );
			if ( false !== $slash ) {
				return substr( $slug, 0, $slash );
			}
			if ( '.php' !== strtolower( substr( $slug, -4 ) ) ) {
				return $slug; // A theme folder.
			}
		}
		$current = self::current_version( $product_id );
		if ( $current && is_file( self::file_of( $current ) ) ) {
			$info = self::inspect( self::file_of( $current ) );
			if ( ! is_wp_error( $info ) ) {
				return (string) $info['folder'];
			}
		}
		return '';
	}

	/** A zip whose folder differs from the product's earlier releases would install as a second, different plugin. */
	public static function check_folder( $product_id, $info ) {
		$expected = self::expected_folder( $product_id );
		$folder   = isset( $info['folder'] ) ? (string) $info['folder'] : '';
		if ( '' === $expected || $expected === $folder ) {
			return true;
		}
		return new WP_Error(
			'wrong_folder',
			sprintf(
				/* translators: 1: folder in the uploaded zip, 2: folder this product uses */
				__( 'Not published: the zip folder is "%1$s" but this product uses "%2$s". Upload the right plugin zip.', 'keylion' ),
				'' !== $folder ? $folder : __( '(none)', 'keylion' ),
				$expected
			)
		);
	}

	/**
	 * Read version details from a zip: plugin or theme header, and readme.txt for the rest.
	 *
	 * @return array|WP_Error version, name, requires_wp, requires_php, tested_wp, changelog, type, size, checksum.
	 */
	public static function inspect( $zip_path ) {
		if ( ! class_exists( 'ZipArchive' ) ) {
			return new WP_Error( 'no_zip', __( 'This server cannot read zip files (the PHP zip extension is missing).', 'keylion' ) );
		}
		$zip = new ZipArchive();
		if ( true !== $zip->open( $zip_path ) ) {
			return new WP_Error( 'bad_zip', __( 'That file is not a valid zip.', 'keylion' ) );
		}
		$info = array(
			'type' => '', 'name' => '', 'version' => '', 'requires_wp' => '', 'requires_php' => '', 'tested_wp' => '', 'changelog' => '', 'folder' => '',
		);
		$folders    = array();
		$root_files = false;
		$readme = '';
		for ( $i = 0; $i < $zip->numFiles; $i++ ) {
			$name = (string) $zip->getNameIndex( $i );
			if ( false !== strpos( $name, '..' ) || 0 === strpos( $name, '/' ) || false !== strpos( $name, '\\' ) ) {
				$zip->close();
				return new WP_Error( 'unsafe_zip', __( 'The zip contains unsafe file paths.', 'keylion' ) );
			}
			$trimmed = trim( $name, '/' );
			if ( '' !== $trimmed && 0 !== strpos( $trimmed, '__MACOSX' ) ) {
				$slash = strpos( $trimmed, '/' );
				if ( false !== $slash ) {
					$folders[ substr( $trimmed, 0, $slash ) ] = true;
				} elseif ( '/' === substr( $name, -1 ) ) {
					$folders[ $trimmed ] = true;
				} else {
					$root_files = true;
				}
			}
			if ( substr_count( trim( $name, '/' ), '/' ) > 1 ) {
				continue; // Only the top folder is read.
			}
			$base = strtolower( basename( $name ) );
			if ( '' === $info['type'] && '.php' === substr( $base, -4 ) ) {
				$head = (string) $zip->getFromIndex( $i, 8192 );
				if ( preg_match( '/^[ \t\/*#@]*Plugin Name:\s*(.+)$/mi', $head, $n ) ) {
					$info['type'] = 'plugin';
					$info['name'] = trim( $n[1] );
					$info       = array_merge( $info, self::headers( $head ) );
				}
			} elseif ( 'style.css' === $base && '' === $info['type'] ) {
				$head = (string) $zip->getFromIndex( $i, 8192 );
				if ( preg_match( '/^[ \t\/*#@]*Theme Name:\s*(.+)$/mi', $head, $n ) ) {
					$info['type'] = 'theme';
					$info['name'] = trim( $n[1] );
					$info       = array_merge( $info, self::headers( $head ) );
				}
			} elseif ( 'readme.txt' === $base ) {
				$readme = (string) $zip->getFromIndex( $i, 65536 );
			}
		}
		$zip->close();
		$info['folder'] = ( ! $root_files && 1 === count( $folders ) ) ? sanitize_text_field( (string) key( $folders ) ) : '';

		if ( '' === $info['version'] ) {
			return new WP_Error( 'no_version', __( 'No plugin or theme header with a Version was found in the zip.', 'keylion' ) );
		}
		if ( '' !== $readme ) {
			foreach ( array( 'requires_wp' => 'Requires at least', 'requires_php' => 'Requires PHP', 'tested_wp' => 'Tested up to' ) as $field => $label ) {
				if ( '' === $info[ $field ] && preg_match( '/^' . $label . ':\s*([0-9.]+)/mi', $readme, $m ) ) {
					$info[ $field ] = $m[1];
				}
			}
			if ( preg_match( '/==\s*Changelog\s*==(.*?)(?:\n==[^=]|\z)/is', $readme, $m ) ) {
				$info['changelog'] = substr( trim( $m[1] ), 0, 6000 );
			}
		}
		$info['size']     = (int) filesize( $zip_path );
		$info['checksum'] = hash_file( 'sha256', $zip_path );
		return $info;
	}

	private static function headers( $head ) {
		$out = array();
		$map = array( 'version' => 'Version', 'requires_wp' => 'Requires at least', 'requires_php' => 'Requires PHP', 'tested_wp' => 'Tested up to' );
		foreach ( $map as $field => $label ) {
			if ( preg_match( '/^[ \t\/*#@]*' . $label . ':\s*([0-9A-Za-z.\-+]+)/mi', $head, $m ) ) {
				$out[ $field ] = substr( $m[1], 0, 16 );
			}
		}
		return $out;
	}

	/** Store an inspected zip as a new version and make it the current one. */
	public static function add( $product_id, $zip_path, $info ) {
		global $wpdb;
		self::ensure_storage();
		$stored = (int) $product_id . '-' . sanitize_file_name( $info['version'] ) . '-' . wp_generate_password( 16, false, false ) . '.zip';
		if ( ! @rename( $zip_path, self::dir() . '/' . $stored ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
			return new WP_Error( 'move_failed', __( 'The file could not be saved to the release folder.', 'keylion' ) );
		}
		$table = KeyLion_DB::t( 'versions' );
		// A pre-release can ask not to become the version everyone is offered (the Betas add-on does).
		$make_current = apply_filters( 'keylion_release_is_current', true, $info, (int) $product_id ) ? 1 : 0;
		if ( $make_current ) {
			$wpdb->update( $table, array( 'is_current' => 0 ), array( 'product_id' => (int) $product_id ) ); // phpcs:ignore WordPress.DB
		}
		$wpdb->insert( // phpcs:ignore WordPress.DB
			$table,
			array(
				'product_id'   => (int) $product_id,
				'version'      => substr( $info['version'], 0, 32 ),
				'file_path'    => $stored,
				'file_size'    => (int) $info['size'],
				'checksum'     => $info['checksum'],
				'changelog'    => (string) $info['changelog'],
				'requires_wp'  => $info['requires_wp'],
				'requires_php' => $info['requires_php'],
				'tested_wp'    => $info['tested_wp'],
				'uploaded_by'  => get_current_user_id(),
				'uploaded_at'  => KeyLion_DB::now(),
				'is_current'   => $make_current,
			)
		);
		$id = (int) $wpdb->insert_id;
		KeyLion_Logger::log( 'info', 'release', 'Version published: ' . $info['version'], array( 'product_id' => (int) $product_id ) );
		do_action( 'keylion_release_published', $id, (int) $product_id );
		return $id;
	}

	public static function make_current( $version_id ) {
		global $wpdb;
		$row = self::get( $version_id );
		if ( ! $row ) {
			return false;
		}
		$table = KeyLion_DB::t( 'versions' );
		$wpdb->update( $table, array( 'is_current' => 0 ), array( 'product_id' => (int) $row['product_id'] ) ); // phpcs:ignore WordPress.DB
		$wpdb->update( $table, array( 'is_current' => 1 ), array( 'id' => (int) $row['id'] ) ); // phpcs:ignore WordPress.DB
		KeyLion_Logger::log( 'info', 'release', 'Current version set: ' . $row['version'], array( 'product_id' => (int) $row['product_id'] ) );
		do_action( 'keylion_release_current', (int) $row['id'], (int) $row['product_id'] );
		return true;
	}

	public static function delete( $version_id ) {
		global $wpdb;
		$row = self::get( $version_id );
		if ( ! $row ) {
			return false;
		}
		$file = self::file_of( $row );
		if ( is_file( $file ) ) {
			wp_delete_file( $file );
		}
		$table = KeyLion_DB::t( 'versions' );
		$wpdb->delete( $table, array( 'id' => (int) $row['id'] ), array( '%d' ) ); // phpcs:ignore WordPress.DB
		KeyLion_Logger::log( 'info', 'release', 'Version deleted: ' . $row['version'], array( 'product_id' => (int) $row['product_id'] ) );
		do_action( 'keylion_release_deleted', (int) $row['id'], (int) $row['product_id'] );
		if ( $row['is_current'] ) {
			// The newest remaining version takes over, so sites are never offered a deleted release.
			$next = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . $table . ' WHERE product_id = %d ORDER BY id DESC LIMIT 1', (int) $row['product_id'] ) ); // phpcs:ignore WordPress.DB
			if ( $next ) {
				self::make_current( $next );
			}
		}
		return true;
	}

	/* -------------------------------------------------------------- downloads */

	/** Whether this license may receive this version. */
	public static function may_download( $license, $version ) {
		return (bool) apply_filters( 'keylion_may_download', self::may_download_base( $license, $version ), $license, $version );
	}

	private static function may_download_base( $license, $version ) {
		$status = KeyLion_Licenses::effective_status( $license );
		if ( in_array( $status, array( 'inactive', 'active' ), true ) ) {
			return true;
		}
		if ( 'expired' === $status && KeyLion_Settings::on( 'downloads_after_expiry' ) && ! empty( $license['expires_at'] ) ) {
			// Only versions released while the license was in date.
			return strtotime( $version['uploaded_at'] . ' UTC' ) <= strtotime( $license['expires_at'] . ' UTC' );
		}
		return false;
	}

	private static function b64( $data ) {
		return rtrim( strtr( base64_encode( $data ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
	}

	private static function sign( $payload ) {
		return self::b64( hash_hmac( 'sha256', 'dl|' . $payload, KeyLion_Crypto::secret(), true ) );
	}

	/** A link that works once per request window, for one version, one key and one site. */
	public static function download_url( $version, $license, $activation ) {
		$payload = self::b64(
			wp_json_encode(
				array(
					'v' => (int) $version['id'],
					'l' => (int) $license['id'],
					'a' => (int) $activation['id'],
					's' => md5( $activation['site_url'] ),
					'e' => time() + self::LINK_TTL,
				)
			)
		);
		return add_query_arg(
			array(
				'token'    => $payload . '.' . self::sign( $payload ),
				'site_url' => rawurlencode( $activation['site_url'] ),
			),
			rest_url( KeyLion_Rest::NS . '/download' )
		);
	}

	/**
	 * Check a link and stream the file. Exits after a successful download.
	 *
	 * @return WP_Error Only returned when the download was refused.
	 */
	public static function serve( $token, $site ) {
		$deny = static function ( $code, $message ) {
			return new WP_Error( $code, $message, array( 'status' => 403 ) );
		};
		$parts = explode( '.', (string) $token );
		if ( 2 !== count( $parts ) || ! hash_equals( self::sign( $parts[0] ), $parts[1] ) ) {
			return $deny( 'bad_link', __( 'This download link is not valid.', 'keylion' ) );
		}
		$data = json_decode( (string) base64_decode( strtr( $parts[0], '-_', '+/' ) ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
		if ( ! is_array( $data ) || empty( $data['e'] ) || $data['e'] < time() ) {
			return $deny( 'link_expired', __( 'This download link has expired. Check for updates again.', 'keylion' ) );
		}
		if ( ! hash_equals( (string) $data['s'], md5( (string) $site ) ) ) {
			return $deny( 'wrong_site', __( 'This download link was made for a different site.', 'keylion' ) );
		}
		$license    = KeyLion_Licenses::get( $data['l'] );
		$activation = KeyLion_Licenses::activation( $data['a'] );
		$version    = self::get( $data['v'] );
		if ( ! $license || ! $activation || ! $version || 'active' !== $activation['status'] || (int) $activation['license_id'] !== (int) $license['id'] ) {
			return $deny( 'gone', __( 'This download is no longer available.', 'keylion' ) );
		}
		if ( ! self::may_download( $license, $version ) ) {
			return $deny( 'not_allowed', __( 'Your license does not include this download.', 'keylion' ) );
		}
		$file = self::file_of( $version );
		if ( ! is_file( $file ) ) {
			KeyLion_Logger::log( 'error', 'release', 'Release file is missing', array( 'version' => $version['version'] ), $license['id'], 'download' );
			return $deny( 'missing_file', __( 'The file could not be found.', 'keylion' ) );
		}
		KeyLion_Logger::log( 'info', 'api', 'download ' . $version['version'], array( 'site' => $activation['site_url'] ), $license['id'], 'download' );
		do_action( 'keylion_download_served', $license, $version, $activation );
		return self::send( $version, $license );
	}

	/**
	 * Stream a release zip to the browser and exit. Returns a WP_Error only when the file is missing.
	 *
	 * @param array $version Version row.
	 * @param array $license License row.
	 * @return WP_Error
	 */
	public static function send( $version, $license ) {
		$file = self::file_of( $version );
		if ( ! is_file( $file ) ) {
			KeyLion_Logger::log( 'error', 'release', 'Release file is missing', array( 'version' => $version['version'] ), $license['id'], 'download' );
			return new WP_Error( 'missing_file', __( 'The file could not be found.', 'keylion' ), array( 'status' => 404 ) );
		}
		while ( ob_get_level() ) {
			ob_end_clean();
		}
		nocache_headers();
		header( 'Content-Type: application/zip' );
		header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( 'update-' . $version['version'] . '.zip' ) . '"' );
		header( 'Content-Length: ' . (int) filesize( $file ) );
		header( 'X-Content-Type-Options: nosniff' );
		readfile( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		exit;
	}
}
