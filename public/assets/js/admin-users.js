(function () {
    'use strict';
    document.querySelectorAll('.inline-delete-form').forEach(function (form) {
        form.addEventListener('submit', function (e) {
            var msg = form.getAttribute('data-confirm') || 'Confirmer la suppression ?';
            e.preventDefault();
            window.confirmModal({
                title: 'Supprimer ce compte ?',
                message: msg,
                confirmLabel: 'Supprimer',
                onConfirm: function () { form.submit(); } // submit() ne redéclenche pas cet écouteur
            });
        });
    });
})();
