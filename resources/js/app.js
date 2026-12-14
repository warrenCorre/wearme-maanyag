import Chart from 'chart.js/auto';
import './forms';
import './ui';

// Charts share the page's font, text colour and quiet grid lines.
Chart.defaults.font.family = getComputedStyle(document.documentElement).getPropertyValue('--font-sans') || 'Inter, sans-serif';
Chart.defaults.color = '#66525f';
Chart.defaults.borderColor = '#f7eff3';

window.Chart = Chart;

// The Profile page's cloth and photo window load only there.
if (document.querySelector('[data-cloth]')) {
    import('./profile');
}
