document.documentElement.classList.add('home-js-enabled');

const homeNavigation = document.querySelector('#homeNavigation');

if (homeNavigation && window.bootstrap) {
    homeNavigation.querySelectorAll('a[href^="#"]').forEach((link) => {
        link.addEventListener('click', () => {
            if (homeNavigation.classList.contains('show')) {
                window.bootstrap.Collapse.getOrCreateInstance(homeNavigation).hide();
            }
        });
    });
}

const serviceList = document.querySelector('#services-list');
const addonList = document.querySelector('#service-addons-list');
const phpCurrency = new Intl.NumberFormat('en-PH', {
    style: 'currency',
    currency: 'PHP',
    minimumFractionDigits: 2,
});

function showCatalogMessage(container, message, isError = false) {
    const paragraph = document.createElement('p');
    paragraph.className = `home-catalog-status${isError ? ' is-error' : ''}`;
    paragraph.textContent = message;
    container.replaceChildren(paragraph);
}

async function loadServices() {
    if (!serviceList) return;

    try {
        const response = await fetch(serviceList.dataset.url, { headers: { Accept: 'application/json' } });
        if (!response.ok) throw new Error('Services request failed');

        const services = await response.json();
        if (!Array.isArray(services) || services.length === 0) {
            showCatalogMessage(serviceList, 'No services are listed right now. Please check back soon.');
            return;
        }

        const fragment = document.createDocumentFragment();
        const categoryLabels = {
            clothes_pillowcases: 'Clothes & pillowcases',
            blankets_comforters_bedcovers: 'Blankets & bedcovers',
        };
        const unitLabels = { per_7kg: 'per 7 kg', per_5kg: 'per 5 kg', per_kg: 'per kg' };

        services.forEach((service) => {
            const column = document.createElement('div');
            column.className = 'col-md-6 col-xl-4';

            const card = document.createElement('article');
            card.className = 'home-service-card home-catalog-card home-service-card-featured';

            const icon = document.createElement('span');
            icon.className = 'home-service-icon service-icon-white';
            icon.setAttribute('aria-hidden', 'true');
            icon.innerHTML = '<i class="bi bi-water"></i>';

            const category = document.createElement('span');
            category.className = 'home-service-number';
            category.textContent = categoryLabels[service.laundry_category] || 'Laundry service';

            const name = document.createElement('h3');
            name.textContent = service.service_name || 'Laundry service';

            const description = document.createElement('p');
            description.className = 'home-catalog-description';
            description.textContent = service.description || 'Carefully handled by the Lavadera team.';

            const price = document.createElement('div');
            price.className = 'home-catalog-price';
            const amount = document.createElement('strong');
            amount.textContent = phpCurrency.format(Number(service.price) || 0);
            const unit = document.createElement('span');
            unit.textContent = unitLabels[service.pricing_unit] || '';
            price.append(amount, unit);

            card.append(icon, category, name, description, price);
            column.append(card);
            fragment.append(column);
        });

        serviceList.replaceChildren(fragment);
    } catch (error) {
        showCatalogMessage(serviceList, 'Sorry, we couldn’t show the services right now. Please try again later.', true);
    }
}

async function loadServiceAddons() {
    if (!addonList) return;

    try {
        const response = await fetch(addonList.dataset.url, { headers: { Accept: 'application/json' } });
        if (!response.ok) throw new Error('Add-ons request failed');

        const addons = await response.json();
        if (!Array.isArray(addons) || addons.length === 0) {
            showCatalogMessage(addonList, 'No extras are listed right now.');
            return;
        }

        const fragment = document.createDocumentFragment();
        addons.forEach((addon) => {
            const item = document.createElement('article');
            item.className = 'home-addon-item';

            const name = document.createElement('h4');
            name.textContent = addon.addon_name || 'Laundry add-on';

            const price = document.createElement('span');
            price.textContent = phpCurrency.format(Number(addon.price) || 0);

            item.append(name, price);
            fragment.append(item);
        });

        addonList.replaceChildren(fragment);
    } catch (error) {
        showCatalogMessage(addonList, 'Sorry, we couldn’t show the extras right now. Please try again later.', true);
    }
}

loadServices();
loadServiceAddons();

const machineGrid = document.querySelector('#machine-availability-grid');
const availabilityCount = document.querySelector('#availability-count');
const availabilityUpdated = document.querySelector('#availability-updated');
const availabilityMessage = document.querySelector('#availability-message');
let hasMachineSnapshot = Boolean(machineGrid && machineGrid.dataset.hasSnapshot === 'true');

function machineStatus(status) {
    const normalized = String(status || '').trim().toLowerCase().replace(/[_-]+/g, ' ');
    const statuses = {
        available: { label: 'Available', className: 'is-available' },
        idle: { label: 'Available', className: 'is-available' },
        'in use': { label: 'In use', className: 'is-in-use' },
        occupied: { label: 'In use', className: 'is-in-use' },
        running: { label: 'In use', className: 'is-in-use' },
        maintenance: { label: 'Maintenance', className: 'is-maintenance' },
        offline: { label: 'Offline', className: 'is-offline' },
        error: { label: 'Offline', className: 'is-offline' },
    };
    return statuses[normalized] || { label: 'Status unknown', className: 'is-unknown' };
}

function machinePictureUrl(picture) {
    const baseUrl = machineGrid.dataset.imageBase;
    const fallback = new URL('img/machine.png', baseUrl);
    const relativePath = String(picture || 'img/machine.png').replace(/^\/+/, '');

    try {
        const imageUrl = new URL(relativePath, baseUrl);
        return imageUrl.origin === fallback.origin ? imageUrl.href : fallback.href;
    } catch (error) {
        return fallback.href;
    }
}

function renderMachines(machines) {
    const fragment = document.createDocumentFragment();
    let available = 0;

    machines.forEach((machine) => {
        const state = machineStatus(machine.status);
        if (state.className === 'is-available') available += 1;

        const card = document.createElement('article');
        card.className = 'availability-card';

        const pictureWrap = document.createElement('div');
        pictureWrap.className = 'availability-picture-wrap';
        const image = document.createElement('img');
        image.className = 'availability-picture';
        image.src = machinePictureUrl(machine.picture);
        image.alt = '';
        image.loading = 'lazy';
        const status = document.createElement('span');
        status.className = `availability-status ${state.className}`;
        const statusDot = document.createElement('i');
        statusDot.setAttribute('aria-hidden', 'true');
        status.append(statusDot, document.createTextNode(state.label));
        pictureWrap.append(image, status);

        const copy = document.createElement('div');
        copy.className = 'availability-card-copy';
        const unit = document.createElement('p');
        unit.className = 'availability-unit';
        unit.textContent = `MACHINE ${String(machine.machine_id).padStart(2, '0')}`;
        const name = document.createElement('h3');
        name.textContent = machine.machine_name || `Machine ${String(machine.machine_id).padStart(2, '0')}`;
        const type = document.createElement('p');
        type.className = 'availability-type';
        type.textContent = 'Washer / Dryer';
        copy.append(unit, name, type);
        const reservations = Number(machine.reservation_count || 0);
        if (reservations > 0) {
            const reserved = document.createElement('p');
            reserved.className = 'availability-type';
            reserved.textContent = `${reservations} reservation${reservations === 1 ? '' : 's'} in queue`;
            copy.append(reserved);
        }
        card.append(pictureWrap, copy);
        fragment.append(card);
    });

    machineGrid.replaceChildren(fragment);
    availabilityCount.textContent = `${available} of ${machines.length} available`;
}

async function refreshMachineAvailability() {
    if (!machineGrid) return;

    try {
        const response = await fetch(machineGrid.dataset.url, {
            cache: 'no-store',
            headers: { Accept: 'application/json' },
        });
        if (!response.ok) throw new Error('Machine status request failed');

        const machines = await response.json();
        if (!Array.isArray(machines)) throw new Error('Machine status response was invalid');

        renderMachines(machines);
        hasMachineSnapshot = true;
        availabilityUpdated.textContent = `Updated ${new Date().toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' })}`;
        availabilityMessage.textContent = 'Availability reflects the latest machine sensor and shop status.';
        availabilityMessage.classList.remove('is-error');
    } catch (error) {
        if (!hasMachineSnapshot) {
            showCatalogMessage(machineGrid, 'Machine status is temporarily unavailable. Please try again shortly.', true);
            availabilityCount.textContent = 'Status unavailable';
        }
        availabilityMessage.textContent = hasMachineSnapshot
            ? 'Could not refresh machine statuses. Showing the last successful update.'
            : 'Unable to connect to the machine status service.';
        availabilityMessage.classList.add('is-error');
    } finally {
        window.setTimeout(refreshMachineAvailability, 1000);
    }
}

refreshMachineAvailability();
