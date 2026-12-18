<?php
/**
 * Custom order statuses: Awaiting proof approval and Ready to print.
 *
 * Registered for both the posts store and HPOS. Status keys are kept
 * under 20 characters including the wc- prefix.
 *
 * @package Bekreon
 */

declare(strict_types=1);

namespace VProdukter\Bekreon;

/**
 * Registers and lists the plugin's order statuses.
 */
final class OrderStatus {

	public const AWAITING = 'wc-awaiting-proof';
	public const READY    = 'wc-ready-to-print';

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'init', array( self::class, 'register' ) );
		add_filter( 'woocommerce_register_shop_order_post_statuses', array( self::class, 'register_with_wc' ) );
		add_filter( 'wc_order_statuses', array( self::class, 'add_to_list' ) );
		add_filter( 'woocommerce_order_is_paid_statuses', array( self::class, 'mark_paid' ) );
		add_filter( 'woocommerce_valid_order_statuses_for_payment_complete', array( self::class, 'allow_payment_complete' ) );
	}

	/**
	 * Status labels keyed by status.
	 *
	 * @return array<string, string>
	 */
	public static function labels(): array {
		return array(
			self::AWAITING => _x( 'Awaiting proof approval', 'Order status', 'bekreon-for-woocommerce' ),
			self::READY    => _x( 'Ready to print', 'Order status', 'bekreon-for-woocommerce' ),
		);
	}

	/**
	 * Arguments for register_post_status().
	 *
	 * @param string $status Status slug without the wc- prefix.
	 * @param string $label  Status label.
	 * @return array<string, mixed>
	 */
	private static function args( string $status, string $label ): array {
		$counts = array(
			/* translators: %s: number of orders */
			self::AWAITING => _n_noop( 'Awaiting proof approval <span class="count">(%s)</span>', 'Awaiting proof approval <span class="count">(%s)</span>', 'bekreon-for-woocommerce' ),
			/* translators: %s: number of orders */
			self::READY    => _n_noop( 'Ready to print <span class="count">(%s)</span>', 'Ready to print <span class="count">(%s)</span>', 'bekreon-for-woocommerce' ),
		);

		return array(
			'label'                     => $label,
			'public'                    => false,
			'exclude_from_search'       => false,
			'show_in_admin_all_list'    => true,
			'show_in_admin_status_list' => true,
			'label_count'               => $counts[ $status ],
		);
	}

	/**
	 * Register the statuses with WordPress (posts store).
	 *
	 * @return void
	 */
	public static function register(): void {
		foreach ( self::labels() as $status => $label ) {
			if ( ! get_post_status_object( $status ) ) {
				register_post_status( $status, self::args( $status, $label ) );
			}
		}
	}

	/**
	 * Register the statuses through WooCommerce (covers HPOS).
	 *
	 * @param array<string, array<string, mixed>> $statuses Registered statuses.
	 * @return array<string, array<string, mixed>>
	 */
	public static function register_with_wc( array $statuses ): array {
		foreach ( self::labels() as $status => $label ) {
			$statuses[ $status ] = self::args( $status, $label );
		}
		return $statuses;
	}

	/**
	 * Add the statuses to the order status dropdown, after Processing.
	 *
	 * @param array<string, string> $statuses Order statuses.
	 * @return array<string, string>
	 */
	public static function add_to_list( array $statuses ): array {
		$out      = array();
		$inserted = false;
		foreach ( $statuses as $key => $label ) {
			$out[ $key ] = $label;
			if ( 'wc-processing' === $key ) {
				foreach ( self::labels() as $status => $status_label ) {
					$out[ $status ] = $status_label;
				}
				$inserted = true;
			}
		}
		if ( ! $inserted ) {
			foreach ( self::labels() as $status => $status_label ) {
				$out[ $status ] = $status_label;
			}
		}
		return $out;
	}

	/**
	 * Treat proof statuses as paid so a held order is not marked unpaid.
	 *
	 * @param string[] $statuses Statuses without the wc- prefix.
	 * @return string[]
	 */
	public static function mark_paid( array $statuses ): array {
		$statuses[] = 'awaiting-proof';
		$statuses[] = 'ready-to-print';
		return array_values( array_unique( $statuses ) );
	}

	/**
	 * Let a held order be paid (for example a later bank transfer).
	 *
	 * @param string[] $statuses Statuses without the wc- prefix.
	 * @return string[]
	 */
	public static function allow_payment_complete( array $statuses ): array {
		$statuses[] = 'awaiting-proof';
		return array_values( array_unique( $statuses ) );
	}
}
