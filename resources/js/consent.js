/**
 * The trackers of a public page (partials/site/analytics): loads those the visitor agreed to, and asks when they have
 * not answered. The page is the same for everyone; the answer lives in this browser, with the trackers it was given
 * for, so a new tracker asks again. Without storage (a private window) it asks on every visit.
 */
const STORAGE_KEY = 'hata.consent';

const started = new Set();
/* The events of this page, kept until it is left: a yes given later on it sends them. */
let events = window.hataTrack?.q ?? [];
let banner = null;
let opener = null;
let watcher = null;

function pageData() {
    const element = document.querySelector('script[data-hata-trackers]');

    return element ? JSON.parse(element.textContent) : null;
}

function storedAnswer() {
    try {
        const answer = JSON.parse(localStorage.getItem(STORAGE_KEY));

        return typeof answer?.accepted === 'boolean' && Array.isArray(answer.trackers) ? answer : null;
    } catch {
        return null;
    }
}

function store(accepted, trackers) {
    try {
        localStorage.setItem(STORAGE_KEY, JSON.stringify({ accepted, trackers: trackers.map(({ key }) => key) }));
    } catch {
        // no storage: the answer holds for this page
    }
}

/* A tracker's own code must not stop the page, nor the next tracker. */
function send(key, [name, data]) {
    try {
        window.hataTrackerEvents?.[key]?.(name, data ?? {});
    } catch (error) {
        console.warn(error);
    }
}

window.hataTrack = (name, data) => {
    events.push([name, data]);
    started.forEach((key) => send(key, [name, data]));
};

function load(tracker) {
    if (started.has(tracker.key)) {
        return;
    }

    started.add(tracker.key);

    if (tracker.start) {
        const code = document.createElement('script');
        code.textContent = tracker.start;
        document.head.append(code);
    }

    if (tracker.event) {
        const code = document.createElement('script');
        code.textContent = `(window.hataTrackerEvents=window.hataTrackerEvents||{})[${JSON.stringify(tracker.key)}]=(${tracker.event});`;
        document.head.append(code);
    }

    if (tracker.script) {
        const script = document.createElement('script');
        script.async = true;
        script.src = tracker.script;
        document.head.append(script);
    }

    events.forEach((event) => send(tracker.key, event));
}

/**
 * Removes the trackers' cookies this page can reach: on its host and on each domain above it.
 */
function forgetCookies(trackers) {
    const patterns = trackers.flatMap(({ cookies }) => cookies);
    const names = document.cookie
        .split(';')
        .map((pair) => pair.split('=')[0].trim())
        .filter((name) => patterns.some((pattern) => (pattern.endsWith('*') ? name.startsWith(pattern.slice(0, -1)) : name === pattern)));
    const labels = location.hostname.split('.');
    const domains = ['', ...labels.map((_, index) => `;domain=${labels.slice(index).join('.')}`)];

    for (const name of names) {
        for (const domain of domains) {
            document.cookie = `${name}=;expires=Thu, 01 Jan 1970 00:00:00 GMT;path=/${domain}`;
        }
    }
}

function answer(accepted) {
    const { trackers } = pageData();

    store(accepted, trackers);
    close();

    if (accepted) {
        trackers.forEach(load);

        return;
    }

    forgetCookies(trackers);

    if (started.size > 0) {
        // a tracker that runs cannot be stopped: only a new page is without it
        location.reload();
    }
}

/**
 * Room under the page as high as the banner, so nothing stays behind it.
 */
function makeRoom(height) {
    document.documentElement.style.paddingBottom = height;
    document.documentElement.style.scrollPaddingBottom = height;
}

function open(from = null) {
    const template = document.querySelector('template[data-hata-consent-banner]');

    if (!template) {
        return;
    }

    if (!banner) {
        banner = document.createElement('div');
        banner.className = 'hata-consent';
        banner.dataset.test = 'consent';
        // a live region that is there before its text, so the text is read out without moving the focus
        banner.setAttribute('role', 'status');
        document.body.prepend(banner);
        banner.addEventListener('click', ({ target }) => {
            if (target.closest('[data-hata-consent-accept]')) {
                answer(true);
            } else if (target.closest('[data-hata-consent-refuse]')) {
                answer(false);
            }
        });

        const fill = () => banner?.append(template.content.cloneNode(true));

        if (from) {
            fill();
        } else {
            requestAnimationFrame(fill);
        }

        watcher = new ResizeObserver(() => makeRoom(`${banner.offsetHeight}px`));
        watcher.observe(banner);
    }

    if (from) {
        opener = from;
        banner.querySelector('[data-hata-consent-refuse]')?.focus();
    }
}

function close() {
    watcher?.disconnect();
    banner?.remove();
    banner = null;
    makeRoom('');
    opener?.focus();
    opener = null;
}

function start() {
    // a theme with Livewire's wire:navigate replaces the body, and the banner with it; Back brings a copy of the old
    // page, whose banner answers nothing
    if (!banner?.isConnected) {
        opener = null;
        close();
        document.querySelectorAll('body > .hata-consent').forEach((copy) => copy.remove());
    }

    const data = pageData();

    if (!data) {
        return;
    }

    if (!data.ask) {
        data.trackers.forEach(load);

        return;
    }

    const known = storedAnswer();
    const answered = ({ key }) => known?.trackers.includes(key);

    if (known?.accepted) {
        data.trackers.filter(answered).forEach(load);
    } else if (known) {
        // a tracker may have set them again while its page was being left
        forgetCookies(data.trackers);
    }

    if (!data.trackers.every(answered)) {
        open();
    }
}

document.addEventListener('click', (event) => {
    const link = event.target.closest?.('[data-hata-consent], a[href$="#hata-consent"]');

    if (link && document.querySelector('template[data-hata-consent-banner]')) {
        event.preventDefault();
        open(link);
    }
});
// the next page's events are its own
document.addEventListener('livewire:navigating', () => { events = []; });
document.addEventListener('livewire:navigated', start);
start();
