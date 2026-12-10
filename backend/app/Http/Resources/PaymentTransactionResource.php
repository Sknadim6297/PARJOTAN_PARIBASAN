<?php

namespace App\Http\Resources;

use App\Models\PaymentTransaction;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin PaymentTransaction */
class PaymentTransactionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'payment_id' => $this->payment_id,
            'franchise_id' => $this->franchise?->user?->public_id,
            'amount_paise' => (int) $this->amount_paise,
            'currency' => $this->currency,
            'payment_method' => $this->payment_method,
            'transaction_reference' => $this->transaction_reference,
            'payment_date' => $this->payment_date?->toDateString(),
            'remarks' => $this->remarks,
            'status' => $this->status,
            'submitted_by' => $this->submitter ? ['id' => $this->submitter->public_id, 'name' => $this->submitter->name] : null,
            'submitted_at' => $this->submitted_at?->toISOString(),
            'approved_by' => $this->approver ? ['id' => $this->approver->public_id, 'name' => $this->approver->name] : null,
            'approved_at' => $this->approved_at?->toISOString(),
            'rejected_by' => $this->rejector ? ['id' => $this->rejector->public_id, 'name' => $this->rejector->name] : null,
            'rejected_at' => $this->rejected_at?->toISOString(),
            'rejection_reason' => $this->rejection_reason,
            'receipt_number' => $this->receipt_number,
        ];
    }
}
