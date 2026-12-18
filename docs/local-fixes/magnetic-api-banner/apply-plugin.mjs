import { readFileSync, writeFileSync, copyFileSync, mkdtempSync, existsSync, mkdirSync } from 'node:fs';
import { join, resolve, dirname } from 'node:path';
import { tmpdir } from 'node:os';

const [target, mode = '--check'] = process.argv.slice(2);
if (!target || !['--check','--apply'].includes(mode)) throw Error('Usage: node apply-plugin.mjs PLUGIN_ROOT [--check|--apply]');
const root = resolve(target);
const entry = join(root, 'superworld-core.php');
if (!existsSync(entry) || !/Version:\s*0\.4\.0\b/.test(readFileSync(entry, 'utf8'))) throw Error('Requires the local native Superworld Core 0.4.0 checkout. Nothing changed.');

const changes = [
  ['modules/elementor-presentation/src/Context.php', [
    ["            return (string) (self::category($node['path'])['content']['category_introduction'] ?? '');",
     `            $content = self::category($node['path'])['content'] ?? [];
            if ($node['path'] === 'general-products/magnetic-components') {
                return (string) (($content['category_banner_description'] ?? '') ?: ($content['category_introduction'] ?? ''));
            }
            return (string) ($content['category_introduction'] ?? '');`],
    [`            $url = AssetUrl::managed($source);
            return ['id' => AssetUrl::attachment($source), 'url' => $url ?: esc_url_raw($fallback, ['http', 'https']),`,
     `            $url = AssetUrl::managed($source);
            if ($field === 'catalog-hero-mobile' && $url === '' && ($node['path'] ?? '') === 'general-products/magnetic-components') {
                $source = $owner['media']['category_hero_image_media_id'] ?? '';
                $url = AssetUrl::managed($source);
            }
            return ['id' => AssetUrl::attachment($source), 'url' => $url ?: esc_url_raw($fallback, ['http', 'https']),`],
  ]],
  ['assets/scss/components.scss', [[
    `/* Let the sticky product-category band paint the full viewport while
   preserving its centered link track and narrower scrollable rail. */
.swn-catalog-presentation .sw-api-island > .sw-api-view:is(.product-group-page, .product-family-page) > .anchor-nav {
  box-sizing: border-box;
  width: 100%;
  max-width: none;
  margin-inline: 0;
}`,
    `/* Keep the sticky catalog navigation aligned with the hero and content. */
.swn-catalog-presentation .sw-api-island > .sw-api-view:is(.product-group-page, .product-family-page) > .anchor-nav {
  box-sizing: border-box;
  width: var(--container-width);
  margin-inline: auto;
}`]]],
  ['assets/dist/components.css', [[
    '.swn-catalog-presentation .sw-api-island>.sw-api-view:is(.product-group-page,.product-family-page)>.anchor-nav{box-sizing:border-box;width:100%;max-width:none;margin-inline:0}',
    '.swn-catalog-presentation .sw-api-island>.sw-api-view:is(.product-group-page,.product-family-page)>.anchor-nav{box-sizing:border-box;width:var(--container-width);margin-inline:auto}',
  ]]],
];
const mobile = `/* Catalog family hero mobile artwork: keep the responsive image visible in the mobile slot. */
@media (max-width: 767px) {
  #main-content.swn-catalog-presentation .swn-catalog-hero-family .swn-catalog-hero-mobile {
    display: block !important;
  }
}
`;
const count = (text, key) => text.split(key).length - 1;
const plan = changes.map(([name, blocks]) => {
  const original = readFileSync(join(root, name), 'utf8');
  let updated = original;
  const endings = original.includes('\r\n') ? '\r\n' : '\n';
  for (let [old, next] of blocks) {
    old = old.replaceAll('\n', endings); next = next.replaceAll('\n', endings);
    if (count(updated, next) === 1 && count(updated, old) === 0) continue;
    if (count(updated, old) !== 1 || count(updated, next) !== 0) throw Error('Unexpected source in ' + name + '; nothing changed.');
    updated = updated.replace(old, next);
  }
  return { name, original, updated };
});
const name = 'modules/elementor-presentation/assets/native.css';
const original = readFileSync(join(root, name), 'utf8');
const marker = 'Catalog family hero mobile artwork:';
const matches = count(original, marker);
if (matches > 1 || (matches === 1 && !original.replaceAll('\r\n','\n').includes(mobile))) throw Error('Different mobile rule already exists; nothing changed.');
plan.push({ name, original, updated: matches === 1 ? original : original + '\n' + mobile });
const pending = plan.filter(x => x.updated !== x.original);
for (const x of plan) console.log((x.updated === x.original ? 'already applied ' : 'pending ') + x.name);
if (mode === '--apply' && pending.length) {
  const backup = mkdtempSync(join(tmpdir(), 'superworld-magnetic-'));
  for (const x of pending) {
    const src = join(root, x.name), dst = join(backup, x.name);
    if (readFileSync(src, 'utf8') !== x.original) throw Error('File changed during check: ' + x.name);
    mkdirSync(dirname(dst), { recursive: true });
    copyFileSync(src, dst);
  }
  try {
    for (const x of pending) {
      const src = join(root, x.name);
      if (readFileSync(src, 'utf8') !== x.original) throw Error('File changed before write: ' + x.name);
      writeFileSync(src, x.updated);
    }
  } catch (error) {
    console.error('Backup: ' + backup);
    throw error;
  }
  console.log('Backup: ' + backup);
}
