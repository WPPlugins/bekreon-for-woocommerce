<?php
/**
 * My Account: show the open proof on the order view and let the signed-in owner answer it.
 *
 * @package Bekreon
 */

declare(strict_types=1);

namespace VProdukter\Bekreon\Frontend;

use VProdukter\Bekreon\Integration\Embleon;
use VProdukter\Bekreon\Proof;
use VProdukter\Bekreon\ProofRepository;
use VProdukter\Bekreon\Settings;
use VProdukter\Bekreon\Workflow;

/**
 * Account view of a proof. Only the order owner sees it (WooCommerce gates the order page).
 */
final class MyAccount {

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'template_redirect', array( self::class, 'handle_post' ), 5 );
		add_action( 'woocommerce_order_details_after_order_table', array( self::class, 'render' ) );
		add_filter( 'woocommerce_my_account_my_orders_actions', array( self::class, 'list_action' ), 10, 2 );
		add_action( 'wp_enqueue_scripts', array( self::class, 'assets' ) );
	}

	/**
	 * Load the stylesheet on the order view only.
	 *
	 * @return void
	 */
	public static function assets(): void {
		if ( function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url( 'view-order' ) ) {
			wp_enqueue_style( 'bekreon-approval', BEKREON_URL . 'assets/css/approval.css', array(), BEKREON_VERSION );
		}
	}

	/**
	 * "Review proof" button on the orders list while a proof is open.
	 *
	 * @param mixed $actions Actions.
	 * @param mixed $order   Order.
	 * @return array<string, array<string, string>>
	 */
	public static function list_action( $actions, $order ): array {
		$actions = is_array( $actions ) ? $actions : array();
		if ( $order instanceof \WC_Order && ProofRepository::STATE_AWAITING === ProofRepository::state( $order ) ) {
			$actions['bekreon_review'] = array(
				'url'  => $order->get_view_order_url(),
				'name' => __( 'Review proof', 'bekreon-for-woocommerce' ),
			);
		}
		return $actions;
	}

	/**
	 * Proofs the customer can see: the current proof per scope, once it has been sent.
	 *
	 * @param \WC_Order $order Order.
	 * @return list<array<string, mixed>>
	 */
	private static function visible_proofs( \WC_Order $order ): array {
		return array_values(
			array_filter(
				ProofRepository::current( $order ),
				static fn( array $proof ): bool => '' !== $proof['sent_at']
			)
		);
	}

	/**
	 * Process the account decision form.
	 *
	 * @return void
	 */
	public static function handle_post(): void {
		if ( ! isset( $_POST['bekreon_account_decision'], $_POST['bekreon_order'], $_POST['bekreon_proof'], $_POST['bekreon_nonce'] ) ) {
			return;
		}
		$proof_id = preg_replace( '/[^a-f0-9\-]/', '', strtolower( sanitize_text_field( wp_unslash( (string) $_POST['bekreon_proof'] ) ) ) );
		$nonce    = sanitize_text_field( wp_unslash( (string) $_POST['bekreon_nonce'] ) );
		$order_id = absint( wp_unslash( $_POST['bekreon_order'] ) );
		$order    = $order_id ? wc_get_order( $order_id ) : false;

		// Signed-in owner and a nonce for this proof come before anything else is read.
		if ( ! is_user_logged_in() || ! wp_verify_nonce( $nonce, 'bekreon_account_' . $proof_id ) || ! $order instanceof \WC_Order || $order->get_customer_id() !== get_current_user_id() ) {
			wc_add_notice( __( 'The request could not be verified. Reload the page and try again.', 'bekreon-for-woocommerce' ), 'error' );
			wp_safe_redirect( wc_get_page_permalink( 'myaccount' ) );
			exit;
		}

		$decision = sanitize_key( wp_unslash( (string) $_POST['bekreon_account_decision'] ) );
		$comment  = isset( $_POST['bekreon_comment'] ) ? sanitize_textarea_field( wp_unslash( (string) $_POST['bekreon_comment'] ) ) : '';

		$result = Workflow::customer_decide( $order, (string) $proof_id, $decision, $comment, get_current_user_id(), false );
		if ( is_wp_error( $result ) ) {
			wc_add_notice( $result->get_error_message(), 'error' );
		} else {
			wc_add_notice(
				'approve' === $decision ? __( 'Thank you, the proof is approved.', 'bekreon-for-woocommerce' ) : __( 'Thank you, we received your request for changes.', 'bekreon-for-woocommerce' ),
				'success'
			);
		}
		wp_safe_redirect( $order->get_view_order_url() );
		exit;
	}

	/**
	 * Render the proof panel under the order table.
	 *
	 * @param mixed $order Order.
	 * @return void
	 */
	public static function render( $order ): void {
		if ( ! $order instanceof \WC_Order || $order->get_customer_id() !== get_current_user_id() || ! get_current_user_id() ) {
			return;
		}
		$proofs = self::visible_proofs( $order );
		if ( ! $proofs ) {
			return;
		}
		?>
		<section class="bekreon-account woocommerce-order-details">
			<h2><?php esc_html_e( 'Logo proof', 'bekreon-for-woocommerce' ); ?></h2>
			<?php foreach ( $proofs as $proof ) : ?>
				<?php self::render_proof( $order, $proof ); ?>
			<?php endforeach; ?>
		</section>
		<?php
	}

	/**
	 * One proof block.
	 *
	 * @param \WC_Order            $order Order.
	 * @param array<string, mixed> $proof Proof record.
	 * @return void
	 */
	private static function render_proof( \WC_Order $order, array $proof ): void {
		$img   = add_query_arg(
			array(
				'bekreon_proof_img' => $proof['id'],
				'bekreon_order'     => $order->get_id(),
				'_wpnonce'          => wp_create_nonce( 'bekreon_img_' . $proof['id'] ),
			),
			home_url( '/' )
		);
		$scope = null !== $proof['item_id'] ? Embleon::line_label( $order, (int) $proof['item_id'] ) : null;
		$open  = Proof::PENDING === $proof['status'];
		?>
		<div class="bekreon-account-proof" id="bekreon-account-proof-<?php echo esc_attr( $proof['id'] ); ?>">
			<?php echo null !== $scope ? '<h3>' . esc_html( $scope ) . '</h3>' : ''; ?>
			<p><span class="bekreon-pill bekreon-pill--<?php echo esc_attr( $proof['status'] ); ?>"><?php echo esc_html( Proof::status_labels()[ $proof['status'] ] ); ?></span></p>
			<?php if ( 0 === strpos( (string) $proof['file_mime'], 'image/' ) ) : ?>
				<img class="bekreon-proof-img" src="<?php echo esc_url( $img ); ?>" alt="<?php esc_attr_e( 'Your logo proof', 'bekreon-for-woocommerce' ); ?>" />
			<?php else : ?>
				<p><a class="bekreon-download" href="<?php echo esc_url( $img ); ?>"><?php echo esc_html( sprintf( /* translators: %s: file name */ __( 'Download proof (%s)', 'bekreon-for-woocommerce' ), $proof['file_name'] ) ); ?></a></p>
			<?php endif; ?>
			<?php if ( Proof::CHANGES_REQUESTED === $proof['status'] && '' !== $proof['customer_comment'] ) : ?>
				<blockquote class="bekreon-quote"><?php echo nl2br( esc_html( $proof['customer_comment'] ) ); ?></blockquote>
			<?php endif; ?>
			<?php if ( $open ) : ?>
				<form method="post" class="bekreon-form">
					<?php wp_nonce_field( 'bekreon_account_' . $proof['id'], 'bekreon_nonce' ); ?>
					<input type="hidden" name="bekreon_order" value="<?php echo esc_attr( (string) $order->get_id() ); ?>" />
					<input type="hidden" name="bekreon_proof" value="<?php echo esc_attr( $proof['id'] ); ?>" />
					<label for="bekreon-account-comment-<?php echo esc_attr( $proof['id'] ); ?>"><?php echo esc_html( 'yes' === Settings::all()['require_comment'] ? __( 'Comment (required if you ask for changes)', 'bekreon-for-woocommerce' ) : __( 'Comment (optional)', 'bekreon-for-woocommerce' ) ); ?></label>
					<textarea id="bekreon-account-comment-<?php echo esc_attr( $proof['id'] ); ?>" name="bekreon_comment" rows="4" maxlength="2000"></textarea>
					<div class="bekreon-buttons">
						<button type="submit" name="bekreon_account_decision" value="approve" class="button bekreon-btn bekreon-btn--approve"><?php esc_html_e( 'Approve proof', 'bekreon-for-woocommerce' ); ?></button>
						<button type="submit" name="bekreon_account_decision" value="changes" class="button bekreon-btn bekreon-btn--changes"><?php esc_html_e( 'Request changes', 'bekreon-for-woocommerce' ); ?></button>
					</div>
				</form>
			<?php endif; ?>
		</div>
		<?php
	}
}
