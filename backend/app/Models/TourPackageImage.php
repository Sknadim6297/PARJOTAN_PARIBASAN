<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['tour_package_id', 'path', 'original_name', 'mime_type', 'size_bytes', 'is_cover', 'sort_order'])]
class TourPackageImage extends Model
{
    public function package(): BelongsTo { return $this->belongsTo(TourPackage::class, 'tour_package_id'); }
    protected function casts(): array { return ['is_cover' => 'boolean']; }
}
