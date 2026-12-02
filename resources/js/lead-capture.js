document.addEventListener('click', (event) => {
    if (event.defaultPrevented || event.button !== 0) {
        return;
    }

    if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
        return;
    }

    const link = event.target instanceof Element ? event.target.closest('a[data-lead-capture]') : null;

    if (!link) {
        return;
    }

    event.preventDefault();

    window.dispatchEvent(new CustomEvent('lead-capture:open', {
        detail: {
            destination: link.href,
            label: link.textContent.trim(),
            page: window.location.pathname,
        },
    }));
});
