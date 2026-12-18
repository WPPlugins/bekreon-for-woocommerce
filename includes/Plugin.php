<?php
/**
 * Plugin bootstrap.
 *
 * @package Bekreon
 */

declare(strict_types=1);

namespace VProdukter\Bekreon;

use VProdukter\Bekreon\Admin\ListColumn;
use VProdukter\Bekreon\Admin\MetaBox;
use VProdukter\Bekreon\Frontend\Approval;
use VProdukter\Bekreon\Frontend\MyAccount;
use VProdukter\Bekreon\Integration\Embleon;

/**
 * Wires the order status, settings, and (when Enable is on) the proof flow.
 */
final class Plugin {

	/**
	 * Boot the plugin.
	 *
	 * @return void
	 */
	public static function init(): void {
		OrderStatus::init();
		Settings::init();

		/**
		 * Fires once the core is ready. Other plugins can attach their own hooks here.
		 */
		do_action( 'bekreon_loaded' );

		if ( ! Settings::is_enabled() ) {
			return;
		}

		Embleon::init();
		Storage::init();
		Emails::init();
		MetaBox::init();
		ListColumn::init();
		Approval::init();
		MyAccount::init();
	}
}
