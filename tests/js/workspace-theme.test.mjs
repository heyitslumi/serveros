import assert from 'node:assert/strict';
import test from 'node:test';

import {
    BRIDGE_ID,
    DASH_BRIDGE,
    STYLE_ID,
    applyThemeStyles,
} from '../../resources/js/lib/themeBridge.ts';

class StyleElement {
    constructor(id = '') {
        this.id = id;
        this.textContent = '';
        this.parent = null;
    }

    get nextElementSibling() {
        if (!this.parent) return null;
        const siblings = this.parent.children;
        return siblings[siblings.indexOf(this) + 1] ?? null;
    }

    remove() {
        if (!this.parent) return;
        this.parent.children.splice(this.parent.children.indexOf(this), 1);
        this.parent = null;
    }
}

function makeDocument() {
    const head = {
        children: [],
        get lastElementChild() {
            return this.children.at(-1) ?? null;
        },
        append(element) {
            element.remove();
            this.children.push(element);
            element.parent = this;
        },
        insertBefore(element, reference) {
            element.remove();
            const at = this.children.indexOf(reference);
            this.children.splice(at === -1 ? this.children.length : at, 0, element);
            element.parent = this;
        },
    };

    return {
        head,
        createElement: () => new StyleElement(),
        getElementById: (id) => head.children.find((el) => el.id === id) ?? null,
    };
}

await test('the bridge is a separate style before the theme, so theme @import fonts still load', () => {
    const document = makeDocument();
    const css = "@import url('https://fonts.googleapis.com/css2?family=Space+Grotesk&display=swap');\nhtml:root { --ds-frame: #2e3440; }";

    applyThemeStyles(document, css);

    const [bridge, theme] = document.head.children;
    assert.equal(bridge.id, BRIDGE_ID);
    assert.equal(theme.id, STYLE_ID);
    assert.equal(bridge.nextElementSibling, theme);
    assert.equal(theme.textContent, css);
    assert.ok(theme.textContent.startsWith('@import'));
    assert.doesNotMatch(bridge.textContent, /@import/);
});

await test('the bridge maps the light and dark --ds-* colours and the outer frame', () => {
    assert.match(DASH_BRIDGE, /^:root \{/);
    assert.doesNotMatch(DASH_BRIDGE, /html:root/);
    for (const line of [
        '--dash-fg-primary: var(--ds-text);',
        '--dash-bg-sidebar: var(--ds-sidebar);',
        '--dash-bg-main: var(--ds-frame);',
        '--dash-bg-ground: var(--ds-sidebar);',
        '--dash-edge-panel: var(--ds-border);',
    ]) {
        assert.ok(DASH_BRIDGE.includes(line), `missing ${line}`);
    }
});

await test('partial themes keep the default button and control colours', () => {
    for (const line of [
        '--dash-bg-raised: var(--ds-button-bg, var(--ds-hover));',
        '--dash-bg-control: var(--ds-button-bg, var(--ds-card));',
        '--dash-button-from: var(--ds-button-bg, var(--ds-card));',
        '--dash-button-to: var(--ds-button-bg, var(--ds-card));',
    ]) {
        assert.ok(DASH_BRIDGE.includes(line), `missing fallback ${line}`);
    }
});

await test('a direct --dash-* override in the theme stylesheet comes after the bridge at the same weight', () => {
    const document = makeDocument();
    applyThemeStyles(document, ':root { --dash-bg-main: #222; }');

    const [bridge, theme] = document.head.children;
    assert.equal(bridge.nextElementSibling, theme);
    assert.match(bridge.textContent, /^:root \{/);
    assert.match(theme.textContent, /^:root \{ --dash-bg-main: #222; \}/);
});

await test('turning the theme off removes both styles', () => {
    const document = makeDocument();
    applyThemeStyles(document, 'html:root { --ds-accent: #ff0066; }');
    assert.equal(document.head.children.length, 2);

    applyThemeStyles(document, null);
    assert.equal(document.head.children.length, 0);
});
