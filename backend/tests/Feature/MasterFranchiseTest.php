<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MasterFranchiseTest extends TestCase
{
    use RefreshDatabase;

    private const ENDPOINT = '/api/admin/master-franchises';

    private const PASSWORD = 'fixture-only-password-68';

    public function test_admin_can_register_an_active_master_franchise_with_hashed_credentials(): void
    {
        $admin = $this->signInAs();
        $this->postJson(self::ENDPOINT, $this->fields([
            'id' => 'PPMF999999',
            'created_by' => 9000,
            'status' => 'suspended',
            'role' => 'admin',
            'registration_date' => '1999-01-01',
        ]))->assertCreated()
            ->assertJsonPath('data.id', 'PPMF100001')
            ->assertJsonPath('data.name', 'North Network')
            ->assertJsonPath('data.mobile', '+919876543210')
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.created_by.id', $admin->public_id)
            ->assertJsonPath('data.registration_date', today()->toDateString())
            ->assertJsonMissingPath('data.password')
            ->assertJsonMissingPath('data.password_confirmation')
            ->assertJsonMissingPath('data.user_id');

        $user = User::query()->where('public_id', 'PPMF100001')->firstOrFail();
        $this->assertSame([Role::MASTER_FRANCHISE], $user->roles()->pluck('name')->all());
        $this->assertNotSame(self::PASSWORD, $user->password);
        $this->assertTrue(Hash::check(self::PASSWORD, $user->password));
        $this->assertDatabaseHas('master_franchises', ['user_id' => $user->id, 'created_by' => $admin->id]);
    }

    public function test_public_ids_are_allocated_sequentially_from_the_master_franchise_counter(): void
    {
        $this->signInAs();
        $this->postJson(self::ENDPOINT, $this->fields())->assertCreated()->assertJsonPath('data.id', 'PPMF100001');
        $this->postJson(self::ENDPOINT, $this->fields(['email' => 'second@example.test']))
            ->assertCreated()->assertJsonPath('data.id', 'PPMF100002');
        $this->assertDatabaseHas('public_id_sequences', ['prefix' => 'PPMF', 'next_number' => 100003]);
        $this->assertDatabaseHas('public_id_sequences', ['prefix' => 'PPAD', 'next_number' => 1]);
    }

    public function test_duplicate_email_is_rejected_across_roles_and_does_not_consume_an_id(): void
    {
        $admin = $this->signInAs();
        $this->postJson(self::ENDPOINT, $this->fields(['email' => strtoupper($admin->email)]))
            ->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->postJson(self::ENDPOINT, $this->fields())->assertCreated()->assertJsonPath('data.id', 'PPMF100001');
        $this->postJson(self::ENDPOINT, $this->fields(['email' => 'NORTH@EXAMPLE.TEST']))
            ->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->assertDatabaseCount('master_franchises', 1);
        $this->assertDatabaseHas('public_id_sequences', ['prefix' => 'PPMF', 'next_number' => 100002]);
    }

    public function test_required_fields_and_password_constraints_are_validated(): void
    {
        $this->signInAs();
        $this->postJson(self::ENDPOINT, [])->assertUnprocessable()
            ->assertJsonValidationErrors(array_keys($this->fields()));
        $this->postJson(self::ENDPOINT, $this->fields([
            'mobile' => '123',
            'pin_code' => '09',
            'password' => str_repeat('é', 37),
            'password_confirmation' => str_repeat('é', 37),
        ]))->assertUnprocessable()->assertJsonValidationErrors(['mobile', 'pin_code', 'password']);
        $this->assertDatabaseEmpty('master_franchises');
    }

    #[DataProvider('protectedOperations')]
    public function test_guest_and_non_admin_cannot_access_any_operation(string $method, string $suffix): void
    {
        $this->json($method, self::ENDPOINT.$suffix, $this->fields())->assertUnauthorized();
        $this->signInAs(Role::MASTER_FRANCHISE);
        $this->json($method, self::ENDPOINT.$suffix, $this->fields())->assertForbidden();
    }

    public static function protectedOperations(): array
    {
        return [['GET', ''], ['POST', ''], ['GET', '/PPMF100001'], ['PUT', '/PPMF100001']];
    }

    public function test_listing_search_and_pagination_are_scoped_to_master_franchise_profiles(): void
    {
        $this->signInAs();
        $this->postJson(self::ENDPOINT, $this->fields())->assertCreated();
        $this->postJson(self::ENDPOINT, $this->fields([
            'name' => 'South Network', 'email' => 'south@example.test', 'mobile' => '+91 89999 12345',
        ]))->assertCreated();
        $this->getJson(self::ENDPOINT.'?per_page=1&page=2')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', 'PPMF100001')
            ->assertJsonPath('meta.total', 2)->assertJsonPath('meta.last_page', 2);

        foreach (['North', 'PPMF100001', '@example.test', '98765 43210', '%'] as $index => $search) {
            $this->getJson(self::ENDPOINT.'?'.http_build_query(['search' => $search]))->assertOk()
                ->assertJsonCount([1, 1, 2, 1, 0][$index], 'data');
        }
        $this->getJson(self::ENDPOINT.'?per_page=101&page=0')->assertUnprocessable()
            ->assertJsonValidationErrors(['per_page', 'page']);
    }

    public function test_profile_can_be_viewed_and_updated_without_changing_identity_or_credentials(): void
    {
        $admin = $this->signInAs();
        $this->postJson(self::ENDPOINT, $this->fields())->assertCreated();
        $url = self::ENDPOINT.'/PPMF100001';
        $original = $this->getJson($url)->assertOk()->assertJsonPath('data.city', 'Kolkata')
            ->assertJsonMissingPath('data.password')->json('data');
        $this->travel(1)->minutes();
        $changes = $this->editFields(['name' => 'Updated Network', 'city' => 'Howrah']);
        $this->putJson($url, $changes)->assertOk()->assertJsonPath('data.name', 'Updated Network')
            ->assertJsonPath('data.id', 'PPMF100001')->assertJsonPath('data.created_at', $original['created_at'])
            ->assertJsonPath('data.registration_date', $original['registration_date'])
            ->assertJsonPath('data.created_by.id', $admin->public_id)
            ->assertJsonMissingPath('data.password');
        $profile = $this->getJson($url)->assertOk()->assertJsonPath('data.city', 'Howrah')->json('data');
        $this->assertNotSame($original['updated_at'], $profile['updated_at']);
        $this->putJson($url, $this->editFields(['email' => $admin->email]))
            ->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->putJson($url, $changes + ['password' => 'not-a-supported-reset'])
            ->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->assertTrue(Hash::check(self::PASSWORD, User::query()->where('public_id', 'PPMF100001')->firstOrFail()->password));
        $this->getJson(self::ENDPOINT.'/PPMF100999')->assertNotFound();
        $this->deleteJson($url)->assertMethodNotAllowed();
    }

    public function test_dashboard_counts_only_master_franchises_and_leaves_other_metrics_unchanged(): void
    {
        $this->signInAs();
        $before = $this->getJson('/api/admin/dashboard')->assertOk()->json('data');
        $this->postJson(self::ENDPOINT, $this->fields())->assertCreated();
        $before['metrics']['master_franchises'] = 1;
        $before['recent_registrations'] = [[
            'id' => 'PPMF100001',
            'name' => 'North Network',
            'type' => 'master_franchise',
            'registration_date' => now()->toDateString(),
        ]];
        $this->getJson('/api/admin/dashboard')->assertOk()->assertExactJson(['data' => $before]);
    }

    private function signInAs(string $role = Role::ADMIN): User
    {
        $user = User::factory()->create(['public_id' => $role === Role::ADMIN ? 'PPAD0001' : 'PPMF900001']);
        $user->roles()->attach(Role::query()->where('name', $role)->firstOrFail());
        $this->actingAs($user, 'web');

        return $user;
    }

    private function fields(array $overrides = []): array
    {
        return array_replace([
            'name' => 'North Network',
            'email' => 'north@example.test',
            'mobile' => '+91 98765 43210',
            'address' => '12 North Road',
            'city' => 'Kolkata',
            'state' => 'West Bengal',
            'pin_code' => '700001',
            'password' => self::PASSWORD,
            'password_confirmation' => self::PASSWORD,
        ], $overrides);
    }

    private function editFields(array $overrides): array
    {
        return Arr::except($this->fields($overrides), ['password', 'password_confirmation']);
    }
}
