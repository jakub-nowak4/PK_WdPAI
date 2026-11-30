/**
 * Panel administratora, zakladka „Uzytkownicy" (T-096, lab Fetch API).
 * GET /api/users (lista), PATCH /api/users/{id}/block, DELETE /api/users/{id} (docs/api.md, 3.4).
 * Teksty interfejsu pochodza z atrybutow data-* widoku (tlumaczenia PL/EN); dane wstawiane wylacznie przez textContent.
 */
(function () {
    'use strict';

    var root = document.querySelector('[data-users-root]');
    if (!root) {
        return;
    }

    var body = root.querySelector('[data-users-body]');
    var table = root.querySelector('[data-users-table]');
    var statusBox = root.querySelector('[data-users-status]');
    var errorBox = root.querySelector('[data-users-error]');
    var dialog = document.querySelector('[data-users-dialog]');
    var dialogText = dialog ? dialog.querySelector('[data-users-dialog-text]') : null;
    var meta = document.querySelector('meta[name="csrf-token"]');
    var csrfToken = meta ? meta.getAttribute('content') || '' : '';
    var url = root.dataset.url || '/api/users';
    var SVG_NS = 'http://www.w3.org/2000/svg';

    var ICONS = {
        lock: 'M7 11V8a5 5 0 0 1 10 0v3M6 11h12v9H6z',
        unlock: 'M7 11V8a5 5 0 0 1 9.5-2M6 11h12v9H6z',
        trash: 'M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13'
    };

    function text(name) {
        return root.dataset[name] || '';
    }

    function fill(template, email) {
        return template.replace('{email}', email);
    }

    function showStatus(message) {
        statusBox.textContent = message;
        statusBox.hidden = message === '';
    }

    function showError(message) {
        errorBox.textContent = message;
        errorBox.hidden = message === '';
    }

    function icon(name) {
        var svg = document.createElementNS(SVG_NS, 'svg');
        svg.setAttribute('viewBox', '0 0 24 24');
        svg.setAttribute('width', '18');
        svg.setAttribute('height', '18');
        svg.setAttribute('fill', 'none');
        svg.setAttribute('stroke', 'currentColor');
        svg.setAttribute('stroke-width', '2');
        svg.setAttribute('stroke-linecap', 'round');
        svg.setAttribute('stroke-linejoin', 'round');
        svg.setAttribute('aria-hidden', 'true');
        svg.setAttribute('focusable', 'false');
        var path = document.createElementNS(SVG_NS, 'path');
        path.setAttribute('d', ICONS[name]);
        svg.appendChild(path);
        return svg;
    }

    function iconButton(name, label, className) {
        var button = document.createElement('button');
        button.type = 'button';
        button.className = 'button button--secondary button--small ' + className;
        button.setAttribute('aria-label', label);
        button.appendChild(icon(name));
        return button;
    }

    function cell(content, className) {
        var td = document.createElement('td');
        if (className) {
            td.className = className;
        }
        if (typeof content === 'string') {
            td.textContent = content;
        } else if (content) {
            td.appendChild(content);
        }
        return td;
    }

    function roleLabel(role) {
        return text('role' + role.charAt(0).toUpperCase() + role.slice(1).toLowerCase()) || role;
    }

    function setBlockedView(row, blocked) {
        var user = row.userData;
        user.isBlocked = blocked;
        var badge = row.querySelector('[data-user-status]');
        badge.textContent = blocked ? text('labelBlocked') : text('labelActive');
        badge.className = 'status-label status-label--' + (blocked ? 'rejected' : 'active');
        var button = row.querySelector('[data-user-block]');
        button.setAttribute('aria-label', fill(blocked ? text('labelUnblock') : text('labelBlock'), user.email));
        button.replaceChildren(icon(blocked ? 'unlock' : 'lock'));
    }

    function renderRow(user) {
        var row = document.createElement('tr');
        row.userData = user;
        row.dataset.userId = String(user.id);

        var badge = document.createElement('span');
        badge.setAttribute('data-user-status', '');
        var actions = document.createElement('span');

        row.appendChild(cell(user.name, 'data-table__vehicle'));
        row.appendChild(cell(user.email, 'data-table__mono'));
        row.appendChild(cell(roleLabel(String(user.role))));
        row.appendChild(cell(badge));
        row.appendChild(cell(actions, 'data-table__actions'));

        var block = iconButton('lock', '', '');
        block.setAttribute('data-user-block', '');
        var remove = iconButton('trash', fill(text('labelDelete'), user.email), 'button--danger-outline');
        remove.setAttribute('data-user-delete', '');
        actions.appendChild(block);
        actions.appendChild(remove);

        setBlockedView(row, user.isBlocked === true);

        if (user.role === 'ADMIN') {
            [block, remove].forEach(function (button) {
                button.disabled = true;
                button.title = text('labelProtected');
            });
        }
        return row;
    }

    function updateEmptyState() {
        var empty = body.children.length === 0;
        table.hidden = empty;
        showStatus(empty ? text('msgEmpty') : '');
    }

    // Wspolne wywolanie fetch: zwraca {response, payload} albo rzuca przy bledzie sieci.
    async function request(target, options) {
        var response = await fetch(target, options);
        var payload = null;
        if (response.status !== 204) {
            try {
                payload = await response.json();
            } catch (parseError) {
                payload = null;
            }
        }
        return { response: response, payload: payload };
    }

    function errorMessage(result) {
        var error = result.payload && result.payload.error;
        return error && error.message ? String(error.message) : text('msgGeneric');
    }

    function mutationOptions(method, data) {
        var headers = { Accept: 'application/json', 'X-CSRF-Token': csrfToken };
        var options = { method: method, headers: headers };
        if (data !== undefined) {
            headers['Content-Type'] = 'application/json';
            options.body = JSON.stringify(data);
        }
        return options;
    }

    // Blokuje przyciski wiersza na czas zadania i obsluguje blad sieci i bledy API.
    async function runForRow(row, action) {
        var buttons = row.querySelectorAll('button');
        buttons.forEach(function (button) { button.disabled = true; });
        showError('');
        try {
            await action();
        } catch (networkError) {
            showError(text('msgNetwork'));
        } finally {
            buttons.forEach(function (button) { button.disabled = false; });
        }
    }

    function toggleBlock(row) {
        var user = row.userData;
        var next = !user.isBlocked;
        return runForRow(row, async function () {
            var result = await request('/api/users/' + user.id + '/block', mutationOptions('PATCH', { isBlocked: next }));
            if (result.response.status === 200 && result.payload && result.payload.data) {
                setBlockedView(row, result.payload.data.isBlocked === true);
                showStatus(result.payload.data.isBlocked === true ? text('msgBlockedOk') : text('msgUnblockedOk'));
            } else {
                showError(errorMessage(result));
            }
        });
    }

    function deleteUser(row, trigger) {
        var user = row.userData;
        return runForRow(row, async function () {
            var result = await request('/api/users/' + user.id, mutationOptions('DELETE'));
            if (result.response.status === 204) {
                row.remove();
                updateEmptyState();
                if (!body.children.length) {
                    return;
                }
                showStatus(text('msgDeletedOk'));
            } else {
                showError(errorMessage(result));
                trigger.focus();
            }
        });
    }

    function confirmDelete(row, trigger) {
        if (!dialog || typeof dialog.showModal !== 'function') {
            return;
        }
        dialogText.textContent = fill(text('confirmText'), row.userData.email);
        dialog.returnValue = '';
        dialog.addEventListener('close', function onClose() {
            dialog.removeEventListener('close', onClose);
            if (dialog.returnValue === 'confirm') {
                deleteUser(row, trigger);
            } else {
                trigger.focus();
            }
        });
        dialog.showModal();
    }

    body.addEventListener('click', function (event) {
        var button = event.target.closest('button');
        if (!button || button.disabled) {
            return;
        }
        var row = button.closest('tr');
        if (button.hasAttribute('data-user-block')) {
            toggleBlock(row);
        } else if (button.hasAttribute('data-user-delete')) {
            confirmDelete(row, button);
        }
    });

    async function load() {
        showStatus(text('msgLoading'));
        showError('');
        root.setAttribute('aria-busy', 'true');
        try {
            var result = await request(url, { headers: { Accept: 'application/json' } });
            if (result.response.status === 200 && result.payload && Array.isArray(result.payload.data)) {
                result.payload.data.forEach(function (user) { body.appendChild(renderRow(user)); });
                updateEmptyState();
            } else {
                showStatus('');
                showError(errorMessage(result));
            }
        } catch (networkError) {
            showStatus('');
            showError(text('msgNetwork'));
        } finally {
            root.removeAttribute('aria-busy');
        }
    }

    load();
})();
