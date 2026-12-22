<?php

namespace App\Support\Theme;

/** Maps the --ds-* theme variables used by themes and templates onto the new dashboard's --dash-* tokens. */
final class ThemeBridge
{
    public const CSS = <<<'CSS'
:root {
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
}
CSS;
}
