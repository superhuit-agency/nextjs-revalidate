<?php

namespace NextJsRevalidate;

// Exit if accessed directly.
defined( 'ABSPATH' ) or die( 'Cheatin&#8217; uh?' );

/**
 * The **extra headers** setting: its rules, its encryption, how it is saved,
 * read and shown (ADR 0045).
 *
 * The option is a map from header name to value. A value the plugin writes is
 * `[ 'encrypted' => <base64 of nonce and ciphertext> ]`. A value code supplies
 * through `pre_option_nextjs_revalidate-extra_headers` is a plain string, so
 * the two cannot be mistaken for one another. The plugin never writes a string,
 * and encrypts one another writer left in the row: see `encrypt_clear_values()`.
 *
 * Nothing here builds a request: `Traits\FrontEndRequest` does, out of what
 * `read()` answers.
 */
class ExtraHeaders {

	/**
	 * The optional `wp-config.php` constant the encryption key comes from.
	 */
	const KEY_CONSTANT = 'NEXTJS_REVALIDATE_ENCRYPTION_KEY';

	/**
	 * The key of the settings form's rows in what it posts. A `:` is not a
	 * character of a header name, so no header can be mistaken for it.
	 */
	const FORM_ROWS = ':rows';

	/**
	 * How many empty rows the settings screen offers for new headers, before any
	 * the operator adds with its button.
	 */
	const BLANK_ROWS = 2;

	/**
	 * The plugin's own headers, lowercased: never extra headers.
	 */
	const RESERVED = [ 'x-nextjs-revalidate-secret', 'content-type' ];

	/**
	 * The headers a request is sent with, name => value in clear. A header which
	 * cannot be read is left out: see `unreadable()`.
	 *
	 * @param mixed $stored The option, as `get_option()` answers it.
	 * @return array<string, string>
	 */
	public static function read( $stored ) {

		$headers = [];
		if ( ! is_array( $stored ) ) return $headers;

		$seen = [];
		foreach ( $stored as $name => $entry ) {
			$name = (string) $name;
			if ( '' !== self::name_problem( $name ) || isset( $seen[ strtolower( $name ) ] ) ) continue;

			$value = self::value_of( $entry );
			if ( null === $value || '' !== self::value_problem( $value ) ) continue;

			$seen[ strtolower( $name ) ] = true;
			$headers[ $name ]            = $value;
		}

		return $headers;
	}

	/**
	 * The names of the headers the site holds and cannot send: a stored value
	 * that cannot be decrypted, or a value or a name that is not one a header can
	 * have — an unset environment variable, say, in headers supplied by code.
	 *
	 * One of the plugin's own headers is not among them: it is never sent as an
	 * extra header, and leaving it out changes nothing the front-end asks for.
	 *
	 * @param mixed $stored The option, as `get_option()` answers it.
	 * @return string[]
	 */
	public static function unreadable( $stored ) {

		$names = [];
		if ( ! is_array( $stored ) ) return $names;

		foreach ( $stored as $name => $entry ) {
			$name = (string) $name;
			if ( self::is_reserved( $name ) ) continue;

			$value = self::value_of( $entry );
			if ( null === $value || '' !== self::name_problem( $name ) || '' !== self::value_problem( $value ) ) $names[] = $name;
		}

		return $names;
	}

	/**
	 * Whether any stored value is encrypted with WordPress's salts.
	 *
	 * @param mixed $stored
	 * @return bool
	 */
	public static function depends_on_salts( $stored ) {

		if ( ! is_array( $stored ) ) return false;

		foreach ( $stored as $entry ) {
			if ( ! self::is_encrypted( $entry ) ) continue;

			$decrypted = self::decrypt( $entry );
			if ( null !== $decrypted && 'salts' === $decrypted[1] ) return true;
		}

		return false;
	}

	/**
	 * The option as it is stored on a save.
	 *
	 * Three kinds of input. The settings form posts rows, which are applied to
	 * what is stored: a header no row names is kept. A map already encrypted is
	 * the plugin's own write, or WordPress running this a second time on one save
	 * (core #21989), and is returned as it is. Any other map is the new list of
	 * headers, in clear, as code may hand one to `update_option()`.
	 *
	 * @param mixed $value
	 * @return array<string|int, mixed>
	 */
	public static function sanitize( $value ) {

		// A form that posted no rows — headers supplied by code, or a save that
		// did not render the field — changes nothing.
		if ( ! is_array( $value ) ) return self::stored();

		if ( isset( $value[ self::FORM_ROWS ] ) ) return self::apply_rows( $value[ self::FORM_ROWS ] );

		if ( count( array_filter( $value, [ self::class, 'is_encrypted' ] ) ) === count( $value ) ) return $value;

		return self::replace_all( $value );
	}

	/**
	 * The option as the database holds it, past every filter on it: what a save
	 * starts from, so that headers supplied by code are never written.
	 *
	 * @return array<string|int, mixed>
	 */
	public static function stored() {

		$stored = self::stored_option( Settings::SETTINGS_EXTRA_HEADERS_NAME );

		return is_array( $stored ) ? $stored : [];
	}

	/**
	 * An option's row as the database holds it, or null when there is none.
	 *
	 * @param string $name
	 * @return mixed
	 */
	public static function stored_option( $name ) {
		global $wpdb;

		$row = $wpdb->get_row( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1", $name ) );

		return is_object( $row ) ? maybe_unserialize( $row->option_value ) : null;
	}

	/**
	 * Whether code answers for the option in place of the database.
	 *
	 * @return bool
	 */
	public static function supplied_by_code() {
		return get_option( Settings::SETTINGS_EXTRA_HEADERS_NAME, [] ) !== ( self::stored_option( Settings::SETTINGS_EXTRA_HEADERS_NAME ) ?? [] );
	}

	/**
	 * A URL's credentials as spelt in it, `@` included — `user:pass@` — or ''
	 * for a URL that names none.
	 *
	 * Read off the authority rather than out of `wp_parse_url()`'s `user` and
	 * `pass`, so they carry over exactly as typed, percent-encoding and all.
	 * Everything up to the last `@` before the path is the credentials: a host
	 * cannot hold one.
	 *
	 * @param string $url
	 * @return string
	 */
	public static function credentials( $url ) {

		return preg_match( '#^[a-z][a-z0-9+.-]*://([^/?\#]*@)#i', $url, $match ) ? $match[1] : '';
	}

	/**
	 * A URL's credentials as a basic-auth token — `base64(user:pass)` — or ''
	 * for a URL that names none.
	 *
	 * Built here rather than left to the transport: libcurl builds it from the
	 * URL only when no `Authorization` header is set, and the fsockopen
	 * transport never builds it at all. The user and the password are
	 * percent-decoded first, as libcurl decodes them, and a user with no
	 * password is sent as `user:`. An `@` with nothing before it names no
	 * credentials, and neither does one with only a `:` before it: libcurl
	 * sends no `Basic` for either, so on 2.0 such a domain went out with
	 * `Bearer`, and it still does.
	 *
	 * @param string $url
	 * @return string
	 */
	public static function basic_auth( $url ) {

		// `credentials()` keeps the `@`, which is no part of either. `rtrim()`
		// rather than `substr( …, 0, -1 )`, which answers false for '' on PHP
		// 7.4 — and false is not '', so a URL with no credentials would send
		// `Basic Og==`. Only the one `@` goes: a user or password cannot end
		// in an unencoded one.
		$credentials = rtrim( self::credentials( $url ), '@' );
		if ( '' === $credentials || ':' === $credentials ) return '';

		// The first `:` ends the user: a user cannot hold one unencoded, and a
		// password can.
		$parts = explode( ':', $credentials, 2 );

		return base64_encode( rawurldecode( $parts[0] ) . ':' . rawurldecode( $parts[1] ?? '' ) );
	}

	/**
	 * A URL without its credentials.
	 *
	 * @param string $url
	 * @return string
	 */
	public static function without_credentials( $url ) {

		$credentials = self::credentials( $url );
		if ( '' === $credentials ) return $url;

		return substr_replace( $url, '', (int) strpos( $url, '://' ) + 3, strlen( $credentials ) );
	}

	/**
	 * Encrypt every value the row holds in clear.
	 *
	 * The settings are registered on `admin_init`, so a write from WP-CLI, cron
	 * or a REST request reaches the database without passing `sanitize()`. When
	 * encryption fails the row is left alone, and the next admin request tries
	 * again.
	 *
	 * @return void
	 */
	public static function encrypt_clear_values() {

		$stored  = self::stored();
		$headers = $stored;

		// Whether or not the value can be sent: one that cannot is a value in
		// clear all the same, and `unreadable()` names it either way.
		foreach ( $stored as $name => $entry ) {
			if ( ! is_scalar( $entry ) ) continue;

			$encrypted = self::encrypt( (string) $entry );
			if ( null === $encrypted ) return;

			$headers[ $name ] = $encrypted;
		}

		if ( $headers !== $stored ) update_option( Settings::SETTINGS_EXTRA_HEADERS_NAME, $headers );
	}

	/**
	 * Store a basic-auth token as the `Authorization` extra header, in place of
	 * the one there is.
	 *
	 * @param string $token `base64(user:pass)`.
	 *
	 * @return bool|null True when a stored `Authorization` was replaced, false
	 *                   when there was none to replace, and null when the header
	 *                   could not be stored — encryption failed, or code supplies
	 *                   the headers, and would hide it.
	 */
	public static function store_basic_auth( $token ) {

		if ( self::supplied_by_code() ) return null;

		$stored   = self::stored();
		$existing = self::find( $stored, 'Authorization' );

		$encrypted = self::encrypt( 'Basic ' . $token );
		if ( null === $encrypted ) return null;

		$headers = self::reencrypted( $stored );
		if ( null !== $existing ) unset( $headers[ $existing ] );
		$headers['Authorization'] = $encrypted;

		update_option( Settings::SETTINGS_EXTRA_HEADERS_NAME, $headers );

		// Read back the way a request reads it: the credentials leave the domain
		// only once the header is really there.
		$read = self::read( get_option( Settings::SETTINGS_EXTRA_HEADERS_NAME, [] ) );
		if ( ( $read['Authorization'] ?? null ) !== 'Basic ' . $token ) return null;

		return null !== $existing;
	}

	/**
	 * Whether the settings form being saved changes the `Authorization` header:
	 * replaces it, removes it, or adds one.
	 *
	 * @return bool
	 */
	public static function form_changes_authorization() {

		$posted = $_POST[ Settings::SETTINGS_EXTRA_HEADERS_NAME ][ self::FORM_ROWS ] ?? null;
		if ( ! is_array( $posted ) ) return false;

		foreach ( $posted as $row ) {
			$row = self::row( function_exists( 'wp_unslash' ) ? wp_unslash( $row ) : $row );

			if ( 'authorization' === strtolower( $row['original'] ) ) {
				if ( $row['remove'] || '' !== $row['value'] ) return true;
			}
			elseif ( '' === $row['original'] && 'authorization' === strtolower( $row['name'] ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * The settings field. No stored value is ever written into it: a value
	 * input is always empty.
	 *
	 * @return void
	 */
	public static function render() {

		if ( self::supplied_by_code() ) {
			$supplied = get_option( Settings::SETTINGS_EXTRA_HEADERS_NAME, [] );
			$names    = array_merge( array_keys( self::read( $supplied ) ), self::unreadable( $supplied ) );

			printf(
				'<p>%s</p>',
				esc_html(
					sprintf(
						/* translators: %s: a list of header names. */
						__( 'These headers are set by code, and cannot be changed here: %s', 'nextjs-revalidate' ),
						implode( ', ', $names )
					)
				)
			);
			return;
		}

		$stored     = self::stored();
		$unreadable = self::unreadable( $stored );
		$field      = Settings::SETTINGS_EXTRA_HEADERS_NAME . '[' . self::FORM_ROWS . ']';
		$i          = 0;

		echo '<table class="njr-extra-headers"><thead><tr>';
		printf( '<th>%s</th><th>%s</th><th></th>', esc_html__( 'Name', 'nextjs-revalidate' ), esc_html__( 'Value', 'nextjs-revalidate' ) );
		echo '</tr></thead><tbody>';

		foreach ( array_keys( $stored ) as $name ) {
			$name   = (string) $name;
			$status = in_array( $name, $unreadable, true )
				? __( 'value cannot be read, type it again', 'nextjs-revalidate' )
				: __( 'value saved', 'nextjs-revalidate' );

			$row = $field . '[' . $i++ . ']';

			printf( '<tr><td><code>%2$s</code><input type="hidden" name="%1$s[original]" value="%2$s" /></td><td>', esc_attr( $row ), esc_attr( $name ) );
			self::render_saved_value( $row, $status, $name );
			echo '</td><td>';
			self::render_remove( $row );
			echo '</td></tr>';
		}

		for ( $blank = 0; $blank < self::BLANK_ROWS; $blank++ ) {
			self::render_blank_row( $field . '[' . $i++ . ']' );
		}

		echo '</tbody></table>';

		// The row the button appends: the script puts an index no other row has
		// in place of `__i__`, as two rows under one index post as one.
		echo '<template class="njr-extra-headers__template">';
		self::render_blank_row( $field . '[__i__]' );
		echo '</template>';

		// Hidden until the script reveals it: without one it would do nothing. On
		// the paragraph, as core's `.button` sets a `display` that beats `hidden`.
		printf(
			'<p class="njr-extra-headers__add" hidden><button type="button" class="button" data-next-index="%d">%s</button></p>',
			(int) $i,
			esc_html__( 'Add header', 'nextjs-revalidate' )
		);

		printf(
			'<p class="description">%s</p>',
			esc_html__( 'Optional. Sent with every request to the front-end, to get through a protection in front of it. A saved value is never shown again: leave its field empty to keep it.', 'nextjs-revalidate' )
		);

		if ( self::depends_on_salts( $stored ) ) {
			printf(
				'<p class="description njr-extra-headers__salts">%s</p>',
				esc_html(
					sprintf(
						/* translators: %s: the name of a wp-config.php constant. */
						isset( self::keys()['constant'] )
							? __( 'Some values are still encrypted with this site\'s WordPress salts: changing the salts loses them. Save to encrypt them with %s.', 'nextjs-revalidate' )
							: __( 'These values are encrypted with this site\'s WordPress salts: changing the salts loses them. Define %s in wp-config.php to use a key of its own.', 'nextjs-revalidate' ),
						self::KEY_CONSTANT
					)
				)
			);
		}
	}

	/**
	 * A row for a new header, both fields empty.
	 *
	 * @param string $field The name the row's `[name]` and `[value]` are posted under.
	 * @return void
	 */
	private static function render_blank_row( $field ) {
		printf(
			'<tr><td><input type="text" name="%1$s[name]" value="" autocomplete="off" class="regular-text code" aria-label="%2$s" /></td>'
			. '<td><input type="password" name="%1$s[value]" value="" autocomplete="new-password" class="regular-text code" aria-label="%3$s" /></td><td></td></tr>',
			esc_attr( $field ),
			esc_attr__( 'New header name', 'nextjs-revalidate' ),
			esc_attr__( 'New header value', 'nextjs-revalidate' )
		);
	}

	/**
	 * A saved value, as the settings screen offers it for replacing: that there
	 * is one, and an empty input. Shared with the revalidate secret's field.
	 *
	 * @param string $field  The name the input's `[value]` is posted under.
	 * @param string $status What is said about the saved value.
	 * @param string $label  What the value is of.
	 * @param string $id     The input's id, or '' for none.
	 * @return void
	 */
	public static function render_saved_value( $field, $status, $label, $id = '' ) {
		printf(
			'<span class="description">%1$s</span><br /><input type="password"%5$s name="%2$s[value]" value="" autocomplete="new-password" class="regular-text code" placeholder="%3$s" aria-label="%4$s" />',
			esc_html( $status ),
			esc_attr( $field ),
			esc_attr__( 'Replace value', 'nextjs-revalidate' ),
			/* translators: %s: a header name, or the name of the revalidate secret's field. */
			esc_attr( sprintf( __( 'Replace the value of %s', 'nextjs-revalidate' ), $label ) ),
			'' === $id ? '' : ' id="' . esc_attr( $id ) . '"'
		);
	}

	/**
	 * The control that removes a saved value.
	 *
	 * @param string $field The name the checkbox's `[remove]` is posted under.
	 * @return void
	 */
	public static function render_remove( $field ) {
		printf(
			'<label><input type="checkbox" name="%1$s[remove]" value="1" /> %2$s</label>',
			esc_attr( $field ),
			esc_html__( 'Remove', 'nextjs-revalidate' )
		);
	}

	/**
	 * The settings form's rows, applied to what is stored.
	 *
	 * @param mixed $posted
	 * @return array<string|int, mixed>
	 */
	private static function apply_rows( $posted ) {

		$stored  = self::stored();
		$headers = $stored;
		$rows    = array_map( [ self::class, 'row' ], is_array( $posted ) ? array_values( $posted ) : [] );

		// Removals first, so that a name removed can be added back in another
		// spelling by the same save.
		foreach ( $rows as $row ) {
			if ( $row['remove'] ) unset( $headers[ $row['original'] ] );
		}

		$fresh = [];
		foreach ( $rows as $row ) {
			if ( $row['remove'] ) continue;

			$original = $row['original'];

			// A stored header: an empty field keeps its value.
			if ( '' !== $original && isset( $headers[ $original ] ) ) {
				if ( '' === $row['value'] ) continue;

				$entry = self::accept( $original, $row['value'] );
				if ( null === $entry ) continue;

				$headers[ $original ] = $entry;
				$fresh[ $original ]   = true;
				continue;
			}

			// A row left alone whose header is no longer there under that name:
			// credentials typed into the domain by the same save replaced it.
			if ( '' !== $original && '' === $row['value'] ) continue;

			$name = '' !== $original ? $original : $row['name'];
			if ( '' === $name && '' === $row['value'] ) continue;

			$entry = self::accept( $name, $row['value'], null !== self::find( $headers, $name ) );
			if ( null === $entry ) continue;

			$headers[ $name ] = $entry;
			$fresh[ $name ]   = true;
		}

		// Every other value this save can read is written with the preferred key.
		$kept = self::reencrypted( array_diff_key( $headers, $fresh ) );

		return array_intersect_key( array_replace( $headers, $kept ), $kept + $fresh );
	}

	/**
	 * A whole new list of headers, given in clear.
	 *
	 * @param array<string|int, mixed> $value
	 * @return array<string|int, mixed>
	 */
	private static function replace_all( array $value ) {

		$stored  = self::stored();
		$headers = [];

		foreach ( $value as $name => $given ) {
			$name      = (string) $name;
			$duplicate = null !== self::find( $headers, $name );
			$previous  = self::find( $stored, $name );

			if ( self::is_encrypted( $given ) && ! $duplicate && '' === self::name_problem( $name ) ) {
				$headers[ $name ] = $given;
				continue;
			}

			$entry = self::accept( $name, $given, $duplicate );
			if ( null !== $entry ) $headers[ $name ] = $entry;
			elseif ( ! $duplicate && null !== $previous ) $headers[ $previous ] = $stored[ $previous ];
		}

		return $headers;
	}

	/**
	 * One submitted header as it is stored, or null, with an error on the
	 * settings screen, when it is refused. No error quotes a value.
	 *
	 * @param string $name
	 * @param mixed  $value
	 * @param bool   $duplicate Whether the list already holds the name, in any
	 *                          letter case.
	 * @return array{encrypted: string}|null
	 */
	private static function accept( $name, $value, $duplicate = false ) {

		$problem = self::name_problem( $name );
		if ( '' === $problem && $duplicate ) $problem = __( 'the name is already used by another extra header', 'nextjs-revalidate' );
		if ( '' === $problem ) $problem = self::value_problem( $value );

		if ( '' === $problem ) {
			$encrypted = self::encrypt( (string) $value );
			if ( null !== $encrypted ) return $encrypted;

			$problem = __( 'its value could not be encrypted', 'nextjs-revalidate' );
		}

		self::error(
			sprintf(
				/* translators: 1: a header name. 2: why it was refused. */
				__( 'The extra header “%1$s” was not saved: %2$s.', 'nextjs-revalidate' ),
				$name,
				$problem
			)
		);

		return null;
	}

	/**
	 * Why a name cannot be an extra header's, or ''.
	 *
	 * @param string $name
	 * @return string
	 */
	private static function name_problem( $name ) {

		if ( ! preg_match( '/^[!#$%&\'*+.^_`|~0-9A-Za-z-]+\z/', $name ) ) return __( 'it is not a valid header name', 'nextjs-revalidate' );

		if ( self::is_reserved( $name ) ) return __( 'the plugin sets that header itself', 'nextjs-revalidate' );

		return '';
	}

	/**
	 * Whether a name is one of the plugin's own headers.
	 *
	 * @param string $name
	 * @return bool
	 */
	private static function is_reserved( $name ) {
		return in_array( strtolower( $name ), self::RESERVED, true );
	}

	/**
	 * Why a value cannot be sent in a header, or ''.
	 *
	 * @param mixed $value
	 * @return string
	 */
	private static function value_problem( $value ) {

		if ( ! is_scalar( $value ) || '' === trim( (string) $value, ' ' ) ) return __( 'its value is empty', 'nextjs-revalidate' );

		if ( preg_match( '/[\x00-\x1F\x7F]/', (string) $value ) ) return __( 'its value holds a line break or a control character', 'nextjs-revalidate' );

		return '';
	}

	/**
	 * @param string $message
	 * @return void
	 */
	private static function error( $message ) {

		// Only loaded in the admin, and code can save the option from anywhere.
		if ( ! function_exists( 'add_settings_error' ) ) return;

		// `settings_errors()` prints a message as it is given.
		add_settings_error(
			Settings::SETTINGS_EXTRA_HEADERS_NAME,
			'extra_header_' . md5( $message ),
			htmlspecialchars( $message, ENT_QUOTES, 'UTF-8' )
		);
	}

	/**
	 * One posted row, with every field there and of its type.
	 *
	 * @param mixed $row
	 * @return array{original: string, name: string, value: string, remove: bool}
	 */
	private static function row( $row ) {

		$row  = is_array( $row ) ? $row : [];
		$text = function ( $key ) use ( $row ) {
			return isset( $row[ $key ] ) && is_string( $row[ $key ] ) ? $row[ $key ] : '';
		};

		return [
			'original' => $text( 'original' ),
			'name'     => trim( $text( 'name' ) ),
			'value'    => $text( 'value' ),
			'remove'   => ! empty( $row['remove'] ),
		];
	}

	/**
	 * The key a list holds a header under, in any letter case, or null.
	 *
	 * @param array<string|int, mixed> $headers
	 * @param string                   $name
	 * @return string|null
	 */
	private static function find( array $headers, $name ) {

		foreach ( array_keys( $headers ) as $key ) {
			if ( 0 === strcasecmp( (string) $key, $name ) ) return (string) $key;
		}

		return null;
	}

	/**
	 * Every value that can be read, encrypted with the preferred key. One that
	 * cannot be is left as stored; a clear one that cannot be encrypted is
	 * dropped, because it is never written.
	 *
	 * @param array<string|int, mixed> $headers
	 * @return array<string|int, mixed>
	 */
	private static function reencrypted( array $headers ) {

		foreach ( $headers as $name => $entry ) {
			$value     = self::value_of( $entry );
			$encrypted = null === $value ? null : self::encrypt( $value );

			if ( null !== $encrypted ) $headers[ $name ] = $encrypted;
			elseif ( ! self::is_encrypted( $entry ) ) unset( $headers[ $name ] );
		}

		return $headers;
	}

	/**
	 * @param mixed $entry
	 * @return bool
	 */
	private static function is_encrypted( $entry ) {
		return is_array( $entry ) && isset( $entry['encrypted'] ) && is_string( $entry['encrypted'] );
	}

	/**
	 * An entry's value in clear, or null.
	 *
	 * @param mixed $entry
	 * @return string|null
	 */
	private static function value_of( $entry ) {

		if ( is_scalar( $entry ) ) return (string) $entry;
		if ( ! self::is_encrypted( $entry ) ) return null;

		$decrypted = self::decrypt( $entry );

		return null === $decrypted ? null : $decrypted[0];
	}

	/**
	 * The keys there are, by where they come from, the preferred one first.
	 *
	 * @return array<string, string>
	 */
	private static function keys() {

		$material = [];
		if ( defined( self::KEY_CONSTANT ) ) {
			$constant = constant( self::KEY_CONSTANT );
			if ( is_string( $constant ) && '' !== $constant ) $material['constant'] = $constant;
		}
		$material['salts'] = wp_salt( 'auth' );

		return array_map(
			function ( $secret ) { return hash_hmac( 'sha256', 'nextjs-revalidate/extra-headers', $secret, true ); },
			$material
		);
	}

	/**
	 * @param string $value
	 * @return array{encrypted: string}|null Null when encryption fails.
	 */
	private static function encrypt( $value ) {

		try {
			$keys  = self::keys();
			$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );

			return [ 'encrypted' => base64_encode( $nonce . sodium_crypto_secretbox( $value, $nonce, reset( $keys ) ) ) ];
		} catch ( \Throwable $th ) {
			return null;
		}
	}

	/**
	 * @param array{encrypted: string} $entry
	 * @return array{0: string, 1: string}|null The value, and which key read it.
	 */
	private static function decrypt( array $entry ) {

		try {
			$raw = base64_decode( $entry['encrypted'], true );
			if ( false === $raw || strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) return null;

			$nonce  = substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
			$cipher = substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );

			foreach ( self::keys() as $source => $key ) {
				$value = sodium_crypto_secretbox_open( $cipher, $nonce, $key );
				if ( false !== $value ) return [ $value, $source ];
			}
		} catch ( \Throwable $th ) {
			return null;
		}

		return null;
	}
}
