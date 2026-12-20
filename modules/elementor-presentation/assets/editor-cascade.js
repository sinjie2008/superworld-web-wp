(() => {
    'use strict';

    // Elementor's React style renderer repeats base-desktop.css as anonymous
    // inline styles. Put only those defaults in the same layer as the frontend
    // defaults. Saved local styles and editor UI styles remain untouched.
    const baseSelector = /^\.elementor \.e-[a-z0-9_-]+-base(?:[\s.:#>\[(]|$)/i;
    const onlyBaseRules = (rules) => rules.length > 0 && [...rules].every((rule) => {
        if (rule.selectorText) return rule.selectorText.split(',').every((selector) => baseSelector.test(selector.trim()));
        return rule.cssRules ? onlyBaseRules(rule.cssRules) : false;
    });
    const layerDefaults = () => {
        if (!document.body?.classList.contains('swn-native-editor-context') && !document.querySelector('.swn-document[data-sw-native="1"]')) return;
        document.head.querySelectorAll('style:not([id])').forEach((style) => {
            if (!style.sheet || style.textContent.includes('@layer')) return;
            if (onlyBaseRules(style.sheet.cssRules)) {
                style.textContent = `@layer swn-elementor-base {${style.textContent}}`;
            }
        });
    };

    // Elementor's Atomic editor adds a display:contents wrapper around a
    // native leaf. Keep the original saved custom CSS; expand selectors only
    // in the canvas so that the same rules match the rendered leaf. Do not
    // re-enable generated post styles (which would override unsaved edits).
    const leafWrapper = ':where(.elementor-element-edit-mode.elementor-widget[class*="elementor-widget-e-"])';
    const updatedStyles = new WeakMap();

    // Split only at top-level separators: attribute values, functions and
    // quoted/escaped text may themselves contain commas or combinators.
    const topLevel = (value, split) => {
        let start = 0, parens = 0, brackets = 0, quote = '';
        const parts = [];
        for (let i = 0; i < value.length; ++i) {
            const c = value[i];
            if (c === '\\') { ++i; continue; }
            if (quote) { if (c === quote) quote = ''; continue; }
            if (c === '"' || c === "'") { quote = c; continue; }
            if (c === '[') { ++brackets; continue; }
            if (c === ']') { --brackets; continue; }
            if (brackets) continue;
            if (c === '(') { ++parens; continue; }
            if (c === ')') { --parens; continue; }
            if (!parens && split(c)) {
                parts.push(value.slice(start, i), c);
                start = i + 1;
            }
        }
        parts.push(value.slice(start));
        return parts;
    };

    const unique = (items) => [...new Set(items)];
    const childPosition = /:(?:first-child|last-child|only-child|nth-child\([^()]*\)|nth-last-child\([^()]*\))/g;
    // Match the logical sibling position on the wrapper when the subject is
    // an inner Atomic leaf. :where keeps wrapper specificity at zero.
    const adaptPosition = (selector) => selector.replace(childPosition, (pseudo) => {
        // Elementor inserts an edit overlay before the saved siblings. Count
        // the actual saved elements rather than that overlay.
        let position = pseudo;
        const saved = ' of :where([data-id])';
        if (pseudo === ':first-child') position = ':nth-child(1' + saved + ')';
        else if (pseudo === ':last-child') position = ':nth-last-child(1' + saved + ')';
        else if (pseudo === ':only-child') position = ':nth-child(1' + saved + '):nth-last-child(1' + saved + ')';
        else if (!/\bof\b/.test(pseudo)) position = pseudo.replace(/\)$/, saved + ')');
        // Atomic containers also have an editor-only overlay as their first
        // DOM child. Count saved direct children and wrapped leaves alike.
        return ':is(' + pseudo + ':not(' + leafWrapper + ' > *), ' +
            position + ':where([data-id]), ' +
            ':where(' + leafWrapper + position + ') > *)';
    });

    const adaptCompound = (compound) => {
        // Recurse inside functional selector lists. CSSOM has already parsed
        // the input, so the simple scanner can preserve escaped values.
        let result = '';
        for (let i = 0; i < compound.length;) {
            const match = compound.slice(i).match(/^:(is|where|not|has)\(/);
            if (!match) {
                // Copy a whole attribute selector or quoted value intact.
                if (compound[i] === '[') {
                    let j = i + 1, quote = '';
                    for (; j < compound.length; ++j) {
                        const c = compound[j];
                        if (c === '\\') { ++j; continue; }
                        if (quote) { if (c === quote) quote = ''; continue; }
                        if (c === '"' || c === "'") { quote = c; continue; }
                        if (c === ']') break;
                    }
                    const attr = compound.slice(i, j + 1);
                    result += /^\[data-id(?:\s*[~|^$*]?=|\s*\])/i.test(attr)
                        ? ':is(' + attr + ',' + attr.replace(/^\[data-id/i, '[data-interaction-id') + ')' : attr;
                    i = j + 1; continue;
                }
                if (compound[i] === '\\') { result += compound.slice(i, i + 2); i += 2; continue; }
                // Frontend section IDs are generated from the route/heading after load.
                // The React canvas keeps Elementor's saved short section ID.
                const generatedId = compound.slice(i).match(/^#superworld_electronics_[a-z0-9_]+/i);
                if (generatedId && window.SuperworldWebsite?.path) {
                    const route = window.SuperworldWebsite.path.split('/').filter(Boolean).join('_') || 'home';
                    const prefix = '#superworld_electronics_' + route.toLowerCase().replace(/&/g, ' and ').replace(/[^a-z0-9]+/g, '_').replace(/^_+|_+$/g, '') + '_';
                    const id = generatedId[0];
                    const suffix = id.startsWith(prefix) ? id.slice(prefix.length) : '';
                    if (suffix) {
                        result += ':is(' + id + ',:where(section)[data-swn-section-alias="' + CSS.escape(id.slice(1)) + '"],:where(section)#' + CSS.escape(suffix) + ')';
                        i += id.length; continue;
                    }
                }

                const disabled = compound.slice(i).match(/^:disabled\b/);
                if (disabled) {
                    result += ':is(:disabled,[data-swn-editor-disabled])';
                    i += disabled[0].length; continue;
                }
                // A structural pseudo is evaluated against the saved sibling,
                // not the React wrapper's sole child.
                const position = compound.slice(i).match(/^:(?:first-child|last-child|only-child|nth-child\([^()]*\)|nth-last-child\([^()]*\))/);
                if (position) { result += adaptPosition(position[0]); i += position[0].length; continue; }
                result += compound[i++]; continue;
            }
            const start = i + match[0].length;
            let j = start, depth = 1, quote = '', brackets = 0;
            for (; j < compound.length; ++j) {
                const c = compound[j];
                if (c === '\\') { ++j; continue; }
                if (quote) { if (c === quote) quote = ''; continue; }
                if (c === '"' || c === "'") { quote = c; continue; }
                if (c === '[') { ++brackets; continue; }
                if (c === ']') { --brackets; continue; }
                if (brackets) continue;
                if (c === '(') ++depth;
                if (c === ')' && --depth === 0) break;
                // Only ')' reduces the depth.
            }
            if (j >= compound.length) { result += compound.slice(i); break; }
            // :has() accepts relative selectors; keep its original semantics
            // rather than introducing nested :has() (invalid in CSS).
            const inside = compound.slice(start, j);
            result += match[0] + (match[1] === 'has' ? inside : adaptList(inside)) + ')';
            i = j + 1;
        }
        return result;
    };

    function adaptSelector(selector) {
        const parts = topLevel(selector.trim(), c => /\s|[>+~]/.test(c));
        const compounds = [], combinators = [];
        let current = '', pending = '';
        const flush = () => {
            if (!current) return;
            if (compounds.length) combinators.push(pending || ' ');
            compounds.push(current);
            current = ''; pending = '';
        };
        for (let i = 0; i < parts.length; ++i) {
            if (i % 2 === 0) { if (parts[i]) current += parts[i]; continue; }
            flush();
            if (/[>+~]/.test(parts[i])) pending = parts[i];
            else if (!pending) pending = ' ';
        }
        flush();
        // Relative selector or uncommon syntax: leave it alone.
        if (!compounds.length || /^[>+~]/.test(selector.trim())) return [selector];
        let variants = [''];
        for (let i = 0; i < compounds.length; ++i) {
            const source = compounds[i], value = adaptCompound(source);
            const before = combinators[i - 1], after = combinators[i];
            const options = [value];
            const siblingAfter = after === '+' || after === '~';
            const structuralBefore = before === '>' || before === '+' || before === '~';
            // A leaf acting as an earlier sibling is represented by its
            // editor wrapper; a final leaf remains the actual CSS subject.
            if (!source.includes('::') && !source.startsWith('*') && !source.includes(':has(')) {
                if (siblingAfter) options.push(leafWrapper + ':has(> ' + value + ')');
                else if (structuralBefore) options.push(leafWrapper + ' > ' + value);
            }
            const join = i ? (before === ' ' ? ' ' : ' ' + before + ' ') : '';
            variants = variants.flatMap(prefix => options.map(option => prefix + join + option));
            // Bound the work for unusual, deeply compound user selectors.
            if (variants.length > 96) return [selector];
        }
        return unique(variants);
    }

    function adaptList(list) {
        return unique(topLevel(list, c => c === ',').filter((_, i) => i % 2 === 0)
            .flatMap(adaptSelector)).join(', ');
    }

    const adaptSavedStyles = () => {
        // Live custom CSS and the existing shared presentation assets. Generated Atomic
        // local styles, global styles, public CSS and the editor UI stay alone.
        if (!document.body?.classList.contains('swn-native-editor-context')) return;
        document.head.querySelectorAll('style[id^="elementor-style-"],style#superworld-elementor-native-css,link#superworld-elementor-native-css,style#superworld-website-css,style#superworld-website-integration-css,style#superworld-native-collections-css,link#superworld-native-collections-css,style#swn-editorial-restructure-css,link#swn-editorial-restructure-css,style#superworld-editorial-css,link#superworld-editorial-css,style#superworld-series-layout-css,link#superworld-series-layout-css').forEach((style) => {
            const content = style.tagName === "LINK" ? style.href : style.textContent;
            if (!style.sheet || updatedStyles.get(style) === content) return;
            const rewrite = (rules) => {
                for (const rule of rules) {
                    if (rule.selectorText && rule.style) {
                        const original = rule.selectorText;
                        if (!/[>+~]|data-id|:disabled|superworld_electronics_|:(?:first|last|only|nth)-child/.test(original)) continue;
                        try {
                            const adapted = adaptList(original);
                            if (adapted !== original) rule.selectorText = adapted;
                        } catch (_) { /* Invalid or unsupported selectors retain Elementor's original rule. */ }
                    } else if (rule.styleSheet) { try { rewrite(rule.styleSheet.cssRules); } catch (_) {} } else if (rule.cssRules) rewrite(rule.cssRules);
                }
            };
            try { rewrite(style.sheet.cssRules); updatedStyles.set(style, content); } catch (_) {}
        });
    };

    // The public post stylesheet emits element/control CSS first and document
    // custom CSS last. The React editor injects those in the reverse order.
    // Restore the same tie-break order for the current document only, while
    // keeping its live custom CSS and all unsaved element changes editable.
    const alignDocumentCustomCss = () => {
        if (!document.body?.classList.contains('swn-native-editor-context')) return;
        const id = new URLSearchParams(window.location.search).get('elementor-preview');
        if (!id || !/^\d+$/.test(id)) return;
        const pageStyle = document.getElementById('elementor-style-page-' + id);
        if (!pageStyle || pageStyle.parentNode !== document.head) return;
        const styles = [...document.head.querySelectorAll('style[id^="elementor-style-"]')];
        const last = styles.filter(style => /^elementor-style-[a-f0-9]+$/i.test(style.id)).pop();
        if (last && (pageStyle.compareDocumentPosition(last) & Node.DOCUMENT_POSITION_FOLLOWING)) {
            updatedStyles.delete(pageStyle);
            last.after(pageStyle);
        }
    };

    const update = () => { layerDefaults(); alignDocumentCustomCss(); adaptSavedStyles(); };
    const observer = new MutationObserver(update);
    observer.observe(document.head, { childList: true, subtree: true, characterData: true });
    document.head.addEventListener('load', update, true);
    document.addEventListener('DOMContentLoaded', update, { once: true });
    update();
    window.addEventListener('pagehide', () => observer.disconnect(), { once: true });
})();
