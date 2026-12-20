<?php

namespace App\Http\Controllers;

use App\Models\Package;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Budget Trip Finder: "I have ৳X for N people and D days - where can I go?"
 *
 * Two kinds of trip are costed:
 *  - Transport trips (flight / bus / train): return fare for everyone, plus
 *    an estimated daily cost at the destination for the chosen comfort level.
 *  - Tour packages: all-inclusive price per person.
 * Trips within budget are ranked by how well they use it.
 */
class TripFinderController extends Controller
{
    public function index(Request $request)
    {
        $config = config('smarttrip.trip_finder');
        $levels = $config['comfort_levels'];

        $origins = Package::query()->distinct()->orderBy('from_location')->pluck('from_location')->filter()->values();

        $searched = $request->filled('budget');
        $input = [
            'budget'     => 15000,
            'travellers' => 2,
            'days'       => 3,
            'from'       => 'Dhaka',
            'comfort'    => 'standard',
            'mode'       => 'any',
        ];
        $results = collect();
        $nearMisses = collect();

        if ($searched) {
            $input = $request->validate([
                'budget'     => 'required|integer|min:500|max:1000000',
                'travellers' => 'required|integer|min:1|max:' . $config['max_travellers'],
                'days'       => 'required|integer|min:1|max:' . $config['max_days'],
                'from'       => 'required|string|max:100',
                'comfort'    => 'required|in:' . implode(',', array_keys($levels)),
                'mode'       => 'required|in:any,flight,bus,train,tour',
            ], [
                'budget.min' => 'Please enter a budget of at least ৳500.',
            ]);

            $all = $this->costTrips($input, $levels[$input['comfort']]['daily_cost']);

            $results = $all->filter(fn ($t) => $t['total'] <= $input['budget'])
                ->sortByDesc('budget_used')
                ->take($config['max_results'])
                ->values();

            // Nothing fits? Show the cheapest options just over budget.
            if ($results->isEmpty()) {
                $nearMisses = $all->sortBy('total')->take(3)->values();
            }
        }

        return view('trip_finder', compact('input', 'levels', 'origins', 'searched', 'results', 'nearMisses'));
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    protected function costTrips(array $input, int $dailyCost): Collection
    {
        $people = (int) $input['travellers'];
        $days = (int) $input['days'];
        $nights = max(0, $days - 1);

        $packages = Package::query()
            ->where('from_location', $input['from'])
            ->where('available_seats', '>=', $people)
            ->when($input['mode'] !== 'any', fn ($q) => $q->where('type', $input['mode']))
            ->get();

        return $packages->map(function (Package $p) use ($people, $days, $nights, $dailyCost, $input) {
            $isTour = $p->type === 'tour';

            if ($isTour) {
                $travel = (float) $p->price * $people;
                $stay = 0.0;
                $breakdown = [
                    ['label' => "Tour package × {$people}", 'amount' => $travel],
                ];
            } else {
                $travel = (float) $p->price * 2 * $people; // there and back
                $stay = (float) $dailyCost * $days * $people;
                $breakdown = [
                    ['label' => "Return fare × {$people}", 'amount' => $travel],
                    ['label' => "Stay & food ({$days} day" . ($days > 1 ? 's' : '') . " × {$people})", 'amount' => $stay],
                ];
            }

            $total = round($travel + $stay, 2);

            return [
                'package'     => $p,
                'is_tour'     => $isTour,
                'destination' => $p->to_location ?: $p->location,
                'breakdown'   => $breakdown,
                'total'       => $total,
                'per_person'  => round($total / $people, 2),
                'left_over'   => round($input['budget'] - $total, 2),
                'budget_used' => $input['budget'] > 0 ? (int) min(100, round($total / $input['budget'] * 100)) : 0,
                'nights'      => $nights,
            ];
        });
    }
}
