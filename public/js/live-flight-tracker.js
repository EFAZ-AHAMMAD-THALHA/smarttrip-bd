/**
 * SmartTrip BD - Live Flight & Fleet Tracker JS Engine
 * Handles dynamic AJAX status loading, search filtering, refresh action, and telemetry radar modal.
 */

document.addEventListener('DOMContentLoaded', function () {
    const statusContainer = document.getElementById('liveFlightStatusContainer');
    const refreshBtn = document.getElementById('btnRefreshFlightStatus');
    const searchInput = document.getElementById('flightSearchInput');
    const searchBtn = document.getElementById('btnSearchFlight');
    const lastUpdatedLabel = document.getElementById('flightLastUpdatedText');

    if (!statusContainer) return;

    let currentFlightData = [];

    // 1. Fetch Flight & Fleet Status Data from API
    function fetchFlightStatus(query = '') {
        if (refreshBtn) {
            const icon = refreshBtn.querySelector('i');
            if (icon) icon.classList.add('bx-spin');
            refreshBtn.disabled = true;
        }

        const url = new URL('/api/flight-status', window.location.origin);
        if (query) {
            url.searchParams.append('query', query);
        }

        fetch(url.toString(), {
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'application/json'
            }
        })
        .then(response => response.json())
        .then(res => {
            if (res.success && Array.isArray(res.data)) {
                currentFlightData = res.data;
                renderFlightCards(res.data);
                if (lastUpdatedLabel) {
                    lastUpdatedLabel.innerHTML = `<i class='bx bx-time-five me-1'></i>Updated ${res.timestamp}`;
                }
            } else {
                renderErrorState('Unable to load live flight telemetry.');
            }
        })
        .catch(err => {
            console.error('Flight Status Fetch Error:', err);
            renderErrorState('Network error fetching flight updates.');
        })
        .finally(() => {
            if (refreshBtn) {
                const icon = refreshBtn.querySelector('i');
                if (icon) icon.classList.remove('bx-spin');
                refreshBtn.disabled = false;
            }
        });
    }

    // 2. Render Dynamic Flight Status Cards
    function renderFlightCards(flights) {
        if (flights.length === 0) {
            statusContainer.innerHTML = `
                <div class="p-4 text-center fr-empty">
                    <i class='bx bx-search-alt fs-2 mb-1 d-block'></i>
                    <div class="small fw-semibold">No matching flights or fleets found</div>
                    <div class="small opacity-75">Try searching another flight code (e.g. BG-401, BS-201)</div>
                </div>
            `;
            return;
        }

        let html = '';
        flights.slice(0, 3).forEach(flight => {
            let statusClass = 'is-ontime';
            if (flight.status === 'BOARDING') statusClass = 'is-boarding';
            else if (flight.status === 'IN FLIGHT') statusClass = 'is-inflight';
            else if (flight.status === 'DELAYED') statusClass = 'is-delayed';

            const isBookable = flight.is_bookable && flight.status !== 'BOARDING' && flight.status !== 'IN FLIGHT';
            const bookUrl = `/booking?title=${encodeURIComponent(flight.airline + ' ' + flight.flight_number)}&from_location=${encodeURIComponent(flight.origin.split(' ')[0])}&to_location=${encodeURIComponent(flight.destination.split(' ')[0])}&price=${flight.price}&type=flight`;
            const actionButtonHtml = isBookable
                ? `<a href="${bookUrl}" class="fr-btn fr-btn-book">Book</a>`
                : `<span class="fr-closed" title="Booking closed past boarding time"><i class='bx bx-lock-alt'></i>Closed</span>`;

            html += `
                <div class="fr-item">
                    <div class="fr-row">
                        <div class="fr-meta"><i class='bx bxs-plane-alt'></i>${flight.flight_number} · ${flight.airline}</div>
                        <div class="fr-price">৳${Number(flight.price).toLocaleString()}</div>
                    </div>
                    <div class="fr-row">
                        <div class="fr-route">${flight.origin} <i class='bx bx-right-arrow-alt'></i> ${flight.destination}</div>
                        <span class="fr-status ${statusClass}">${flight.status}</span>
                    </div>
                    <div class="fr-row fr-foot">
                        <div class="fr-facts">
                            <span><i class='bx bx-time-five'></i>${flight.departure_time}</span>
                            <span><i class='bx bx-door-open'></i>Gate ${flight.gate}</span>
                        </div>
                        <div class="fr-actions">
                            <button type="button" class="fr-btn btn-track-flight" data-id="${flight.id}">Track</button>
                            ${actionButtonHtml}
                        </div>
                    </div>
                </div>
            `;
        });

        statusContainer.innerHTML = html;
        attachTrackModalListeners();
    }

    function renderErrorState(message) {
        statusContainer.innerHTML = `
            <div class="p-3 text-center text-danger-subtle bg-danger bg-opacity-20 rounded-3 border border-danger border-opacity-20">
                <i class='bx bx-error-circle fs-3 mb-1'></i>
                <div class="small fw-semibold">${message}</div>
            </div>
        `;
    }

    // 3. Attach Modal Trigger Listeners for "Track Flight" Action Button
    function attachTrackModalListeners() {
        const trackBtns = statusContainer.querySelectorAll('.btn-track-flight');
        trackBtns.forEach(btn => {
            btn.addEventListener('click', function () {
                const flightId = this.getAttribute('data-id');
                const flight = currentFlightData.find(f => f.id === flightId);
                if (flight) {
                    openFlightModal(flight);
                }
            });
        });
    }

    // 4. Open & Populate Flight Telemetry Modal
    function openFlightModal(flight) {
        const modalEl = document.getElementById('liveFlightModal');
        if (!modalEl) return;

        const isBookable = flight.is_bookable && flight.status !== 'BOARDING' && flight.status !== 'IN FLIGHT';

        document.getElementById('modalFlightTitle').textContent = `${flight.airline} (${flight.flight_number})`;
        document.getElementById('modalFlightRoute').textContent = `${flight.origin} ➔ ${flight.destination}`;
        document.getElementById('modalFlightStatusBadge').className = `badge bg-${flight.status_color} rounded-pill px-3 py-1.5 fs-6`;
        document.getElementById('modalFlightStatusBadge').textContent = flight.status;

        document.getElementById('modalAircraft').textContent = flight.aircraft;
        document.getElementById('modalGate').textContent = `${flight.terminal} / ${flight.gate}`;
        document.getElementById('modalAltitude').textContent = flight.altitude;
        document.getElementById('modalSpeed').textContent = flight.speed;
        document.getElementById('modalDepTime').textContent = flight.departure_time;
        document.getElementById('modalArrTime').textContent = flight.arrival_time;
        document.getElementById('modalSeatsLeft').textContent = isBookable ? `${flight.seats_left} seats available` : `Booking Closed (Gate Closed)`;

        const progressBar = document.getElementById('modalFlightProgressBar');
        if (progressBar) {
            progressBar.style.width = `${flight.progress_pct}%`;
        }

        const bookBtn = document.getElementById('modalBookFlightBtn');
        if (bookBtn) {
            if (isBookable) {
                bookBtn.className = 'btn btn-success px-4 rounded-pill fw-bold';
                bookBtn.removeAttribute('disabled');
                bookBtn.removeAttribute('onclick');
                bookBtn.innerHTML = `<i class='bx bx-check-circle me-1'></i> Book Flight Now`;
                bookBtn.href = `/booking?title=${encodeURIComponent(flight.airline + ' ' + flight.flight_number)}&from_location=${encodeURIComponent(flight.origin.split(' ')[0])}&to_location=${encodeURIComponent(flight.destination.split(' ')[0])}&price=${flight.price}&type=flight`;
            } else {
                bookBtn.className = 'btn btn-secondary px-4 rounded-pill fw-bold opacity-75';
                bookBtn.setAttribute('disabled', 'true');
                bookBtn.setAttribute('onclick', 'return false;');
                bookBtn.innerHTML = `<i class='bx bx-lock-alt me-1'></i> Booking Closed (Gate Closed)`;
                bookBtn.href = '#';
            }
        }

        const bsModal = new bootstrap.Modal(modalEl);
        bsModal.show();
    }

    // 5. Event Listeners
    if (refreshBtn) {
        refreshBtn.addEventListener('click', () => {
            const query = searchInput ? searchInput.value.trim() : '';
            fetchFlightStatus(query);
        });
    }

    if (searchBtn && searchInput) {
        searchBtn.addEventListener('click', (e) => {
            e.preventDefault();
            fetchFlightStatus(searchInput.value.trim());
        });

        searchInput.addEventListener('keyup', (e) => {
            if (e.key === 'Enter') {
                e.preventDefault();
                fetchFlightStatus(searchInput.value.trim());
            }
        });
    }

    // Initial Load
    fetchFlightStatus();
});
