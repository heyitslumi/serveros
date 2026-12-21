import { router } from '@inertiajs/vue3';
import { ref } from 'vue';
import { getStoredAppearance, updateTheme } from '@/composables/useAppearance';

export type WorkspaceTheme = {
    css: string | null;
    draft: boolean;
    published: boolean;
    off: boolean;
    settingsUrl: string;
};

const STYLE_ID = 'workspace-theme';

// The newer dashboard shell reads --dash-* tokens. Themes and the editor's
// templates set --ds-* colours, so map them across before the theme CSS.
const DASH_BRIDGE = `html:root {
    --dash-fg-primary: var(--ds-text);
    --dash-fg-secondary: var(--ds-text-secondary);
    --dash-fg-tertiary: var(--ds-text-muted);
    --dash-fg-muted: var(--ds-text-muted);
    --dash-fg-faint: var(--ds-text-faint);
    --dash-bg-sidebar: var(--ds-sidebar);
    --dash-bg-main: var(--ds-frame);
    --dash-bg-canvas: var(--ds-panel);
    --dash-bg-card: var(--ds-card);
    --dash-bg-card-footer: var(--ds-subtle);
    --dash-bg-raised: var(--ds-button-bg);
    --dash-bg-hover: var(--ds-hover);
    --dash-bg-well: var(--ds-subtle);
    --dash-bg-field: var(--ds-field);
    --dash-bg-field-readonly: var(--ds-subtle);
    --dash-bg-control: var(--ds-button-bg);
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
    --dash-button-from: var(--ds-button-bg);
    --dash-button-to: var(--ds-button-bg);
    --dash-button-hover-from: var(--ds-hover);
    --dash-button-hover-to: var(--ds-hover);
    --dash-live: var(--ds-green);
    --dash-deploying: var(--ds-blue);
    --dash-pending: var(--ds-amber);
    --dash-down: var(--ds-red);
    --dash-stopped: var(--ds-text-faint);
}`;

let pageCss: string | null = null;

/** CSS being typed in Settings › Theme, shown before it's saved. */
export const themePreview = ref<string | null>(null);

/** The mode a theme is made for, when it sets --theme-appearance. */
export function forcedAppearance(css: string | null): 'dark' | 'light' | null {
    const match = css?.match(/--theme-appearance\s*:\s*(dark|light)\b/i);
    return match ? (match[1].toLowerCase() as 'dark' | 'light') : null;
}

function applyAppearance(css: string | null): void {
    const forced = forcedAppearance(css);
    const root = document.documentElement;
    if ((root.dataset.themeAppearance ?? null) === forced) return;
    if (forced) root.dataset.themeAppearance = forced;
    else delete root.dataset.themeAppearance;
    updateTheme(getStoredAppearance() || 'system');
}

function apply(): void {
    if (typeof document === 'undefined') return;
    const css = themePreview.value ?? pageCss;
    applyAppearance(css);
    let style = document.getElementById(STYLE_ID);
    if (!css) {
        style?.remove();
        return;
    }
    if (!style) {
        style = document.createElement('style');
        style.id = STYLE_ID;
    }
    const text = `${DASH_BRIDGE}\n${css}`;
    if (style.textContent !== text) style.textContent = text;
    // Last in <head>, so it wins over stylesheets Vite adds later.
    if (style !== document.head.lastElementChild) document.head.append(style);
}

function fromPage(props: Record<string, unknown>): void {
    const theme = props.workspaceTheme as WorkspaceTheme | null | undefined;
    pageCss = theme && !theme.off ? theme.css : null;
    apply();
}

export function setThemePreview(css: string | null): void {
    themePreview.value = css;
    apply();
}

/** Keeps the workspace's custom CSS in step with the page, so it applies on dashboard pages and nowhere else. */
export function initializeWorkspaceTheme(
    initial: Record<string, unknown>,
): void {
    fromPage(initial);
    router.on('navigate', (event) => fromPage(event.detail.page.props));
    router.on('success', (event) => fromPage(event.detail.page.props));
}
