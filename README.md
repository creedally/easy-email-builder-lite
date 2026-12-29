# Easy Email Builder Lite

Design emails with drag and drop, then use them for WooCommerce, Contact Form 7 and WordPress account emails.

**Contributors:** [creedally](https://profiles.wordpress.org/creedally/)  
**Tags:** email builder, email templates, woocommerce emails, contact form 7, html email  
**Requires at least:** 5.8  
**Tested up to:** 7.2  
**Stable tag:** 1.0.0  
**Requires PHP:** 7.4  
**License:** [GPLv2 or later](https://www.gnu.org/licenses/gpl-2.0.html)

## Description

Easy Email Builder Lite lets you design the emails your WordPress site sends, without writing code. Build a template by dragging blocks into place, preview it, then choose which emails should use it.

### Emails you can design

- **WooCommerce:** choose a template for each email in the WooCommerce settings, including "Confirm email address"
- **Contact Form 7:** choose a template for each form
- **WordPress accounts:** new user registration (to the user and to the site admin), password reset request and password changed

### Blocks

- **Content:** heading, text, image, button, divider, HTML, rating, icon list, gallery and progress
- **Structure:** header, brand logo, section, group, spacer and footer
- **WooCommerce:** product, order, customer, coupon, shipping, payment and store address

### Design tools

- Template categories you can add, edit, trash and restore
- Ready-made designs for welcome, order, coupon, product launch, referral and account emails
- Your own logo, brand name and colours for new blocks
- Different sizes, colours and spacing for mobile
- Desktop and mobile preview, with sample data or a real WooCommerce order
- Undo, redo and the last 5 saved versions of each template
- Import a complete HTML email, then edit its text, links and images
- Export any template as HTML

### Dynamic tags

Add tags for details such as the customer name, order number, coupon or shipping address. The real values are filled in when the email is sent. You can set fallback text for empty values, for example `{{customer.first_name|there}}`.

### Easy Email Builder Pro

Easy Email Builder Pro is a separate plugin. It adds:

- Social, video, quote, table, signature and subscription blocks
- Saved and global blocks
- Custom CSS and custom CSS classes
- Hiding blocks on desktop or mobile

These items appear in the builder with a PRO label. They are not included in this plugin, and everything else works without a licence key. [Learn about Easy Email Builder Pro](https://easyemailbuilder.com/).

### Source code

The readable source of every built file is included in the plugin. JavaScript is in `assets/js` and styles are in `assets/scss`. The files in `assets/build` are made from them with `npm install` and `npm run build`.

Libraries used: [SweetAlert2](https://github.com/sweetalert2/sweetalert2) (MIT licence) for dialogs, and icons from [Lucide](https://github.com/lucide-icons/lucide) (ISC licence).

## Installation

1. In your dashboard, go to **Plugins > Add New** and search for "Easy Email Builder Lite". You can also upload the plugin zip file.
2. Click **Install Now**, then **Activate**.
3. Go to **Email Templates > Branding** and add your logo and colours.
4. Go to **Email Templates > Add New** and build your first email.
5. Go to **Email Templates > Settings** and choose which emails use your templates.

## Frequently Asked Questions

### Do I need WooCommerce or Contact Form 7?

No. Both are optional. You can use the plugin for WordPress account emails on their own.

### How do I use a template for a WooCommerce email?

Turn on WooCommerce email templates in **Email Templates > Settings**. Then go to **WooCommerce > Settings > Emails**, open an email and choose a template under **Email Template**.

### How do I use a template for a Contact Form 7 form?

Turn on Contact Form 7 email templates in **Email Templates > Settings**. Then edit the form, open the **Email Template** tab and choose a template.

### Does the plugin deliver my emails?

No. It creates the email content, and WordPress sends the email the same way as before. If you use an SMTP plugin, it keeps working.

### Can I use an HTML email I already have?

Yes. Use the import button in the builder to paste the code or upload an .html file. The code is checked first, and broken or unsafe code is rejected with a message.

### What happens to my templates when I delete a category?

They are kept. A category goes to the trash first. If you restore it, its templates go back into it.

### Can I go back to an earlier version of a template?

Yes. The builder keeps the last 5 saved versions. Open **History** to restore one.

### Does the plugin send data to another service?

No. It does not track you, load files from other servers or contact any outside service.

### Can I use this plugin and Easy Email Builder Pro together?

Yes. Both use the same templates, categories and email choices. A Pro block in a shared template shows a notice in this plugin and stays saved in the template.

### Are my templates deleted when I remove the plugin?

No. Your templates and settings stay in the database.

## Screenshots

1. Build an email by dragging blocks into place.
2. Start from a ready-made design.
3. Preview the email with sample data or a real order.
4. Set your brand name, logo and colours.
5. Choose which WordPress emails use your templates.

## Changelog

### 1.0.0

- First release.
- Drag-and-drop email builder with content, structure and WooCommerce blocks
- Templates for WooCommerce, Contact Form 7 and WordPress account emails
- Ready-made designs, branding settings and mobile styles
- HTML import and export
- Live preview, undo and redo, and version history
- Template categories with trash and restore
- Dynamic tags with fallback text

## Upgrade Notice

### 1.0.0

First release.

## Development

Node.js and npm are needed to rebuild the assets.

```bash
npm install
npm run build
```

| Path | Contents |
| --- | --- |
| `includes/` | PHP classes |
| `templates/` | Admin screens and the WooCommerce email template |
| `assets/js/` | JavaScript source |
| `assets/scss/` | Style source |
| `assets/build/` | Built files loaded by WordPress; do not edit by hand |

### Render a template in PHP

```php
$html = eeblite_render_template(
	$template_id,
	array(
		'customer' => array( 'first_name' => 'Jane' ),
	)
);

wp_mail( 'jane@example.com', 'Hello', $html, array( 'Content-Type: text/html; charset=UTF-8' ) );
```

For a WooCommerce order, build the values from the order:

```php
$context = EEBLite_WooCommerce::build_context( array( 'order' => $order ) );
$html    = eeblite_render_template( $template_id, $context );
```

### Filters

| Filter | Changes |
| --- | --- |
| `eeblite_merge_tag_groups` | Tags listed in the builder |
| `eeblite_merge_tag_context` | Values used to fill tags |
| `eeblite_sample_context` | Sample values used in the preview |
| `eeblite_evaluate_condition` | Result of a display condition |
| `eeblite_store_data` | WooCommerce store details |
| `eeblite_store_phone` | Store phone number |
| `eeblite_shipping_tracking_url` | Tracking link for an order |
| `eeblite_rate_limit` | Preview request limit, as `array( requests, seconds )` |