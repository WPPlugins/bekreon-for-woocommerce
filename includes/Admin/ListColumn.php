<?php
/**
 * Proof status column on the orders list (posts and HPOS).
 *
 * @package Bekreon
 */

declare(strict_types=1);

namespace VProdukter\Bekreon\Admin;

use VProdukter\Bekreon\ProofRepository;

/**
 * Adds a "Proof" column after the status column.
 */
final class ListColumn {

	private const COLUMN = 'bekreon_proof';

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_filter( 'manage_woocommerce_page_wc-orders_columns', array( self::class, 'add_column' ) );
		add_filter( 'manage_edit-shop_order_columns', array( self::class, 'add_column' ) );
		add_action( 'manage_woocommerce_page_wc-orders_custom_column', array( self::class, 'render_hpos' ), 10, 2 );
		add_action( 'manage_shop_order_posts_custom_column', array( self::class, 'render_posts' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( self::class, 'assets' ) );
	}

	/**
	 * Insert the column after the status column.
	 *
	 * @param mixed $columns Columns.
	 * @return array<string, string>
	 */
	public static function add_column( $columns ): array {
		$columns = is_array( $columns ) ? $columns : array();
		$out     = array();
		foreach ( $columns as $key => $label ) {
			$out[ $key ] = $label;
			if ( 'order_status' === $key ) {
				$out[ self::COLUMN ] = __( 'Proof', 'bekreon-for-woocommerce' );
			}
		}
		if ( ! isset( $out[ self::COLUMN ] ) ) {
			$out[ self::COLUMN ] = __( 'Proof', 'bekreon-for-woocommerce' );
		}
		return $out;
	}

	/**
	 * HPOS column cell.
	 *
	 * @param string $column Column key.
	 * @param mixed  $order  Order.
	 * @return void
	 */
	public static function render_hpos( $column, $order ): void {
		if ( self::COLUMN === $column && $order instanceof \WC_Order ) {
			self::cell( $order );
		}
	}

	/**
	 * Legacy posts column cell.
	 *
	 * @param string $column  Column key.
	 * @param int    $post_id Order id.
	 * @return void
	 */
	public static function render_posts( $column, $post_id ): void {
		if ( self::COLUMN === $column ) {
			$order = wc_get_order( absint( $post_id ) );
			if ( $order instanceof \WC_Order ) {
				self::cell( $order );
			}
		}
	}

	/**
	 * Print one cell.
	 *
	 * @param \WC_Order $order Order.
	 * @return void
	 */
	private static function cell( \WC_Order $order ): void {
		$state = ProofRepository::state( $order );
		if ( ProofRepository::STATE_NONE === $state ) {
			echo '<span class="na">&ndash;</span>';
			return;
		}
		echo '<span class="bekreon-pill bekreon-pill--' . esc_attr( $state ) . '">' . esc_html( ProofRepository::state_labels()[ $state ] ) . '</span>';
	}

	/**
	 * Load the pill stylesheet on the orders list.
	 *
	 * @return void
	 */
	public static function assets(): void {
		$screen = get_current_screen();
		if ( ! $screen || ! in_array( $screen->id, array( 'woocommerce_page_wc-orders', 'edit-shop_order' ), true ) ) {
			return;
		}
		wp_enqueue_style( 'bekreon-metabox', BEKREON_URL . 'assets/css/metabox.css', array(), BEKREON_VERSION );
	}
}
