// In-page links (href="#id") scroll to their target without adding "#id" to the address bar.
// Without JavaScript they keep working as normal anchors.
document.addEventListener('click', (event) => {
    if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
        return;
    }

    const link = event.target.closest?.('a[href^="#"]');
    const target = link && document.getElementById(decodeURIComponent(link.getAttribute('href').slice(1)));

    if (!target) {
        return;
    }

    event.preventDefault();

    // Collapsed sections (help page) are opened, otherwise the jump shows only the heading.
    if (target instanceof HTMLDetailsElement) {
        target.open = true;
    }

    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    target.scrollIntoView({ behavior: reducedMotion ? 'auto' : 'smooth', block: 'start' });

    // Move keyboard and screen reader focus along, as a native anchor would.
    const focusTarget = target.querySelector(':scope > summary') ?? target;
    if (focusTarget === target && !target.hasAttribute('tabindex')) {
        target.setAttribute('tabindex', '-1');
        target.style.outline = 'none';
    }
    focusTarget.focus({ preventScroll: true });
});
