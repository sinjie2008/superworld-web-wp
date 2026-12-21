# Forms Management · 21 December 2026

Local changes on top of the unpublished 0.6.1 working tree. The plugin version and database schema are unchanged. No catalogue synchronization, data migration or new package is required. See the [administrator guide](forms/guide.md#storage-and-administration) and [task record](forms/progress.md).

## Submission lists and deletion

Both Forms Management lists use the existing local DataTables 2.3.4 distribution, WordPress controls and the same server-side query for search, filters and export ordering. A normal page reads up to 100 summaries without fetching product snapshots. **Select All Filtered Results** fetches the matching record identities. New submissions arriving later are outside that selection. The [guide](forms/guide.md#select-and-delete-submissions) describes selection, cancellation and permanent deletion.

The authenticated WordPress AJAX handlers require POST, `manage_options` and a nonce tied to the operation and list. Each selected row also carries a nonce tied to its ID, kind and reference. The complete batch of at most 20 explicit identities is validated before any write. A filter or wildcard cannot be submitted as a delete target.

Each record uses a separate repository transaction. The repository locks and rechecks the parent identity, verifies the item count and removes only that parent's product rows and submission. History and notification state are fields on the parent. There is no separate forms notification queue to purge. Cart drafts, rate counters, catalogue products and external mail are outside the deletion.

For private files, the transaction checks other submission associations across both kinds. Only the last owner's file is removed through the existing protected attachment service after checking its ID, path, size and SHA-256. Validated bytes stay in memory during the transaction so an ordinary file or commit error can restore removed files before rollback. The filesystem cannot participate in a MySQL transaction. An abrupt process or machine failure during file removal can require administrator review. The UI identifies failures and distinguishes unconfirmed or skipped work after a request interruption.

### Verification

| Gate | Result | Observed evidence |
| --- | --- | --- |
| Working WordPress | PASS | EGO opened four inquiries and 14 support submissions, selected the current page and all results, and cleared the selections. Support page 2 showed the remaining four selected. Detail 34 had two read-only DataTables rows. Detail 29 opened correctly. Both individual XLSX and all four bulk XLSX/CSV responses returned HTTP 200 with matching file signatures or headers. |
| Isolated list behavior | PASS | Fresh loopback WordPress and MySQL with private test storage, 36 records per kind. EGO checked 10/25/50/100, column sorting and visibility, status and inclusive dates, support type, search and empty results. Header selection checked ten, advancing left the next page unchecked, adding a row brought the count to 11 and clearing page 1 left one. Both tables scrolled by keyboard at 390 px without document overflow. Desktop checked at 1280 px. |
| Details and downloads | PASS | EGO downloaded four workbooks and two CSV files. ZIP and worksheet XML parsing matched 24 filtered submissions per kind in order, 48 linked inquiry products and the two individual references. Inquiry CSV contained 48 rows, support CSV 24. The detail workbook contained all three parts while search displayed one. Both return links restored filtered page 2. The protected support download matched the file SHA-256. |
| Confirmation and exact scope | PASS | EGO cancelled individual and bulk confirmations on both lists. Individual deletion left a different checked row selected. On each list, selecting 24 matches across three pages, unchecking one and confirming 23 removed exactly 23 in two requests. The unchecked row survived and pagination returned to page 1. Separate current-page deletes removed four inquiries and two support entries. |
| Ownership and recovery | PASS | A shared file remained downloadable byte for byte after the first owner was removed and disappeared after the last. A deleted support download changed from HTTP 200 to 404. A two-row batch with one bad attachment hash reported one deletion and one failure by reference. The first file of the failed record was restored. PHP checks also refused a mismatched owner, invalid path, blocked file removal and simulated commit failure. |
| Authorization | PASS | On both lists EGO received HTTP 403 for invalid nonce, changed ID/reference/kind, negative ID, duplicate ID, a mixed invalid batch and GET. Wildcard, count mismatch and logged-out requests returned 400. A previously authorized selection returned 403 after the disposable administrator was reduced to subscriber. The database and file checks showed no unauthorized removal. |
| Final reconciliation | PASS | The isolated run started with 72 parents, 72 product rows and 36 private files. After 61 successful deletions, all 11 expected parents, 11 histories, 11 notification states, ten products and six files matched. No orphaned items or files remained. Four changed PHP files parsed, Node syntax and scoped Git whitespace checks passed. |

On the working site, read-only checks matched before and after for IDs 1, 2, 18 and 27–41, all eight product rows and all 13 private files. The combined SHA-256 was `5816f7746626437f3c7403c6449fc109d80d07e1b56539e143dde0f6b5c43d43`. The forms, schema-version and SMTP options also matched. All destructive checks were isolated. No public forms, schema, SMTP or CC settings were changed. No catalogue sync, publication or deployment was performed.

### Files changed for submission lists and deletion

- `src/Forms/Admin.php`, `src/Forms/Repository.php`, `src/Forms/SubmissionDeletion.php` (new)
- `src/Forms/admin-submissions.js` (new), `src/Forms/admin-products.css`, `templates/admin-forms-list.php`
- `docs/forms/guide.md`, `docs/forms/progress.md`, `docs/release-forms-management.md`

## Requested Products and individual Excel

Inquiry details now use one **Requested Products** table. The saved product rows determine the specification columns across categories. Missing values display as —. Product IDs, file links and other saved series fields remain available through **Column visibility**. The totals always cover the full request.

The plugin serves the MIT-licensed DataTables 2.3.4 script locally with WordPress jQuery, scoped styles and a native column chooser. Inquiry details with products and the two submission lists now share these assets. The script matches the `datatables.net@2.3.4` package file by SHA-256.

**Export Excel (.xlsx)** on each detail page uses a capability check and a nonce bound to the submission ID and kind. The server reads that one record and its ordered snapshots through the existing repository. The export service and existing workbook writer produce **Submission Details** and, for an inquiry, **Product Details**. Support attachment references point to the relevant protected admin entry without embedding file contents, private paths or download tokens. Anonymous workbooks omit contact fields and original attachment names.

### Verification of the two detail-page changes

| Gate | Result | Evidence |
| --- | --- | --- |
| Table and snapshots | PASS | EGO opened IDs 1, 18, 33 and 34. The respective type and quantity totals were 1/2, 4/4, 1/2 and 2/5. ID 18 combined A4K and RCC0605 in 13 visible columns with ten unavailable cells. ID 34 retained 0.011 and 0.012 µH, 120 mΩ and quantities 2 and 3. The read-only comparison covered 61 saved specification entries including nulls plus five SPQ values. |
| Table interactions | PASS | EGO checked search, reset, numeric sorting in both directions, hiding and restoring a specification, showing Part ID, keyboard horizontal scrolling and the 390 px column menu. The largest stored inquiry had four rows. In-memory browser copies brought the table to 100 rows for Next, Previous and 10/25/50/100 page lengths. Reload restored four rows. |
| Individual inquiry exports | PASS | EGO downloaded four actual workbooks. ID 34 had a one-row search result and hidden inductance. Both rows and both inductances were present in Excel. ID 18 showed rows 3–4 using a temporary two-row browser page size. All four original products appeared in the workbook. All eight product numbers read back as text, with numeric quantities, saved categories, units and specifications. |
| Support and privacy | PASS | EGO downloaded IDs 2 and 27–32 covering General Inquiry, Request for Quotation, Technical Support, Quality / Complaint, Book An Appointment and Anonymous. All seven files had one detail row and one protected reference. The appointment address resolved to its authenticated download control. Anonymous fields and filename were suppressed. Across the 11 ZIP-checked workbooks, openpyxl 3.1.5 matched 69 populated fields and found no formula cells. |
| Controls and access | PASS | EGO confirmed the top-right control on all 11 pages. Sampled inquiry and support pages had zero horizontal document overflow at 390, 768 and 1280 px. Invalid nonce, substituted ID and substituted kind returned HTTP 403. Invalid ID and kind returned 400. A separate permission-denied check stopped before the repository read. |
| Bulk regression | PASS | EGO downloaded both formats for both lists before and after adding the individual action. The CSV files matched byte for byte and all XLSX ZIP members matched. Both formats also returned only ID 29 under the appointment filter and IDs 33 then 34 under the pending, date and ascending filters. |
| Disposable edge cases | PASS | In-memory records covered 100 products, a final-row specification, distinct units, a real zero, 40,000-character text, formula prefixes, eight text identifiers, legacy contact fields, hidden anonymous values, two appointment preferences and paired category and part number entries. |

The before and after SHA-256 for all 11 hydrated records, ordered snapshots and seven attachment files was `058b629a14d6aefc36d7d77d364dcb2db98e84e3b33a8d6be7cab80e63b0ba14`. The combined forms and SMTP options fingerprint also matched. Demo IDs 27–34 are intact. No database changes, public form or navigation edits, notification changes, catalogue synchronization or publication were performed.

### Files changed for these two tasks

- `src/Forms/Admin.php`, `src/Forms/SubmissionPresenter.php`, `src/Forms/SubmissionExport.php`, `templates/admin-forms-detail.php`
- `src/Forms/admin-products.js`, `src/Forms/admin-products.css`, `assets/datatables/dataTables.min.js`, `assets/datatables/License.txt` (new)
- `docs/forms/guide.md`, `docs/forms/progress.md`, `docs/release-forms-management.md`

## Earlier Forms Management changes

1. WordPress detail pages now present the saved fields, products, quantities, specifications, attachments and status history in sections. Anonymous submissions use an allowlist for remarks and consent. The projection also applies to exports and contact fields in notifications.
2. The **Export** selector supports XLSX and CSV. Both use the existing filtered repository reads in batches. The inquiry workbook links **Submissions** to **Product Details** by reference. Inquiry CSV repeats the submission on each product line. Single-type support exports include the relevant fields and remarks heading.
3. Administrators can set optional comma-separated **CC** addresses under **Form Settings → Email Notifications**. The existing settings option stores the list. Empty or missing CC sends no extra header. Duplicate addresses, including primary recipients, are removed case-insensitively. Invalid input keeps the previous valid copies and shows an error. Delivery revalidates the list before calling `wp_mail()`.

Saved values take precedence over catalogue data. The presenter looks up series definitions once per path during a request and uses saved field labels when catalogue information is unavailable. A missing unit stays unspecified. The catalogue reports aggregate DCR ranges in ohms, while its product table uses milliohms. The presenter keeps the original part number and resistance value, applying mΩ to that raw DCR value unless the saved field supplies its own unit.

The workbook uses PHP ZipArchive and explicit text cells for strings. CSV guards formula prefixes and identifiers vulnerable to numeric or date conversion with a leading apostrophe. The existing admin capability checks, nonces, private download handler and submission storage remain in place.

## Earlier local verification

| Gate | Result | Observed evidence |
| --- | --- | --- |
| Submission details | PASS | EGO opened all 11 existing records, including IDs 27–34. The four inquiries contained eight product lines. All seven support records had protected attachment links. The six support types, anonymous field omission, appointment preferences and status history were checked. The expanded snapshot on ID 34 fit at 390 px. Its two products retained 0.011 and 0.012 µH. The first retained quantity 2 and 120 mΩ. |
| Catalogue and historical values | PASS | Historical A4K and current SCI0402C and RCC0605 lines retained their saved values. Disposable cases covered a new specification with a custom unit, saved unit precedence, zero, an unavailable series and a status transition. |
| Downloads | PASS | EGO saved 11 pairs of real XLSX and CSV files. ZIP integrity, openpyxl 3.1.5 and CSV parsing confirmed four submission rows and eight linked product rows, seven support rows, and one record for each of six support types filtered to 21 December. Combined pending, date and ascending filters selected IDs 33 then 34. A reference search selected only 33. Completed status returned headers and no data. Invalid nonce and format returned 403 and 400. |
| Export edge cases | PASS | Disposable 24-row sets for each kind crossed offsets 0, 10 and 20. Verified a last-batch specification, paired categories, leading zeros, date-like, scientific-notation and 21-digit identifiers, Unicode, quoted multiline text and formula-triggering prefixes. No workbook formula cells or raw serialized submission structures appeared. |
| Settings | PASS | EGO checked the blank field, its label, nonce-bearing form and serialization of two addresses. No live settings were saved. The registered WordPress sanitizer and options hooks ran with in-memory storage. Save and re-render, clear, omitted CC, duplicate and primary overlap, 13 invalid inputs including CR/LF, unchanged Turnstile values and access denial passed. |
| Notification flow | PASS | Exercised real WordPress mail parsing with the active WP Mail SMTP MailCatcherV6 class and an in-process test subclass that intercepted delivery. Captured 18 attempts for reserved test addresses. All seven variants ran with and without CC. Additional cases covered a legacy option, injected stored input, duplicate copies and mail failure. Disabled kinds and repeat claims sent nothing. No SMTP connection or external inbox delivery was tested. |

The combined SHA-256 of the repository's hydrated records, ordered product snapshots and seven attachment files matched before and after each gate. The value was `058b629a14d6aefc36d7d77d364dcb2db98e84e3b33a8d6be7cab80e63b0ba14`. The original forms settings fingerprint also matched. No historical submission, demo record, attachment, SMTP configuration or public template was edited. Browser downloads contained private data and were removed after verification.

## Files in the earlier change

- `src/Forms/Admin.php`, `src/Forms/Notifications.php`
- `src/Forms/SubmissionPresenter.php`, `src/Forms/SubmissionExport.php`, `src/Forms/Workbook.php` (new)
- `templates/admin-forms-detail.php`, `templates/admin-forms-list.php`, `templates/admin-forms-settings.php`
- `docs/forms/guide.md`, `docs/forms/progress.md`, `docs/release-forms-management.md` (new release notes)

Independent acceptance remains with Dots. No commit, package publication or deployment was performed.
