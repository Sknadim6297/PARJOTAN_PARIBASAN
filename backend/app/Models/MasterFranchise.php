<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['mobile', 'address', 'city', 'state', 'pin_code'])]
class MasterFranchise extends Model
{
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function franchises(): HasMany
    {
        return $this->hasMany(Franchise::class);
    }

    protected function casts(): array
    {
        return ['registration_date' => 'date'];
    }
}
