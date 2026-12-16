(() => {
    const table = document.querySelector('.admin-order-workflow-table');
    const body = document.querySelector('#adminOrdersBody');
    const liveStatus = document.querySelector('#admin-orders-live-status');
    if (!table || !body) return;

    const pesoFmt = new Intl.NumberFormat('en-PH', {minimumFractionDigits: 2, maximumFractionDigits: 2});

    function updatePricePreview(input) {
        const row = input.closest('tr');
        if (!row) return;
        const unitPrice = Number(row.dataset.unitPrice || 0);
        const divisor = Number(row.dataset.divisor || 1);
        const addonTotal = Number(row.dataset.addonTotal || 0);
        const amount = row.querySelector('.order-price-amount');
        const sub = row.querySelector('.order-price-sub');
        const formula = row.querySelector('.order-price-formula');
        if (!amount) return;

        const weight = Number(input.value);
        if (!input.value.trim() || !Number.isFinite(weight) || weight <= 0) {
            amount.textContent = row.dataset.priceConfirmed === '1' && row.dataset.initialPrice
                ? `₱${pesoFmt.format(Number(row.dataset.initialPrice))}`
                : (row.dataset.initialPrice ? `₱${pesoFmt.format(Number(row.dataset.initialPrice))}` : 'Pending');
            if (sub) sub.textContent = row.dataset.defaultSub || 'Pending';
            if (formula) { formula.textContent = ''; formula.classList.add('d-none'); }
            return;
        }

        const serviceSubtotal = Math.round((divisor > 1 ? Math.ceil(weight / divisor) * unitPrice : weight * unitPrice) * 100) / 100;
        const total = Math.round((serviceSubtotal + addonTotal) * 100) / 100;
        amount.className = 'fw-semibold order-price-amount';
        amount.textContent = `₱${pesoFmt.format(total)}`;
        if (sub) { sub.textContent = row.dataset.priceConfirmed === '1' ? 'Confirmed (Preview)' : (row.dataset.defaultSub || 'Pending'); sub.classList.remove('d-none'); }
        if (formula) { formula.textContent = `Svc ₱${pesoFmt.format(serviceSubtotal)} + Add-ons ₱${pesoFmt.format(addonTotal)}`; formula.classList.remove('d-none'); }
    }

    table.addEventListener('input', event => {
        if (event.target.matches('.order-weight-input')) updatePricePreview(event.target);
    });
    table.addEventListener('change', event => {
        if (event.target.matches('.order-weight-input')) updatePricePreview(event.target);
    });

    async function refreshOrders() {
        try {
            const response = await fetch(window.location.href, {
                cache: 'no-store',
                credentials: 'same-origin',
                headers: {Accept: 'text/html', 'X-Requested-With': 'XMLHttpRequest'}
            });
            if (!response.ok) throw new Error('Order refresh failed');
            const markup = await response.text();
            const nextDocument = new DOMParser().parseFromString(markup, 'text/html');
            const nextBody = nextDocument.querySelector('#adminOrdersBody');
            if (!nextBody) throw new Error('Order list was not found');

            const focusedRow = document.activeElement?.closest('#adminOrdersBody tr');
            if (!focusedRow && body.innerHTML !== nextBody.innerHTML) {
                body.innerHTML = nextBody.innerHTML;
            }
            if (liveStatus) liveStatus.textContent = `Updated ${new Date().toLocaleTimeString([], {hour:'numeric',minute:'2-digit'})} · refreshes every second.`;
        } catch (_) {
            if (liveStatus) liveStatus.textContent = 'Could not refresh orders. Showing the last successful update.';
        } finally {
            window.setTimeout(refreshOrders, 1000);
        }
    }

    window.setTimeout(refreshOrders, 1000);
})();
