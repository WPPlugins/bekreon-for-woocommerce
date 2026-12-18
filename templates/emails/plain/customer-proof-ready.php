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
/* translators: %s: customer first name */
echo sprintf( esc_html__( 'Hi %s,', 'bekreon-for-woocommerce' ), esc_html( $order->get_billing_first_name() ) ) . "\n\n";
/* translators: %s: order number */
echo sprintf( esc_html__( 'The logo proof for your order #%s is ready. Please check it and tell us if we can go ahead and print.', 'bekreon-for-woocommerce' ), esc_html( $order->get_order_number() ) ) . "\n\n";
if ( ! empty( $line_label ) ) {
	/* translators: %s: logo line name */
	echo sprintf( esc_html__( 'This proof is for: %s', 'bekreon-for-woocommerce' ), esc_html( $line_label ) ) . "\n\n";
}
echo esc_html__( 'View and approve your proof:', 'bekreon-for-woocommerce' ) . "\n" . esc_url_raw( $approval_url ) . "\n";
if ( $expires ) {
	/* translators: %s: expiry date */
	echo "\n" . sprintf( esc_html__( 'This link is valid until %s.', 'bekreon-for-woocommerce' ), esc_html( $expires ) ) . "\n";
}
if ( $additional_content ) {
	echo "\n" . esc_html( wp_strip_all_tags( wptexturize( $additional_content ) ) ) . "\n";
}

echo "\n----------------------------------------\n\n";
echo wp_kses_post( apply_filters( 'woocommerce_email_footer_text', get_option( 'woocommerce_email_footer_text' ) ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce email template contract.
