# Magnetic Components: API banner and contained navigation

This is a narrowly scoped deployment bundle for the native **Superworld Core 0.4.0** checkout. GitHub main is still 0.3.0 and does not contain the native Elementor module or the existing template. Do not deploy this branch as a replacement plugin. It does not export the WordPress database or include unrelated in-progress 0.4.0 changes.

## What it changes

- Uses the FECS category banner description for General Products → Magnetic Components.
- Keeps the API's mobile hero when present; otherwise uses the API desktop hero. WordPress may serve a managed local copy of the API-selected file.
- Clears only the local Elementor desktop artwork override for that category.
- Aligns sticky product navigation with the content container and makes the intended mobile image slot visible.

## Install on the existing local 0.4.0 build

1. From this directory, run `node apply-plugin.mjs "<active superworld-core directory>" --check`. If it reports that source has diverged, review it before applying. Use `--apply` to write the scoped changes and save a backup.
2. From the target WordPress install, run `wp eval-file "<path to apply-elementor.php>" <catalog-family-template-id> check`. On SINJIE this template ID is 2435; confirm the ID on any other installation. Run again with `apply` to clear the override and save a backup. You can also clear “Use fallback artwork for category path” in the template's desktop Catalog Hero image in Elementor.
3. Open `/products/general/magnetic/` and compare the description and selected artwork with `/api/categories/general-products/magnetic-components` on FECS. Check desktop, tablet, mobile and the section navigation. The WordPress-managed copy can have a different URL from the API file. This does not change the FECS backend or prototype.

Originally verified locally at widths 1440, 768 and 390 px. The navigation was also compared with the demo at 1896 px.
