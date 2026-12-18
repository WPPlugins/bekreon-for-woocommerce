<?php
/**
 * One proof version: field defaults, labels, and normalising stored data.
 *
 * @package Bekreon
 */

declare(strict_types=1);

namespace VProdukter\Bekreon;

/**
 * Proof record helpers. A record is a plain array stored in order meta.
 */
final class Proof {

	public const PENDING           = 'pending';
	public const APPROVED          = 'approved';
	public const CHANGES_REQUESTED = 'changes_requested';
	public const SUPERSEDED        = 'superseded';

	/**
	 * Status labels.
	 *
	 * @return array<string, string>
	 */
	public static function status_labels(): array {
		return array(
			self::PENDING           => __( 'Waiting for the customer', 'bekreon-for-woocommerce' ),
			self::APPROVED          => __( 'Approved', 'bekreon-for-woocommerce' ),
			self::CHANGES_REQUESTED => __( 'Changes requested', 'bekreon-for-woocommerce' ),
			self::SUPERSEDED        => __( 'Superseded', 'bekreon-for-woocommerce' ),
		);
	}

	/**
	 * Build a new record.
	 *
	 * @param array<string, mixed> $data Known fields.
	 * @return array<string, mixed>
	 */
	public static function create( array $data ): array {
		$record = self::normalise(
			array_merge(
				array(
					'id'          => wp_generate_uuid4(),
					'status'      => self::PENDING,
					'uploaded_at' => gmdate( 'Y-m-d H:i:s' ),
				),
				$data
			)
		);

		/**
		 * Filters the shape of a stored proof record.
		 *
		 * @param array<string, mixed> $record Record.
		 */
		$filtered = apply_filters( 'bekreon_proof_record', $record );
		return is_array( $filtered ) ? self::normalise( $filtered ) : $record;
	}

	/**
	 * Coerce every field to its type, whatever came out of storage.
	 *
	 * @param array<string, mixed> $raw Raw record.
	 * @return array<string, mixed>
	 */
	public static function normalise( array $raw ): array {
		$status = isset( $raw['status'] ) ? sanitize_key( (string) $raw['status'] ) : self::PENDING;
		if ( ! isset( self::status_labels()[ $status ] ) ) {
			$status = self::PENDING;
		}

		return array(
			'id'               => isset( $raw['id'] ) ? preg_replace( '/[^a-f0-9\-]/', '', strtolower( (string) $raw['id'] ) ) : '',
			'item_id'          => isset( $raw['item_id'] ) && null !== $raw['item_id'] ? absint( $raw['item_id'] ) : null,
			'version'          => max( 1, absint( $raw['version'] ?? 1 ) ),
			'status'           => $status,
			'file_rel'         => isset( $raw['file_rel'] ) ? sanitize_file_name( (string) $raw['file_rel'] ) : '',
			'file_name'        => isset( $raw['file_name'] ) ? sanitize_file_name( (string) $raw['file_name'] ) : '',
			'file_mime'        => isset( $raw['file_mime'] ) ? sanitize_mime_type( (string) $raw['file_mime'] ) : '',
			'file_size'        => absint( $raw['file_size'] ?? 0 ),
			'file_hash'        => isset( $raw['file_hash'] ) ? preg_replace( '/[^a-f0-9]/', '', strtolower( (string) $raw['file_hash'] ) ) : '',
			'customer_comment' => isset( $raw['customer_comment'] ) ? sanitize_textarea_field( (string) $raw['customer_comment'] ) : '',
			'token_hash'       => isset( $raw['token_hash'] ) ? preg_replace( '/[^a-f0-9]/', '', strtolower( (string) $raw['token_hash'] ) ) : '',
			'token_expires_at' => self::datetime( $raw['token_expires_at'] ?? null ),
			'uploaded_by'      => absint( $raw['uploaded_by'] ?? 0 ),
			'uploaded_at'      => self::datetime( $raw['uploaded_at'] ?? null ),
			'sent_at'          => self::datetime( $raw['sent_at'] ?? null ),
			'reminders_sent'   => absint( $raw['reminders_sent'] ?? 0 ),
			'last_reminder_at' => self::datetime( $raw['last_reminder_at'] ?? null ),
			'decided_by'       => isset( $raw['decided_by'] ) && null !== $raw['decided_by'] ? absint( $raw['decided_by'] ) : null,
			'decided_via'      => isset( $raw['decided_via'] ) ? sanitize_key( (string) $raw['decided_via'] ) : '',
			'decided_at'       => self::datetime( $raw['decided_at'] ?? null ),
			'parent_id'        => isset( $raw['parent_id'] ) && '' !== (string) $raw['parent_id'] ? preg_replace( '/[^a-f0-9\-]/', '', strtolower( (string) $raw['parent_id'] ) ) : null,
		);
	}

	/**
	 * Validate a UTC MySQL datetime string.
	 *
	 * @param mixed $value Value.
	 * @return string Empty string when not valid.
	 */
	private static function datetime( $value ): string {
		$value = is_string( $value ) ? trim( $value ) : '';
		return 1 === preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $value ) ? $value : '';
	}
}
