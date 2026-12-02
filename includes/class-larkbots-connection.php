<?php
/**
 * One-click LarkBots authorization for WordPress.
 *
 * @package LarkBots_AI_Chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LarkBots_AI_Chat_Connection {
	const CONNECT_URL  = 'https://www.larkbots.com/integrations/wordpress/connect';
	const EXCHANGE_URL = 'https://www.larkbots.com/api/public/integrations/wordpress/exchange';
	const TRANSIENT_KEY = 'larkbots_ai_chat_connect';

	/** @var LarkBots_AI_Chat_Settings */
	private $settings;

	public function __construct( $settings ) {
		$this->settings = $settings;
	}

	public function register_hooks() {
		add_action( 'admin_post_larkbots_ai_chat_connect', array( $this, 'start' ) );
		add_action( 'admin_init', array( $this, 'maybe_complete' ) );
		add_filter( 'allowed_redirect_hosts', array( $this, 'allowed_redirect_hosts' ) );
	}

	/**
	 * Allows the fixed hosted authorization origin for safe redirects.
	 *
	 * @param array<int, string> $hosts Allowed redirect hosts.
	 * @return array<int, string>
	 */
	public function allowed_redirect_hosts( $hosts ) {
		$hosts[] = 'www.larkbots.com';
		return array_values( array_unique( $hosts ) );
	}

	public function start() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to connect LarkBots.', 'larkbots-ai-chat' ) );
		}
		check_admin_referer( 'larkbots_ai_chat_connect' );
		$this->settings->ensure_option();
		$value = $this->settings->get();
		if ( '' === $value['site_instance_id'] ) {
			$this->redirect_error( 'site_id' );
		}

		$state    = $this->random_base64url( 32 );
		$verifier = $this->random_base64url( 64 );
		$challenge = $this->pkce_challenge( $verifier );
		set_transient(
			self::TRANSIENT_KEY,
			array( 'state' => $state, 'verifier' => $verifier ),
			10 * MINUTE_IN_SECONDS
		);

		$query = array(
			'site_url'              => $this->site_origin(),
			'site_instance_id'      => $value['site_instance_id'],
			'redirect_uri'          => admin_url( 'options-general.php?page=larkbots-ai-chat' ),
			'state'                 => $state,
			'code_challenge'        => $challenge,
			'code_challenge_method' => 'S256',
			'plugin_version'        => LARKBOTS_AI_CHAT_VERSION,
			'wordpress_version'     => get_bloginfo( 'version' ),
		);
		$locale = $this->connect_locale( get_user_locale() );
		if ( '' !== $locale ) {
			$query['locale'] = $locale;
		}
		wp_safe_redirect( esc_url_raw( add_query_arg( $query, self::CONNECT_URL ) ) );
		exit;
	}

	/** Map a WordPress administrator's locale to a supported cloud locale. */
	public static function connect_locale( $locale ) {
		$normalized = strtolower( str_replace( '_', '-', $locale ) );
		$parts      = explode( '-', $normalized );
		if ( 'zh' === $parts[0] ) {
			$traditional = in_array( 'hant', $parts, true ) ||
				( ! in_array( 'hans', $parts, true ) && array_intersect( array( 'tw', 'hk', 'mo' ), $parts ) );
			return $traditional ? 'zh-TW' : 'zh-CN';
		}
		$locales = array( 'en' => 'en-US', 'es' => 'es-US', 'de' => 'de-DE', 'fr' => 'fr-FR', 'pt' => 'pt-BR', 'ja' => 'ja-JP' );
		return isset( $locales[ $parts[0] ] ) ? $locales[ $parts[0] ] : '';
	}

	public function maybe_complete() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The OAuth callback is verified by one-time state and PKCE below.
		$callback = wp_unslash( $_GET );
		if ( ! isset( $callback['page'], $callback['code'], $callback['state'] ) || 'larkbots-ai-chat' !== sanitize_key( $callback['page'] ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$pending = get_transient( self::TRANSIENT_KEY );
		$state = sanitize_text_field( $callback['state'] );
		if ( ! is_array( $pending ) || empty( $pending['state'] ) || ! $this->state_matches( $pending['state'], $state ) ) {
			delete_transient( self::TRANSIENT_KEY );
			$this->redirect_error( 'state' );
		}

		$value = $this->settings->get();
		$response = wp_remote_post(
			self::EXCHANGE_URL,
			array(
				'timeout' => 15,
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode(
					array(
						'code'            => sanitize_text_field( $callback['code'] ),
						'codeVerifier'    => $pending['verifier'],
						'siteUrl'         => $this->site_origin(),
						'siteInstanceId'  => $value['site_instance_id'],
						'pluginVersion'   => LARKBOTS_AI_CHAT_VERSION,
						'wordpressVersion' => get_bloginfo( 'version' ),
					)
				),
			)
		);
		delete_transient( self::TRANSIENT_KEY );
		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
			$this->redirect_error( 'exchange' );
		}
		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		$tenant_id = isset( $data['tenantId'] ) ? $this->settings->normalize_identifier( $data['tenantId'] ) : '';
		$installation_id = isset( $data['installationId'] ) ? $this->settings->normalize_identifier( $data['installationId'] ) : '';
		$installation_token = isset( $data['installationToken'] ) ? $this->settings->normalize_installation_token( $data['installationToken'] ) : '';
		if ( '' === $tenant_id || '' === $installation_id || '' === $installation_token ) {
			$this->redirect_error( 'response' );
		}
		$saved = $this->settings->save_verified_connection(
			array(
				'tenant_id'      => $tenant_id,
				'installation_id' => $installation_id,
				'installation_token' => $installation_token,
				'tenant_name'    => isset( $data['tenantName'] ) ? $data['tenantName'] : '',
				'connected_at'   => isset( $data['connectedAt'] ) ? $data['connectedAt'] : '',
			)
		);
		if ( ! $saved ) {
			$this->redirect_error( 'save' );
		}
		wp_safe_redirect( admin_url( 'options-general.php?page=larkbots-ai-chat&connected=1' ) );
		exit;
	}

	private function site_origin() {
		$parts = wp_parse_url( home_url( '/' ) );
		$origin = $parts['scheme'] . '://' . $parts['host'];
		if ( ! empty( $parts['port'] ) ) {
			$origin .= ':' . (int) $parts['port'];
		}
		return $origin;
	}

	private function random_base64url( $bytes ) {
		return $this->base64url( random_bytes( $bytes ) );
	}

	/** @param string $verifier PKCE verifier. @return string */
	public function pkce_challenge( $verifier ) {
		return $this->base64url( hash( 'sha256', (string) $verifier, true ) );
	}

	/** @param string $expected Stored state. @param string $received Callback state. @return bool */
	public function state_matches( $expected, $received ) {
		return is_string( $expected ) && is_string( $received ) && hash_equals( $expected, $received );
	}

	private function base64url( $value ) {
		return rtrim( strtr( base64_encode( $value ), '+/', '-_' ), '=' );
	}

	private function redirect_error( $code ) {
		wp_safe_redirect( admin_url( 'options-general.php?page=larkbots-ai-chat&larkbots_error=' . rawurlencode( $code ) ) );
		exit;
	}
}
