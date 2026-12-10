<?php

namespace App\Http\Controllers;

use App\Http\Resources\FinancialSummaryResource;
use App\Http\Resources\PaymentTransactionResource;
use App\Models\Franchise;
use App\Models\PaymentTransaction;
use App\Models\Role;
use App\Services\FranchiseFinancialService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PaymentController extends Controller
{
    public function summary(Request $request, string $id, FranchiseFinancialService $financials): FinancialSummaryResource
    {
        $franchise = $this->authorizedFranchise($request, $id);
        return new FinancialSummaryResource($financials->summary($franchise->load(['registrationFee', 'membership'])));
    }

    public function index(Request $request, string $id): AnonymousResourceCollection
    {
        $franchise = $this->authorizedFranchise($request, $id);
        return PaymentTransactionResource::collection($franchise->payments()->with(['franchise.user', 'submitter:id,public_id,name', 'approver:id,public_id,name', 'rejector:id,public_id,name'])->latest('id')->paginate(20));
    }

    public function store(Request $request, string $id, FranchiseFinancialService $financials): PaymentTransactionResource
    {
        $franchise = $this->authorizedFranchise($request, $id);
        $isAdmin = $request->user()->hasRole(Role::ADMIN);
        $data = $request->validate([
            'amount_paise' => ['required', 'integer', 'min:1'],
            'payment_method' => ['required', Rule::in(['cash', 'upi', 'bank_transfer', 'cheque'])],
            'transaction_reference' => ['nullable', 'string', 'max:120'],
            'payment_date' => ['required', 'date', 'before_or_equal:today'],
            'remarks' => ['nullable', 'string', 'max:2000'],
            'proof' => ['nullable', 'file', 'max:10240', 'mimes:pdf,jpg,jpeg,png'],
            'idempotency_key' => ['required', 'string', 'max:120'],
            'confirm_received' => $isAdmin ? ['required', 'accepted'] : ['prohibited'],
        ]);
        if (! $isAdmin && ! $request->user()->hasRole(Role::MASTER_FRANCHISE)) abort(403);
        if ($request->hasFile('proof')) $data['proof_path'] = $request->file('proof')->storeAs('payment-proofs', Str::uuid().'.'.$request->file('proof')->extension(), 'local');
        $payment = $financials->createPayment($franchise, $request->user(), $data, $isAdmin);
        return new PaymentTransactionResource($payment->load(['franchise.user', 'submitter:id,public_id,name', 'approver:id,public_id,name']));
    }

    public function all(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate(['status' => ['nullable', Rule::in(['pending_approval', 'success', 'rejected'])], 'page' => ['sometimes', 'integer', 'min:1']]);
        $query = PaymentTransaction::query()->with(['franchise.user', 'submitter:id,public_id,name', 'approver:id,public_id,name', 'rejector:id,public_id,name'])->latest('id');
        if (! empty($filters['status'])) $query->where('status', $filters['status']);
        return PaymentTransactionResource::collection($query->paginate(20)->withQueryString());
    }

    public function show(Request $request, string $paymentId): PaymentTransactionResource
    {
        $payment = PaymentTransaction::query()->where('payment_id', $paymentId)->with(['franchise.user', 'submitter:id,public_id,name', 'approver:id,public_id,name', 'rejector:id,public_id,name'])->firstOrFail();
        abort_unless($request->user()->hasRole(Role::ADMIN) || $this->ownsSponsor($request, $payment->franchise), 403);
        return new PaymentTransactionResource($payment);
    }

    public function approve(Request $request, string $paymentId, FranchiseFinancialService $financials): PaymentTransactionResource
    {
        $payment = PaymentTransaction::query()->where('payment_id', $paymentId)->firstOrFail();
        $approved = $financials->approve($payment, $request->user());
        return new PaymentTransactionResource($approved->load(['franchise.user', 'submitter:id,public_id,name', 'approver:id,public_id,name']));
    }

    public function reject(Request $request, string $paymentId, FranchiseFinancialService $financials): PaymentTransactionResource
    {
        $data = $request->validate(['rejection_reason' => ['required', 'string', 'max:500']]);
        $payment = PaymentTransaction::query()->where('payment_id', $paymentId)->firstOrFail();
        $rejected = $financials->reject($payment, $request->user(), $data['rejection_reason']);
        return new PaymentTransactionResource($rejected->load(['franchise.user', 'submitter:id,public_id,name', 'rejector:id,public_id,name']));
    }

    public function receipt(Request $request, string $paymentId): PaymentTransactionResource
    {
        $payment = PaymentTransaction::query()->where('payment_id', $paymentId)->with(['franchise.user', 'submitter:id,public_id,name', 'approver:id,public_id,name'])->firstOrFail();
        abort_unless($payment->status === 'success' && ($request->user()->hasRole(Role::ADMIN) || $this->ownsSponsor($request, $payment->franchise)), 403);
        return new PaymentTransactionResource($payment);
    }

    public function proof(Request $request, string $paymentId)
    {
        $payment = PaymentTransaction::query()->where('payment_id', $paymentId)->firstOrFail();
        abort_unless($request->user()->hasRole(Role::ADMIN) || $this->ownsSponsor($request, $payment->franchise), 403);
        abort_unless($payment->proof_path && Storage::disk('local')->exists($payment->proof_path), 404);
        return Storage::disk('local')->download($payment->proof_path);
    }

    private function authorizedFranchise(Request $request, string $id): Franchise
    {
        $franchise = Franchise::query()->whereHas('user', fn (Builder $query) => $query->where('public_id', $id))->firstOrFail();
        abort_unless($request->user()->hasRole(Role::ADMIN) || $this->ownsSponsor($request, $franchise), 403);
        return $franchise;
    }

    private function ownsSponsor(Request $request, Franchise $franchise): bool
    {
        return $request->user()->hasRole(Role::MASTER_FRANCHISE)
            && $franchise->master_franchise_id === $request->user()->masterFranchise()->value('id');
    }
}
