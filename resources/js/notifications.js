/**
 * Hata's toasts (Hata\Notifications\Notification, spec notifications). The stack (`hataToasts`, the persisted
 * <x-hata::notifications.toasts>) listens for `hata-notify` on window, whose `detail` is
 * `{notifications: [...], tokens?: [...], icons?: {'variant:name': '<svg…>'}}`. The server sends it at the end of a Livewire request
 * and from the flash element of a full page; `window.Hata.notify()` sends it from JS.
 *
 * A notification is drawn by the shared item partial (<x-hata::notifications.item>) through `notificationView`: in the
 * toast stack and in the bell's list (`hataBellItem`, one per stored row). Every value is checked again here (icon names, the colour palette, action addresses), and text is set
 * with `x-text` only: an icon's SVG is the one thing set as markup, and it comes from the server, which drew it from a
 * checked Flux icon name.
 */

export const EVENT = 'hata-notify';

const MAX_VISIBLE = 5;
const DEFAULT_DURATION = 6000;
const LEAVE_MS = 150;
const SHOWN_KEY = 'hata.notifications.shown-tokens';
const SHOWN_LIMIT = 50;

const STATUS_ICONS = {
    success: 'check-circle',
    warning: 'exclamation-triangle',
    danger: 'x-circle',
    info: 'information-circle',
};

const COLORS = ['success', 'warning', 'danger', 'info', 'gray', 'primary'];
const ICON_NAME = /^[a-z0-9-]+$/;
const EVENT_NAME = /^[A-Za-z0-9_.:-]+$/;

const ICON_CLASSES = {
    success: 'text-green-600 dark:text-green-400',
    warning: 'text-amber-500 dark:text-amber-400',
    danger: 'text-red-600 dark:text-red-400',
    info: 'text-blue-600 dark:text-blue-400',
    gray: 'text-zinc-400 dark:text-zinc-400',
    primary: 'text-[var(--color-accent-content)]',
};

const CARD_CLASSES = {
    none: 'bg-white border-zinc-200 border-b-zinc-300/80 dark:bg-zinc-700 dark:border-zinc-600',
    success: 'bg-green-50 border-green-200 dark:bg-[color-mix(in_oklab,var(--color-green-950)_55%,var(--color-zinc-800))] dark:border-green-900',
    warning: 'bg-amber-50 border-amber-200 dark:bg-[color-mix(in_oklab,var(--color-amber-950)_55%,var(--color-zinc-800))] dark:border-amber-900',
    danger: 'bg-red-50 border-red-200 dark:bg-[color-mix(in_oklab,var(--color-red-950)_55%,var(--color-zinc-800))] dark:border-red-900',
    info: 'bg-blue-50 border-blue-200 dark:bg-[color-mix(in_oklab,var(--color-blue-950)_55%,var(--color-zinc-800))] dark:border-blue-900',
    gray: 'bg-zinc-50 border-zinc-200 dark:bg-zinc-800 dark:border-zinc-700',
    primary:
        'bg-[color-mix(in_oklab,var(--color-accent),white_92%)] border-[color-mix(in_oklab,var(--color-accent),white_70%)] dark:bg-[color-mix(in_oklab,var(--color-accent),black_78%)] dark:border-[color-mix(in_oklab,var(--color-accent),black_55%)]',
};

const BUTTON_SIZES = { xs: 'h-6 px-2 text-xs', sm: 'h-7 px-2.5 text-sm', md: 'h-8 px-3 text-sm' };

const BUTTON_COLORS = {
    none: 'bg-zinc-800/5 text-zinc-800 hover:bg-zinc-800/10 dark:bg-white/10 dark:text-white dark:hover:bg-white/20',
    gray: 'bg-zinc-800/5 text-zinc-800 hover:bg-zinc-800/10 dark:bg-white/10 dark:text-white dark:hover:bg-white/20',
    primary:
        'bg-[var(--color-accent)] text-[var(--color-accent-foreground)] hover:bg-[color-mix(in_oklab,var(--color-accent),transparent_10%)]',
    success: 'bg-green-600 text-white hover:bg-green-700 dark:bg-green-500 dark:hover:bg-green-600',
    warning: 'bg-amber-500 text-white hover:bg-amber-600 dark:bg-amber-500 dark:hover:bg-amber-600',
    danger: 'bg-red-600 text-white hover:bg-red-700 dark:bg-red-500 dark:hover:bg-red-600',
    info: 'bg-blue-600 text-white hover:bg-blue-700 dark:bg-blue-500 dark:hover:bg-blue-600',
};

const LINK_COLORS = {
    none: 'text-[var(--color-accent-content)]',
    primary: 'text-[var(--color-accent-content)]',
    gray: 'text-zinc-600 dark:text-zinc-300',
    success: 'text-green-700 dark:text-green-400',
    warning: 'text-amber-700 dark:text-amber-400',
    danger: 'text-red-700 dark:text-red-400',
    info: 'text-blue-700 dark:text-blue-400',
};

/** Icons drawn by the server, `variant:name` to SVG, shared by the toasts and the bell. */
const icons = Object.create(null);

/**
 * A reactive counter of the registrations, read by `iconSvg()` and `actionIcon()`: an item drawn before its icon arrives (a morph may start
 * the bell's new rows before the element that registers their icons) draws it once it does. Made on first use, when
 * Alpine is there.
 */
let iconsVersion = null;
const iconsTick = () => (iconsVersion ??= window.Alpine?.reactive({ value: 0 }) ?? null);

/** `map[key]` when the map has that key of its own, else the fallback (no inherited `__proto__` or `toString`). */
const pick = (map, key, fallback) => (typeof key === 'string' && Object.hasOwn(map, key) ? map[key] : fallback);

export function registerIcons(map) {
    if (!map || typeof map !== 'object') {
        return;
    }

    let added = false;

    for (const [key, svg] of Object.entries(map)) {
        if (typeof svg === 'string' && svg.startsWith('<svg') && icons[key] !== svg) {
            icons[key] = svg;
            added = true;
        }
    }

    const tick = added ? iconsTick() : null;

    if (tick) {
        tick.value++;
    }
}

const text = (value) => (typeof value === 'string' || typeof value === 'number' ? String(value) : '');

/**
 * An address when it is http(s), protocol-relative to this host, or relative; otherwise null (as Action::safeUrl()).
 */
export function safeUrl(url) {
    if (typeof url !== 'string' || url === '' || /[\u0000-\u0020\u007F\\]/.test(url)) {
        return null;
    }

    if (url.startsWith('//')) {
        try {
            return new URL(url, window.location.href).host === window.location.host ? url : null;
        } catch {
            return null;
        }
    }

    const scheme = /^([A-Za-z][A-Za-z0-9+.-]*):/.exec(url);

    return scheme && !['http', 'https'].includes(scheme[1].toLowerCase()) ? null : url;
}

function normaliseAction(action) {
    if (!action || typeof action !== 'object') {
        return null;
    }

    return {
        name: text(action.name) || 'action',
        label: text(action.label) || text(action.name),
        icon: ICON_NAME.test(action.icon ?? '') ? action.icon : null,
        color: COLORS.includes(action.color) ? action.color : null,
        view: action.view === 'button' ? 'button' : 'link',
        size: pick(BUTTON_SIZES, action.size, null) ? action.size : 'sm',
        url: safeUrl(action.url),
        shouldOpenUrlInNewTab: action.shouldOpenUrlInNewTab === true,
        shouldMarkAsRead: action.shouldMarkAsRead === true,
        shouldMarkAsUnread: action.shouldMarkAsUnread === true,
        shouldClose: action.shouldClose === true,
        event: EVENT_NAME.test(action.event ?? '') && action.event !== EVENT ? action.event : null,
        eventData: action.eventData && typeof action.eventData === 'object' ? action.eventData : {},
    };
}

/**
 * A notification as the item partial draws it, or null when it has neither title nor body.
 */
export function normalise(input) {
    if (!input || typeof input !== 'object') {
        return null;
    }

    const title = text(input.title);
    const body = text(input.body);

    if (title === '' && body === '') {
        return null;
    }

    const status = pick(STATUS_ICONS, input.status, null) ? input.status : null;
    const duration = Number(input.duration);

    return {
        id: text(input.id) || `js-${Date.now().toString(36)}-${Math.random().toString(36).slice(2, 10)}`,
        title,
        body,
        status,
        icon: ICON_NAME.test(input.icon ?? '') ? input.icon : pick(STATUS_ICONS, status, null),
        iconColor: COLORS.includes(input.iconColor) ? input.iconColor : status,
        color: COLORS.includes(input.color) ? input.color : null,
        duration: input.duration === 'persistent' ? 'persistent' : duration > 0 ? duration : DEFAULT_DURATION,
        actions: (Array.isArray(input.actions) ? input.actions : []).map(normaliseAction).filter(Boolean),
    };
}

/**
 * What the item partial reads, for the toasts and the bell. The host component defines `dismiss(notification)`.
 */
export const notificationView = {
    iconSvg(notification) {
        iconsTick()?.value;

        if (!notification.icon) {
            return '';
        }

        return pick(icons, `outline:${notification.icon}`, null) ?? pick(icons, `outline:${pick(STATUS_ICONS, notification.status, '')}`, '');
    },

    iconClass(notification) {
        return pick(ICON_CLASSES, notification.iconColor, ICON_CLASSES.gray);
    },

    cardClass(notification) {
        return pick(CARD_CLASSES, notification.color, CARD_CLASSES.none);
    },

    actionIcon(action) {
        iconsTick()?.value;

        return action.icon ? pick(icons, `micro:${action.icon}`, '') : '';
    },

    actionClass(action) {
        if (action.view === 'button') {
            return `${pick(BUTTON_SIZES, action.size, BUTTON_SIZES.sm)} ${pick(BUTTON_COLORS, action.color, BUTTON_COLORS.none)} rounded-md`;
        }

        return `${action.size === 'xs' ? 'text-xs' : 'text-sm'} ${pick(LINK_COLORS, action.color, LINK_COLORS.none)} underline-offset-4 hover:underline`;
    },

    /**
     * A click on an action: its browser event, then closing when it asks. A link is a plain link: its address may be a
     * file (an export's download) or a page outside the panel, which `wire:navigate` would fetch twice or swap into
     * the panel's document.
     */
    runAction(notification, action, event = null) {
        if (action.event) {
            window.dispatchEvent(new CustomEvent(action.event, { detail: action.eventData, bubbles: true }));
        }

        if (action.shouldClose) {
            this.dismiss(notification);
        }
    },
};

function shownTokens() {
    try {
        const stored = JSON.parse(window.sessionStorage.getItem(SHOWN_KEY) ?? '[]');

        return Array.isArray(stored) ? stored : [];
    } catch {
        return [];
    }
}

function rememberShown(token) {
    const tokens = shownTokens().filter((known) => known !== token);
    tokens.push(token);

    try {
        window.sessionStorage.setItem(SHOWN_KEY, JSON.stringify(tokens.slice(-SHOWN_LIMIT)));
    } catch {
        // private mode or full storage: the in-page set still stops a repeat on this page
    }
}

let sequence = 0;

/**
 * The toast stack. At most five show; a sixth sends the oldest away. A toast's timer pauses while the pointer is over
 * it or focus is in it; a persistent one has none. It is a manual popover, so it sits in the top layer over modals,
 * raised again for every new toast and after a navigation (which moves the persisted element).
 *
 * A server send carries a delivery token (`detail.tokens`, parallel to `detail.notifications`): the stack skips a
 * token it has shown in this tab, since a list peeked by a `wire:navigate` page is pulled again later. A
 * notification's own id is never a reason to skip, and a toast from JS (no token) always shows.
 */
export function hataToasts() {
    const timers = new Map();
    const seen = new Set(shownTokens());

    return {
        ...notificationView,

        toasts: [],

        init() {
            const printed = {};
            this.$refs.icons?.querySelectorAll('[data-icon]').forEach((el) => {
                printed[el.dataset.icon] = el.innerHTML.trim();
            });
            registerIcons(printed);

            this.onNavigated = () => this.toasts.length > 0 && this.raise();
            document.addEventListener('livewire:navigated', this.onNavigated);
        },

        destroy() {
            document.removeEventListener('livewire:navigated', this.onNavigated);
            timers.forEach((timer) => clearTimeout(timer.handle));
        },

        receive(detail) {
            registerIcons(detail?.icons);

            const list = Array.isArray(detail?.notifications) ? detail.notifications : [detail?.notifications];
            const tokens = Array.isArray(detail?.tokens) ? detail.tokens : [];
            list.forEach((input, index) => this.add(input, typeof tokens[index] === 'string' ? tokens[index] : null));
        },

        add(input, token = null) {
            const notification = normalise(input);

            if (!notification || (token !== null && seen.has(token))) {
                return;
            }

            if (token !== null) {
                seen.add(token);
                rememberShown(token);
            }

            const key = token ?? `local-${++sequence}`;
            this.toasts.push({ ...notification, key, visible: true, remaining: notification.duration, hovered: false, focused: false });

            const visible = this.toasts.filter((toast) => toast.visible);
            visible.slice(0, Math.max(0, visible.length - MAX_VISIBLE)).forEach((toast) => this.dismiss(toast));

            this.raise();
            this.$nextTick(() => this.start(this.find(key)));
        },

        find(key) {
            return this.toasts.find((toast) => toast.key === key);
        },

        start(toast) {
            if (!toast || !toast.visible || toast.duration === 'persistent' || timers.has(toast.key) || toast.hovered || toast.focused) {
                return;
            }

            timers.set(toast.key, {
                at: Date.now(),
                handle: setTimeout(() => this.dismiss(toast), Math.max(0, toast.remaining)),
            });
        },

        stop(toast) {
            const timer = timers.get(toast.key);

            if (timer) {
                clearTimeout(timer.handle);
                toast.remaining -= Date.now() - timer.at;
                timers.delete(toast.key);
            }
        },

        hold(toast, reason, on) {
            toast[reason] = on;
            on ? this.stop(toast) : this.start(toast);
        },

        dismiss(notification) {
            const toast = this.find(notification.key);

            if (!toast || !toast.visible) {
                return;
            }

            this.stop(toast);
            toast.visible = false;

            setTimeout(() => {
                this.toasts = this.toasts.filter((item) => item.key !== toast.key);

                if (this.toasts.length === 0) {
                    this.lower();
                }
            }, LEAVE_MS);
        },

        raise() {
            const el = this.$root;

            try {
                if (el.matches(':popover-open')) {
                    el.hidePopover();
                }

                el.showPopover();
            } catch {
                // a browser without popovers draws it fixed in place
            }
        },

        lower() {
            try {
                this.$root.hidePopover();
            } catch {
                // nothing to hide
            }
        },
    };
}

const BELL_CARD_CLASSES = {
    read: 'bg-white border-zinc-200 dark:bg-zinc-800 dark:border-zinc-700',
    unread: 'bg-zinc-50 border-zinc-300 dark:bg-zinc-700/70 dark:border-zinc-600',
};

/**
 * The SVGs the bell's listed rows name, registered once per list. The bell keys this element by the names it carries, so
 * a page that names new icons draws it anew (and registers them) before the rows that use them.
 */
export function hataBellIcons(icons = {}) {
    registerIcons(icons);

    return {};
}

/**
 * One stored notification in the bell's flyout (Hata\Livewire\Notifications\DatabaseNotifications), drawn by the
 * shared item partial. `key` is the stored row's id; `unread` tints the card (one with a colour keeps its tint). The
 * icons come once per list (`hataBellIcons`, drawn before the rows). Morphing keeps an item's state, so the bell keys an
 * item by its id and its read state: a change of either draws it anew.
 *
 * Its actions: `markAsRead()` / `markAsUnread()` call the bell for this row; `close()` closes the flyout. A same-tab link
 * that also marks the row waits for the mark before it leaves (a navigation would cancel the request).
 */
export function hataBellItem(input, key, unread = false) {
    return {
        ...notificationView,

        notification: normalise(input) ?? normalise({ title: ' ' }),

        cardClass(notification) {
            return notification.color ? notificationView.cardClass(notification) : BELL_CARD_CLASSES[unread ? 'unread' : 'read'];
        },

        runAction(notification, action, event = null) {
            const mark = action.shouldMarkAsRead ? 'markAsRead' : action.shouldMarkAsUnread ? 'markAsUnread' : null;
            const plainClick = event && event.button === 0 && !event.ctrlKey && !event.metaKey && !event.shiftKey && !event.altKey;

            notificationView.runAction.call(this, notification, action);

            if (mark === null) {
                return;
            }

            if (action.url && !action.shouldOpenUrlInNewTab && plainClick) {
                event.preventDefault();
                this.$wire.call(mark, key).finally(() => window.location.assign(action.url));

                return;
            }

            this.$wire.call(mark, key);
        },

        dismiss() {
            this.$wire.open = false;
        },
    };
}

/**
 * `window.Hata.notify({title, body, status, …})` or a list of them: shows toasts from JS.
 */
export function notify(input) {
    window.dispatchEvent(new CustomEvent(EVENT, { detail: { notifications: Array.isArray(input) ? input : [input] } }));
}
