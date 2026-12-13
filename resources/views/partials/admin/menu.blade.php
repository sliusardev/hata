{{--
    A panel's menu in the sidebar (and in the mobile sidebar of the top navigation): its groups, a collapsible group
    with a toggle the browser remembers (`hata.menu.collapsed`), each group's rows (`menu-items`).

    @var \Hata\Support\Admin\AdminMenu $menu
--}}
@php
    $groupClasses = 'grid [&>div:first-child]:px-3 [&>div:first-child]:pt-1 [&>div:first-child]:pb-2 [&>div:first-child]:text-[11px] [&>div:first-child]:font-semibold [&>div:first-child]:uppercase [&>div:first-child]:tracking-wider [&>div:first-child]:text-zinc-400 dark:[&>div:first-child]:text-zinc-500';
@endphp

<flux:sidebar.nav class="gap-6 px-3 py-5">
    @foreach ($menu->for(auth()->user()) as $groupKey => $group)
        @php $holdsCurrent = collect($group['items'])->contains(fn ($item) => $item->isCurrent()); @endphp
        @if ($group['collapsible'])
            <div class="grid" data-flux-sidebar-group data-menu-group="{{ $groupKey }}" @if ($holdsCurrent) data-menu-current @endif>
                <button
                    type="button"
                    data-menu-toggle
                    aria-expanded="true"
                    aria-controls="menu-group-{{ $groupKey }}"
                    class="group/toggle flex w-full cursor-pointer items-center justify-between px-3 pt-1 pb-2 text-[11px] leading-none font-semibold tracking-wider text-zinc-400 uppercase hover:text-zinc-600 dark:text-zinc-500 dark:hover:text-zinc-300"
                >
                    <span>{{ \Hata\Support\Translation\VendorTranslations::label($group['label']) }}</span>
                    <flux:icon.chevron-down class="size-3.5 transition-transform group-aria-[expanded=false]/toggle:-rotate-90" />
                </button>

                <div id="menu-group-{{ $groupKey }}" data-menu-items class="flex min-w-0 flex-col">
                    @include('hata::partials.admin.menu-items', ['rows' => $menu->tree($group['items'])])
                </div>
            </div>
        @else
            <flux:sidebar.group :heading="\Hata\Support\Translation\VendorTranslations::label($group['label'])" :class="$groupClasses" data-menu-group="{{ $groupKey }}">
                @include('hata::partials.admin.menu-items', ['rows' => $menu->tree($group['items'])])
            </flux:sidebar.group>
        @endif
    @endforeach
</flux:sidebar.nav>

<script>
    (() => {
        const key = 'hata.menu.collapsed';
        const read = () => {
            try {
                const list = JSON.parse(localStorage.getItem(key));

                return Array.isArray(list) ? list : [];
            } catch (e) {
                return [];
            }
        };
        const write = (list) => {
            try {
                localStorage.setItem(key, JSON.stringify(list));
            } catch (e) {}
        };
        const collapsed = read();

        document.querySelectorAll('[data-menu-group] > [data-menu-toggle]').forEach((button) => {
            const group = button.parentElement;
            const name = group.dataset.menuGroup;
            const items = group.querySelector('[data-menu-items]');
            const show = (open) => {
                items.hidden = ! open;
                button.setAttribute('aria-expanded', open ? 'true' : 'false');
            };

            if (collapsed.includes(name) && ! group.hasAttribute('data-menu-current')) {
                show(false);
            }

            button.addEventListener('click', () => {
                const open = items.hidden;
                const list = read().filter((item) => item !== name);

                show(open);

                if (! open) {
                    list.push(name);
                }

                write(list);
            });
        });

        const openKey = 'hata.menu.open-items';
        const readOpen = () => {
            try {
                const list = JSON.parse(localStorage.getItem(openKey));

                return Array.isArray(list) ? list : [];
            } catch (e) {
                return [];
            }
        };
        const opened = readOpen();

        document.querySelectorAll('[data-menu-parent]').forEach((parent) => {
            const name = parent.dataset.menuParent;
            const button = parent.querySelector('[data-menu-submenu-toggle]');
            const submenu = parent.querySelector('[data-menu-submenu]');
            const show = (open) => {
                submenu.hidden = ! open;
                button.setAttribute('aria-expanded', open ? 'true' : 'false');
            };

            if (opened.includes(name)) {
                show(true);
            }

            button.addEventListener('click', () => {
                const open = submenu.hidden;
                const list = readOpen().filter((item) => item !== name);

                show(open);

                if (open) {
                    list.push(name);
                }

                try {
                    localStorage.setItem(openKey, JSON.stringify(list));
                } catch (e) {}
            });
        });
    })();
</script>
