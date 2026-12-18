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
/* translators: %s: order number */
printf( esc_html__( 'The customer asked for changes to the proof for order #%s.', 'bekreon-for-woocommerce' ), esc_html( $order->get_order_number() ) );
?></p>
<blockquote style="margin:16px 0;padding:12px 16px;border-left:4px solid #e63946;background:#f7f7f7;"><?php echo wp_kses_post( wpautop( esc_html( $proof['customer_comment'] ) ) ); ?></blockquote>
<p><a href="<?php echo esc_url( $edit_url ); ?>"><?php esc_html_e( 'Open the order', 'bekreon-for-woocommerce' ); ?></a></p>
<?php
if ( $additional_content ) {
	echo wp_kses_post( wpautop( wptexturize( $additional_content ) ) );
}

do_action( 'woocommerce_email_footer', $email ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce email template contract.
