export const BRIDGE_ID = 'workspace-theme-bridge';
export const STYLE_ID = 'workspace-theme';

// The newer dashboard shell reads --dash-* tokens. Themes and the editor's
// templates set --ds-* colours, so map them across. This lives in its own
// style element before the theme so @import rules in a theme stay first, and
// uses :root so direct --dash-* overrides at the same weight still win.
export const DASH_BRIDGE = `:root {
    --dash-fg-primary: var(--ds-text);
    --dash-fg-secondary: var(--ds-text-secondary);
    --dash-fg-tertiary: var(--ds-text-muted);
    --dash-fg-muted: var(--ds-text-muted);
    --dash-fg-faint: var(--ds-text-faint);
    --dash-bg-sidebar: var(--ds-sidebar);
    --dash-bg-ground: var(--ds-sidebar);
    --dash-bg-main: var(--ds-frame);
    --dash-bg-canvas: var(--ds-panel);
    --dash-bg-card: var(--ds-card);
    --dash-bg-card-footer: var(--ds-subtle);
    --dash-bg-raised: var(--ds-button-bg, var(--ds-hover));
    --dash-bg-hover: var(--ds-hover);
    --dash-bg-well: var(--ds-subtle);
    --dash-bg-field: var(--ds-field);
    --dash-bg-field-readonly: var(--ds-subtle);
    --dash-bg-control: var(--ds-button-bg, var(--ds-card));
    --dash-bg-tile: var(--ds-subtle);
    --dash-bg-badge: var(--ds-active);
    --dash-bg-checkbox: var(--ds-card);
    --dash-bg-avatar: var(--ds-avatar);
    --dash-bg-pill: var(--ds-card);
    --dash-bg-tray: var(--ds-subtle);
    --dash-bg-tray-panel: var(--ds-card);
    --dash-edge: var(--ds-border);
    --dash-edge-cell: var(--ds-divider);
    --dash-edge-tabs: var(--ds-divider);
    --dash-edge-card: var(--ds-border);
    --dash-edge-row: var(--ds-divider);
    --dash-edge-control: var(--ds-border-strong);
    --dash-edge-field: var(--ds-border-strong);
    --dash-edge-strong: var(--ds-border-stronger);
    --dash-edge-tray: var(--ds-border);
    --dash-edge-tray-panel: var(--ds-border);
    --dash-edge-panel: var(--ds-border);
    --dash-edge-tile: var(--ds-border-strong);
    --dash-edge-checkbox: var(--ds-border-stronger);
    --dash-edge-checkbox-hover: var(--ds-border-hover);
    --dash-tree: var(--ds-border-stronger);
    --dash-underline: var(--ds-text);
    --dash-blue: var(--ds-accent);
    --dash-blue-from: var(--ds-accent);
    --dash-blue-to: var(--ds-accent-strong);
    --dash-blue-hover-from: var(--ds-accent);
    --dash-blue-hover-to: var(--ds-accent-strong);
    --dash-button-from: var(--ds-button-bg, var(--ds-card));
    --dash-button-to: var(--ds-button-bg, var(--ds-card));
    --dash-button-hover-from: var(--ds-hover);
    --dash-button-hover-to: var(--ds-hover);
    --dash-live: var(--ds-green);
    --dash-deploying: var(--ds-blue);
    --dash-pending: var(--ds-amber);
    --dash-down: var(--ds-red);
    --dash-stopped: var(--ds-text-faint);
}`;

/** Keeps the bridge and the workspace theme styles in the right order. */
export function applyThemeStyles(document: Document, css: string | null): void {
    const style = document.getElementById(STYLE_ID);
    const bridge = document.getElementById(BRIDGE_ID);

    if (!css) {
        style?.remove();
        bridge?.remove();
        return;
    }

    const bridgeElement = bridge ?? document.createElement('style');
    if (!bridge) {
        bridgeElement.id = BRIDGE_ID;
    }
    if (bridgeElement.textContent !== DASH_BRIDGE) {
        bridgeElement.textContent = DASH_BRIDGE;
    }

    const styleElement = style ?? document.createElement('style');
    if (!style) {
        styleElement.id = STYLE_ID;
    }
    if (styleElement.textContent !== css) {
        styleElement.textContent = css;
    }

    // Last in <head>, with the bridge just before it, so the theme wins over
    // stylesheets Vite adds later and its @import rules stay first in their sheet.
    if (styleElement !== document.head.lastElementChild) {
        document.head.append(styleElement);
    }
    if (bridgeElement.nextElementSibling !== styleElement) {
        document.head.insertBefore(bridgeElement, styleElement);
    }
}
