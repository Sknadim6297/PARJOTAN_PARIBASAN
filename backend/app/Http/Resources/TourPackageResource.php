<?php

namespace App\Http\Resources;

use App\Models\TourPackage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin TourPackage */
class TourPackageResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->public_id, 'name' => $this->name, 'destination' => $this->destination,
            'category' => $this->category, 'description' => $this->description, 'days' => (int) $this->days, 'nights' => (int) $this->nights,
            'departure_date' => $this->departure_date?->toDateString(), 'return_date' => $this->return_date?->toDateString(),
            'price_per_person_paise' => (int) $this->price_per_person_paise, 'gst_percentage' => (string) $this->gst_percentage,
            'gst_amount_paise' => (int) $this->gst_amount_paise, 'total_price_paise' => (int) $this->total_price_paise,
            'seat_capacity' => (int) $this->seat_capacity, 'facilities' => $this->facilities ?? [],
            'accommodation_details' => $this->accommodation_details, 'transportation_details' => $this->transportation_details,
            'inclusions' => $this->inclusions, 'exclusions' => $this->exclusions, 'status' => $this->status,
            'images' => $this->whenLoaded('images', fn () => TourPackageImageResource::collection($this->images)),
            'itinerary' => $this->whenLoaded('itineraries', fn () => TourPackageItineraryResource::collection($this->itineraries)),
            'created_by' => $this->whenLoaded('creator', fn () => ['id' => $this->creator->public_id, 'name' => $this->creator->name]),
            'created_at' => $this->created_at?->toISOString(), 'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
