<?php
/**
 * Registers the WooCommerce email classes and connects them to the proof actions.
 *
 * @package Bekreon
 */

declare(strict_types=1);

namespace VProdukter\Bekreon;

use VProdukter\Bekreon\Emails\ChangesRequested;
use VProdukter\Bekreon\Emails\ProofApproved;
use VProdukter\Bekreon\Emails\ProofReady;

/**
 * Email wiring. WC_Email subclasses are loaded only after WooCommerce asks for them.
 */
final class Emails {

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_filter( 'woocommerce_email_classes', array( self::class, 'register' ) );
		add_action( 'bekreon_proof_sent', array( self::class, 'on_sent' ), 10, 3 );
		add_action( 'bekreon_order_approved', array( self::class, 'on_approved' ) );
		add_action( 'bekreon_order_changes_requested', array( self::class, 'on_changes' ), 10, 2 );
	}

	/**
	 * Add the three email classes.
	 *
	 * @param mixed $emails Email classes keyed by class name.
	 * @return array<string, \WC_Email>
	 */
	public static function register( $emails ): array {
		$emails                           = is_array( $emails ) ? $emails : array();
		$emails['Bekreon_Proof_Ready']    = new ProofReady();
		$emails['Bekreon_Proof_Approved'] = new ProofApproved();
		$emails['Bekreon_Changes']        = new ChangesRequested();
		return $emails;
	}

	/**
	 * Proof sent: email the customer the secure link.
	 *
	 * @param string    $proof_id  Proof id.
	 * @param \WC_Order $order     Order.
	 * @param string    $raw_token Raw token (used for the link only, never stored).
	 * @return void
	 */
	public static function on_sent( $proof_id, $order, $raw_token ): void {
		$email = self::email( 'Bekreon_Proof_Ready' );
		if ( $email instanceof ProofReady && $order instanceof \WC_Order ) {
			$email->trigger( (string) $proof_id, $order, (string) $raw_token );
		}
	}

	/**
	 * Order approved: tell the shop when the customer (not a shop user) approved.
	 *
	 * @param \WC_Order $order Order.
	 * @return void
	 */
	public static function on_approved( $order ): void {
		$email = self::email( 'Bekreon_Proof_Approved' );
		if ( $email instanceof ProofApproved && $order instanceof \WC_Order ) {
			$email->trigger( $order );
		}
	}

	/**
	 * Changes requested: tell the shop, with the comment.
	 *
	 * @param \WC_Order $order    Order.
	 * @param string    $proof_id Proof id.
	 * @return void
	 */
	public static function on_changes( $order, $proof_id ): void {
		$email = self::email( 'Bekreon_Changes' );
		if ( $email instanceof ChangesRequested && $order instanceof \WC_Order ) {
			$email->trigger( $order, (string) $proof_id );
		}
	}

	/**
	 * One registered email object.
	 *
	 * @param string $key Class key.
	 * @return \WC_Email|null
	 */
	private static function email( string $key ): ?\WC_Email {
		$mailer = WC()->mailer();
		return isset( $mailer->emails[ $key ] ) && $mailer->emails[ $key ] instanceof \WC_Email ? $mailer->emails[ $key ] : null;
	}
}
