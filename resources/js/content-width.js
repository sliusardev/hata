/**
 * The page header's content width toggle (<x-hata::admin.content-width-toggle>): cycles the central area
 * left → center → full on <html data-hata-content>, which resources/css/app.css draws, and remembers the choice per
 * section (the area's data-content-width) in localStorage. The area's inline script applies it before paint.
 */
const STATES = ['left', 'center', 'full'];

export default function listenToContentWidthToggle() {
    document.addEventListener('click', (event) => {
        const button = event.target.closest('[data-content-width-toggle]');
        const area = button?.closest('[data-content-width]');

        if (! area) {
            return;
        }

        const current = STATES.indexOf(document.documentElement.dataset.hataContent);
        const next = STATES[(current + 1) % STATES.length];

        document.documentElement.dataset.hataContent = next;

        try {
            localStorage.setItem(area.dataset.contentWidth, next);
        } catch (e) {}
    });
}
