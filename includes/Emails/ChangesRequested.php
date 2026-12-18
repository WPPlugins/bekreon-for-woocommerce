<?php
/**
 * Admin email: the customer asked for changes, with the comment.
 *
 * @package Bekreon
 */

declare(strict_types=1);

namespace VProdukter\Bekreon\Emails;

use VProdukter\Bekreon\ProofRepository;

/**
 * Sent to the shop when the customer asks for changes.
 */
final class ChangesRequested extends BaseEmail {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->setup(
			'bekreon_changes_requested',
			__( 'Logo proof: changes requested', 'bekreon-for-woocommerce' ),
			__( 'Sent to the shop when a customer asks for changes to a logo proof. Includes the comment.', 'bekreon-for-woocommerce' ),
			'admin-changes-requested',
			false
		);
		parent::__construct();
		$this->recipient = $this->get_option( 'recipient', get_option( 'admin_email' ) );
	}

	/**
	 * Default subject.
	 *
	 * @return string
	 */
	public function get_default_subject(): string {
		return __( '[{site_title}]: Changes requested for order #{order_number}', 'bekreon-for-woocommerce' );
	}

	/**
	 * Default heading.
	 *
	 * @return string
	 */
	public function get_default_heading(): string {
		return __( 'The customer asked for changes', 'bekreon-for-woocommerce' );
	}

	/**
	 * Add the recipient field.
	 *
	 * @return void
	 */
	public function init_form_fields(): void {
		parent::init_form_fields();
		$this->form_fields = array_merge(
			array(
				'recipient' => array(
					'title'       => __( 'Recipient(s)', 'bekreon-for-woocommerce' ),
					'type'        => 'text',
					'description' => __( 'Comma-separated email addresses. Defaults to the site admin email.', 'bekreon-for-woocommerce' ),
					'default'     => get_option( 'admin_email' ),
					'desc_tip'    => true,
				),
			),
			$this->form_fields
		);
	}

	/**
	 * Send the email.
	 *
	 * @param \WC_Order $order    Order.
	 * @param string    $proof_id Proof id.
	 * @return void
	 */
	public function trigger( \WC_Order $order, string $proof_id ): void {
		$proof = ProofRepository::find( $order, $proof_id );
		if ( null === $proof ) {
			return;
		}
		$this->setup_locale();
		$this->object                         = $order;
		$this->recipient                      = $this->get_option( 'recipient', get_option( 'admin_email' ) );
		$this->placeholders['{order_number}'] = $order->get_order_number();
		$this->context                        = array(
			'proof'    => $proof,
			'edit_url' => $order->get_edit_order_url(),
		);
		$this->deliver( $order );
		$this->restore_locale();
		$this->context = array();
	}
}
