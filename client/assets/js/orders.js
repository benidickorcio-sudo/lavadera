const cancelModal = bootstrap.Modal.getOrCreateInstance(document.querySelector('#cancelOrderModal'));
const messageModal = bootstrap.Modal.getOrCreateInstance(document.querySelector('#orderMessageModal'));
const trackingLabel = document.querySelector('#cancel-order-tracking');
const confirmButton = document.querySelector('#confirm-cancel-order');
const messageBody = document.querySelector('#order-message-body');
let selectedOrderId = null;
const schedulingField = document.querySelector('.scheduling-field');
const schedConfirm = document.querySelector('#sched-confirm');
const schedError = document.querySelector('#sched-error');
let scheduledDateTime = null;

function isPastDateTime(dateStr, timeStr) {
    if (!dateStr || !timeStr) return false;
    const selected = new Date(`${dateStr}T${timeStr}`);
    const now = new Date();
    const nowDate = new Date(now.getFullYear(), now.getMonth(), now.getDate(), now.getHours(), now.getMinutes());
    const selectedDate = new Date(selected.getFullYear(), selected.getMonth(), selected.getDate(), selected.getHours(), selected.getMinutes());
    return selectedDate <= nowDate;
}

function validateScheduling() {
    const dateInput = document.querySelector('#sched-date');
    const timeInput = document.querySelector('#sched-time');
    const error = document.querySelector('#sched-error');
    const chosenDate = dateInput.value;
    const chosenTime = timeInput.value;
    
    if (!chosenDate || !chosenTime) {
        error.style.display = 'block';
        schedConfirm.disabled = true;
        return false;
    }
    
    if (isPastDateTime(chosenDate, chosenTime)) {
        error.style.display = 'block';
        schedConfirm.disabled = true;
        return false;
    }
    
    error.style.display = 'none';
    schedConfirm.disabled = false;
    scheduledDateTime = `${chosenDate}T${chosenTime}`;
    return true;
}

if (schedulingField) {
    schedulingField.addEventListener('change', validateScheduling);
    schedConfirm.addEventListener('click', (e) => {
        e.preventDefault();
        if (validateScheduling()) {
            schedError.style.display = 'none';
            schedConfirm.textContent = 'Confirmed';
            schedConfirm.classList.add('btn-success');
            setTimeout(() => {
                schedConfirm.textContent = 'OK';
                schedConfirm.classList.remove('btn-success');
            }, 2000);
        }
    });
}