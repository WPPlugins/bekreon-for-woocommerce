<?php
/**
 * Failed-token throttle for the public approval link.
 *
 * @package Bekreon
 */

declare(strict_types=1);

namespace VProdukter\Bekreon;

/**
 * Counts failed link lookups per client address and blocks after too many.
 */
final class RateLimit {

	private const MAX_FAILURES = 10;
	private const WINDOW       = 900;

	/**
	 * Transient key for the current client. The address is hashed with a salt, never stored.
	 *
	 * @return string
	 */
	private static function key(): string {
		$ip = class_exists( '\WC_Geolocation' ) ? (string) \WC_Geolocation::get_ip_address() : '';
		if ( '' === $ip && isset( $_SERVER['REMOTE_ADDR'] ) ) {
			$ip = sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) );
		}
		return 'bekreon_rl_' . substr( hash_hmac( 'sha256', $ip, wp_salt( 'auth' ) ), 0, 32 );
	}

	/**
	 * Whether this client is currently blocked.
	 *
	 * @return bool
	 */
	public static function blocked(): bool {
		return (int) get_transient( self::key() ) >= self::MAX_FAILURES;
	}

	/**
	 * Record one failed lookup.
	 *
	 * @return void
	 */
	public static function fail(): void {
		$key = self::key();
		set_transient( $key, (int) get_transient( $key ) + 1, self::WINDOW );
	}
}
