/**
 * RideMatch - Global Floating SOS Button & Full-Screen Emergency Sheet
 * Injected automatically on every passenger page.
 * Offers Medical / Unsafe / Accident selection with 5-second countdown & cancel.
 */

(function() {
    // Only run on passenger pages
    if (window.location.pathname.indexOf('/passenger/') === -1) return;

    document.addEventListener('DOMContentLoaded', () => {
        // Create Floating SOS Button
        const floatBtn = document.createElement('button');
        floatBtn.type = 'button';
        floatBtn.id = 'global-floating-sos-btn';
        floatBtn.className = 'global-floating-sos';
        floatBtn.title = 'EMERGENCY SOS (Press for immediate emergency dispatch)';
        floatBtn.innerHTML = `
            <div class="sos-pulse-ring"></div>
            <i class="fa-solid fa-triangle-exclamation"></i>
            <span>SOS</span>
        `;
        document.body.appendChild(floatBtn);

        // Create Full-Screen Emergency Sheet HTML
        const sheet = document.createElement('div');
        sheet.id = 'global-sos-sheet';
        sheet.className = 'sos-fullscreen-sheet';
        sheet.style.display = 'none';

        sheet.innerHTML = `
            <div class="sos-sheet-content">
                <div class="sos-sheet-header">
                    <div style="display: flex; align-items: center; gap: 0.75rem;">
                        <div class="sos-badge-icon"><i class="fa-solid fa-triangle-exclamation"></i></div>
                        <div>
                            <h2>EMERGENCY ASSISTANCE</h2>
                            <p>Immediate responder dispatch &bull; Zero fare &bull; Mysuru Central Grid</p>
                        </div>
                    </div>
                    <button type="button" class="sos-sheet-close" id="btn-close-sos-sheet">
                        <i class="fa-solid fa-xmark"></i>
                    </button>
                </div>

                <div class="sos-disclaimer-pill">
                    <i class="fa-solid fa-shield-halved"></i>
                    <span><strong>Prototype Mode:</strong> Simulated emergency dispatch. In a real emergency, call <strong>112</strong> or <strong>108</strong>.</span>
                </div>

                <div class="sos-type-selector">
                    <label class="sos-type-card active" data-type="medical">
                        <input type="radio" name="sos_radio" value="medical" checked>
                        <div class="type-icon-box medical"><i class="fa-solid fa-truck-medical"></i></div>
                        <div class="type-info">
                            <h3>Medical Emergency</h3>
                            <p>Dispatches nearest Ambulance or SUV to the closest Hospital.</p>
                        </div>
                        <div class="type-badge">Hospital</div>
                    </label>

                    <label class="sos-type-card" data-type="unsafe">
                        <input type="radio" name="sos_radio" value="unsafe">
                        <div class="type-icon-box unsafe"><i class="fa-solid fa-shield-cat"></i></div>
                        <div class="type-info">
                            <h3>I Feel Unsafe</h3>
                            <p>Dispatches nearest Cab to the closest Police Station with live route tracking.</p>
                        </div>
                        <div class="type-badge">Police Haven</div>
                    </label>

                    <label class="sos-type-card" data-type="accident">
                        <input type="radio" name="sos_radio" value="accident">
                        <div class="type-icon-box accident"><i class="fa-solid fa-car-burst"></i></div>
                        <div class="type-info">
                            <h3>Accident / Trauma</h3>
                            <p>Urgent trauma transport &amp; critical care ambulance dispatch.</p>
                        </div>
                        <div class="type-badge">Trauma Care</div>
                    </label>
                </div>

                <!-- Emergency Contacts Bar -->
                <div class="sos-contacts-strip">
                    <div style="display:flex; align-items:center; gap:0.5rem;">
                        <i class="fa-solid fa-users" style="color:var(--slate-500);"></i>
                        <span id="sos-contacts-label" style="font-size:0.8rem; color:var(--slate-700);">
                            Emergency contacts: <strong id="sos-contacts-names">Loading...</strong>
                        </span>
                    </div>
                    <button type="button" id="btn-manage-contacts" class="btn-text-link">Manage Contacts</button>
                </div>

                <!-- Confirmation Action Area -->
                <div class="sos-action-area">
                    <div id="sos-countdown-wrap" style="display: none; text-align: center; margin-bottom: 1rem;">
                        <div class="sos-countdown-timer" id="sos-timer-number">5</div>
                        <p style="font-size: 0.85rem; color: #991b1b; font-weight: 700; margin-top: 0.5rem;">
                            Dispatching in <span id="sos-secs-left">5</span> seconds... Press Cancel to abort.
                        </p>
                        <button type="button" id="btn-cancel-countdown" class="btn btn-secondary" style="width: 100%; border-color: #fca5a5; color: #991b1b; font-weight: 700;">
                            <i class="fa-solid fa-xmark"></i> CANCEL DISPATCH
                        </button>
                    </div>

                    <button type="button" id="btn-trigger-sos-confirm" class="btn btn-emergency-confirm">
                        <i class="fa-solid fa-bolt"></i> CONFIRM SOS DISPATCH (5s COUNTDOWN)
                    </button>
                </div>

                <!-- Direct Phone Helplines -->
                <div class="sos-helplines-row">
                    <a href="tel:108" class="helpline-chip"><i class="fa-solid fa-phone"></i> 108 Ambulance</a>
                    <a href="tel:112" class="helpline-chip"><i class="fa-solid fa-phone"></i> 112 Emergency</a>
                    <a href="tel:1091" class="helpline-chip"><i class="fa-solid fa-phone"></i> 1091 Women Helpline</a>
                </div>
            </div>
        `;
        document.body.appendChild(sheet);

        // Emergency Contacts Modal
        const contactsModal = document.createElement('div');
        contactsModal.id = 'emergency-contacts-modal';
        contactsModal.className = 'modal-overlay';
        contactsModal.style.display = 'none';
        contactsModal.innerHTML = `
            <div class="modal-dialog" style="max-width: 440px;">
                <div class="card-header" style="padding: 1rem 1.25rem; display:flex; justify-content:space-between; align-items:center; border-bottom:1px solid var(--slate-200);">
                    <h3 style="font-size:1.05rem; font-weight:800; color:var(--slate-900); display:flex; align-items:center; gap:0.5rem;">
                        <i class="fa-solid fa-user-shield" style="color:var(--danger);"></i> Emergency Contacts
                    </h3>
                    <button type="button" id="btn-close-contacts-modal" style="background:none; border:none; font-size:1.1rem; color:var(--slate-400); cursor:pointer;">
                        <i class="fa-solid fa-xmark"></i>
                    </button>
                </div>
                <div style="padding: 1.25rem;">
                    <p style="font-size:0.8rem; color:var(--slate-600); margin-bottom:1rem;">
                        Add up to 3 trusted contacts. When you activate SOS, one-click WhatsApp and SMS alerts with your live tracking link will be prepared for them.
                    </p>
                    <div id="contacts-list-container" style="display:flex; flex-direction:column; gap:0.6rem; margin-bottom:1.25rem;">
                        <!-- Contacts loaded via API -->
                    </div>

                    <!-- Add Contact Form -->
                    <div id="add-contact-form-wrap" style="background:var(--slate-50); border:1px solid var(--slate-200); border-radius:var(--radius-md); padding:0.85rem;">
                        <span style="font-size:0.75rem; font-weight:700; color:var(--slate-700); text-transform:uppercase; display:block; margin-bottom:0.5rem;">
                            Add New Contact
                        </span>
                        <div style="display:flex; flex-direction:column; gap:0.5rem;">
                            <input type="text" id="new-contact-name" class="form-control" placeholder="Contact Name (e.g. Mom, Brother)" style="font-size:0.8rem;">
                            <input type="tel" id="new-contact-phone" class="form-control" placeholder="Phone Number (e.g. +91 9845012345)" style="font-size:0.8rem;">
                            <input type="text" id="new-contact-rel" class="form-control" placeholder="Relationship (e.g. Mother, Friend)" style="font-size:0.8rem;">
                            <button type="button" id="btn-save-contact" class="btn btn-primary" style="font-size:0.8rem; padding:0.45rem;">
                                <i class="fa-solid fa-plus"></i> Add Contact
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        `;
        document.body.appendChild(contactsModal);

        // Variables
        let selectedSosType = 'medical';
        let countdownTimerId = null;
        let countdownSeconds = 5;

        // Card Selection
        document.querySelectorAll('.sos-type-card').forEach(card => {
            card.addEventListener('click', () => {
                document.querySelectorAll('.sos-type-card').forEach(c => c.classList.remove('active'));
                card.classList.add('active');
                selectedSosType = card.dataset.type;
                const radio = card.querySelector('input[type="radio"]');
                if (radio) radio.checked = true;
            });
        });

        // Open Sheet
        floatBtn.addEventListener('click', () => {
            sheet.style.display = 'flex';
            loadEmergencyContactsSummary();
        });

        // Close Sheet
        document.getElementById('btn-close-sos-sheet').addEventListener('click', () => {
            abortCountdown();
            sheet.style.display = 'none';
        });

        // Contacts Modal Handlers
        document.getElementById('btn-manage-contacts').addEventListener('click', () => {
            contactsModal.style.display = 'flex';
            loadEmergencyContactsList();
        });
        document.getElementById('btn-close-contacts-modal').addEventListener('click', () => {
            contactsModal.style.display = 'none';
            loadEmergencyContactsSummary();
        });

        // Fetch contacts for summary
        async function loadEmergencyContactsSummary() {
            try {
                const res = await fetch(`${BASE_URL}/api/emergency_contacts/index.php`);
                const data = await res.json();
                if (data.success && data.data) {
                    const contacts = data.data.contacts;
                    const namesEl = document.getElementById('sos-contacts-names');
                    if (contacts.length > 0) {
                        namesEl.textContent = contacts.map(c => c.name).join(', ');
                    } else {
                        namesEl.textContent = 'None configured (Click Manage to add)';
                    }
                }
            } catch (e) {}
        }

        // Fetch contacts for modal list
        async function loadEmergencyContactsList() {
            const listEl = document.getElementById('contacts-list-container');
            listEl.innerHTML = '<div style="font-size:0.8rem; color:var(--slate-500);"><i class="fa-solid fa-spinner fa-spin"></i> Loading contacts...</div>';

            try {
                const res = await fetch(`${BASE_URL}/api/emergency_contacts/index.php`);
                const data = await res.json();
                if (data.success && data.data) {
                    const contacts = data.data.contacts;
                    listEl.innerHTML = '';

                    if (contacts.length === 0) {
                        listEl.innerHTML = '<div style="font-size:0.8rem; color:var(--slate-500); text-align:center; padding:0.5rem;">No contacts added yet.</div>';
                    } else {
                        contacts.forEach(c => {
                            const item = document.createElement('div');
                            item.style = 'display:flex; justify-content:space-between; align-items:center; background:white; border:1px solid var(--slate-200); border-radius:var(--radius-sm); padding:0.6rem 0.8rem; font-size:0.825rem;';
                            item.innerHTML = `
                                <div>
                                    <strong style="color:var(--slate-900);">${c.name}</strong> <span style="font-size:0.75rem; color:var(--slate-500);">(${c.relation})</span><br>
                                    <span style="color:var(--slate-600); font-size:0.75rem;"><i class="fa-solid fa-phone"></i> ${c.phone}</span>
                                </div>
                                <button type="button" style="background:none; border:none; color:var(--danger); cursor:pointer; font-size:0.9rem;" title="Delete contact" onclick="window._deleteContact(${c.id})">
                                    <i class="fa-solid fa-trash-can"></i>
                                </button>
                            `;
                            listEl.appendChild(item);
                        });
                    }

                    const formWrap = document.getElementById('add-contact-form-wrap');
                    if (contacts.length >= 3) {
                        formWrap.style.display = 'none';
                    } else {
                        formWrap.style.display = 'block';
                    }
                }
            } catch (e) {
                listEl.innerHTML = '<div style="color:var(--danger); font-size:0.8rem;">Failed to load contacts.</div>';
            }
        }

        // Global delete contact helper
        window._deleteContact = async (contactId) => {
            if (!confirm('Remove this emergency contact?')) return;
            try {
                const res = await fetch(`${BASE_URL}/api/emergency_contacts/index.php`, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ action: 'delete', id: contactId })
                });
                const data = await res.json();
                if (data.success) {
                    loadEmergencyContactsList();
                } else {
                    alert(data.error || 'Failed to delete contact.');
                }
            } catch (e) {
                alert('Error: ' + e.message);
            }
        };

        // Add Contact Form Submit
        document.getElementById('btn-save-contact').addEventListener('click', async () => {
            const name = document.getElementById('new-contact-name').value.trim();
            const phone = document.getElementById('new-contact-phone').value.trim();
            const rel = document.getElementById('new-contact-rel').value.trim() || 'Family';

            if (!name || !phone) {
                alert('Please enter name and phone number.');
                return;
            }

            try {
                const res = await fetch(`${BASE_URL}/api/emergency_contacts/index.php`, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ action: 'save', name, phone, relation: rel })
                });
                const data = await res.json();
                if (data.success) {
                    document.getElementById('new-contact-name').value = '';
                    document.getElementById('new-contact-phone').value = '';
                    document.getElementById('new-contact-rel').value = '';
                    loadEmergencyContactsList();
                } else {
                    alert(data.error || 'Failed to add contact.');
                }
            } catch (e) {
                alert('Error: ' + e.message);
            }
        });

        // Countdown & SOS Trigger
        const btnTrigger = document.getElementById('btn-trigger-sos-confirm');
        const countdownWrap = document.getElementById('sos-countdown-wrap');
        const timerNumber = document.getElementById('sos-timer-number');
        const secsLeft = document.getElementById('sos-secs-left');
        const btnCancelCountdown = document.getElementById('btn-cancel-countdown');

        btnTrigger.addEventListener('click', () => {
            startCountdown();
        });

        btnCancelCountdown.addEventListener('click', () => {
            abortCountdown();
        });

        function startCountdown() {
            countdownSeconds = 5;
            timerNumber.textContent = '5';
            secsLeft.textContent = '5';
            countdownWrap.style.display = 'block';
            btnTrigger.style.display = 'none';

            countdownTimerId = setInterval(() => {
                countdownSeconds--;
                timerNumber.textContent = countdownSeconds;
                secsLeft.textContent = countdownSeconds;

                if (countdownSeconds <= 0) {
                    clearInterval(countdownTimerId);
                    countdownTimerId = null;
                    dispatchEmergencyRide();
                }
            }, 1000);
        }

        function abortCountdown() {
            if (countdownTimerId) {
                clearInterval(countdownTimerId);
                countdownTimerId = null;
            }
            countdownWrap.style.display = 'none';
            btnTrigger.style.display = 'block';
        }

        async function dispatchEmergencyRide() {
            timerNumber.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i>';
            secsLeft.textContent = 'DISPATCHING...';
            btnCancelCountdown.disabled = true;

            // Get Current Location (Geolocation with Mysuru Center fallback)
            let pickupLat = 12.3051;
            let pickupLng = 76.6551;
            let pickupText = 'Mysore Palace (Emergency Location)';

            // Check if page already has pickup inputs
            const pagePLat = document.getElementById('pickup_lat');
            const pagePLng = document.getElementById('pickup_lng');
            const pagePText = document.getElementById('pickup_text');

            if (pagePLat && pagePLat.value && pagePLng && pagePLng.value) {
                pickupLat = parseFloat(pagePLat.value);
                pickupLng = parseFloat(pagePLng.value);
                pickupText = pagePText ? pagePText.value : pickupText;
            } else if (navigator.geolocation) {
                try {
                    const pos = await new Promise((resolve, reject) => {
                        navigator.geolocation.getCurrentPosition(resolve, reject, { timeout: 4000, enableHighAccuracy: true });
                    });
                    pickupLat = pos.coords.latitude;
                    pickupLng = pos.coords.longitude;
                    pickupText = 'Current GPS Location';
                } catch (e) {
                    // Fall back to Mysuru center
                }
            }

            try {
                const res = await fetch(`${BASE_URL}/api/rides/emergency.php`, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        sos_type: selectedSosType,
                        pickup_lat: pickupLat,
                        pickup_lng: pickupLng,
                        pickup_text: pickupText
                    })
                });

                const data = await res.json();
                if (data.success && data.data) {
                    window.location.href = data.data.redirect || `${BASE_URL}/passenger/sos.php?id=${data.data.ride_id}`;
                } else {
                    alert(data.error || 'Failed to dispatch emergency ride.');
                    abortCountdown();
                    btnCancelCountdown.disabled = false;
                }
            } catch (err) {
                alert('Dispatch error: ' + err.message);
                abortCountdown();
                btnCancelCountdown.disabled = false;
            }
        }
    });
})();
