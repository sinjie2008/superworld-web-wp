# Blockers and limitations

No implementation blocker requires user intervention. The missing build/package helpers and local spec endpoint suffix mismatch found at baseline are repaired inside the plugin.

Known contract and verification limits:

- Specification Search returns at most 500 items and has no server paging contract. Search/sort/paging apply to that returned set. Series tables use real server paging.
- Missing technical values and file URLs remain unavailable. Static source frequency, temperature and SPQ examples are not backend values. The inspected A4K source and backend provide no live document download; the disabled state is intentional.
- Inquiry actions prepare navigation parameters or a cancelable integration event. The destination form belongs to the host; no business inquiry was submitted during verification.
- Elementor owns headers, heroes, static text/media/diagrams and page layout. The five shortcode islands and optional series fragments run in its real Shortcode widget; individual children are not native editable Elementor elements. Saved-editor and remote staging operations were not performed.
- Browser rasterization and fractional document placement produce small screenshot pixel differences. Geometry, styles, content and supported interactions are checked separately; raw pixel identity is not claimed. See [visual QA](visual-qa.md).
- Current graph transport is closed. Fresh exact-source inspection and targeted tests cover changes; the old graph generation is not claimed to cover them.

The authoritative acceptance state is [feature-list.json](feature-list.json). Build/package verification and rollback are documented in [delivery.md](delivery.md).

