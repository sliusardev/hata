/**
 * Chart.js, a chunk of its own: imported by `hataChart` (chart-widget.js) when the first chart of a page starts, so a
 * page without a chart never loads it.
 */
import Chart from 'chart.js/auto';

/**
 * The page's colours, shared by every chart on it (the light or dark scheme is the page's): Chart.js routes the text
 * of axes and legends and the lines of grids to its global defaults.
 *
 * @param {{text: string, grid: string, font: string}} theme
 */
export function applyTheme({ text, grid, font }) {
    Chart.defaults.color = text;
    Chart.defaults.borderColor = grid;
    Chart.defaults.font.family = font;
}

/**
 * @param {HTMLCanvasElement} canvas
 * @param {object} config Chart.js config: `type`, `data`, `options`
 */
export function createChart(canvas, config) {
    return new Chart(canvas, config);
}
