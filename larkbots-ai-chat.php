<?php
/**
 * Plugin Name:       LarkBots AI Chat
 * Description:       Add the LarkBots AI website chat to your WordPress site without editing code.
 * Version:           1.2.1
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            LarkBots
 * Author URI:        https://www.larkbots.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       larkbots-ai-chat
 * Domain Path:       /languages
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'LARKBOTS_AI_CHAT_VERSION', '1.2.1' );
define( 'LARKBOTS_AI_CHAT_FILE', __FILE__ );
define( 'LARKBOTS_AI_CHAT_DIR', plugin_dir_path( __FILE__ ) );

require_once LARKBOTS_AI_CHAT_DIR . 'includes/class-larkbots-settings.php';
require_once LARKBOTS_AI_CHAT_DIR . 'includes/class-larkbots-status.php';
require_once LARKBOTS_AI_CHAT_DIR . 'includes/class-larkbots-admin.php';
require_once LARKBOTS_AI_CHAT_DIR . 'includes/class-larkbots-connection.php';
require_once LARKBOTS_AI_CHAT_DIR . 'includes/class-larkbots-widget.php';

/**
 * Creates the local option with autoload disabled.
 *
 * Network activation does not enable chat on any site. Each site's settings
 * page also calls ensure_option() so multisite blogs are initialized lazily.
 *
 * @return void
 */
function larkbots_ai_chat_activate() {
	$settings = new LarkBots_AI_Chat_Settings();
	$settings->ensure_option();
}
register_activation_hook( LARKBOTS_AI_CHAT_FILE, 'larkbots_ai_chat_activate' );

/**
 * Boots the plugin after WordPress has loaded active plugins.
 *
 * @return void
 */
function larkbots_ai_chat_boot() {
	$settings = new LarkBots_AI_Chat_Settings();
	$status   = new LarkBots_AI_Chat_Status( $settings );
	$admin    = new LarkBots_AI_Chat_Admin( $settings, $status );
	$connection = new LarkBots_AI_Chat_Connection( $settings );
	$widget   = new LarkBots_AI_Chat_Widget( $settings );

	$admin->register_hooks();
	$connection->register_hooks();
	$widget->register_hooks();
}
add_action( 'plugins_loaded', 'larkbots_ai_chat_boot' );
