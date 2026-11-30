# Theme settings in tabs (short design)

Status: approved by the user in conversation (2026-12-01): "налаштування теми можна було по табам рознести як в
налаштуваннях сайта"; save only the open tab.

## Intent

A theme with many settings (contacts, look, home slides, footer) shows one long form. The user wants the theme's
settings page split into tabs that look and behave like the Site settings page.

## Design

- Manifest: `settings` may be a map of tabs instead of a list of fields:
  `'settings' => ['contacts' => ['label' => 'Contacts', 'icon' => 'phone', 'fields' => [Field, …]], …]`. Tab keys
  follow the theme key rule (`^[a-z0-9]+(-[a-z0-9]+)*$`); `label` required (a literal or a `theme::` key, read as data
  like other theme labels on admin pages); `icon` optional (a Flux icon name). A plain list of fields stays valid: one
  tab, no tab bar. Field names stay unique across all tabs (they share one settings row and `theme('name')`). A wrong
  shape makes the theme broken with a one-line reason, like any manifest mistake.
- `ThemeManifest::$settings` keeps the flat list of all fields (every reader — `theme()`, ThemeSettings, media usages —
  is unchanged); a new `$settingTabs` holds `key => {label, icon, fields: list<string> (names)}` in order.
- Settings page: the Site settings layout — tabs at the side from a tablet up, a scrolling row on a phone; `?tab=<key>`
  (an unknown tab opens the first); Save validates and stores ONLY the open tab's fields, merging into the stored row
  so the other tabs' values stay; the same unsaved-changes guard as Site settings when leaving a tab or the page.
- `make:theme` writes the starter's settings as tabs (e.g. Look: scheme, accent; Footer: footer_text).
- The demo theme `waiz` moves to tabs (Contacts, Look, Home, Footer).

## Not changing

Storage (one JSON row per theme), `theme()`, the size limit, stale-shape rules, the lock, media usages.

## Release

With the submenus in v0.6.2. Specs: `docs/specs/themes.md`.
