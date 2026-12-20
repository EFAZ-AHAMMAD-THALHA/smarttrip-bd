@extends('layouts.admin')

@section('title', 'Business Analytics')

@section('content')

<!-- Period switch -->
<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
    <div>
        <h4 class="fw-bold mb-1">Performance overview</h4>
        <p class="text-secondary small mb-0">Bookings created in the last {{ $months }} months. Revenue counts paid bookings only.</p>
    </div>
    <div class="btn-group" role="group" aria-label="Period">
        @foreach([3, 6, 12] as $m)
            <a href="{{ route('admin.analytics', ['months' => $m]) }}"
               class="btn btn-sm {{ $months === $m ? 'btn-primary' : 'btn-outline-primary' }} px-3">{{ $m }} months</a>
        @endforeach
    </div>
</div>

<!-- KPI cards -->
@php
    $kpiCards = [
        ['label' => 'Paid revenue',      'value' => '৳' . number_format($kpis['revenue'], 0),     'icon' => 'bx-wallet',        'tone' => 'teal'],
        ['label' => 'Bookings',          'value' => number_format($kpis['bookings']),               'icon' => 'bx-receipt',       'tone' => 'sky'],
        ['label' => 'Average ticket',    'value' => '৳' . number_format($kpis['avg_ticket'], 0),  'icon' => 'bx-purchase-tag',  'tone' => 'sun'],
        ['label' => 'Hold conversion',   'value' => $kpis['hold_conversion'] . '%',                 'icon' => 'bx-time-five',     'tone' => 'leaf', 'hint' => 'Holds that became real bookings instead of expiring'],
        ['label' => 'Cancellation rate', 'value' => $kpis['cancellation_rate'] . '%',               'icon' => 'bx-x-circle',      'tone' => 'coral'],
        ['label' => 'Refunds to review', 'value' => number_format($kpis['refunds_pending']),        'icon' => 'bx-revision',      'tone' => 'berry'],
    ];
@endphp
<div class="row g-3 mb-4">
    @foreach($kpiCards as $card)
        <div class="col-6 col-md-4 col-xl-2">
            <div class="card-custom p-3 h-100 analytics-kpi tone-{{ $card['tone'] }}" @isset($card['hint']) title="{{ $card['hint'] }}" @endisset>
                <div class="kpi-icon mb-2"><i class='bx {{ $card['icon'] }}'></i></div>
                <div class="text-muted fw-bold text-uppercase" style="font-size: 0.68rem; letter-spacing: 0.04em;">{{ $card['label'] }}</div>
                <div class="fw-bold fs-4 text-dark text-nowrap">{{ $card['value'] }}</div>
            </div>
        </div>
    @endforeach
</div>

<div class="row g-4">
    <!-- Revenue trend -->
    <div class="col-xl-8">
        <div class="card-custom p-4 h-100">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <div>
                    <h6 class="fw-bold mb-0">Revenue & bookings by month</h6>
                    <small class="text-secondary">Bars: paid revenue (৳) · Line: number of bookings</small>
                </div>
            </div>
            <div style="height: 300px;"><canvas id="revenueChart" aria-label="Revenue and bookings by month" role="img"></canvas></div>
        </div>
    </div>

    <!-- Booking mix -->
    <div class="col-xl-4">
        <div class="card-custom p-4 h-100">
            <h6 class="fw-bold mb-0">Booking mix</h6>
            <small class="text-secondary">Bookings by transport type</small>
            <div class="mt-3" style="height: 260px;"><canvas id="typeChart" aria-label="Bookings by transport type" role="img"></canvas></div>
        </div>
    </div>

    <!-- Top routes -->
    <div class="col-xl-7">
        <div class="card-custom p-4 h-100">
            <h6 class="fw-bold mb-0">Top 5 routes</h6>
            <small class="text-secondary">By number of bookings (expired holds left out)</small>
            @if($topRoutes->isEmpty())
                <p class="text-secondary small mt-4 mb-0">No bookings in this period yet.</p>
            @else
                <div class="mt-3" style="height: 260px;"><canvas id="routesChart" aria-label="Top routes" role="img"></canvas></div>
            @endif
        </div>
    </div>

    <!-- Outcomes -->
    <div class="col-xl-5">
        <div class="card-custom p-4 h-100">
            <h6 class="fw-bold mb-0">Booking outcomes</h6>
            <small class="text-secondary">What happened to each booking, including seat holds</small>
            <div class="mt-3" style="height: 260px;"><canvas id="statusChart" aria-label="Booking outcomes" role="img"></canvas></div>
        </div>
    </div>
</div>

@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
(function () {
    if (typeof Chart === 'undefined') { return; }

    const palette = {
        teal: '#0d9488', sky: '#38bdf8', sun: '#ffc23d', coral: '#ff6b4a', berry: '#e0457b', leaf: '#22c55e', slate: '#94a3b8'
    };
    Chart.defaults.font.family = "'Plus Jakarta Sans', sans-serif";
    Chart.defaults.color = '#5b6676';
    Chart.defaults.plugins.legend.labels.usePointStyle = true;

    const taka = v => '৳' + Number(v).toLocaleString('en-US');

    const revenue = @json($revenueByMonth);
    new Chart(document.getElementById('revenueChart'), {
        data: {
            labels: revenue.map(r => r.label),
            datasets: [
                { type: 'bar', label: 'Paid revenue', data: revenue.map(r => r.revenue), backgroundColor: palette.teal, borderRadius: 10, yAxisID: 'y' },
                { type: 'line', label: 'Bookings', data: revenue.map(r => r.bookings), borderColor: palette.coral, backgroundColor: palette.coral, tension: 0.35, pointRadius: 4, yAxisID: 'y1' }
            ]
        },
        options: {
            maintainAspectRatio: false,
            layout: { padding: { left: 8 } },
            interaction: { mode: 'index', intersect: false },
            plugins: { tooltip: { callbacks: { label: c => c.dataset.yAxisID === 'y' ? `${c.dataset.label}: ${taka(c.parsed.y)}` : `${c.dataset.label}: ${c.parsed.y}` } } },
            scales: {
                y:  { beginAtZero: true, ticks: { callback: taka }, grid: { color: 'rgba(11,59,60,0.06)' } },
                y1: { beginAtZero: true, position: 'right', grid: { display: false }, ticks: { precision: 0 } },
                x:  { grid: { display: false } }
            }
        }
    });

    const types = @json($byType);
    new Chart(document.getElementById('typeChart'), {
        type: 'doughnut',
        data: {
            labels: types.map(t => t.label),
            datasets: [{ data: types.map(t => t.bookings), backgroundColor: [palette.sky, palette.coral, palette.sun, palette.leaf], borderWidth: 3, borderColor: '#fff' }]
        },
        options: { maintainAspectRatio: false, cutout: '62%', plugins: { legend: { position: 'bottom' } } }
    });

    const routesEl = document.getElementById('routesChart');
    if (routesEl) {
        const routes = @json($topRoutes);
        new Chart(routesEl, {
            type: 'bar',
            data: {
                labels: routes.map(r => r.route),
                datasets: [{ label: 'Bookings', data: routes.map(r => r.bookings), backgroundColor: [palette.teal, palette.sky, palette.sun, palette.coral, palette.berry], borderRadius: 10 }]
            },
            options: {
                indexAxis: 'y',
                maintainAspectRatio: false,
                plugins: { legend: { display: false }, tooltip: { callbacks: { afterLabel: c => 'Paid revenue: ' + taka(routes[c.dataIndex].revenue) } } },
                scales: { x: { beginAtZero: true, ticks: { precision: 0 }, grid: { color: 'rgba(11,59,60,0.06)' } }, y: { grid: { display: false } } }
            }
        });
    }

    const statuses = @json($byStatus);
    new Chart(document.getElementById('statusChart'), {
        type: 'bar',
        data: {
            labels: statuses.map(s => s.label),
            datasets: [{ label: 'Bookings', data: statuses.map(s => s.count), backgroundColor: [palette.teal, palette.leaf, palette.sun, palette.coral, palette.slate], borderRadius: 10 }]
        },
        options: {
            maintainAspectRatio: false,
            plugins: { legend: { display: false } },
            scales: { y: { beginAtZero: true, ticks: { precision: 0 }, grid: { color: 'rgba(11,59,60,0.06)' } }, x: { grid: { display: false } } }
        }
    });
})();
</script>
@endpush
