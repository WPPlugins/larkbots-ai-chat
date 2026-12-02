<?php
/**
 * Local settings for the LarkBots WordPress connector.
 *
 * @package LarkBots_AI_Chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/**
 * Reads and validates the plugin's local configuration.
 */
class LarkBots_AI_Chat_Settings {
	const OPTION_KEY = 'larkbots_ai_chat_settings';
	const IDENTIFIER_REGEX   = '/\A[A-Za-z0-9_-]{2,120}\z/';
	const EMBED_REGEX        = '/data-tenant-(slug|id)\s*=\s*(["\x27])([A-Za-z0-9_-]{2,120})\2/i';
	const EMBED_SOURCE_REGEX = '/src\s*=\s*(["\x27])https:\/\/www\.larkbots\.com\/widget\.js(?:\?[^"\x27]*)?\1/i';

	/** @var bool Limits formal installation writes to the verified exchange path. */
	private $saving_verified_connection = false;

	/**
	 * Returns defaults for a new site.
	 *
	 * @return array<string, mixed>
	 */
	public function defaults() {
		return array(
			'local_enabled'     => false,
			'identifier_type'   => 'slug',
			'tenant_identifier' => '',
			'site_instance_id'  => '',
			'tenant_name'       => '',
			'installation_id'   => '',
			'installation_token' => '',
			'connected_at'      => '',
		);
	}

	/**
	 * Creates the option without adding it to every public request's autoload.
	 *
	 * @return void
	 */
	public function ensure_option() {
		$value = $this->get();
		if ( '' === $value['site_instance_id'] && function_exists( 'wp_generate_uuid4' ) ) {
			$value['site_instance_id'] = wp_generate_uuid4();
		}
		add_option( self::OPTION_KEY, $value, '', false );
		if ( get_option( self::OPTION_KEY, null ) !== $value ) {
			update_option( self::OPTION_KEY, $value, false );
		}
	}

	/**
	 * Returns a normalized settings value for the current WordPress site.
	 *
	 * @return array<string, mixed>
	 */
	public function get() {
		$stored = get_option( self::OPTION_KEY, array() );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}

		$value = array_merge( $this->defaults(), $stored );

		// Migrate the 0.1 Pilot option without requiring the user to paste again.
		if ( empty( $value['tenant_identifier'] ) && ! empty( $stored['tenant_slug'] ) ) {
			$value['tenant_identifier'] = $stored['tenant_slug'];
			$value['identifier_type']   = 'slug';
		}

		$value['identifier_type']   = $this->normalize_identifier_type( $value['identifier_type'] );
		$value['tenant_identifier'] = $this->normalize_identifier( $value['tenant_identifier'] );
		$value['site_instance_id']  = $this->normalize_uuid( $value['site_instance_id'] );
		$value['installation_id']   = $this->normalize_identifier( $value['installation_id'] );
		$value['installation_token'] = $this->normalize_installation_token( $value['installation_token'] );
		$value['tenant_name']       = sanitize_text_field( (string) $value['tenant_name'] );
		$value['connected_at']      = sanitize_text_field( (string) $value['connected_at'] );
		$value['local_enabled']     = true === $value['local_enabled'] && '' !== $value['tenant_identifier'];

		return $value;
	}

	/**
	 * Sanitizes values submitted through the WordPress Settings API.
	 *
	 * Invalid connection codes are rejected rather than silently rewritten.
	 *
	 * @param mixed $input Submitted option value.
	 * @return array<string, mixed>
	 */
	public function sanitize( $input ) {
		if ( ! is_array( $input ) ) {
			$input = array();
		}
		if ( $this->saving_verified_connection ) {
			return $this->normalize_verified_connection( $input );
		}

		$raw_code = isset( $input['connection_code'] ) && is_scalar( $input['connection_code'] )
			? trim( wp_unslash( (string) $input['connection_code'] ) )
			: '';

		$connection = $this->parse_connection_code( $raw_code );
		if ( '' !== $raw_code && null === $connection ) {
			add_settings_error(
				self::OPTION_KEY,
				'larkbots_invalid_connection_code',
				__( 'Paste the complete LarkBots embed code, or a valid LarkBots business identifier.', 'larkbots-ai-chat' ),
				'error'
			);
		}

		$enabled = isset( $input['local_enabled'] ) && '1' === (string) $input['local_enabled'];
		if ( $enabled && null === $connection ) {
			add_settings_error(
				self::OPTION_KEY,
				'larkbots_missing_connection_code',
				__( 'Complete step 2 before enabling website chat.', 'larkbots-ai-chat' ),
				'error'
			);
			$enabled = false;
		}

		$current = $this->get();
		$keeps_formal_connection = null !== $connection && $connection['identifier'] === $current['tenant_identifier'];
		return array(
			'local_enabled'     => $enabled,
			'identifier_type'   => null === $connection ? 'slug' : $connection['type'],
			'tenant_identifier' => null === $connection ? '' : $connection['identifier'],
			'site_instance_id'  => $current['site_instance_id'],
			'tenant_name'       => $keeps_formal_connection ? $current['tenant_name'] : '',
			'installation_id'   => $keeps_formal_connection ? $current['installation_id'] : '',
			'installation_token' => $keeps_formal_connection ? $current['installation_token'] : '',
			'connected_at'      => $keeps_formal_connection ? $current['connected_at'] : '',
		);
	}

	/**
	 * Persists identifiers returned by the verified one-time code exchange.
	 *
	 * The Settings API sanitizer intentionally ignores formal installation
	 * fields submitted by a browser. This scoped flag allows only this
	 * synchronous, server-side write to retain those fields.
	 *
	 * @param array<string, mixed> $connection Verified exchange response.
	 * @return bool
	 */
	public function save_verified_connection( $connection ) {
		if ( ! is_array( $connection ) ) {
			return false;
		}

		$current = $this->get();
		$value   = $this->normalize_verified_connection(
			array(
				'local_enabled'     => $current['local_enabled'],
				'identifier_type'   => 'id',
				'tenant_identifier' => isset( $connection['tenant_id'] ) ? $connection['tenant_id'] : '',
				'site_instance_id'  => $current['site_instance_id'],
				'tenant_name'       => isset( $connection['tenant_name'] ) ? $connection['tenant_name'] : '',
				'installation_id'   => isset( $connection['installation_id'] ) ? $connection['installation_id'] : '',
				'installation_token' => isset( $connection['installation_token'] ) ? $connection['installation_token'] : '',
				'connected_at'      => isset( $connection['connected_at'] ) ? $connection['connected_at'] : '',
			)
		);
		if ( '' === $value['tenant_identifier'] || '' === $value['installation_id'] || '' === $value['site_instance_id'] ) {
			return false;
		}

		$this->saving_verified_connection = true;
		try {
			update_option( self::OPTION_KEY, $value, false );
		} finally {
			$this->saving_verified_connection = false;
		}

		$saved = $this->get();
		return $saved['tenant_identifier'] === $value['tenant_identifier'] &&
			$saved['installation_id'] === $value['installation_id'];
	}

	/**
	 * Normalizes the complete option written by the verified exchange path.
	 *
	 * @param array<string, mixed> $value Candidate option.
	 * @return array<string, mixed>
	 */
	private function normalize_verified_connection( $value ) {
		$tenant_identifier = $this->normalize_identifier( isset( $value['tenant_identifier'] ) ? $value['tenant_identifier'] : '' );
		return array(
			'local_enabled'     => true === ( isset( $value['local_enabled'] ) ? $value['local_enabled'] : false ) && '' !== $tenant_identifier,
			'identifier_type'   => 'id',
			'tenant_identifier' => $tenant_identifier,
			'site_instance_id'  => $this->normalize_uuid( isset( $value['site_instance_id'] ) ? $value['site_instance_id'] : '' ),
			'tenant_name'       => sanitize_text_field( isset( $value['tenant_name'] ) ? (string) $value['tenant_name'] : '' ),
			'installation_id'   => $this->normalize_identifier( isset( $value['installation_id'] ) ? $value['installation_id'] : '' ),
			'installation_token' => $this->normalize_installation_token( isset( $value['installation_token'] ) ? $value['installation_token'] : '' ),
			'connected_at'      => sanitize_text_field( isset( $value['connected_at'] ) ? (string) $value['connected_at'] : '' ),
		);
	}

	/**
	 * Extracts a safe identifier from the hosted embed code.
	 *
	 * Pasted HTML is never stored or rendered. Only the allowlisted type and
	 * identifier are returned.
	 *
	 * @param string $value Embed code or bare identifier.
	 * @return array{type: string, identifier: string}|null
	 */
	public function parse_connection_code( $value ) {
		$value = trim( (string) $value );
		if ( '' === $value ) {
			return null;
		}

		if ( 1 === preg_match( self::EMBED_REGEX, $value, $matches ) ) {
			if ( false !== strpos( $value, '<' ) && 1 !== preg_match( self::EMBED_SOURCE_REGEX, $value ) ) {
				return null;
			}

			return array(
				'type'       => $this->normalize_identifier_type( $matches[1] ),
				'identifier' => $this->normalize_identifier( $matches[3] ),
			);
		}

		$identifier = $this->normalize_identifier( $value );
		if ( '' === $identifier ) {
			return null;
		}

		return array(
			'type'       => 'slug',
			'identifier' => $identifier,
		);
	}

	/**
	 * Accepts exactly the identifier grammar supported by the public API.
	 *
	 * @param mixed $value Candidate identifier.
	 * @return string
	 */
	public function normalize_identifier( $value ) {
		if ( ! is_string( $value ) && ! is_numeric( $value ) ) {
			return '';
		}

		$value = trim( (string) $value );
		return 1 === preg_match( self::IDENTIFIER_REGEX, $value ) ? $value : '';
	}

	/** @param mixed $value Scoped installation JWT. @return string */
	public function normalize_installation_token( $value ) {
		$value = is_string( $value ) ? trim( $value ) : '';
		if ( strlen( $value ) > 4096 ) {
			return '';
		}
		return 1 === preg_match( '/\A[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\z/', $value ) ? $value : '';
	}

	/**
	 * Limits the script attribute name to the two supported variants.
	 *
	 * @param mixed $value Candidate type.
	 * @return string
	 */
	public function normalize_identifier_type( $value ) {
		return 'id' === strtolower( (string) $value ) ? 'id' : 'slug';
	}

	/** @param mixed $value Candidate UUID. @return string */
	public function normalize_uuid( $value ) {
		$value = strtolower( trim( (string) $value ) );
		return 1 === preg_match( '/\A[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/', $value ) ? $value : '';
	}
}
