export function initPortalHeader() {
    const container = document.querySelector('[data-portal-header]');
    const toggle = container?.querySelector('[data-portal-header-toggle]');
    const header = toggle && document.getElementById(toggle.getAttribute('aria-controls'));

    if (!header) {
        return;
    }

    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
    let slide;

    toggle.addEventListener('click', () => {
        const expanded = toggle.getAttribute('aria-expanded') === 'false';
        const currentHeight = container.getBoundingClientRect().height;
        slide?.cancel();

        const label = expanded ? 'Ringkaskan pengepala' : 'Paparkan pengepala';
        toggle.setAttribute('aria-expanded', String(expanded));
        toggle.setAttribute('aria-label', label);
        toggle.title = label;

        if (!expanded && header.contains(document.activeElement)) {
            toggle.focus({ preventScroll: true });
        }
        header.inert = !expanded;

        // Ukur tinggi sebenar supaya tajuk berbalut pada skrin kecil turut dianimasikan.
        header.hidden = !expanded;
        const targetHeight = container.getBoundingClientRect().height;

        if (reducedMotion.matches || !container.animate || currentHeight === targetHeight) {
            slide = null;
            container.classList.remove('is-animating');
            return;
        }

        header.hidden = false;
        container.classList.add('is-animating');
        const animation = container.animate(
            { height: [`${currentHeight}px`, `${targetHeight}px`] },
            { duration: 200, easing: 'ease-in-out', fill: 'both' },
        );
        slide = animation;
        animation.onfinish = () => {
            if (slide !== animation) {
                return;
            }
            header.hidden = !expanded;
            container.classList.remove('is-animating');
            animation.cancel();
            slide = null;
        };
    });

    toggle.hidden = false;
}
