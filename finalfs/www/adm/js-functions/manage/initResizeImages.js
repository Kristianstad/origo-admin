function initResizeImages() {
    window.addEventListener('resize', function() {
        Array.from(document.getElementsByClassName('resizeimg')).forEach(function(element) {
            if (typeof element.onerror === 'function') {
                element.onerror();
            }
        });
    });
}
