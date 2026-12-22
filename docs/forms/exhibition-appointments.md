# Exhibition appointments

2026-12-22 · ODM handover for Dot · `codex/native-elementor-widgets` · baseline `0ee9f0f` · uncommitted

**Implemented. Browser acceptance is pending.** The Calendar and the native Elementor single-event button previously sent every visitor to the same office form. Both now use the published event slug. A render filter targets appointment links inside the event detail main element. The legacy Calendar and detail shortcodes share the URL builder. It retains the same-site destination, unrelated query values, repeated keys and fragment. Route policy, Elementor content, Locations and the existing `docs/native-widgets/` work are unchanged.

Support reads `event` or an instance's `swf_<key>_event` through the read-only `GET /wp-json/superworld/v1/forms/event?event=<slug>`. Only one unambiguous Support form uses the global parameters. The event title is selected with venue and booth below. Both date selects start blank and include the local start and end days. The first remains required. Office controls and times are unchanged. Loading, invalid and unavailable states block event submission.

The selected `appointment_location` carries `event:<slug>`. PHP resolves the published, unprotected `sw_event` again, checks status, expiry and both dates, and saves the actual place under `appointment_location` with `event_id`, `event_slug`, `event_title`, `event_booth`, `event_start` and `event_end` in existing fields JSON. Submission Details, individual Excel and bulk Excel/CSV read the saved presenter fields. Event notification details use the same group. No schema, recipient, challenge, attachment or session changes.

## Verification

**VERIFIED** · Local read-only HTTP returned eight distinct Calendar targets on page one. Each of the five upcoming events matched its native detail CTA, Support URL, title, venue, booth and inclusive dates. The office link retained its original type without an event. Invalid and expired lookups returned 404.

| Event slug in the current data | 2027 date choices | Recorded booth |
| --- | --- | --- |
| nepcon-japan-2027 | 17–19 Feb | E15-1 |
| apec-2027 | 7–11 Mar | 2053 |
| embedded-world-2027 | 16–18 Mar | 3-551 |
| ites-shenzhen-2027 | 24–27 Mar | Empty, displayed as “Booth to be confirmed” |
| electronica-india-bengaluru-2027 | 22–24 Sep | H5.E105 |

**VERIFIED** · `npm.cmd run build`, PHP lint on all ten changed PHP files, JS syntax checks and CRLF-aware diff check. The served bundle matched the build. jsdom ran it against all five rendered Support islands with isolated requests, including history, cloned forms, invalid links, stale responses, office dates, all six types, anonymous fields and payload/reset behavior.

**VERIFIED** · 148 isolated PHP assertions covered query preservation, publication/status and date boundaries, office and inquiry scope, tampering, session, spam, challenge and attachment rejection, JSON save, historical and anonymous projections, individual XLSX and bulk XLSX/CSV. A retry produced one in-memory record and one intercepted notification. No live submission, database test writes or real mail. Temporary checks are outside the plugin in `%TEMP%/swc-appointment-20261222-1611/` (`live.cjs`, `dom.cjs`, `check.php`).

**VERIFIED** · A separate `reopen.cjs` check in the same temporary directory ran nine fresh full-page jsdom mounts using the served bundle. Eight requests went to the live event lookup for all five events, a direct reopen, an event-only URL and an expired event. Office mode made no event request. Labels and descriptions matched their controls. Session and category responses stayed in memory, and the harness blocked all other Forms traffic.

**BLOCKED** · EGO's embedded Node ran, but TaskSpace creation and the subsequent connection checks failed at `ego_cli bootstrap` in the managed sandbox. No alternate browser was approved. Desktop and mobile checks of Calendar → detail → Support, direct refresh, the expired state and office mode remain pending. Isolate Forms session/category requests and do not send a live form. Graph search, coverage and Jev calls also required unavailable approval, so targeted source inspection and local decisions were used.

## Paths

- Changed tracked links in `modules/elementor-presentation/integration.php`, `modules/elementor-presentation/src/EventTableWidget.php` and `src/Website/Editorial.php`.
- Changed tracked Forms code in `src/Forms/FormConfig.php`, `src/Forms/Routes.php`, `src/Forms/SubmissionPresenter.php`, `src/Forms/Notifications.php` and `src/Shortcodes/FormShortcodes.php`.
- Changed tracked UI in `templates/support-form.php`, `assets/js/forms/component.js` and rebuilt `assets/dist/forms.js`.
- New files are `src/Forms/EventAppointment.php` and `docs/forms/exhibition-appointments.md`. Include both at acceptance.

## Dots independent acceptance and approved Expo Details extension

Actual Chromium, 1440/900/390, all 5 event-specific appointment links and actual date dropdowns passed 15/15; 5/5 individual Event Details CTAs; invalid, expired and blank event blocked 9/9; ordinary office dates and six shared Office cards preserved on all three viewports. No form submitted or real email sent. Codex's 148 isolated PHP assertions and served bundle tests passed. The original Codex task was stopped after completed documented tests to avoid further failed EGO retry loops; Dots independently used local Chrome.

Approved extension: optional ACF Our Expo Page URL (event_expo_page_url) is version-controlled in existing Event Details field group. Native and fallback Calendar render a validated HTTP(S) URL in a new tab, blank/invalid renders disabled Expo Details. Existing official Registration URL and Book an Appointment links untouched. ACF actual field input rendered; real Elementor renderer independently tested with process-only metadata injection for a sample URL, no record changes. Actual 2027 Calendar at 1440/900/390 shows 15/15 disabled Expo Details until user enters links; official web and appointment links remain correct. No repo push or release packaging; untracked other work remains intact.
