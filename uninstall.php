<?php
/**
 * Removes only this plugin's local WordPress data.
 *
 * LarkBots cloud businesses, subscriptions, conversations, customers, and
 * merchant App accounts are intentionally not deleted here.
 *
 * @package LarkBots_AI_Chat
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}
$larkbots_ai_chat_option_key           = 'larkbots_ai_chat_settings';
$larkbots_ai_chat_transient_key        = 'larkbots_ai_chat_connect';
$larkbots_ai_chat_status_transient_key = 'larkbots_ai_chat_status';

if ( is_multisite() ) {
	$larkbots_ai_chat_site_ids = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);

	foreach ( $larkbots_ai_chat_site_ids as $larkbots_ai_chat_site_id ) {
		switch_to_blog( (int) $larkbots_ai_chat_site_id );
		delete_option( $larkbots_ai_chat_option_key );
		delete_transient( $larkbots_ai_chat_transient_key );
		delete_transient( $larkbots_ai_chat_status_transient_key );
		restore_current_blog();
	}
} else {
	delete_option( $larkbots_ai_chat_option_key );
	delete_transient( $larkbots_ai_chat_transient_key );
	delete_transient( $larkbots_ai_chat_status_transient_key );
}
