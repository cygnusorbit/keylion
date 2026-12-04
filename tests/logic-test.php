<?php
// Stand-alone logic test: php tests/logic-test.php  (stubs the few WordPress functions the pure logic needs)
define( 'ABSPATH', __DIR__ . '/' );
$GLOBALS['opts'] = array();
function apply_filters( $t, $v ) { return $v; }
function add_filter() {} function add_action() {}
function __( $s ) { return $s; } function esc_html__( $s ) { return $s; }
function wp_parse_args( $a, $d = array() ) { return array_merge( $d, (array) $a ); }
function wp_json_encode( $v ) { return json_encode( $v ); }
function wp_parse_url( $u ) { return parse_url( $u ); }
function get_option( $k, $d = false ) { return isset( $GLOBALS['opts'][ $k ] ) ? $GLOBALS['opts'][ $k ] : $d; }
function update_option( $k, $v ) { $GLOBALS['opts'][ $k ] = $v; return true; }
function add_option( $k, $v ) { $GLOBALS['opts'][ $k ] = $v; return true; }
function sanitize_text_field( $s ) { return trim( strip_tags( $s ) ); }
function wp_unslash( $v ) { return $v; }
function esc_url_raw( $s ) { return $s; }
const DAY_IN_SECONDS = 86400;
class WP_Error { public $c; function __construct( $c ) { $this->c = $c; } }
require __DIR__ . '/../includes/class-keylion-settings.php';
require __DIR__ . '/../includes/class-keylion-crypto.php';
require __DIR__ . '/../includes/class-keylion-generators.php';
require __DIR__ . '/../includes/class-keylion-licenses.php';
$fail = 0;
function t( $name, $ok ) { global $fail; echo ( $ok ? 'PASS ' : 'FAIL ' ) . $name . "\n"; if ( ! $ok ) { $fail++; } }

// Generators
$k = KeyLion_Generators::generate( array( 'prefix' => 'PRO' ) );
t( 'key shape', (bool) preg_match( '/^PRO-[A-Z2-9]{4}-[A-Z2-9]{4}-[A-Z2-9]{4}-[A-Z2-9]{4}$/', $k ) );
t( 'keys differ', KeyLion_Generators::generate() !== KeyLion_Generators::generate() );
t( 'clamps bad input', KeyLion_Generators::normalize( array( 'chunks' => 999, 'chunk_len' => 0, 'separator' => '<script>' ) )['chunks'] === 16 );
t( 'custom charset', (bool) preg_match( '/^[ab]{6}$/', KeyLion_Generators::generate( array( 'charset' => 'custom', 'custom' => 'ab', 'chunks' => 1, 'chunk_len' => 6, 'separator' => '' ) ) ) );

// URLs
t( 'normalize', KeyLion_Licenses::normalize_url( 'HTTPS://www.Example.com/blog/' ) === 'example.com/blog' );
t( 'normalize port', KeyLion_Licenses::normalize_url( 'http://example.com:8080' ) === 'example.com:8080' );
t( 'normalize bare', KeyLion_Licenses::normalize_url( 'example.com' ) === 'example.com' );
t( 'staging localhost', KeyLion_Licenses::is_staging_url( 'localhost:8888' ) );
t( 'staging .test', KeyLion_Licenses::is_staging_url( 'shop.test' ) );
t( 'staging private ip', KeyLion_Licenses::is_staging_url( '192.168.1.5' ) );
t( 'staging label', KeyLion_Licenses::is_staging_url( 'staging.example.com' ) );
t( 'staging dash', KeyLion_Licenses::is_staging_url( 'dev-shop.example.com' ) );
t( 'live not staging', ! KeyLion_Licenses::is_staging_url( 'example.com' ) );
t( 'live not staging 2', ! KeyLion_Licenses::is_staging_url( 'devon-shoes.com' ) );

// Expiry
t( 'lifetime', null === KeyLion_Licenses::expiry_for( array( 'length_type' => 'lifetime' ) ) );
$e = KeyLion_Licenses::expiry_for( array( 'length_type' => 'period', 'length_value' => 1, 'length_unit' => 'year' ), strtotime( '2026-01-31 00:00:00 UTC' ) );
t( 'one year', substr( $e, 0, 10 ) === '2027-01-31' );
t( 'fixed date', KeyLion_Licenses::expiry_for( array( 'length_type' => 'date', 'length_date' => '2030-05-01' ) ) === '2030-05-01 23:59:59' );
t( 'bad unit falls back', null !== KeyLion_Licenses::expiry_for( array( 'length_unit' => 'x; DROP' ) ) );

// Effective status
$past = gmdate( 'Y-m-d H:i:s', time() - 100 );
t( 'expired', KeyLion_Licenses::effective_status( array( 'status' => 'active', 'expires_at' => $past ) ) === 'expired' );
t( 'disabled wins', KeyLion_Licenses::effective_status( array( 'status' => 'disabled', 'expires_at' => null ) ) === 'disabled' );
t( 'lifetime active', KeyLion_Licenses::effective_status( array( 'status' => 'active', 'expires_at' => null ) ) === 'active' );
t( 'stale expired flag healed', KeyLion_Licenses::effective_status( array( 'status' => 'expired', 'expires_at' => gmdate( 'Y-m-d H:i:s', time() + 999 ) ) ) === 'inactive' );

// Crypto
$enc = KeyLion_Crypto::encrypt( 'ABCD-1234' );
t( 'encrypt roundtrip', KeyLion_Crypto::decrypt( $enc ) === 'ABCD-1234' );
t( 'encrypt not clear', false === strpos( $enc, 'ABCD' ) );
t( 'tamper fails', '' === KeyLion_Crypto::decrypt( substr( $enc, 0, -3 ) . 'AAA' ) );
t( 'hash stable', KeyLion_Crypto::hash_key( ' K ' ) === KeyLion_Crypto::hash_key( 'K' ) );
KeyLion_Crypto::ensure_keys();
t( 'has keys', KeyLion_Crypto::has_keys() );
$signed = KeyLion_Crypto::sign_response( array( 'ok' => true, 'nonce' => 'n1' ) );
$pub    = base64_decode( KeyLion_Crypto::public_key() );
t( 'signature verifies', sodium_crypto_sign_verify_detached( base64_decode( $signed['signature'] ), $signed['payload'], $pub ) );
t( 'tampered payload fails', ! sodium_crypto_sign_verify_detached( base64_decode( $signed['signature'] ), $signed['payload'] . ' ', $pub ) );

// Settings sanitize
$clean = KeyLion_Settings::sanitize( array( 'grace_days' => '9999', 'log_level' => 'nope', 'https_only' => '1' ) );
t( 'int clamped', 365 === $clean['grace_days'] );
t( 'select fallback', 'info' === $clean['log_level'] );
t( 'unchecked bool is 0', 0 === $clean['revoke_refund'] );

echo $fail ? "\n$fail FAILED\n" : "\nALL PASSED\n";
exit( $fail ? 1 : 0 );
