<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>CargoTrace — Live Shipment Tracking</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Plus Jakarta Sans', sans-serif; }
        #map { height: 420px; z-index: 1; }
    </style>
</head>
<body class="bg-slate-50 text-slate-800 antialiased">

    <nav class="bg-slate-900 text-white shadow-lg sticky top-0 z-50">
        <div class="max-w-6xl mx-auto px-6 py-4 flex justify-between items-center">
            <a href="/dashboard" class="flex items-center space-x-3">
                <div class="bg-blue-600 p-2 rounded-lg">
                    <svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/>
                    </svg>
                </div>
                <span class="text-xl font-extrabold tracking-tight">Cargo<span class="text-blue-400">Trace</span></span>
            </a>
            <a href="/dashboard" class="text-sm font-medium text-slate-300 hover:text-white transition flex items-center">
                ← Back to Dashboard
            </a>
        </div>
    </nav>

    <div class="max-w-6xl mx-auto px-6 py-8">
        <!-- Switcher / Search Shipment -->
        <div class="bg-white rounded-2xl p-4 md:p-5 shadow-sm border border-slate-200/80 mb-6 flex flex-col md:flex-row md:items-center md:justify-between gap-4">
            <div class="flex-1">
                <label class="block text-xs font-bold uppercase tracking-wider text-slate-400 mb-1.5">Select Active Shipment</label>
                <select id="shipment-selector" onchange="if(this.value) window.location.href='/tracking-view/' + this.value"
                    class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3.5 py-2.5 text-sm font-semibold text-slate-800 focus:bg-white focus:outline-none focus:ring-2 focus:ring-blue-500">
                    @foreach($allShipments as $item)
                        <option value="{{ $item->shipment_number }}" {{ strtoupper($trackingNumber) === strtoupper($item->shipment_number) ? 'selected' : '' }}>
                            {{ $item->shipment_number }} — {{ $item->cargo_type }}
                        </option>
                    @endforeach
                </select>
            </div>

            <form onsubmit="event.preventDefault(); const val = document.getElementById('manual-track-input').value.trim().toUpperCase(); if(val) window.location.href='/tracking-view/' + val;"
                  class="flex-1 flex items-end gap-2">
                <div class="w-full">
                    <label class="block text-xs font-bold uppercase tracking-wider text-slate-400 mb-1.5">Or Enter Tracking Number</label>
                    <input type="text" id="manual-track-input" value="{{ strtoupper($trackingNumber) }}" placeholder="e.g. TRC-2026-002"
                        class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3.5 py-2.5 text-sm font-medium text-slate-800 focus:bg-white focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <button type="submit" class="px-5 py-2.5 bg-blue-600 text-white text-sm font-semibold rounded-xl hover:bg-blue-700 transition shadow-sm">
                    Track
                </button>
            </form>
        </div>

        <div id="error-banner" class="hidden mb-6 bg-rose-50 border border-rose-200 text-rose-800 px-5 py-4 rounded-2xl text-sm font-semibold">
            Shipment tracking number not found. Please choose another shipment from the dropdown above.
        </div>

        <div class="bg-white rounded-2xl p-6 md:p-8 shadow-sm border border-slate-200/80 mb-6">
            <div class="flex flex-col md:flex-row md:items-center md:justify-between border-b border-slate-100 pb-6 mb-6">
                <div>
                    <span class="text-xs font-bold uppercase tracking-widest text-blue-600">Shipment Waybill</span>
                    <h1 id="resi-number" class="text-3xl font-extrabold text-slate-900 mt-1">Loading...</h1>
                </div>
                <div class="mt-4 md:mt-0">
                    <span id="shipment-status" class="inline-flex items-center px-4 py-1.5 bg-blue-600 text-white rounded-full text-sm font-bold shadow-sm">
                        Loading...
                    </span>
                </div>
            </div>

            <div class="grid grid-cols-4 gap-2 text-center text-xs font-bold mb-8">
                <div id="step-CREATED" class="p-2.5 rounded-xl bg-slate-100 text-slate-400">1. CREATED</div>
                <div id="step-PICKED_UP" class="p-2.5 rounded-xl bg-slate-100 text-slate-400">2. PICKED UP</div>
                <div id="step-IN_TRANSIT" class="p-2.5 rounded-xl bg-slate-100 text-slate-400">3. IN TRANSIT</div>
                <div id="step-DELIVERED" class="p-2.5 rounded-xl bg-slate-100 text-slate-400">4. DELIVERED</div>
            </div>

            <div class="grid grid-cols-2 md:grid-cols-4 gap-6 text-sm">
                <div class="bg-slate-50 p-4 rounded-xl">
                    <p class="text-xs text-slate-400 font-semibold uppercase">Origin Hub</p>
                    <p id="origin" class="font-bold text-slate-800 mt-1">-</p>
                </div>
                <div class="bg-slate-50 p-4 rounded-xl">
                    <p class="text-xs text-slate-400 font-semibold uppercase">Destination Hub</p>
                    <p id="destination" class="font-bold text-slate-800 mt-1">-</p>
                </div>
                <div class="bg-slate-50 p-4 rounded-xl">
                    <p class="text-xs text-slate-400 font-semibold uppercase">Estimated Arrival</p>
                    <p id="expected-arrival" class="font-bold text-slate-800 mt-1">-</p>
                </div>
                <div class="bg-slate-50 p-4 rounded-xl">
                    <p class="text-xs text-slate-400 font-semibold uppercase">Cargo Details</p>
                    <p class="font-bold text-slate-800 mt-1"><span id="cargo-type">-</span> • <span id="weight">-</span> kg</p>
                </div>
            </div>
        </div>

        @if(isset($originWeather) || isset($destinationWeather))
            <div class="bg-white rounded-2xl p-6 shadow-sm border border-slate-200/80 mb-6">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-1 mb-4">
                    <h2 class="text-base font-bold text-slate-800">Hub Weather & Route Advisory</h2>
                    <span class="text-xs text-slate-400">Open-Meteo Telemetry with Safe Fallback</span>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    @foreach([['label' => 'Origin Hub', 'data' => $originWeather ?? []], ['label' => 'Destination Hub', 'data' => $destinationWeather ?? []]] as $hub)
                        @php($w = $hub['data'])
                        <div class="bg-slate-50 border border-slate-200/70 rounded-xl p-4">
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-xs font-bold uppercase tracking-wider text-slate-400">{{ $hub['label'] }}</span>
                                <span class="px-2.5 py-0.5 rounded-full text-xs font-bold {{ !empty($w['available']) ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-700' }}">
                                    {{ !empty($w['available']) ? 'LIVE' : 'FALLBACK' }}
                                </span>
                            </div>

                            <p class="font-bold text-slate-800 mt-1.5">{{ $w['location'] ?? '-' }}</p>

                            @if(!empty($w['available']))
                                <p class="text-sm text-slate-700 mt-2">
                                    Temp: <span class="font-bold">{{ $w['temperature_c'] ?? '-' }}°C</span> •
                                    Wind: <span class="font-bold">{{ $w['wind_speed_kmh'] ?? '-' }} km/h</span>
                                </p>
                            @else
                                <p class="text-xs text-slate-500 mt-2">
                                    {{ $w['reason'] ?? 'External weather unavailable.' }}
                                </p>
                            @endif

                            <p class="text-xs text-slate-600 mt-2">
                                {{ $w['advisory'] ?? 'Standard route monitoring.' }}
                            </p>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif

        <div id="exception-container" class="hidden bg-rose-50 border border-rose-200 rounded-2xl p-5 mb-6 shadow-sm">
            <div class="flex items-start space-x-3">
                <div class="p-2 bg-rose-100 text-rose-600 rounded-xl">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                </div>
                <div>
                    <h3 class="font-bold text-rose-800 text-base">Active Shipment Exception Detected</h3>
                    <ul id="exception-list" class="mt-1 space-y-1 text-sm text-rose-700"></ul>
                </div>
            </div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-5 gap-6">
            <div class="lg:col-span-3 bg-white rounded-2xl p-6 shadow-sm border border-slate-200/80">
                <div class="flex justify-between items-center mb-4">
                    <h2 class="text-base font-bold text-slate-800">Live Geospatial Route</h2>
                    <span class="text-xs text-slate-400">OpenStreetMap Telemetry</span>
                </div>
                <div id="map" class="rounded-xl border border-slate-200 overflow-hidden"></div>
            </div>

            <div class="lg:col-span-2 bg-white rounded-2xl p-6 shadow-sm border border-slate-200/80">
                <h2 class="text-base font-bold text-slate-800 mb-6">Tracking History</h2>
                <div id="timeline-list" class="relative border-l-2 border-blue-200 ml-3 space-y-6"></div>
            </div>
        </div>
    </div>

    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
    <script>
        const trackingNumber = window.location.pathname.split('/').pop();

        fetch(`/track/${trackingNumber}`)
            .then(response => response.json())
            .then(res => {
                if (res.success && res.data) {
                    const data = res.data;
                    const currentStatus = data.status ?? data.current_status ?? 'CREATED';

                    document.getElementById('resi-number').innerText = data.shipment_number;
                    document.getElementById('cargo-type').innerText = data.cargo_type;
                    document.getElementById('shipment-status').innerText = currentStatus;
                    document.getElementById('origin').innerText = `${data.origin.name} (${data.origin.city})`;
                    document.getElementById('destination').innerText = `${data.destination.name} (${data.destination.city})`;
                    document.getElementById('expected-arrival').innerText = data.expected_arrival ?? '-';
                    document.getElementById('weight').innerText = data.weight;

                    const steps = ['CREATED', 'PICKED_UP', 'IN_TRANSIT', 'DELIVERED'];
                    const currentIdx = steps.indexOf(currentStatus);
                    steps.forEach((step, idx) => {
                        const el = document.getElementById(`step-${step}`);
                        if (el) {
                            el.className = idx <= currentIdx && currentIdx !== -1
                                ? 'p-2.5 rounded-xl bg-blue-600 text-white shadow-sm transition'
                                : 'p-2.5 rounded-xl bg-slate-100 text-slate-400';
                        }
                    });

                    if (data.exceptions && data.exceptions.length > 0) {
                        const excContainer = document.getElementById('exception-container');
                        const excList = document.getElementById('exception-list');
                        excContainer.classList.remove('hidden');
                        excList.innerHTML = '';

                        data.exceptions.forEach(exc => {
                            const li = document.createElement('li');
                            li.innerHTML = `<span class="font-bold">[${exc.exception_type}]</span> <span class="px-2 py-0.5 bg-rose-200 text-rose-900 rounded text-xs font-bold">${exc.status}</span> — ${exc.description}`;
                            excList.appendChild(li);
                        });
                    }

                    const originLat = parseFloat(data.origin.latitude ?? -6.2088);
                    const originLng = parseFloat(data.origin.longitude ?? 106.8456);
                    const destLat = parseFloat(data.destination.latitude ?? -7.2575);
                    const destLng = parseFloat(data.destination.longitude ?? 112.7521);

                    const map = L.map('map').setView([originLat, originLng], 6);
                    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                        maxZoom: 19,
                        attribution: '&copy; OpenStreetMap contributors'
                    }).addTo(map);

                    L.marker([originLat, originLng]).addTo(map)
                        .bindPopup(`<b>Origin:</b> ${data.origin.name}`)
                        .openPopup();

                    L.marker([destLat, destLng]).addTo(map)
                        .bindPopup(`<b>Destination:</b> ${data.destination.name}`);

                    const routeLine = L.polyline([
                        [originLat, originLng],
                        [destLat, destLng]
                    ], { color: '#2563eb', weight: 4, dashArray: '8, 8' }).addTo(map);

                    map.fitBounds(routeLine.getBounds(), { padding: [50, 50] });

                    const timelineList = document.getElementById('timeline-list');
                    timelineList.innerHTML = '';
                    const events = data.tracking_events ?? data.trackingEvents ?? [];

                    events.forEach((event, index) => {
                        const isLatest = index === events.length - 1;
                        const statusLabel = event.status ?? event.event_type ?? 'UPDATE';
                        const timeLabel = event.event_time ?? event.occurred_at ?? event.created_at ?? '';
                        const div = document.createElement('div');
                        div.className = 'ml-6 relative';
                        div.innerHTML = `
                            <span class="absolute -left-8 top-1 w-3.5 h-3.5 rounded-full border-2 border-white ${isLatest ? 'bg-blue-600 ring-4 ring-blue-100' : 'bg-slate-400'}"></span>
                            <div class="text-xs font-bold uppercase tracking-wider ${isLatest ? 'text-blue-600' : 'text-slate-600'}">${statusLabel}</div>
                            <p class="text-sm text-slate-700 mt-0.5">${event.description}</p>
                            <span class="text-xs text-slate-400 block mt-1">${timeLabel}</span>
                        `;
                        timelineList.appendChild(div);
                    });
                } else {
                    document.getElementById('error-banner').classList.remove('hidden');
                    document.getElementById('resi-number').innerText = 'Not Found';
                    document.getElementById('shipment-status').innerText = 'UNKNOWN';
                }
            })
            .catch(err => {
                console.error('Error fetching tracking data:', err);
                document.getElementById('error-banner').classList.remove('hidden');
            });
    </script>
</body>
</html>