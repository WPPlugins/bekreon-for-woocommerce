<?php
/**
 * Shared WC_Email setup for the Bekreon emails.
 *
 * @package Bekreon
 */

declare(strict_types=1);

namespace VProdukter\Bekreon\Emails;

/**
 * Common template handling. Templates can be overridden in the theme under bekreon-for-woocommerce/.
 */
abstract class BaseEmail extends \WC_Email {

	/**
	 * Context passed to the templates.
	 *
	 * @var array<string, mixed>
	 */
	protected array $context = array();

	/**
	 * Template folder inside the plugin.
	 *
	 * @return string
	 */
	protected function base(): string {
		return BEKREON_DIR . 'templates/';
	}

	/**
	 * Fill the shared properties.
	 *
	 * @param string $id          Email id.
	 * @param string $title       Settings title.
	 * @param string $description Settings description.
	 * @param string $template    Template file name without folder.
	 * @param bool   $customer    Whether this email goes to a customer.
	 * @param string $dir         Template folder under templates/.
	 * @return void
	 */
	protected function setup( string $id, string $title, string $description, string $template, bool $customer, string $dir = 'emails/' ): void {
		$this->id             = $id;
		$this->customer_email = $customer;
		$this->title          = $title;
		$this->description    = $description;
		$this->template_html  = $dir . $template . '.php';
		$this->template_plain = $dir . 'plain/' . $template . '.php';
		$this->template_base  = $this->base();
		$this->placeholders   = array(
			'{order_number}' => '',
			'{site_title}'   => $this->get_blogname(),
		);
	}

	/**
	 * Render the HTML template.
	 *
	 * @return string
	 */
	public function get_content_html(): string {
		return wc_get_template_html( $this->template_html, $this->args( false ), '', $this->template_base );
	}

	/**
	 * Render the plain-text template.
	 *
	 * @return string
	 */
	public function get_content_plain(): string {
		return wc_get_template_html( $this->template_plain, $this->args( true ), '', $this->template_base );
	}

	/**
	 * Template arguments.
	 *
	 * @param bool $plain Whether plain text.
	 * @return array<string, mixed>
	 */
	protected function args( bool $plain ): array {
		return array_merge(
			array(
				'order'              => $this->object,
				'email_heading'      => $this->get_heading(),
				'additional_content' => $this->get_additional_content(),
				'sent_to_admin'      => ! $this->customer_email,
				'plain_text'         => $plain,
				'email'              => $this,
			),
			$this->context
		);
	}

	/**
	 * Send and leave an order note.
	 *
	 * @param \WC_Order $order Order.
	 * @param string    $to    Recipient override. Empty uses the configured recipient.
	 * @return void
	 */
	protected function deliver( \WC_Order $order, string $to = '' ): void {
		$to = '' !== $to ? $to : (string) $this->get_recipient();
		if ( ! $this->is_enabled() || '' === $to ) {
			return;
		}
		$sent = $this->send( $to, $this->get_subject(), $this->get_content(), $this->get_headers(), $this->get_attachments() );
		$order->add_order_note(
			$sent
				? sprintf(
					/* translators: %s: email title */
					__( 'Email sent: %s.', 'bekreon-for-woocommerce' ),
					$this->get_title()
				)
				: sprintf(
					/* translators: %s: email title */
					__( 'Email could not be sent: %s.', 'bekreon-for-woocommerce' ),
					$this->get_title()
				)
		);
	}
}
