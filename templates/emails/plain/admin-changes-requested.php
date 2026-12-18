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
/* translators: %s: order number */
echo sprintf( esc_html__( 'The customer asked for changes to the proof for order #%s.', 'bekreon-for-woocommerce' ), esc_html( $order->get_order_number() ) ) . "\n\n";
echo esc_html( $proof['customer_comment'] ) . "\n\n";
echo esc_url_raw( $edit_url ) . "\n";
if ( $additional_content ) {
	echo "\n" . esc_html( wp_strip_all_tags( wptexturize( $additional_content ) ) ) . "\n";
}

echo "\n----------------------------------------\n\n";
echo wp_kses_post( apply_filters( 'woocommerce_email_footer_text', get_option( 'woocommerce_email_footer_text' ) ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce email template contract.
