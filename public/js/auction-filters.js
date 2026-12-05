// Panel filtrow listy aukcji: od tabletu (>= 48rem) otwarty domyslnie, na mobile zwiniety, gdy brak aktywnych filtrow.
const panel = document.querySelector('[data-auction-filters]');

if (panel) {
    const wide = window.matchMedia('(min-width: 48rem)');
    const sync = (query) => {
        if (query.matches) {
            panel.open = true;
        }
    };
    sync(wide);
    wide.addEventListener('change', sync);
}
