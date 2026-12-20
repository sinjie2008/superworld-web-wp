import { SiteInteractions } from 'reference-interactions';
import { SiteEnhancements } from 'reference-enhancements';
const config = window.SuperworldWebsite || {};
const base = (config.baseUrl || '/superworld-wp-pro').replace(/\/$/, '');
const asset = (config.assetUrl || '').replace(/\/$/, '');
const context = { routes: {}, state: {}, navigate: (url) => { window.location.href = base + url; } };
function rewrite(root) {
  const nodes = root.nodeType === 1 ? [root, ...root.querySelectorAll('[href],[src],[srcset]')] : [...root.querySelectorAll('[href],[src],[srcset]')];
  for (const node of nodes) for (const attribute of ['href', 'src', 'srcset']) {
    const value = node.getAttribute?.(attribute);
    if (!value) continue;
    const next = value.replaceAll('__SW_ASSET_URL__', asset)
      .replace(/https:\/\/placehold\.co\/(\d+x\d+)/g, (_match, size) => `${asset}/media/placeholder-${size}.${__SW_PLACEHOLDER_EXTENSIONS__[size] || 'svg'}`)
      .replace(/(^|\s)\/assets\/([\w.-]+)/g, `$1${asset}/media/$2`);
    const linked = attribute === 'href' && next.startsWith('/') && !next.startsWith('//') && !next.startsWith(base + '/') && !next.startsWith(asset + '/') ? base + next : next;
    if (linked !== value) node.setAttribute(attribute, linked);
  }
}
function start() {
  if (window.__superworldReferenceStarted) return;
  window.__superworldReferenceStarted = true;
  const enhancements = new SiteEnhancements();
  const interactions = new SiteInteractions(context);
  enhancements.initialize(); interactions.initialize();
  rewrite(document);
  new MutationObserver((records) => { for (const record of records) for (const node of record.addedNodes) if (node.nodeType === 1) rewrite(node); }).observe(document.body, { childList: true, subtree: true });
  window.__superworldReference = { enhancements, interactions };
}
if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start, { once: true }); else start();
