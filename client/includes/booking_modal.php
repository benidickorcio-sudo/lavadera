<div class="modal fade customer-booking-modal" id="serviceBookingModal" tabindex="-1" aria-labelledby="serviceBookingTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <div>
                    <p class="account-kicker home-eyebrow mb-1">NEW BOOKING</p>
                    <h2 class="modal-title" id="serviceBookingTitle">Book a service</h2>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <form id="booking-form" data-csrf="<?= client_e($_SESSION['csrf_token']) ?>">
                    <section class="booking-step" data-step="1">
                        <p class="booking-step-caption">1. Choose a service and add-ons</p>
                        <p class="booking-modal-note mb-3">
                            <i class="bi bi-info-circle" aria-hidden="true"></i> Wash, Dry and Fold and Wash and Dry are charged per 7 kg or 5 kg package, depending on laundry type. Dry Only is charged per kg. Staff will weigh your laundry and confirm the total at the shop.
                        </p>
                        <div id="booking-services" class="booking-service-grid">
                            <p class="text-body-secondary">Loading services…</p>
                        </div>
                        <h3 class="booking-addon-title">Optional add-ons</h3>
                        <div id="booking-addons" class="booking-addon-list">
                            <p class="text-body-secondary">Loading add-ons…</p>
                        </div>
                    </section>

                    <section class="booking-step" data-step="2" hidden>
                        <p class="booking-step-caption">2. Machine availability and queue</p>
                        <div id="booking-queue-preview" class="booking-queue-preview">Checking machine availability…</div>
                        <p class="booking-modal-note">
                            <i class="bi bi-info-circle" aria-hidden="true"></i> Your booking stays pending until staff weighs your laundry and confirms the price.
                        </p>
                    </section>

                    <section class="booking-step" data-step="3" hidden>
                        <p class="booking-step-caption">3. Choose pickup or delivery</p>
                        <div class="booking-fulfillment-options">
                            <label>
                                <input type="radio" name="delivery_method" value="Pickup" checked>
                                <span>
                                    <strong>Pickup</strong>
                                    <small>We’ll notify you when your laundry is ready for pickup.</small>
                                </span>
                            </label>
                            <label>
                                <input type="radio" name="delivery_method" value="Delivery">
                                <span>
                                    <strong>Delivery</strong>
                                    <small>We’ll notify you when your laundry is ready to be delivered.</small>
                                </span>
                            </label>
                        </div>
                        <div id="delivery-address-field" class="delivery-address-fields" hidden>
                            <p class="form-label mt-3">Delivery address</p>
                            <div class="delivery-address-grid">
                                <label>Barangay<input class="form-control" id="delivery-barangay" maxlength="120" autocomplete="address-level3"></label>
                                <label>Street<input class="form-control" id="delivery-street" maxlength="160" autocomplete="address-line1"></label>
                                <label>House no.<input class="form-control" id="delivery-house" maxlength="80" placeholder="Optional"></label>
                                <label>Landmark<input class="form-control" id="delivery-landmark" maxlength="160" placeholder="Optional"></label>
                            </div>
                        </div>
                        <div class="scheduling-field" style="margin-top: 1rem; display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; align-items: center;">
                            <label class="form-label small">Preferred Date</label>
                            <input type="date" id="sched-date" name="sched_date" class="form-control form-control-sm" min="<?= date('Y-m-d') ?>" required>
                            <div class="time-picker-trigger" id="time-picker-trigger" role="button" tabindex="0" aria-haspopup="dialog" aria-controls="time-popover">
                                <span class="time-display"><i class="bi bi-clock me-1"></i><span id="display-time">Choose time</span></span>
                            </div>
                            <input type="hidden" id="sched-time" name="sched_time">
                        </div>
                        <div id="time-popover" class="time-popover" style="display: none;">
                            <div class="popover-header">
                                <h6 class="popover-title mb-0">Select Time</h6>
                            </div>
                            <div class="popover-body">
                                <div class="row">
                                    <div class="col-4">
                                        <h6 class="small mb-3">Hour</h6>
                                        <div id="hour-select" class="hour-select"></div>
                                    </div>
                                    <div class="col-2">
                                        <h6 class="small mb-3">Minute</h6>
                                        <div id="minute-select" class="minute-select"></div>
                                    </div>
                                    <div class="col-4">
                                        <h6 class="small mb-3">AM/PM</h6>
                                        <div id="ampm-select" class="ampm-select"></div>
                                    </div>
                                </div>
                            </div>
                            <div class="popover-footer">
                                <button type="button" id="time-ok" class="btn btn-primary w-100 mb-2">OK</button>
                                <button type="button" id="time-cancel" class="btn btn-outline-secondary w-100">Cancel</button>
                            </div>
                        </div>
                        <div class="scheduling-field" style="margin-top: 1rem; display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; align-items: center;">
                            <label class="form-label small">Weight (kg)</label>
                            <input type="number" id="sched-weight" name="sched_weight" class="form-control form-control-sm" min="0.01" step="0.01" placeholder="e.g., 5.5" required>
                        </div>
                        <label class="form-label mt-3" for="booking-request">Special request <span class="text-body-secondary">(optional)</span></label>
                        <textarea class="form-control" id="booking-request" name="customer_request" rows="3" maxlength="500" placeholder="Add any instructions for our laundry team"></textarea>
                        <div id="booking-review" class="booking-review"></div>
                    </section>

                    <section class="booking-step" data-step="4" hidden>
                        <div class="booking-success">
                            <span><i class="bi bi-check2-circle" aria-hidden="true"></i></span>
                            <h3>Booking placed</h3>
                            <p id="booking-success-message"></p>
                            <a class="btn account-book-button customer-book-button home-btn-primary" href="<?= site_url('account/orders') ?>">View order tracking</a>
                        </div>
                    </section>

                    <p id="booking-result" class="booking-result" role="status" aria-live="polite"></p>
                    <div class="booking-step-actions" data-booking-actions>
                        <button class="btn btn-outline-secondary" id="booking-back" type="button" hidden>Back</button>
                        <button class="btn account-book-button customer-book-button home-btn-primary" id="booking-next" type="button">Next <i class="bi bi-arrow-right" aria-hidden="true"></i></button>
                        <button class="btn account-book-button customer-book-button home-btn-primary" id="booking-submit" type="submit" hidden>Place pending booking</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
