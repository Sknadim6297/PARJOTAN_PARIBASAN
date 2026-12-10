<?php

namespace App\Services;

use App\Models\Franchise;
use App\Models\Membership;
use App\Models\PaymentTransaction;
use App\Models\RegistrationFeeObligation;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class FranchiseFinancialService
{
    public const BASE_FEE_PAISE = 5000000;
    public const GST_RATE = '18.00';
    public const GST_PAISE = 900000;
    public const TOTAL_FEE_PAISE = 5900000;
    public const VALIDITY_MONTHS = 36;

    public function createObligation(Franchise $franchise): RegistrationFeeObligation
    {
        $obligation = RegistrationFeeObligation::query()->firstOrCreate(
            ['franchise_id' => $franchise->id],
            [
                'currency' => 'INR', 'base_fee_paise' => self::BASE_FEE_PAISE, 'gst_rate' => self::GST_RATE,
                'gst_amount_paise' => self::GST_PAISE, 'total_amount_paise' => self::TOTAL_FEE_PAISE,
                'approved_amount_paise' => 0, 'payment_status' => 'payment_pending',
                'registration_date' => $franchise->registration_date,
            ],
        );
        Membership::query()->firstOrCreate(
            ['franchise_id' => $franchise->id],
            ['status' => 'inactive', 'validity_duration_months' => self::VALIDITY_MONTHS],
        );
        return $obligation;
    }

    public function summary(Franchise $franchise): array
    {
        $obligation = $franchise->registrationFee ?? $this->createObligation($franchise);
        $pending = (int) $obligation->payments()->where('status', 'pending_approval')->sum('amount_paise');
        $approved = (int) $obligation->approved_amount_paise;
        $outstanding = max(0, self::TOTAL_FEE_PAISE - $approved);
        return [
            'currency' => 'INR', 'base_fee_paise' => (int) $obligation->base_fee_paise,
            'gst_rate' => (string) $obligation->gst_rate, 'gst_amount_paise' => (int) $obligation->gst_amount_paise,
            'total_amount_paise' => (int) $obligation->total_amount_paise, 'approved_amount_paise' => $approved,
            'pending_amount_paise' => $pending, 'outstanding_amount_paise' => $outstanding,
            'payment_status' => $obligation->payment_status,
            'payment_completed_at' => optional($obligation->payment_completed_at)->toISOString(),
            'membership' => [
                'status' => $franchise->membership?->status ?? 'inactive',
                'activated_at' => optional($franchise->membership?->activated_at)->toISOString(),
                'validity_duration_months' => $franchise->membership?->validity_duration_months ?? self::VALIDITY_MONTHS,
                'validity_start_date' => optional($franchise->membership?->validity_start_date)->toDateString(),
                'expiry_date' => optional($franchise->membership?->expiry_date)->toDateString(),
            ],
        ];
    }

    public function createPayment(Franchise $franchise, User $actor, array $data, bool $adminApproved): PaymentTransaction
    {
        return DB::transaction(function () use ($franchise, $actor, $data, $adminApproved): PaymentTransaction {
            $obligation = RegistrationFeeObligation::query()->lockForUpdate()->where('franchise_id', $franchise->id)->first();
            if (! $obligation) throw (new ModelNotFoundException())->setModel(RegistrationFeeObligation::class, [$franchise->id]);
            $existing = PaymentTransaction::query()->where('idempotency_key', $data['idempotency_key'])->first();
            if ($existing) throw ValidationException::withMessages(['idempotency_key' => 'Payment has already been processed.']);
            $pending = (int) $obligation->payments()->where('status', 'pending_approval')->sum('amount_paise');
            $available = (int) $obligation->total_amount_paise - (int) $obligation->approved_amount_paise - $pending;
            if ($data['amount_paise'] > $available) throw ValidationException::withMessages(['amount_paise' => 'Payment exceeds the remaining registration fee balance.']);
            $payment = new PaymentTransaction([
                'payment_id' => (string) Str::uuid(), 'franchise_id' => $franchise->id, 'obligation_id' => $obligation->id,
                'amount_paise' => $data['amount_paise'], 'currency' => 'INR', 'payment_method' => $data['payment_method'],
                'transaction_reference' => $data['transaction_reference'] ?? null, 'payment_date' => $data['payment_date'],
                'remarks' => $data['remarks'] ?? null, 'proof_path' => $data['proof_path'] ?? null, 'submitted_by' => $actor->id, 'submitted_at' => now(),
                'status' => $adminApproved ? 'success' : 'pending_approval', 'idempotency_key' => $data['idempotency_key'],
            ]);
            if ($adminApproved) {
                $payment->approved_by = $actor->id;
                $payment->approved_at = now();
                $payment->receipt_number = $this->receiptNumber();
            }
            $payment->save();
            if ($adminApproved) $this->applyApproval($obligation, $franchise, $payment);
            return $payment;
        }, 3);
    }

    public function approve(PaymentTransaction $payment, User $admin): PaymentTransaction
    {
        return DB::transaction(function () use ($payment, $admin): PaymentTransaction {
            $payment = PaymentTransaction::query()->lockForUpdate()->with('franchise')->findOrFail($payment->id);
            if ($payment->status !== 'pending_approval') throw ValidationException::withMessages(['status' => 'Payment has already been processed.']);
            $obligation = RegistrationFeeObligation::query()->lockForUpdate()->findOrFail($payment->obligation_id);
            $available = (int) $obligation->total_amount_paise - (int) $obligation->approved_amount_paise;
            if ($payment->amount_paise > $available) throw ValidationException::withMessages(['amount_paise' => 'Payment exceeds the remaining registration fee balance.']);
            $payment->status = 'success'; $payment->approved_by = $admin->id; $payment->approved_at = now(); $payment->receipt_number = $this->receiptNumber(); $payment->save();
            $this->applyApproval($obligation, $payment->franchise, $payment);
            return $payment;
        }, 3);
    }

    public function reject(PaymentTransaction $payment, User $admin, string $reason): PaymentTransaction
    {
        return DB::transaction(function () use ($payment, $admin, $reason): PaymentTransaction {
            $payment = PaymentTransaction::query()->lockForUpdate()->findOrFail($payment->id);
            if ($payment->status !== 'pending_approval') throw ValidationException::withMessages(['status' => 'Payment has already been processed.']);
            $payment->status = 'rejected'; $payment->rejected_by = $admin->id; $payment->rejected_at = now(); $payment->rejection_reason = $reason; $payment->save();
            return $payment;
        }, 3);
    }

    private function applyApproval(RegistrationFeeObligation $obligation, Franchise $franchise, PaymentTransaction $payment): void
    {
        $approved = (int) $obligation->approved_amount_paise + (int) $payment->amount_paise;
        $obligation->approved_amount_paise = $approved;
        $total = (int) $obligation->total_amount_paise;
        $obligation->payment_status = $approved === $total ? 'success' : 'partially_paid';
        if ($approved === $total) $obligation->payment_completed_at = now();
        $obligation->save();
        $membership = Membership::query()->lockForUpdate()->firstOrCreate(['franchise_id' => $franchise->id], ['status' => 'inactive', 'validity_duration_months' => self::VALIDITY_MONTHS]);
        if ($approved === $total && $membership->status !== 'active') {
            $membership->status = 'active'; $membership->activated_at = now();
            // Validity dates are intentionally not fabricated; the approved policy does not define a start date.
            $membership->save();
        }
    }

    private function receiptNumber(): string
    {
        do { $number = 'PPRC-'.strtoupper(Str::random(16)); } while (PaymentTransaction::query()->where('receipt_number', $number)->exists());
        return $number;
    }
}
