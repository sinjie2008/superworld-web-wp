# One searchable product table for multiple News series

This is an integration patch for the local native **Superworld Core 0.4.0** build. GitHub main is still 0.3.0 and does not contain the native News widget. Do not deploy this branch as a replacement plugin.

**Superworld Related Product Data → Additional series → Add Series** adds rows to the same FECS-backed table. It shares search, pagination and inquiry selection. Single-series widgets keep their existing layout. No database tables, copied catalog records, or Elementor template exports are required.

### Apply to the 0.4.0 plugin checkout

1. From the plugin root, run `git apply --check /path/to/source.patch`, then `git apply /path/to/source.patch`. If the fix is already present, verify it with `git apply --reverse --check /path/to/source.patch`.
2. Run `node /path/to/verify-pagination.mjs .`.
3. With the existing npm dependencies installed, rebuild only the component bundle from the plugin root:

   ```sh
   node -e "require('esbuild').buildSync({entryPoints:['assets/js/components.js'],outfile:'assets/dist/components.js',bundle:true,minify:true,target:['es2020'],legalComments:'none'})"
   ```

4. Refresh Elementor and choose the additional series in the article's product widget.

Verified locally with 28 live A4K and RCB0610 parts on desktop and mobile, including cross-series search, pagination and inquiry routing without submitting an inquiry.
