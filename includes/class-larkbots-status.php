<?php
/**
 * Reads the connected business status from LarkBots for WordPress admins.
 *
 * @package LarkBots_AI_Chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LarkBots_AI_Chat_Status {
	const STATUS_URL    = 'https://www.larkbots.com/api/public/integrations/wordpress/status';
	const IMPORT_URL    = 'https://www.larkbots.com/api/public/integrations/wordpress/knowledge/import';
	const TRANSIENT_KEY = 'larkbots_ai_chat_status';

	/** @var LarkBots_AI_Chat_Settings */
	private $settings;

	public function __construct( $settings ) {
		$this->settings = $settings;
	}

	/** @return array<string, mixed>|null */
	public function get() {
		$value = $this->settings->get();
		if ( '' === $value['installation_id'] || '' === $value['installation_token'] ) {
			return null;
		}
		$cached = get_transient( self::TRANSIENT_KEY );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$response = wp_remote_get(
			self::STATUS_URL,
			array(
				'timeout' => 8,
				'headers' => array(
					'Authorization' => 'Bearer ' . $value['installation_token'],
					'Accept'        => 'application/json',
				),
			)
		);
		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
			return null;
		}
		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $data ) || ! isset( $data['usage'] ) || ! is_array( $data['usage'] ) ) {
			return null;
		}
		$usage = $data['usage'];
		$capabilities = isset( $data['capabilities'] ) && is_array( $data['capabilities'] ) ? $data['capabilities'] : array();
		$site_knowledge = isset( $data['siteKnowledge'] ) && is_array( $data['siteKnowledge'] ) ? $data['siteKnowledge'] : array();
		$status = isset( $usage['status'] ) && in_array( $usage['status'], array( 'normal', 'warning', 'exhausted', 'unlimited' ), true ) ? $usage['status'] : 'normal';
		$normalized = array(
			'ai_enabled'   => ! empty( $data['aiEnabled'] ),
			'billing_state' => isset( $data['billingState'] ) ? sanitize_text_field( (string) $data['billingState'] ) : '',
			'used'         => max( 0, (int) ( isset( $usage['used'] ) ? $usage['used'] : 0 ) ),
			'limit'        => isset( $usage['limit'] ) && is_numeric( $usage['limit'] ) ? max( 0, (int) $usage['limit'] ) : null,
			'remaining'    => isset( $usage['remaining'] ) && is_numeric( $usage['remaining'] ) ? max( 0, (int) $usage['remaining'] ) : null,
			'percent'      => isset( $usage['percent'] ) && is_numeric( $usage['percent'] ) ? min( 100, max( 0, (int) $usage['percent'] ) ) : null,
			'status'       => $status,
			'reset_at'     => isset( $usage['resetAt'] ) ? sanitize_text_field( (string) $usage['resetAt'] ) : '',
			'manage_url'   => isset( $data['manageUrl'] ) ? esc_url_raw( (string) $data['manageUrl'] ) : 'https://www.larkbots.com/admin/billing',
			'can_import_knowledge' => ! empty( $capabilities['siteKnowledgeImport'] ),
			'site_knowledge_imported' => ! empty( $site_knowledge['imported'] ),
			'site_knowledge_source' => isset( $site_knowledge['source'] ) ? sanitize_text_field( (string) $site_knowledge['source'] ) : '',
			'site_knowledge_updated_at' => isset( $site_knowledge['updatedAt'] ) ? sanitize_text_field( (string) $site_knowledge['updatedAt'] ) : '',
		);
		set_transient( self::TRANSIENT_KEY, $normalized, 10 * MINUTE_IN_SECONDS );
		return $normalized;
	}

	/**
	 * Explicitly imports the public site bound to this installation.
	 *
	 * The cloud endpoint chooses the URL from the verified installation. The
	 * browser cannot supply or override a crawl target.
	 *
	 * @return array<string, mixed>
	 */
	public function import_site() {
		$value = $this->settings->get();
		if ( '' === $value['installation_id'] || '' === $value['installation_token'] ) {
			return array( 'success' => false, 'error' => 'reconnect' );
		}
		$response = wp_remote_post(
			self::IMPORT_URL,
			array(
				'timeout' => 45,
				'headers' => array(
					'Authorization' => 'Bearer ' . $value['installation_token'],
					'Accept'        => 'application/json',
					'Content-Type'  => 'application/json',
				),
				'body'    => '{}',
			)
		);
		if ( is_wp_error( $response ) ) {
			return array( 'success' => false, 'error' => 'request' );
		}
		$code = wp_remote_retrieve_response_code( $response );
		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( 200 !== $code ) {
			$message = is_array( $data ) && isset( $data['message'] ) ? (string) $data['message'] : '';
			if ( 'WORDPRESS_INSTALLATION_SCOPE_REQUIRED' === $message ) {
				return array( 'success' => false, 'error' => 'reconnect' );
			}
			if ( 'Knowledge source limit reached' === $message ) {
				return array( 'success' => false, 'error' => 'limit' );
			}
			if ( 'INTEGRATION_CONNECT_FORBIDDEN' === $message ) {
				return array( 'success' => false, 'error' => 'billing' );
			}
			return array( 'success' => false, 'error' => 'request' );
		}
		if ( ! is_array( $data ) || empty( $data['source'] ) || ! isset( $data['pages'] ) ) {
			return array( 'success' => false, 'error' => 'response' );
		}
		delete_transient( self::TRANSIENT_KEY );
		return array(
			'success'     => true,
			'source'      => sanitize_text_field( (string) $data['source'] ),
			'pages'       => max( 0, (int) $data['pages'] ),
			'imported_at' => isset( $data['importedAt'] ) ? sanitize_text_field( (string) $data['importedAt'] ) : '',
		);
	}
}
