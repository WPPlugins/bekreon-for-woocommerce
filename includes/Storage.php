<?php
/**
 * Stores proof files in the private uploads directory and streams them after a capability check.
 *
 * @package Bekreon
 */

declare(strict_types=1);

namespace VProdukter\Bekreon;

/**
 * Private proof files. Nothing here is added to the Media Library.
 */
final class Storage {

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'admin_post_bekreon_proof_file', array( self::class, 'stream_for_admin' ) );
	}

	/**
	 * Allowed extension => mime map for the current install.
	 *
	 * @return array<string, string>
	 */
	public static function allowed_mimes(): array {
		$mimes = array(
			'jpg|jpeg' => 'image/jpeg',
			'png'      => 'image/png',
			'webp'     => 'image/webp',
			'pdf'      => 'application/pdf',
		);

		/**
		 * Filters the allowed proof file types (extension pattern => mime type).
		 *
		 * @param array<string, string> $mimes Types.
		 */
		$filtered = apply_filters( 'bekreon_allowed_mime_types', $mimes );
		return is_array( $filtered ) ? $filtered : $mimes;
	}

	/**
	 * Human-readable list of the allowed file types.
	 *
	 * @return string
	 */
	public static function type_names(): string {
		$names = array();
		foreach ( array_keys( self::allowed_mimes() ) as $pattern ) {
			$names[] = strtoupper( (string) strtok( (string) $pattern, '|' ) );
		}
		return implode( ', ', $names );
	}

	/**
	 * Maximum upload size in bytes.
	 *
	 * @return int
	 */
	public static function max_bytes(): int {
		$mb    = max( 1, (int) ( Settings::all()['max_upload_mb'] ?? 10 ) );
		$bytes = min( $mb * MB_IN_BYTES, (int) wp_max_upload_size() );

		/**
		 * Filters the maximum proof upload size in bytes.
		 *
		 * @param int $bytes Bytes.
		 */
		return max( 1, (int) apply_filters( 'bekreon_max_upload_bytes', $bytes ) );
	}

	/**
	 * Absolute private directory, created and protected on demand.
	 *
	 * @return string
	 */
	public static function dir(): string {
		return Install::protect_upload_dir();
	}

	/**
	 * Validate and store one uploaded file.
	 *
	 * @param array<string, mixed> $file One entry of the PHP upload array.
	 * @return array{file_rel: string, file_name: string, file_mime: string, file_size: int, file_hash: string}|\WP_Error
	 */
	public static function store( array $file ) {
		$upload = array(
			'name'     => isset( $file['name'] ) ? sanitize_file_name( (string) $file['name'] ) : '',
			'type'     => isset( $file['type'] ) ? sanitize_mime_type( (string) $file['type'] ) : '',
			'tmp_name' => isset( $file['tmp_name'] ) ? (string) $file['tmp_name'] : '',
			'error'    => isset( $file['error'] ) ? (int) $file['error'] : UPLOAD_ERR_NO_FILE,
			'size'     => isset( $file['size'] ) ? absint( $file['size'] ) : 0,
		);

		if ( UPLOAD_ERR_OK !== $upload['error'] || '' === $upload['tmp_name'] || '' === $upload['name'] ) {
			return new \WP_Error( 'bekreon_upload', __( 'The file could not be uploaded. Choose a file and try again.', 'bekreon-for-woocommerce' ) );
		}
		if ( $upload['size'] > self::max_bytes() ) {
			return new \WP_Error(
				'bekreon_size',
				sprintf(
					/* translators: %s: maximum size, for example 10 MB */
					__( 'The file is too large. The limit is %s.', 'bekreon-for-woocommerce' ),
					size_format( self::max_bytes() )
				)
			);
		}

		$mimes = self::allowed_mimes();
		$check = wp_check_filetype_and_ext( $upload['tmp_name'], $upload['name'], $mimes );
		if ( empty( $check['ext'] ) || empty( $check['type'] ) || ! in_array( $check['type'], $mimes, true ) ) {
			return new \WP_Error(
				'bekreon_type',
				sprintf(
				/* translators: %s: allowed file types, for example JPG, PNG, WEBP */
					__( 'This file type is not allowed. Allowed types: %s.', 'bekreon-for-woocommerce' ),
					self::type_names()
				)
			);
		}
		if ( 0 === strpos( $check['type'], 'image/' ) && false === wp_getimagesize( $upload['tmp_name'] ) ) {
			return new \WP_Error( 'bekreon_image', __( 'The file is not a valid image.', 'bekreon-for-woocommerce' ) );
		}

		$dir = self::dir();
		$tmp = $upload['tmp_name'];

		$redirect = static function ( array $dirs ) use ( $dir ): array {
			$dirs['path']    = $dir;
			$dirs['basedir'] = $dir;
			$dirs['subdir']  = '';
			$dirs['url']     = '';
			$dirs['baseurl'] = '';
			$dirs['error']   = false;
			return $dirs;
		};
		$random   = static fn( string $directory, string $name, string $ext ): string => wp_generate_password( 32, false, false ) . strtolower( $ext );

		add_filter( 'upload_dir', $redirect, 99 );
		$moved = wp_handle_upload(
			$upload,
			array(
				'test_form'                => false,
				'mimes'                    => $mimes,
				'unique_filename_callback' => $random,
			)
		);
		remove_filter( 'upload_dir', $redirect, 99 );

		if ( ! is_array( $moved ) || isset( $moved['error'] ) || empty( $moved['file'] ) ) {
			return new \WP_Error( 'bekreon_move', __( 'The file could not be saved.', 'bekreon-for-woocommerce' ) );
		}

		$stored = (string) $moved['file'];
		return array(
			'file_rel'  => basename( $stored ),
			'file_name' => $upload['name'],
			'file_mime' => (string) $check['type'],
			'file_size' => (int) filesize( $stored ),
			'file_hash' => (string) hash_file( 'sha256', $stored ),
		);
	}

	/**
	 * Absolute path of a stored proof file, or an empty string.
	 *
	 * @param array<string, mixed> $proof Proof record.
	 * @return string
	 */
	public static function path( array $proof ): string {
		$name = basename( (string) ( $proof['file_rel'] ?? '' ) );
		if ( '' === $name ) {
			return '';
		}
		$path = self::dir() . '/' . $name;
		return is_file( $path ) ? $path : '';
	}

	/**
	 * Delete a stored proof file.
	 *
	 * @param array<string, mixed> $proof Proof record.
	 * @return void
	 */
	public static function delete( array $proof ): void {
		$path = self::path( $proof );
		if ( '' !== $path ) {
			wp_delete_file( $path );
		}
	}

	/**
	 * Signed-in admin download or preview, gated by capability and nonce.
	 *
	 * @return void
	 */
	public static function stream_for_admin(): void {
		$order_id = isset( $_GET['order'] ) ? absint( wp_unslash( $_GET['order'] ) ) : 0;
		$proof_id = isset( $_GET['proof'] ) ? preg_replace( '/[^a-f0-9\-]/', '', strtolower( sanitize_text_field( wp_unslash( $_GET['proof'] ) ) ) ) : '';

		if ( ! current_user_can( 'edit_shop_orders' ) ) {
			wp_die( esc_html__( 'You are not allowed to view this proof.', 'bekreon-for-woocommerce' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'bekreon_file_' . $proof_id );

		$order = $order_id ? wc_get_order( $order_id ) : false;
		$proof = $order instanceof \WC_Order ? ProofRepository::find( $order, (string) $proof_id ) : null;
		$path  = null !== $proof ? self::path( $proof ) : '';
		if ( null === $proof || '' === $path ) {
			wp_die( esc_html__( 'Proof not found.', 'bekreon-for-woocommerce' ), '', array( 'response' => 404 ) );
		}

		self::output( $proof, $path );
		exit;
	}

	/**
	 * Send a proof file to the browser with locked-down headers, then stop.
	 *
	 * @param array<string, mixed> $proof Proof record.
	 * @param string               $path  Absolute file path.
	 * @return void
	 */
	public static function output( array $proof, string $path ): void {
		nocache_headers();
		header( 'Content-Type: ' . $proof['file_mime'] );
		header( 'Content-Length: ' . (string) filesize( $path ) );
		header( 'X-Content-Type-Options: nosniff' );
		header( "Content-Security-Policy: default-src 'none'; sandbox" );
		header( 'Referrer-Policy: no-referrer' );
		$disposition = 0 === strpos( (string) $proof['file_mime'], 'image/' ) ? 'inline' : 'attachment';
		header( 'Content-Disposition: ' . $disposition . '; filename="' . rawurlencode( $proof['file_name'] ) . '"' );
		readfile( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
		exit;
	}
}
