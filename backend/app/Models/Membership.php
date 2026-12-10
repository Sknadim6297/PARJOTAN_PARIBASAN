<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['franchise_id', 'status', 'activated_at', 'validity_duration_months', 'validity_start_date', 'expiry_date'])]
class Membership extends Model
{
    protected $table = 'franchise_memberships';
    public function franchise(): BelongsTo { return $this->belongsTo(Franchise::class); }
    protected function casts(): array { return ['activated_at' => 'datetime', 'validity_start_date' => 'date', 'expiry_date' => 'date']; }
}
