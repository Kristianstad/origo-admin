function toggleImportTooltip(button, pin = false) {
    const existing = document.querySelector('.importHelpTooltip');
    if (existing) {
        if (existing.dataset.helpId === button.dataset.helpId) {
            if (pin && existing.dataset.pinned === 'true') {
                existing.remove();
                return;
            }
            if (!pin && existing.dataset.pinned === 'true') {
                return;
            }
            existing.remove();
        } else {
            existing.remove();
        }
    }

    const tooltip = document.createElement('div');
    tooltip.className = 'importHelpTooltip';
    tooltip.dataset.helpId = button.dataset.helpId;
    tooltip.dataset.pinned = pin ? 'true' : 'false';
    tooltip.textContent = 'Laddar hjälptext...';
    document.body.appendChild(tooltip);
    positionImportTooltip(button, tooltip);

    fetch('help.php?id=' + encodeURIComponent(button.dataset.helpId), { credentials: 'same-origin' })
        .then(response => response.text())
        .then(html => {
            const documentParser = new DOMParser();
            const helpDocument = documentParser.parseFromString(html, 'text/html');
            const closeButton = helpDocument.querySelector('.helpCloseButton');
            if (closeButton) {
                closeButton.remove();
            }
            tooltip.innerHTML = helpDocument.body ? helpDocument.body.innerHTML : 'Ingen hjälptext hittades.';
            positionImportTooltip(button, tooltip);
        })
        .catch(() => {
            tooltip.textContent = 'Hjälptexten kunde inte hämtas.';
        });
}
