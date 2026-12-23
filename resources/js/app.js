import Chart from 'chart.js/auto';
import './forms';
import './ui';

// A colour token's value for the current theme, so charts drawn on a canvas match Light or Dark.
window.themeColor = (token) => getComputedStyle(document.documentElement).getPropertyValue(token).trim();

// Charts share the page's font, text colour and quiet grid lines.
Chart.defaults.font.family = getComputedStyle(document.documentElement).getPropertyValue('--font-sans') || 'Inter, sans-serif';
Chart.defaults.color = window.themeColor('--color-slate-600');
Chart.defaults.borderColor = window.themeColor('--color-slate-100');

if (window.prefersReducedMotion()) {
    Chart.defaults.animation = false;
}

window.Chart = Chart;

/**
 * Play a graph's entrance when it is really on screen: on a phone most graphs start below the fold, where the
 * animation used to end before anyone saw it.
 */
window.playWhenSeen = (chart) => {
    if (window.prefersReducedMotion()) {
        return;
    }

    chart.playObserver?.disconnect();
    chart.stop();
    // Not yet drawn for anyone: a finished graph at the edge of the screen would jump back to the start.
    chart.canvas.style.opacity = '0';
    chart.playObserver = new IntersectionObserver(([entry]) => {
        if (!entry.isIntersecting) {
            return;
        }

        chart.playObserver.disconnect();

        if (chart.canvas?.isConnected) {
            chart.canvas.style.opacity = '';
            chart.reset();
            chart.update();
        }
    }, { threshold: 0.25 });
    chart.playObserver.observe(chart.canvas);
};

// The Profile page's cloth and photo window load only there.
if (document.querySelector('[data-cloth]')) {
    import('./profile');
}
