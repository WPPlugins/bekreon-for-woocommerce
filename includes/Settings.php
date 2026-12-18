<?php
/**
 * Settings screen and stored options.
 *
 * @package Bekreon
 */

declare(strict_types=1);

namespace VProdukter\Bekreon;

/**
 * Plugin settings: stored option, sanitizing, and the WooCommerce submenu page.
 */
final class Settings {

	private const GROUP = 'bekreon_settings_group';

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'admin_init', array( self::class, 'register' ) );
		add_action( 'admin_menu', array( self::class, 'menu' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( BEKREON_FILE ), array( self::class, 'action_links' ) );
	}

	/**
	 * Default settings.
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults(): array {
		$defaults = array(
			'enabled'         => 'no',
			'hold_status'     => 'awaiting-proof',
			'approved_status' => 'ready-to-print',
			'link_valid_days' => 30,
			'max_upload_mb'   => 10,
			'require_comment' => 'yes',
			'keep_data'       => 'yes',
		);

		/**
		 * Filters the default settings (other plugins may add their own keys).
		 *
		 * @param array<string, mixed> $defaults Defaults.
		 */
		$filtered = apply_filters( 'bekreon_default_settings', $defaults );
		return is_array( $filtered ) ? $filtered : $defaults;
	}

	/**
	 * All settings merged over defaults.
	 *
	 * @return array<string, mixed>
	 */
	public static function all(): array {
		$saved = get_option( Identity::OPTION, array() );
		return array_merge( self::defaults(), is_array( $saved ) ? $saved : array() );
	}

	/**
	 * Whether the proof flow is switched on.
	 *
	 * @return bool
	 */
	public static function is_enabled(): bool {
		return 'yes' === ( self::all()['enabled'] ?? 'no' );
	}

	/**
	 * A configured order status key, without the wc- prefix, checked against registered statuses.
	 *
	 * @param string $key hold_status or approved_status.
	 * @return string
	 */
	public static function status( string $key ): string {
		$default = (string) self::defaults()[ $key ];
		$value   = (string) ( self::all()[ $key ] ?? $default );

		/**
		 * Filters the configured status (bekreon_hold_status / bekreon_approved_status).
		 *
		 * @param string $value Status without the wc- prefix.
		 */
		$value = (string) apply_filters( 'bekreon_' . $key, $value );
		return array_key_exists( 'wc-' . $value, wc_get_order_statuses() ) ? $value : $default;
	}

	/**
	 * Register the option with its sanitizer.
	 *
	 * @return void
	 */
	public static function register(): void {
		register_setting(
			self::GROUP,
			Identity::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( self::class, 'sanitize' ),
				'default'           => self::defaults(),
			)
		);
	}

	/**
	 * Sanitize submitted settings. Unknown keys are dropped.
	 *
	 * @param mixed $input Raw option value.
	 * @return array<string, mixed>
	 */
	public static function sanitize( $input ): array {
		$input    = is_array( $input ) ? $input : array();
		$defaults = self::defaults();
		$statuses = array_keys( wc_get_order_statuses() );

		$hold     = isset( $input['hold_status'] ) ? sanitize_key( (string) $input['hold_status'] ) : '';
		$approved = isset( $input['approved_status'] ) ? sanitize_key( (string) $input['approved_status'] ) : '';

		$clean = array(
			'enabled'         => isset( $input['enabled'] ) && 'yes' === $input['enabled'] ? 'yes' : 'no',
			'hold_status'     => in_array( 'wc-' . $hold, $statuses, true ) ? $hold : $defaults['hold_status'],
			'approved_status' => in_array( 'wc-' . $approved, $statuses, true ) ? $approved : $defaults['approved_status'],
			'link_valid_days' => min( 365, max( 1, absint( $input['link_valid_days'] ?? $defaults['link_valid_days'] ) ) ),
			'max_upload_mb'   => min( 50, max( 1, absint( $input['max_upload_mb'] ?? $defaults['max_upload_mb'] ) ) ),
			'require_comment' => isset( $input['require_comment'] ) && 'yes' === $input['require_comment'] ? 'yes' : 'no',
			'keep_data'       => isset( $input['keep_data'] ) && 'yes' === $input['keep_data'] ? 'yes' : 'no',
		);

		/**
		 * Filters the sanitized settings so other plugins can add and sanitize their own keys.
		 *
		 * @param array<string, mixed> $clean Sanitized core settings.
		 * @param array<string, mixed> $input Raw submitted values.
		 */
		$filtered = apply_filters( 'bekreon_sanitize_settings', $clean, $input );
		return is_array( $filtered ) ? $filtered : $clean;
	}

	/**
	 * Add the page under WooCommerce.
	 *
	 * @return void
	 */
	public static function menu(): void {
		add_submenu_page(
			'woocommerce',
			__( 'Bekreon proofs', 'bekreon-for-woocommerce' ),
			__( 'Bekreon proofs', 'bekreon-for-woocommerce' ),
			'manage_woocommerce',
			Identity::SETTINGS_PAGE,
			array( self::class, 'render' )
		);
	}

	/**
	 * Settings link on the Plugins screen.
	 *
	 * @param array<int|string, string> $links Links.
	 * @return array<int|string, string>
	 */
	public static function action_links( $links ): array {
		$links   = is_array( $links ) ? $links : array();
		$links[] = '<a href="' . esc_url( admin_url( 'admin.php?page=' . Identity::SETTINGS_PAGE ) ) . '">' . esc_html__( 'Settings', 'bekreon-for-woocommerce' ) . '</a>';
		return $links;
	}

	/**
	 * Render the settings page.
	 *
	 * @return void
	 */
	public static function render(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$s        = self::all();
		$name     = Identity::OPTION;
		$statuses = wc_get_order_statuses();
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Bekreon proofs', 'bekreon-for-woocommerce' ); ?></h1>
			<form method="post" action="options.php">
				<?php settings_fields( self::GROUP ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Enable', 'bekreon-for-woocommerce' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[enabled]" value="yes" <?php checked( 'yes', $s['enabled'] ); ?> />
								<?php esc_html_e( 'Turn on proof approval for orders with Embleon logo lines', 'bekreon-for-woocommerce' ); ?>
							</label>
							<p class="description"><?php esc_html_e( 'Nothing changes on your shop until this is checked.', 'bekreon-for-woocommerce' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="bekreon-hold"><?php esc_html_e( 'Status while waiting for approval', 'bekreon-for-woocommerce' ); ?></label></th>
						<td><?php self::status_select( 'bekreon-hold', $name . '[hold_status]', $statuses, (string) $s['hold_status'] ); ?></td>
					</tr>
					<tr>
						<th scope="row"><label for="bekreon-approved"><?php esc_html_e( 'Status after approval', 'bekreon-for-woocommerce' ); ?></label></th>
						<td><?php self::status_select( 'bekreon-approved', $name . '[approved_status]', $statuses, (string) $s['approved_status'] ); ?></td>
					</tr>
					<tr>
						<th scope="row"><label for="bekreon-days"><?php esc_html_e( 'Link lifetime (days)', 'bekreon-for-woocommerce' ); ?></label></th>
						<td><input id="bekreon-days" type="number" min="1" max="365" class="small-text" name="<?php echo esc_attr( $name ); ?>[link_valid_days]" value="<?php echo esc_attr( (string) $s['link_valid_days'] ); ?>" /></td>
					</tr>
					<tr>
						<th scope="row"><label for="bekreon-mb"><?php esc_html_e( 'Maximum upload size (MB)', 'bekreon-for-woocommerce' ); ?></label></th>
						<td>
							<input id="bekreon-mb" type="number" min="1" max="50" class="small-text" name="<?php echo esc_attr( $name ); ?>[max_upload_mb]" value="<?php echo esc_attr( (string) $s['max_upload_mb'] ); ?>" />
							<p class="description">
								<?php
								echo esc_html(
									sprintf(
										/* translators: %s: allowed file extensions */
										__( 'Allowed file types: %s.', 'bekreon-for-woocommerce' ),
										Storage::type_names()
									)
								);
								?>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Comment on “request changes”', 'bekreon-for-woocommerce' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[require_comment]" value="yes" <?php checked( 'yes', $s['require_comment'] ); ?> />
								<?php esc_html_e( 'Require a comment when the customer asks for changes', 'bekreon-for-woocommerce' ); ?>
							</label>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Uninstall', 'bekreon-for-woocommerce' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[keep_data]" value="yes" <?php checked( 'yes', $s['keep_data'] ); ?> />
								<?php esc_html_e( 'Keep proofs and settings when the plugin is deleted', 'bekreon-for-woocommerce' ); ?>
							</label>
						</td>
					</tr>
				</table>
				<?php
				/**
				 * Lets other plugins print their own settings section.
				 *
				 * @param array<string, mixed> $s    Settings.
				 * @param string               $name Option name for field names.
				 */
				do_action( 'bekreon_settings_after_table', $s, $name );
				submit_button();
				?>
			</form>
		</div>
		<?php
	}

	/**
	 * Print an order status select.
	 *
	 * @param string                $id       Element id.
	 * @param string                $name     Field name.
	 * @param array<string, string> $statuses Statuses keyed with wc- prefix.
	 * @param string                $current  Current status without prefix.
	 * @return void
	 */
	private static function status_select( string $id, string $name, array $statuses, string $current ): void {
		echo '<select id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '">';
		foreach ( $statuses as $key => $label ) {
			$value = 0 === strpos( $key, 'wc-' ) ? substr( $key, 3 ) : $key;
			echo '<option value="' . esc_attr( $value ) . '"' . selected( $current, $value, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select>';
	}
}
