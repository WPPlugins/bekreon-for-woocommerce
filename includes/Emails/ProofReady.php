<?php
/**
 * Customer email: a proof is ready, with the secure approval link.
 *
 * @package Bekreon
 */

declare(strict_types=1);

namespace VProdukter\Bekreon\Emails;

use VProdukter\Bekreon\ProofRepository;
use VProdukter\Bekreon\Token;

/**
 * Sent to the customer when the shop sends a proof.
 */
final class ProofReady extends BaseEmail {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->setup(
			'bekreon_proof_ready',
			__( 'Logo proof ready', 'bekreon-for-woocommerce' ),
			__( 'Sent to the customer when you send a logo proof. Contains the secure approval link.', 'bekreon-for-woocommerce' ),
			'customer-proof-ready',
			true
		);
		parent::__construct();
	}

	/**
	 * Default subject.
	 *
	 * @return string
	 */
	public function get_default_subject(): string {
		return __( 'Your logo proof for order #{order_number} is ready', 'bekreon-for-woocommerce' );
	}

	/**
	 * Default heading.
	 *
	 * @return string
	 */
	public function get_default_heading(): string {
		return __( 'Please approve your logo proof', 'bekreon-for-woocommerce' );
	}

	/**
	 * Default additional content.
	 *
	 * @return string
	 */
	public function get_default_additional_content(): string {
		return __( 'Nothing is printed until you approve the proof.', 'bekreon-for-woocommerce' );
	}

	/**
	 * Send the email. The raw token is only used to build the link and is not stored.
	 *
	 * @param string    $proof_id  Proof id.
	 * @param \WC_Order $order     Order.
	 * @param string    $raw_token Raw token.
	 * @return void
	 */
	public function trigger( string $proof_id, \WC_Order $order, string $raw_token ): void {
		$proof = ProofRepository::find( $order, $proof_id );
		if ( null === $proof ) {
			return;
		}
		$this->setup_locale();
		$this->object                         = $order;
		$this->recipient                      = $order->get_billing_email();
		$this->placeholders['{order_number}'] = $order->get_order_number();
		$this->context                        = array(
			'approval_url' => Token::url( $order->get_id(), $raw_token ),
			'expires'      => '' !== $proof['token_expires_at'] ? wp_date( get_option( 'date_format' ), (int) strtotime( $proof['token_expires_at'] . ' UTC' ) ) : '',
			'proof'        => $proof,
			'line_label'   => null !== $proof['item_id'] ? \VProdukter\Bekreon\Integration\Embleon::line_label( $order, (int) $proof['item_id'] ) : null,
		);
		$this->deliver( $order );
		$this->restore_locale();
		$this->context = array();
	}
}
