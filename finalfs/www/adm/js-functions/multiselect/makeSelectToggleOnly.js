/**
 * Makes a plain left-click on options in a <select multiple>
 * only toggle the clicked option (like Ctrl+click),
 * and blocks Shift-click, Ctrl-click, and range selection.
 *
 * Runs in the mousedown phase to intercept before the browser's
 * built-in clearing of multiple selections.
 *
 * @param {string} selectId - ID of the <select multiple> element
 */
function makeSelectToggleOnly(selectId) {
    const select = document.getElementById(selectId);
    if (!select || !select.multiple) {
        console.warn(`makeSelectToggleOnly: Hittade inte #${selectId} eller den är inte multiple`);
        return;
    }

    select.addEventListener('mousedown', function(event) {
        // Handle only left-click on OPTION elements
        if (event.button !== 0 || event.target.tagName !== 'OPTION') {
            return;
        }

        // Block all modifier keys (shift, ctrl, meta/cmd)
        if (event.shiftKey || event.ctrlKey || event.metaKey) {
            event.preventDefault();
            event.stopPropagation();
            //console.log(`Blocked modifier mousedown: shift=${event.shiftKey}, ctrl=${event.ctrlKey}`);
            return;
        }

        // Plain left-click -> take over control
        event.preventDefault();
        event.stopPropagation();
        const scrollTop=select.scrollTop;
        const scrollLeft=select.scrollLeft;

        // Toggle the clicked option
        const option = event.target;
        option.selected = !option.selected;

        // Sync with the existing update function
        if (typeof update === 'function') {
            update(select);
        } else {
            console.warn('update-funktionen saknas – kunde inte synka urvalet');
        }
        const restoreScroll=() => {
            select.scrollTop=scrollTop;
            select.scrollLeft=scrollLeft;
        };
        restoreScroll();
        requestAnimationFrame(() => {
            restoreScroll();
            setTimeout(restoreScroll, 0);
        });

    }, true);  // capture phase -> required to override default browser behavior
}
