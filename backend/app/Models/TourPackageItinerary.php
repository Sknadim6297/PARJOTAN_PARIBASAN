<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['tour_package_id', 'day_number', 'title', 'description'])]
class TourPackageItinerary extends Model
{
    public function package(): BelongsTo { return $this->belongsTo(TourPackage::class, 'tour_package_id'); }
}
