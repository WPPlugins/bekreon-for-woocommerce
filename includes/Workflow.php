<?php
/**
 * Proof actions: upload, send (holds the order), approve on behalf of the customer, delete.
 *
 * @package Bekreon
 */

declare(strict_types=1);

namespace VProdukter\Bekreon;

use VProdukter\Bekreon\Integration\Embleon;

/**
 * Business rules for proofs. Callers check the capability and nonce first.
 */
final class Workflow {
	/**
	 * Order statuses (without wc-) from which a proof may be sent.
	 *
	 * @return string[]
	 */
	public static function sendable_statuses(): array {
		$statuses = array( 'pending', 'on-hold', 'processing', Settings::status( 'hold_status' ) );

		/**
		 * Filters the order statuses that allow sending a proof.
		 *
		 * @param string[] $statuses Statuses without the wc- prefix.
		 */
		$filtered = apply_filters( 'bekreon_sendable_statuses', $statuses );
		return is_array( $filtered ) ? array_map( 'strval', $filtered ) : $statuses;
	}

	/**
	 * Store an uploaded proof on an order. It stays unsent until send().
	 *
	 * A proof is either a version for the whole order (item id 0) or one for a single Embleon logo
	 * line. Every upload becomes the next version of its scope and replaces the open one: the older
	 * link stops working and the record stays on the order as history. Only a proof that is already
	 * approved cannot be replaced.
	 *
	 * @param \WC_Order            $order   Order.
	 * @param array<string, mixed> $file    Sanitized upload entry (name, type, tmp_name, error, size).
	 * @param int                  $item_id Embleon logo line item id, or 0 for the whole order.
	 * @return array<string, mixed>|\WP_Error The new record.
	 */
	public static function upload( \WC_Order $order, array $file, int $item_id = 0 ) {
		if ( ! Embleon::has_logo_lines( $order ) ) {
			return new \WP_Error( 'bekreon_no_logo', __( 'This order has no Embleon logo lines.', 'bekreon-for-woocommerce' ) );
		}

		$scope = null;
		if ( $item_id > 0 ) {
			if ( null === Embleon::line_label( $order, $item_id ) ) {
				return new \WP_Error( 'bekreon_scope', __( 'That logo line is not on this order.', 'bekreon-for-woocommerce' ) );
			}
			$scope = $item_id;
		}

		$existing = ProofRepository::all( $order );
		$in_scope = array_values(
			array_filter(
				$existing,
				static fn( array $record ): bool => $record['item_id'] === $scope
			)
		);
		$last     = $in_scope ? end( $in_scope ) : null;
		if ( $last && Proof::APPROVED === $last['status'] ) {
			return new \WP_Error( 'bekreon_approved', __( 'This proof is already approved. A new version cannot be added.', 'bekreon-for-woocommerce' ) );
		}

		$stored = Storage::store( $file );
		if ( is_wp_error( $stored ) ) {
			return $stored;
		}

		$record = Proof::create(
			array_merge(
				$stored,
				array(
					'item_id'     => $scope,
					'version'     => count( $in_scope ) + 1,
					'uploaded_by' => get_current_user_id(),
					'parent_id'   => $last ? $last['id'] : null,
				)
			)
		);

		// A new version replaces the open one: the older link stops working and the record stays as history.
		$proofs = $existing;
		foreach ( $proofs as $i => $other ) {
			if ( $other['item_id'] === $scope && in_array( $other['status'], array( Proof::PENDING, Proof::CHANGES_REQUESTED ), true ) ) {
				$proofs[ $i ]['status']     = Proof::SUPERSEDED;
				$proofs[ $i ]['token_hash'] = '';
			}
		}
		$proofs[] = $record;
		ProofRepository::save_all( $order, $proofs );

		$label = null !== $scope ? Embleon::line_label( $order, $scope ) : null;
		$order->add_order_note(
			sprintf(
				/* translators: 1: version number, 2: file name, 3: scope (whole order or logo line) */
				__( 'Proof v%1$d uploaded for %3$s: %2$s. Not sent to the customer yet.', 'bekreon-for-woocommerce' ),
				$record['version'],
				$record['file_name'],
				null !== $label ? $label : __( 'the whole order', 'bekreon-for-woocommerce' )
			)
		);

		/**
		 * Fires after a proof is stored.
		 *
		 * @param string    $proof_id Proof id.
		 * @param \WC_Order $order    Order.
		 */
		do_action( 'bekreon_proof_uploaded', $record['id'], $order );
		return $record;
	}

	/**
	 * Send (or resend) a pending proof: new link token, hold the order.
	 *
	 * The raw token is passed to bekreon_proof_sent and then discarded.
	 *
	 * @param \WC_Order $order    Order.
	 * @param string    $proof_id Proof id.
	 * @return true|\WP_Error
	 */
	public static function send( \WC_Order $order, string $proof_id ) {
		$proof = ProofRepository::find( $order, $proof_id );
		if ( null === $proof || Proof::PENDING !== $proof['status'] ) {
			return new \WP_Error( 'bekreon_state', __( 'This proof cannot be sent in its current state.', 'bekreon-for-woocommerce' ) );
		}
		if ( ! in_array( $order->get_status(), self::sendable_statuses(), true ) ) {
			return new \WP_Error( 'bekreon_order_status', __( 'A proof cannot be sent while the order has this status.', 'bekreon-for-woocommerce' ) );
		}

		/**
		 * Filters how many days a proof link stays valid.
		 *
		 * @param int $days Days.
		 */
		$days  = max( 1, (int) apply_filters( 'bekreon_link_valid_days', (int) Settings::all()['link_valid_days'] ) );
		$token = Token::create( $days );

		$was_sent                  = '' !== $proof['sent_at'];
		$proof['token_hash']       = $token['hash'];
		$proof['token_expires_at'] = $token['expires_at'];
		$proof['sent_at']          = gmdate( 'Y-m-d H:i:s' );
		ProofRepository::put( $order, $proof );

		self::evaluate( $order );
		$hold = Settings::status( 'hold_status' );
		if ( $order->get_status() !== $hold ) {
			$order->update_meta_data( ProofRepository::META_PREVIOUS, $order->get_status() );
			$previous = $order->get_status();
			$order->save();
			$order->update_status(
				$hold,
				$was_sent
					? __( 'Proof link renewed.', 'bekreon-for-woocommerce' )
					: __( 'Proof sent for approval. Order held until the proof is approved.', 'bekreon-for-woocommerce' )
			);
			/**
			 * Fires when an order is put on hold for a proof.
			 *
			 * @param \WC_Order $order    Order.
			 * @param string    $previous Previous status without the wc- prefix.
			 */
			do_action( 'bekreon_order_held_for_proof', $order, $previous );
		} else {
			$order->save();
			$order->add_order_note( __( 'Proof link renewed.', 'bekreon-for-woocommerce' ) );
		}

		/**
		 * Fires when a proof is sent. The raw link token is available only here.
		 *
		 * @param string    $proof_id  Proof id.
		 * @param \WC_Order $order     Order.
		 * @param string    $raw_token Raw token. Never store or log it.
		 */
		do_action( 'bekreon_proof_sent', $proof_id, $order, $token['raw'] );
		return true;
	}

	/**
	 * Mark a sent proof approved on behalf of the customer (for example by phone).
	 *
	 * @param \WC_Order $order    Order.
	 * @param string    $proof_id Proof id.
	 * @return true|\WP_Error
	 */
	public static function approve_as_admin( \WC_Order $order, string $proof_id ) {
		$proof = ProofRepository::find( $order, $proof_id );
		if ( null === $proof || '' === $proof['sent_at'] || ! in_array( $proof['status'], array( Proof::PENDING, Proof::CHANGES_REQUESTED ), true ) ) {
			return new \WP_Error( 'bekreon_state', __( 'Only a sent proof can be approved.', 'bekreon-for-woocommerce' ) );
		}

		$proof['decided_by']  = get_current_user_id();
		$proof['decided_via'] = 'admin';
		$proof['decided_at']  = gmdate( 'Y-m-d H:i:s' );
		$proof['token_hash']  = '';
		self::finalize_approval( $order, $proof, __( 'Proof approved (recorded by a shop user on behalf of the customer).', 'bekreon-for-woocommerce' ) );
		return true;
	}

	/**
	 * Store an approved proof, recompute the order state, and move the order on when everything required is approved.
	 *
	 * @param \WC_Order            $order Order.
	 * @param array<string, mixed> $proof Proof with decided_* fields already set.
	 * @param string               $note  Order note used when the order moves to the approved status.
	 * @return void
	 */
	public static function finalize_approval( \WC_Order $order, array $proof, string $note ): void {
		$from            = $proof['status'];
		$proof['status'] = Proof::APPROVED;
		ProofRepository::put( $order, $proof );

		/**
		 * Fires when a proof status changes.
		 *
		 * @param string    $proof_id Proof id.
		 * @param string    $from     Old status.
		 * @param string    $to       New status.
		 * @param \WC_Order $order    Order.
		 */
		do_action( 'bekreon_proof_status_changed', $proof['id'], $from, Proof::APPROVED, $order );

		if ( ProofRepository::STATE_APPROVED === self::evaluate( $order ) ) {
			$order->update_status( Settings::status( 'approved_status' ), $note );
			/**
			 * Fires when every required proof is approved.
			 *
			 * @param \WC_Order $order Order.
			 */
			do_action( 'bekreon_order_approved', $order );
			return;
		}

		$label = null !== $proof['item_id'] ? Embleon::line_label( $order, (int) $proof['item_id'] ) : null;
		$order->add_order_note(
			sprintf(
				/* translators: %s: logo line name */
				__( 'Proof approved for %s. Waiting for the other proofs.', 'bekreon-for-woocommerce' ),
				null !== $label ? $label : __( 'this scope', 'bekreon-for-woocommerce' )
			)
		);
	}

	/**
	 * Recompute and store the overall proof state of an order.
	 *
	 * Approved means every current proof is approved. When the proofs are all per logo line, every logo line must have one;
	 * a proof for the whole order covers all lines.
	 *
	 * @param \WC_Order $order Order.
	 * @return string One of the ProofRepository::STATE_ constants.
	 */
	public static function evaluate( \WC_Order $order ): string {
		$current = ProofRepository::current( $order );
		$state   = ProofRepository::STATE_NONE;

		if ( $current ) {
			$statuses = array_column( $current, 'status' );
			$per_line = array_filter( $current, static fn( array $r ): bool => null !== $r['item_id'] );

			if ( in_array( Proof::CHANGES_REQUESTED, $statuses, true ) ) {
				$state = ProofRepository::STATE_CHANGES;
			} elseif ( count( array_unique( $statuses ) ) === 1 && Proof::APPROVED === $statuses[0] ) {
				$state = ProofRepository::STATE_APPROVED;
				if ( $per_line && count( $per_line ) === count( $current ) ) {
					// Only per-line proofs: every logo line needs its own approved proof.
					$have = array_map( static fn( array $r ): int => (int) $r['item_id'], $per_line );
					foreach ( Embleon::logo_lines( $order ) as $line ) {
						if ( ! in_array( $line['item_id'], $have, true ) ) {
							$state = ProofRepository::STATE_AWAITING;
						}
					}
				}
			} else {
				$state = ProofRepository::STATE_AWAITING;
			}
		}

		$order->update_meta_data( ProofRepository::META_STATE, $state );
		$order->save();
		return $state;
	}

	/**
	 * Delete a proof that was never sent.
	 *
	 * @param \WC_Order $order    Order.
	 * @param string    $proof_id Proof id.
	 * @return true|\WP_Error
	 */
	public static function delete_unsent( \WC_Order $order, string $proof_id ) {
		$proof = ProofRepository::find( $order, $proof_id );
		if ( null === $proof || '' !== $proof['sent_at'] ) {
			return new \WP_Error( 'bekreon_state', __( 'Only a proof that has not been sent can be removed.', 'bekreon-for-woocommerce' ) );
		}
		Storage::delete( $proof );
		ProofRepository::remove( $order, $proof_id );
		$order->add_order_note( __( 'Unsent proof removed.', 'bekreon-for-woocommerce' ) );
		return true;
	}

	/**
	 * Record the customer's decision on a pending proof. Single use: only a pending proof can be decided.
	 *
	 * @param \WC_Order $order        Order.
	 * @param string    $proof_id     Proof id.
	 * @param string    $decision     approve or changes.
	 * @param string    $comment      Customer comment (already length-limited by the caller).
	 * @param int       $user_id      Logged-in customer id, or 0 for a link-only click.
	 * @param bool      $check_expiry Whether the link expiry applies (link path) or not (My Account).
	 * @return true|\WP_Error
	 */
	public static function customer_decide( \WC_Order $order, string $proof_id, string $decision, string $comment, int $user_id, bool $check_expiry ) {
		if ( ! in_array( $decision, array( 'approve', 'changes' ), true ) ) {
			return new \WP_Error( 'bekreon_decision', __( 'Unknown decision.', 'bekreon-for-woocommerce' ) );
		}
		$comment = sanitize_textarea_field( $comment );
		if ( function_exists( 'mb_substr' ) ) {
			$comment = mb_substr( $comment, 0, 2000 );
		}
		if ( 'changes' === $decision && '' === $comment && 'yes' === Settings::all()['require_comment'] ) {
			return new \WP_Error( 'bekreon_comment', __( 'Please describe the changes you would like.', 'bekreon-for-woocommerce' ) );
		}

		$lock = 'bekreon_lock_' . $order->get_id();
		if ( ! add_option( $lock, time(), '', 'no' ) ) {
			if ( (int) get_option( $lock ) > time() - 30 ) {
				return new \WP_Error( 'bekreon_busy', __( 'This proof is being updated. Please try again in a moment.', 'bekreon-for-woocommerce' ) );
			}
			update_option( $lock, time(), false );
		}

		try {
			$fresh = wc_get_order( $order->get_id() );
			$order = $fresh instanceof \WC_Order ? $fresh : $order;
			$proof = ProofRepository::find( $order, $proof_id );

			if ( null === $proof || Proof::PENDING !== $proof['status'] || '' === $proof['sent_at'] ) {
				return new \WP_Error( 'bekreon_decided', __( 'This proof has already been answered or is no longer open.', 'bekreon-for-woocommerce' ) );
			}
			if ( $check_expiry && Token::expired( $proof ) ) {
				return new \WP_Error( 'bekreon_expired', __( 'This link has expired.', 'bekreon-for-woocommerce' ) );
			}
			if ( in_array( $order->get_status(), array( 'cancelled', 'refunded', 'failed', 'trash' ), true ) ) {
				return new \WP_Error( 'bekreon_order', __( 'This order is no longer open.', 'bekreon-for-woocommerce' ) );
			}

			/**
			 * Filters whether the customer may decide on this proof.
			 *
			 * @param bool      $allowed  Whether allowed.
			 * @param array     $proof    Proof record.
			 * @param \WC_Order $order    Order.
			 */
			if ( ! apply_filters( 'bekreon_can_customer_decide', true, $proof, $order ) ) {
				return new \WP_Error( 'bekreon_denied', __( 'This proof cannot be answered online.', 'bekreon-for-woocommerce' ) );
			}

			$proof['decided_by']  = $user_id;
			$proof['decided_via'] = $user_id ? 'account' : 'link';
			$proof['decided_at']  = gmdate( 'Y-m-d H:i:s' );

			if ( 'approve' === $decision ) {
				self::finalize_approval( $order, $proof, __( 'The customer approved the proof.', 'bekreon-for-woocommerce' ) );
			} else {
				$proof['status']           = Proof::CHANGES_REQUESTED;
				$proof['customer_comment'] = $comment;
				ProofRepository::put( $order, $proof );
				self::evaluate( $order );
				/** This action is documented in includes/Workflow.php. */
				do_action( 'bekreon_proof_status_changed', $proof_id, Proof::PENDING, Proof::CHANGES_REQUESTED, $order );
				$order->add_order_note(
					sprintf(
						/* translators: %s: customer comment */
						__( 'The customer asked for changes to the proof: %s', 'bekreon-for-woocommerce' ),
						'' !== $comment ? $comment : __( '(no comment)', 'bekreon-for-woocommerce' )
					)
				);
				/**
				 * Fires when the customer asks for changes.
				 *
				 * @param \WC_Order $order    Order.
				 * @param string    $proof_id Proof id.
				 */
				do_action( 'bekreon_order_changes_requested', $order, $proof_id );
			}
			return true;
		} finally {
			delete_option( $lock );
		}
	}
}
