<?php
/**
 * Activation, deactivation, and the private proof directory.
 *
 * @package Bekreon
 */

declare(strict_types=1);

namespace VProdukter\Bekreon;

/**
 * Writes default options and protects the upload directory. Does not change orders.
 */
final class Install {

	/**
	 * Activation hook.
	 *
	 * @return void
	 */
	public static function activate(): void {
		if ( null === get_option( Identity::OPTION, null ) ) {
			add_option( Identity::OPTION, Settings::defaults() );
		}
		self::protect_upload_dir();
		OrderStatus::register();

		/**
		 * Fires during activation, before rewrite rules are flushed.
		 */
		do_action( 'bekreon_activate' );
		flush_rewrite_rules( false );
	}

	/**
	 * Deactivation hook. Options, proofs, and order meta stay until uninstall.
	 *
	 * @return void
	 */
	public static function deactivate(): void {
		/**
		 * Fires during deactivation, before rewrite rules are flushed.
		 */
		do_action( 'bekreon_deactivate' );
		flush_rewrite_rules( false );
	}

	/**
	 * Private proof directory under uploads, with web access denied.
	 *
	 * @return string Absolute path, without a trailing slash.
	 */
	public static function protect_upload_dir(): string {
		$upload = wp_upload_dir( null, false );
		$base   = trailingslashit( $upload['basedir'] ) . Identity::UPLOAD_SUBDIR;
		if ( ! wp_mkdir_p( $base ) ) {
			return $base;
		}

		$files = array(
			'.htaccess'  => "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n",
			'index.php'  => "<?php\n// Silence is golden.\n",
			'web.config' => "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<configuration><system.webServer><security><authorization><remove users=\"*\" roles=\"\" verbs=\"\" /><add accessType=\"Deny\" users=\"*\" /></authorization></security></system.webServer></configuration>\n",
		);
		foreach ( $files as $name => $contents ) {
			$path = $base . '/' . $name;
			if ( ! file_exists( $path ) ) {
				file_put_contents( $path, $contents ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			}
		}

		return $base;
	}
}
