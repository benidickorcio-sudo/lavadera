const machineGrid = document.querySelector('#customer-machine-grid');
const machineMessage = document.querySelector('#customer-machine-message');
const bookingForm = document.querySelector('#booking-form');
const bookingModalElement = document.querySelector('#serviceBookingModal');
const bookingResult = document.querySelector('#booking-result');
const servicesContainer = document.querySelector('#booking-services');
const addonsContainer = document.querySelector('#booking-addons');
const queuePreview = document.querySelector('#booking-queue-preview');
const deliveryAddressField = document.querySelector('#delivery-address-field');
const deliveryParts = ['#delivery-barangay','#delivery-street','#delivery-house','#delivery-landmark'].map(selector=>document.querySelector(selector));
const bookingReview = document.querySelector('#booking-review');
const successMessage = document.querySelector('#booking-success-message');
const nextButton = document.querySelector('#booking-next');
const backButton = document.querySelector('#booking-back');
const submitButton = document.querySelector('#booking-submit');
const bookingActions = document.querySelector('[data-booking-actions]');
const bookingSteps = [...document.querySelectorAll('.booking-step')];
const bookingModal = window.bootstrap.Modal.getOrCreateInstance(bookingModalElement);

function path(url) { const parsed = new URL(url, window.location.href); return `${parsed.pathname}${parsed.search}`; }
const api = { machines:path(machineGrid.dataset.url), services:path(machineGrid.dataset.services), addons:path(machineGrid.dataset.addons), preview:path(machineGrid.dataset.preview), book:path(machineGrid.dataset.book) };
let currentStep = 1;
let services = [];
let addons = [];
let selectedServiceId = '';
const isMachinesPage = Boolean(document.querySelector('#machine-status'));
let servicePrices = {};

function escapeHtml(value) { const node = document.createElement('span'); node.textContent = String(value ?? ''); return node.innerHTML; }
function machineState(value) {
    const key = String(value || '').trim().toLowerCase().replace(/[_-]+/g, ' ');
    const states = {available:['Available','is-available'],'in use':['In use','is-in-use'],occupied:['In use','is-in-use'],running:['In use','is-in-use'],busy:['In use','is-in-use'],maintenance:['Maintenance','is-maintenance'],offline:['Offline','is-offline'],error:['Offline','is-offline']};
    return states[key] || ['Status unknown','is-unknown'];
}
function machinePhoto(picture) {
    const base=machineGrid.dataset.imageBase;const fallback=new URL('img/machine.png',base);
    try{const image=new URL(String(picture||'img/machine.png').replace(/^\/+/,''),base);return image.origin===fallback.origin?image.href:fallback.href;}catch{return fallback.href;}
}
function renderMachines(machines) {
    if(!machines.length){machineGrid.innerHTML='<p class="customer-machine-message">No machines have been registered yet.</p>';return;}
    const fragment=document.createDocumentFragment();
    machines.forEach(machine=>{const [label,className]=machineState(machine.status);const card=document.createElement('article');card.className='customer-machine-item';const image=document.createElement('img');image.className='customer-machine-picture';image.src=machinePhoto(machine.picture);image.alt='';image.loading='lazy';const details=document.createElement('div');details.className='customer-machine-details';const name=document.createElement('strong');name.textContent=machine.machine_name||`Machine ${machine.machine_id}`;const type=document.createElement('span');type.className='customer-machine-type';type.textContent=machine.machine_type||'Laundry machine';const status=document.createElement('span');status.className=`customer-machine-pill ${className}`;const dot=document.createElement('i');dot.setAttribute('aria-hidden','true');status.append(dot,document.createTextNode(label));details.append(name,type,status);const reservations=Number(machine.reservation_count||0);if(reservations){const reserveLabel=document.createElement('small');reserveLabel.className='customer-machine-type';reserveLabel.textContent=`${reservations} reservation${reservations===1?'':'s'} in queue`;details.append(reserveLabel);}card.append(image,details);fragment.append(card);});
    machineGrid.replaceChildren(fragment);
}
async function refreshMachines(){
    try{const response=await fetch(api.machines,{cache:'no-store',headers:{Accept:'application/json'}});if(!response.ok)throw new Error();const machines=await response.json();if(!Array.isArray(machines))throw new Error();renderMachines(machines);if(machineMessage)machineMessage.textContent='Availability reflects the latest machine sensor and shop status.';}
    catch{}
    finally{if(isMachinesPage)window.setTimeout(refreshMachines,1000);}
}

function money(value){return `₱${Number(value||0).toFixed(2)}`;}
function renderServices(){
    servicesContainer.replaceChildren();
    if(!services.length){servicesContainer.innerHTML='<p class="text-body-secondary">No services are available right now.</p>';return;}
    services.forEach(service=>{const button=document.createElement('button');button.type='button';button.className='booking-service-card';button.dataset.serviceId=service.service_id;button.setAttribute('aria-pressed','false');const unit={per_kg:'per kg',per_5kg:'per 5 kg',per_7kg:'per 7 kg'}[service.pricing_unit]||service.pricing_unit;const duration=Number(service.estimated_time_minutes)>0?`<span class="booking-service-description">Estimated service time: ${Number(service.estimated_time_minutes)} minutes</span>`:'';button.innerHTML=`<span class="booking-service-check" aria-hidden="true"></span><strong>${escapeHtml(service.service_name)}</strong><span class="booking-service-description">${escapeHtml(service.description||'')}</span>${duration}<span class="booking-service-price">${money(service.price)} <small>${escapeHtml(unit)}</small></span>`;const pricingUnit = service.pricing_unit||'per kg'; let ratePerKg; if(pricingUnit=== 'per kg'){ ratePerKg = service.price; } else if(pricingUnit.includes('per 5')){ ratePerKg = service.price / 5; } else if(pricingUnit.includes('per 7')){ ratePerKg = service.price / 7; } else { ratePerKg = service.price; } servicePrices[String(service.service_id)] = { price: service.price, unit: service.pricing_unit, rate_per_kg: ratePerKg };servicesContainer.append(button);});
}
function renderAddons(){
    addonsContainer.replaceChildren();
    if(!addons.length){addonsContainer.innerHTML='<p class="text-body-secondary">No add-ons are available.</p>';return;}
    addons.forEach(addon=>{const label=document.createElement('label');label.className='booking-addon-card';label.innerHTML=`<input type="checkbox" name="addon_ids[]" value="${Number(addon.addon_id)}"><span><strong>${escapeHtml(addon.addon_name)}</strong><small>${money(addon.price)}</small></span>`;addonsContainer.append(label);});
}
function selectedService(){return services.find(service=>String(service.service_id)===selectedServiceId);}
function selectedAddons(){const ids=new Set([...addonsContainer.querySelectorAll('input:checked')].map(input=>Number(input.value)));return addons.filter(addon=>ids.has(Number(addon.addon_id)));}
function computeServicePrice(){const service=selectedService();if(!service||!servicePrices[String(service.service_id)]){bookingReview.innerHTML='<p class="text-danger">Service price could not be computed.</p>';return 0;}const weightInput=document.querySelector('#sched-weight');const weight=parseFloat(weightInput?.value||'0')||0;const rate=servicePrices[String(service.service_id)].rate_per_kg;const basePrice=Number(rate*weight).toFixed(2);const addons=selectedAddons();let addonTotal=0;addons.forEach(a=>{addonTotal+=Number(a.price);});const total=Number(basePrice)+addonTotal;bookingReview.innerHTML=`<p><strong>Base Price (${service.service_name}):</strong> ₱${basePrice} (${weight} kg × ₱${rate}/kg)</p>${addons.length?`<p><strong>Add-ons:</strong> ₱${addonTotal.toFixed(2)}</p>`:''}${total>0?`<p><strong>Total:</strong> ₱${total.toFixed(2)}</p>`:''}`;return total;}
function requirements(service){const name=String(service?.service_name||'').toLowerCase();return {washer:name.includes('wash'),dryer:name.includes('dry'),folding:name.includes('fold')};
}

async function loadQueuePreview(){
    const query=`${api.preview}&service_id=${encodeURIComponent(selectedServiceId)}`;queuePreview.textContent='Checking washer/dryer availability…';
    try{const response=await fetch(query,{cache:'no-store',headers:{Accept:'application/json'}});const data=await response.json();if(!response.ok||!data.success)throw new Error(data.message||'Availability could not be checked.');
        queuePreview.innerHTML=data.available?`<strong>Your reservation will be #${Number(data.queue_position)} for ${escapeHtml(data.machine_name||'a washer/dryer machine')}.</strong><p>There ${Number(data.queue_ahead)===1?'is 1 booking':'are '+Number(data.queue_ahead)+' bookings'} ahead in that machine’s queue. It stays available until staff starts its cycle.</p>`:`<strong>All washer/dryer machines are in maintenance.</strong><p>Your booking will wait for a machine reservation until staff makes a machine available.</p>`;
    }catch{queuePreview.innerHTML='<strong>We’ll check the queue when you place your booking.</strong><p>Your booking will remain pending until staff weighs your laundry and confirms the price.</p>';}
}
function addressValue(){return deliveryParts.map(input=>input?.value.trim()||'').filter(Boolean).join(', ');}
function updateReview(){const service=selectedService();const chosen=selectedAddons();const method=bookingForm.querySelector('[name="delivery_method"]:checked')?.value||'Pickup';bookingReview.innerHTML=`<p><strong>Service:</strong> ${escapeHtml(service?.service_name||'')}</p>${chosen.length?`<p><strong>Add-ons:</strong> ${chosen.map(item=>escapeHtml(item.addon_name)).join(', ')}</p>`:''}<p><strong>Fulfillment:</strong> ${method==='Delivery'?'Delivery':'Pickup'}</p>${method==='Delivery'?`<p><strong>Address:</strong> ${escapeHtml(addressValue())}</p>`:''}<p class="booking-review-note">Laundry weight and final amount will be confirmed onsite.</p>`;}

async function loadCatalog(){
    try{const [serviceResponse,addonResponse]=await Promise.all([fetch(api.services,{headers:{Accept:'application/json'}}),fetch(api.addons,{headers:{Accept:'application/json'}})]);if(!serviceResponse.ok||!addonResponse.ok)throw new Error();services=await serviceResponse.json();addons=await addonResponse.json();if(!Array.isArray(services)||!Array.isArray(addons))throw new Error();renderServices();renderAddons();}
    catch{servicesContainer.innerHTML='<p class="text-danger">Services could not be loaded. Close and reopen this window to try again.</p>';addonsContainer.innerHTML='<p class="text-body-secondary">Add-ons could not be loaded.</p>';}
}

nextButton.addEventListener('click',async()=>{
    if(currentStep===1){if(!selectedServiceId){bookingResult.textContent='Choose a service to continue.';bookingResult.classList.add('is-error');return;}await loadQueuePreview();setStep(2);return;}
    if(currentStep===2){const service=selectedService();const req=requirements(service);const labels=[req.washer?'washer':null,req.dryer?'dryer':null].filter(Boolean);queuePreview.dataset.requirementsLabel=labels.join(' and ')||'machine';updateReview();setStep(3);return;}
});
backButton.addEventListener('click',()=>setStep(currentStep-1));
bookingForm.querySelectorAll('[name="delivery_method"]').forEach(input=>input.addEventListener('change',()=>{const delivery=input.value==='Delivery'&&input.checked;deliveryAddressField.hidden=!delivery;deliveryParts.forEach((field,index)=>{if(field)field.required=delivery&&index<2;});updateReview();}));
deliveryParts.forEach(input=>input?.addEventListener('input',updateReview));
const weightInput = document.querySelector('#sched-weight');
if (weightInput) { weightInput.addEventListener('input', computeServicePrice); }
addonsContainer.addEventListener('change',updateReview);
bookingForm.addEventListener('submit',async event=>{
    event.preventDefault();if(currentStep!==3)return;const method=bookingForm.querySelector('[name="delivery_method"]:checked')?.value||'Pickup';if(method==='Delivery'&&deliveryParts.slice(0,2).some(input=>!input?.value.trim())){bookingResult.textContent='Enter the barangay and street.';bookingResult.classList.add('is-error');deliveryParts.slice(0,2).find(input=>!input?.value.trim())?.focus();return;}
    submitButton.disabled=true;bookingResult.textContent='Placing your pending booking…';
    try{const data=new FormData();data.set('csrf_token',bookingForm.dataset.csrf);data.set('service_id',selectedServiceId);data.set('delivery_method',method);data.set('delivery_address',method==='Delivery'?addressValue():'');data.set('customer_request',bookingForm.querySelector('#booking-request')?.value||'');data.set('sched_date',document.querySelector('#sched-date')?.value||'');data.set('sched_time',document.querySelector('#sched-time')?.value||'');[...addonsContainer.querySelectorAll('input:checked')].forEach(input=>data.append('addon_ids[]',input.value));const response=await fetch(api.book,{method:'POST',body:data,credentials:'same-origin',headers:{Accept:'application/json'}});const result=await response.json();if(!response.ok||!result.success)throw new Error(result.message||'Your booking could not be placed.');successMessage.textContent=`Tracking number ${result.tracking_no}. ${result.message}`;setStep(4);}
    catch(error){bookingResult.textContent=error.message||'Your booking could not be placed. Please try again.';bookingResult.classList.add('is-error');}
    finally{submitButton.disabled=false;}
});
bookingModalElement.addEventListener('hidden.bs.modal',()=>{bookingForm.reset();selectedServiceId='';servicesContainer.querySelectorAll('.booking-service-card').forEach(card=>{card.classList.remove('is-selected');card.setAttribute('aria-pressed','false');});deliveryAddressField.hidden=true;deliveryParts.forEach(field=>{if(field)field.required=false;});setStep(1);});

// Custom time picker logic
const timePickerTrigger = document.querySelector('#time-picker-trigger');
const timePopover = document.querySelector('#time-popover');
const hourSelect = document.querySelector('#hour-select');
const minuteSelect = document.querySelector('#minute-select');
const ampmSelect = document.querySelector('#ampm-select');
const displayTime = document.querySelector('#display-time');
const timeOk = document.querySelector('#time-ok');
const timeCancel = document.querySelector('#time-cancel');

function populateHourSelect() {
    hourSelect.innerHTML = '';
    for (let h = 1; h <= 12; h++) {
        const option = document.createElement('div');
        option.className = 'time-option';
        option.textContent = h.toString().padStart(2, '0');
        option.dataset.value = h;
        option.addEventListener('click', () => selectTimeComponent('hour', h));
        hourSelect.appendChild(option);
    }
    const defaultHour = new Date().getHours() % 12 || 12;
    selectTimeComponent('hour', defaultHour);
}

function populateMinuteSelect() {
    minuteSelect.innerHTML = '';
    for (let m = 0; m <= 59; m++) {
        const option = document.createElement('div');
        option.className = 'time-option';
        option.textContent = m.toString().padStart(2, '0');
        option.dataset.value = m;
        option.addEventListener('click', () => selectTimeComponent('minute', m));
        minuteSelect.appendChild(option);
    }
    selectTimeComponent('minute', new Date().getMinutes());
}

function populateAMPMSelect() {
    ampmSelect.innerHTML = '';
    const options = ['AM', 'PM'];
    options.forEach((ampm, index) => {
        const option = document.createElement('div');
        option.className = 'time-option ' + (index === 0 ? 'is-selected' : '');
        option.textContent = ampm;
        option.dataset.value = ampm;
        option.addEventListener('click', () => selectTimeComponent('ampm', ampm));
        ampmSelect.appendChild(option);
    });
    selectTimeComponent('ampm', new Date().getHours() < 12 ? 'AM' : 'PM');
}

function selectTimeComponent(component, value) {
    if (component === 'hour') {
        const hours = document.querySelectorAll('#hour-select .time-option');
        hours.forEach(el => el.classList.toggle('is-selected', Number(el.dataset.value) === value));
        updateDisplayTime();
    } else if (component === 'minute') {
        const minutes = document.querySelectorAll('#minute-select .time-option');
        minutes.forEach(el => el.classList.toggle('is-selected', Number(el.dataset.value) === value));
        updateDisplayTime();
    } else if (component === 'ampm') {
        const ampmOptions = document.querySelectorAll('#ampm-select .time-option');
        ampmOptions.forEach(el => el.classList.toggle('is-selected', el.dataset.value === value));
        updateDisplayTime();
    }
}

function updateDisplayTime() {
    const hourEl = document.querySelector('#hour-select .time-option.is-selected');
    const minuteEl = document.querySelector('#minute-select .time-option.is-selected');
    const ampmEl = document.querySelector('#ampm-select .time-option.is-selected');
    if (hourEl && minuteEl && ampmEl) {
        const hour = Number(hourEl.dataset.value);
        const minute = Number(minuteEl.dataset.value);
        const ampm = ampmEl.dataset.value;
        const displayHour = hour % 12 || 12;
        displayTime.textContent = `${displayHour.toString().padStart(2, '0')}:${minute.toString().padStart(2, '0')} ${ampm}`;
    }
}

function openTimePicker() {
    timePopover.style.display = 'block';
    timePickerTrigger.focus();
    const rect = timePickerTrigger.getBoundingClientRect();
    timePopover.style.left = `${rect.left}px`;
    timePopover.style.top = `${rect.bottom + window.scrollY}px`;
    populateHourSelect();
    populateMinuteSelect();
    populateAMPMSelect();
}

function closeTimePicker() {
    timePopover.style.display = 'none';
    resetTimeSelection();
}

function resetTimeSelection() {
    document.querySelectorAll('#hour-select .time-option').forEach(el => el.classList.remove('is-selected'));
    document.querySelectorAll('#minute-select .time-option').forEach(el => el.classList.remove('is-selected'));
    document.querySelectorAll('#ampm-select .time-option').forEach(el => el.classList.remove('is-selected'));
    updateDisplayTime();
}

timePickerTrigger.addEventListener('click', (e) => {
    e.stopPropagation();
    openTimePicker();
});

timeOk.addEventListener('click', (e) => {
    e.stopPropagation();
    const dateInput = document.querySelector('#sched-date');
    const timeInput = document.querySelector('#sched-time');
    const chosenDate = dateInput.value;
    
    if (!chosenDate) {
        alert('Please select a preferred date first.');
        return;
    }
    
    const timeMatch = displayTime.textContent.match(/(\d+):(\d+) (AM|PM)/);
    if (!timeMatch) return;
    
    let hour = parseInt(timeMatch[1]);
    const minute = parseInt(timeMatch[2]);
    const ampm = timeMatch[3];
    
    if (ampm === 'PM' && hour !== 12) hour += 12;
    if (ampm === 'AM' && hour === 12) hour = 0;
    
    const now = new Date();
    const selectedDate = new Date(chosenDate + ' ' + hour + ':' + minute + ':00');
    
    if (chosenDate === now.toISOString().split('T')[0]) {
        const nowMinutes = now.getHours() * 60 + now.getMinutes();
        const selectedMinutes = hour * 60 + minute;
        if (selectedMinutes < nowMinutes) {
            alert('Cannot select a time that has already passed. Please select a future time.');
            return;
        }
    }
    
    if (timeInput) {
        const displayHour = hour % 12 || 12;
        timeInput.value = `${displayHour.toString().padStart(2, '0')}:${minute.toString().padStart(2, '0')}`;
    }
    closeTimePicker();
});

timeCancel.addEventListener('click', (e) => {
    e.stopPropagation();
    closeTimePicker();
});

document.addEventListener('click', (e) => {
    if (!timePopover.contains(e.target) && !timePickerTrigger.contains(e.target)) {
        closeTimePicker();
    }
});

populateHourSelect();
populateMinuteSelect();
populateAMPMSelect();