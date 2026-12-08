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
        #dash-map { height: 360px; width: 100%; border-radius: 16px; z-index: 1; }
    </style>
</head>
<body class="bg-[#F4F6FB] text-slate-800 antialiased">

@php
    $user = auth()->user();
    $role = $user?->normalizedRole() ?? 'customer';
    $isStaff = in_array($role, ['admin', 'operator'], true);
    $isAdmin = $role === 'admin';

    $shipmentList = $shipments ?? collect();
    $dropdownShipments = $allDropdownShipments ?? $shipmentList;
    $locationList = $locations ?? collect();
    $carrierList = $carriers ?? collect();
    $firstShipment = $dropdownShipments->first();
    $defaultResi = $firstShipment?->shipment_number ?? 'SEA-2026-001';
    $defaultId = $firstShipment?->id ?? 1;
@endphp

<div class="min-h-screen flex flex-col lg:flex-row">

    <!-- SIDEBAR -->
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

            <nav id="side-nav" class="hidden lg:block px-4 py-5 space-y-1.5">
                <button type="button" id="nav-overview" onclick="switchTab('overview')"
                    class="nav-btn w-full flex items-center justify-between px-4 py-2.5 rounded-xl bg-blue-600/20 text-white border border-blue-500/30 font-semibold text-sm text-left">
                    <span>Voyage Overview</span>
                    <span class="text-xs font-mono-code bg-slate-800 px-2 py-0.5 rounded">{{ $totalShipments }}</span>
                </button>

                <button type="button" id="nav-tracking" onclick="switchTab('tracking')"
                    class="nav-btn w-full flex items-center justify-between px-4 py-2.5 rounded-xl text-slate-300 hover:bg-slate-800 hover:text-white font-medium text-sm text-left">
                    <span>Vessel & Cargo Tracking</span>
                    <span class="text-[10px] font-bold px-2 py-0.5 rounded-full bg-cyan-500/20 text-cyan-300">LIVE</span>
                </button>

                <button type="button" id="nav-exceptions" onclick="switchTab('exceptions')"
                    class="nav-btn w-full flex items-center justify-between px-4 py-2.5 rounded-xl text-slate-300 hover:bg-slate-800 hover:text-white font-medium text-sm text-left">
                    <span>Exceptions & Delays</span>
                    <span class="text-xs font-mono-code bg-rose-500/20 text-rose-300 px-2 py-0.5 rounded">{{ $openExceptionsCount }}</span>
                </button>

                <button type="button" id="nav-notifications" onclick="switchTab('notifications')"
                    class="nav-btn w-full flex items-center justify-between px-4 py-2.5 rounded-xl text-slate-300 hover:bg-slate-800 hover:text-white font-medium text-sm text-left">
                    <span>Notifications</span>
                    <span class="text-xs font-mono-code {{ $unreadNotificationsCount > 0 ? 'bg-amber-500/20 text-amber-300' : 'bg-slate-800 text-slate-400' }} px-2 py-0.5 rounded">{{ $unreadNotificationsCount }}</span>
                </button>

                @if($isStaff)
                    <button type="button" id="nav-dispatch" onclick="switchTab('dispatch')"
                        class="nav-btn w-full flex items-center justify-between px-4 py-2.5 rounded-xl text-slate-300 hover:bg-slate-800 hover:text-white font-medium text-sm text-left">
                        <span>+ New Sea Shipment</span>
                    </button>
                @endif

                <button type="button" id="nav-hubs" onclick="switchTab('hubs')"
                    class="nav-btn w-full flex items-center justify-between px-4 py-2.5 rounded-xl text-slate-300 hover:bg-slate-800 hover:text-white font-medium text-sm text-left">
                    <span>World Ports</span>
                    <span class="text-xs font-mono-code bg-slate-800 px-2 py-0.5 rounded">{{ $locationList->count() }}</span>
                </button>

                <button type="button" id="nav-carriers" onclick="switchTab('carriers')"
                    class="nav-btn w-full flex items-center justify-between px-4 py-2.5 rounded-xl text-slate-300 hover:bg-slate-800 hover:text-white font-medium text-sm text-left">
                    <span>Vessels & Carriers</span>
                    <span class="text-xs font-mono-code bg-slate-800 px-2 py-0.5 rounded">{{ $carrierList->count() }}</span>
                </button>

                @if($isAdmin)
                    <button type="button" id="nav-audit" onclick="switchTab('audit')"
                        class="nav-btn w-full flex items-center justify-between px-4 py-2.5 rounded-xl text-slate-300 hover:bg-slate-800 hover:text-white font-medium text-sm text-left">
                        <span>Audit Log & Users</span>
                        <span class="text-[10px] font-bold px-2 py-0.5 rounded-full bg-emerald-500/20 text-emerald-300">ADMIN</span>
                    </button>
                @endif
            </nav>
        </div>

        <div class="p-4 border-t border-slate-800 space-y-3">
            <div class="bg-slate-900 rounded-xl p-3 text-xs text-slate-300 border border-slate-800">
                <div class="flex items-center justify-between gap-2">
                    <span class="font-bold text-white truncate">{{ $user->name ?? 'User' }}</span>
                    <span class="px-2 py-0.5 rounded text-[10px] font-extrabold uppercase bg-blue-500/20 text-blue-300">{{ $role }}</span>
                </div>
                <div class="text-[11px] text-slate-400 truncate mt-1">{{ $user->email ?? '' }}</div>
            </div>

            <form action="/logout" method="POST">
                @csrf
                <button type="submit"
                    class="w-full py-2 px-3 rounded-xl bg-rose-500/15 hover:bg-rose-500/25 text-rose-300 border border-rose-500/30 text-xs font-bold transition">
                    Logout
                </button>
            </form>

            <div class="hidden lg:block bg-slate-900/70 rounded-xl p-3 text-[11px] text-slate-400">
                <span class="text-emerald-400 font-bold">● Delay Threshold:</span> {{ $delayThresholdHours }}h rule active.
            </div>
        </div>
    </aside>

    <!-- MAIN CONTENT -->
    <main class="flex-1 lg:pl-72">
        <header class="sticky top-0 z-30 bg-white/90 backdrop-blur border-b border-slate-200 px-6 lg:px-10 py-4">
            <div class="max-w-7xl mx-auto flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <div>
                    <p id="header-kicker" class="text-xs font-bold uppercase tracking-wider text-blue-600">CargoTrace Maritime Control</p>
                    <h1 id="header-title" class="text-2xl font-extrabold text-slate-900">Voyage Overview</h1>
                </div>

                <div class="flex items-center gap-2">
                    <input type="text" id="quick-resi-input" value="{{ $defaultResi }}" placeholder="No. B/L / Resi (e.g. SEA-2026-001)"
                        class="w-56 px-3.5 py-2 text-sm bg-slate-100 border border-slate-200 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-blue-500">
                    <button type="button" onclick="openTrackingFor(document.getElementById('quick-resi-input').value)"
                        class="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white text-sm font-bold rounded-xl">
                        Track Shipment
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

            <!-- KPI CARDS (DB-backed) -->
            <section class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-5 gap-4">
                <div class="rounded-2xl bg-gradient-to-br from-slate-900 to-indigo-950 text-white p-5 shadow">
                    <p class="text-xs font-bold uppercase text-slate-300">Total Shipments</p>
                    <p class="text-3xl font-extrabold mt-2 font-mono-code">{{ $totalShipments }}</p>
                    <p class="text-[11px] text-slate-400 mt-1">{{ $role === 'customer' ? 'Your active & past orders' : 'Global database total' }}</p>
                </div>
                <div class="bg-white rounded-2xl p-5 border border-slate-200">
                    <p class="text-xs font-bold uppercase text-slate-400">In Transit</p>
                    <p class="text-3xl font-extrabold mt-2 font-mono-code text-blue-600">{{ $inTransitCount }}</p>
                </div>
                <div class="bg-white rounded-2xl p-5 border border-slate-200">
                    <p class="text-xs font-bold uppercase text-slate-400">Delivered</p>
                    <p class="text-3xl font-extrabold mt-2 font-mono-code text-emerald-600">{{ $deliveredCount }}</p>
                </div>
                <div class="bg-white rounded-2xl p-5 border border-slate-200">
                    <p class="text-xs font-bold uppercase text-slate-400">Delayed ({{ $delayRate }}%)</p>
                    <p class="text-3xl font-extrabold mt-2 font-mono-code text-amber-600">{{ $delayedCount }}</p>
                </div>
                <div class="bg-white rounded-2xl p-5 border border-slate-200">
                    <p class="text-xs font-bold uppercase text-slate-400">Open Exceptions</p>
                    <p class="text-3xl font-extrabold mt-2 font-mono-code text-rose-600">{{ $openExceptionsCount }}</p>
                </div>
            </section>

            <!-- PANEL 1: OVERVIEW -->
            <div id="panel-overview" class="tab-panel space-y-6">
                <div class="grid grid-cols-1 xl:grid-cols-12 gap-6">
                    <div class="xl:col-span-4 space-y-6">
                        <div class="bg-white rounded-2xl p-6 border border-slate-200">
                            <h2 class="text-base font-extrabold text-slate-900 mb-4">Shipment by Status</h2>
                            <div class="h-48">
                                <canvas id="shipmentStatusChart"></canvas>
                            </div>
                        </div>
                        <div class="bg-white rounded-2xl p-6 border border-slate-200">
                            <h2 class="text-base font-extrabold text-slate-900 mb-4">Shipments by Carrier</h2>
                            <div class="h-48">
                                <canvas id="carrierChart"></canvas>
                            </div>
                        </div>
                    </div>

                    <div class="xl:col-span-8 bg-white rounded-2xl border border-slate-200 overflow-hidden">
                        <div class="p-6 border-b border-slate-100 space-y-4">
                            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                                <h2 class="text-base font-extrabold text-slate-900">Cargo Manifest (Server-Filtered & Paginated)</h2>
                                @if(request()->hasAny(['search', 'status', 'carrier_id', 'delay_status', 'date_from', 'date_to']))
                                    <a href="/dashboard" class="text-xs font-bold text-blue-600 hover:underline">Reset Filters</a>
                                @endif
                            </div>

                            <form method="GET" action="/dashboard" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-2.5">
                                <input type="text" name="search" value="{{ request('search') }}" placeholder="Search B/L, cargo, port..."
                                    class="bg-slate-50 border border-slate-300 rounded-xl px-3 py-2 text-xs">

                                <select name="status" class="bg-slate-50 border border-slate-300 rounded-xl px-3 py-2 text-xs">
                                    <option value="">All Status</option>
                                    @foreach(['CREATED', 'BOOKED', 'PICKED_UP', 'IN_TRANSIT', 'DELIVERED'] as $st)
                                        <option value="{{ $st }}" {{ request('status') === $st ? 'selected' : '' }}>{{ $st }}</option>
                                    @endforeach
                                </select>

                                <select name="carrier_id" class="bg-slate-50 border border-slate-300 rounded-xl px-3 py-2 text-xs">
                                    <option value="">All Carriers</option>
                                    @foreach($carrierList as $c)
                                        <option value="{{ $c->id }}" {{ (string) request('carrier_id') === (string) $c->id ? 'selected' : '' }}>{{ $c->name }}</option>
                                    @endforeach
                                </select>

                                <select name="delay_status" class="bg-slate-50 border border-slate-300 rounded-xl px-3 py-2 text-xs">
                                    <option value="">All Schedules</option>
                                    <option value="delayed" {{ request('delay_status') === 'delayed' ? 'selected' : '' }}>Delayed Only</option>
                                    <option value="on_time" {{ request('delay_status') === 'on_time' ? 'selected' : '' }}>On Time / Delivered</option>
                                </select>

                                <input type="date" name="date_from" value="{{ request('date_from') }}" title="ETA From"
                                    class="bg-slate-50 border border-slate-300 rounded-xl px-3 py-2 text-xs">

                                <input type="date" name="date_to" value="{{ request('date_to') }}" title="ETA To"
                                    class="bg-slate-50 border border-slate-300 rounded-xl px-3 py-2 text-xs">

                                <select name="sort_by" class="bg-slate-50 border border-slate-300 rounded-xl px-3 py-2 text-xs">
                                    <option value="id" {{ request('sort_by', 'id') === 'id' ? 'selected' : '' }}>Sort: Latest</option>
                                    <option value="expected_arrival" {{ request('sort_by') === 'expected_arrival' ? 'selected' : '' }}>Sort: ETA</option>
                                    <option value="shipment_number" {{ request('sort_by') === 'shipment_number' ? 'selected' : '' }}>Sort: B/L #</option>
                                </select>

                                <button type="submit" class="px-4 py-2 bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold rounded-xl">
                                    Apply Filter
                                </button>
                            </form>
                        </div>

                        <div class="overflow-x-auto">
                            <table class="w-full text-left border-collapse">
                                <thead>
                                    <tr class="bg-slate-50 border-b border-slate-200 text-xs font-bold uppercase text-slate-500">
                                        <th class="py-3 px-4">Waybill / B/L</th>
                                        <th class="py-3 px-4">Route & Carrier</th>
                                        <th class="py-3 px-4">Status & Delay</th>
                                        <th class="py-3 px-4 text-right">Action</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100 text-sm">
                                    @forelse($shipmentList as $item)
                                        <tr class="hover:bg-slate-50">
                                            <td class="py-3.5 px-4">
                                                <span class="font-mono-code font-bold text-slate-900 block">{{ $item->shipment_number }}</span>
                                                <span class="text-[11px] text-slate-500">{{ $item->cargo_type }} • {{ $item->weight }} kg</span>
                                            </td>
                                            <td class="py-3.5 px-4">
                                                <div class="font-medium text-slate-800">
                                                    {{ $item->origin->city ?? '-' }} → {{ $item->destination->city ?? '-' }}
                                                </div>
                                                <div class="text-[11px] text-slate-500">{{ $item->carrier->name ?? 'Maritime Carrier' }}</div>
                                            </td>
                                            <td class="py-3.5 px-4">
                                                <span class="px-2.5 py-1 rounded-full text-[11px] font-bold bg-blue-100 text-blue-700">{{ $item->display_status }}</span>
                                                @if(!empty($item->delay_info['is_delayed']))
                                                    <span class="mt-1 inline-block px-2 py-0.5 rounded text-[10px] font-bold bg-amber-100 text-amber-800">
                                                        DELAY {{ $item->delay_info['delay_hours'] }}h ({{ $item->delay_info['severity'] }})
                                                    </span>
                                                @else
                                                    <span class="mt-1 inline-block text-[10px] font-semibold text-emerald-600">On Schedule</span>
                                                @endif
                                            </td>
                                            <td class="py-3.5 px-4 text-right space-x-1 whitespace-nowrap">
                                                <button type="button" onclick="openTrackingFor('{{ $item->shipment_number }}')"
                                                    class="px-3 py-1.5 rounded-lg bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold">
                                                    Track
                                                </button>
                                                <a href="/tracking-view/{{ $item->shipment_number }}"
                                                    class="inline-block px-2.5 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-semibold">
                                                    Full Page
                                                </a>
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="4" class="py-8 text-center text-sm text-slate-400">No shipments match your filter criteria.</td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>

                        @if(method_exists($shipments, 'links'))
                            <div class="px-6 py-4 border-t border-slate-100">
                                {{ $shipments->links() }}
                            </div>
                        @endif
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
                                @foreach($dropdownShipments as $item)
                                    <option value="{{ $item->shipment_number }}">{{ $item->shipment_number }} ({{ $item->origin->city ?? '-' }} → {{ $item->destination->city ?? '-' }})</option>
                                @endforeach
                            </select>
                            <span id="track-delay-badge" class="hidden px-3 py-1.5 rounded-full text-xs font-bold"></span>
                            <span id="track-status-badge" class="px-3.5 py-1.5 rounded-full bg-blue-600 text-white text-xs font-bold">LOADING</span>
                        </div>
                    </div>

                    <div id="track-delay-banner" class="hidden p-3.5 rounded-xl border text-xs font-semibold"></div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4 text-sm">
                        <div class="bg-slate-50 p-4 rounded-xl border border-slate-200/70">
                            <span class="text-[11px] font-bold uppercase text-slate-400 block">Origin Port</span>
                            <span id="track-origin" class="font-bold text-slate-800 mt-1 block">-</span>
                        </div>
                        <div class="bg-slate-50 p-4 rounded-xl border border-slate-200/70">
                            <span class="text-[11px] font-bold uppercase text-slate-400 block">Destination Port</span>
                            <span id="track-destination" class="font-bold text-slate-800 mt-1 block">-</span>
                        </div>
                        <div class="bg-slate-50 p-4 rounded-xl border border-slate-200/70">
                            <span class="text-[11px] font-bold uppercase text-slate-400 block">Current Location</span>
                            <span id="track-current-location" class="font-bold text-blue-700 mt-1 block">-</span>
                        </div>
                        <div class="bg-slate-50 p-4 rounded-xl border border-slate-200/70">
                            <span class="text-[11px] font-bold uppercase text-slate-400 block">Expected Arrival</span>
                            <span id="track-eta" class="font-mono-code font-bold text-slate-800 mt-1 block">-</span>
                        </div>
                        <div class="bg-slate-50 p-4 rounded-xl border border-slate-200/70">
                            <span class="text-[11px] font-bold uppercase text-slate-400 block">Vessel & Cargo</span>
                            <span id="track-cargo" class="font-bold text-slate-800 mt-1 block">-</span>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
                        <div class="lg:col-span-7">
                            <div id="dash-map"></div>
                        </div>

                        <div class="lg:col-span-5 space-y-5">
                            @if($isStaff)
                                <div class="bg-slate-50 rounded-2xl p-5 border border-slate-200/80">
                                    <h3 class="text-xs font-extrabold uppercase tracking-wider text-slate-700 mb-3">Update Status / Add Tracking Event</h3>
                                    <form id="update-status-form" method="POST" action="/dashboard/shipments/{{ $defaultId }}/status" class="space-y-3">
                                        @csrf
                                        @method('PATCH')

                                        <div>
                                            <label class="block text-[11px] font-bold uppercase text-slate-500 mb-1">Status</label>
                                            <select name="status" id="update-status-select" class="w-full bg-white border border-slate-300 rounded-xl px-3 py-2 text-sm font-semibold text-slate-800">
                                                <option value="BOOKED">BOOKED (Carrier Slot Confirmed)</option>
                                                <option value="PICKED_UP">PICKED_UP (Loaded at Origin Port)</option>
                                                <option value="IN_TRANSIT" selected>IN_TRANSIT (Vessel Sailing / Checkpoint)</option>
                                                <option value="DELIVERED">DELIVERED (Arrived at Destination Port)</option>
                                            </select>
                                        </div>

                                        <div>
                                            <label class="block text-[11px] font-bold uppercase text-slate-500 mb-1">Current Hub / Port</label>
                                            <select name="location_id" class="w-full bg-white border border-slate-300 rounded-xl px-3 py-2 text-sm text-slate-800">
                                                @foreach($locationList as $loc)
                                                    <option value="{{ $loc->id }}">{{ $loc->name }} — {{ $loc->city }} ({{ $loc->country ?? 'International' }})</option>
                                                @endforeach
                                            </select>
                                        </div>

                                        <div>
                                            <label class="block text-[11px] font-bold uppercase text-slate-500 mb-1">Estimated Arrival (Optional ETA Update)</label>
                                            <input type="datetime-local" name="estimated_arrival"
                                                class="w-full bg-white border border-slate-300 rounded-xl px-3 py-2 text-sm text-slate-800">
                                        </div>

                                        <div>
                                            <label class="block text-[11px] font-bold uppercase text-slate-500 mb-1">Voyage Notes</label>
                                            <input type="text" name="description" placeholder="e.g. Vessel arrived at Singapore transshipment hub"
                                                class="w-full bg-white border border-slate-300 rounded-xl px-3 py-2 text-sm text-slate-800">
                                        </div>

                                        <button type="submit" class="w-full py-2.5 px-4 bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold rounded-xl">
                                            Record Event & Update Status
                                        </button>
                                    </form>
                                </div>
                            @endif

                            <div class="bg-slate-50 rounded-2xl p-5 border border-slate-200/80">
                                <h3 class="text-xs font-extrabold uppercase tracking-wider text-slate-700 mb-3">Chronological Tracking History</h3>
                                <div id="track-history-list" class="space-y-2.5 text-sm max-h-64 overflow-y-auto"></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- PANEL 3: EXCEPTIONS MANAGEMENT -->
            <div id="panel-exceptions" class="tab-panel hidden space-y-6">
                <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
                    @if($isStaff)
                        <div class="lg:col-span-4 bg-white rounded-2xl p-6 border border-slate-200 h-fit">
                            <h2 class="text-base font-extrabold text-slate-900 mb-4">Report Shipment Exception</h2>
                            <form method="POST" action="/dashboard/exceptions" class="space-y-3">
                                @csrf
                                <div>
                                    <label class="block text-xs font-bold uppercase text-slate-500 mb-1">Shipment</label>
                                    <select name="shipment_id" required class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3 py-2 text-sm">
                                        @foreach($dropdownShipments as $item)
                                            <option value="{{ $item->id }}">{{ $item->shipment_number }} ({{ $item->status }})</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div>
                                    <label class="block text-xs font-bold uppercase text-slate-500 mb-1">Exception Type</label>
                                    <select name="exception_type" required class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3 py-2 text-sm">
                                        @foreach(['CUSTOMS_HOLD', 'WEATHER_DELAY', 'PORT_CONGESTION', 'DAMAGED', 'MISROUTED', 'DOCUMENTATION_ISSUE'] as $et)
                                            <option value="{{ $et }}">{{ $et }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div>
                                    <label class="block text-xs font-bold uppercase text-slate-500 mb-1">Severity (or auto from delay)</label>
                                    <select name="severity" class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3 py-2 text-sm">
                                        <option value="">Auto-compute from Delay Rule</option>
                                        <option value="LOW">LOW (0–6h)</option>
                                        <option value="MEDIUM">MEDIUM (>6–24h)</option>
                                        <option value="HIGH">HIGH (>24h)</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="block text-xs font-bold uppercase text-slate-500 mb-1">Revised ETA (Optional)</label>
                                    <input type="datetime-local" name="estimated_arrival" class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3 py-2 text-sm">
                                </div>
                                <div>
                                    <label class="block text-xs font-bold uppercase text-slate-500 mb-1">Description</label>
                                    <textarea name="description" rows="3" required placeholder="Describe exception details..."
                                        class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3 py-2 text-sm"></textarea>
                                </div>
                                <button type="submit" class="w-full py-2.5 bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold rounded-xl">
                                    Log Exception
                                </button>
                            </form>
                        </div>
                    @endif

                    <div class="{{ $isStaff ? 'lg:col-span-8' : 'lg:col-span-12' }} bg-white rounded-2xl border border-slate-200 overflow-hidden">
                        <div class="p-6 border-b border-slate-100">
                            <h2 class="text-base font-extrabold text-slate-900">Exception Registry</h2>
                        </div>
                        <div class="overflow-x-auto">
                            <table class="w-full text-left border-collapse text-sm">
                                <thead>
                                    <tr class="bg-slate-50 border-b border-slate-200 text-xs font-bold uppercase text-slate-500">
                                        <th class="py-3 px-4">Shipment</th>
                                        <th class="py-3 px-4">Type & Severity</th>
                                        <th class="py-3 px-4">Description & Timestamps</th>
                                        <th class="py-3 px-4">Status</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    @forelse($recentExceptions as $exc)
                                        <tr>
                                            <td class="py-3 px-4 font-mono-code font-bold text-xs">{{ $exc->shipment->shipment_number ?? '-' }}</td>
                                            <td class="py-3 px-4">
                                                <span class="font-bold text-xs text-slate-900 block">{{ $exc->exception_type }}</span>
                                                <span class="px-2 py-0.5 rounded text-[10px] font-bold {{ ($exc->severity ?? 'MEDIUM') === 'HIGH' ? 'bg-rose-100 text-rose-700' : (($exc->severity ?? 'MEDIUM') === 'MEDIUM' ? 'bg-amber-100 text-amber-700' : 'bg-slate-100 text-slate-700') }}">
                                                    {{ $exc->severity ?? 'MEDIUM' }}
                                                </span>
                                            </td>
                                            <td class="py-3 px-4 text-xs text-slate-700">
                                                <p>{{ $exc->description }}</p>
                                                <p class="text-[10px] text-slate-400 mt-1">
                                                    Detected: {{ $exc->detected_at ?? $exc->reported_at }}
                                                    @if($exc->resolved_at) • Resolved: {{ $exc->resolved_at }} @endif
                                                </p>
                                            </td>
                                            <td class="py-3 px-4">
                                                @if($isStaff)
                                                    <form method="POST" action="/dashboard/exceptions/{{ $exc->id }}" class="flex items-center gap-1.5">
                                                        @csrf
                                                        @method('PATCH')
                                                        <select name="status" class="bg-slate-50 border border-slate-300 rounded-lg px-2 py-1 text-xs font-bold">
                                                            @foreach(['OPEN', 'INVESTIGATING', 'RESOLVED'] as $es)
                                                                <option value="{{ $es }}" {{ $exc->status === $es ? 'selected' : '' }}>{{ $es }}</option>
                                                            @endforeach
                                                        </select>
                                                        <button type="submit" class="px-2.5 py-1 bg-slate-900 text-white rounded-lg text-[11px] font-bold">Save</button>
                                                    </form>
                                                @else
                                                    <span class="px-2.5 py-1 rounded-full text-xs font-bold bg-slate-100 text-slate-700">{{ $exc->status }}</span>
                                                @endif
                                            </td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="4" class="py-8 text-center text-slate-400 text-sm">No exceptions recorded.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            <!-- PANEL 4: IN-APP NOTIFICATIONS -->
            <div id="panel-notifications" class="tab-panel hidden">
                <div class="bg-white rounded-2xl p-6 border border-slate-200 space-y-4">
                    <div class="flex items-center justify-between">
                        <h2 class="text-lg font-extrabold text-slate-900">In-App Notifications</h2>
                        @if($unreadNotificationsCount > 0)
                            <form method="POST" action="/dashboard/notifications/read-all">
                                @csrf
                                <button type="submit" class="px-3 py-1.5 rounded-lg bg-slate-900 text-white text-xs font-bold">Mark All Read</button>
                            </form>
                        @endif
                    </div>
                    <div class="divide-y divide-slate-100">
                        @forelse($notifications as $notif)
                            <div class="py-3.5 flex items-start justify-between gap-4 {{ $notif->is_read ? 'opacity-65' : '' }}">
                                <div>
                                    <div class="flex items-center gap-2">
                                        <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-blue-100 text-blue-700">{{ $notif->type }}</span>
                                        <span class="font-bold text-sm text-slate-900">{{ $notif->title }}</span>
                                    </div>
                                    <p class="text-xs text-slate-600 mt-1">{{ $notif->message }}</p>
                                    <span class="text-[11px] text-slate-400">{{ $notif->created_at }}</span>
                                </div>
                                @if(!$notif->is_read)
                                    <form method="POST" action="/dashboard/notifications/{{ $notif->id }}/read">
                                        @csrf
                                        <button type="submit" class="px-2.5 py-1 rounded-lg border border-slate-300 text-xs font-semibold hover:bg-slate-50">Mark Read</button>
                                    </form>
                                @endif
                            </div>
                        @empty
                            <p class="py-6 text-center text-sm text-slate-400">No notifications yet.</p>
                        @endforelse
                    </div>
                </div>
            </div>

            <!-- PANEL 5: NEW SHIPMENT (STAFF ONLY) -->
            @if($isStaff)
                <div id="panel-dispatch" class="tab-panel hidden">
                    <div class="bg-white rounded-2xl p-6 border border-slate-200 max-w-4xl">
                        <h2 class="text-lg font-extrabold text-slate-900 mb-4">Dispatch New International Sea Shipment</h2>
                        <form action="/dashboard/shipments" method="POST" class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            @csrf

                            <div>
                                <label class="block text-xs font-bold uppercase text-slate-500 mb-1">Waybill / B/L Number</label>
                                <input type="text" name="shipment_number"
                                    value="SEA-{{ date('Y') }}-{{ str_pad(($totalShipments ?? 0) + 10, 3, '0', STR_PAD_LEFT) }}"
                                    required
                                    class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3.5 py-2.5 text-sm font-mono-code">
                            </div>

                            <div>
                                <label class="block text-xs font-bold uppercase text-slate-500 mb-1">Customer Owner</label>
                                <select name="user_id" class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3.5 py-2.5 text-sm">
                                    @foreach($customers as $cust)
                                        <option value="{{ $cust->id }}">{{ $cust->name }} ({{ $cust->email }})</option>
                                    @endforeach
                                </select>
                            </div>

                            <div>
                                <label class="block text-xs font-bold uppercase text-slate-500 mb-1">Origin Port</label>
                                <select name="origin_id" required class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3.5 py-2.5 text-sm">
                                    @foreach($locationList as $loc)
                                        <option value="{{ $loc->id }}">{{ $loc->name }} — {{ $loc->city }} ({{ $loc->country }})</option>
                                    @endforeach
                                </select>
                            </div>

                            <div>
                                <label class="block text-xs font-bold uppercase text-slate-500 mb-1">Destination Port</label>
                                <select name="destination_id" required class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3.5 py-2.5 text-sm">
                                    @foreach($locationList as $idx => $loc)
                                        <option value="{{ $loc->id }}" {{ $idx === 1 ? 'selected' : '' }}>{{ $loc->name }} — {{ $loc->city }} ({{ $loc->country }})</option>
                                    @endforeach
                                </select>
                            </div>

                            <div>
                                <label class="block text-xs font-bold uppercase text-slate-500 mb-1">Shipping Line / Vessel</label>
                                <select name="carrier_id" required class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3.5 py-2.5 text-sm">
                                    @foreach($carrierList as $carrier)
                                        <option value="{{ $carrier->id }}">{{ $carrier->name }} ({{ $carrier->code ?? 'SEA' }})</option>
                                    @endforeach
                                </select>
                            </div>

                            <div>
                                <label class="block text-xs font-bold uppercase text-slate-500 mb-1">Initial Status</label>
                                <select name="status" class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3.5 py-2.5 text-sm">
                                    <option value="CREATED">CREATED</option>
                                    <option value="BOOKED">BOOKED</option>
                                </select>
                            </div>

                            <div class="grid grid-cols-2 gap-3">
                                <div>
                                    <label class="block text-xs font-bold uppercase text-slate-500 mb-1">Cargo Type</label>
                                    <select name="cargo_type" class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3 py-2.5 text-sm">
                                        <option value="20ft Dry Container">20ft Dry Container</option>
                                        <option value="40ft High Cube">40ft High Cube</option>
                                        <option value="Reefer (Cold Chain)">Reefer (Cold Chain)</option>
                                        <option value="Bulk Cargo">Bulk Cargo</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="block text-xs font-bold uppercase text-slate-500 mb-1">Weight (kg)</label>
                                    <input type="number" step="0.1" min="0.1" name="weight" value="1250" required
                                        class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3.5 py-2.5 text-sm">
                                </div>
                            </div>

                            <div>
                                <label class="block text-xs font-bold uppercase text-slate-500 mb-1">Expected Arrival (ETA)</label>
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
            @endif

            <!-- PANEL 6: WORLD PORTS -->
            <div id="panel-hubs" class="tab-panel hidden space-y-6">
                @if($isAdmin)
                    <div class="bg-white rounded-2xl p-6 border border-slate-200">
                        <h3 class="text-base font-extrabold text-slate-900 mb-3">Add New Port / Location (Admin)</h3>
                        <form method="POST" action="/dashboard/locations" class="grid grid-cols-1 md:grid-cols-6 gap-3">
                            @csrf
                            <input type="text" name="name" placeholder="Port Name" required class="md:col-span-2 bg-slate-50 border border-slate-300 rounded-xl px-3 py-2 text-sm">
                            <input type="text" name="city" placeholder="City" required class="bg-slate-50 border border-slate-300 rounded-xl px-3 py-2 text-sm">
                            <input type="text" name="country" placeholder="Country" required class="bg-slate-50 border border-slate-300 rounded-xl px-3 py-2 text-sm">
                            <input type="number" step="0.0001" name="latitude" placeholder="Latitude" required class="bg-slate-50 border border-slate-300 rounded-xl px-3 py-2 text-sm">
                            <div class="flex gap-2">
                                <input type="number" step="0.0001" name="longitude" placeholder="Longitude" required class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3 py-2 text-sm">
                                <button type="submit" class="px-4 py-2 bg-blue-600 text-white rounded-xl text-xs font-bold">Add</button>
                            </div>
                        </form>
                    </div>
                @endif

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

            <!-- PANEL 7: VESSELS & CARRIERS (DB-backed) -->
            <div id="panel-carriers" class="tab-panel hidden space-y-6">
                @if($isAdmin)
                    <div class="bg-white rounded-2xl p-6 border border-slate-200">
                        <h3 class="text-base font-extrabold text-slate-900 mb-3">Register Carrier / Vessel (Admin)</h3>
                        <form method="POST" action="/dashboard/carriers" class="grid grid-cols-1 md:grid-cols-5 gap-3">
                            @csrf
                            <input type="text" name="code" placeholder="Code (e.g. ID-09)" required class="bg-slate-50 border border-slate-300 rounded-xl px-3 py-2 text-sm">
                            <input type="text" name="name" placeholder="Carrier / Vessel Name" required class="md:col-span-2 bg-slate-50 border border-slate-300 rounded-xl px-3 py-2 text-sm">
                            <select name="mode" class="bg-slate-50 border border-slate-300 rounded-xl px-3 py-2 text-sm">
                                <option value="SEA">SEA</option>
                                <option value="AIR">AIR</option>
                                <option value="LAND">LAND</option>
                            </select>
                            <div class="flex gap-2">
                                <select name="status" class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3 py-2 text-sm">
                                    <option value="ACTIVE">ACTIVE</option>
                                    <option value="IN VOYAGE">IN VOYAGE</option>
                                    <option value="STANDBY">STANDBY</option>
                                </select>
                                <button type="submit" class="px-4 py-2 bg-blue-600 text-white rounded-xl text-xs font-bold">Add</button>
                            </div>
                        </form>
                    </div>
                @endif

                <div class="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm">
                    <h3 class="text-lg font-extrabold text-slate-900 mb-4">Registered Carriers & Fleet ({{ $carrierList->count() }})</h3>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left border-collapse text-sm">
                            <thead>
                                <tr class="border-b border-slate-200 text-xs uppercase text-slate-500">
                                    <th class="py-3 px-4">Code</th>
                                    <th class="py-3 px-4">Carrier / Vessel Name</th>
                                    <th class="py-3 px-4">Mode</th>
                                    <th class="py-3 px-4">Status</th>
                                    <th class="py-3 px-4">Shipments</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                @foreach($carrierList as $carrier)
                                    <tr>
                                        <td class="py-3 px-4 font-mono-code text-xs font-semibold">{{ $carrier->code ?? 'N/A' }}</td>
                                        <td class="py-3 px-4 font-semibold text-slate-800">{{ $carrier->name }}</td>
                                        <td class="py-3 px-4">{{ $carrier->mode ?? 'SEA' }}</td>
                                        <td class="py-3 px-4"><span class="px-2.5 py-1 text-xs font-bold rounded-full bg-emerald-100 text-emerald-700">{{ $carrier->status ?? 'ACTIVE' }}</span></td>
                                        <td class="py-3 px-4 font-mono-code font-bold">{{ $carrier->shipments_count ?? 0 }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- PANEL 8: AUDIT LOG & USERS (ADMIN ONLY, DB-backed) -->
            @if($isAdmin)
                <div id="panel-audit" class="tab-panel hidden space-y-6">
                    <div class="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm space-y-4">
                        <h3 class="text-lg font-extrabold text-slate-900">Create User Account</h3>
                        <form method="POST" action="/dashboard/users" class="grid grid-cols-1 md:grid-cols-5 gap-3">
                            @csrf
                            <input type="text" name="name" placeholder="Full Name" required class="bg-slate-50 border border-slate-300 rounded-xl px-3 py-2 text-sm">
                            <input type="email" name="email" placeholder="Email" required class="bg-slate-50 border border-slate-300 rounded-xl px-3 py-2 text-sm">
                            <input type="password" name="password" placeholder="Password (min 6)" required class="bg-slate-50 border border-slate-300 rounded-xl px-3 py-2 text-sm">
                            <select name="role" class="bg-slate-50 border border-slate-300 rounded-xl px-3 py-2 text-sm">
                                <option value="customer">Customer</option>
                                <option value="operator">Logistics Operator</option>
                                <option value="admin">Administrator</option>
                            </select>
                            <button type="submit" class="px-4 py-2 bg-slate-900 text-white rounded-xl text-xs font-bold">Create User</button>
                        </form>

                        <div class="overflow-x-auto pt-2">
                            <table class="w-full text-left text-xs">
                                <thead>
                                    <tr class="border-b border-slate-200 uppercase text-slate-500">
                                        <th class="py-2 px-3">Name</th>
                                        <th class="py-2 px-3">Email</th>
                                        <th class="py-2 px-3">Role</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    @foreach($usersList as $u)
                                        <tr>
                                            <td class="py-2 px-3 font-semibold">{{ $u->name }}</td>
                                            <td class="py-2 px-3">{{ $u->email }}</td>
                                            <td class="py-2 px-3 uppercase font-bold text-blue-700">{{ $u->role }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <div class="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm">
                        <h3 class="text-lg font-extrabold text-slate-900 mb-4">Database Audit Logs (Recent 30 Actions)</h3>
                        <div class="overflow-x-auto">
                            <table class="w-full text-left text-xs">
                                <thead>
                                    <tr class="border-b border-slate-200 uppercase text-slate-500">
                                        <th class="py-2.5 px-3">Timestamp</th>
                                        <th class="py-2.5 px-3">Actor</th>
                                        <th class="py-2.5 px-3">Action</th>
                                        <th class="py-2.5 px-3">Entity</th>
                                        <th class="py-2.5 px-3">Details</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    @forelse($auditLogs as $log)
                                        <tr>
                                            <td class="py-2.5 px-3 font-mono-code text-slate-500">{{ $log->created_at }}</td>
                                            <td class="py-2.5 px-3 font-semibold">{{ $log->user->name ?? 'System' }}</td>
                                            <td class="py-2.5 px-3 font-mono-code font-bold text-emerald-700">{{ $log->action }}</td>
                                            <td class="py-2.5 px-3">{{ $log->entity_type }} #{{ $log->entity_id }}</td>
                                            <td class="py-2.5 px-3 font-mono-code text-slate-600">{{ $log->details }}</td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="5" class="py-6 text-center text-slate-400">No audit logs recorded yet.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            @endif

        </div>
    </main>
</div>

<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script>
    let dashMap = null;
    let routeLayerGroup = null;

    const tabMeta = {
        overview: { kicker: 'CargoTrace Maritime Control', title: 'Voyage Overview' },
        tracking: { kicker: 'Global Maritime Telemetry', title: 'Vessel & Cargo Tracking' },
        exceptions: { kicker: 'Operational Risk Management', title: 'Exceptions & Delays' },
        notifications: { kicker: 'Customer & Operator Alerts', title: 'In-App Notifications' },
        dispatch: { kicker: 'Bill of Lading Creation', title: 'Dispatch New Sea Shipment' },
        hubs: { kicker: 'Global Shipping Terminals', title: 'World Ports' },
        carriers: { kicker: 'Fleet & Carrier Registry', title: 'Vessels & Carriers' },
        audit: { kicker: 'Governance & Traceability', title: 'Audit Log & Users' }
    };

    function switchTab(tabName) {
        document.querySelectorAll('.tab-panel').forEach(el => el.classList.add('hidden'));
        const activePanel = document.getElementById('panel-' + tabName);
        if (activePanel) activePanel.classList.remove('hidden');

        document.querySelectorAll('.nav-btn').forEach(btn => {
            btn.className = 'nav-btn w-full flex items-center justify-between px-4 py-2.5 rounded-xl text-slate-300 hover:bg-slate-800 hover:text-white font-medium text-sm text-left';
        });
        const activeBtn = document.getElementById('nav-' + tabName);
        if (activeBtn) {
            activeBtn.className = 'nav-btn w-full flex items-center justify-between px-4 py-2.5 rounded-xl bg-blue-600/20 text-white border border-blue-500/30 font-semibold text-sm text-left';
        }

        if (tabMeta[tabName]) {
            document.getElementById('header-kicker').innerText = tabMeta[tabName].kicker;
            document.getElementById('header-title').innerText = tabMeta[tabName].title;
        }

        if (tabName === 'tracking') {
            const currentResi = document.getElementById('track-resi-title').innerText.trim() || @json($defaultResi);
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

    function createVesselIcon(label = '') {
        return L.divIcon({
            html: `
                <div style="display:flex;flex-direction:column;align-items:center;transform:translate(-50%,-50%);">
                    <div style="width:36px;height:36px;border-radius:9999px;background:#0f172a;border:2px solid #38bdf8;box-shadow:0 4px 12px rgba(15,23,42,0.35);display:flex;align-items:center;justify-content:center;font-size:18px;">🚢</div>
                    ${label ? `<span style="margin-top:3px;background:#0f172a;color:#fff;font-size:10px;font-weight:700;padding:1px 6px;border-radius:9999px;white-space:nowrap;">${label}</span>` : ''}
                </div>
            `,
            className: 'custom-vessel-marker',
            iconSize: [36, 36],
            iconAnchor: [0, 0]
        });
    }

    function loadTrackingData(resi) {
        fetch(`/track/${encodeURIComponent(resi)}`, { headers: { 'Accept': 'application/json' } })
            .then(r => {
                if (!r.ok) throw new Error('HTTP ' + r.status);
                return r.json();
            })
            .then(res => {
                if (!res || !res.success || !res.data) {
                    document.getElementById('track-status-badge').innerText = 'NOT FOUND';
                    return;
                }
                const d = res.data;
                const vesselLabel = d.carrier?.name || 'Maritime Vessel';

                document.getElementById('track-resi-title').innerText = d.shipment_number ?? resi;
                document.getElementById('track-status-badge').innerText = d.status ?? 'UNKNOWN';
                document.getElementById('track-origin').innerText = d.origin ? `${d.origin.name ?? '-'} (${d.origin.city ?? '-'})` : '-';
                document.getElementById('track-destination').innerText = d.destination ? `${d.destination.name ?? '-'} (${d.destination.city ?? '-'})` : '-';
                document.getElementById('track-current-location').innerText = d.current_location ? `${d.current_location.name} (${d.current_location.city})` : '-';
                document.getElementById('track-eta').innerText = d.expected_arrival ?? '-';
                document.getElementById('track-cargo').innerText = `${vesselLabel} • ${d.cargo_type ?? 'Container'} • ${d.weight ?? '-'} kg`;

                const delayBadge = document.getElementById('track-delay-badge');
                const delayBanner = document.getElementById('track-delay-banner');
                if (d.delay_evaluation) {
                    delayBadge.classList.remove('hidden');
                    delayBanner.classList.remove('hidden');
                    if (d.delay_evaluation.is_delayed) {
                        delayBadge.className = 'px-3 py-1.5 rounded-full text-xs font-bold bg-amber-100 text-amber-800';
                        delayBadge.innerText = `DELAYED ${d.delay_evaluation.delay_hours}h (${d.delay_evaluation.severity})`;
                        delayBanner.className = 'p-3.5 rounded-xl border border-amber-200 bg-amber-50 text-amber-900 text-xs font-semibold';
                        delayBanner.innerText = d.delay_evaluation.reason;
                    } else {
                        delayBadge.className = 'px-3 py-1.5 rounded-full text-xs font-bold bg-emerald-100 text-emerald-800';
                        delayBadge.innerText = 'ON SCHEDULE';
                        delayBanner.className = 'p-3.5 rounded-xl border border-emerald-200 bg-emerald-50 text-emerald-900 text-xs font-semibold';
                        delayBanner.innerText = d.delay_evaluation.reason;
                    }
                }

                const updateForm = document.getElementById('update-status-form');
                if (updateForm && d.id) {
                    updateForm.action = `/dashboard/shipments/${d.id}/status`;
                }

                const listEl = document.getElementById('track-history-list');
                listEl.innerHTML = '';
                const events = d.tracking_events ?? d.trackingEvents ?? [];
                if (events.length === 0) {
                    listEl.innerHTML = '<p class="text-slate-400 text-xs">No tracking events recorded.</p>';
                } else {
                    events.forEach(ev => {
                        const isException = (ev.status || '').includes('EXCEPTION');
                        const row = document.createElement('div');
                        row.className = `bg-white p-3 rounded-xl border ${isException ? 'border-rose-300 bg-rose-50/40' : 'border-slate-200/80'}`;
                        row.innerHTML = `
                            <div class="text-xs font-bold ${isException ? 'text-rose-600' : 'text-blue-600'}">${ev.status ?? 'UPDATE'} ${ev.location ? '• ' + ev.location.city : ''}</div>
                            <div class="text-slate-700 text-xs mt-0.5">${ev.description ?? ''}</div>
                            <div class="text-[11px] font-mono-code text-slate-400 mt-1">${ev.event_time ?? ev.created_at ?? ''}</div>
                        `;
                        listEl.appendChild(row);
                    });
                }

                const oLat = toNum(d.origin?.latitude, -6.1045);
                const oLng = toNum(d.origin?.longitude, 106.8805);
                const dLat = toNum(d.destination?.latitude, 1.2644);
                const dLng = toNum(d.destination?.longitude, 103.8223);

                if (!dashMap) {
                    dashMap = L.map('dash-map').setView([oLat, oLng], 4);
                    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                        maxZoom: 19,
                        attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors'
                    }).addTo(dashMap);
                    routeLayerGroup = L.layerGroup().addTo(dashMap);
                }

                routeLayerGroup.clearLayers();
                L.marker([oLat, oLng]).addTo(routeLayerGroup).bindPopup(`<b>Origin:</b> ${d.origin?.name ?? 'Origin'}`);
                L.marker([dLat, dLng]).addTo(routeLayerGroup).bindPopup(`<b>Destination:</b> ${d.destination?.name ?? 'Destination'}`);

                const points = [[oLat, oLng]];
                let latestPoint = [oLat, oLng];
                events.forEach(ev => {
                    const evLat = parseFloat(ev.latitude ?? ev.location?.latitude);
                    const evLng = parseFloat(ev.longitude ?? ev.location?.longitude);
                    if (Number.isFinite(evLat) && Number.isFinite(evLng)) {
                        points.push([evLat, evLng]);
                        latestPoint = [evLat, evLng];
                        L.circleMarker([evLat, evLng], {
                            radius: 6,
                            color: (ev.status || '').includes('EXCEPTION') ? '#e11d48' : '#2563eb',
                            fillColor: (ev.status || '').includes('EXCEPTION') ? '#fb7185' : '#60a5fa',
                            fillOpacity: 0.9,
                            weight: 2
                        }).addTo(routeLayerGroup).bindPopup(`<b>${ev.status}</b><br>${ev.location?.name ?? ''}<br>${ev.event_time ?? ''}`);
                    }
                });
                points.push([dLat, dLng]);

                const line = L.polyline(points, { color: '#0284c7', weight: 3, dashArray: '8,8' }).addTo(routeLayerGroup);

                L.marker(latestPoint, {
                    icon: createVesselIcon(d.shipment_number ?? resi)
                }).addTo(routeLayerGroup).bindPopup(`<b>${vesselLabel}</b><br>${d.shipment_number ?? resi} (${d.status ?? 'ACTIVE'})`);

                dashMap.fitBounds(line.getBounds(), { padding: [40, 40] });
                setTimeout(() => dashMap.invalidateSize(), 150);
            })
            .catch(() => {
                document.getElementById('track-status-badge').innerText = 'ERROR / FORBIDDEN';
            });
    }

    const statusCtx = document.getElementById('shipmentStatusChart');
    if (statusCtx) {
        new Chart(statusCtx, {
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

    const carrierCtx = document.getElementById('carrierChart');
    if (carrierCtx) {
        new Chart(carrierCtx, {
            type: 'bar',
            data: {
                labels: @json($carrierList->pluck('code')->map(fn($c, $i) => $c ?: 'C' . ($i + 1))),
                datasets: [{
                    label: 'Shipments',
                    data: @json($carrierList->pluck('shipments_count')),
                    backgroundColor: '#2563eb',
                    borderRadius: 6
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: { y: { beginAtZero: true, ticks: { stepSize: 1 } } }
            }
        });
    }
</script>
</body>
</html>
