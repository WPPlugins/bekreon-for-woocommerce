<?php
/**
 * Reads Embleon logo lines (_embleon_role = logo) through the WC_Order API.
 *
 * @package Bekreon
 */

declare(strict_types=1);

namespace VProdukter\Bekreon\Integration;

/**
 * Embleon integration. Read-only: Bekreon never changes Embleon data.
 */
final class Embleon {

	/**
	 * Register hooks. Nothing to hook yet; kept for the bootstrap contract.
	 *
	 * @return void
	 */
	public static function init(): void {}

	/**
	 * Logo lines on an order.
	 *
	 * @param \WC_Order $order Order.
	 * @return list<array{item_id: int, label: string, applies_to: string, file_name: string}>
	 */
	public static function logo_lines( \WC_Order $order ): array {
		$lines = array();
		foreach ( $order->get_items() as $item_id => $item ) {
			if ( ! $item instanceof \WC_Order_Item_Product || 'logo' !== (string) $item->get_meta( '_embleon_role' ) ) {
				continue;
			}
			$label   = trim( (string) $item->get_meta( '_embleon_placement_label' ) );
			$lines[] = array(
				'item_id'    => (int) $item_id,
				'label'      => '' !== $label ? $label : (string) $item->get_name(),
				'applies_to' => (string) $item->get_meta( '_embleon_applies_to' ),
				'file_name'  => sanitize_file_name( (string) $item->get_meta( '_embleon_file_name' ) ),
			);
		}
		return $lines;
	}

	/**
	 * Label of one logo line, or null when the item is not a logo line of this order.
	 *
	 * @param \WC_Order $order   Order.
	 * @param int       $item_id Order item id.
	 * @return string|null
	 */
	public static function line_label( \WC_Order $order, int $item_id ): ?string {
		foreach ( self::logo_lines( $order ) as $line ) {
			if ( $line['item_id'] === $item_id ) {
				return $line['label'];
			}
		}
		return null;
	}

	/**
	 * Whether an order has at least one Embleon logo line.
	 *
	 * @param \WC_Order $order Order.
	 * @return bool
	 */
	public static function has_logo_lines( \WC_Order $order ): bool {
		return array() !== self::logo_lines( $order );
	}
}
