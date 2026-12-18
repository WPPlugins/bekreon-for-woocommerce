<?php
/**
 * Bekreon email template. Override in your theme: bekreon-for-woocommerce/emails/
 *
 * @package Bekreon
 * @version 0.3.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

do_action( 'woocommerce_email_header', $email_heading, $email ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce email template contract.
?>
<p><?php
/* translators: 1: order number, 2: file name */
printf( esc_html__( 'The customer approved the proof for order #%1$s (%2$s). The order has moved on.', 'bekreon-for-woocommerce' ), esc_html( $order->get_order_number() ), esc_html( $proof['file_name'] ) );
?></p>
<p><a href="<?php echo esc_url( $edit_url ); ?>"><?php esc_html_e( 'Open the order', 'bekreon-for-woocommerce' ); ?></a></p>
<?php
if ( $additional_content ) {
	echo wp_kses_post( wpautop( wptexturize( $additional_content ) ) );
}

do_action( 'woocommerce_email_footer', $email ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce email template contract.
