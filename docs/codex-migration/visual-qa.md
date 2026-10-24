# Visual QA

Result: **PASS for the approved API component regions**, verified 2026-10-23 in headless Chrome with real API responses. All 45 page/viewport combinations and all 171 repeated-region pairs have matching computed widths and heights; neither reference nor target has page overflow. The final capture run reports zero browser exceptions or HTTP errors.

Viewports: **320, 375, 390, 430, 768, 1024, 1280, 1440 and 1920px**, each at 1000px viewport height. The source's 640/768/1024 responsive rules are retained within the component scope; the matrix exercises their mobile/tablet/desktop layouts. Host Elementor containers remain responsible for their own width, padding and surrounding static layout.

| View | Regions at each width | Pairs |
| --- | --- | ---: |
| Products | Both root category columns | 18 |
| General | Section navigation and all four family groups | 45 |
| EMC | Section navigation and all six series tables | 63 |
| A4K | Live searchable/selectable product table | 9 |
| Specification Search | Root choices, grouped categories, facets and populated results | 36 |
| Total | 45 page/width combinations | 171 |

The [comparison gallery](evidence/visual/index.html) contains **342 full-resolution PNGs**, grouped by view/width. [Measurements and capture state](evidence/visual/report.json), [raw pixel differences](evidence/visual/pixel-comparison.json) and [one-pixel phase diagnostic](evidence/visual/aligned-pixels.json) are retained. Every repeated API group is included. Screenshots use the same browser, widths, live data and equivalent unselected state; Specification Search selects the actual Chip Array Ferrite Bead category. All 29 EMC facet rows finish loading before capture.

After the final one-line series retry accessibility correction, the affected A4K table was recaptured at all nine widths; its initial layout remains unchanged. Navigation/fragment and timeout/retry checks use the final rebuilt bundle. Other region source/styles did not change after their successful comparisons.

Checked presentation includes local source font files, sizes/weights/line heights, gutters, maximum width, grid and card/table breakpoints, wrapping, field labels/units, borders, buttons, selection/pager/filter layouts and product/placeholder images. Functional state checks separately cover section-nav active/boundary behavior, mobile table/card rendering, loading/empty/errors, selected products, filters and retained rows. The four optional series fragments also passed real-value comparison and no-overflow checks at every width; their placement beside static Elementor content follows the [shortcode guide](shortcode-guide.md).

## Capture corrections and interpretation

The final comparison uses an **unmodified production build in an isolated source-identical copy** of the reference. Restarting the existing port-4173 preview after the independence test loaded its on-disk development build, whose red diagnostic outlines/labels are explicitly excluded by the source's production build. The standard `node scripts/build.mjs --mode=prod` succeeded in the temporary copy, including its production diagnostic-exclusion check. [Provenance](evidence/reference-production-provenance.json) confirms all 86 copied source/config/public files are byte-identical to the read-only reference checkout. The production comparison runs at port 4180; the original preview remains at port 4173. No reference source, worker or configuration was rewritten.

Images are decoded before capture. Final region PNGs are direct document-coordinate clips, with `fullPage` enabled and no locator auto-scroll, DOM edits, content masks or CSS overrides. This avoids the source fixed header covering a region and a compositor race observed in earlier full-document crops. The [image review](evidence/final-image-review.md) confirms source/target A4K image responses are byte-identical and visible; the final paired desktop and mobile captures include the thumbnail. Earlier diagnostic-contaminated/race-affected captures remain outside the plugin and are superseded.

Raw PNG identity is **not** the acceptance metric: 31/171 pairs are byte-pixel identical at the comparison threshold; other pairs include fractional document placement and text antialiasing differences. With a diagnostic translation of at most one pixel, no pair exceeds 5% changed pixels at a 16/255 channel threshold. This diagnostic neither changes the distributed screenshots nor hides content. Matching geometry, source styles, actual data and inspected paired captures support the acceptance result; mathematical 100% pixel identity is not claimed.

## Approved boundaries

Headers, footer, navigation, heroes, marketing, compliance, drawings/3D and unrelated static page layout are Elementor manual content. Source-only test-frequency, temperature and SPQ examples absent from the backend are not invented as API values. Missing live values/files stay unavailable. Source demonstration preselected SKUs are cleared for equivalent unselected comparison, rather than used as product data or arbitrary initial user selections. These scope/data choices are recorded in the [component map](api-component-map.md) and [limits](blockers.md); they are not screenshot masks.

