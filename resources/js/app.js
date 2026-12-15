import Chart from 'chart.js/auto';
import './forms';
import './ui';

// A colour token's value for the current theme, so charts drawn on a canvas match Light or Dark.
window.themeColor = (token) => getComputedStyle(document.documentElement).getPropertyValue(token).trim();

// Charts share the page's font, text colour and quiet grid lines.
Chart.defaults.font.family = getComputedStyle(document.documentElement).getPropertyValue('--font-sans') || 'Inter, sans-serif';
Chart.defaults.color = window.themeColor('--color-slate-600');
Chart.defaults.borderColor = window.themeColor('--color-slate-100');

window.Chart = Chart;

// The Profile page's cloth and photo window load only there.
if (document.querySelector('[data-cloth]')) {
    import('./profile');
}
