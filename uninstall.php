<?php
/**
 * Uninstall HyperDrop: remove its tables, settings and product/category settings.
 * Order history (the access code saved on order items) is kept on purpose.
 *
 * @package HyperDrop
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange -- uninstall cleanup of this plugin's own data.
$hyperdrop_tables = array( $wpdb->prefix . 'hyperdrop_codes', $wpdb->prefix . 'hyperdrop_redemptions' );
foreach ( $hyperdrop_tables as $hyperdrop_table ) {
	$wpdb->query( "DROP TABLE IF EXISTS {$hyperdrop_table}" );
}

$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( 'hyperdrop_' ) . '%' ) );
$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE %s", $wpdb->esc_like( '_hyperdrop_' ) . '%' ) );
$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->termmeta} WHERE meta_key LIKE %s", $wpdb->esc_like( '_hyperdrop_' ) . '%' ) );
$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE %s", $wpdb->esc_like( '_hyperdrop_' ) . '%' ) );
// phpcs:enable

wp_unschedule_hook( 'hyperdrop_drop_started' );
