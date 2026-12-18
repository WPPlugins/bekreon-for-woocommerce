<?php
/**
 * Bekreon plain-text email template.
 *
 * @package Bekreon
 * @version 0.3.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

echo '= ' . esc_html( wp_strip_all_tags( $email_heading ) ) . " =\n\n";
/* translators: 1: order number, 2: file name */
echo sprintf( esc_html__( 'The customer approved the proof for order #%1$s (%2$s). The order has moved on.', 'bekreon-for-woocommerce' ), esc_html( $order->get_order_number() ), esc_html( $proof['file_name'] ) ) . "\n\n";
echo esc_url_raw( $edit_url ) . "\n";
if ( $additional_content ) {
	echo "\n" . esc_html( wp_strip_all_tags( wptexturize( $additional_content ) ) ) . "\n";
}

echo "\n----------------------------------------\n\n";
echo wp_kses_post( apply_filters( 'woocommerce_email_footer_text', get_option( 'woocommerce_email_footer_text' ) ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce email template contract.
