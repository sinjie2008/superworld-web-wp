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

Open **Superworld Core → Forms Management** with a WordPress account that has `manage_options`. Choose **Inquiry Cart Submissions** or **Support Form Submissions**. Both lists use the local DataTables script and require JavaScript. Search by reference, name, company or email. Filter by status, support form type or inclusive UTC dates. The list updates as you search or change a filter. **Filter** reapplies the current criteria.

Click a column heading to sort, choose 10, 25, 50 or 100 entries per page, or open **Column visibility** to hide and restore fields. Scroll sideways inside the table to see additional columns. **Back to submissions** preserves filters, sort order, page size and page number.

### Select and delete submissions

- Check individual rows to build a selection across pages. The header checkbox affects only the current page. A partially checked header means some rows on this page are selected.
- **Select All Filtered Results** selects all matching submissions across pages at that moment. You can then uncheck exceptions. Check the selected count before continuing. **Clear selection** removes all checks. Changing the search or filters clears the selection.
- The row's **Delete** targets only that submission, even if other rows are checked. To remove a selection, choose **Bulk Actions → Delete → Apply**. Confirm the exact count or cancel. Deletion is permanent and has no Trash step.
- A submission includes its saved requested products, history, notification state and private attachment associations. Files shared with another submission remain available to that submission. Requested products cannot be individually edited or removed.
- Review the result after deletion. A failed record is identified by reference and reason. If the connection drops, reload and verify any unconfirmed records before retrying. If a file cannot be verified, check the private storage and saved association before retrying.

### View details

**View details** groups the saved contact, request, appointment and consent fields. Status history includes the UTC timestamp, transition and system or user ID. Support attachments require a protected download. Anonymous records exclude customer fields.

For inquiries, **Requested Products** shows the total product types and requested quantity above a single table. Each row contains the saved part number, quantity, series, category and specifications. The columns cover all categories in that inquiry. A dash (—) marks a missing value. A saved zero stays zero. The catalogue supplies missing labels and units where available.

Search, select a heading to sort, scroll sideways or choose 10, 25, 50 or 100 entries per page. **Column visibility** also lets you show saved product names, IDs, file links and series information. Search and pagination leave the totals unchanged.

### Export one submission

Select **Export Excel (.xlsx)** at the top right of **View details**. The workbook contains only that submission. **Submission Details** includes the reference, UTC dates, status, notification state, saved fields and status history. For inquiries, **Product Details** contains every requested product and its saved specifications, including rows and columns outside the current table view.

Support workbooks use the applicable form fields, including appointment preferences and category and part number pairs where supplied. Each attachment reference includes the address of the attachment on the protected WordPress detail page. Open that address while signed in as an authorized administrator to download the file. Anonymous workbooks omit contact fields and replace original filenames with numbered attachment labels.

### Export submissions

On the submissions list, select **Excel (.xlsx)** or **CSV (.csv)** and click **Export**. The export includes every page matching the applied filters and search in the selected order. Row checkboxes and column visibility do not limit the export.

- Inquiry Excel files contain **Submissions** and **Product Details**. Match the rows by **Reference**. Each product occupies one row, with columns for the specifications present in the selection. The CSV repeats submission information on each product row. Count distinct references to count inquiries.
- Support exports have one row per submission. Filter by form type for the corresponding remarks heading and applicable fields. Mixed results include the form type and appointment columns. An Anonymous-only export omits customer columns. Additional category and part number pairs are numbered.
- Excel stores product numbers as text. CSV uses UTF-8 with a byte order mark. A leading apostrophe protects formula-like content and identifiers that spreadsheet programs might convert to numbers or dates. Some CSV readers display that apostrophe. Excel export needs PHP ZIP support.
- Files contain private submission data. Attachment names and sizes are included. The private storage paths and file contents stay on the server.

### Email notifications

Notifications default to disabled. In **Form Settings → Email Notifications**, enter the primary recipients, enable delivery and choose which kinds of submission to notify. **CC (optional)** accepts comma-separated email addresses. One list applies to Inquiry Cart and all six support types when their notifications are enabled. Clear it to send only to the primary recipients. Save the form settings to apply changes.

The form ignores duplicate addresses and removes primary recipients from CC, ignoring case. If a CC address is invalid, the settings screen displays an error and keeps the previous valid list, excluding any newly selected primary recipients. CC recipients are visible to everyone on that message. Use only authorized addresses.

Notifications use `wp_mail()` and the site's existing mail transport. Each message includes a summary and a link to the protected submission. Mail failure records `failed` after the submission has been saved. Retrying the original browser submission does not resend mail or duplicate the record.

Configure Cloudflare Turnstile in **Form Settings**. Save both keys with protection off. Complete the verification, select the forms to protect, enable Turnstile and save again. A blank secret field preserves the saved secret. Use **Remove saved secret** to clear it explicitly. Failed verification keeps the prior Turnstile configuration.

## Private attachments and retention

Support accepts one `.pdf`, `.doc`, `.docx`, `.xls`, `.xlsx`, `.png`, `.jpg` or `.jpeg` up to 6,291,456 bytes. Extension, actual uploaded-file status, finfo MIME, image content and Office container structure are validated server-side. PHP/server upload and request limits must allow the advertised file size plus request overhead.

Attachments use random `.bin` names in a private directory outside both WordPress and the document root. The default is a site-specific `superworld-private` directory beside the document root. On a managed host, explicitly choose a writable non-public location in `wp-config.php`:

```php
define('SUPERWORLD_FORMS_PRIVATE_DIR', '/absolute/non-public/site-forms');
```

The plugin refuses a location inside WordPress/the current document root. File permissions and deny rules provide additional protection. Downloads require login, `manage_options`, a valid nonce and the exact submission/attachment association; no public file URL is emitted. Back up the private directory together with the WordPress database. Moving the private directory requires preserving its files and updating the constant.

Submissions and attachments are retained until an authorized administrator deletes them or processes a verified WordPress privacy erasure request. **Tools → Export/Erase Personal Data** uses exact verified email association. Anonymous records without an email cannot be located by those tools. File or database erasure failures retain retry metadata and report retained data for administrator review. Deactivation and uninstallation preserve business records. Establish the site's retention policy before deployment. The plugin does not auto-purge submissions.

## REST and operational limits

New routes are additive under `/wp-json/superworld/v1/forms/`: GET `session`, GET `categories`, GET/POST `cart`, POST `submit`. Successful responses are `{success:true,data:…}`; errors use WordPress REST errors and safe field messages. Existing product REST envelopes are unchanged. Responses carrying visitor state are private/no-store.

Writes require the visitor cookie and `X-SW-Form-Token`, with same-origin/fetch-site checks. Submission additionally requires the issued `startedAt`, a two-second elapsed proof, an empty honeypot and a UUID idempotency key. This is session-bound anonymous CSRF protection, not reliance on a WordPress nonce as visitor authentication. Bounded requests, field/category/cart counts, text lengths and fixed-window rate limits apply. Direct peer addresses are salted for short-lived rate counters; arbitrary forwarding headers are not trusted. Shared proxy addresses can share a budget. These measures reduce automated abuse; they do not constitute a CAPTCHA service.

Deployment, verification, known reference differences and rollback are documented in [delivery.md](delivery.md) and [verification.md](verification.md).
