@extends('layouts.app')

@section('title', 'Budget Trip Finder | SmartTrip BD')

@section('content')
<div class="py-5 bg-slate-50">
    <div class="container-xl">

        <!-- Header -->
        <div class="text-center mx-auto mb-4" style="max-width: 760px;">
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb justify-content-center mb-2 small">
                    <li class="breadcrumb-item"><a href="{{ url('/') }}">Home</a></li>
                    <li class="breadcrumb-item active" aria-current="page">Budget Trip Finder</li>
                </ol>
            </nav>
            <span class="badge bg-primary-subtle text-primary border border-primary-subtle rounded-pill px-3 py-1.5 fw-bold text-uppercase mb-2">
                <i class='bx bx-wallet me-1'></i>Plan by budget
            </span>
            <h1 class="display-6 fw-bold mb-2">Where can my budget take me?</h1>
            <p class="text-secondary mb-0">
                Tell us how much you want to spend, how many people are going and for how long.
                We cost every trip, fares, stay and food included, and show the ones that fit.
            </p>
        </div>

        <!-- Search form -->
        <form method="GET" action="{{ route('trip.finder') }}" class="search-widget-card mt-0 mb-5" novalidate>
            <div class="row g-3 align-items-end">
                <div class="col-md-6 col-lg-3">
                    <label class="form-label" for="tfBudget">Total budget (৳)</label>
                    <div class="input-group">
                        <span class="input-group-text">৳</span>
                        <input type="number" class="form-control @error('budget') is-invalid @enderror" id="tfBudget" name="budget"
                               min="500" step="500" value="{{ old('budget', $input['budget']) }}" required>
                    </div>
                    @error('budget')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
                </div>
                <div class="col-6 col-lg-2">
                    <label class="form-label" for="tfTravellers">Travellers</label>
                    <select class="form-select" id="tfTravellers" name="travellers">
                        @for($i = 1; $i <= config('smarttrip.trip_finder.max_travellers'); $i++)
                            <option value="{{ $i }}" @selected((int) $input['travellers'] === $i)>{{ $i }} {{ $i === 1 ? 'person' : 'people' }}</option>
                        @endfor
                    </select>
                </div>
                <div class="col-6 col-lg-2">
                    <label class="form-label" for="tfDays">Trip length</label>
                    <select class="form-select" id="tfDays" name="days">
                        @for($i = 1; $i <= config('smarttrip.trip_finder.max_days'); $i++)
                            <option value="{{ $i }}" @selected((int) $input['days'] === $i)>{{ $i }} {{ $i === 1 ? 'day' : 'days' }}</option>
                        @endfor
                    </select>
                </div>
                <div class="col-md-6 col-lg-2">
                    <label class="form-label" for="tfFrom">Starting from</label>
                    <select class="form-select" id="tfFrom" name="from">
                        @foreach($origins as $origin)
                            <option value="{{ $origin }}" @selected($input['from'] === $origin)>{{ $origin }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-6 col-lg-3">
                    <label class="form-label" for="tfMode">Travel by</label>
                    <select class="form-select" id="tfMode" name="mode">
                        @foreach(['any' => 'Anything', 'flight' => 'Flight', 'bus' => 'Bus', 'train' => 'Train', 'tour' => 'Tour package'] as $value => $label)
                            <option value="{{ $value }}" @selected($input['mode'] === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="col-lg-9">
                    <span class="form-label d-block">Comfort level</span>
                    <div class="d-flex flex-wrap gap-2">
                        @foreach($levels as $key => $level)
                            <input type="radio" class="btn-check" name="comfort" id="comfort-{{ $key }}" value="{{ $key }}" @checked($input['comfort'] === $key)>
                            <label class="btn btn-outline-primary rounded-pill px-3 text-start" for="comfort-{{ $key }}">
                                <span class="fw-bold">{{ $level['label'] }}</span>
                                <span class="small opacity-75 d-block" style="font-size: 0.72rem;">৳{{ number_format($level['daily_cost']) }}/person/day · {{ $level['hint'] }}</span>
                            </label>
                        @endforeach
                    </div>
                </div>
                <div class="col-lg-3">
                    <button type="submit" class="btn btn-primary-gradient btn-lg w-100 rounded-pill">
                        <i class='bx bx-search-alt me-1'></i> Find my trips
                    </button>
                </div>
            </div>
        </form>

        @if($searched)
            @if($results->isNotEmpty())
                <div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-3">
                    <div>
                        <h3 class="fw-bold mb-1">{{ $results->count() }} {{ $results->count() === 1 ? 'trip fits' : 'trips fit' }} your ৳{{ number_format($input['budget']) }} budget</h3>
                        <p class="text-secondary small mb-0">
                            {{ $input['travellers'] }} {{ (int) $input['travellers'] === 1 ? 'person' : 'people' }} ·
                            {{ $input['days'] }} {{ (int) $input['days'] === 1 ? 'day' : 'days' }} ·
                            from {{ $input['from'] }} · {{ $levels[$input['comfort']]['label'] }} comfort.
                            Best use of your budget first.
                        </p>
                    </div>
                </div>

                <div class="row g-4">
                    @foreach($results as $trip)
                        @include('partials.trip_card', ['trip' => $trip, 'input' => $input])
                    @endforeach
                </div>
            @else
                <div class="bg-white rounded-4 shadow-sm p-4 p-md-5 text-center mb-4">
                    <div class="brand-icon-box mx-auto mb-3" style="width: 56px; height: 56px; font-size: 1.6rem;"><i class='bx bx-wallet-alt'></i></div>
                    <h4 class="fw-bold mb-1">Nothing fits ৳{{ number_format($input['budget']) }} yet</h4>
                    <p class="text-secondary mb-0">Try a bigger budget, fewer days, fewer travellers or a lower comfort level.</p>
                </div>

                @if($nearMisses->isNotEmpty())
                    <h5 class="fw-bold mb-3">Closest options, just over budget</h5>
                    <div class="row g-4">
                        @foreach($nearMisses as $trip)
                            @include('partials.trip_card', ['trip' => $trip, 'input' => $input])
                        @endforeach
                    </div>
                @endif
            @endif

            <p class="text-secondary small mt-4 mb-0">
                <i class='bx bx-info-circle me-1'></i>
                Estimates: transport trips include the return fare for everyone plus the daily cost of your comfort level
                at the destination. Tour packages are all-inclusive, priced per person. Final prices are confirmed at booking.
            </p>
        @endif

    </div>
</div>
@endsection
