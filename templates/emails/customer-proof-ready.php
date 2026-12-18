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
/* translators: %s: customer first name */
printf( esc_html__( 'Hi %s,', 'bekreon-for-woocommerce' ), esc_html( $order->get_billing_first_name() ) );
?></p>
<p><?php
/* translators: %s: order number */
printf( esc_html__( 'The logo proof for your order #%s is ready. Please check it and tell us if we can go ahead and print.', 'bekreon-for-woocommerce' ), esc_html( $order->get_order_number() ) );
?></p>
<?php if ( ! empty( $line_label ) ) : ?>
<p><?php
/* translators: %s: logo line name */
printf( esc_html__( 'This proof is for: %s', 'bekreon-for-woocommerce' ), esc_html( $line_label ) );
?></p>
<?php endif; ?>
<p style="margin:24px 0;"><a href="<?php echo esc_url( $approval_url ); ?>" style="display:inline-block;padding:12px 20px;background:#1d3557;color:#fff;text-decoration:none;border-radius:4px;font-weight:bold;"><?php esc_html_e( 'View and approve your proof', 'bekreon-for-woocommerce' ); ?></a></p>
<?php if ( $expires ) : ?>
<p><?php
/* translators: %s: expiry date */
printf( esc_html__( 'This link is valid until %s.', 'bekreon-for-woocommerce' ), esc_html( $expires ) );
?></p>
<?php endif; ?>
<p><?php esc_html_e( 'You can approve it, or ask for changes and leave a comment.', 'bekreon-for-woocommerce' ); ?></p>
<?php
if ( $additional_content ) {
	echo wp_kses_post( wpautop( wptexturize( $additional_content ) ) );
}

do_action( 'woocommerce_email_footer', $email ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce email template contract.
