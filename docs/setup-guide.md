# Bekreon for WooCommerce — setup guide

This guide is for a shop that already runs WordPress, WooCommerce, and Embleon for WooCommerce. It assumes you can install a plugin and open an order.

## 1. Requirements

- WordPress 6.2 or later
- PHP 8.0 or later
- WooCommerce 8.2 or later
- Embleon for WooCommerce 1.0.4 or later

The plugin works with high-performance order storage (HPOS). It does not change Cart or Checkout; it only runs after an order exists.

## 2. Install and activate

1. Make sure WooCommerce and Embleon for WooCommerce are already active.
2. Upload the `bekreon-for-woocommerce` folder to `wp-content/plugins/`, or install the zip from **Plugins → Add New**.
3. Activate **Bekreon for WooCommerce**.

Activation writes default settings and creates a private upload directory. It does not change your products or orders, and it does not show anything on the shop yet.

If Embleon is not active, a notice appears on the Plugins screen and Bekreon does nothing else. A commercial install of Embleon that lives in the folder `embleon-for-woocommerce-pro` is fine.

## 3. Configure the plugin

Open **WooCommerce → Bekreon proofs**.

### Enable

Leave this off until you have looked through the other settings. When it is on, the Logo proof box appears on orders that have Embleon logo lines.

### Status while waiting for approval

Default: **Awaiting proof approval**. The order moves here when you send a proof.

### Status after approval

Default: **Ready to print**. The order moves here when the proof is approved.

### Link lifetime

How many days the customer’s approval link stays valid. Default: 30. You can renew the link from the order screen if it expires.

### Maximum upload size

Default: 10 MB, limited also by PHP’s upload limits. Allowed file types are JPEG, PNG, WebP, and PDF.

### Comment on “request changes”

When this is checked (the default), the customer must leave a comment if they ask for changes.

### Keep proofs and settings

When this is checked (the default), uninstalling the plugin leaves proofs, files, and settings in place.

Save changes, then tick **Enable** when you are ready.

## 4. What you do on an order

Open an order that has Embleon logo lines (for example after the customer has paid or the order is processing).

1. In the **Logo proof** box, check the logo lines and the customer’s file names.
2. Choose a JPEG, PNG, WebP, or PDF proof, pick **Whole order** or one logo line, and click **Upload**. Uploading does not contact the customer.
3. When the proof looks right, click **Send to customer and hold order**. The order moves to Awaiting proof approval, and the customer is emailed a secure link.
4. Wait for the customer, or use **Mark approved for customer** if they have already approved by phone or email.

You can renew the link if needed. An unsent proof can be removed and replaced.

You can upload several versions of a proof. A new version replaces the open one for the same scope: the older link stops working and the older version stays on the order as history. Choose **Whole order** or one logo line under **Proof for**; each logo line can have its own proof, and the customer approves or asks for changes on each one separately. The order moves to the approved status once every proof is approved.

## 5. What the customer does

The “Logo proof ready” email has a button to the approval page. The customer can:

- Approve the proof, or
- Ask for changes and leave a comment.

A customer who is logged in and owns the order can do the same from **My Account → Orders**, without the email link. After they decide, the page confirms what happened and the form is no longer open.

The proof file is not attached to the email. It is shown on the approval page after the link or login is checked.

## 6. Emails

Under **WooCommerce → Settings → Emails** you can enable, disable, and edit:

- **Logo proof ready** — to the customer, when you send a proof.
- **Logo proof approved** — to the shop, when the customer approves.
- **Logo proof: changes requested** — to the shop, with the comment.

The shop emails go to the site admin email by default. You can change the recipient on each email.

HTML and plain-text templates can be overridden in your theme under `bekreon-for-woocommerce/emails/`.

## 7. Protect the upload directory

Proof files are stored under:

```
wp-content/uploads/bekreon-for-woocommerce/private/
```

They are not given a public URL. The plugin writes Apache (`.htaccess`) and IIS (`web.config`) deny rules in that folder.

**Nginx** does not read `.htaccess`. Add a deny rule, for example:

```
location ^~ /wp-content/uploads/bekreon-for-woocommerce/private/ {
    deny all;
}
```

Reload Nginx after you change the configuration. On PHP’s built-in server you must block the path in the router in the same way.

## 8. Translations

Source strings are English (text domain `bekreon-for-woocommerce`). A Norwegian Bokmål (`nb_NO`) translation is included with packages that ship language files. On WordPress.org, translations are delivered through translate.wordpress.org. A `.pot` file lives in `languages/`.

## 9. If you uninstall

If **Keep proofs and settings** is checked, uninstalling removes nothing. If you turn that off, uninstalling removes the settings, the private proof files, and the proof data on orders. Orders that were still in Awaiting proof approval or Ready to print go back to the status they had before the proof was sent, or to Processing if that status is missing.
