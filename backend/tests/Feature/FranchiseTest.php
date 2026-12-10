<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class FranchiseTest extends TestCase
{
    use RefreshDatabase;

    private const ADMIN_ENDPOINT = '/api/admin/franchises';
    private const MASTER_ENDPOINT = '/api/master/franchises';
    private const PASSWORD = 'fixture-franchise-password-81';

    public function test_admin_registration_requires_a_valid_sponsor_and_hashes_credentials(): void
    {
        $this->signInAs(Role::ADMIN);
        $this->postJson(self::ADMIN_ENDPOINT, $this->fields())->assertUnprocessable()->assertJsonValidationErrors('master_franchise_id');
        $sponsor = $this->createSponsor();
        $response = $this->postJson(self::ADMIN_ENDPOINT, $this->fields(['master_franchise_id' => $sponsor->public_id]))
            ->assertCreated()->assertJsonPath('data.id', 'PPFR100001')->assertJsonPath('data.sponsor.id', $sponsor->public_id)
            ->assertJsonMissingPath('data.password');
        $franchise = User::query()->where('public_id', 'PPFR100001')->firstOrFail();
        $this->assertTrue(Hash::check(self::PASSWORD, $franchise->password));
        $this->assertSame([Role::FRANCHISE], $franchise->roles()->pluck('name')->all());
        $this->assertDatabaseHas('franchises', ['user_id' => $franchise->id, 'master_franchise_id' => $sponsor->masterFranchise->id]);
        $this->assertNotNull($response->json('data.registration_date'));
    }

    public function test_master_franchise_can_only_create_under_own_sponsorship(): void
    {
        $this->signInAs(Role::ADMIN);
        $first = $this->createSponsor('first@example.test');
        $second = $this->createSponsor('second@example.test', 'South Network');
        $master = $first;
        $this->assertTrue($master->hasRole(Role::MASTER_FRANCHISE));
        $this->actingAs($master, 'sanctum');
        $masterFields = $this->fields(); unset($masterFields['initial_payment_confirm_received'], $masterFields['master_franchise_id']);
        $this->postJson(self::MASTER_ENDPOINT, $masterFields)->assertCreated()->assertJsonPath('data.sponsor.id', $first->public_id);
        $crossFields = $masterFields; $crossFields['email'] = 'cross@example.test'; $crossFields['master_franchise_id'] = $second->public_id;
        $this->postJson(self::MASTER_ENDPOINT, $crossFields)
            ->assertUnprocessable()->assertJsonValidationErrors('master_franchise_id');
        $this->getJson(self::MASTER_ENDPOINT.'/sponsor')->assertOk()->assertJsonPath('data.id', $first->public_id);
        $this->assertDatabaseHas('public_id_sequences', ['prefix' => 'PPFR', 'next_number' => 100002]);
    }

    public function test_admin_listing_supports_search_pagination_and_sponsor_filter(): void
    {
        $this->signInAs(Role::ADMIN);
        $sponsor = $this->createSponsor();
        $this->postJson(self::ADMIN_ENDPOINT, $this->fields(['master_franchise_id' => $sponsor->public_id]))->assertCreated();
        $this->postJson(self::ADMIN_ENDPOINT, $this->fields(['master_franchise_id' => $sponsor->public_id, 'email' => 'second-franchise@example.test']))->assertCreated();
        $this->getJson(self::ADMIN_ENDPOINT.'?search=PPFR100001&per_page=1')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('meta.total', 1);
        $this->getJson(self::ADMIN_ENDPOINT.'?sponsor='.$sponsor->public_id)->assertOk()->assertJsonCount(2, 'data');
        $this->getJson(self::ADMIN_ENDPOINT.'?page=0&per_page=101')->assertUnprocessable()->assertJsonValidationErrors(['page', 'per_page']);
    }

    public function test_duplicate_email_rolls_back_profile_and_id_sequence(): void
    {
        $admin = $this->signInAs(Role::ADMIN);
        $sponsor = $this->createSponsor();
        $this->postJson(self::ADMIN_ENDPOINT, $this->fields(['master_franchise_id' => $sponsor->public_id, 'email' => $admin->email]))
            ->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->assertDatabaseCount('franchises', 0);
        $this->assertDatabaseHas('public_id_sequences', ['prefix' => 'PPFR', 'next_number' => 100001]);
    }

    public function test_roles_and_guests_are_rejected_and_identity_is_immutable(): void
    {
        $this->postJson(self::ADMIN_ENDPOINT, $this->fields())->assertUnauthorized();
        $this->signInAs(Role::MASTER_FRANCHISE);
        $this->getJson(self::ADMIN_ENDPOINT)->assertForbidden();
        $this->signInAs(Role::ADMIN);
        $sponsor = $this->createSponsor();
        $this->postJson(self::ADMIN_ENDPOINT, $this->fields(['master_franchise_id' => $sponsor->public_id]))->assertCreated();
        $this->putJson(self::ADMIN_ENDPOINT.'/PPFR100001', $this->fields(['master_franchise_id' => 'PPMF999999']))
            ->assertUnprocessable()->assertJsonValidationErrors('master_franchise_id');
        $this->deleteJson(self::ADMIN_ENDPOINT.'/PPFR100001')->assertMethodNotAllowed();
    }

    private function createSponsor(string $email = 'sponsor@example.test', string $name = 'North Network'): User
    {
        $admin = User::query()->whereHas('roles', fn ($query) => $query->where('name', Role::ADMIN))->firstOrFail();
        $this->actingAs($admin, 'sanctum');
        $this->postJson('/api/admin/master-franchises', [
            'name' => $name, 'email' => $email, 'mobile' => '+919876543210', 'address' => '12 North Road',
            'city' => 'Kolkata', 'state' => 'West Bengal', 'pin_code' => '700001',
            'password' => 'fixture-master-password-81', 'password_confirmation' => 'fixture-master-password-81',
        ])->assertCreated();
        return User::query()->where('email', $email)->firstOrFail();
    }

    private function signInAs(string $role): User
    {
        $prefix = $role === Role::ADMIN ? 'PPAD0001' : 'PPMF900001';
        $user = User::factory()->create(['public_id' => $prefix, 'email' => strtolower($role).'@example.test']);
        $user->roles()->attach(Role::query()->where('name', $role)->firstOrFail());
        $this->actingAs($user, 'web');
        return $user;
    }

    private function fields(array $overrides = []): array
    {
        return array_replace([
            'name' => 'East Franchise', 'email' => 'franchise@example.test', 'mobile' => '+919876543211',
            'address' => '14 South Road', 'city' => 'Kolkata', 'state' => 'West Bengal', 'pin_code' => '700002',
            'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD,
            'initial_payment_amount_paise' => 5900000, 'initial_payment_method' => 'cash', 'initial_payment_date' => today()->toDateString(), 'initial_payment_confirm_received' => true,
        ], $overrides);
    }
}
