<?php
/**
 * Admin email: the customer approved the proof.
 *
 * @package Bekreon
 */

declare(strict_types=1);

namespace VProdukter\Bekreon\Emails;

use VProdukter\Bekreon\Proof;
use VProdukter\Bekreon\ProofRepository;

/**
 * Sent to the shop when the customer approves.
 */
final class ProofApproved extends BaseEmail {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->setup(
			'bekreon_proof_approved',
			__( 'Logo proof approved', 'bekreon-for-woocommerce' ),
			__( 'Sent to the shop when a customer approves a logo proof.', 'bekreon-for-woocommerce' ),
			'admin-proof-approved',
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
		return __( '[{site_title}]: Proof approved for order #{order_number}', 'bekreon-for-woocommerce' );
	}

	/**
	 * Default heading.
	 *
	 * @return string
	 */
	public function get_default_heading(): string {
		return __( 'Proof approved', 'bekreon-for-woocommerce' );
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
	 * Send when the customer (not a shop user) approved.
	 *
	 * @param \WC_Order $order Order.
	 * @return void
	 */
	public function trigger( \WC_Order $order ): void {
		$approved = null;
		foreach ( ProofRepository::all( $order ) as $proof ) {
			if ( Proof::APPROVED === $proof['status'] && in_array( $proof['decided_via'], array( 'link', 'account' ), true ) ) {
				$approved = $proof;
			}
		}
		if ( null === $approved ) {
			return;
		}
		$this->setup_locale();
		$this->object                         = $order;
		$this->recipient                      = $this->get_option( 'recipient', get_option( 'admin_email' ) );
		$this->placeholders['{order_number}'] = $order->get_order_number();
		$this->context                        = array(
			'proof'    => $approved,
			'edit_url' => $order->get_edit_order_url(),
		);
		$this->deliver( $order );
		$this->restore_locale();
		$this->context = array();
	}
}
