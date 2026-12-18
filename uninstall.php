<?php
/**
 * Uninstall: remove data only when "Keep proofs and settings" is off.
 *
 * @package Bekreon
 */

declare(strict_types=1);

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$bekreon_settings = get_option( 'bekreon_settings', array() );
if ( ! is_array( $bekreon_settings ) || 'no' !== ( $bekreon_settings['keep_data'] ?? 'yes' ) ) {
	return;
}

if ( function_exists( 'wc_get_orders' ) ) {
	$bekreon_statuses = array_unique( array_merge( array_keys( wc_get_order_statuses() ), array( 'wc-awaiting-proof', 'wc-ready-to-print' ) ) );
	$bekreon_orders   = wc_get_orders(
		array(
			'limit'      => -1,
			'status'     => $bekreon_statuses,
			'return'     => 'objects',
			'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- One-off cleanup on uninstall.
				array(
					'key'     => '_bekreon_state',
					'compare' => 'EXISTS',
				),
			),
		)
	);

	foreach ( $bekreon_orders as $bekreon_order ) {
		if ( ! $bekreon_order instanceof WC_Order ) {
			continue;
		}
		// Orders still sitting in a Bekreon status go back to where they came from, so they are not left in an unregistered status.
		if ( in_array( $bekreon_order->get_status(), array( 'awaiting-proof', 'ready-to-print' ), true ) ) {
			$bekreon_back = (string) $bekreon_order->get_meta( '_bekreon_previous_status' );
			$bekreon_order->set_status( in_array( 'wc-' . $bekreon_back, array_keys( wc_get_order_statuses() ), true ) ? $bekreon_back : 'processing' );
		}
		$bekreon_order->delete_meta_data( '_bekreon_proofs' );
		$bekreon_order->delete_meta_data( '_bekreon_state' );
		$bekreon_order->delete_meta_data( '_bekreon_previous_status' );
		$bekreon_order->save();
	}
}

$bekreon_upload = wp_upload_dir( null, false );
$bekreon_root   = trailingslashit( $bekreon_upload['basedir'] ) . 'bekreon-for-woocommerce';
if ( is_dir( $bekreon_root ) ) {
	$bekreon_iterator = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $bekreon_root, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST );
	foreach ( $bekreon_iterator as $bekreon_item ) {
		if ( $bekreon_item->isDir() ) {
			rmdir( $bekreon_item->getPathname() ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
		} else {
			wp_delete_file( $bekreon_item->getPathname() );
		}
	}
	rmdir( $bekreon_root ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
}

delete_option( 'bekreon_settings' );
