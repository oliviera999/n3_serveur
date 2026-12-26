/**
 * Dialogue accessible unique du site (remplace les boîtes de dialogue du navigateur).
 *
 *   confirmModal({ title, message, confirmLabel, danger, onConfirm }) → Promise<boolean>
 *   alertModal(message, title)                                        → Promise<void>
 *
 * `danger: false` : bouton vert au lieu de rouge, pour une action sans perte.
 */
(function() {
    'use strict';

    var overlay = null;
    var previousFocus = null;
    var settle = null; // résout la promesse du dialogue ouvert

    function getOrCreateOverlay() {
        if (overlay) return overlay;

        overlay = document.createElement('div');
        overlay.className = 'confirm-modal-overlay';
        overlay.setAttribute('role', 'alertdialog');
        overlay.setAttribute('aria-modal', 'true');
        overlay.setAttribute('aria-labelledby', 'confirm-modal-title');
        overlay.setAttribute('aria-describedby', 'confirm-modal-message');
        overlay.innerHTML =
            '<div class="confirm-modal">' +
                '<h3 id="confirm-modal-title"></h3>' +
                '<p id="confirm-modal-message"></p>' +
                '<div class="confirm-modal-actions">' +
                    '<button type="button" class="confirm-modal-cancel">Annuler</button>' +
                    '<button type="button" class="confirm-modal-confirm">Confirmer</button>' +
                '</div>' +
            '</div>';

        document.body.appendChild(overlay);

        overlay.querySelector('.confirm-modal-cancel').addEventListener('click', function() { close(false); });
        overlay.querySelector('.confirm-modal-confirm').addEventListener('click', function() { close(true); });
        overlay.addEventListener('click', function(e) {
            if (e.target === overlay) close(false);
        });
        document.addEventListener('keydown', function(e) {
            if (!overlay.classList.contains('is-visible')) return;
            if (e.key === 'Escape') close(false);
            else if (e.key === 'Tab') trapFocus(e);
        });

        return overlay;
    }

    function trapFocus(e) {
        var buttons = Array.prototype.filter.call(overlay.querySelectorAll('button'), function(b) { return !b.hidden; });
        var first = buttons[0];
        var last = buttons[buttons.length - 1];
        if (e.shiftKey && document.activeElement === first) {
            e.preventDefault();
            last.focus();
        } else if (!e.shiftKey && document.activeElement === last) {
            e.preventDefault();
            first.focus();
        }
    }

    function close(accepted) {
        overlay.classList.remove('is-visible');
        if (previousFocus && previousFocus.focus) previousFocus.focus();
        previousFocus = null;
        var done = settle;
        settle = null;
        if (done) done(accepted);
    }

    function open(options) {
        var el = getOrCreateOverlay();
        if (settle) close(false); // un dialogue déjà ouvert est annulé, jamais accepté

        el.querySelector('#confirm-modal-title').textContent = options.title;
        el.querySelector('#confirm-modal-message').textContent = options.message;
        el.querySelector('.confirm-modal-cancel').hidden = !!options.alert;
        var confirmBtn = el.querySelector('.confirm-modal-confirm');
        confirmBtn.textContent = options.confirmLabel;
        confirmBtn.classList.toggle('is-safe', !options.danger);

        previousFocus = document.activeElement;
        el.classList.add('is-visible');
        confirmBtn.focus();

        return new Promise(function(resolve) { settle = resolve; });
    }

    window.confirmModal = function(options) {
        return open({
            title: options.title || 'Confirmer',
            message: options.message || 'Êtes-vous sûr ?',
            confirmLabel: options.confirmLabel || 'Confirmer',
            danger: options.danger !== false
        }).then(function(accepted) {
            if (accepted && options.onConfirm) options.onConfirm();
            return accepted;
        });
    };

    window.alertModal = function(message, title) {
        return open({ title: title || 'Information', message: message, confirmLabel: 'Fermer', danger: false, alert: true })
            .then(function() {});
    };
})();
