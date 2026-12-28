/* Nas Peel Reveal — Frontend  v1.3 */
document.addEventListener('DOMContentLoaded', () => {

    // ── Peel Reveals ─────────────────────────────────────────────
    document.querySelectorAll('.nas-peel-container').forEach(peel => {
        const toggle = peel.querySelector('.nas-peel-toggle');
        const setOpen = (open) => {
            peel.classList.toggle('is-active', open);
            toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        };

        // Click-to-reveal containers (data-trigger="click", Pro add-on) are driven by the add-on.
        if (peel.dataset.trigger !== 'click') {
            // Hover mode on touch screens: reveal on tap, cover again after a moment.
            peel.addEventListener('touchstart', () => setOpen(true), { passive: true });
            peel.addEventListener('touchend', () => setTimeout(() => setOpen(false), 2200), { passive: true });
            // Keyboard users get the hover reveal while focus is on something inside, links included.
            // Focus on the reveal's own button does not open it: Enter or Space does, and
            // opening it on focus would make that same key close it again.
            peel.addEventListener('focusin', (e) => {
                if (e.target !== toggle) setOpen(true);
            });
            peel.addEventListener('focusout', (e) => {
                if (!peel.contains(e.relatedTarget)) setOpen(false);
            });
            peel.addEventListener('mouseenter', () => toggle.setAttribute('aria-expanded', 'true'));
            peel.addEventListener('mouseleave', () => toggle.setAttribute('aria-expanded', 'false'));

            // Enter / Space on the button.
            toggle.addEventListener('click', () => setOpen(!peel.classList.contains('is-active')));
        }

        // Optional JS callback hook
        const cb = peel.getAttribute('data-reveal-callback');
        if (cb && typeof window[cb] === 'function')
            peel.addEventListener('mouseenter', () => window[cb](peel), { once: true });
    });
});
