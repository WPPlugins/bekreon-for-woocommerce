<?php
/**
 * Public approval page reached through the secure link: approve, or request changes with a comment.
 *
 * @package Bekreon
 */

declare(strict_types=1);

namespace VProdukter\Bekreon\Frontend;

use VProdukter\Bekreon\Identity;
use VProdukter\Bekreon\Integration\Embleon;
use VProdukter\Bekreon\Proof;
use VProdukter\Bekreon\ProofRepository;
use VProdukter\Bekreon\RateLimit;
use VProdukter\Bekreon\Storage;
use VProdukter\Bekreon\Token;
use VProdukter\Bekreon\Workflow;

/**
 * Handles /?bekreon_token=ORDERID.TOKEN. It is a standalone page: no theme, no indexing, no caching,
 * no referrer, and the same neutral message for an unknown, wrong, or malformed link.
 */
final class Approval {

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'template_redirect', array( self::class, 'route' ), 1 );
	}

	/**
	 * Send headers that keep the link out of caches, search engines and referrers.
	 *
	 * @return void
	 */
	private static function private_headers(): void {
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow, noarchive' );
		header( 'Referrer-Policy: no-referrer' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'X-Frame-Options: DENY' );
		header( "Content-Security-Policy: default-src 'none'; img-src 'self'; style-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'" );
	}

	/**
	 * Route a request that carries a token, or a My Account proof image.
	 *
	 * @return void
	 */
	public static function route(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only views: the secret token (or the signed-in owner plus a nonce for the image) is the credential. The decision form checks a nonce and an HMAC.
		if ( isset( $_GET['bekreon_proof_img'] ) ) {
			self::account_image();
			return;
		}
		if ( ! isset( $_GET['bekreon_token'] ) ) {
			return;
		}
		$value = is_string( $_GET['bekreon_token'] ) ? sanitize_text_field( wp_unslash( $_GET['bekreon_token'] ) ) : '';
		$file  = isset( $_GET['bekreon_file'] );
		// phpcs:enable

		self::private_headers();

		if ( RateLimit::blocked() ) {
			status_header( 429 );
			header( 'Retry-After: 900' );
			self::page( 'error', array( 'message' => __( 'Too many attempts. Please wait a few minutes and try again.', 'bekreon-for-woocommerce' ) ) );
		}

		$parsed = Token::parse( $value );
		$order  = $parsed ? wc_get_order( $parsed['order_id'] ) : false;
		$proof  = $parsed && $order instanceof \WC_Order ? Token::find_proof( $order, $parsed['raw'] ) : null;
		if ( ! $order instanceof \WC_Order || null === $proof ) {
			RateLimit::fail();
			status_header( 404 );
			self::page( 'error', array( 'message' => __( 'This link is not valid. Check that you opened the full link from your email, or contact the shop.', 'bekreon-for-woocommerce' ) ) );
		}

		if ( Token::expired( $proof ) ) {
			status_header( 410 );
			self::page( 'error', array( 'message' => __( 'This link has expired. Please contact the shop and ask for a new one.', 'bekreon-for-woocommerce' ) ) );
		}

		if ( $file ) {
			$path = Storage::path( $proof );
			if ( '' === $path ) {
				status_header( 404 );
				exit;
			}
			Storage::output( $proof, $path );
		}

		$error = '';
		if ( 'POST' === ( isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '' ) ) {
			$error = self::handle_post( $order, $proof );
			if ( '' === $error ) {
				wp_safe_redirect( Token::url( $parsed['order_id'], $parsed['raw'] ), 303 );
				exit;
			}
			$proof = ProofRepository::find( $order, $proof['id'] ) ?? $proof;
		}

		self::page(
			'proof',
			array(
				'order'     => $order,
				'proof'     => $proof,
				'error'     => $error,
				'image_url' => add_query_arg( 'bekreon_file', '1', Token::url( $order->get_id(), $parsed['raw'] ) ),
				'csrf'      => Token::csrf( $proof ),
				'nonce'     => wp_create_nonce( 'bekreon_decide_' . $proof['id'] ),
				'scope'     => null !== $proof['item_id'] ? Embleon::line_label( $order, (int) $proof['item_id'] ) : null,
			)
		);
	}

	/**
	 * Process the decision form. Returns an error message, or an empty string on success.
	 *
	 * @param \WC_Order            $order Order.
	 * @param array<string, mixed> $proof Proof.
	 * @return string
	 */
	private static function handle_post( \WC_Order $order, array $proof ): string {
		// Two checks: a WordPress nonce for this proof, and an HMAC bound to the proof and its current link token.
		$nonce = isset( $_POST['bekreon_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['bekreon_nonce'] ) ) : '';
		$csrf  = isset( $_POST['bekreon_csrf'] ) ? sanitize_text_field( wp_unslash( $_POST['bekreon_csrf'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'bekreon_decide_' . $proof['id'] ) || ! hash_equals( Token::csrf( $proof ), $csrf ) ) {
			RateLimit::fail();
			return __( 'The form expired. Reload the page and try again.', 'bekreon-for-woocommerce' );
		}
		$decision = isset( $_POST['bekreon_decision'] ) ? sanitize_key( wp_unslash( $_POST['bekreon_decision'] ) ) : '';
		$comment  = isset( $_POST['bekreon_comment'] ) ? sanitize_textarea_field( wp_unslash( $_POST['bekreon_comment'] ) ) : '';

		$user_id = is_user_logged_in() && $order->get_customer_id() === get_current_user_id() ? get_current_user_id() : 0;
		$result  = Workflow::customer_decide( $order, $proof['id'], $decision, $comment, $user_id, true );
		return is_wp_error( $result ) ? $result->get_error_message() : '';
	}

	/**
	 * Stream a proof image to the signed-in owner on the My Account page.
	 *
	 * @return void
	 */
	private static function account_image(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Verified with wp_verify_nonce below.
		$order_id = isset( $_GET['bekreon_order'] ) ? absint( wp_unslash( $_GET['bekreon_order'] ) ) : 0;
		$proof_id = isset( $_GET['bekreon_proof_img'] ) ? preg_replace( '/[^a-f0-9\-]/', '', strtolower( sanitize_text_field( wp_unslash( $_GET['bekreon_proof_img'] ) ) ) ) : '';
		$nonce    = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';
		// phpcs:enable
		$order = $order_id ? wc_get_order( $order_id ) : false;
		if ( ! is_user_logged_in() || ! wp_verify_nonce( $nonce, 'bekreon_img_' . $proof_id ) || ! $order instanceof \WC_Order || $order->get_customer_id() !== get_current_user_id() ) {
			status_header( 403 );
			exit;
		}
		$proof = ProofRepository::find( $order, (string) $proof_id );
		$path  = null !== $proof ? Storage::path( $proof ) : '';
		if ( '' === $path ) {
			status_header( 404 );
			exit;
		}
		Storage::output( $proof, $path );
	}

	/**
	 * Print a full HTML page and stop.
	 *
	 * @param string               $view View: proof or error.
	 * @param array<string, mixed> $data View data.
	 * @return void
	 */
	private static function page( string $view, array $data ): void {
		wp_enqueue_style( 'bekreon-approval', BEKREON_URL . 'assets/css/approval.css', array(), BEKREON_VERSION );
		$site = get_bloginfo( 'name' );
		?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>" />
	<meta name="viewport" content="width=device-width, initial-scale=1" />
	<meta name="robots" content="noindex,nofollow,noarchive" />
	<meta name="referrer" content="no-referrer" />
	<title><?php echo esc_html( sprintf( /* translators: %s: site name */ __( 'Logo proof – %s', 'bekreon-for-woocommerce' ), $site ) ); ?></title>
	<?php wp_print_styles( 'bekreon-approval' ); ?>
</head>
<body class="bekreon-page">
	<main class="bekreon-card">
		<p class="bekreon-site"><?php echo esc_html( $site ); ?></p>
		<?php
		if ( 'proof' === $view ) {
			self::render_proof( $data );
		} else {
			echo '<h1>' . esc_html__( 'Logo proof', 'bekreon-for-woocommerce' ) . '</h1><p class="bekreon-notice bekreon-notice--error">' . esc_html( (string) $data['message'] ) . '</p>';
		}
		?>
	</main>
</body>
</html>
		<?php
		exit;
	}

	/**
	 * The proof view: image, lines, and either the form or the final state.
	 *
	 * @param array<string, mixed> $d View data.
	 * @return void
	 */
	private static function render_proof( array $d ): void {
		/** The order being shown.
		 *
		 * @var \WC_Order $order
		 */
		$order = $d['order'];
		$proof = $d['proof'];
		$open  = Proof::PENDING === $proof['status'] && '' !== $proof['sent_at'];
		?>
		<h1><?php echo esc_html( sprintf( /* translators: %s: order number */ __( 'Logo proof for order #%s', 'bekreon-for-woocommerce' ), $order->get_order_number() ) ); ?></h1>
		<?php if ( '' !== $d['error'] ) : ?>
			<p class="bekreon-notice bekreon-notice--error" role="alert"><?php echo esc_html( $d['error'] ); ?></p>
		<?php endif; ?>

		<?php if ( Proof::APPROVED === $proof['status'] && 'auto' === $proof['decided_via'] ) : ?>
			<p class="bekreon-notice bekreon-notice--ok"><?php esc_html_e( 'This proof was approved automatically because no reply arrived in time. If this is a mistake, please contact the shop.', 'bekreon-for-woocommerce' ); ?></p>
		<?php elseif ( Proof::APPROVED === $proof['status'] ) : ?>
			<p class="bekreon-notice bekreon-notice--ok"><?php esc_html_e( 'Thank you. You approved this proof, and we will go ahead with your order.', 'bekreon-for-woocommerce' ); ?></p>
		<?php elseif ( Proof::CHANGES_REQUESTED === $proof['status'] ) : ?>
			<p class="bekreon-notice bekreon-notice--info"><?php esc_html_e( 'Thank you. We received your request for changes and will get back to you.', 'bekreon-for-woocommerce' ); ?></p>
			<?php if ( '' !== $proof['customer_comment'] ) : ?>
				<blockquote class="bekreon-quote"><?php echo nl2br( esc_html( $proof['customer_comment'] ) ); ?></blockquote>
			<?php endif; ?>
		<?php elseif ( ! $open ) : ?>
			<p class="bekreon-notice bekreon-notice--info"><?php esc_html_e( 'This proof is no longer open for approval.', 'bekreon-for-woocommerce' ); ?></p>
		<?php endif; ?>

		<?php if ( null !== $d['scope'] ) : ?>
			<p class="bekreon-scope"><?php echo esc_html( sprintf( /* translators: %s: logo line name */ __( 'This proof is for: %s', 'bekreon-for-woocommerce' ), $d['scope'] ) ); ?></p>
		<?php endif; ?>
		<?php if ( 0 === strpos( (string) $proof['file_mime'], 'image/' ) ) : ?>
			<img class="bekreon-proof-img" src="<?php echo esc_url( $d['image_url'] ); ?>" alt="<?php esc_attr_e( 'Your logo proof', 'bekreon-for-woocommerce' ); ?>" />
		<?php else : ?>
			<p><a class="bekreon-download" href="<?php echo esc_url( $d['image_url'] ); ?>"><?php echo esc_html( sprintf( /* translators: %s: file name */ __( 'Download proof (%s)', 'bekreon-for-woocommerce' ), $proof['file_name'] ) ); ?></a></p>
		<?php endif; ?>

		<ul class="bekreon-lines">
			<?php foreach ( Embleon::logo_lines( $order ) as $line ) : ?>
				<li><strong><?php echo esc_html( $line['label'] ); ?></strong><?php echo '' !== $line['applies_to'] ? ' – ' . esc_html( $line['applies_to'] ) : ''; ?></li>
			<?php endforeach; ?>
		</ul>

		<?php if ( $open ) : ?>
			<form method="post" class="bekreon-form">
				<input type="hidden" name="bekreon_csrf" value="<?php echo esc_attr( $d['csrf'] ); ?>" />
				<input type="hidden" name="bekreon_nonce" value="<?php echo esc_attr( $d['nonce'] ); ?>" />
				<label for="bekreon-comment">
					<?php echo esc_html( 'yes' === \VProdukter\Bekreon\Settings::all()['require_comment'] ? __( 'Comment (required if you ask for changes)', 'bekreon-for-woocommerce' ) : __( 'Comment (optional)', 'bekreon-for-woocommerce' ) ); ?>
				</label>
				<textarea id="bekreon-comment" name="bekreon_comment" rows="4" maxlength="2000"></textarea>
				<div class="bekreon-buttons">
					<button type="submit" name="bekreon_decision" value="approve" class="bekreon-btn bekreon-btn--approve"><?php esc_html_e( 'Approve proof', 'bekreon-for-woocommerce' ); ?></button>
					<button type="submit" name="bekreon_decision" value="changes" class="bekreon-btn bekreon-btn--changes"><?php esc_html_e( 'Request changes', 'bekreon-for-woocommerce' ); ?></button>
				</div>
			</form>
		<?php endif; ?>
		<?php
	}
}
