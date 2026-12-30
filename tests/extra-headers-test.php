<?php
/**
 * The **extra headers** setting — issue #228, ADR 0045: its rules, its
 * encryption, the move of basic-auth credentials out of the domain, what is
 * sent, what is refused and what is redacted.
 *
 * Reachable by stubbing a handful of WordPress functions, so it is a standalone
 * script rather than a PHPUnit test — see `docs/adr/0008-two-testing-idioms.md`.
 * The option functions apply a registered callback the way core's do, the
 * second pass of `update_option()` through `add_option()` included (#21989), and
 * answer `pre_option_` the way core does.
 *
 * The constant is defined half way through, and a constant cannot be undefined:
 * everything about the salts alone comes before it.
 *
 * Run with `npm run test:php`, or `php tests/extra-headers-test.php`.
 */

if ( 'cli' !== PHP_SAPI ) die( 'This file must be run from the command line.' );

define( 'ABSPATH', __DIR__ . '/' );
define( 'NJR_VERSION', '2.1.1' );
define( 'MINUTE_IN_SECONDS', 60 );

$GLOBALS['options']    = [];
$GLOBALS['sanitizers'] = [];
$GLOBALS['errors']     = [];
$GLOBALS['pre']        = [];
$GLOBALS['salt']       = 'fixture-salt';
$GLOBALS['salt_fails'] = false;
$GLOBALS['posts']      = [];
$GLOBALS['responses']  = [];

// WordPress stubs
// ====

function add_action( ...$args ) {}
function add_filter( ...$args ) {}
function apply_filters( $name, $value, ...$args ) { return $value; }
function __( $text, $domain = null ) { return $text; }
function _e( $text, $domain = null ) { echo $text; }
function esc_html( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES ); }
function esc_attr( $text ) { return esc_html( $text ); }
function esc_url( $url ) { return $url; }
function esc_html__( $text ) { return esc_html( $text ); }
function esc_attr__( $text ) { return esc_html( $text ); }
function wp_unslash( $value ) { return $value; }
function current_user_can( $capability ) { return true; }
function admin_url( $path ) { return "https://wp.test/wp-admin/$path"; }
function maybe_unserialize( $value ) { return unserialize( $value ); }
function wp_parse_url( $url, $component = -1 ) { return parse_url( $url, $component ); }
function untrailingslashit( $string ) { return rtrim( $string, '/\\' ); }
function wp_json_encode( $data ) { return json_encode( $data ); }
function get_current_blog_id() { return 1; }
// What else `migrate_db()` looks at: no legacy log, no legacy queue.
function wp_upload_dir() { return [ 'basedir' => '/nonexistent' ]; }
function trailingslashit( $string ) { return rtrim( $string, '/' ) . '/'; }
function wp_next_scheduled( $hook ) { return false; }

function wp_salt( $scheme = 'auth' ) {
	if ( $GLOBALS['salt_fails'] ) throw new RuntimeException( 'no salt' );

	return $GLOBALS['salt'];
}

function register_setting( $group, $name, $args = [] ) {
	$GLOBALS['sanitizers'][ $name ] = $args['sanitize_callback'];
}

function sanitize_option( $name, $value ) {
	$callback = $GLOBALS['sanitizers'][ $name ] ?? null;

	return $callback ? call_user_func( $callback, $value ) : $value;
}

function get_option( $name, $default = false ) {
	if ( array_key_exists( $name, $GLOBALS['pre'] ) ) return $GLOBALS['pre'][ $name ];

	return array_key_exists( $name, $GLOBALS['options'] ) ? $GLOBALS['options'][ $name ] : $default;
}

function add_option( $name, $value = '' ) {
	$value = sanitize_option( $name, $value );
	if ( array_key_exists( $name, $GLOBALS['options'] ) ) return false;

	$GLOBALS['options'][ $name ] = $value;
	return true;
}

function update_option( $name, $value, $autoload = null ) {
	$value = sanitize_option( $name, $value );
	$old   = get_option( $name );

	if ( $value === $old ) return false;
	if ( false === $old ) return add_option( $name, $value );

	$GLOBALS['options'][ $name ] = $value;
	return true;
}

function delete_option( $name ) { unset( $GLOBALS['options'][ $name ] ); return true; }

function add_settings_error( $setting, $code, $message, $type = 'error' ) {
	$GLOBALS['errors'][] = [ $setting, $code, $message, $type ];
}

function get_settings_errors( $setting = '' ) {
	return array_values( array_filter( $GLOBALS['errors'], function ( $e ) use ( $setting ) { return '' === $setting || $e[0] === $setting; } ) );
}

function wp_remote_post( $url, $args = [] ) {
	$GLOBALS['posts'][] = [ $url, $args['headers'] ];
	$response = array_shift( $GLOBALS['responses'] );

	return $response ?? [ 'response' => [ 'code' => 200 ] ];
}

function wp_remote_retrieve_response_code( $response ) { return $response['response']['code'] ?? ''; }
function wp_remote_retrieve_header( $response, $name ) { return $response['headers'][ $name ] ?? ''; }
function is_wp_error( $thing ) { return $thing instanceof WP_Error; }

class WP_Error {
	private $code;
	private $message;

	public function __construct( $code = '', $message = '' ) {
		$this->code    = $code;
		$this->message = $message;
	}

	public function get_error_code() { return $this->code; }
	public function get_error_message() { return $this->message; }
}

/** The one query the plugin makes past the filters: an option's row. */
class NJR_Wpdb {
	public $options = 'wp_options';

	public $prefix = 'wp_';

	public function prepare( $query, $name ) { return $name; }
	public function esc_like( $text ) { return $text; }
	public function get_var( $query ) { return null; }

	public function get_row( $name ) {
		return array_key_exists( $name, $GLOBALS['options'] )
			? (object) [ 'option_value' => serialize( $GLOBALS['options'][ $name ] ) ]
			: null;
	}
}
$GLOBALS['wpdb'] = new NJR_Wpdb();

class NextJsRevalidate {
	public $settings;
	public $pendingChanges;

	private static $instance;

	public static function init() {
		if ( ! isset( self::$instance ) ) {
			self::$instance                 = new static();
			self::$instance->settings       = new NextJsRevalidate\Settings();
			self::$instance->pendingChanges = new NextJsRevalidate\PendingChanges();
		}

		return self::$instance;
	}
}

// The subject
// ====

foreach ( [ 'Interfaces/Hookable', 'Abstracts/Base', 'ExtraHeaders', 'Settings', 'Traits/FrontEndRequest', 'Change', 'Logger', 'FailureWindow', 'PendingChanges' ] as $file ) {
	// BlockEditorScreen is used by FailureWindow, which only needs loading.
	if ( 'FailureWindow' === $file ) require_once __DIR__ . '/../include/Traits/BlockEditorScreen.php';
	require_once __DIR__ . "/../include/$file.php";
}

use NextJsRevalidate\Change;
use NextJsRevalidate\ExtraHeaders;
use NextJsRevalidate\Settings;

const HEADERS = Settings::SETTINGS_EXTRA_HEADERS_NAME;
const DOMAIN  = Settings::SETTINGS_DOMAIN_NAME;
const SECRET  = Settings::SETTINGS_SECRET_NAME;

$app      = NextJsRevalidate::init();
$settings = $app->settings;
$settings->register_settings();

// The harness
// ====

$failures = 0;

function check( $condition, $description ) {
	global $failures;

	if ( ! $condition ) $failures++;
	printf( "%s — %s\n", $condition ? 'ok  ' : 'FAIL', $description );
}

function site( array $options = [] ) {
	$GLOBALS['options']   = $options + [ DOMAIN => 'https://front-end.test', SECRET => 's3cret' ];
	$GLOBALS['errors']    = [];
	$GLOBALS['pre']       = [];
	$GLOBALS['posts']     = [];
	$GLOBALS['responses'] = [];
	$_POST                = [];
}

/** A save of the settings form's rows, as `options.php` makes it. */
function form( array $rows ) {
	$GLOBALS['errors'] = [];
	$posted            = [ ':rows' => $rows ];
	update_option( HEADERS, $posted );
}

function add_row( $name, $value ) { return [ 'name' => $name, 'value' => $value ]; }
function old_row( $name, $value = '' ) { return [ 'original' => $name, 'value' => $value ]; }

function read() { return NextJsRevalidate::init()->settings->extra_headers; }

/** Whether any stored option holds a string in clear. */
function stored_holds( $needle ) { return false !== strpos( serialize( $GLOBALS['options'] ), $needle ); }

function probe() { return NextJsRevalidate::init()->pendingChanges->deliver_probe( Change::path( '/' ) ); }

function deliver() {
	$pending = NextJsRevalidate::init()->pendingChanges;
	$pending->report( Change::path( '/' ) );
	$pending->deliver();
}

const BEARER = [ 'Authorization' => 'Bearer s3cret', 'Content-Type' => 'application/json' ];

// Saving
// ====

site();
form( [ add_row( 'x-vercel-protection-bypass', 'bypass-t0ken' ) ] );
check( [ 'x-vercel-protection-bypass' => 'bypass-t0ken' ] === read(), 'a first save, through the callback twice, stores a value that decrypts to what was typed' );
check( ! stored_holds( 'bypass-t0ken' ), 'no stored option holds the value in clear' );
check( stored_holds( 'x-vercel-protection-bypass' ), 'the name is stored in clear' );

$before = $GLOBALS['options'][ HEADERS ];
form( [ old_row( 'x-vercel-protection-bypass' ) ] );
check( 'bypass-t0ken' === read()['x-vercel-protection-bypass'], 'an empty field keeps the saved value' );
check( $before !== $GLOBALS['options'][ HEADERS ], 'and a save writes it again' );

update_option( HEADERS, null );
check( [ 'x-vercel-protection-bypass' => 'bypass-t0ken' ] === read(), 'a save that posts no rows changes nothing' );

form( [ old_row( 'x-vercel-protection-bypass', 'n3w' ), add_row( '', '' ) ] );
check( [ 'x-vercel-protection-bypass' => 'n3w' ] === read() && [] === $GLOBALS['errors'], 'a value is replaced, and a blank row is ignored' );

form( [ [ 'original' => 'x-vercel-protection-bypass', 'value' => '', 'remove' => '1' ] ] );
check( [] === read(), 'a header is removed' );

// Refusals: only the row refused, the others saved, no value quoted.
foreach ( [
	'an invalid name'              => add_row( 'bad name:', 'v4lue-quoted' ),
	'an empty value'               => add_row( 'X-Empty', '' ),
	'a value with a line break'    => add_row( 'X-Break', "v4lue-quoted\nX-Other: 1" ),
	'a value with a control char'  => add_row( 'X-Control', "v4lue-quoted\x07" ),
	'a name in another case twice' => add_row( 'x-kept', 'v4lue-quoted' ),
	'the secret\'s own header'     => add_row( 'x-nextjs-revalidate-SECRET', 'v4lue-quoted' ),
	'Content-Type'                 => add_row( 'content-type', 'v4lue-quoted' ),
] as $what => $row ) {
	site();
	form( [ add_row( 'X-Kept', 'kept' ) ] );
	form( [ old_row( 'X-Kept' ), $row, add_row( 'X-Saved', 'saved' ) ] );

	check( [ 'X-Kept' => 'kept', 'X-Saved' => 'saved' ] === read(), "$what is refused, and the other rows saved" );
	check(
		1 === count( $GLOBALS['errors'] )
			&& false !== strpos( $GLOBALS['errors'][0][2], esc_html( $row['name'] ) )
			&& false === strpos( $GLOBALS['errors'][0][2], 'v4lue-quoted' ),
		"$what: one error, naming the row and quoting no value"
	);
}

site();
form( [ add_row( 'X-Kept', 'kept' ) ] );
form( [ old_row( 'X-Kept', "new\r\n" ) ] );
check( [ 'X-Kept' => 'kept' ] === read(), 'a refused new value keeps the previous one' );

site();
update_option( HEADERS, [ 'X-Code' => 'by-update-option' ] );
check( [ 'X-Code' => 'by-update-option' ] === read() && ! stored_holds( 'by-update-option' ), 'a map given to update_option() is encrypted' );

// The settings screen
// ====

function screen() {
	ob_start();
	ExtraHeaders::render();
	return ob_get_clean();
}

site();
form( [ add_row( 'X-Token', 'n3ver-shown' ) ] );
$html = screen();
check( false === strpos( $html, 'n3ver-shown' ) && false === strpos( $html, $GLOBALS['options'][ HEADERS ]['X-Token']['encrypted'] ), 'the screen holds neither the value nor its ciphertext' );
check( false !== strpos( $html, 'X-Token' ) && false !== strpos( $html, 'value saved' ) && false !== strpos( $html, '[remove]' ), 'it shows the name, "value saved" and a remove box' );
check( false !== strpos( $html, 'WordPress salts' ), 'and says the values depend on the salts' );
check( 1 === preg_match( '#<p [^>]*hidden><button type="button"[^>]* data-next-index="3">Add header</button>#', $html ), 'it has a hidden button to add a row, starting after the last index rendered' );
check( 1 === preg_match( '#<template[^>]*><tr>.*\[__i__\]\[name\].*\[__i__\]\[value\].*</tr></template>#', $html ), 'and the row that button appends, in a template' );

// Rows the button added, whatever their indexes: a removed row leaves a gap.
site();
form( [
	0  => add_row( 'X-One', '1' ),
	1  => add_row( '', '' ),
	4  => add_row( 'X-Two', '2' ),
	7  => add_row( 'X-Three', '3' ),
	12 => add_row( 'X-Four', '4' ),
] );
check( [ 'X-One' => '1', 'X-Two' => '2', 'X-Three' => '3', 'X-Four' => '4' ] === read() && [] === $GLOBALS['errors'], 'a save stores any number of new rows, and ignores an empty one' );

// What is sent
// ====

site();
deliver();
check( [ BEARER ] === array_column( $GLOBALS['posts'], 1 ), 'a site with no extra headers sends the headers it always did' );

site();
form( [ add_row( 'x-vercel-protection-bypass', 'bypass' ) ] );
deliver();
probe();
$expected = [ 'x-vercel-protection-bypass' => 'bypass' ] + BEARER;
check( [ $expected, $expected ] === array_column( $GLOBALS['posts'], 1 ), 'a delivery and a probe both carry the extra header' );

foreach ( [ 307, 308 ] as $status ) {
	$GLOBALS['posts']     = [];
	$GLOBALS['responses'] = [ [ 'response' => [ 'code' => $status ], 'headers' => [ 'location' => '/api/revalidate/' ] ] ];
	probe();
	check( [ $expected, $expected ] === array_column( $GLOBALS['posts'], 1 ), "the extra header is sent again after a $status" );
}

$GLOBALS['posts']     = [];
$GLOBALS['responses'] = [ [ 'response' => [ 'code' => 307 ], 'headers' => [ 'location' => 'https://elsewhere.test/' ] ] ];
probe();
check( 1 === count( $GLOBALS['posts'] ), 'and never to another origin' );

site();
form( [ add_row( 'authorization', 'Token abc' ) ] );
probe();
$expected = [ 'authorization' => 'Token abc', 'X-Nextjs-Revalidate-Secret' => 's3cret', 'Content-Type' => 'application/json' ];
check( [ $expected ] === array_column( $GLOBALS['posts'], 1 ), 'with an Authorization extra header, the secret is only in its own header' );

$GLOBALS['options'][ DOMAIN ] = 'https://u:p@front-end.test';
$GLOBALS['posts']             = [];
$GLOBALS['responses']         = [ [ 'response' => [ 'code' => 308 ], 'headers' => [ 'location' => 'https://other:one@front-end.test/x' ] ] ];
probe();
check( [ $expected, $expected ] === array_column( $GLOBALS['posts'], 1 ), 'it wins over the URL\'s credentials, a Location\'s included' );

// Redaction
// ====

site();
form( [ add_row( 'Authorization', 'Basic ' . base64_encode( 'runbook:p@ss word' ) ), add_row( 'X-Token', 'a b/c' ) ] );
foreach ( [
	'the extra header value'  => 'a b/c',
	'its urlencoded spelling' => urlencode( 'a b/c' ),
	'the Basic token'         => base64_encode( 'runbook:p@ss word' ),
	'the decoded password'    => 'p@ss word',
	'the encoded password'    => rawurlencode( 'p@ss word' ),
] as $what => $quoted ) {
	$GLOBALS['responses'] = [ new WP_Error( 'http_request_failed', "refused [$quoted]" ) ];
	$outcome              = probe();
	check( 'refused [***]' === $outcome->get_error_message(), "a transport error quoting $what is redacted" );
}

site( [ DOMAIN => 'https://u:s3same@front-end.test' ] );
$GLOBALS['responses'] = [ new WP_Error( 'http_request_failed', 'refused [s3same] [' . base64_encode( 'u:s3same' ) . ']' ) ];
check( 'refused [***] [***]' === probe()->get_error_message(), 'so is what an unmigrated domain\'s credentials make' );

// Credentials typed into the domain
// ====

$basic = [ 'Authorization' => 'Basic ' . base64_encode( 'runbook:p@ss' ) ];

site();
update_option( DOMAIN, 'https://runbook:p%40ss@front-end.test/sub' );
check( 'https://front-end.test/sub' === get_option( DOMAIN ), 'a saved domain loses its credentials' );
check( $basic === read() && [] === $GLOBALS['errors'], 'which become the Authorization extra header' );
check( ! stored_holds( 'p%40ss' ) && ! stored_holds( 'p@ss' ), 'nothing holds the password in clear' );

update_option( DOMAIN, 'https://runbook:p%40ss@front-end.test' );
check( [ 'authorization_replaced' ] === array_column( $GLOBALS['errors'], 1 ) && $basic === read(), 'typed credentials replace an Authorization, with a notice' );

foreach ( [
	'replaces it' => [ old_row( 'Authorization', 'Token x' ) ],
	'removes it'  => [ [ 'original' => 'Authorization', 'value' => '', 'remove' => '1' ] ],
] as $what => $rows ) {
	$GLOBALS['errors']  = [];
	$_POST[ HEADERS ]   = [ ':rows' => $rows ];
	update_option( DOMAIN, 'https://x:y@other.test' );
	check( 'https://front-end.test' === get_option( DOMAIN ) && [ 'credentials_refused' ] === array_column( $GLOBALS['errors'], 1 ), "a domain with credentials is refused when the same save $what" );
}

$_POST[ HEADERS ] = [ ':rows' => [ old_row( 'Authorization' ) ] ];
$GLOBALS['errors'] = [];
update_option( DOMAIN, 'https://x:y@other.test' );
form( [ old_row( 'Authorization' ) ] );
check( 'https://other.test' === get_option( DOMAIN ) && [ 'Authorization' => 'Basic ' . base64_encode( 'x:y' ) ] === read(), 'and saved when the row is left alone, the form keeping the new header' );

site();
form( [ add_row( 'authorization', 'Token old' ) ] );
update_option( DOMAIN, 'https://x:y@front-end.test' );
form( [ old_row( 'authorization' ) ] );
check( [ 'Authorization' => 'Basic ' . base64_encode( 'x:y' ) ] === read() && [] === $GLOBALS['errors'], 'nor is an untouched row refused when the header it named was in another case' );

// The upgrade
// ====

$legacy = 'https://runbook:p%40ss@front-end.test';

site( [ DOMAIN => $legacy ] );
probe();
$sent_before = $GLOBALS['posts'][0][1];
$settings->migrate_db();
$GLOBALS['posts'] = [];
probe();
check( 'https://front-end.test' === get_option( DOMAIN ), 'the upgrade strips the credentials from the domain' );
check( $sent_before == $GLOBALS['posts'][0][1], 'and the request is sent with the same headers' );

site( [ DOMAIN => $legacy ] );
$GLOBALS['salt_fails'] = true;
$settings->migrate_db();
check( $legacy === get_option( DOMAIN ) && [] === get_option( HEADERS, [] ), 'with encryption failing, the upgrade leaves the credentials in the domain' );
$GLOBALS['posts'] = [];
probe();
check( 'Basic ' . base64_encode( 'runbook:p@ss' ) === $GLOBALS['posts'][0][1]['Authorization'], 'where they still work' );

update_option( DOMAIN, 'https://a:b@front-end.test' );
check( $legacy === get_option( DOMAIN ) && [ 'credentials_refused' ] === array_column( $GLOBALS['errors'], 1 ), 'and a save of credentials is refused' );
form( [ add_row( 'X-Token', 'clear-never' ) ] );
check( [] === read() && ! stored_holds( 'clear-never' ) && 1 === count( $GLOBALS['errors'] ), 'a save refuses the row encryption failed on' );

$GLOBALS['salt_fails'] = false;
$settings->migrate_db();
check( 'https://front-end.test' === get_option( DOMAIN ) && $basic === read(), 'a later admin request tries again' );

$settings->register_settings();
site( [ DOMAIN => '', Settings::LEGACY_URL_OPTION_NAME => 'https://runbook:p%40ss@front-end.test/api/revalidate' ] );
$GLOBALS['salt_fails'] = true;
$settings->migrate_db();
check( $legacy === get_option( DOMAIN ), 'a 1.6 URL keeps its credentials in the domain when they cannot be encrypted' );
$GLOBALS['salt_fails'] = false;
$settings->migrate_db();
check( 'https://front-end.test' === get_option( DOMAIN ) && $basic === read(), 'and loses them on a later request' );

// A rollback to 2.1 sends the domain's credentials and ignores the header, so
// the ones typed there since are the ones in use.
site();
update_option( DOMAIN, 'https://runbook:old@front-end.test' );
$GLOBALS['options'][ DOMAIN ] = $legacy;
$settings->migrate_db();
check( 'https://front-end.test' === get_option( DOMAIN ) && $basic === read(), 'upgrading again after a rollback keeps the credentials typed since, not the older header' );

// A write that skipped the sanitize callback, as one from WP-CLI does.
site( [ HEADERS => [ 'X-Cli' => 'cl3ar', 'X-Bad' => "cl3ar\n" ] ] );
$GLOBALS['salt_fails'] = true;
$settings->migrate_db();
check( 'cl3ar' === $GLOBALS['options'][ HEADERS ]['X-Cli'], 'with encryption failing, a value in clear is left as it is' );
$GLOBALS['salt_fails'] = false;
$settings->migrate_db();
check( ! stored_holds( 'cl3ar' ) && [ 'X-Cli' => 'cl3ar' ] === read(), 'the next admin request encrypts every value left in clear' );
check( [ 'X-Bad' ] === $settings->unreadable_headers() && [] === $GLOBALS['errors'], 'and one no header can have is named' );
$row = $GLOBALS['options'][ HEADERS ];
$settings->migrate_db();
check( $row === $GLOBALS['options'][ HEADERS ], 'a row with nothing in clear is not written again' );

// Headers supplied by code
// ====

site();
form( [ add_row( 'X-Stored', 'stored' ) ] );
$row                   = $GLOBALS['options'][ HEADERS ];
$GLOBALS['pre'][ HEADERS ] = [ 'X-Code' => 'fr0m-code', 'Content-Type' => 'text/x' ];
probe();
check( [ 'X-Code' => 'fr0m-code' ] + BEARER === $GLOBALS['posts'][0][1], 'code supplies headers in clear, and never one of the plugin\'s' );
check( false === strpos( screen(), 'fr0m-code' ), 'the screen does not show their values' );
check( false === strpos( screen(), 'Add header' ) && false === strpos( screen(), '<template' ), 'and offers no row to add' );
update_option( HEADERS, null );
check( $row === $GLOBALS['options'][ HEADERS ] && ! stored_holds( 'fr0m-code' ), 'and a save writes none of them' );

site( [ DOMAIN => $legacy ] );
$GLOBALS['pre'][ HEADERS ] = [ 'X-Code' => 'fr0m-code' ];
$settings->migrate_db();
check( $legacy === get_option( DOMAIN ) && ! stored_holds( 'fr0m-code' ), 'the upgrade keeps the credentials a supplied list would hide' );

foreach ( [ 'an unset variable' => false, 'null' => null, 'an empty value' => '', 'a value ending in a line break' => "t0ken\n" ] as $what => $value ) {
	site();
	$GLOBALS['pre'][ HEADERS ] = [ 'X-Code' => 'fr0m-code', 'X-Unset' => $value ];
	deliver();
	$outcome = probe();
	check( [] === $GLOBALS['posts'] && 'unreadable_headers' === $outcome->get_error_code(), "$what supplied by code refuses the revalidation" );
	check( false !== strpos( $outcome->get_error_message(), 'set by code' ) && false !== strpos( $outcome->get_error_message(), 'X-Unset' ) && false === strpos( $outcome->get_error_message(), 'X-Code' ), "$what: the refusal names that header alone, and the code" );
	check( false !== strpos( screen(), 'X-Unset' ), "$what: the screen still lists the header" );
}

// An unreadable header
// ====

site();
form( [ add_row( 'X-Lost', 'lost' ) ] );
$GLOBALS['salt'] = 'rotated';
$lost            = $GLOBALS['options'][ HEADERS ]['X-Lost'];
$GLOBALS['posts'] = [];

deliver();
$outcome = probe();
check( [] === $GLOBALS['posts'], 'with an unreadable value, nothing is sent' );
check( 'unreadable_headers' === $outcome->get_error_code() && false !== strpos( $outcome->get_error_message(), 'X-Lost' ), 'and the probe names the header' );

ob_start();
$settings->unreadable_headers_notice();
$notice = ob_get_clean();
check( false !== strpos( $notice, 'X-Lost' ) && false !== strpos( $notice, 'revalidate all' ), 'a notice names it and advises a revalidate all' );

form( [ old_row( 'X-Lost' ), add_row( 'X-Other', 'other' ) ] );
check( $lost === $GLOBALS['options'][ HEADERS ]['X-Lost'], 'a save that does not touch it leaves it as stored' );
form( [ old_row( 'X-Lost', 'typed again' ), old_row( 'X-Other' ) ] );
check( [] === $settings->unreadable_headers(), 'typing it again makes it readable' );

// The constant
// ====

// A constant holding nothing gives no key, which only another process can show:
// this one defines it below with a real one.
if ( ! in_array( '--empty-constant', $argv, true ) ) {
	passthru( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' --empty-constant', $status );
	if ( 0 !== $status ) $failures++;
}
else {
	site();
	form( [ add_row( 'X-Old', 'salted' ) ] );
	define( ExtraHeaders::KEY_CONSTANT, '' );
	check( false !== strpos( screen(), 'in wp-config.php' ), 'an empty constant is no key: the screen still says to define it' );
	exit( $failures > 0 ? 1 : 0 );
}


site();
form( [ add_row( 'X-Old', 'salted' ) ] );
define( ExtraHeaders::KEY_CONSTANT, 'a key of its own' );
check( [ 'X-Old' => 'salted' ] === read(), 'a value saved with the salts is read after the constant is added' );
check( ExtraHeaders::depends_on_salts( $GLOBALS['options'][ HEADERS ] ) && false !== strpos( screen(), ExtraHeaders::KEY_CONSTANT ), 'and the screen says it still depends on them' );

form( [ old_row( 'X-Old' ) ] );
$GLOBALS['salt'] = 'rotated again';
check( [ 'X-Old' => 'salted' ] === read() && false === strpos( screen(), 'WordPress salts' ), 'a save writes it with the constant\'s key, and the salts no longer matter' );

exit( $failures > 0 ? 1 : 0 );
