function initHelpTooltips() {
    document.addEventListener('mouseenter', function(event) {
        if (!(event.target instanceof Element)) {
            return;
        }
        const button = event.target.closest('.smallHelpButton');
        if (button) {
            toggleImportTooltip(button);
        }
    }, true);

    document.addEventListener('mouseleave', function(event) {
        if (!(event.target instanceof Element)) {
            return;
        }
        if (event.target.closest('.smallHelpButton')) {
            const tooltip = document.querySelector('.importHelpTooltip');
            if (tooltip?.dataset.pinned !== 'true') {
                tooltip?.remove();
            }
        }
    }, true);

    document.addEventListener('click', function(event) {
        if (!(event.target instanceof Element)) {
            return;
        }
        const button = event.target.closest('.smallHelpButton');
        if (button) {
            event.stopPropagation();
            toggleImportTooltip(button, true);
            return;
        }
        if (!event.target.closest('.importHelpTooltip')) {
            document.querySelector('.importHelpTooltip')?.remove();
        }
    });

    document.addEventListener('keydown', function(event) {
        if (event.key === 'Escape') {
            document.querySelector('.importHelpTooltip')?.remove();
        }
    });
}
