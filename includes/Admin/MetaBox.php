<?php
/**
 * Order screen metabox: upload a proof, see it, send it, record approval.
 *
 * @package Bekreon
 */

declare(strict_types=1);

namespace VProdukter\Bekreon\Admin;

use VProdukter\Bekreon\Identity;
use VProdukter\Bekreon\Integration\Embleon;
use VProdukter\Bekreon\Proof;
use VProdukter\Bekreon\ProofRepository;
use VProdukter\Bekreon\Workflow;

/**
 * Metabox on the order edit screen (posts and HPOS) with AJAX actions.
 * No nested form: the order screen is one big form, so actions run over admin-ajax.
 */
final class MetaBox {

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'add_meta_boxes', array( self::class, 'register' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( self::class, 'assets' ) );
		add_action( 'wp_ajax_bekreon_proof_action', array( self::class, 'ajax' ) );
	}

	/**
	 * Screen id of the order edit screen.
	 *
	 * @return string
	 */
	private static function screen_id(): string {
		return function_exists( 'wc_get_page_screen_id' ) ? (string) wc_get_page_screen_id( 'shop-order' ) : 'shop_order';
	}

	/**
	 * Add the metabox on orders that have Embleon logo lines.
	 *
	 * @param string $screen_id Screen id or post type.
	 * @param mixed  $screen_object    Post or order.
	 * @return void
	 */
	public static function register( $screen_id, $screen_object = null ): void {
		if ( self::screen_id() !== $screen_id && 'shop_order' !== $screen_id ) {
			return;
		}
		$order = self::order_from( $screen_object );
		if ( ! $order || ! Embleon::has_logo_lines( $order ) ) {
			return;
		}
		add_meta_box(
			'bekreon-proof',
			__( 'Logo proof', 'bekreon-for-woocommerce' ),
			array( self::class, 'render' ),
			self::screen_id(),
			'normal',
			'default'
		);
	}

	/**
	 * Resolve an order from the metabox object.
	 *
	 * @param mixed $screen_object Post, order, or null.
	 * @return \WC_Order|null
	 */
	private static function order_from( $screen_object ): ?\WC_Order {
		if ( $screen_object instanceof \WC_Order ) {
			return $screen_object;
		}
		if ( $screen_object instanceof \WP_Post ) {
			$order = wc_get_order( $screen_object->ID );
			return $order instanceof \WC_Order ? $order : null;
		}
		return null;
	}

	/**
	 * Enqueue the metabox script and stylesheet on the order screen only.
	 *
	 * @param string $hook Admin page hook.
	 * @return void
	 */
	public static function assets( $hook ): void {
		if ( ! in_array( $hook, array( 'woocommerce_page_wc-orders', 'post.php', 'post-new.php' ), true ) ) {
			return;
		}
		$screen = get_current_screen();
		if ( ! $screen || self::screen_id() !== $screen->id ) {
			return;
		}

		wp_enqueue_style( 'bekreon-metabox', BEKREON_URL . 'assets/css/metabox.css', array(), BEKREON_VERSION );
		wp_enqueue_script( 'bekreon-metabox', BEKREON_URL . 'assets/js/metabox.js', array(), BEKREON_VERSION, true );
		wp_localize_script(
			'bekreon-metabox',
			'bekreonProof',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'working' => __( 'Working…', 'bekreon-for-woocommerce' ),
				'noFile'  => __( 'Choose a file first.', 'bekreon-for-woocommerce' ),
				'failed'  => __( 'Something went wrong. Reload the page and try again.', 'bekreon-for-woocommerce' ),
				'confirm' => array(
					'send'    => __( 'Send this proof and hold the order until it is approved?', 'bekreon-for-woocommerce' ),
					'approve' => __( 'Record this proof as approved on behalf of the customer? The order moves on to the approved status.', 'bekreon-for-woocommerce' ),
					'delete'  => __( 'Remove this unsent proof?', 'bekreon-for-woocommerce' ),
				),
			)
		);
	}

	/**
	 * Render the metabox.
	 *
	 * @param mixed $screen_object Post or order.
	 * @return void
	 */
	public static function render( $screen_object ): void {
		$order = self::order_from( $screen_object );
		if ( ! $order ) {
			return;
		}
		$order_id = $order->get_id();
		$proofs   = ProofRepository::all( $order );
		$state    = ProofRepository::state( $order );
		$labels   = ProofRepository::state_labels();
		$hold     = wc_get_order_status_name( \VProdukter\Bekreon\Settings::status( 'hold_status' ) );
		$sendable = in_array( $order->get_status(), Workflow::sendable_statuses(), true );
		?>
		<div class="bekreon-box" data-order="<?php echo esc_attr( (string) $order_id ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( 'bekreon_proof_' . $order_id ) ); ?>">
			<p class="bekreon-state">
				<strong><?php esc_html_e( 'Proof status:', 'bekreon-for-woocommerce' ); ?></strong>
				<span class="bekreon-pill bekreon-pill--<?php echo esc_attr( $state ); ?>"><?php echo esc_html( $labels[ $state ] ); ?></span>
			</p>

			<table class="widefat striped bekreon-lines">
				<thead><tr><th><?php esc_html_e( 'Embleon logo line', 'bekreon-for-woocommerce' ); ?></th><th><?php esc_html_e( 'Applies to', 'bekreon-for-woocommerce' ); ?></th><th><?php esc_html_e( 'Customer file', 'bekreon-for-woocommerce' ); ?></th></tr></thead>
				<tbody>
				<?php foreach ( Embleon::logo_lines( $order ) as $line ) : ?>
					<tr>
						<td><?php echo esc_html( $line['label'] ); ?></td>
						<td><?php echo esc_html( $line['applies_to'] ); ?></td>
						<td><?php echo esc_html( $line['file_name'] ); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>

			<?php foreach ( $proofs as $proof ) : ?>
				<?php self::render_proof( $order, $proof ); ?>
			<?php endforeach; ?>

			<?php if ( ! $proofs ) : ?>
				<p class="description"><?php esc_html_e( 'No proof has been uploaded for this order yet.', 'bekreon-for-woocommerce' ); ?></p>
			<?php endif; ?>

			<?php if ( ProofRepository::STATE_APPROVED === $state ) : ?>
				<p class="description"><?php esc_html_e( 'Every proof on this order is approved.', 'bekreon-for-woocommerce' ); ?></p>
			<?php else : ?>
				<div class="bekreon-upload">
					<label for="bekreon-file"><strong><?php esc_html_e( 'Upload proof', 'bekreon-for-woocommerce' ); ?></strong></label><br />
					<p>
						<label for="bekreon-scope"><?php esc_html_e( 'Proof for', 'bekreon-for-woocommerce' ); ?></label>
						<select id="bekreon-scope">
							<option value="0"><?php esc_html_e( 'Whole order', 'bekreon-for-woocommerce' ); ?></option>
							<?php foreach ( Embleon::logo_lines( $order ) as $line ) : ?>
								<option value="<?php echo esc_attr( (string) $line['item_id'] ); ?>"><?php echo esc_html( $line['label'] ); ?></option>
							<?php endforeach; ?>
						</select>
					</p>
					<input type="file" id="bekreon-file" accept="<?php echo esc_attr( self::accept() ); ?>" />
					<button type="button" class="button button-primary" data-bekreon="upload"><?php esc_html_e( 'Upload', 'bekreon-for-woocommerce' ); ?></button>
					<p class="description">
						<?php
						echo esc_html(
							sprintf(
								/* translators: 1: allowed file types, 2: maximum upload size */
								__( '%1$s, up to %2$s. Uploading does not contact the customer.', 'bekreon-for-woocommerce' ),
								\VProdukter\Bekreon\Storage::type_names(),
								size_format( \VProdukter\Bekreon\Storage::max_bytes() )
							)
						);
						?>
					</p>
				</div>
			<?php endif; ?>

			<?php if ( ! $sendable && $proofs && ! in_array( $state, array( ProofRepository::STATE_AWAITING, ProofRepository::STATE_APPROVED ), true ) ) : ?>
				<p class="description"><?php esc_html_e( 'A proof cannot be sent while the order has its current status.', 'bekreon-for-woocommerce' ); ?></p>
			<?php endif; ?>
			<p class="description">
				<?php
				echo esc_html(
					sprintf(
						/* translators: %s: order status name */
						__( 'Sending a proof moves the order to “%s” until the proof is approved.', 'bekreon-for-woocommerce' ),
						$hold
					)
				);
				?>
			</p>
			<p class="bekreon-message" role="status" aria-live="polite"></p>
		</div>
		<?php
	}

	/**
	 * Render one proof card.
	 *
	 * @param \WC_Order            $order Order.
	 * @param array<string, mixed> $proof Proof record.
	 * @return void
	 */
	private static function render_proof( \WC_Order $order, array $proof ): void {
		$order_id = $order->get_id();
		$url      = wp_nonce_url(
			add_query_arg(
				array(
					'action' => 'bekreon_proof_file',
					'order'  => $order_id,
					'proof'  => $proof['id'],
				),
				admin_url( 'admin-post.php' )
			),
			'bekreon_file_' . $proof['id']
		);
		$status   = Proof::status_labels()[ $proof['status'] ] ?? '';
		$sent     = '' !== $proof['sent_at'];
		$is_image = 0 === strpos( $proof['file_mime'], 'image/' );
		$scope    = null !== $proof['item_id'] ? Embleon::line_label( $order, (int) $proof['item_id'] ) : null;
		$history  = Proof::SUPERSEDED === $proof['status'];
		?>
		<div class="bekreon-proof<?php echo $history ? ' bekreon-proof--history' : ''; ?>" data-proof="<?php echo esc_attr( $proof['id'] ); ?>">
			<?php if ( $is_image ) : ?>
				<a href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener"><img class="bekreon-thumb" src="<?php echo esc_url( $url ); ?>" alt="<?php echo esc_attr( $proof['file_name'] ); ?>" /></a>
			<?php else : ?>
				<a class="bekreon-file-tile" href="<?php echo esc_url( $url ); ?>"><span class="dashicons dashicons-media-document"></span><span><?php esc_html_e( 'Download file', 'bekreon-for-woocommerce' ); ?></span></a>
			<?php endif; ?>
			<div class="bekreon-proof__meta">
				<p>
					<strong><?php echo esc_html( sprintf( /* translators: %d: proof version */ __( 'Proof v%d', 'bekreon-for-woocommerce' ), $proof['version'] ) ); ?></strong>
					<?php echo null !== $scope ? '<em>' . esc_html( $scope ) . '</em>' : ''; ?>
					<span class="bekreon-pill bekreon-pill--<?php echo esc_attr( $proof['status'] ); ?>"><?php echo esc_html( $status ); ?></span>
				</p>
				<p><?php echo esc_html( $proof['file_name'] ); ?> · <?php echo esc_html( size_format( $proof['file_size'] ) ); ?></p>
				<p class="description">
					<?php
					echo esc_html(
						sprintf(
							/* translators: %s: date and time */
							__( 'Uploaded %s', 'bekreon-for-woocommerce' ),
							self::format_utc( $proof['uploaded_at'] )
						)
					);
					if ( $sent ) {
						echo ' · ' . esc_html(
							sprintf(
								/* translators: %s: date and time */
								__( 'Sent %s', 'bekreon-for-woocommerce' ),
								self::format_utc( $proof['sent_at'] )
							)
						);
					}
					if ( '' !== $proof['token_expires_at'] && Proof::PENDING === $proof['status'] ) {
						echo ' · ' . esc_html(
							sprintf(
								/* translators: %s: date and time */
								__( 'Link valid until %s', 'bekreon-for-woocommerce' ),
								self::format_utc( $proof['token_expires_at'] )
							)
						);
					}
					if ( '' !== $proof['decided_at'] ) {
						echo ' · ' . esc_html(
							sprintf(
								/* translators: %s: date and time */
								__( 'Decided %s', 'bekreon-for-woocommerce' ),
								self::format_utc( $proof['decided_at'] )
							)
						);
					}
					?>
				</p>
				<?php if ( '' !== $proof['customer_comment'] ) : ?>
					<blockquote class="bekreon-comment"><strong><?php esc_html_e( 'Customer comment:', 'bekreon-for-woocommerce' ); ?></strong><br /><?php echo nl2br( esc_html( $proof['customer_comment'] ) ); ?></blockquote>
				<?php endif; ?>
				<?php if ( Proof::CHANGES_REQUESTED === $proof['status'] ) : ?>
					<p class="description"><?php esc_html_e( 'The customer asked for changes. Contact the customer and update the order if needed. You can record the approval here once they agree.', 'bekreon-for-woocommerce' ); ?></p>
				<?php endif; ?>
				<p class="bekreon-actions">
					<?php if ( $history ) : ?>
						<?php // History entry: no actions. ?>
					<?php elseif ( ! $sent ) : ?>
						<button type="button" class="button button-primary" data-bekreon="send" data-proof="<?php echo esc_attr( $proof['id'] ); ?>"><?php esc_html_e( 'Send to customer and hold order', 'bekreon-for-woocommerce' ); ?></button>
						<button type="button" class="button" data-bekreon="delete" data-proof="<?php echo esc_attr( $proof['id'] ); ?>"><?php esc_html_e( 'Remove', 'bekreon-for-woocommerce' ); ?></button>
					<?php elseif ( Proof::PENDING === $proof['status'] ) : ?>
						<button type="button" class="button" data-bekreon="send" data-proof="<?php echo esc_attr( $proof['id'] ); ?>"><?php esc_html_e( 'Renew link', 'bekreon-for-woocommerce' ); ?></button>
					<?php endif; ?>
					<?php if ( ! $history && $sent && in_array( $proof['status'], array( Proof::PENDING, Proof::CHANGES_REQUESTED ), true ) ) : ?>
						<button type="button" class="button" data-bekreon="approve" data-proof="<?php echo esc_attr( $proof['id'] ); ?>"><?php esc_html_e( 'Mark approved for customer', 'bekreon-for-woocommerce' ); ?></button>
					<?php endif; ?>
				</p>
			</div>
		</div>
		<?php
	}

	/**
	 * Value for the file input's accept attribute.
	 *
	 * @return string
	 */
	private static function accept(): string {
		return implode( ',', array_values( \VProdukter\Bekreon\Storage::allowed_mimes() ) );
	}

	/**
	 * Format a UTC MySQL datetime in the site's timezone.
	 *
	 * @param string $utc UTC datetime.
	 * @return string
	 */
	private static function format_utc( string $utc ): string {
		if ( '' === $utc ) {
			return '';
		}
		return wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) strtotime( $utc . ' UTC' ) );
	}

	/**
	 * Handle upload, send, approve, and delete.
	 *
	 * @return void
	 */
	public static function ajax(): void {
		if ( ! current_user_can( 'edit_shop_orders' ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to do this.', 'bekreon-for-woocommerce' ) ), 403 );
		}
		$order_id = isset( $_POST['order'] ) ? absint( wp_unslash( $_POST['order'] ) ) : 0;
		if ( ! $order_id || ! check_ajax_referer( 'bekreon_proof_' . $order_id, 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'The request expired. Reload the page and try again.', 'bekreon-for-woocommerce' ) ), 403 );
		}
		$order = wc_get_order( $order_id );
		if ( ! $order instanceof \WC_Order ) {
			wp_send_json_error( array( 'message' => __( 'Order not found.', 'bekreon-for-woocommerce' ) ), 404 );
		}

		$task     = isset( $_POST['task'] ) ? sanitize_key( wp_unslash( $_POST['task'] ) ) : '';
		$proof_id = isset( $_POST['proof'] ) ? preg_replace( '/[^a-f0-9\-]/', '', strtolower( sanitize_text_field( wp_unslash( $_POST['proof'] ) ) ) ) : '';

		switch ( $task ) {
			case 'upload':
				$scope = isset( $_POST['scope'] ) ? absint( wp_unslash( $_POST['scope'] ) ) : 0;
				$file  = array();

				// Every field is cleaned where it is read. WordPress does not slash $_FILES, so the temporary
				// path is sanitized without wp_unslash() (which would corrupt Windows paths) and then
				// confirmed with is_uploaded_file(). Only this clean array goes on to Workflow::upload().
				if ( isset( $_FILES['proof_file']['name'], $_FILES['proof_file']['tmp_name'], $_FILES['proof_file']['error'] )
					&& is_string( $_FILES['proof_file']['name'] ) && is_string( $_FILES['proof_file']['tmp_name'] ) && is_scalar( $_FILES['proof_file']['error'] ) ) {
					$file = array(
						'name'     => sanitize_file_name( wp_unslash( $_FILES['proof_file']['name'] ) ),
						'type'     => isset( $_FILES['proof_file']['type'] ) && is_string( $_FILES['proof_file']['type'] ) ? sanitize_mime_type( wp_unslash( $_FILES['proof_file']['type'] ) ) : '',
						'tmp_name' => sanitize_text_field( $_FILES['proof_file']['tmp_name'] ),
						'error'    => absint( $_FILES['proof_file']['error'] ),
						'size'     => isset( $_FILES['proof_file']['size'] ) && is_scalar( $_FILES['proof_file']['size'] ) ? absint( $_FILES['proof_file']['size'] ) : 0,
					);
					if ( '' === $file['name'] || ( UPLOAD_ERR_OK === $file['error'] && ( '' === $file['tmp_name'] || ! is_uploaded_file( $file['tmp_name'] ) ) ) ) {
						$file = array();
					}
				}

				$result = $file ? Workflow::upload( $order, $file, $scope ) : new \WP_Error( 'bekreon_upload', __( 'Choose a file first.', 'bekreon-for-woocommerce' ) );
				$done   = __( 'Proof uploaded.', 'bekreon-for-woocommerce' );
				break;
			case 'send':
				$result = Workflow::send( $order, (string) $proof_id );
				$done   = __( 'Proof sent. The order is on hold until it is approved.', 'bekreon-for-woocommerce' );
				break;
			case 'approve':
				$result = Workflow::approve_as_admin( $order, (string) $proof_id );
				$done   = __( 'Proof approved.', 'bekreon-for-woocommerce' );
				break;
			case 'delete':
				$result = Workflow::delete_unsent( $order, (string) $proof_id );
				$done   = __( 'Proof removed.', 'bekreon-for-woocommerce' );
				break;
			default:
				$result = new \WP_Error( 'bekreon_task', __( 'Unknown action.', 'bekreon-for-woocommerce' ) );
				$done   = '';
		}

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 );
		}
		wp_send_json_success( array( 'message' => $done ) );
	}
}
