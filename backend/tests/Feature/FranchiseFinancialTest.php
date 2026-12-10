<?php

namespace Tests\Feature;

use App\Models\Franchise;
use App\Models\Membership;
use App\Models\PaymentTransaction;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class FranchiseFinancialTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $user = User::factory()->create(['public_id' => 'PPAD0001', 'email' => 'admin@example.test']);
        $user->roles()->attach(Role::query()->where('name', Role::ADMIN)->firstOrFail());
        return $user;
    }

    private function sponsor(User $admin): User
    {
        $this->actingAs($admin, 'sanctum');
        $this->postJson('/api/admin/master-franchises', [
            'name' => 'North Network', 'email' => 'sponsor@example.test', 'mobile' => '+919876543210', 'address' => '12 North Road',
            'city' => 'Kolkata', 'state' => 'West Bengal', 'pin_code' => '700001', 'password' => 'fixture-master-password-81', 'password_confirmation' => 'fixture-master-password-81',
        ])->assertCreated();
        return User::query()->where('email', 'sponsor@example.test')->firstOrFail();
    }

    private function franchise(User $admin, User $sponsor, string $email = 'franchise@example.test', bool $legacyUnpaid = false): string
    {
        $this->actingAs($admin, 'sanctum');
        $response = $this->postJson('/api/admin/franchises', [
            'name' => 'East Franchise', 'email' => $email, 'mobile' => '+919876543211', 'address' => '14 South Road',
            'city' => 'Kolkata', 'state' => 'West Bengal', 'pin_code' => '700002', 'master_franchise_id' => $sponsor->public_id,
            'password' => 'fixture-franchise-password-81', 'password_confirmation' => 'fixture-franchise-password-81',
            'initial_payment_amount_paise' => 5900000, 'initial_payment_method' => 'cash', 'initial_payment_date' => today()->toDateString(), 'initial_payment_confirm_received' => true,
        ])->assertCreated();
        $id = $response->json('data.id');
        if ($legacyUnpaid) {
            $franchise = Franchise::query()->whereHas('user', fn ($query) => $query->where('public_id', $id))->firstOrFail();
            DB::table('franchise_payment_transactions')->where('franchise_id', $franchise->id)->delete();
            DB::table('franchise_registration_fee_obligations')->where('franchise_id', $franchise->id)->update(['approved_amount_paise' => 0, 'payment_status' => 'payment_pending', 'payment_completed_at' => null]);
            DB::table('franchise_memberships')->where('franchise_id', $franchise->id)->update(['status' => 'inactive', 'activated_at' => null]);
        }
        return $id;
    }

    public function test_registration_creates_fee_obligation_and_inactive_membership(): void
    {
        $admin = $this->admin(); $sponsor = $this->sponsor($admin); $id = $this->franchise($admin, $sponsor, 'franchise@example.test', true);
        $this->assertDatabaseHas('franchise_registration_fee_obligations', ['base_fee_paise' => 5000000, 'gst_amount_paise' => 900000, 'total_amount_paise' => 5900000, 'approved_amount_paise' => 0, 'payment_status' => 'payment_pending']);
        $this->assertDatabaseHas('franchise_memberships', ['status' => 'inactive', 'validity_duration_months' => 36]);
        $this->actingAs($admin, 'sanctum')->getJson("/api/admin/franchises/{$id}/financial-summary")->assertOk()->assertJsonPath('data.total_amount_paise', 5900000)->assertJsonPath('data.membership.status', 'inactive');
    }

    public function test_admin_partial_and_full_payment_update_membership(): void
    {
        $admin = $this->admin(); $sponsor = $this->sponsor($admin); $id = $this->franchise($admin, $sponsor, 'franchise@example.test', true);
        $payload = ['amount_paise' => 2500000, 'payment_method' => 'upi', 'payment_date' => today()->toDateString(), 'idempotency_key' => 'partial-1', 'confirm_received' => true];
        $this->actingAs($admin, 'sanctum')->postJson("/api/admin/franchises/{$id}/payments", $payload)->assertCreated()->assertJsonPath('data.status', 'success');
        $this->assertDatabaseHas('franchise_memberships', ['status' => 'inactive']);
        $this->actingAs($admin, 'sanctum')->postJson("/api/admin/franchises/{$id}/payments", array_merge($payload, ['amount_paise' => 3400000, 'idempotency_key' => 'full-2']))->assertCreated();
        $this->assertDatabaseHas('franchise_memberships', ['status' => 'active']);
        $this->assertDatabaseHas('franchise_registration_fee_obligations', ['approved_amount_paise' => 5900000, 'payment_status' => 'success']);
    }

    public function test_admin_registration_accepts_initial_payment_atomically(): void
    {
        $admin = $this->admin(); $sponsor = $this->sponsor($admin);
        $this->actingAs($admin, 'sanctum')->postJson('/api/admin/franchises', [
            'name' => 'Paid Franchise', 'email' => 'paid@example.test', 'mobile' => '+919876543212', 'address' => '14 South Road',
            'city' => 'Kolkata', 'state' => 'West Bengal', 'pin_code' => '700002', 'master_franchise_id' => $sponsor->public_id,
            'password' => 'fixture-franchise-password-81', 'password_confirmation' => 'fixture-franchise-password-81',
            'initial_payment_amount_paise' => 5900000, 'initial_payment_method' => 'upi', 'initial_payment_date' => today()->toDateString(), 'initial_transaction_reference' => 'UPI-PAID-1', 'initial_payment_confirm_received' => true,
        ])->assertCreated();
        $this->assertDatabaseHas('franchise_registration_fee_obligations', ['approved_amount_paise' => 5900000, 'payment_status' => 'success']);
        $this->assertDatabaseHas('franchise_memberships', ['status' => 'active']);
        $this->assertDatabaseHas('franchise_payment_transactions', ['amount_paise' => 5900000, 'status' => 'success']);
    }

    public function test_master_payment_requires_approval_and_duplicate_email_is_rejected(): void
    {
        $admin = $this->admin(); $sponsor = $this->sponsor($admin); $id = $this->franchise($admin, $sponsor, 'franchise@example.test', true);
        $this->actingAs($sponsor, 'sanctum')->postJson("/api/master/franchises/{$id}/payments", ['amount_paise' => 1000000, 'payment_method' => 'cash', 'payment_date' => today()->toDateString(), 'idempotency_key' => 'master-1'])->assertCreated()->assertJsonPath('data.status', 'pending_approval');
        $this->assertDatabaseHas('franchise_registration_fee_obligations', ['approved_amount_paise' => 0]);
        $this->actingAs($admin, 'sanctum')->postJson('/api/admin/franchises', ['name' => 'Duplicate', 'email' => 'franchise@example.test', 'mobile' => '+919876543222', 'address' => '14 South Road', 'city' => 'Kolkata', 'state' => 'West Bengal', 'pin_code' => '700002', 'master_franchise_id' => $sponsor->public_id, 'password' => 'fixture-franchise-password-81', 'password_confirmation' => 'fixture-franchise-password-81'])->assertUnprocessable()->assertJsonValidationErrors('email');
    }

    public function test_admin_can_approve_and_reject_master_submitted_payments(): void
    {
        $admin = $this->admin(); $sponsor = $this->sponsor($admin); $id = $this->franchise($admin, $sponsor, 'franchise@example.test', true);
        $this->actingAs($sponsor, 'sanctum')->postJson("/api/master/franchises/{$id}/payments", ['amount_paise' => 1000000, 'payment_method' => 'bank_transfer', 'payment_date' => today()->toDateString(), 'idempotency_key' => 'approve-me'])->assertCreated();
        $payment = PaymentTransaction::query()->firstOrFail();
        $this->actingAs($admin, 'sanctum')->postJson('/api/admin/payments/'.$payment->payment_id.'/approve')->assertOk()->assertJsonPath('data.status', 'success')->assertJsonPath('data.receipt_number', fn ($value) => is_string($value));
        $this->assertDatabaseHas('franchise_registration_fee_obligations', ['approved_amount_paise' => 1000000]);
        $this->actingAs($sponsor, 'sanctum')->postJson("/api/master/franchises/{$id}/payments", ['amount_paise' => 500000, 'payment_method' => 'cash', 'payment_date' => today()->toDateString(), 'idempotency_key' => 'reject-me'])->assertCreated();
        $rejected = PaymentTransaction::query()->where('idempotency_key', 'reject-me')->firstOrFail();
        $this->actingAs($admin, 'sanctum')->postJson('/api/admin/payments/'.$rejected->payment_id.'/reject', ['rejection_reason' => 'Reference could not be verified.'])->assertOk()->assertJsonPath('data.status', 'rejected');
    }

    public function test_invalid_and_overpayment_are_rejected_without_mutation(): void
    {
        $admin = $this->admin(); $sponsor = $this->sponsor($admin); $id = $this->franchise($admin, $sponsor, 'franchise@example.test', true);
        $this->actingAs($admin, 'sanctum')->postJson("/api/admin/franchises/{$id}/payments", ['amount_paise' => 5900001, 'payment_method' => 'cash', 'payment_date' => today()->toDateString(), 'idempotency_key' => 'over', 'confirm_received' => true])->assertUnprocessable();
        $this->assertDatabaseCount('franchise_payment_transactions', 0);
    }

    public function test_new_registration_rejects_manipulated_amount_and_enforces_conditional_references(): void
    {
        $admin = $this->admin(); $sponsor = $this->sponsor($admin);
        $base = ['name' => 'Conditional Franchise', 'email' => 'conditional@example.test', 'mobile' => '+919876543213', 'address' => '14 South Road', 'city' => 'Kolkata', 'state' => 'West Bengal', 'pin_code' => '700002', 'master_franchise_id' => $sponsor->public_id, 'password' => 'fixture-franchise-password-81', 'password_confirmation' => 'fixture-franchise-password-81', 'initial_payment_amount_paise' => 2500000, 'initial_payment_method' => 'cash', 'initial_payment_date' => today()->toDateString(), 'initial_payment_confirm_received' => true];
        $this->actingAs($admin, 'sanctum')->postJson('/api/admin/franchises', $base)->assertUnprocessable()->assertJsonValidationErrors('initial_payment_amount_paise');
        foreach (['upi', 'bank_transfer', 'cheque'] as $method) {
            $payload = array_merge($base, ['email' => $method.'-conditional@example.test', 'initial_payment_amount_paise' => 5900000, 'initial_payment_method' => $method]);
            $this->postJson('/api/admin/franchises', $payload)->assertUnprocessable()->assertJsonValidationErrors('initial_transaction_reference');
        }
        $cash = array_merge($base, ['email' => 'cash-conditional@example.test', 'initial_payment_amount_paise' => 5900000, 'initial_payment_method' => 'cash']);
        $this->postJson('/api/admin/franchises', $cash)->assertCreated();
    }

    public function test_payment_proof_is_optional_and_stored_when_uploaded(): void
    {
        Storage::fake('local');
        $admin = $this->admin(); $sponsor = $this->sponsor($admin);
        $payload = ['name' => 'Proof Franchise', 'email' => 'proof@example.test', 'mobile' => '+919876543214', 'address' => '14 South Road', 'city' => 'Kolkata', 'state' => 'West Bengal', 'pin_code' => '700002', 'master_franchise_id' => $sponsor->public_id, 'password' => 'fixture-franchise-password-81', 'password_confirmation' => 'fixture-franchise-password-81', 'initial_payment_amount_paise' => 5900000, 'initial_payment_method' => 'cash', 'initial_payment_date' => today()->toDateString(), 'initial_payment_confirm_received' => true, 'initial_payment_proof' => UploadedFile::fake()->create('receipt.pdf', 20, 'application/pdf')];
        $this->actingAs($admin, 'sanctum')->post('/api/admin/franchises', $payload)->assertCreated();
        $proofPath = PaymentTransaction::query()->latest('id')->value('proof_path');
        $this->assertNotEmpty($proofPath);
        Storage::disk('local')->assertExists($proofPath);
    }
}
