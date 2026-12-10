<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AdminSessionTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'fixture-only-password-86';

    private const ORIGIN = 'http://127.0.0.1:45173';

    public function test_admin_can_log_in_with_a_session_and_safe_profile(): void
    {
        $admin = $this->account();

        $this->submit(strtoupper($admin->email))->assertOk()
            ->assertCookie(config('session.cookie'))
            ->assertExactJson(['data' => [
                'id' => $admin->public_id,
                'name' => $admin->name,
                'email' => $admin->email,
                'role' => 'admin',
            ]]);
        $this->assertAuthenticatedAs($admin, 'web');
        $this->assertDatabaseHas('activity_logs', ['user_id' => $admin->id, 'event' => 'admin.login']);
    }

    public function test_invalid_password_is_rejected(): void
    {
        $this->submit($this->account()->email, 'wrong-password')->assertUnauthorized()
            ->assertJsonPath('message', 'The email or password is incorrect.');
        $this->assertGuest('web');
        $this->assertDatabaseEmpty('activity_logs');
    }

    public function test_unknown_email_uses_the_same_error(): void
    {
        $this->submit('unknown@example.test')->assertUnauthorized()
            ->assertJsonPath('message', 'The email or password is incorrect.');
    }

    public function test_invalid_email_is_rejected(): void
    {
        $this->submit('not-an-email')->assertUnprocessable()->assertJsonValidationErrors('email');
    }

    public function test_empty_fields_are_validated(): void
    {
        $this->submit('', '')->assertUnprocessable()->assertJsonValidationErrors(['email', 'password']);
    }

    public function test_unauthenticated_api_access_is_rejected(): void
    {
        $this->getJson('/api/user')->assertUnauthorized()->assertJsonStructure(['message']);
        $this->get('/api/admin/dashboard')->assertUnauthorized()->assertJsonStructure(['message']);
        $this->postJson('/api/logout')->assertUnauthorized();
    }

    #[DataProvider('nonAdminRoles')]
    public function test_non_admin_access_is_rejected(string $role): void
    {
        $user = $this->account($role);
        $this->submit($user->email)->assertForbidden();
        $this->assertGuest('web');

        $this->actingAs($user, 'web');
        $this->getJson('/api/user')->assertForbidden();
        $this->getJson('/api/admin/dashboard')->assertForbidden();
    }

    public static function nonAdminRoles(): array
    {
        return [[Role::MASTER_FRANCHISE], [Role::FRANCHISE]];
    }

    public function test_authenticated_user_can_be_retrieved_from_the_cookie(): void
    {
        $admin = $this->account();
        $response = $this->submit($admin->email)->assertOk();
        $this->useSessionCookie($response);

        $this->getJson('/api/user', ['Origin' => self::ORIGIN])->assertOk()->assertJsonPath('data.id', 'PPAD0001');
    }

    public function test_logout_invalidates_the_previous_session(): void
    {
        $response = $this->submit($this->account()->email)->assertOk();
        $oldSession = session()->getId();
        $this->assertDatabaseHas('sessions', ['id' => $oldSession]);
        $this->useSessionCookie($response);

        $this->postJson('/api/logout', [], ['Origin' => self::ORIGIN])->assertNoContent();
        $this->assertDatabaseMissing('sessions', ['id' => $oldSession]);
        $this->assertDatabaseHas('activity_logs', ['event' => 'admin.logout']);

        $this->useSessionCookie($response);
        $this->getJson('/api/user', ['Origin' => self::ORIGIN])->assertUnauthorized();
    }

    public function test_login_is_rate_limited_by_normalized_email_and_ip(): void
    {
        $email = $this->account()->email;
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->submit($email, 'wrong-password')->assertUnauthorized();
        }
        $this->submit(strtoupper($email))->assertTooManyRequests()->assertHeader('Retry-After');
    }

    public function test_dashboard_is_admin_only_and_contains_no_demo_data(): void
    {
        $this->getJson('/api/admin/dashboard')->assertUnauthorized();
        $this->actingAs($this->account(), 'web')->getJson('/api/admin/dashboard')
            ->assertOk()->assertJsonPath('data.business_modules_available', true)
            ->assertJsonPath('data.currency', 'INR')
            ->assertJsonCount(13, 'data.metrics')
            ->assertJsonPath('data.metrics.registration_fee_collections_paise', 0)
            ->assertJsonPath('data.revenue', [])
            ->assertJsonPath('data.recent_registrations', []);
    }

    public function test_unapproved_origin_cannot_open_an_admin_session(): void
    {
        $response = $this->postJson('/api/login', [
            'email' => $this->account()->email,
            'password' => self::PASSWORD,
        ], ['Origin' => 'https://unapproved.example'])->assertStatus(419);
        $this->assertNotSame('https://unapproved.example', $response->headers->get('Access-Control-Allow-Origin'));

        $this->call('OPTIONS', '/api/login', [], [], [], [
            'HTTP_ORIGIN' => self::ORIGIN,
            'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST',
        ])->assertNoContent()->assertHeader('Access-Control-Allow-Origin', self::ORIGIN)
            ->assertHeader('Access-Control-Allow-Credentials', 'true');
    }

    public function test_no_public_registration_or_bearer_authentication(): void
    {
        $this->postJson('/api/register')->assertNotFound();
        $this->getJson('/api/user', ['Authorization' => 'Bearer not-a-session'])->assertUnauthorized();
    }

    public function test_password_limit_is_measured_in_bytes(): void
    {
        $this->submit('example@example.test', str_repeat('é', 37))
            ->assertUnprocessable()->assertJsonValidationErrors('password');
    }

    public function test_provisioning_generates_an_admin_id_and_hashes_the_secret(): void
    {
        $this->artisan('admin:create', ['email' => 'OWNER@example.test', '--name' => 'Owner'])
            ->expectsQuestion('Password (at least 12 characters; maximum 72 bytes)', self::PASSWORD)
            ->expectsQuestion('Confirm password', self::PASSWORD)
            ->expectsOutput('Created administrator PPAD0001.')
            ->assertSuccessful();

        $admin = User::query()->where('email', 'owner@example.test')->firstOrFail();
        $this->assertSame('PPAD0001', $admin->public_id);
        $this->assertTrue($admin->hasRole(Role::ADMIN));
        $this->assertTrue(Hash::check(self::PASSWORD, $admin->password));
        $this->assertDatabaseHas('public_id_sequences', ['prefix' => 'PPAD', 'next_number' => 2]);

        $this->expectException(\LogicException::class);
        $admin->public_id = 'PPAD9999';
        $admin->save();
    }

    private function account(string $role = Role::ADMIN): User
    {
        $prefix = match ($role) {
            Role::MASTER_FRANCHISE => 'PPMF100001',
            Role::FRANCHISE => 'PPFR100001',
            default => 'PPAD0001',
        };
        $user = User::factory()->create(['public_id' => $prefix, 'password' => self::PASSWORD]);
        $user->roles()->attach(Role::query()->where('name', $role)->value('id'));

        return $user;
    }

    private function submit(string $email, string $password = self::PASSWORD): TestResponse
    {
        return $this->postJson('/api/login', compact('email', 'password'), ['Origin' => self::ORIGIN]);
    }

    private function useSessionCookie(TestResponse $response): void
    {
        $cookie = $response->getCookie(config('session.cookie'), false);
        Auth::forgetGuards();
        $this->withCredentials()->withUnencryptedCookie($cookie->getName(), $cookie->getValue());
    }
}
