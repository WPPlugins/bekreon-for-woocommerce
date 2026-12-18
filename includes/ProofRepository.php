<?php
/**
 * Reads and writes proof records and the overall state on an order.
 *
 * @package Bekreon
 */

declare(strict_types=1);

namespace VProdukter\Bekreon;

/**
 * Proof storage on orders, through the WC_Order API (HPOS safe).
 */
final class ProofRepository {

	public const META_PROOFS   = '_bekreon_proofs';
	public const META_STATE    = '_bekreon_state';
	public const META_PREVIOUS = '_bekreon_previous_status';

	public const STATE_NONE     = 'none';
	public const STATE_AWAITING = 'awaiting';
	public const STATE_CHANGES  = 'changes_requested';
	public const STATE_APPROVED = 'approved';

	/**
	 * All proofs on an order, oldest first.
	 *
	 * @param \WC_Order $order Order.
	 * @return list<array<string, mixed>>
	 */
	public static function all( \WC_Order $order ): array {
		$stored = $order->get_meta( self::META_PROOFS, true );
		if ( ! is_array( $stored ) ) {
			return array();
		}
		$out = array();
		foreach ( $stored as $record ) {
			if ( is_array( $record ) ) {
				$normal = Proof::normalise( $record );
				if ( '' !== $normal['id'] ) {
					$out[] = $normal;
				}
			}
		}
		return $out;
	}

	/**
	 * The latest non-superseded proof per scope (whole order, or one logo line).
	 *
	 * @param \WC_Order $order Order.
	 * @return list<array<string, mixed>>
	 */
	public static function current( \WC_Order $order ): array {
		$by_scope = array();
		foreach ( self::all( $order ) as $record ) {
			if ( Proof::SUPERSEDED === $record['status'] ) {
				continue;
			}
			$by_scope[ null === $record['item_id'] ? 'order' : (string) $record['item_id'] ] = $record;
		}
		return array_values( $by_scope );
	}

	/**
	 * Find a proof by id.
	 *
	 * @param \WC_Order $order    Order.
	 * @param string    $proof_id Proof id.
	 * @return array<string, mixed>|null
	 */
	public static function find( \WC_Order $order, string $proof_id ): ?array {
		foreach ( self::all( $order ) as $record ) {
			if ( hash_equals( $record['id'], $proof_id ) ) {
				return $record;
			}
		}
		return null;
	}

	/**
	 * Replace the stored proofs and save the order.
	 *
	 * @param \WC_Order                  $order  Order.
	 * @param list<array<string, mixed>> $proofs Records.
	 * @return void
	 */
	public static function save_all( \WC_Order $order, array $proofs ): void {
		$order->update_meta_data( self::META_PROOFS, array_values( $proofs ) );
		$order->save();
	}

	/**
	 * Insert or replace one record (matched by id).
	 *
	 * @param \WC_Order            $order  Order.
	 * @param array<string, mixed> $record Record.
	 * @return void
	 */
	public static function put( \WC_Order $order, array $record ): void {
		$proofs = self::all( $order );
		$found  = false;
		foreach ( $proofs as $i => $existing ) {
			if ( $existing['id'] === $record['id'] ) {
				$proofs[ $i ] = $record;
				$found        = true;
			}
		}
		if ( ! $found ) {
			$proofs[] = $record;
		}
		self::save_all( $order, $proofs );
	}

	/**
	 * Remove one record by id.
	 *
	 * @param \WC_Order $order    Order.
	 * @param string    $proof_id Proof id.
	 * @return void
	 */
	public static function remove( \WC_Order $order, string $proof_id ): void {
		$proofs = array_filter(
			self::all( $order ),
			static fn( array $record ): bool => $record['id'] !== $proof_id
		);
		self::save_all( $order, $proofs );
	}

	/**
	 * Overall state.
	 *
	 * @param \WC_Order $order Order.
	 * @return string One of the STATE_ constants.
	 */
	public static function state( \WC_Order $order ): string {
		$state = (string) $order->get_meta( self::META_STATE, true );
		return in_array( $state, array( self::STATE_AWAITING, self::STATE_CHANGES, self::STATE_APPROVED ), true ) ? $state : self::STATE_NONE;
	}

	/**
	 * State labels.
	 *
	 * @return array<string, string>
	 */
	public static function state_labels(): array {
		return array(
			self::STATE_NONE     => __( 'No proof', 'bekreon-for-woocommerce' ),
			self::STATE_AWAITING => __( 'Awaiting approval', 'bekreon-for-woocommerce' ),
			self::STATE_CHANGES  => __( 'Changes requested', 'bekreon-for-woocommerce' ),
			self::STATE_APPROVED => __( 'Approved', 'bekreon-for-woocommerce' ),
		);
	}
}
