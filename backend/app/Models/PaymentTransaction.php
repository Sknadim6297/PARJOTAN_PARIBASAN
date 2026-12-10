<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['payment_id', 'franchise_id', 'obligation_id', 'amount_paise', 'currency', 'payment_method', 'transaction_reference', 'payment_date', 'proof_path', 'remarks', 'submitted_by', 'submitted_at', 'status', 'approved_by', 'approved_at', 'rejected_by', 'rejected_at', 'rejection_reason', 'receipt_number', 'idempotency_key'])]
#[Hidden(['proof_path'])]
class PaymentTransaction extends Model
{
    protected $table = 'franchise_payment_transactions';
    public function franchise(): BelongsTo { return $this->belongsTo(Franchise::class); }
    public function obligation(): BelongsTo { return $this->belongsTo(RegistrationFeeObligation::class, 'obligation_id'); }
    public function submitter(): BelongsTo { return $this->belongsTo(User::class, 'submitted_by'); }
    public function approver(): BelongsTo { return $this->belongsTo(User::class, 'approved_by'); }
    public function rejector(): BelongsTo { return $this->belongsTo(User::class, 'rejected_by'); }
    protected function casts(): array { return ['payment_date' => 'date', 'submitted_at' => 'datetime', 'approved_at' => 'datetime', 'rejected_at' => 'datetime']; }
}
