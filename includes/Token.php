<?php
/**
 * Raw token generation and hashing. Only the hash is stored.
 *
 * @package Bekreon
 */

declare(strict_types=1);

namespace VProdukter\Bekreon;

/**
 * Secure link tokens. The raw token is never stored.
 */
final class Token {

	/**
	 * Create a raw token and its stored form.
	 *
	 * @param int $valid_days Lifetime in days.
	 * @return array{raw: string, hash: string, expires_at: string}
	 */
	public static function create( int $valid_days ): array {
		$raw = bin2hex( random_bytes( 32 ) );
		return array(
			'raw'        => $raw,
			'hash'       => self::hash( $raw ),
			'expires_at' => gmdate( 'Y-m-d H:i:s', time() + max( 1, $valid_days ) * DAY_IN_SECONDS ),
		);
	}

	/**
	 * SHA-256 of a raw token.
	 *
	 * @param string $raw Raw token.
	 * @return string
	 */
	public static function hash( string $raw ): string {
		return hash( 'sha256', $raw );
	}

	/**
	 * Constant-time comparison of a raw token with a stored hash.
	 *
	 * @param string $raw    Raw token.
	 * @param string $stored Stored hash.
	 * @return bool
	 */
	public static function matches( string $raw, string $stored ): bool {
		return '' !== $stored && hash_equals( $stored, self::hash( $raw ) );
	}

	/**
	 * Public approval link for an order and raw token.
	 *
	 * @param int    $order_id Order id.
	 * @param string $raw      Raw token.
	 * @return string
	 */
	public static function url( int $order_id, string $raw ): string {
		return add_query_arg( 'bekreon_token', $order_id . '.' . $raw, home_url( '/' ) );
	}

	/**
	 * Split the query value "orderid.rawtoken". Anything else is rejected.
	 *
	 * @param string $value Query value.
	 * @return array{order_id: int, raw: string}|null
	 */
	public static function parse( string $value ): ?array {
		if ( 1 !== preg_match( '/^(\d{1,12})\.([a-f0-9]{64})$/', $value, $m ) ) {
			return null;
		}
		return array(
			'order_id' => (int) $m[1],
			'raw'      => $m[2],
		);
	}

	/**
	 * Find the proof a raw token belongs to. Checks every proof so timing does not reveal which one matched.
	 *
	 * @param \WC_Order $order Order.
	 * @param string    $raw   Raw token.
	 * @return array<string, mixed>|null
	 */
	public static function find_proof( \WC_Order $order, string $raw ): ?array {
		$found = null;
		foreach ( ProofRepository::all( $order ) as $proof ) {
			if ( self::matches( $raw, $proof['token_hash'] ) ) {
				$found = $proof;
			}
		}
		return $found;
	}

	/**
	 * Whether a proof's link has expired.
	 *
	 * @param array<string, mixed> $proof Proof record.
	 * @return bool
	 */
	public static function expired( array $proof ): bool {
		$expires = '' !== $proof['token_expires_at'] ? strtotime( $proof['token_expires_at'] . ' UTC' ) : false;
		return false === $expires || $expires < time();
	}

	/**
	 * CSRF value for the public decision form, bound to the proof and its current token.
	 *
	 * @param array<string, mixed> $proof Proof record.
	 * @return string
	 */
	public static function csrf( array $proof ): string {
		return hash_hmac( 'sha256', 'decide|' . $proof['id'] . '|' . $proof['token_hash'], wp_salt( 'nonce' ) );
	}
}
