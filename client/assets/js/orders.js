const cancelModal = bootstrap.Modal.getOrCreateInstance(document.querySelector('#cancelOrderModal'));
const messageModal = bootstrap.Modal.getOrCreateInstance(document.querySelector('#orderMessageModal'));
const trackingLabel = document.querySelector('#cancel-order-tracking');
const confirmButton = document.querySelector('#confirm-cancel-order');
const messageBody = document.querySelector('#order-message-body');
document.addEventListener('click', async event => {
    const button = event.target.closest('.order-delete-button');
    if (!button) return;
    const tracking = button.dataset.tracking || 'this order';
    if (!confirm(`Delete ${tracking}? This cannot be undone.`)) return;
    button.disabled = true;
    const body = new FormData();
    body.set('csrf_token', document.querySelector('#customer-live-config')?.dataset.csrf || document.querySelector('#booking-form')?.dataset.csrf || '');
    body.set('order_id', String(button.dataset.orderId));
    try {
        const base = document.querySelector('#customer-machine-grid')?.dataset.book || '/client/api.php';
        const endpoint = new URL(base, window.location.href);
        endpoint.searchParams.set('action', 'delete-order');
        const response = await fetch(`${endpoint.pathname}${endpoint.search}`, {method:'POST',body,credentials:'same-origin',headers:{Accept:'application/json'}});
        const result = await response.json();
        if (!response.ok || !result.success) throw new Error(result.message || 'The order could not be deleted.');
        messageBody.textContent = result.message;
        document.querySelector('#orderMessageTitle').textContent = 'Order deleted';
        setTimeout(() => messageModal.show(), 150);
        messageModal._element.addEventListener('hidden.bs.modal', () => refreshOrderUpdates(), {once:true});
    } catch (error) {
        messageBody.textContent = error.message || 'The order could not be deleted.';
        document.querySelector('#orderMessageTitle').textContent = 'Delete failed';
        setTimeout(() => messageModal.show(), 150);
    } finally { button.disabled = false; }
});

let selectedOrderId = null;

document.addEventListener('click', event => {
    const button = event.target.closest('.order-cancel-button');
    if (!button) return;
    selectedOrderId = Number(button.dataset.orderId);
    trackingLabel.textContent = button.dataset.tracking;
    cancelModal.show();
});

confirmButton.addEventListener('click', async () => {
    if (!selectedOrderId) return;
    confirmButton.disabled = true;
    const body = new FormData();
    body.set('csrf_token', document.querySelector('#booking-form').dataset.csrf);
    body.set('order_id', String(selectedOrderId));
    try {
        const base = document.querySelector('#customer-machine-grid').dataset.book;
        const endpoint = new URL(base, window.location.href);
        endpoint.searchParams.set('action', 'cancel-order');
        const response = await fetch(`${endpoint.pathname}${endpoint.search}`, {method:'POST', body, credentials:'same-origin', headers:{Accept:'application/json'}});
        const result = await response.json();
        if (!response.ok || !result.success) throw new Error(result.message || 'The booking could not be cancelled.');
        cancelModal.hide();
        messageBody.textContent = result.message;
        document.querySelector('#orderMessageTitle').textContent = 'Booking cancelled';
        setTimeout(() => { messageModal.show(); }, 200);
        messageModal._element.addEventListener('hidden.bs.modal', () => refreshOrderUpdates(), {once:true});
    } catch (error) {
        cancelModal.hide();
        messageBody.textContent = error.message || 'The booking could not be cancelled. Please try again.';
        document.querySelector('#orderMessageTitle').textContent = 'Cancellation not completed';
        setTimeout(() => messageModal.show(), 200);
    } finally {
        confirmButton.disabled = false;
        selectedOrderId = null;
    }
});

const liveConfig = document.querySelector('#customer-live-config');
const reviewModalElement = document.querySelector('#orderReviewModal');
const reviewModal = reviewModalElement ? bootstrap.Modal.getOrCreateInstance(reviewModalElement) : null;
const dismissedReviews = new Set();
let savedReviewOrderId = null;
const reviewForm = document.querySelector('#order-review-form');
const starInput = document.querySelector('#review-rating');
const starButtons = [...document.querySelectorAll('.customer-rating-star')];
const starLabel = document.querySelector('#review-rating-label');

function setStarRating(rating) {
    const selected = Number(rating) || 0;
    starInput.value = selected ? String(selected) : '';
    starButtons.forEach(button => {
        const value = Number(button.dataset.rating);
        button.classList.toggle('is-selected', value <= selected);
        button.classList.remove('is-preview');
        button.setAttribute('aria-pressed', String(value === selected));
    });
    if (starLabel) starLabel.textContent = selected ? `${selected} out of 5 stars` : 'Select 1 to 5 stars';
}

function openReview(orderId, tracking) {
    if (!reviewModal) return;
    reviewForm.reset();
    document.querySelector('#review-order-id').value = String(orderId);
    document.querySelector('#review-tracking').textContent = tracking || '';
    document.querySelector('#review-result').textContent = '';
    setStarRating(0);
    reviewModal.show();
}

function renderSavedRating(card, rating) {
    if (!card) return;
    const totalBox = card.querySelector('.customer-order-total');
    if (!totalBox) return;
    totalBox.querySelector('.order-rate-button')?.remove();
    totalBox.querySelector('.customer-order-rating-display')?.remove();
    const value = Number(rating);
    if (value < 1 || value > 5) return;
    const display = document.createElement('div'); display.className = 'customer-order-rating-display';
    const label = document.createElement('span'); label.textContent = 'Your rating';
    const stars = document.createElement('span'); stars.className = 'customer-order-rating-value'; stars.setAttribute('aria-label', `${value} out of 5 stars`);
    const filled = document.createElement('span'); filled.className = 'rating-stars-filled'; filled.textContent = '★'.repeat(value);
    const empty = document.createElement('span'); empty.className = 'rating-stars-empty'; empty.textContent = '☆'.repeat(5-value);
    stars.append(filled, empty);
    const count = document.createElement('small'); count.textContent = `${value} of 5`;
    display.append(label, stars, count); totalBox.append(display);
}

document.addEventListener('click', event => {
    const rateButton = event.target.closest('.order-rate-button');
    if (rateButton) openReview(Number(rateButton.dataset.orderId), rateButton.dataset.tracking);
});
starButtons.forEach(button => {
    button.addEventListener('click', () => setStarRating(Number(button.dataset.rating)));
    button.addEventListener('pointerenter', () => {
        const preview = Number(button.dataset.rating);
        starButtons.forEach(star => star.classList.toggle('is-preview', Number(star.dataset.rating) <= preview));
    });
});
document.querySelector('.customer-rating-stars')?.addEventListener('pointerleave', () => starButtons.forEach(star => star.classList.remove('is-preview')));

async function dismissReviewPrompt(orderId) {
    if (!liveConfig || !orderId) return;
    const data = new FormData(); data.set('csrf_token', liveConfig.dataset.csrf); data.set('order_id', String(orderId));
    try { await fetch(liveConfig.dataset.dismiss, {method:'POST', body:data, credentials:'same-origin', keepalive:true, headers:{Accept:'application/json'}}); } catch (_) {}
}

async function refreshOrderUpdates() {
    if (!liveConfig) return;
    try {
        const response = await fetch(liveConfig.dataset.updates, {cache:'no-store', credentials:'same-origin', headers:{Accept:'application/json'}});
        if (!response.ok) return;
        const orders = await response.json();
        if (!Array.isArray(orders)) return;
        orders.forEach(order => {
            let card = document.querySelector(`.customer-order-card[data-order-id="${Number(order.order_id)}"]`);
            if (!card) {
                const list=document.querySelector('.customer-orders-list');
                if (!list) return;
                list.querySelector('.customer-order-empty')?.remove();
                card=document.createElement('article');card.className='account-card customer-card home-service-card customer-order-card';card.dataset.orderId=String(Number(order.order_id));
                const main=document.createElement('div');main.className='customer-order-main';const heading=document.createElement('div');heading.className='customer-order-heading';
                const identity=document.createElement('div');const kicker=document.createElement('p');kicker.className='account-kicker home-eyebrow';kicker.textContent='TRACKING NUMBER';const tracking=document.createElement('h2');tracking.textContent=order.tracking_no;identity.append(kicker,tracking);
                const badge=document.createElement('span');badge.className='customer-order-status is-pending';badge.dataset.liveStatus='';badge.textContent=order.order_status;heading.append(identity,badge);
                const detail=document.createElement('div');detail.className='customer-order-details';const service=document.createElement('span');service.textContent=order.service_name;const delivery=document.createElement('span');delivery.textContent=order.delivery_method;detail.append(service,delivery);
                const info=document.createElement('span');info.dataset.liveQueue='';info.textContent='Pending onsite weighing and price confirmation';detail.append(info);
                main.append(heading,detail);const totalBox=document.createElement('div');totalBox.className='customer-order-total';const totalLabel=document.createElement('span');totalLabel.dataset.liveTotalLabel='';totalLabel.textContent='Amount due after weighing';const amount=document.createElement('strong');amount.dataset.liveTotal='';amount.textContent='Onsite';const payment=document.createElement('small');payment.textContent='Payment is settled onsite.';totalBox.append(totalLabel,amount,payment);card.append(main,totalBox);list.prepend(card);
            }
            if (!card) return;
            const status = card.querySelector('[data-live-status]');
            if (status && status.textContent !== order.order_status) {
                status.textContent = order.order_status;
                status.className = `customer-order-status ${order.order_status === 'Completed' ? 'is-completed' : (order.order_status === 'Cancelled' ? 'is-cancelled' : (['Washing','Drying','Folding','Waiting for Dryer'].includes(order.order_status) ? 'is-processing' : 'is-pending'))}`;
            }
            const progress=card.querySelector('.customer-order-progress');
            if(progress){
                const labels=[...progress.querySelectorAll('small')].map(item=>item.textContent);
                let active=order.order_status==='Pending'?0:order.order_status==='Confirmed'?1:labels.findIndex(label=>label.toLowerCase()===String(order.order_status).toLowerCase());
                if(order.order_status==='Waiting for Dryer')active=labels.findIndex(label=>label.toLowerCase()==='drying');
                if(order.order_status==='Ready for Pickup'||order.order_status==='Ready for Delivery')active=Math.max(0,labels.length-2);
                if(order.order_status==='Completed')active=labels.length-1;
                progress.querySelectorAll('li').forEach((item,index)=>{item.classList.toggle('is-done',active>=0&&index<=active);item.classList.toggle('is-current',index===active);});
            }
            const weight = card.querySelector('[data-live-weight]');
            if (weight && order.weight_load !== null) { weight.hidden = false; weight.innerHTML = '<i class="bi bi-speedometer2" aria-hidden="true"></i> '; weight.append(document.createTextNode(`${Number(order.weight_load).toFixed(2)} kg`)); }
            const total = card.querySelector('[data-live-total]');
            if (total && order.total_price !== null) { total.textContent = `₱${Number(order.total_price).toFixed(2)}`; const label=card.querySelector('[data-live-total-label]'); if(label)label.textContent='Confirmed amount'; }
            const queue=card.querySelector('[data-live-queue]');
            if(queue){if(order.queue_position)queue.textContent=`Queue position #${Number(order.queue_position)}. ${Math.max(0,Number(order.queue_position)-1)} booking(s) ahead.`;else if(order.order_status==='Pending')queue.textContent='Pending onsite weighing and price confirmation';else if(order.order_status==='Confirmed')queue.textContent='Weight and price confirmed; tracking started';else queue.remove();}
            if(order.order_status!=='Pending')card.querySelector('.order-cancel-button')?.remove();
            if(order.order_status==='Completed'&&!order.feedback_rating&&!card.querySelector('.order-rate-button')){
                const rate=document.createElement('button');rate.type='button';rate.className='btn btn-outline-primary order-rate-button';rate.dataset.orderId=String(Number(order.order_id));rate.dataset.tracking=order.tracking_no;rate.textContent='Rate this order';card.querySelector('.customer-order-total')?.append(rate);
            }
            if(order.feedback_rating)renderSavedRating(card,order.feedback_rating);
        });
        const eligible = orders.find(order => order.order_status === 'Completed' && !order.feedback_rating && !order.feedback_prompt_dismissed_at && !dismissedReviews.has(Number(order.order_id)));
        if (eligible && reviewModal && !reviewModalElement.classList.contains('show')) {
            openReview(Number(eligible.order_id), eligible.tracking_no);
        }
    } catch (_) {}
}
reviewModalElement?.addEventListener('hidden.bs.modal', () => {
    const id=Number(document.querySelector('#review-order-id').value);
    if(id&&savedReviewOrderId!==id&&!dismissedReviews.has(id)){dismissedReviews.add(id);dismissReviewPrompt(id);}
});
reviewForm?.addEventListener('submit', async event => {
    event.preventDefault(); const result=document.querySelector('#review-result'); const submit=event.currentTarget.querySelector('[type="submit"]'); const orderId=Number(document.querySelector('#review-order-id').value); const rating=Number(starInput.value);
    if(rating<1||rating>5){result.textContent='Choose a star rating before submitting.';return;}
    submit.disabled=true; result.textContent='Submitting…';
    try { const data=new FormData(); data.set('csrf_token',liveConfig.dataset.csrf);data.set('order_id',String(orderId));data.set('rating',String(rating));data.set('comment',document.querySelector('#review-comment').value);const response=await fetch(liveConfig.dataset.feedback,{method:'POST',body:data,credentials:'same-origin',headers:{Accept:'application/json'}});const payload=await response.json();if(!response.ok||!payload.success)throw new Error(payload.message||'Review could not be saved.');savedReviewOrderId=orderId;renderSavedRating(document.querySelector(`.customer-order-card[data-order-id="${orderId}"]`),rating);result.textContent=payload.message;setTimeout(()=>reviewModal.hide(),700);refreshOrderUpdates(); }
    catch(error){result.textContent=error.message||'Review could not be saved.';} finally{submit.disabled=false;}
});
refreshOrderUpdates(); window.setInterval(refreshOrderUpdates,1000);
