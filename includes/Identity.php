<?php
/**
 * Product name, slug, text domain, and prefixes in one place.
 *
 * Keep the plugin header in the main file, readme.txt, composer.json,
 * phpcs.xml.dist, the main file name, and languages/*.pot in sync with
 * these constants when the identity changes.
 *
 * @package Bekreon
 */

declare(strict_types=1);

namespace VProdukter\Bekreon;

/**
 * Public identity for this plugin.
 */
final class Identity {

	public const NAME          = 'Bekreon for WooCommerce';
	public const SHORT_NAME    = 'Bekreon';
	public const SLUG          = 'bekreon-for-woocommerce';
	public const TEXT_DOMAIN   = 'bekreon-for-woocommerce';
	public const VERSION       = '1.0.2';
	public const AUTHOR        = 'V Produkter';
	public const PREFIX        = 'bekreon_';
	public const OPTION        = 'bekreon_settings';
	public const SETTINGS_PAGE = 'bekreon-settings';
	public const UPLOAD_SUBDIR = 'bekreon-for-woocommerce/private';
	public const MIN_WP        = '6.2';
	public const MIN_PHP       = '8.0';
	public const MIN_WC        = '8.2';
	public const MIN_EMBLEON   = '1.0.4';
	public const TESTED_WP     = '7.2';
	public const TESTED_WC     = '11.3.0';
}
