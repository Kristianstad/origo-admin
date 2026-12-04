function positionImportTooltip(button, tooltip) {
    const bounds = button.getBoundingClientRect();
    const margin = 8;
    const tooltipWidth = Math.min(tooltip.offsetWidth, window.innerWidth - margin * 2);
    let left = bounds.right + margin;
    if (left + tooltipWidth > window.innerWidth - margin) {
        left = bounds.left - tooltipWidth - margin;
    }
    tooltip.style.left = Math.max(margin, left + window.scrollX) + 'px';
    const top = Math.min(bounds.top + window.scrollY, window.scrollY + window.innerHeight - tooltip.offsetHeight - margin);
    tooltip.style.top = Math.max(window.scrollY + margin, top) + 'px';
}
