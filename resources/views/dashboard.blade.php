<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>CargoTrace — Global Maritime Dashboard</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=JetBrains+Mono:wght@500;700&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Plus Jakarta Sans', sans-serif; }
        .font-mono-code { font-family: 'JetBrains Mono', monospace; }
        #dash-map { height: 340px; width: 100%; border-radius: 16px; z-index: 1; }
    </style>
</head>
<body class="bg-[#F4F6FB] text-slate-800 antialiased">

@php
    $shipmentList = $shipments ?? collect();
    $locationList = $locations ?? collect();
    $carrierList = $carriers ?? collect();

    $totalShipments = $shipmentList->count();
    $inTransitCount = $shipmentList->where('status', 'IN_TRANSIT')->count();
    $deliveredCount = $shipmentList->where('status', 'DELIVERED')->count();
    $pickedUpCount = $shipmentList->where('status', 'PICKED_UP')->count();
    $createdCount = $shipmentList->whereIn('status', ['CREATED', 'BOOKED'])->count();
    $delayedCount = $shipmentList->filter(function ($s) {
        return ($s->is_delayed ?? false) || ($s->expected_arrival && $s->status !== 'DELIVERED' && \Carbon\Carbon::parse($s->expected_arrival)->isPast());
    })->count();
    $openExceptionsCount = $shipmentList->sum(function ($s) {
        return $s->exceptions ? $s->exceptions->whereIn('status', ['OPEN', 'INVESTIGATING'])->count() : 0;
    });
    $firstShipment = $shipmentList->first();
    $defaultResi = $firstShipment?->shipment_number ?? 'SEA-2026-001';
    $defaultId = $firstShipment?->id ?? 1;

    $vesselNames = [
        1 => 'MV Samudera Nusantara (ID-01)',
        2 => 'MSC Global Voyager (SG-02)',
        3 => 'COSCO Pacific Horizon (CN-03)',
        4 => 'Maersk Malacca Star (DK-04)',
        5 => 'NYK Sakura Maritime (JP-05)',
    ];
@endphp

<div class="min-h-screen flex flex-col lg:flex-row">

    <!-- SIDEBAR SAMPING (TETAP DI DASHBOARD) -->
    <aside class="w-full lg:w-72 bg-[#0B1120] text-slate-300 flex flex-col justify-between lg:fixed lg:inset-y-0 lg:left-0 z-40 border-r border-slate-800">
        <div>
            <div class="px-6 py-6 flex items-center justify-between border-b border-slate-800">
                <button type="button" onclick="switchTab('overview')" class="flex items-center gap-3 text-left">
                    <div class="w-10 h-10 rounded-xl bg-gradient-to-br from-blue-500 to-cyan-400 flex items-center justify-center text-white font-extrabold">
                        CT
                    </div>
                    <div>
                        <span class="text-lg font-extrabold text-white block leading-none">CargoTrace</span>
                        <span class="text-[11px] uppercase tracking-wider text-slate-400 mt-1 block">Global Maritime Grid</span>
                    </div>
                </button>
                <button type="button" onclick="document.getElementById('side-nav').classList.toggle('hidden')" class="lg:hidden px-2.5 py-1.5 rounded-lg bg-slate-800 text-xs text-white">
                    Menu
                </button>
            </div>

            <nav id="side-nav" class="hidden lg:block px-4 py-6 space-y-2">
                <button type="button" id="nav-overview" onclick="switchTab('overview')"
                    class="nav-btn w-full flex items-center justify-between px-4 py-3 rounded-xl bg-blue-600/20 text-white border border-blue-500/30 font-semibold text-sm text-left">
                    <span>Voyage Overview</span>
                    <span class="text-xs font-mono-code bg-slate-800 px-2 py-0.5 rounded">{{ $totalShipments }}</span>
                </button>

                <button type="button" id="nav-tracking" onclick="switchTab('tracking')"
                    class="nav-btn w-full flex items-center justify-between px-4 py-3 rounded-xl text-slate-300 hover:bg-slate-800 hover:text-white font-medium text-sm text-left">
                    <span>Vessel & Cargo Tracking</span>
                    <span class="text-[10px] font-bold px-2 py-0.5 rounded-full bg-cyan-500/20 text-cyan-300">LIVE</span>
                </button>

                <button type="button" id="nav-dispatch" onclick="switchTab('dispatch')"
                    class="nav-btn w-full flex items-center justify-between px-4 py-3 rounded-xl text-slate-300 hover:bg-slate-800 hover:text-white font-medium text-sm text-left">
                    <span>+ New Sea Shipment</span>
                </button>

                <button type="button" id="nav-hubs" onclick="switchTab('hubs')"
                    class="nav-btn w-full flex items-center justify-between px-4 py-3 rounded-xl text-slate-300 hover:bg-slate-800 hover:text-white font-medium text-sm text-left">
                    <span>World Ports</span>
                    <span class="text-xs font-mono-code bg-slate-800 px-2 py-0.5 rounded">{{ $locationList->count() }}</span>
                </button>

                <button type="button" id="nav-carriers" onclick="switchTab('carriers')"
                    class="nav-btn w-full flex items-center justify-between px-4 py-3 rounded-xl text-slate-300 hover:bg-slate-800 hover:text-white font-medium text-sm text-left">
                    <span>Vessels & Carriers</span>
                    <span class="text-xs font-mono-code bg-slate-800 px-2 py-0.5 rounded">5</span>
                </button>

                <button type="button" id="nav-audit" onclick="switchTab('audit')"
                    class="nav-btn w-full flex items-center justify-between px-4 py-3 rounded-xl text-slate-300 hover:bg-slate-800 hover:text-white font-medium text-sm text-left">
                    <span>Audit Log</span>
                    <span class="text-[10px] font-bold px-2 py-0.5 rounded-full bg-emerald-500/20 text-emerald-300">LOG</span>
                </button>
            </nav>
        </div>

        <div class="p-4 border-t border-slate-800 space-y-3">
            <div class="bg-slate-900 rounded-xl p-3 text-xs text-slate-300 border border-slate-800">
                <div class="font-bold text-white truncate">{{ auth()->user()->name ?? 'Maritime Operator' }}</div>
                <div class="text-[11px] text-slate-400 truncate">{{ auth()->user()->email ?? '' }}</div>
            </div>

            <form action="/logout" method="POST">
                @csrf
                <button type="submit"
                    class="w-full py-2 px-3 rounded-xl bg-rose-500/15 hover:bg-rose-500/25 text-rose-300 border border-rose-500/30 text-xs font-bold transition">
                    Logout
                </button>
            </form>

            <div class="hidden lg:block bg-slate-900/70 rounded-xl p-3 text-[11px] text-slate-400">
                <span class="text-emerald-400 font-bold">● Active Workspace</span> — International Shipping Mode.
            </div>
        </div>
    </aside>

    <!-- AREA KONTEN DASHBOARD -->
    <main class="flex-1 lg:pl-72">
        <header class="sticky top-0 z-30 bg-white/90 backdrop-blur border-b border-slate-200 px-6 lg:px-10 py-4">
            <div class="max-w-7xl mx-auto flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <div>
                    <p id="header-kicker" class="text-xs font-bold uppercase tracking-wider text-blue-600">CargoTrace Maritime Control</p>
                    <h1 id="header-title" class="text-2xl font-extrabold text-slate-900">Voyage Overview</h1>
                </div>

                <div class="flex items-center gap-2">
                    <input type="text" id="quick-resi-input" value="{{ $defaultResi }}" placeholder="No. B/L / Resi (mis. SEA-2026-001)"
                        class="w-56 px-3.5 py-2 text-sm bg-slate-100 border border-slate-200 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-blue-500">
                    <button type="button" onclick="openTrackingFor(document.getElementById('quick-resi-input').value)"
                        class="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white text-sm font-bold rounded-xl">
                        Lacak Kapal
                    </button>
                </div>
            </div>
        </header>

        <div class="max-w-7xl mx-auto px-6 lg:px-10 py-8 space-y-8">

            @if(session('success'))
                <div class="bg-emerald-50 border border-emerald-200 text-emerald-800 px-5 py-3.5 rounded-2xl text-sm font-semibold">
                    {{ session('success') }}
                </div>
            @endif

            @if($errors->any())
                <div class="bg-rose-50 border border-rose-200 text-rose-800 px-5 py-3.5 rounded-2xl text-sm">
                    <ul class="list-disc list-inside">
                        @foreach($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <!-- KPI CARDS -->
            <section class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-5 gap-4">
                <div class="rounded-2xl bg-gradient-to-br from-slate-900 to-indigo-950 text-white p-5 shadow">
                    <p class="text-xs font-bold uppercase text-slate-300">Total Sea Shipments</p>
                    <p class="text-3xl font-extrabold mt-2 font-mono-code">{{ $totalShipments }}</p>
                </div>
                <div class="bg-white rounded-2xl p-5 border border-slate-200">
                    <p class="text-xs font-bold uppercase text-slate-400">At Sea / In Transit</p>
                    <p class="text-3xl font-extrabold mt-2 font-mono-code text-blue-600">{{ $inTransitCount }}</p>
                </div>
                <div class="bg-white rounded-2xl p-5 border border-slate-200">
                    <p class="text-xs font-bold uppercase text-slate-400">Delivered at Port</p>
                    <p class="text-3xl font-extrabold mt-2 font-mono-code text-emerald-600">{{ $deliveredCount }}</p>
                </div>
                <div class="bg-white rounded-2xl p-5 border border-slate-200">
                    <p class="text-xs font-bold uppercase text-slate-400">Delayed Voyages</p>
                    <p class="text-3xl font-extrabold mt-2 font-mono-code text-amber-600">{{ $delayedCount }}</p>
                </div>
                <div class="bg-white rounded-2xl p-5 border border-slate-200">
                    <p class="text-xs font-bold uppercase text-slate-400">Port Exceptions</p>
                    <p class="text-3xl font-extrabold mt-2 font-mono-code text-rose-600">{{ $openExceptionsCount }}</p>
                </div>
            </section>

            <!-- PANEL 1: OVERVIEW -->
            <div id="panel-overview" class="tab-panel space-y-6">
                <div class="grid grid-cols-1 xl:grid-cols-12 gap-6">
                    <div class="xl:col-span-4 bg-white rounded-2xl p-6 border border-slate-200">
                        <h2 class="text-base font-extrabold text-slate-900 mb-4">Vessel & Cargo Status</h2>
                        <div class="h-52">
                            <canvas id="shipmentStatusChart"></canvas>
                        </div>
                    </div>

                    <div class="xl:col-span-8 bg-white rounded-2xl border border-slate-200 overflow-hidden">
                        <div class="p-6 border-b border-slate-100 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                            <h2 class="text-base font-extrabold text-slate-900">International Cargo Manifest</h2>
                            <div class="flex gap-2">
                                <input type="text" id="table-search" onkeyup="filterShipments()" placeholder="Filter B/L / port / negara..."
                                    class="bg-slate-50 border border-slate-300 rounded-xl px-3.5 py-2 text-sm">
                                <select id="status-filter" onchange="filterShipments()" class="bg-slate-50 border border-slate-300 rounded-xl px-3 py-2 text-sm">
                                    <option value="">All Status</option>
                                    <option value="CREATED">CREATED</option>
                                    <option value="PICKED_UP">PICKED_UP</option>
                                    <option value="IN_TRANSIT">IN_TRANSIT</option>
                                    <option value="DELIVERED">DELIVERED</option>
                                </select>
                            </div>
                        </div>

                        <div class="overflow-x-auto">
                            <table class="w-full text-left border-collapse">
                                <thead>
                                    <tr class="bg-slate-50 border-b border-slate-200 text-xs font-bold uppercase text-slate-500">
                                        <th class="py-3 px-5">Waybill / B/L</th>
                                        <th class="py-3 px-4">Origin Port → Destination Port</th>
                                        <th class="py-3 px-4">Status</th>
                                        <th class="py-3 px-5 text-right">Action</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100 text-sm">
                                    @foreach($shipmentList as $item)
                                        <tr class="shipment-row hover:bg-slate-50"
                                            data-search="{{ strtolower($item->shipment_number . ' ' . ($item->origin->name ?? '') . ' ' . ($item->origin->city ?? '') . ' ' . ($item->origin->country ?? '') . ' ' . ($item->destination->name ?? '') . ' ' . ($item->destination->city ?? '') . ' ' . ($item->destination->country ?? '')) }}"
                                            data-status="{{ $item->status }}">
                                            <td class="py-3.5 px-5 font-mono-code font-bold">{{ $item->shipment_number }}</td>
                                            <td class="py-3.5 px-4">
                                                {{ $item->origin->city ?? ($item->origin->name ?? '-') }}
                                                @if(!empty($item->origin->country)) ({{ $item->origin->country }}) @endif
                                                →
                                                {{ $item->destination->city ?? ($item->destination->name ?? '-') }}
                                                @if(!empty($item->destination->country)) ({{ $item->destination->country }}) @endif
                                            </td>
                                            <td class="py-3.5 px-4 font-bold text-xs">{{ $item->status }}</td>
                                            <td class="py-3.5 px-5 text-right">
                                                <button type="button" onclick="openTrackingFor('{{ $item->shipment_number }}')"
                                                    class="px-3 py-1.5 rounded-lg bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold">
                                                    Track Voyage →
                                                </button>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            <!-- PANEL 2: LIVE TRACKING + UPDATE STATUS -->
            <div id="panel-tracking" class="tab-panel hidden space-y-6">
                <div class="bg-white rounded-2xl p-6 border border-slate-200 space-y-5">
                    <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4 border-b border-slate-100 pb-4">
                        <div>
                            <span class="text-xs font-bold uppercase text-cyan-600">Global Maritime Telemetry</span>
                            <h2 id="track-resi-title" class="text-xl font-extrabold text-slate-900 font-mono-code mt-0.5">{{ $defaultResi }}</h2>
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            <select id="track-select" onchange="openTrackingFor(this.value)" class="bg-slate-50 border border-slate-300 rounded-xl px-3 py-2 text-sm">
                                @foreach($shipmentList as $item)
                                    <option value="{{ $item->shipment_number }}">{{ $item->shipment_number }} ({{ $item->origin->city ?? '-' }} → {{ $item->destination->city ?? '-' }})</option>
                                @endforeach
                            </select>
                            <span id="track-status-badge" class="px-3.5 py-1.5 rounded-full bg-blue-600 text-white text-xs font-bold">LOADING</span>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 text-sm">
                        <div class="bg-slate-50 p-4 rounded-xl border border-slate-200/70">
                            <span class="text-[11px] font-bold uppercase text-slate-400 block">Origin Port</span>
                            <span id="track-origin" class="font-bold text-slate-800 mt-1 block">-</span>
                        </div>
                        <div class="bg-slate-50 p-4 rounded-xl border border-slate-200/70">
                            <span class="text-[11px] font-bold uppercase text-slate-400 block">Destination Port</span>
                            <span id="track-destination" class="font-bold text-slate-800 mt-1 block">-</span>
                        </div>
                        <div class="bg-slate-50 p-4 rounded-xl border border-slate-200/70">
                            <span class="text-[11px] font-bold uppercase text-slate-400 block">Estimated Arrival (ETA)</span>
                            <span id="track-eta" class="font-mono-code font-bold text-slate-800 mt-1 block">-</span>
                        </div>
                        <div class="bg-slate-50 p-4 rounded-xl border border-slate-200/70">
                            <span class="text-[11px] font-bold uppercase text-slate-400 block">Container / Cargo</span>
                            <span id="track-cargo" class="font-bold text-slate-800 mt-1 block">-</span>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
                        <div class="lg:col-span-7">
                            <div id="dash-map"></div>
                        </div>

                        <div class="lg:col-span-5 space-y-5">
                            <!-- FORM UPDATE STATUS PELAYARAN -->
                            <div class="bg-slate-50 rounded-2xl p-5 border border-slate-200/80">
                                <h3 class="text-xs font-extrabold uppercase tracking-wider text-slate-700 mb-3">Update Voyage & Cargo Status</h3>
                                <form id="update-status-form" method="POST" action="/dashboard/shipments/{{ $defaultId }}/status" class="space-y-3">
                                    @csrf
                                    @method('PATCH')

                                    <div>
                                        <label class="block text-[11px] font-bold uppercase text-slate-500 mb-1">Status Baru</label>
                                        <select name="status" id="update-status-select" class="w-full bg-white border border-slate-300 rounded-xl px-3 py-2 text-sm font-semibold text-slate-800">
                                            <option value="PICKED_UP">PICKED_UP (Loaded at Origin Port)</option>
                                            <option value="IN_TRANSIT">IN_TRANSIT (Vessel Sailing)</option>
                                            <option value="DELIVERED" selected>DELIVERED (Arrived at Destination Port)</option>
                                        </select>
                                    </div>

                                    <div>
                                        <label class="block text-[11px] font-bold uppercase text-slate-500 mb-1">Pelabuhan / Posisi Saat Ini</label>
                                        <select name="location_id" class="w-full bg-white border border-slate-300 rounded-xl px-3 py-2 text-sm text-slate-800">
                                            @foreach($locationList as $loc)
                                                <option value="{{ $loc->id }}">{{ $loc->name }} — {{ $loc->city }} ({{ $loc->country ?? 'International' }})</option>
                                            @endforeach
                                        </select>
                                    </div>

                                    <div>
                                        <label class="block text-[11px] font-bold uppercase text-slate-500 mb-1">Catatan Pelayaran / Kapal</label>
                                        <input type="text" name="description" placeholder="Contoh: Kapal MV Nusantara berlayar menuju Singapura / Tiba di pelabuhan"
                                            class="w-full bg-white border border-slate-300 rounded-xl px-3 py-2 text-sm text-slate-800">
                                    </div>

                                    <button type="submit" class="w-full py-2.5 px-4 bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold rounded-xl">
                                        Simpan Perubahan Status
                                    </button>
                                </form>
                            </div>

                            <!-- RIWAYAT TRACKING -->
                            <div class="bg-slate-50 rounded-2xl p-5 border border-slate-200/80">
                                <h3 class="text-xs font-extrabold uppercase tracking-wider text-slate-700 mb-3">Voyage Event Log</h3>
                                <div id="track-history-list" class="space-y-2.5 text-sm max-h-60 overflow-y-auto"></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- PANEL 3: NEW SHIPMENT -->
            <div id="panel-dispatch" class="tab-panel hidden">
                <div class="bg-white rounded-2xl p-6 border border-slate-200 max-w-4xl">
                    <h2 class="text-lg font-extrabold text-slate-900 mb-4">Dispatch New International Sea Shipment</h2>
                    <form action="/dashboard/shipments" method="POST" class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        @csrf
                        <input type="hidden" name="status" value="CREATED">

                        <div>
                            <label class="block text-xs font-bold uppercase text-slate-500 mb-1">Waybill / B/L Number</label>
                            <input type="text" name="shipment_number"
                                value="SEA-{{ date('Y') }}-{{ str_pad(($totalShipments ?? 0) + 1, 3, '0', STR_PAD_LEFT) }}"
                                required
                                class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3.5 py-2.5 text-sm font-mono-code">
                        </div>

                        <div>
                            <label class="block text-xs font-bold uppercase text-slate-500 mb-1">Origin Port (Pelabuhan Asal)</label>
                            <select name="origin_id" required class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3.5 py-2.5 text-sm">
                                @foreach($locationList as $loc)
                                    <option value="{{ $loc->id }}">{{ $loc->name }} — {{ $loc->city }} ({{ $loc->country ?? 'ID' }})</option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label class="block text-xs font-bold uppercase text-slate-500 mb-1">Destination Port (Pelabuhan Tujuan)</label>
                            <select name="destination_id" required class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3.5 py-2.5 text-sm">
                                @foreach($locationList as $loc)
                                    <option value="{{ $loc->id }}">{{ $loc->name }} — {{ $loc->city }} ({{ $loc->country ?? 'Global' }})</option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label class="block text-xs font-bold uppercase text-slate-500 mb-1">Shipping Line / Vessel</label>
                            <select name="carrier_id" required class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3.5 py-2.5 text-sm">
                                @foreach($carrierList as $carrier)
                                    <option value="{{ $carrier->id }}">
                                        {{ $vesselNames[$carrier->id] ?? ('MV Maritime Carrier #' . $carrier->id) }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="block text-xs font-bold uppercase text-slate-500 mb-1">Container / Cargo Type</label>
                                <select name="cargo_type" class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3 py-2.5 text-sm">
                                    <option value="20ft Dry Container">20ft Dry Container</option>
                                    <option value="40ft High Cube">40ft High Cube</option>
                                    <option value="Reefer (Cold Chain)">Reefer (Cold Chain)</option>
                                    <option value="Bulk Cargo">Bulk Cargo</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-xs font-bold uppercase text-slate-500 mb-1">Gross Weight (ton / kg)</label>
                                <input type="number" step="0.1" min="0.1" name="weight" value="12.5" required
                                    class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3.5 py-2.5 text-sm">
                            </div>
                        </div>

                        <div>
                            <label class="block text-xs font-bold uppercase text-slate-500 mb-1">Estimated Arrival (ETA)</label>
                            <input type="datetime-local" name="expected_arrival" value="{{ now()->addDays(5)->format('Y-m-d\TH:i') }}"
                                class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3.5 py-2.5 text-sm">
                        </div>

                        <div class="md:col-span-2 flex justify-end">
                            <button type="submit" class="py-2.5 px-6 bg-blue-600 hover:bg-blue-700 text-white font-bold text-sm rounded-xl">
                                + Create Sea Shipment
                            </button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- PANEL 4: WORLD PORTS -->
            <div id="panel-hubs" class="tab-panel hidden">
                <div class="bg-white rounded-2xl p-6 border border-slate-200">
                    <h2 class="text-lg font-extrabold text-slate-900 mb-4">Registered International Seaports ({{ $locationList->count() }})</h2>
                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                        @foreach($locationList as $loc)
                            <div class="p-4 rounded-xl bg-slate-50 border border-slate-200/80">
                                <p class="font-bold text-slate-900 text-sm">{{ $loc->name }}</p>
                                <p class="text-xs text-blue-600 font-semibold mt-0.5">{{ $loc->city }}, {{ $loc->country ?? 'International' }}</p>
                                <p class="text-[11px] font-mono-code text-slate-400 mt-2">
                                    Lat: {{ $loc->latitude ?? '-' }} | Lng: {{ $loc->longitude ?? '-' }}
                                </p>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>

            <!-- PANEL 5: VESSELS & CARRIERS -->
            <div id="panel-carriers" class="tab-panel hidden space-y-6">
                <div class="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm">
                    <div class="flex items-center justify-between mb-4">
                        <div>
                            <p class="text-xs font-bold uppercase tracking-wider text-blue-600">Fleet & Carrier Registry</p>
                            <h3 class="text-lg font-extrabold text-slate-900">Daftar Kapal & Perusahaan Pelayaran</h3>
                        </div>
                        <span class="text-xs font-semibold px-3 py-1 rounded-full bg-slate-100 text-slate-700">
                            Active Sea Fleet
                        </span>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="w-full text-left border-collapse text-sm">
                            <thead>
                                <tr class="border-b border-slate-200 text-xs uppercase text-slate-500">
                                    <th class="py-3 px-4">Kode</th>
                                    <th class="py-3 px-4">Nama Kapal / Vessel</th>
                                    <th class="py-3 px-4">Moda</th>
                                    <th class="py-3 px-4">Status Operasional</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <tr>
                                    <td class="py-3 px-4 font-mono-code text-xs font-semibold">ID-01</td>
                                    <td class="py-3 px-4 font-semibold text-slate-800">MV Samudera Nusantara</td>
                                    <td class="py-3 px-4">SEA</td>
                                    <td class="py-3 px-4"><span class="px-2.5 py-1 text-xs font-bold rounded-full bg-emerald-100 text-emerald-700">ACTIVE</span></td>
                                </tr>
                                <tr>
                                    <td class="py-3 px-4 font-mono-code text-xs font-semibold">SG-02</td>
                                    <td class="py-3 px-4 font-semibold text-slate-800">MSC Global Voyager</td>
                                    <td class="py-3 px-4">SEA</td>
                                    <td class="py-3 px-4"><span class="px-2.5 py-1 text-xs font-bold rounded-full bg-emerald-100 text-emerald-700">ACTIVE</span></td>
                                </tr>
                                <tr>
                                    <td class="py-3 px-4 font-mono-code text-xs font-semibold">CN-03</td>
                                    <td class="py-3 px-4 font-semibold text-slate-800">COSCO Pacific Horizon</td>
                                    <td class="py-3 px-4">SEA</td>
                                    <td class="py-3 px-4"><span class="px-2.5 py-1 text-xs font-bold rounded-full bg-blue-100 text-blue-700">IN VOYAGE</span></td>
                                </tr>
                                <tr>
                                    <td class="py-3 px-4 font-mono-code text-xs font-semibold">DK-04</td>
                                    <td class="py-3 px-4 font-semibold text-slate-800">Maersk Malacca Star</td>
                                    <td class="py-3 px-4">SEA</td>
                                    <td class="py-3 px-4"><span class="px-2.5 py-1 text-xs font-bold rounded-full bg-emerald-100 text-emerald-700">ACTIVE</span></td>
                                </tr>
                                <tr>
                                    <td class="py-3 px-4 font-mono-code text-xs font-semibold">JP-05</td>
                                    <td class="py-3 px-4 font-semibold text-slate-800">NYK Sakura Maritime</td>
                                    <td class="py-3 px-4">SEA</td>
                                    <td class="py-3 px-4"><span class="px-2.5 py-1 text-xs font-bold rounded-full bg-amber-100 text-amber-700">STANDBY</span></td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- PANEL 6: AUDIT LOG -->
            <div id="panel-audit" class="tab-panel hidden space-y-6">
                <div class="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm">
                    <div class="flex items-center justify-between mb-4">
                        <div>
                            <p class="text-xs font-bold uppercase tracking-wider text-blue-600">System & Voyage Trail</p>
                            <h3 class="text-lg font-extrabold text-slate-900">Audit Log & Riwayat Aktivitas</h3>
                        </div>
                        <button type="button" onclick="clearLocalAuditLog()" class="text-xs font-semibold px-3 py-1.5 rounded-lg border border-slate-300 text-slate-600 hover:bg-slate-50">
                            Bersihkan Log Lokal
                        </button>
                    </div>

                    <ul id="audit-log-list" class="divide-y divide-slate-100 text-sm">
                        <li class="py-3 flex items-center justify-between gap-4">
                            <div>
                                <span class="font-semibold text-slate-800">Sistem CargoTrace aktif</span>
                                <p class="text-xs text-slate-500">Pemantauan rute pelayaran, status kargo, dan koordinat pelabuhan siap digunakan.</p>
                            </div>
                            <span class="text-xs font-mono-code text-slate-400">SYSTEM</span>
                        </li>
                    </ul>
                </div>
            </div>

        </div>
    </main>
</div>

<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script>
    const vesselLookup = @json($vesselNames);
    let dashMap = null;
    let routeLayerGroup = null;

    const tabMeta = {
        overview: { kicker: 'CargoTrace Maritime Control', title: 'Voyage Overview' },
        tracking: { kicker: 'Global Maritime Telemetry', title: 'Vessel & Cargo Tracking' },
        dispatch: { kicker: 'Bill of Lading Creation', title: 'Dispatch New Sea Shipment' },
        hubs: { kicker: 'Global Shipping Terminals', title: 'World Ports' },
        carriers: { kicker: 'Fleet & Carrier Registry', title: 'Vessels & Carriers' },
        audit: { kicker: 'System & Voyage Trail', title: 'Audit Log' }
    };

    function switchTab(tabName) {
        document.querySelectorAll('.tab-panel').forEach(el => el.classList.add('hidden'));
        const activePanel = document.getElementById('panel-' + tabName);
        if (activePanel) activePanel.classList.remove('hidden');

        document.querySelectorAll('.nav-btn').forEach(btn => {
            btn.className = 'nav-btn w-full flex items-center justify-between px-4 py-3 rounded-xl text-slate-300 hover:bg-slate-800 hover:text-white font-medium text-sm text-left';
        });
        const activeBtn = document.getElementById('nav-' + tabName);
        if (activeBtn) {
            activeBtn.className = 'nav-btn w-full flex items-center justify-between px-4 py-3 rounded-xl bg-blue-600/20 text-white border border-blue-500/30 font-semibold text-sm text-left';
        }

        if (tabMeta[tabName]) {
            document.getElementById('header-kicker').innerText = tabMeta[tabName].kicker;
            document.getElementById('header-title').innerText = tabMeta[tabName].title;
        }

        if (tabName === 'tracking') {
            const currentResi = document.getElementById('track-resi-title').innerText.trim() || '{{ $defaultResi }}';
            loadTrackingData(currentResi);
            setTimeout(() => { if (dashMap) dashMap.invalidateSize(); }, 150);
        }
    }

    function openTrackingFor(resi) {
        const clean = (resi || '').trim().toUpperCase();
        if (!clean) return;
        document.getElementById('track-resi-title').innerText = clean;
        const sel = document.getElementById('track-select');
        if (sel) sel.value = clean;
        switchTab('tracking');
        loadTrackingData(clean);
    }

    function toNum(v, fb) {
        const n = parseFloat(v);
        return Number.isFinite(n) ? n : fb;
    }

    function recordAuditLog(actionTitle, detailText) {
        const listEl = document.getElementById('audit-log-list');
        if (!listEl) return;

        const nowTime = new Date().toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' });
        const li = document.createElement('li');
        li.className = 'py-3 flex items-center justify-between gap-4';
        li.innerHTML = `
            <div>
                <span class="font-semibold text-slate-800">${actionTitle}</span>
                <p class="text-xs text-slate-500">${detailText}</p>
            </div>
            <span class="text-xs font-mono-code text-slate-500">${nowTime}</span>
        `;
        listEl.prepend(li);
    }

    function clearLocalAuditLog() {
        const listEl = document.getElementById('audit-log-list');
        if (!listEl) return;
        listEl.innerHTML = `<li class="py-3 text-xs text-slate-400">Belum ada aktivitas baru tercatat.</li>`;
    }

    function createVesselIcon(label = '') {
        return L.divIcon({
            html: `
                <div style="display:flex;flex-direction:column;align-items:center;transform:translate(-50%,-50%);">
                    <div style="
                        width:38px;height:38px;border-radius:9999px;
                        background:#0f172a;border:2px solid #38bdf8;
                        box-shadow:0 4px 12px rgba(15,23,42,0.35);
                        display:flex;align-items:center;justify-content:center;
                        font-size:20px;line-height:1;
                    ">🚢</div>
                    ${label ? `<span style="margin-top:3px;background:#0f172a;color:#fff;font-size:10px;font-weight:700;padding:1px 6px;border-radius:9999px;white-space:nowrap;">${label}</span>` : ''}
                </div>
            `,
            className: 'custom-vessel-marker',
            iconSize: [38, 38],
            iconAnchor: [0, 0]
        });
    }

    function getStatusProgress(status) {
        switch ((status || '').toUpperCase()) {
            case 'CREATED':
            case 'BOOKED':
                return 0.12;
            case 'PICKED_UP':
                return 0.28;
            case 'IN_TRANSIT':
                return 0.6;
            case 'DELIVERED':
                return 0.9;
            default:
                return 0.5;
        }
    }

    function loadTrackingData(resi) {
        fetch(`/track/${encodeURIComponent(resi)}`, { headers: { 'Accept': 'application/json' } })
            .then(r => r.json())
            .then(res => {
                if (!res || !res.success || !res.data) {
                    document.getElementById('track-status-badge').innerText = 'NOT FOUND';
                    return;
                }
                const d = res.data;
                const vesselLabel = vesselLookup[d.carrier_id] || d.carrier?.name || 'MV Maritime Vessel';

                document.getElementById('track-resi-title').innerText = d.shipment_number ?? resi;
                document.getElementById('track-status-badge').innerText = d.status ?? 'UNKNOWN';
                document.getElementById('track-origin').innerText = d.origin ? `${d.origin.name ?? '-'} (${d.origin.city ?? '-'}${d.origin.country ? ', ' + d.origin.country : ''})` : '-';
                document.getElementById('track-destination').innerText = d.destination ? `${d.destination.name ?? '-'} (${d.destination.city ?? '-'}${d.destination.country ? ', ' + d.destination.country : ''})` : '-';
                document.getElementById('track-eta').innerText = d.expected_arrival ?? '-';
                document.getElementById('track-cargo').innerText = `${vesselLabel} • ${d.cargo_type ?? 'Container'} • ${d.weight ?? '-'}`;

                const updateForm = document.getElementById('update-status-form');
                if (updateForm && d.id) {
                    updateForm.action = `/dashboard/shipments/${d.id}/status`;
                }

                const listEl = document.getElementById('track-history-list');
                listEl.innerHTML = '';
                const events = d.tracking_events ?? d.trackingEvents ?? [];
                if (events.length === 0) {
                    listEl.innerHTML = '<p class="text-slate-400 text-xs">Belum ada riwayat pelayaran.</p>';
                } else {
                    events.forEach(ev => {
                        const row = document.createElement('div');
                        row.className = 'bg-white p-3 rounded-xl border border-slate-200/80';
                        row.innerHTML = `
                            <div class="text-xs font-bold text-blue-600">${ev.status ?? 'UPDATE'}</div>
                            <div class="text-slate-700 text-xs mt-0.5">${ev.description ?? ''}</div>
                            <div class="text-[11px] font-mono-code text-slate-400 mt-1">${ev.event_time ?? ev.created_at ?? ''}</div>
                        `;
                        listEl.appendChild(row);
                    });
                }

                const oLat = toNum(d.origin?.latitude, 5.1801);
                const oLng = toNum(d.origin?.longitude, 97.1507);
                const dLat = toNum(d.destination?.latitude, 1.2644);
                const dLng = toNum(d.destination?.longitude, 103.8221);

                if (!dashMap) {
                    dashMap = L.map('dash-map').setView([oLat, oLng], 4);
                    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                        maxZoom: 19,
                        attribution: '&copy; OpenStreetMap contributors'
                    }).addTo(dashMap);
                    routeLayerGroup = L.layerGroup().addTo(dashMap);
                }

                routeLayerGroup.clearLayers();
                L.marker([oLat, oLng]).addTo(routeLayerGroup).bindPopup(`<b>Origin Port:</b> ${d.origin?.name ?? 'Origin'}`);
                L.marker([dLat, dLng]).addTo(routeLayerGroup).bindPopup(`<b>Destination Port:</b> ${d.destination?.name ?? 'Destination'}`);
                const line = L.polyline([[oLat, oLng], [dLat, dLng]], { color: '#0284c7', weight: 4, dashArray: '8,8' }).addTo(routeLayerGroup);

                const ratio = getStatusProgress(d.status);
                const shipLat = oLat + (dLat - oLat) * ratio;
                const shipLng = oLng + (dLng - oLng) * ratio;

                L.marker([shipLat, shipLng], {
                    icon: createVesselIcon(d.shipment_number ?? resi)
                }).addTo(routeLayerGroup).bindPopup(`<b>${vesselLabel}</b><br>B/L: ${d.shipment_number ?? resi} (${d.status ?? 'ACTIVE'})`);

                dashMap.fitBounds(line.getBounds(), { padding: [40, 40] });
                setTimeout(() => dashMap.invalidateSize(), 150);

                recordAuditLog(`Tracking ${d.shipment_number ?? resi}`, `${vesselLabel} • Status: ${d.status ?? '-'}`);
            })
            .catch(() => {
                document.getElementById('track-status-badge').innerText = 'ERROR';
            });
    }

    const ctx = document.getElementById('shipmentStatusChart');
    if (ctx) {
        new Chart(ctx, {
            type: 'doughnut',
            data: {
                labels: ['Created/Booked', 'Picked Up', 'In Transit', 'Delivered'],
                datasets: [{
                    data: [{{ $createdCount }}, {{ $pickedUpCount }}, {{ $inTransitCount }}, {{ $deliveredCount }}],
                    backgroundColor: ['#94a3b8', '#f59e0b', '#2563eb', '#10b981'],
                    borderWidth: 0
                }]
            },
            options: { responsive: true, maintainAspectRatio: false }
        });
    }

    function filterShipments() {
        const query = document.getElementById('table-search').value.toLowerCase().trim();
        const status = document.getElementById('status-filter').value;
        document.querySelectorAll('.shipment-row').forEach(row => {
            const matchText = !query || row.dataset.search.includes(query);
            const matchStatus = !status || row.dataset.status === status;
            row.style.display = (matchText && matchStatus) ? '' : 'none';
        });
    }
</script>
</body>
</html>