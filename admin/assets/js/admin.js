// assets/js/admin.js
document.addEventListener("DOMContentLoaded", function () {
    const confirmDialog = document.getElementById('changeConfirmDialog');
    const confirmMessage = document.getElementById('changeConfirmMessage');
    let pendingForm = null;
    document.querySelectorAll('form[data-confirm]').forEach(form => form.addEventListener('submit', event => {
        if (form.dataset.confirmed === '1') { delete form.dataset.confirmed; return; }
        event.preventDefault();
        pendingForm = form;
        if (confirmMessage) confirmMessage.textContent = form.dataset.confirm || 'Apply this change?';
        confirmDialog?.showModal();
    }));
    document.getElementById('confirmChangeButton')?.addEventListener('click', event => {
        event.preventDefault();
        if (!pendingForm) return;
        const form = pendingForm;
        pendingForm = null;
        confirmDialog?.close();
        form.dataset.confirmed = '1';
        form.requestSubmit();
    });
    // Sidebar toggle para sa mobile view
    const sidebarToggle = document.getElementById('sidebarToggle');
    const sidebarNav = document.getElementById('sidebarNav');

    if (sidebarToggle && sidebarNav) {
        sidebarToggle.addEventListener('click', function () {
            sidebarNav.classList.toggle('show');
        });
    }

    // Show/Hide Password Toggle Logic
    const passwordToggles = document.querySelectorAll('[data-password-toggle]');
    passwordToggles.forEach(function (button) {
        button.addEventListener('click', function () {
            const targetId = button.getAttribute('aria-controls');
            const passwordInput = targetId ? document.getElementById(targetId) : null;
            const icon = button.querySelector('.password-icon');
            if (!passwordInput) return;

            if (passwordInput.type === 'password') {
                passwordInput.type = 'text';
                icon?.classList.remove('bi-eye');
                icon?.classList.add('bi-eye-slash');
                button.setAttribute('aria-pressed', 'true');
                button.setAttribute('aria-label', 'Hide password');
            } else {
                passwordInput.type = 'password';
                icon?.classList.remove('bi-eye-slash');
                icon?.classList.add('bi-eye');
                button.setAttribute('aria-pressed', 'false');
                button.setAttribute('aria-label', 'Show password');
            }
        });
    });

    // Customer Edit Dialog Logic (Event Delegation)
    const dialog = document.getElementById('customerDialog');
    if (dialog) {
        const idInput = document.getElementById('customerId');
        const nameInput = document.getElementById('customerName');
        const emailInput = document.getElementById('customerEmail');
        const phoneInput = document.getElementById('customerPhone');
        const activeCheckbox = document.getElementById('customerActive');
        const closeBtn = document.getElementById('closeCustomerDialog');
        const cancelBtn = document.getElementById('cancelCustomerEdit');

        function openCustomerDialog(btn) {
            if (idInput) idInput.value = btn.dataset.id || '';
            if (nameInput) nameInput.value = btn.dataset.name || '';
            if (emailInput) emailInput.value = btn.dataset.email || '';
            if (phoneInput) phoneInput.value = btn.dataset.phone || '';
            if (activeCheckbox) activeCheckbox.checked = btn.dataset.active === '1';

            try {
                if (typeof dialog.showModal === 'function') {
                    dialog.showModal();
                } else {
                    dialog.setAttribute('open', '');
                }
            } catch (e) {
                dialog.setAttribute('open', '');
            }
        }

        function closeCustomerDialog() {
            try {
                if (typeof dialog.close === 'function' && dialog.open) {
                    dialog.close();
                } else {
                    dialog.removeAttribute('open');
                }
            } catch (e) {
                dialog.removeAttribute('open');
            }
        }

        document.addEventListener('click', function (event) {
            const editBtn = event.target.closest('.edit-customer[data-id]');
            if (editBtn) {
                event.preventDefault();
                openCustomerDialog(editBtn);
            }
        });

        closeBtn?.addEventListener('click', closeCustomerDialog);
        cancelBtn?.addEventListener('click', closeCustomerDialog);
    }
});
