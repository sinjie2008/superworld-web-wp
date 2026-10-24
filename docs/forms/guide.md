# Inquiry cart and support forms — 0.3.0

The implementation is in `C:/laragon/www/superworld-wp-dev/wp-content/plugins/superworld-core`, inside the existing WordPress project `C:/laragon/www/superworld-wp-dev`. The independently configured product API remains authoritative and read-only. PHP 8.3+, WordPress 6.8+, InnoDB, PHP fileinfo and ZipArchive are required for the relevant storage/upload features. Node and Composer are build tools, not runtime dependencies.

## Shortcodes and page setup

```text
[superworld_inquiry_cart key="main-inquiry"]
[superworld_support_form]
[superworld_support_form type="technical-support" key="main-support"]
```

Use a normal WordPress page or an Elementor Shortcode widget. Set the existing catalog/Specification Search inquiry destination to the page containing the cart (the usual destination is `/inquiry/`). Existing `inquiry_url` attributes continue to work. Elementor/theme supplies the surrounding container, header, hero and footer. For reference dimensions use an appropriately wide container and remove host padding where needed. The components also support narrow desktop widgets.

`key` accepts 1–40 lowercase letters, digits, underscores or hyphens. Use distinct stable keys for independently shareable instances. Repeated server mounts and cloned/remounted Elementor markup receive unique IDs and allocated keys; dropdowns and listeners remain scoped.

| `type` | Dropdown label | Required fields |
| --- | --- | --- |
| `general-inquiry` | General Inquiry | Full name, business email, company, remarks, consent |
| `request-for-quotation` | Request for Quotation | Same |
| `technical-support` | Technical Support | Same |
| `quality-complaint` | Quality / Complaint | Same |
| `book-appointment` | Book An Appointment | Same, plus preferred date 1 |
| `anonymous` | Anonymous | Remarks and consent only |

Contact/business fields include name, job title/department, phone, business email, company, industry, country/region, timeline and website. Appointment includes location and both preferred date/time pairs. Location/time choices reproduce the reference. Submitting an appointment expresses preferences; it does not reserve a slot. Anonymous drops identifying fields server-side even if maliciously supplied. Category selections and optional attachment remain available. Inquiry requires name/email/company/consent; its remarks are optional.

The dropdown changes fields without reloading and retains shared and temporary appointment values. Inactive controls are disabled and excluded from validation/submission. The saved type is the current dropdown value.

## Deep links and history

On a page with one support form, a recognized URL type wins over the shortcode type, then General Inquiry is the fallback:

```text
/support/?type=technical-support
/support/?type=Request%20for%20Quotation
```

For multiple instances, use `?swf_main-support_type=technical-support` for `key="main-support"`; unscoped `type` does not select every instance. Switching updates the scoped URL with `replaceState`, preserves unrelated query parameters and supports browser history. Recognized human-readable reference values are accepted; unsupported types never select arbitrary templates.

## Cart and authoritative product information

The 30-day first-party `superworld_inquiry_session` cookie contains only an opaque random token. Server drafts hold product IDs, quantities and bounded context; no contact details are stored in browser cookies or local storage. The cookie is HttpOnly, SameSite=Lax, scoped to the WordPress home path and Secure on HTTPS. Cart activity extends both server retention and cookie expiry. Clearing/blocked browser storage or an expired server draft starts an empty visitor session.

Existing modern and legacy product selectors and Specification Search merge selections into the cart, deduplicate IDs and retain previous quantities. Inquiry waits for persistence before navigation. The existing cancelable `superworld:inquiry` event remains available to integrations. Quantity buttons apply atomic deltas to the locked current draft so a stale tab cannot erase another tab's products. Removal, decrement-to-zero, clear and empty-cart states are supported.

Repeated `root`, `category`, `inquiry` and `sku` query parameters import validated real products. The consumed selection parameters are removed so refresh/removal/success cannot unexpectedly reimport the old products. Catalog API lookup supplies the SKU, series, category, dimensions, specifications and supplied image/data-sheet URL. Missing image/data-sheet data is visibly unavailable. No placeholder product information is fabricated.

The category selector uses real backend IDs. Presentation orders EMC, Magnetic, Transformers, Wireless Power Transfer, Automotive and Other, renames the Transformer heading and flattens actual Automotive descendants beneath one heading. Backend leaf names and ordering remain intact; Planar capitalization and Transformer/Wireless leaf order can differ from the static reference. Selected categories save their real ID/name/path plus entered series/part number. Other requires its text value.

Saving commits the submission, item snapshots and exact submitted cart clearing together. A failed transaction keeps the cart and entered values. A lost response can be retried with the same request key to return the existing receipt. Only the request UUID is kept in sessionStorage. Changing details after an uncertain response may produce a conflict, allowing the visitor to explicitly start a new request.

## Storage and administration

Schema `1.0.0`, tracked by `superworld_forms_schema_version`, uses the actual WordPress prefix:

| Table suffix | Purpose |
| --- | --- |
| `superworld_submissions` | Reference, kind/type/status, contact/search columns, dynamic fields, categories, attachment association, consent timestamp, history, notification state, idempotency identity and timestamps |
| `superworld_submission_items` | Submission-associated product ID, SKU, quantity and immutable requested snapshot |
| `superworld_cart_drafts` | Hashed visitor token, current cart and 30-day expiry |
| `superworld_form_rates` | Temporary salted counter keys and expiry |

Schema installation uses `dbDelta`, verifies InnoDB and preserves existing records. No product import or product-backend writes occur. Hourly WordPress cron removes bounded batches of expired drafts/rate counters. The site's normal cron must run for physical cleanup; expiry checks still prevent restoring expired drafts.

Open **Tools → Inquiry Cart Submissions**, **Support Form Submissions** or **Form Settings**. These pages share navigation with existing Superworld Core diagnostics. Administrators with `manage_options` can search reference/name/company/email, filter status/type/date, sort dates, page in batches of 20, inspect every submitted field/product snapshot/category, change Pending/In Progress/Completed and export filtered CSV. Status history records UTC time and user ID. CSV contains structured fields, categories/part numbers, item snapshots and attachment metadata, includes a UTF-8 BOM and neutralizes spreadsheet formula prefixes.

Notifications default to disabled. In **Form Settings**, enable delivery, supply valid recipients and select inquiry/support notifications. Delivery uses `wp_mail()` and the site's established mail transport. Mail includes the reference/type/UTC time/summary and protected detail link. Mail failure records `failed` after the database save; retrying the browser submission does not resend mail or duplicate the record. Mail delivery should be configured for the target host during deployment.

## Private attachments and retention

Support accepts one `.pdf`, `.doc`, `.docx`, `.xls`, `.xlsx`, `.png`, `.jpg` or `.jpeg` up to 6,291,456 bytes. Extension, actual uploaded-file status, finfo MIME, image content and Office container structure are validated server-side. PHP/server upload and request limits must allow the advertised file size plus request overhead.

Attachments use random `.bin` names in a private directory outside both WordPress and the document root. The default is a site-specific `superworld-private` directory beside the document root. On a managed host, explicitly choose a writable non-public location in `wp-config.php`:

```php
define('SUPERWORLD_FORMS_PRIVATE_DIR', '/absolute/non-public/site-forms');
```

The plugin refuses a location inside WordPress/the current document root. File permissions and deny rules provide additional protection. Downloads require login, `manage_options`, a valid nonce and the exact submission/attachment association; no public file URL is emitted. Back up the private directory together with the WordPress database. Moving the private directory requires preserving its files and updating the constant.

Submissions and attachments are retained until an applicable, verified administrator-approved WordPress privacy erasure request. **Tools → Export/Erase Personal Data** uses exact verified email association. Anonymous records without an email cannot be located by those tools. File/DB erasure failures retain retry metadata and report retained data for administrator review. Deactivation/uninstallation does not silently delete business records. Establish the site's business retention policy before deployment; the plugin does not auto-purge submissions.

## REST and operational limits

New routes are additive under `/wp-json/superworld/v1/forms/`: GET `session`, GET `categories`, GET/POST `cart`, POST `submit`. Successful responses are `{success:true,data:…}`; errors use WordPress REST errors and safe field messages. Existing product REST envelopes are unchanged. Responses carrying visitor state are private/no-store.

Writes require the visitor cookie and `X-SW-Form-Token`, with same-origin/fetch-site checks. Submission additionally requires the issued `startedAt`, a two-second elapsed proof, an empty honeypot and a UUID idempotency key. This is session-bound anonymous CSRF protection, not reliance on a WordPress nonce as visitor authentication. Bounded requests, field/category/cart counts, text lengths and fixed-window rate limits apply. Direct peer addresses are salted for short-lived rate counters; arbitrary forwarding headers are not trusted. Shared proxy addresses can share a budget. These measures reduce automated abuse; they do not constitute a CAPTCHA service.

Deployment, verification, known reference differences and rollback are documented in [delivery.md](delivery.md) and [verification.md](verification.md).
