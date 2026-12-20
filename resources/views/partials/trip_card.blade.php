@php
    /** @var array $trip */
    $p = $trip['package'];
    $over = $trip['left_over'] < 0;
    $typeBadge = ['flight' => 'badge-flight', 'bus' => 'badge-bus', 'train' => 'badge-train', 'tour' => 'badge-tour'][$p->type] ?? 'badge-tour';
    $typeIcon = ['flight' => 'bxs-plane-alt', 'bus' => 'bx-bus', 'train' => 'bx-train', 'tour' => 'bx-sun'][$p->type] ?? 'bx-map';
@endphp
<div class="col-md-6 col-lg-4">
    <div class="travel-card h-100 trip-card">
        <div class="travel-card-img-wrap" style="height: 170px;">
            <img src="{{ $p->image_url }}" alt="{{ $trip['destination'] }}" loading="lazy">
            <span class="travel-card-badge badge badge-pill {{ $typeBadge }}">
                <i class='bx {{ $typeIcon }} me-1'></i>{{ $trip['is_tour'] ? 'All-inclusive tour' : ucfirst($p->type) . ' trip' }}
            </span>
        </div>
        <div class="travel-card-body d-flex flex-column">
            <div class="small text-secondary mb-1">
                <i class='bx bx-map-pin text-primary'></i> {{ $p->from_location }} → <strong class="text-dark">{{ $trip['destination'] }}</strong>
            </div>
            <h6 class="fw-bold text-dark mb-3 text-truncate" title="{{ $p->title }}">{{ $p->title }}</h6>

            <ul class="list-unstyled small mb-3">
                @foreach($trip['breakdown'] as $line)
                    <li class="d-flex justify-content-between py-1 border-bottom border-light">
                        <span class="text-secondary">{{ $line['label'] }}</span>
                        <span class="fw-semibold">৳{{ number_format($line['amount']) }}</span>
                    </li>
                @endforeach
                <li class="d-flex justify-content-between pt-2">
                    <span class="fw-bold text-dark">Estimated total</span>
                    <span class="fw-bold {{ $over ? 'text-danger' : 'text-primary' }} fs-6">৳{{ number_format($trip['total']) }}</span>
                </li>
            </ul>

            <div class="mb-3">
                <div class="d-flex justify-content-between small mb-1">
                    <span class="text-secondary">Budget used</span>
                    <span class="fw-semibold {{ $over ? 'text-danger' : 'text-dark' }}">
                        {{ $over ? 'Over by ৳' . number_format(abs($trip['left_over'])) : $trip['budget_used'] . '% · ৳' . number_format($trip['left_over']) . ' left' }}
                    </span>
                </div>
                <div class="progress rounded-pill" style="height: 8px;" role="progressbar" aria-label="Budget used">
                    <div class="progress-bar rounded-pill {{ $over ? 'bg-danger' : '' }}" style="width: {{ $over ? 100 : $trip['budget_used'] }}%"></div>
                </div>
            </div>

            <div class="mt-auto d-flex gap-2">
                <span class="small text-secondary align-self-center me-auto">৳{{ number_format($trip['per_person']) }} / person</span>
                <a href="{{ route('booking', ['package_id' => $p->id]) }}" class="btn btn-primary-gradient btn-sm rounded-pill px-3">
                    Book this trip <i class='bx bx-right-arrow-alt'></i>
                </a>
            </div>
        </div>
    </div>
</div>
