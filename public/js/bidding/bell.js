// Licznik nieprzeczytanych powiadomien w dzwonku naglowka, odswiezany z odpowiedzi pollingu (viewer.unreadNotifications).
// Dzwonka nie ma dla administratora i gosci: wtedy modul nic nie robi.

export function createBell(doc = document) {
    const bell = doc.querySelector('.notification-bell');
    if (!bell) {
        return { update() {} };
    }
    const baseLabel = bell.dataset.bellLabel || bell.getAttribute('aria-label') || '';

    return {
        update(count) {
            const value = Number.isFinite(count) ? Math.max(0, Math.floor(count)) : null;
            if (value === null) {
                return;
            }
            let badge = bell.querySelector('.notification-bell__count');
            if (value === 0) {
                badge?.remove();
                bell.setAttribute('aria-label', baseLabel);
                return;
            }
            if (!badge) {
                badge = doc.createElement('span');
                badge.className = 'notification-bell__count';
                badge.setAttribute('aria-hidden', 'true');
                bell.append(badge);
            }
            badge.textContent = value > 99 ? '99+' : String(value);
            bell.setAttribute('aria-label', `${baseLabel} (${value})`);
        },
    };
}
