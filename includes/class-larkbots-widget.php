<?php
/**
 * Public widget loader.
 *
 * @package LarkBots_AI_Chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/**
 * Enqueues the existing hosted LarkBots widget on eligible public pages.
 */
class LarkBots_AI_Chat_Widget {
	const SCRIPT_HANDLE = 'larkbots-widget';
	const SCRIPT_URL    = 'https://www.larkbots.com/widget.js?v=wordpress';

	/**
	 * Settings service.
	 *
	 * @var LarkBots_AI_Chat_Settings
	 */
	private $settings;

	/**
	 * @param LarkBots_AI_Chat_Settings $settings Settings service.
	 */
	public function __construct( $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Registers WordPress hooks.
	 *
	 * @return void
	 */
	public function register_hooks() {
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue' ) );
		add_filter( 'script_loader_tag', array( $this, 'script_tag' ), 10, 3 );
	}

	/**
	 * Whether the current request may load the public widget.
	 *
	 * @return bool
	 */
	public function should_enqueue() {
		if ( is_admin() || is_feed() || wp_doing_cron() ) {
			return false;
		}

		if ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) {
			return false;
		}

		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return false;
		}

		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			return false;
		}

		if ( function_exists( 'wp_login_url' ) && $this->is_login_request() ) {
			return false;
		}

		$value = $this->settings->get();
		return true === $value['local_enabled'] && '' !== $value['tenant_identifier'];
	}

	/**
	 * Enqueues the widget once on eligible requests.
	 *
	 * @return void
	 */
	public function enqueue() {
		if ( ! $this->should_enqueue() ) {
			return;
		}

		wp_enqueue_script( self::SCRIPT_HANDLE, self::SCRIPT_URL, array(), LARKBOTS_AI_CHAT_VERSION, true );
	}

	/**
	 * Adds the validated public tenant identifier only to this plugin's tag.
	 *
	 * @param string $tag    Generated script HTML.
	 * @param string $handle Registered script handle.
	 * @param string $src    Script URL supplied by WordPress.
	 * @return string
	 */
	public function script_tag( $tag, $handle, $src ) {
		if ( self::SCRIPT_HANDLE !== $handle ) {
			return $tag;
		}
		$script_url = wp_parse_url( html_entity_decode( $src, ENT_QUOTES, 'UTF-8' ) );
		if (
			! is_array( $script_url ) ||
			'https' !== ( isset( $script_url['scheme'] ) ? $script_url['scheme'] : '' ) ||
			'www.larkbots.com' !== ( isset( $script_url['host'] ) ? $script_url['host'] : '' ) ||
			'/widget.js' !== ( isset( $script_url['path'] ) ? $script_url['path'] : '' )
		) {
			return '';
		}

		$value = $this->settings->get();
		if ( true !== $value['local_enabled'] || '' === $value['tenant_identifier'] ) {
			return '';
		}

		$installation = '' !== $value['installation_id']
			? ' data-installation-id="' . esc_attr( $value['installation_id'] ) . '" data-integration-platform="wordpress"'
			: '';

		$attributes = sprintf(
			' data-tenant-%1$s="%2$s"%3$s data-larkbots-locale="auto" async',
			esc_attr( $value['identifier_type'] ),
			esc_attr( $value['tenant_identifier'] ),
			$installation
		);
		$replacement_count = 0;
		$tag = str_replace( ' src=', $attributes . ' src=', $tag, $replacement_count );

		return 1 === $replacement_count ? $tag : '';
	}

	/**
	 * Detects the WordPress login endpoint without relying on request input.
	 *
	 * @return bool
	 */
	private function is_login_request() {
		if ( ! isset( $_SERVER['SCRIPT_NAME'] ) || ! is_string( $_SERVER['SCRIPT_NAME'] ) ) {
			return false;
		}

		return 'wp-login.php' === basename( sanitize_text_field( wp_unslash( $_SERVER['SCRIPT_NAME'] ) ) );
	}
}
