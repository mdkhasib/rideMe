<?php

namespace App\Actions\Commute;

use App\Models\CommuteRequest;
use App\Models\PickupPoint;
use App\Models\User;
use App\Services\Fail;
use App\Support\Geo;
use Illuminate\Validation\Rule;

/**
 * "I travel from here to there at this time on these days." Places can be pinned on the map or chosen as areas;
 * a pin is matched to the nearest pickup point so drivers' routes can be matched to it.
 */
class CreateCommuteRequest
{
    /**
     * Validation rules shared by the website and the API. Fares are in paisa.
     *
     * @return array<string, mixed>
     */
    public static function rules(): array
    {
        $lat = ['nullable', 'numeric', 'between:20.5,26.7'];
        $lng = ['nullable', 'numeric', 'between:88,92.8'];

        return [
            'purpose' => ['nullable', Rule::in(CommuteRequest::PURPOSES)],
            'origin_area_id' => ['nullable', 'required_without:origin_lat', 'exists:areas,id'],
            'origin_lat' => ['required_without:origin_area_id'] + $lat,
            'origin_lng' => ['required_with:origin_lat'] + $lng,
            'origin_label' => ['nullable', 'string', 'max:150'],
            'destination_area_id' => ['nullable', 'required_without:destination_lat', 'exists:areas,id'],
            'destination_lat' => ['required_without:destination_area_id'] + $lat,
            'destination_lng' => ['required_with:destination_lat'] + $lng,
            'destination_label' => ['nullable', 'string', 'max:150'],
            'arrive_by' => ['required', 'date_format:H:i'],
            'days_of_week' => ['required', 'array', 'min:1'],
            'days_of_week.*' => ['integer', 'between:1,7'],
            'max_fare' => ['nullable', 'integer', 'min:1'],
            'women_only' => ['nullable', 'boolean'],
        ];
    }

    /** @param  array<string, mixed>  $data  validated input */
    public function handle(User $user, array $data): CommuteRequest
    {
        Fail::unless(empty($data['women_only']) || $user->gender === 'female', 'women_only', 'The women-only option is for female passengers.');

        [$originArea, $originLabel] = $this->place($data, 'origin');
        [$destinationArea, $destinationLabel] = $this->place($data, 'destination');

        $pinned = isset($data['origin_lat'], $data['destination_lat']);
        if ($pinned) {
            Fail::unless(Geo::distanceKm($data['origin_lat'], $data['origin_lng'], $data['destination_lat'], $data['destination_lng']) >= config('rideme.ride.min_distance_km'), 'destination_lat', 'The destination is too close to the start.');
        } else {
            Fail::unless($originArea !== $destinationArea, 'destination_area_id', 'The destination must be a different area.');
        }

        return CommuteRequest::create([
            'user_id' => $user->id,
            'purpose' => $data['purpose'] ?? 'office',
            'origin_area_id' => $originArea, 'origin_label' => $originLabel,
            'origin_lat' => $data['origin_lat'] ?? null, 'origin_lng' => $data['origin_lng'] ?? null,
            'destination_area_id' => $destinationArea, 'destination_label' => $destinationLabel,
            'destination_lat' => $data['destination_lat'] ?? null, 'destination_lng' => $data['destination_lng'] ?? null,
            'arrive_by' => $data['arrive_by'],
            'days_of_week' => array_map('intval', $data['days_of_week']),
            'max_fare' => $data['max_fare'] ?? null,
            'women_only' => (bool) ($data['women_only'] ?? false),
        ]);
    }

    /** @return array{0: int, 1: ?string} the area and the label for one end of the trip */
    private function place(array $data, string $side): array
    {
        if (! empty($data["{$side}_area_id"]) && ! isset($data["{$side}_lat"])) {
            return [(int) $data["{$side}_area_id"], $data["{$side}_label"] ?? null];
        }

        $nearest = PickupPoint::nearestTo((float) $data["{$side}_lat"], (float) $data["{$side}_lng"]);
        Fail::unless((bool) $nearest, "{$side}_lat", 'There are no pickup points in RideMe yet.');

        return [(int) ($data["{$side}_area_id"] ?? $nearest->area_id), $data["{$side}_label"] ?? 'Near '.$nearest->name];
    }
}
