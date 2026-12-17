<?php
/**
 * Removes MaisonTry data when the plugin is deleted (not when it's deactivated).
 *
 * @package TryOnMe
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'tryonme_settings' );
delete_transient( 'tryonme_status' );
wp_clear_scheduled_hook( 'tryonme_heartbeat' );

// Product and variation settings.
foreach ( array( '_tryonme_enabled', '_tryonme_category', '_tryonme_image_id' ) as $tryonme_meta_key ) {
	delete_post_meta_by_key( $tryonme_meta_key );
}

if ( function_exists( 'as_unschedule_all_actions' ) ) {
	as_unschedule_all_actions( '', array(), 'tryonme' );
}
// Order meta (_tryonme_device, _tryonme_reported) is kept with the merchant's order records.
