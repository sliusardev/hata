# Admin menu: children as collapsible submenus (short design)

Status: approach chosen by the user (2026-12-01, variant B); this doc for approval.

## Intent and why

The Content group is one flat list (Pages, Posts, Categories, Tags, Media). Categories and Tags are already registered
as children of Posts (`AdminMenuItem::parent`), so they sit right under it, but the sidebar draws them without any
nesting, so nothing shows they belong to Posts. With more types and taxonomies the list "just piles up in one place"
(the user's words). The user wants a type's taxonomies shown as its submenu.

## Goals

- An item with children is drawn as a parent with a submenu: the children indented under it, folded or unfolded.
- The section you are in is always unfolded (the parent's own page or any child's page is current).
- Otherwise each parent's folded/unfolded state is kept per browser, like the collapsible groups.
- Works for any item with children, so a module's items nested with `parent` get it with no change.

## Non-goals

- No change to the registry API (`parent` already exists), to ordering, permissions or groups.
- No flyout menus, no nesting deeper than one level (the registry already allows only one level of meaning here).

## Anti-goals

- No server cost and no query; no flash of the wrong state on page load.
- Must not look different from the rest of the sidebar (Hata's own markup, as the collapsible groups were drawn —
  decision 81: Flux's expandable group looked different).

## Approaches considered

- A. Indent the children, always visible — simplest, but the list never gets shorter.
- **B. Collapsible submenu under the parent — chosen by the user.** Short list whatever the number of types.
- C. A group (heading) per content type — clear, but the sidebar grows long fast.

## Design (B)

- The parent row keeps its link (clicking the name opens the type's list) and gets a small chevron button on the right
  that folds and unfolds its children (`aria-expanded`, `aria-controls`; the button has an accessible label with the
  item's name).
- Children are drawn indented, with a thin vertical guide line, in the same item style; the current child is highlighted
  as items are today; the parent row of the current section gets a subtle "in section" state.
- State: opened parents are a list of item keys in `localStorage` under `hata.menu.open-items` (folded is the default), applied by the same
  kind of inline script the groups use, before paint. The current section is always unfolded regardless of storage.
  Default for a parent never touched: folded unless current.
- A child whose parent is hidden from the user (the existing rule: a child is shown even when its parent is hidden) is
  drawn as a plain top-level item, as today.
- Same behaviour on mobile and in the desktop sidebar. Inside a folded group the submenus are simply hidden with it.

## Left to the builder

Exact classes, icon (chevron-down rotating), animation (a short height transition or none), and test shape. The user
checks it in the browser before tests are finalised (the user's standing preference: UI first, then tests).

## Release

A patch: v0.6.2 (the default-language prefix moves to the next number). Spec `docs/specs/admin-menu.md` updated.
