<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['franchise_id', 'currency', 'base_fee_paise', 'gst_rate', 'gst_amount_paise', 'total_amount_paise', 'approved_amount_paise', 'payment_status', 'registration_date', 'payment_completed_at'])]
class RegistrationFeeObligation extends Model
{
    protected $table = 'franchise_registration_fee_obligations';
    public function franchise(): BelongsTo { return $this->belongsTo(Franchise::class); }
    public function payments(): HasMany { return $this->hasMany(PaymentTransaction::class, 'obligation_id'); }
    protected function casts(): array { return ['gst_rate' => 'decimal:2', 'registration_date' => 'date', 'payment_completed_at' => 'datetime']; }
}
