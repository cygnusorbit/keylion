<?php
/**
 * Keys at rest and signed responses.
 *
 * Keys are stored encrypted (libsodium secretbox) plus a keyed hash for lookups, so a leaked
 * database does not reveal the license keys. Responses are signed with an Ed25519 key pair:
 * the private key lives in wp-config.php (KEYLION_SIGNING_KEY) when set, otherwise encrypted in
 * the database; the public key ships inside the client SDK.
 *
 * Optional wp-config.php constants:
 *   define( 'KEYLION_SECRET', 'long random string' );
 *   define( 'KEYLION_SIGNING_KEY', 'base64 Ed25519 secret key' );
 *
 * @package KeyLion
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class KeyLion_Crypto {

	public static function boot() {
		if ( function_exists( 'sodium_crypto_sign_keypair' ) && ! self::has_keys() ) {
			self::ensure_keys();
		}
	}

	/** Master secret for encryption and key hashing. */
	public static function secret() {
		if ( defined( 'KEYLION_SECRET' ) && KEYLION_SECRET ) {
			return (string) KEYLION_SECRET;
		}
		$secret = get_option( 'keylion_secret' );
		if ( ! $secret ) {
			$secret = bin2hex( random_bytes( 32 ) );
			add_option( 'keylion_secret', $secret, '', 'no' );
		}
		return (string) $secret;
	}

	private static function box_key() {
		return sodium_crypto_generichash( 'keylion-box|' . self::secret(), '', SODIUM_CRYPTO_SECRETBOX_KEYBYTES );
	}

	public static function encrypt( $plain ) {
		$nonce  = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		$cipher = sodium_crypto_secretbox( (string) $plain, $nonce, self::box_key() );
		return 'v1:' . base64_encode( $nonce . $cipher );
	}

	public static function decrypt( $stored ) {
		$stored = (string) $stored;
		if ( 0 !== strpos( $stored, 'v1:' ) ) {
			return '';
		}
		$raw = base64_decode( substr( $stored, 3 ), true );
		if ( false === $raw || strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
			return '';
		}
		$nonce  = substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		$cipher = substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		$plain  = sodium_crypto_secretbox_open( $cipher, $nonce, self::box_key() );
		return false === $plain ? '' : $plain;
	}

	/** Keyed hash used to look a key up without storing it in clear text. */
	public static function hash_key( $key ) {
		return hash_hmac( 'sha256', trim( (string) $key ), self::secret() );
	}

	/** A random URL-safe token. */
	public static function token( $bytes = 20 ) {
		return bin2hex( random_bytes( $bytes ) );
	}

	public static function hash_token( $token ) {
		return hash_hmac( 'sha256', (string) $token, self::secret() );
	}

	/** Create the signing key pair once. */
	public static function ensure_keys() {
		if ( ! function_exists( 'sodium_crypto_sign_keypair' ) ) {
			return false;
		}
		if ( self::has_keys() ) {
			return true;
		}
		$pair = sodium_crypto_sign_keypair();
		update_option( 'keylion_sign_secret', self::encrypt( sodium_crypto_sign_secretkey( $pair ) ), false );
		update_option( 'keylion_sign_public', base64_encode( sodium_crypto_sign_publickey( $pair ) ), false );
		return true;
	}

	public static function has_keys() {
		if ( defined( 'KEYLION_SIGNING_KEY' ) && KEYLION_SIGNING_KEY ) {
			return true;
		}
		return (bool) get_option( 'keylion_sign_secret' );
	}

	private static function secret_key() {
		if ( defined( 'KEYLION_SIGNING_KEY' ) && KEYLION_SIGNING_KEY ) {
			$raw = base64_decode( (string) KEYLION_SIGNING_KEY, true );
			return false === $raw ? '' : $raw;
		}
		return self::decrypt( get_option( 'keylion_sign_secret' ) );
	}

	/** Public key, base64. Paste this into the client SDK settings. */
	public static function public_key() {
		$secret = self::secret_key();
		if ( strlen( $secret ) === SODIUM_CRYPTO_SIGN_SECRETKEYBYTES ) {
			return base64_encode( sodium_crypto_sign_publickey_from_secretkey( $secret ) );
		}
		return (string) get_option( 'keylion_sign_public', '' );
	}

	/** Detached signature (base64) of an exact string. */
	public static function sign( $message ) {
		$secret = self::secret_key();
		if ( strlen( $secret ) !== SODIUM_CRYPTO_SIGN_SECRETKEYBYTES ) {
			return '';
		}
		return base64_encode( sodium_crypto_sign_detached( (string) $message, $secret ) );
	}

	/**
	 * Wrap response data: the data is encoded once to a JSON string and that exact string is signed,
	 * so the client verifies the bytes it received and never has to rebuild the JSON.
	 *
	 * @param array $data Response fields.
	 * @return array Either the data unchanged (signing off) or payload and signature.
	 */
	public static function sign_response( array $data ) {
		if ( ! KeyLion_Settings::on( 'sign_responses' ) || ! self::has_keys() ) {
			return $data;
		}
		$data['signed_at'] = time();
		$payload           = wp_json_encode( $data );
		return array(
			'payload'   => $payload,
			'signature' => self::sign( $payload ),
		);
	}
}
