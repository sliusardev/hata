<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        @include('hata::partials.head')
    </head>
    <body class="min-h-screen bg-white dark:bg-zinc-800">
        <flux:sidebar sticky collapsible="mobile" class="gap-0! border-e border-sidebar-border bg-sidebar p-0!">
            <flux:sidebar.header class="h-16 shrink-0 border-b border-sidebar-border px-4">
                <x-hata::app-logo :sidebar="true" href="{{ route('dashboard') }}" wire:navigate />
                <flux:sidebar.collapse class="lg:hidden" />
            </flux:sidebar.header>

            @php
                $groupClasses = 'grid [&>div:first-child]:px-3 [&>div:first-child]:pt-1 [&>div:first-child]:pb-2 [&>div:first-child]:text-[11px] [&>div:first-child]:font-semibold [&>div:first-child]:uppercase [&>div:first-child]:tracking-wider [&>div:first-child]:text-zinc-400 dark:[&>div:first-child]:text-zinc-500';
            @endphp

            <flux:sidebar.nav class="gap-6 px-3 py-5">
                @php $menu = \Hata\Hata::currentPanel()?->menu() ?? app(Hata\Support\Admin\AdminMenu::class); @endphp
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

            <flux:spacer />

            <flux:sidebar.nav class="px-3 pb-2 lg:hidden">
                <flux:sidebar.item icon="arrow-top-right-on-square" :href="home_url()" target="_blank">
                    {{ __('hata::navigation.view_site') }}
                </flux:sidebar.item>
            </flux:sidebar.nav>

            <div class="hidden border-t border-sidebar-border p-3 lg:block">
                <x-hata::desktop-user-menu :name="auth()->user()->name" />
            </div>
        </flux:sidebar>

        <!-- Mobile User Menu -->
        <flux:header class="lg:hidden">
            <flux:sidebar.toggle class="lg:hidden" icon="bars-2" inset="left" />

            <flux:spacer />

            <flux:dropdown position="top" align="end">
                <flux:profile
                    :initials="auth()->user()->initials()"
                    icon-trailing="chevron-down"
                />

                <flux:menu>
                    <flux:menu.radio.group>
                        <div class="p-0 text-sm font-normal">
                            <div class="flex items-center gap-2 px-1 py-1.5 text-start text-sm">
                                <flux:avatar
                                    :name="auth()->user()->name"
                                    :initials="auth()->user()->initials()"
                                />

                                <div class="grid flex-1 text-start text-sm leading-tight">
                                    <flux:heading class="truncate">{{ auth()->user()->name }}</flux:heading>
                                    <flux:text class="truncate">{{ auth()->user()->email }}</flux:text>
                                </div>
                            </div>
                        </div>
                    </flux:menu.radio.group>

                    <flux:menu.separator />

                    <flux:menu.radio.group>
                        <flux:menu.item :href="route('account.profile')" icon="cog" wire:navigate>
                            {{ __('hata::navigation.settings') }}
                        </flux:menu.item>
                    </flux:menu.radio.group>

                    <flux:menu.separator />

                    <form method="POST" action="{{ route('logout') }}" class="w-full">
                        @csrf
                        <flux:menu.item
                            as="button"
                            type="submit"
                            icon="arrow-right-start-on-rectangle"
                            class="w-full cursor-pointer"
                            data-test="logout-button"
                        >
                            {{ __('hata::navigation.log_out') }}
                        </flux:menu.item>
                    </form>
                </flux:menu>
            </flux:dropdown>
        </flux:header>

        <!-- Desktop top bar -->
        @php($topbarItems = app(\Hata\Support\Admin\AdminTopbar::class)->for(auth()->user()))
        @if ($topbarItems['start'] !== [] || $topbarItems['end'] !== [])
            <flux:header class="h-16 border-b border-sidebar-border max-lg:hidden" data-test="admin-topbar">
                @include('hata::partials.admin.topbar')
            </flux:header>
        @endif

        {{ $slot }}

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        <x-hata::flash-toast />
        @include('hata::partials.media-direct-probe')

        @fluxScripts
    </body>
</html>
