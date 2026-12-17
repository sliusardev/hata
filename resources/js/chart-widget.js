/**
 * The chart of a ChartWidget (`hata::partials.admin.widgets.chart`): `x-data="hataChart"` on the element whose
 * `data-chart-config` is the chart's config, `{type, data, options, color}`: JSON, or with `data-chart-js` a JavaScript
 * expression (JSON with the widget's raw JS functions in it). Chart.js is `chart.js`, a chunk imported when the first
 * chart of the page starts; a failed import is forgotten, so the next chart tries again.
 *
 * The canvas is kept by Livewire (`wire:ignore`); after an update of the widget (its filter, a poll, the dashboard's
 * filters) Livewire changes the attribute, and the chart takes the new data and options in place, not redrawn on a new
 * canvas. Datasets without colours take `color` (the widget's `$color`), else the series palette: the panel's accent,
 * then twelve more less the one nearest the accent (twelve distinct colours in all), from the CSS variables
 * `--hata-chart-*` (resources/css/app.css), as do the text and the grid lines; the chart follows a switch of the page
 * between light and dark. A category axis keeps its labels level and skips the ones that do not fit, unless the
 * widget's options say otherwise. No animation when the system asks for reduced motion. A draw that failed is tried
 * again on the next update, even with the same config.
 */

let chunk = null;

// a failed import (a deploy replaced the chunk, the network dropped) is forgotten, so the next chart tries again
const loadChart = () =>
    (chunk ??= import('./chart.js').catch((error) => {
        chunk = null;
        throw error;
    }));

const PALETTE = ['primary', 'info', 'success', 'warning', 'danger', 'gray'];
const SERIES = 12;
const CIRCULAR = ['pie', 'doughnut', 'polarArea'];

let probe = null;

/**
 * A CSS colour (an oklch value of a variable, a hex) as `[r, g, b, alpha]`, which Chart.js reads: drawn on a pixel and
 * read back, so any colour the browser knows works.
 */
function toRgb(value) {
    probe ??= Object.assign(document.createElement('canvas'), { width: 1, height: 1 }).getContext('2d', { willReadFrequently: true });
    probe.clearRect(0, 0, 1, 1);
    probe.fillStyle = '#71717a';
    probe.fillStyle = value || '#71717a';
    probe.fillRect(0, 0, 1, 1);
    const [r, g, b, a] = probe.getImageData(0, 0, 1, 1).data;

    return [r, g, b, a / 255];
}

const rgba = ([r, g, b, a], alpha = 1) => `rgba(${r}, ${g}, ${b}, ${Math.round(a * alpha * 1000) / 1000})`;

/**
 * The page's chart colours now, from the CSS variables on `element`.
 */
function readScheme(element) {
    const style = getComputedStyle(element);
    const read = (name) => toRgb(style.getPropertyValue(`--hata-chart-${name}`).trim());

    const accent = read('primary');
    // the accent first, then the series colours less the one closest to it (twelve in all)
    const candidates = Array.from({ length: SERIES }, (_, index) => read(`series-${index + 1}`));
    const distance = (a, b) => Math.hypot(a[0] - b[0], a[1] - b[1], a[2] - b[2]);
    const nearest = candidates.reduce((best, colour, index) => (distance(colour, accent) < distance(candidates[best], accent) ? index : best), 0);

    return {
        colors: Object.fromEntries(PALETTE.map((name) => [name, read(name)])),
        series: [accent, ...candidates.filter((_, index) => index !== nearest)],
        text: rgba(read('text')),
        grid: rgba(read('grid')),
        surface: rgba(read('surface')),
        font: style.fontFamily,
    };
}

/**
 * Fills in what a dataset leaves out: its colours (each point of a pie, doughnut or polar area chart its own).
 */
function colourDatasets(config, scheme) {
    (config.data?.datasets ?? []).forEach((dataset, index) => {
        const type = dataset.type ?? config.type;

        if (CIRCULAR.includes(type)) {
            // the widget's colour first, then the series palette
            const colours = config.color && scheme.colors[config.color] ? [scheme.colors[config.color], ...scheme.series.slice(1)] : scheme.series;
            const count = Array.isArray(dataset.data) ? dataset.data.length : 0;
            dataset.backgroundColor ??= Array.from({ length: count }, (_, point) => rgba(colours[point % colours.length], type === 'polarArea' ? 0.6 : 1));
            dataset.borderColor ??= scheme.surface;
            dataset.hoverOffset ??= 4;

            return;
        }

        const colour = (config.color && scheme.colors[config.color]) || scheme.series[index % scheme.series.length];
        dataset.borderColor ??= rgba(colour);
        dataset.backgroundColor ??= rgba(colour, type === 'bar' ? 0.85 : 0.15);
        dataset.pointBackgroundColor ??= rgba(colour);
        if (type === 'bar') {
            dataset.borderRadius ??= 4;
        }
    });
}

/**
 * Level labels on a horizontal category axis (the x axis unless `indexAxis: 'y'`, and any horizontal scale typed
 * `category`), the ones that do not fit skipped rather than turned 45°: what the widget's options leave out.
 */
function levelCategoryTicks(config, options) {
    if ([...CIRCULAR, 'radar', 'scatter', 'bubble'].includes(config.type)) {
        return;
    }

    options.scales ??= {};
    // a horizontal axis only: a vertical one (a bar chart with `indexAxis: 'y'`) never turns its labels
    const horizontal = (key) => (options.scales[key]?.axis ?? key.charAt(0)) === 'x';
    const axes = new Set([
        ...(options.indexAxis === 'y' ? [] : ['x']),
        ...Object.keys(options.scales).filter((key) => options.scales[key]?.type === 'category' && horizontal(key)),
    ]);

    axes.forEach((key) => {
        const scale = (options.scales[key] ??= {});

        if (scale.type !== undefined && scale.type !== 'category') {
            return;
        }

        scale.ticks ??= {};
        scale.ticks.maxRotation ??= 0;
        scale.ticks.autoSkip ??= true;
        scale.ticks.autoSkipPadding ??= 12;
    });
}

/**
 * The Chart.js config of the attribute's text, with Hata's defaults.
 */
function prepare(text, raw, scheme) {
    // JSON unless the widget wrote raw JS into it (RawJs), which only a function can read
    const config = raw ? new Function(`return (${text});`)() : JSON.parse(text);
    const options = config.options && !Array.isArray(config.options) ? config.options : {};

    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        options.animation ??= false;
    }

    colourDatasets(config, scheme);
    levelCategoryTicks(config, options);

    return { type: config.type, data: config.data ?? { datasets: [] }, options };
}

export default function hataChart() {
    // kept outside Alpine's reactive data: a Chart.js instance behind a proxy redraws itself without end
    let chart = null;
    let module = null;
    let drawn = null;
    let dark = null;
    let observers = [];
    let destroyed = false;
    // after a failed draw: the hook that draws again once the widget's next Livewire update is in
    let retry = null;

    return {
        init() {
            // a failed import is let go (and forgotten, so the next chart tries again); a failed draw is not (draw())
            loadChart().then(
                (loaded) => {
                    if (destroyed) {
                        return;
                    }

                    module = loaded;
                    this.draw();

                    // a Livewire update changes the config; the page switches between light and dark
                    const config = new MutationObserver(() => this.draw());
                    config.observe(this.$el, { attributes: true, attributeFilter: ['data-chart-config'] });
                    const scheme = new MutationObserver(() => {
                        if (document.documentElement.classList.contains('dark') !== dark) {
                            this.draw(true);
                        }
                    });
                    scheme.observe(document.documentElement, { attributes: true, attributeFilter: ['class'] });
                    observers = [config, scheme];
                },
                () => {},
            );
        },

        /**
         * Draws the chart of the current config, or takes it into the chart drawn: when it changed, or always after a
         * switch between light and dark (`force`).
         */
        draw(force = false) {
            const text = this.$el.getAttribute('data-chart-config');

            if (!module || (text === drawn && !force)) {
                return;
            }

            drawn = text;
            dark = document.documentElement.classList.contains('dark');

            // the first draw and every update alike: a broken config (the site's raw JS) is reported, never silent
            try {
                const scheme = readScheme(this.$el);
                module.applyTheme(scheme);
                const config = prepare(text, this.$el.hasAttribute('data-chart-js'), scheme);

                if (chart && chart.config.type === config.type) {
                    chart.data = config.data;
                    chart.options = config.options;
                    chart.update();
                } else {
                    chart?.destroy();
                    chart = module.createChart(this.$refs.canvas, config);
                }

                this.forgetRetry();
            } catch (error) {
                console.error('Hata: the chart could not be drawn.', error);
                this.retryOnUpdate();
            }
        },

        /**
         * Draws again after the widget's next Livewire update, even when its config came back the same (a poll, a
         * filter that changes nothing): a draw that failed is not left until the data changes.
         */
        retryOnUpdate() {
            const id = this.$el.closest('[wire\\:id]')?.getAttribute('wire:id');

            if (retry || !id || !window.Livewire) {
                return;
            }

            retry = window.Livewire.hook('commit', ({ component, succeed }) => {
                if (component.id === id) {
                    succeed(() => setTimeout(() => this.draw(true)));
                }
            });
        },

        forgetRetry() {
            retry?.();
            retry = null;
        },

        destroy() {
            destroyed = true;
            this.forgetRetry();
            observers.forEach((observer) => observer.disconnect());
            chart?.destroy();
            chart = null;
        },
    };
}
