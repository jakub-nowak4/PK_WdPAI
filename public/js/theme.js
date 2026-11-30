const storageKey = 'theme';
// Grup przełącznika może być kilka (nagłówek i stopka); wszystkie są synchronizowane.
const options = document.querySelectorAll('[data-theme-option]');
const colorSchemeQuery = window.matchMedia('(prefers-color-scheme: dark)');

// Zwraca 'light', 'dark' albo 'system' (brak klucza lub wartość 'system').
function getMode() {
    try {
        const theme = localStorage.getItem(storageKey);
        return theme === 'light' || theme === 'dark' ? theme : 'system';
    } catch (error) {
        return 'system';
    }
}

function saveMode(mode) {
    try {
        if (mode === 'system') {
            localStorage.removeItem(storageKey);
        } else {
            localStorage.setItem(storageKey, mode);
        }
    } catch (error) {
        // Motyw nadal działa w bieżącym dokumencie.
    }
}

function applyMode(mode) {
    const resolved = mode === 'system'
        ? (colorSchemeQuery.matches ? 'dark' : 'light')
        : mode;
    document.documentElement.dataset.theme = resolved;
}

function syncOptions(mode) {
    options.forEach((option) => {
        const active = option.dataset.themeOption === mode;
        option.setAttribute('aria-pressed', String(active));
        option.classList.toggle('segmented__item--active', active);
    });
}

function setMode(mode) {
    saveMode(mode);
    applyMode(mode);
    syncOptions(mode);
}

options.forEach((option) => {
    option.addEventListener('click', () => setMode(option.dataset.themeOption));
});

// Zmiana ustawienia systemu ma znaczenie tylko w trybie systemowym.
colorSchemeQuery.addEventListener('change', () => {
    if (getMode() === 'system') {
        applyMode('system');
    }
});

syncOptions(getMode());
