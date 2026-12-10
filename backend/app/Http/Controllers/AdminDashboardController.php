<?php

namespace App\Http\Controllers;

use App\Models\MasterFranchise;
use App\Models\Franchise;
use App\Models\Membership;
use App\Models\PaymentTransaction;
use App\Models\RegistrationFeeObligation;
use App\Models\TourPackage;
use Illuminate\Http\JsonResponse;

class AdminDashboardController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $recentMasters = MasterFranchise::query()->with('user:id,public_id,name')->latest('registration_date')->limit(10)->get()
            ->map(fn (MasterFranchise $profile): array => [
                'id' => $profile->user->public_id, 'name' => $profile->user->name,
                'type' => 'master_franchise', 'registration_date' => $profile->registration_date->toDateString(),
            ]);
        $recentFranchises = Franchise::query()->with('user:id,public_id,name')->latest('registration_date')->limit(10)->get()
            ->map(fn (Franchise $profile): array => [
                'id' => $profile->user->public_id, 'name' => $profile->user->name,
                'type' => 'franchise', 'registration_date' => $profile->registration_date->toDateString(),
            ]);
        $approved = (int) RegistrationFeeObligation::query()->sum('approved_amount_paise');
        $total = (int) RegistrationFeeObligation::query()->sum('total_amount_paise');
        return response()->json(['data' => [
            'business_modules_available' => true,
            'metrics' => [
                'master_franchises' => MasterFranchise::query()->count(),
                'franchises' => Franchise::query()->count(),
                'active_franchises' => Membership::query()->where('status', 'active')->count(),
                'inactive_franchises' => Membership::query()->where('status', 'inactive')->count(),
                'expired_franchises' => 0,
                'fully_paid_franchises' => RegistrationFeeObligation::query()->where('payment_status', 'success')->count(),
                'partially_paid_franchises' => RegistrationFeeObligation::query()->where('payment_status', 'partially_paid')->count(),
                'unpaid_franchises' => RegistrationFeeObligation::query()->where('payment_status', 'payment_pending')->count(),
                'pending_payment_approvals' => PaymentTransaction::query()->where('status', 'pending_approval')->count(),
                'customers' => 0,
                'packages' => TourPackage::query()->count(),
                'registration_fee_collections_paise' => $approved,
                'outstanding_registration_fees_paise' => max(0, $total - $approved),
            ],
            'currency' => 'INR',
            'revenue' => [],
            'recent_registrations' => $recentMasters->concat($recentFranchises)->sortByDesc('registration_date')->values()->take(10),
        ]]);
    }
}
