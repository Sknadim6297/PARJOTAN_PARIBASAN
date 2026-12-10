<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['public_id', 'created_by', 'name', 'destination', 'category', 'description', 'days', 'nights', 'departure_date', 'return_date', 'price_per_person_paise', 'gst_percentage', 'gst_amount_paise', 'total_price_paise', 'seat_capacity', 'facilities', 'accommodation_details', 'transportation_details', 'inclusions', 'exclusions', 'status'])]
class TourPackage extends Model
{
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }
    public function images(): HasMany { return $this->hasMany(TourPackageImage::class)->orderBy('sort_order'); }
    public function coverImage(): HasMany { return $this->hasMany(TourPackageImage::class)->where('is_cover', true)->orderBy('sort_order'); }
    public function itineraries(): HasMany { return $this->hasMany(TourPackageItinerary::class)->orderBy('day_number'); }

    protected function casts(): array
    {
        return ['facilities' => 'array', 'departure_date' => 'date', 'return_date' => 'date', 'gst_percentage' => 'decimal:2'];
    }
}
