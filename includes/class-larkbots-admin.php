<?php
/**
 * WordPress admin screen for the Pilot connector.
 *
 * @package LarkBots_AI_Chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers and renders the LarkBots settings page.
 */
class LarkBots_AI_Chat_Admin {
	/** @var LarkBots_AI_Chat_Settings */
	private $settings;

	/** @var LarkBots_AI_Chat_Status|null */
	private $status;

	/** @var string */
	private $page_hook = '';

	/**
	 * @param LarkBots_AI_Chat_Settings $settings Settings service.
	 */
	public function __construct( $settings, $status = null ) {
		$this->settings = $settings;
		$this->status   = $status;
	}

	/** Registers WordPress hooks. */
	public function register_hooks() {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_init', array( $this, 'register_setting' ) );
		add_action( 'admin_init', array( $this, 'register_privacy_content' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'admin_post_larkbots_ai_chat_import_knowledge', array( $this, 'import_knowledge' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( LARKBOTS_AI_CHAT_FILE ), array( $this, 'action_links' ) );
	}

	/** Adds the page below Settings. */
	public function register_menu() {
		$this->page_hook = add_options_page(
			__( 'LarkBots AI Chat', 'larkbots-ai-chat' ),
			__( 'LarkBots', 'larkbots-ai-chat' ),
			'manage_options',
			'larkbots-ai-chat',
			array( $this, 'render_page' )
		);
	}

	/**
	 * Loads styling only on this plugin's settings page.
	 *
	 * @param string $hook_suffix Current admin page hook.
	 */
	public function enqueue_assets( $hook_suffix ) {
		if ( '' === $this->page_hook || $hook_suffix !== $this->page_hook ) {
			return;
		}

		wp_enqueue_style(
			'larkbots-ai-chat-admin',
			plugins_url( 'admin/css/larkbots-admin.css', LARKBOTS_AI_CHAT_FILE ),
			array(),
			LARKBOTS_AI_CHAT_VERSION
		);
	}

	/** Registers the single local option with strict sanitization. */
	public function register_setting() {
		$this->settings->ensure_option();

		register_setting(
			'larkbots_ai_chat',
			LarkBots_AI_Chat_Settings::OPTION_KEY,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this->settings, 'sanitize' ),
				'default'           => $this->settings->defaults(),
				'show_in_rest'      => false,
			)
		);
	}

	/** Adds suggested privacy policy text in WordPress. */
	public function register_privacy_content() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}

		$content = '<p>' . esc_html__( 'When LarkBots AI Chat is configured and enabled, public pages load a script from www.larkbots.com. Visitors who use the chat send the page URL, a generated visitor identifier, messages, and attachments to LarkBots. When the plugin is not configured or is disabled, it does not load that script on public pages.', 'larkbots-ai-chat' ) . '</p>';
		$content .= '<p>' . esc_html__( 'When an administrator opens the connected plugin settings page, the WordPress server requests business-wide AI reply usage from LarkBots with a scoped installation credential and caches the response for ten minutes.', 'larkbots-ai-chat' ) . '</p>';
		$content .= '<p>' . esc_html__( 'If an administrator explicitly selects Import this WordPress site or Update knowledge, LarkBots reads a small set of public pages from this connected site and stores their text as the business knowledge source. Drafts, private pages, WordPress users, comments, and media library contents are not sent by the plugin.', 'larkbots-ai-chat' ) . '</p>';
		$content .= '<p><a href="https://www.larkbots.com/privacy">' . esc_html__( 'LarkBots Privacy Policy', 'larkbots-ai-chat' ) . '</a></p>';

		wp_add_privacy_policy_content( 'LarkBots AI Chat', wp_kses_post( $content ) );
	}

	/**
	 * Adds a direct Settings link on the Plugins screen.
	 *
	 * @param array<int, string> $links Existing plugin links.
	 * @return array<int, string>
	 */
	public function action_links( $links ) {
		$url = admin_url( 'options-general.php?page=larkbots-ai-chat' );
		array_unshift(
			$links,
			'<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'larkbots-ai-chat' ) . '</a>'
		);
		return $links;
	}

	/** Handles an explicit, nonce-protected public-site knowledge import. */
	public function import_knowledge() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to import LarkBots knowledge.', 'larkbots-ai-chat' ) );
		}
		check_admin_referer( 'larkbots_ai_chat_import_knowledge' );
		$result = $this->status ? $this->status->import_site() : array( 'success' => false, 'error' => 'request' );
		$outcome = ! empty( $result['success'] ) ? 'success' : ( isset( $result['error'] ) ? sanitize_key( $result['error'] ) : 'request' );
		wp_safe_redirect(
			admin_url( 'options-general.php?page=larkbots-ai-chat&larkbots_knowledge=' . rawurlencode( $outcome ) )
		);
		exit;
	}

	/** Renders the settings page. */
	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to manage LarkBots.', 'larkbots-ai-chat' ) );
		}

		$value           = $this->settings->get();
		$is_connected    = '' !== $value['tenant_identifier'];
		$connection_code = $is_connected ? $value['tenant_identifier'] : '';
		$connect_url = wp_nonce_url(
			admin_url( 'admin-post.php?action=larkbots_ai_chat_connect' ),
			'larkbots_ai_chat_connect'
		);
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- These read-only notices are set by the plugin's nonce-protected actions.
		$query_args         = wp_unslash( $_GET );
		$connection_error   = isset( $query_args['larkbots_error'] ) ? sanitize_key( $query_args['larkbots_error'] ) : '';
		$knowledge_outcome  = isset( $query_args['larkbots_knowledge'] ) ? sanitize_key( $query_args['larkbots_knowledge'] ) : '';
		$inbox_url         = 'https://www.larkbots.com/admin/inbox';
		$chat_url          = 'https://www.larkbots.com/admin/settings/ai/chat';
		$appearance_url    = 'https://www.larkbots.com/admin/settings/ai/appearance';
		$knowledge_url     = 'https://www.larkbots.com/admin/settings/ai/knowledge';
		$locale            = LarkBots_AI_Chat_Connection::connect_locale( get_user_locale() );
		$help_prefix       = '' !== $locale && 'en-US' !== $locale ? '/' . strtolower( $locale ) : '';
		$help_url          = 'https://www.larkbots.com' . $help_prefix . '/help/connect-wordpress';
		$logo_url          = plugins_url( 'assets/larkbots-logo.png', LARKBOTS_AI_CHAT_FILE );
		$status_class      = $value['local_enabled'] ? 'larkbots-status larkbots-status-success' : 'larkbots-status';
		$connected_at      = $value['connected_at'];
		$connected_time    = strtotime( $connected_at );
		$business_status   = $is_connected && $this->status ? $this->status->get() : null;
		if ( false !== $connected_time && function_exists( 'wp_date' ) ) {
			$connected_at = wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $connected_time );
		}
		?>
		<div class="wrap larkbots-onboarding">
			<header class="larkbots-brand-header">
				<img class="larkbots-brand-logo" src="<?php echo esc_url( $logo_url ); ?>" width="64" height="64" alt="">
				<div>
					<h1><?php echo esc_html( $is_connected ? __( 'LarkBots AI Chat', 'larkbots-ai-chat' ) : __( 'Set up LarkBots AI Chat', 'larkbots-ai-chat' ) ); ?></h1>
					<p class="larkbots-intro">
						<?php echo esc_html( $is_connected ? __( 'Manage this WordPress site connection and continue setup in LarkBots.', 'larkbots-ai-chat' ) : __( 'Connect your account and turn on chat. New users can create a free LarkBots account with Google, Apple, or email during connection.', 'larkbots-ai-chat' ) ); ?>
					</p>
				</div>
			</header>

			<?php settings_errors( LarkBots_AI_Chat_Settings::OPTION_KEY ); ?>
			<?php if ( $connection_error ) : ?>
				<div class="notice notice-error"><p><?php echo esc_html__( 'LarkBots could not complete the secure connection. Please try again. If the problem continues, use the manual connection option below.', 'larkbots-ai-chat' ); ?></p></div>
			<?php endif; ?>
			<?php if ( 'success' === $knowledge_outcome ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php echo esc_html__( 'This WordPress site is now available to your LarkBots AI as a knowledge source.', 'larkbots-ai-chat' ); ?></p></div>
			<?php elseif ( 'reconnect' === $knowledge_outcome ) : ?>
				<div class="notice notice-warning"><p><?php echo esc_html__( 'Reconnect LarkBots once to enable secure site knowledge import.', 'larkbots-ai-chat' ); ?></p></div>
			<?php elseif ( 'limit' === $knowledge_outcome ) : ?>
				<div class="notice notice-error"><p><?php echo esc_html__( 'Your plan has reached its knowledge source limit. Remove a source or change plan before importing this site.', 'larkbots-ai-chat' ); ?></p></div>
			<?php elseif ( 'billing' === $knowledge_outcome ) : ?>
				<div class="notice notice-error"><p><?php echo esc_html__( 'Knowledge cannot be updated while the LarkBots account is read-only. Renew the subscription and try again.', 'larkbots-ai-chat' ); ?></p></div>
			<?php elseif ( $knowledge_outcome ) : ?>
				<div class="notice notice-error"><p><?php echo esc_html__( 'LarkBots could not import this site. Check that its public pages are reachable, then try again.', 'larkbots-ai-chat' ); ?></p></div>
			<?php endif; ?>

			<?php if ( $is_connected ) : ?>
				<div class="<?php echo esc_attr( $status_class ); ?>">
					<div>
						<strong><?php echo esc_html( $value['local_enabled'] ? __( 'Chat is enabled on this WordPress site.', 'larkbots-ai-chat' ) : __( 'LarkBots is connected. Website chat is turned off locally.', 'larkbots-ai-chat' ) ); ?></strong>
						<p><?php echo esc_html__( 'Global chat behavior and appearance remain managed in LarkBots.', 'larkbots-ai-chat' ); ?></p>
					</div>
					<?php if ( $value['local_enabled'] ) : ?>
						<a class="button button-primary" href="<?php echo esc_url( home_url( '/' ) ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html__( 'Preview chat', 'larkbots-ai-chat' ); ?></a>
					<?php endif; ?>
				</div>

				<div class="larkbots-dashboard">
					<section class="larkbots-panel">
						<h2><?php echo esc_html__( 'Connection', 'larkbots-ai-chat' ); ?></h2>
						<dl class="larkbots-details">
							<div><dt><?php echo esc_html__( 'Business', 'larkbots-ai-chat' ); ?></dt><dd><?php echo esc_html( $value['tenant_name'] ? $value['tenant_name'] : $value['tenant_identifier'] ); ?></dd></div>
							<div><dt><?php echo esc_html__( 'Website', 'larkbots-ai-chat' ); ?></dt><dd><?php echo esc_html( home_url( '/' ) ); ?></dd></div>
							<div><dt><?php echo esc_html__( 'Connection', 'larkbots-ai-chat' ); ?></dt><dd><span class="larkbots-badge"><?php echo esc_html__( 'Connected', 'larkbots-ai-chat' ); ?></span></dd></div>
							<?php if ( $connected_at ) : ?><div><dt><?php echo esc_html__( 'Connected at', 'larkbots-ai-chat' ); ?></dt><dd><?php echo esc_html( $connected_at ); ?></dd></div><?php endif; ?>
							<div><dt><?php echo esc_html__( 'Plugin version', 'larkbots-ai-chat' ); ?></dt><dd><?php echo esc_html( LARKBOTS_AI_CHAT_VERSION ); ?></dd></div>
						</dl>
					</section>

					<section class="larkbots-panel larkbots-usage-panel">
						<h2><?php echo esc_html__( 'AI reply usage', 'larkbots-ai-chat' ); ?></h2>
						<?php if ( is_array( $business_status ) ) : ?>
							<?php
							$usage_limit     = $business_status['limit'];
							$usage_percent   = null === $business_status['percent'] ? 0 : (int) $business_status['percent'];
							$usage_class     = 'larkbots-usage-' . $business_status['status'];
							$reset_label     = $business_status['reset_at'];
							$reset_timestamp = strtotime( $reset_label );
							if ( false !== $reset_timestamp && function_exists( 'wp_date' ) ) {
								$reset_label = wp_date( get_option( 'date_format' ), $reset_timestamp );
							}
							?>
							<div class="larkbots-usage <?php echo esc_attr( $usage_class ); ?>">
								<div class="larkbots-usage-value">
									<strong><?php echo esc_html( (string) $business_status['used'] ); ?></strong>
									<span aria-hidden="true"> / </span>
									<span><?php echo esc_html( null === $usage_limit ? __( 'Unlimited', 'larkbots-ai-chat' ) : (string) $usage_limit ); ?></span>
								</div>
								<?php if ( null !== $usage_limit ) : ?>
									<div class="larkbots-progress" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?php echo esc_attr( (string) $usage_percent ); ?>">
										<span style="width: <?php echo esc_attr( (string) $usage_percent ); ?>%"></span>
									</div>
									<p><strong>
										<?php
										/* translators: %d: Number of AI replies remaining. */
										echo esc_html( sprintf( __( '%d AI replies remaining', 'larkbots-ai-chat' ), $business_status['remaining'] ) );
										?>
									</strong></p>
								<?php endif; ?>
								<?php if ( 'warning' === $business_status['status'] ) : ?>
									<p><?php echo esc_html__( 'Your business is close to its included AI reply limit.', 'larkbots-ai-chat' ); ?></p>
								<?php elseif ( 'exhausted' === $business_status['status'] ) : ?>
									<p><?php echo esc_html__( 'AI replies are paused. New questions that need AI will be handed to your team.', 'larkbots-ai-chat' ); ?></p>
								<?php endif; ?>
								<?php if ( $reset_label ) : ?>
									<p class="description">
										<?php
										/* translators: %s: Date when the AI reply allowance resets. */
										echo esc_html( sprintf( __( 'Resets %s.', 'larkbots-ai-chat' ), $reset_label ) );
										?>
									</p>
								<?php endif; ?>
							</div>
							<p class="description"><?php echo esc_html__( 'Business-wide usage shared by every connected website and the merchant App.', 'larkbots-ai-chat' ); ?></p>
							<a class="button" href="<?php echo esc_url( $business_status['manage_url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html__( 'View usage and plan', 'larkbots-ai-chat' ); ?></a>
						<?php else : ?>
							<p><?php echo esc_html__( 'Usage is available after reconnecting this site with the latest secure connection.', 'larkbots-ai-chat' ); ?></p>
							<a class="button" href="<?php echo esc_url( $connect_url ); ?>"><?php echo esc_html__( 'Reconnect LarkBots', 'larkbots-ai-chat' ); ?></a>
						<?php endif; ?>
					</section>

					<section class="larkbots-panel larkbots-knowledge-panel">
						<h2><?php echo esc_html__( 'Site knowledge', 'larkbots-ai-chat' ); ?></h2>
						<?php if ( is_array( $business_status ) && ! empty( $business_status['site_knowledge_imported'] ) ) : ?>
							<p><span class="larkbots-badge"><?php echo esc_html__( 'Imported', 'larkbots-ai-chat' ); ?></span></p>
							<p><?php echo esc_html__( 'LarkBots can answer from this site’s public pages. Updating replaces the saved copy for this domain.', 'larkbots-ai-chat' ); ?></p>
							<?php
							$knowledge_updated_at = $business_status['site_knowledge_updated_at'];
							$knowledge_updated_time = strtotime( $knowledge_updated_at );
							if ( false !== $knowledge_updated_time && function_exists( 'wp_date' ) ) {
								$knowledge_updated_at = wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $knowledge_updated_time );
							}
							?>
							<?php if ( $knowledge_updated_at ) : ?>
								<p class="description">
									<?php
									/* translators: %s: Date and time when site knowledge was last updated. */
									echo esc_html( sprintf( __( 'Last updated %s.', 'larkbots-ai-chat' ), $knowledge_updated_at ) );
									?>
								</p>
							<?php endif; ?>
						<?php else : ?>
							<p><?php echo esc_html__( 'Import this site’s public homepage and a few related pages so AI can answer common questions. This uses one knowledge source on your plan.', 'larkbots-ai-chat' ); ?></p>
						<?php endif; ?>
						<?php if ( is_array( $business_status ) && ! empty( $business_status['can_import_knowledge'] ) ) : ?>
							<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
								<input type="hidden" name="action" value="larkbots_ai_chat_import_knowledge">
								<?php wp_nonce_field( 'larkbots_ai_chat_import_knowledge' ); ?>
								<button type="submit" class="button"><?php echo esc_html( ! empty( $business_status['site_knowledge_imported'] ) ? __( 'Update knowledge', 'larkbots-ai-chat' ) : __( 'Import this WordPress site', 'larkbots-ai-chat' ) ); ?></button>
							</form>
						<?php else : ?>
							<p class="description"><?php echo esc_html__( 'Reconnect once to authorize secure import for this site.', 'larkbots-ai-chat' ); ?></p>
							<a class="button" href="<?php echo esc_url( $connect_url ); ?>"><?php echo esc_html__( 'Reconnect LarkBots', 'larkbots-ai-chat' ); ?></a>
						<?php endif; ?>
					</section>

					<section class="larkbots-panel">
						<h2><?php echo esc_html__( 'Manage LarkBots', 'larkbots-ai-chat' ); ?></h2>
						<p><?php echo esc_html__( 'These settings apply across your connected websites and stay synchronized with the merchant App.', 'larkbots-ai-chat' ); ?></p>
						<div class="larkbots-actions larkbots-actions-stack">
							<a class="button button-primary" href="<?php echo esc_url( $inbox_url ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html__( 'Open Inbox', 'larkbots-ai-chat' ); ?></a>
							<a class="button" href="<?php echo esc_url( $appearance_url ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html__( 'Customize chat', 'larkbots-ai-chat' ); ?></a>
							<a class="button" href="<?php echo esc_url( $knowledge_url ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html__( 'Add knowledge', 'larkbots-ai-chat' ); ?></a>
						</div>
					</section>
				</div>

				<form action="options.php" method="post">
					<?php settings_fields( 'larkbots_ai_chat' ); ?>
					<div class="larkbots-steps">
						<section class="larkbots-step">
							<div class="larkbots-step-number" aria-hidden="true">2</div>
							<div>
								<h2><?php echo esc_html__( 'Website display', 'larkbots-ai-chat' ); ?></h2>
								<p><?php echo esc_html__( 'This switch controls only whether this WordPress site loads the LarkBots chat widget.', 'larkbots-ai-chat' ); ?></p>
								<label class="larkbots-toggle" for="larkbots-local-enabled">
									<input id="larkbots-local-enabled" name="<?php echo esc_attr( LarkBots_AI_Chat_Settings::OPTION_KEY ); ?>[local_enabled]" type="checkbox" value="1" <?php checked( true, $value['local_enabled'] ); ?>>
									<?php echo esc_html__( 'Show LarkBots chat on public pages', 'larkbots-ai-chat' ); ?>
								</label>
								<?php submit_button( __( 'Save website display', 'larkbots-ai-chat' ), 'primary', 'submit', false ); ?>
							</div>
						</section>

						<section class="larkbots-step">
							<div class="larkbots-step-number" aria-hidden="true">3</div>
							<div>
								<h2><?php echo esc_html__( 'Test and reply', 'larkbots-ai-chat' ); ?></h2>
								<p><?php echo esc_html__( 'Open your website, send a test message, then confirm that it appears in the LarkBots Inbox.', 'larkbots-ai-chat' ); ?></p>
								<div class="larkbots-actions">
									<a class="button" href="<?php echo esc_url( home_url( '/' ) ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html__( 'Preview chat', 'larkbots-ai-chat' ); ?></a>
									<a class="button" href="<?php echo esc_url( $inbox_url ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html__( 'Open Inbox', 'larkbots-ai-chat' ); ?></a>
								</div>
							</div>
						</section>
					</div>

					<details class="larkbots-advanced">
						<summary><?php echo esc_html__( 'Advanced connection tools', 'larkbots-ai-chat' ); ?></summary>
						<div class="larkbots-advanced-content">
							<p><?php echo esc_html__( 'Reconnect only when changing the LarkBots business or troubleshooting this installation.', 'larkbots-ai-chat' ); ?></p>
							<div class="larkbots-actions">
								<a class="button" href="<?php echo esc_url( $connect_url ); ?>"><?php echo esc_html__( 'Reconnect LarkBots', 'larkbots-ai-chat' ); ?></a>
								<a class="button" href="<?php echo esc_url( $chat_url ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html__( 'Chat behavior settings', 'larkbots-ai-chat' ); ?></a>
								<a class="button" href="<?php echo esc_url( $help_url ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html__( 'Get help', 'larkbots-ai-chat' ); ?></a>
							</div>
							<details class="larkbots-manual">
								<summary><?php echo esc_html__( 'Manual connection code', 'larkbots-ai-chat' ); ?></summary>
								<div class="larkbots-manual-content">
									<label class="screen-reader-text" for="larkbots-connection-code"><?php echo esc_html__( 'LarkBots connection code', 'larkbots-ai-chat' ); ?></label>
									<textarea id="larkbots-connection-code" class="large-text code larkbots-code" name="<?php echo esc_attr( LarkBots_AI_Chat_Settings::OPTION_KEY ); ?>[connection_code]" rows="4" autocomplete="off"><?php echo esc_textarea( $connection_code ); ?></textarea>
									<p class="description"><?php echo esc_html__( 'Changing this code can replace the current local connection. Use one-click reconnect whenever possible.', 'larkbots-ai-chat' ); ?></p>
								</div>
							</details>
						</div>
					</details>
				</form>
			<?php else : ?>
				<form action="options.php" method="post">
					<?php settings_fields( 'larkbots_ai_chat' ); ?>
					<div class="larkbots-steps">
					<section class="larkbots-step">
						<div class="larkbots-step-number" aria-hidden="true">1</div>
						<div>
							<h2><?php echo esc_html__( 'Connect LarkBots', 'larkbots-ai-chat' ); ?></h2>
							<p><?php echo esc_html__( 'A secure LarkBots window will open. Sign in or create a free account, confirm this website, and you will return here automatically.', 'larkbots-ai-chat' ); ?></p>
							<div class="larkbots-actions">
								<a class="button button-primary" href="<?php echo esc_url( $connect_url ); ?>"><?php echo esc_html__( 'Connect LarkBots', 'larkbots-ai-chat' ); ?></a>
							</div>
						</div>
					</section>

					<details class="larkbots-manual">
						<summary><?php echo esc_html__( 'Having trouble connecting? Use the manual connection code', 'larkbots-ai-chat' ); ?></summary>
						<div class="larkbots-manual-content">
							<p><?php echo esc_html__( 'In LarkBots Chat settings, copy the code under “Embed on your site” and paste it below.', 'larkbots-ai-chat' ); ?></p>
							<label class="screen-reader-text" for="larkbots-connection-code"><?php echo esc_html__( 'LarkBots connection code', 'larkbots-ai-chat' ); ?></label>
							<textarea
								id="larkbots-connection-code"
								class="large-text code larkbots-code"
								name="<?php echo esc_attr( LarkBots_AI_Chat_Settings::OPTION_KEY ); ?>[connection_code]"
								rows="4"
								autocomplete="off"
								placeholder="<?php echo esc_attr__( 'Paste the complete LarkBots embed code or business identifier', 'larkbots-ai-chat' ); ?>"
							><?php echo esc_textarea( $connection_code ); ?></textarea>
							<p class="description"><?php echo esc_html__( 'For safety, the plugin extracts and stores only your public business identifier. It never stores or runs pasted HTML.', 'larkbots-ai-chat' ); ?></p>
						</div>
					</details>

					<section class="larkbots-step">
						<div class="larkbots-step-number" aria-hidden="true">2</div>
						<div>
							<h2><?php echo esc_html__( 'Turn on website chat', 'larkbots-ai-chat' ); ?></h2>
							<label class="larkbots-toggle" for="larkbots-local-enabled">
								<input
									id="larkbots-local-enabled"
									name="<?php echo esc_attr( LarkBots_AI_Chat_Settings::OPTION_KEY ); ?>[local_enabled]"
									type="checkbox"
									value="1"
									<?php checked( true, $value['local_enabled'] ); ?>
								>
								<?php echo esc_html__( 'Show LarkBots chat on public pages', 'larkbots-ai-chat' ); ?>
							</label>
							<?php submit_button( __( 'Save settings', 'larkbots-ai-chat' ), 'primary', 'submit', false ); ?>
						</div>
					</section>
					</div>
				</form>
			<?php endif; ?>

			<div class="larkbots-manage">
				<?php if ( ! $is_connected ) : ?>
					<h2><?php echo esc_html__( 'Manage LarkBots', 'larkbots-ai-chat' ); ?></h2>
					<p>
						<a href="<?php echo esc_url( $inbox_url ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html__( 'Open Inbox', 'larkbots-ai-chat' ); ?></a>
						<span aria-hidden="true"> · </span>
						<a href="<?php echo esc_url( $chat_url ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html__( 'Chat settings', 'larkbots-ai-chat' ); ?></a>
						<span aria-hidden="true"> · </span>
						<a href="<?php echo esc_url( $help_url ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html__( 'Help', 'larkbots-ai-chat' ); ?></a>
					</p>
				<?php endif; ?>
				<p><?php echo esc_html__( 'Use the same LarkBots business account in the merchant App to receive and reply to website conversations.', 'larkbots-ai-chat' ); ?></p>
				<p class="description">
					<?php echo esc_html__( 'When enabled, public pages load widget.js from www.larkbots.com. Visitor page URLs, generated identifiers, chat messages, and attachments are processed by LarkBots.', 'larkbots-ai-chat' ); ?>
					<a href="https://www.larkbots.com/privacy" target="_blank" rel="noopener noreferrer"><?php echo esc_html__( 'Privacy Policy', 'larkbots-ai-chat' ); ?></a>
				</p>
			</div>
		</div>
		<?php
	}
}
