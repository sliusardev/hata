# Admin menu submenus Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Draw an admin menu item that has children as a parent with a collapsible submenu (variant B).

**Architecture:** `AdminMenu::for()` keeps returning each group's visible items in tree order; a new
`AdminMenu::tree(list<AdminMenuItem>)` folds that list into top-level rows with their visible children. One sidebar
partial draws the rows for both group kinds (collapsible and plain); an inline script (beside the existing groups script)
applies the per-browser folded state before paint.

**Tech Stack:** PHP 8.4, Laravel 13, Blade, Flux 2.21 free (`flux:sidebar.item`), vanilla JS, Pest 5.

**Spec:** `docs/superpowers/specs/2026-12-01-admin-menu-submenus-design.md`

## Global Constraints

- No server cost: no query, no new request; state lives in `localStorage` key `hata.menu.folded-items` (a list of item keys).
- No flash: state applied by an inline script before paint, like `hata.menu.collapsed`.
- The current section (parent current, or any child current) is always unfolded; a never-touched parent is folded.
- Hata's own markup in the sidebar's look (decision 81); Flux free only; the parent keeps its link, the chevron is a separate button with `aria-expanded`, `aria-controls` and a label naming the item.
- A child whose parent is not visible to the user is drawn as a plain top-level row.
- New strings in `resources/lang/en` and `uk`; rebuild and commit `dist/` if a Tailwind class is new to the views.
- UI first: the user checks it in the browser before the tests are finalised (memory: UI first, then tests).

## Review Focus

1. A parent hidden from the user with visible children → children drawn flat, no orphan chevron (test in Task 1).
2. A child page is current while the parent was stored as folded → unfolded on load (test asserts the server marks the parent as holding the current item).
3. A group that is itself folded → its submenus stay hidden with it, and unfolding the group shows the submenus in their own state.
4. `wire:navigate` between pages keeps the state (the script re-applies on `livewire:navigated`, as the groups script does).
5. Keyboard: the chevron is reachable by Tab and toggles with Enter/Space; focus outline visible.

---

### Task 1: Submenus in the sidebar

**Files:**
- Modify: `src/Support/Admin/AdminMenu.php` (add `tree()`)
- Create: `resources/views/partials/admin/menu-items.blade.php`
- Modify: `resources/views/layouts/app/sidebar.blade.php` (both group branches include the partial; add the submenu script next to the groups script)
- Modify: `resources/lang/{en,uk}/common.php` (or the file holding the sidebar strings): `menu.toggle_submenu` = "Show or hide :label" / "Показати або сховати :label"
- Modify: `docs/specs/admin-menu.md` (a "Submenus" section)
- Test: `tests/Feature/Admin/AdminMenuSubmenuTest.php`

**Interfaces:**
- Produces: `AdminMenu::tree(array $items): array` — `@param list<AdminMenuItem> $items` (one group's visible items from `for()`), `@return list<array{item: AdminMenuItem, children: list<AdminMenuItem>}>`; a child goes under its parent only when the parent is in `$items`, else it is a row of its own.
- Markup contract (for the script and tests): parent row wrapper `data-menu-parent="{key}"`, plus `data-menu-current` when the parent or a child is current; chevron `button[data-menu-submenu-toggle]` with `aria-controls="menu-sub-{key}"`; children container `id="menu-sub-{key}" data-menu-submenu`.

- [ ] **Step 1 (UI first):** implement `tree()`, the partial and the script; rebuild `dist/` if needed; show it to the user in the demo (desktop + phone width, folded/unfolded, navigate between Posts / Categories / Tags / Pages). Adjust until they say yes.
- [ ] **Step 2: Tests** in `AdminMenuSubmenuTest.php`:
  - `tree()` nests Categories and Tags under Posts and leaves Pages and Media as rows without children.
  - a child whose parent is not in the list becomes its own row.
  - the sidebar HTML for an admin on the Posts list has `data-menu-parent="posts"` with `data-menu-current`, a `data-menu-submenu-toggle` with `aria-controls="menu-sub-posts"`, and the Categories link inside `#menu-sub-posts`; on the Tags page the posts parent still carries `data-menu-current`; on the Pages list it does not.
  - a user who may see Categories but not Posts gets Categories as a top-level row with no toggle.
  - the toggle label exists in both languages.
- [ ] **Step 3: Run** `vendor/bin/pest tests/Feature/Admin` and `composer types:check` — PASS; Pint.
- [ ] **Step 4: Commit** `git commit -m "Draw a menu item's children as a collapsible submenu"`; then the patch release v0.6.2 (merge, push, tag, CI green).
