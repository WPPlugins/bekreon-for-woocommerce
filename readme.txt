=== Bekreon for WooCommerce ===
Contributors: vprodukter
Tags: woocommerce, proof, approval, logo, print
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 8.0
Requires Plugins: woocommerce
Stable tag: 1.0.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html
WC requires at least: 8.2
WC tested up to: 11.3.0

Logo proof approval for Embleon for WooCommerce: upload a proof, the customer approves or asks for changes, and the order waits.

== Description ==

Bekreon is an add-on for shops that already use Embleon for WooCommerce to price logo positions. After an order with logo lines comes in, the shop uploads a print proof. The customer gets an email with a secure link, approves the proof or asks for changes with a comment, and the order stays in **Awaiting proof approval** until it is approved. It then moves to **Ready to print**.

It does nothing useful without Embleon, and nothing on the shop until **Enable** is checked under WooCommerce → Bekreon proofs.

= What merchants can do =

* See the Embleon logo lines on the order screen and upload a JPEG, PNG, WebP, or PDF proof, either for the whole order or for one logo line.
* Send the proof to the customer. The order is held in Awaiting proof approval.
* Let the customer approve, or ask for changes and leave a comment, from the email link or from My Account.
* Record approval on behalf of the customer (for example after a phone call).
* Review the proof status in a column on the orders list.
* Choose the hold and approved statuses, the link lifetime, the upload size limit, and whether a comment is required when asking for changes.
* Upload as many proof versions as you need. A new version replaces the open one, and every earlier version stays on the order as history.
* Send one proof for the whole order, or a separate proof for each logo line. The customer approves or rejects each one on its own, and the order moves on when every proof is approved.

= Emails =

Three WooCommerce emails can be turned on, off, or edited under WooCommerce → Settings → Emails:

* Logo proof ready, sent to the customer with the secure approval link.
* Logo proof approved, sent to the shop when the customer approves.
* Logo proof: changes requested, sent to the shop with the customer’s comment.

The proof file is not sent as a public attachment. The approval page streams it after the link or a logged-in customer check.

= Requirements =

WordPress 6.2 or later, PHP 8.0 or later, WooCommerce 8.2 or later, and Embleon for WooCommerce 1.0.4 or later. Compatible with high-performance order storage (HPOS). Bekreon does not change Cart or Checkout; it only works after the order exists.

For a step-by-step setup, including how to protect the private proof folder on Nginx, see `docs/setup-guide.md` in the plugin folder.

= Translations =

All customer and admin strings are in English and are translation-ready (text domain `bekreon-for-woocommerce`). On WordPress.org installs, translations are delivered automatically through translate.wordpress.org.

== Installation ==

1. Install and activate WooCommerce and Embleon for WooCommerce first.
2. Upload the `bekreon-for-woocommerce` folder to `/wp-content/plugins/`, or install the zip from Plugins → Add New.
3. Activate the plugin. Activation writes default settings and a private upload directory. It does not change products or orders, and nothing happens on the shop yet.
4. Open WooCommerce → Bekreon proofs. Tick **Enable** when you are ready.

Requires WordPress 6.2+, PHP 8.0+, WooCommerce 8.2+, and Embleon for WooCommerce 1.0.4+.

== Frequently Asked Questions ==

= Why is nothing happening on my orders? =

Tick **Enable** under WooCommerce → Bekreon proofs. The Logo proof box then appears on orders that have Embleon logo lines.

= Does this plugin work without Embleon? =

No. Bekreon reads Embleon logo lines on the order. A commercial install of Embleon in a folder named `embleon-for-woocommerce-pro` is fine; Bekreon checks for Embleon when it loads.

= Why is there no Logo proof box on an order? =

The order has no Embleon logo lines, or Enable is off.

= How does the customer approve a proof? =

They use the secure link in the “Logo proof ready” email, or, if they have an account, the Logo proof panel on the order in My Account. Both let them approve or ask for changes with a comment.

= What happens if the customer asks for changes? =

The order stays in Awaiting proof approval, the comment is stored on the order, and the shop is emailed. Upload a new version for the same scope. It replaces the open one and the customer gets a fresh link. You can also agree the changes by email and use **Mark approved for customer** on the order screen.

= Are proof files publicly visible? =

No. They are stored in a private folder and are only shown after a capability check (shop staff), a valid approval link, or a logged-in customer who owns the order. On Nginx, add a deny rule for that folder (see the setup guide).

= Does it work with Cart and Checkout blocks? =

Bekreon does not change the cart or checkout. It starts after the order exists, on both classic and block checkouts, and with high-performance order storage (HPOS).

= Can I change or turn off the emails? =

Yes. Under WooCommerce → Settings → Emails, find Logo proof ready, Logo proof approved, and Logo proof: changes requested.

= What is removed if I uninstall the plugin? =

If **Keep proofs and settings** is checked (the default), nothing is removed. If you turn that off, uninstalling removes the settings, the proof files, and the proof data on orders. Orders that were still in a Bekreon status go back to their previous status (or Processing).

== Screenshots ==

1. The settings screen: Enable, the hold and approved statuses, link lifetime, and the upload limit. Nothing changes on the shop until Enable is checked.
2. The order screen: the Logo proof box lists the Embleon logo lines, the uploaded proof, and the buttons to send it or record approval.
3. The customer approval page, opened from the email link: the proof, the logo lines, and the Approve and Request changes buttons.
4. The same proof on My Account, where a signed-in customer can approve or ask for changes without the email link.

== Privacy ==

This plugin does not send data to any external service and does not track visitors. Proof files are stored on your own server in a private folder. The approval link is a random token; only its hash is stored, and the link expires. Customer comments entered on a proof are stored on the order, like other order notes.

== Changelog ==

= 1.0.2 =

* Multiple proof versions per order and a separate proof per logo line, with per-line approval, are part of this plugin. PDF proofs are accepted.
* Security: uploaded file data is sanitized and validated where it is read, before any further use. Request handlers were re-checked for nonces, capabilities and escaping.

= 1.0.1 =

* Security: the customer decision form now also checks a WordPress nonce; admin actions check the capability before the nonce.
* Cleanup: removed the feature-flag class and every limit from the plugin code. Other plugins can extend uploads through filters.

= 1.0.0 =

* First release: proof upload on orders with Embleon logo lines, a secure customer approval link, approve or request changes with a comment, custom order statuses (Awaiting proof approval and Ready to print), WooCommerce emails, a My Account view, and one proof per order.

== Upgrade Notice ==

= 1.0.2 =

Multiple proof versions, per-line proofs and PDF proofs, plus upload hardening.

= 1.0.1 =

Security hardening and code cleanup.

= 1.0.0 =

First release.
