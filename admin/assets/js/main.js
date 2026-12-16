(() => {
    const root = document.documentElement;
    const themeButton = document.querySelector('#themeToggle');
    const menuButton = document.querySelector('#mobileMenuButton');
    const periodSelect = document.querySelector('#salesPeriod');
    const reportPeriod = document.querySelector('#reportPeriod');
    const machineDialog = document.querySelector('#machineDialog');
    const serviceDialog = document.querySelector('#serviceDialog');
    const addonDialog = document.querySelector('#addonDialog');
    const savedTheme = localStorage.getItem('lavadera-admin-theme');
    if (savedTheme === 'dark' || savedTheme === 'light') root.dataset.theme = savedTheme;
    const setThemeLabel = () => themeButton.setAttribute('aria-label', root.dataset.theme === 'dark' ? 'Switch to light mode' : 'Switch to dark mode');
    setThemeLabel();
    themeButton.addEventListener('click', () => { root.dataset.theme = root.dataset.theme === 'dark' ? 'light' : 'dark'; localStorage.setItem('lavadera-admin-theme', root.dataset.theme); setThemeLabel(); });
    menuButton.addEventListener('click', () => { const open = document.body.classList.toggle('sidebar-open'); menuButton.setAttribute('aria-expanded', String(open)); });
    periodSelect?.addEventListener('change', () => { const url = new URL(window.location.href); url.searchParams.set('period', periodSelect.value); window.location.assign(url.toString()); });
    reportPeriod?.addEventListener('change', () => { const url = new URL(window.location.href); url.searchParams.set('period', reportPeriod.value); window.location.assign(url.toString()); });
    if (machineDialog) {
        const machineForm = machineDialog.querySelector('form');
        const machineId = document.querySelector('#machineId');
        const machineName = document.querySelector('#machineName');
        const machineStatus = document.querySelector('#machineInitialStatus');
        const machineTitle = document.querySelector('#machineDialogTitle');
        document.querySelector('#addMachineButton')?.addEventListener('click', () => { machineForm.reset(); machineId.value=''; machineTitle.textContent='Add New Washer / Dryer'; machineDialog.showModal(); });
        document.addEventListener('click', event => {
            const button=event.target.closest('.edit-machine'); if(!button)return;
            machineId.value=button.dataset.id;machineName.value=button.dataset.name;machineStatus.value=button.dataset.status;machineTitle.textContent='Edit Washer / Dryer';machineDialog.showModal();
        });
        document.querySelector('#closeMachineDialog').addEventListener('click', () => machineDialog.close());
        machineDialog.addEventListener('click', event => { if (event.target === machineDialog) machineDialog.close(); });
    }
    const machineStatusBoard = document.querySelector('#machine-status-board');
    const machineStatusUpdate = document.querySelector('#machine-status-update');
    if (machineStatusBoard) {
        const refreshMachineStatuses = async () => {
            try {
                const response = await fetch(machineStatusBoard.dataset.statusUrl, {
                    cache: 'no-store',
                    headers: { Accept: 'application/json' }
                });
                if (!response.ok) throw new Error('Machine status request failed');
                const machines = await response.json();
                if (!Array.isArray(machines)) throw new Error('Machine status response was invalid');

                machines.forEach(machine => {
                    const card = [...machineStatusBoard.querySelectorAll('[data-machine-id]')]
                        .find(item => item.dataset.machineId === String(machine.machine_id));
                    const select = card?.querySelector('.machine-status-select');
                    const cycleTarget = card?.querySelector('[data-cycle-target-status]');
                    const cycleButton = card?.querySelector('[data-cycle-test-button]');
                    const reservationCount = card?.querySelector('[data-reservation-count]');
                    if (reservationCount) {
                        const count = Number(machine.reservation_count || 0);
                        reservationCount.textContent = `${count} reservation${count === 1 ? '' : 's'} in queue`;
                    }
                    if (cycleTarget && cycleButton) {
                        const canTest = machine.status === 'Available' || machine.status === 'In Use';
                        const starting = machine.status === 'Available';
                        cycleTarget.value = starting ? 'In Use' : 'Available';
                        cycleButton.hidden = !canTest;
                        cycleButton.textContent = starting ? 'Start cycle' : 'End cycle';
                        cycleButton.classList.toggle('is-start', starting);
                        cycleButton.classList.toggle('is-end', !starting);
                    }
                    const cycleAlert = card?.querySelector('.machine-cycle-alert');
                    if (cycleAlert) {
                        const finished = Boolean(machine.cycle_finished_at);
                        cycleAlert.querySelector('[data-cycle-message]').textContent = finished ? 'Cycle may have finished — check the machine.' : 'No cycle completion alert.';
                        cycleAlert.querySelector('[data-cycle-ack]').disabled = !finished;
                        cycleAlert.classList.toggle('is-finished', finished);
                    }
                    const sensorStatus = card?.querySelector('[data-sensor-status]');
                    if (sensorStatus) {
                        const connection = machine.sensor_connection;
                        const activity = Number(machine.sensor_vibration_active) === 1 ? ' · Vibration detected' : ' · No vibration';
                        sensorStatus.textContent = connection ? `Sensor: ${connection}${connection === 'Online' ? activity : ''}` : 'Sensor: not connected';
                        sensorStatus.classList.toggle('is-online', connection === 'Online');
                        sensorStatus.classList.toggle('is-offline', connection === 'Offline');
                    }
                    if (select && document.activeElement !== select
                        && [...select.options].some(option => option.value === machine.status)) {
                        select.value = machine.status;
                    }
                });
                machineStatusUpdate.textContent = `Updated ${new Date().toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' })} · refreshes every second.`;
            } catch (error) {
                console.error('Machine status refresh failed:', error);
                machineStatusUpdate.textContent = 'Could not refresh machine status. Showing the last successful update.';
            } finally {
                window.setTimeout(refreshMachineStatuses, 1000);
            }
        };
        refreshMachineStatuses();
    }
    document.querySelectorAll('.sidebar-menu a').forEach(link => link.addEventListener('click', () => document.body.classList.remove('sidebar-open')));
    const customerDialog = document.querySelector('#customerEditDialog');
    if (customerDialog) {
        const closeDialog = () => customerDialog.close();
        document.querySelectorAll('.edit-customer').forEach(button => button.addEventListener('click', () => {
            if (!button.dataset.userId) return;
            document.querySelector('#editCustomerId').value = button.dataset.userId;
            document.querySelector('#editCustomerName').value = button.dataset.name || '';
            document.querySelector('#editCustomerEmail').value = button.dataset.email || '';
            document.querySelector('#editCustomerPhone').value = button.dataset.phone || '';
            customerDialog.showModal();
        }));
        document.querySelector('#closeCustomerDialog').addEventListener('click', closeDialog);
        document.querySelector('#cancelCustomerEdit').addEventListener('click', closeDialog);
        customerDialog.addEventListener('click', event => { if (event.target === customerDialog) closeDialog(); });
    }
    if (serviceDialog) {
        const form = serviceDialog.querySelector('form');
        const open = service => {
            form.reset();
            document.querySelector('#serviceId').value = service?.id || '';
            document.querySelector('#serviceName').value = service?.name || '';
            document.querySelector('#serviceDescription').value = service?.description || '';
            document.querySelector('#serviceCategory').value = service?.category || '';
            document.querySelector('#servicePrice').value = service?.price || '';
            document.querySelector('#serviceUnit').value = service?.unit || 'per_7kg';
            document.querySelector('#serviceActive').checked = service ? service.active === '1' : true;
            document.querySelector('#serviceEstimated').value = service?.estimated || '';
            document.querySelector('#serviceDialogTitle').textContent = service ? 'Edit Service' : 'Add New Service';
            serviceDialog.showModal();
        };
        document.querySelector('#addServiceButton').addEventListener('click', () => open(null));
        document.querySelectorAll('.edit-service').forEach(button => button.addEventListener('click', () => open(button.dataset)));
        const close = () => serviceDialog.close();
        document.querySelector('#closeServiceDialog').addEventListener('click', close);
        document.querySelector('#cancelServiceEdit').addEventListener('click', close);
        serviceDialog.addEventListener('click', event => { if (event.target === serviceDialog) close(); });
    }
    if (addonDialog) {
        const close = () => addonDialog.close();
        const addonForm = addonDialog.querySelector('form');
        const openAddon = addon => {
            addonForm.reset();
            document.querySelector('#addonId').value = addon?.id || '';
            document.querySelector('#addonName').value = addon?.name || '';
            document.querySelector('#addonPrice').value = addon?.price || '';
            document.querySelector('#addonActive').checked = addon ? addon.active === '1' : true;
            document.querySelector('#addonDialogTitle').textContent = addon ? 'Edit Add-on' : 'Add Add-on';
            document.querySelector('#saveAddonButton').textContent = addon ? 'Save changes' : 'Save add-on';
            addonDialog.showModal();
        };
        document.querySelector('#addAddonButton').addEventListener('click', () => openAddon(null));
        document.querySelectorAll('.edit-addon').forEach(button => button.addEventListener('click', () => openAddon(button.dataset)));
        document.querySelector('#closeAddonDialog').addEventListener('click', close);
        document.querySelector('#cancelAddonDialog').addEventListener('click', close);
        addonDialog.addEventListener('click', event => { if (event.target === addonDialog) close(); });
    }
})();
