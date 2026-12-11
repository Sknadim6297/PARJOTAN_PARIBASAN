<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class TourPackageAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    private const ADMIN = '/api/admin/tour-packages';

    private const CATALOG = '/api/tour-packages';

    public function test_guests_are_unauthorized_on_every_package_route(): void
    {
        foreach ([
            ['GET', self::ADMIN],
            ['GET', self::ADMIN.'/PPTR100001'],
            ['GET', self::ADMIN.'/PPTR100001/images/1'],
            ['POST', self::ADMIN],
            ['POST', self::ADMIN.'/PPTR100001'],
            ['PUT', self::ADMIN.'/PPTR100001'],
            ['PATCH', self::ADMIN.'/PPTR100001/status'],
            ['GET', self::CATALOG],
            ['GET', self::CATALOG.'/PPTR100001'],
            ['GET', self::CATALOG.'/PPTR100001/images/1'],
        ] as [$method, $path]) {
            $this->json($method, $path)->assertUnauthorized();
        }
    }

    public function test_admin_can_create_edit_activate_deactivate_and_read_inactive_images(): void
    {
        Storage::fake('local');
        $this->actingAs($this->user(Role::ADMIN, 'PPAD0001'), 'sanctum');
        $package = $this->createPackage('Admin Tour');
        $path = self::ADMIN.'/'.$package['id'];
        $imageUrl = $package['images'][0]['url'];

        $this->getJson($path)->assertOk()->assertJsonPath('data.status', 'inactive');
        $this->assertPrivateImageResponse($imageUrl);
        $this->putJson($path, $this->payload('Edited Tour'))
            ->assertOk()->assertJsonPath('data.name', 'Edited Tour');
        $this->post($path, $this->payload('Multipart edit') + [
            '_method' => 'PUT',
            'images' => [UploadedFile::fake()->image('second.jpg', 20, 20)],
        ], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('data.name', 'Multipart edit');
        $this->patchJson($path.'/status', ['status' => 'active'])->assertOk()->assertJsonPath('data.status', 'active');
        $this->patchJson($path.'/status', ['status' => 'inactive'])->assertOk()->assertJsonPath('data.status', 'inactive');
        $this->assertPrivateImageResponse($imageUrl);
        $this->assertDatabaseHas('tour_packages', ['public_id' => $package['id'], 'name' => 'Multipart edit', 'status' => 'inactive']);
    }

    #[DataProvider('catalogRoles')]
    public function test_catalog_role_can_only_read_active_packages_and_their_images(string $role, string $publicId): void
    {
        Storage::fake('local');
        $admin = $this->user(Role::ADMIN, 'PPAD0001');
        $reader = $this->user($role, $publicId);
        $this->actingAs($admin, 'sanctum');
        $active = $this->createPackage('Visible Tour');
        $inactive = $this->createPackage('Hidden Tour');
        $adminActive = self::ADMIN.'/'.$active['id'];
        $adminInactive = self::ADMIN.'/'.$inactive['id'];
        $this->patchJson($adminActive.'/status', ['status' => 'active'])->assertOk();

        $this->actingAs($reader, 'sanctum');
        $activePath = self::CATALOG.'/'.$active['id'];
        $inactivePath = self::CATALOG.'/'.$inactive['id'];
        $activeImage = $activePath.'/images/'.$active['images'][0]['id'];
        $inactiveImage = $inactivePath.'/images/'.$inactive['images'][0]['id'];

        $this->getJson(self::CATALOG)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $active['id']);
        $this->getJson(self::CATALOG.'?search=Hidden&status=inactive')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson($activePath)->assertOk()->assertJsonPath('data.status', 'active');
        $this->getJson($inactivePath)->assertForbidden();
        $this->assertPrivateImageResponse($activeImage);
        $this->getJson($inactiveImage)->assertForbidden();
        $this->getJson($activePath.'/images/'.$inactive['images'][0]['id'])->assertNotFound();
        $this->getJson($active['images'][0]['url'])->assertForbidden();
        $this->getJson($inactive['images'][0]['url'])->assertForbidden();
        $this->getJson(self::ADMIN)->assertForbidden();
        $this->getJson($adminActive)->assertForbidden();

        $payload = $this->payload('Unauthorized write');
        $this->postJson(self::ADMIN, $payload)->assertForbidden();
        $this->postJson($adminActive, $payload)->assertForbidden();
        $this->putJson($adminActive, $payload)->assertForbidden();
        $this->post($adminActive, $payload + ['_method' => 'PUT'], ['Accept' => 'application/json'])->assertForbidden();
        $this->patchJson($adminActive.'/status', ['status' => 'inactive'])->assertForbidden();
        $this->patchJson($adminInactive.'/status', ['status' => 'active'])->assertForbidden();
        $this->postJson(self::CATALOG, $payload)->assertMethodNotAllowed();
        $this->putJson($activePath, $payload)->assertMethodNotAllowed();
        $this->assertDatabaseCount('tour_packages', 2);
        $this->assertDatabaseHas('tour_packages', ['public_id' => $active['id'], 'name' => 'Visible Tour', 'status' => 'active']);
        $this->assertDatabaseHas('tour_packages', ['public_id' => $inactive['id'], 'name' => 'Hidden Tour', 'status' => 'inactive']);

        $this->actingAs($admin, 'sanctum');
        $this->patchJson($adminActive.'/status', ['status' => 'inactive'])->assertOk();
        $this->actingAs($reader, 'sanctum');
        $this->getJson(self::CATALOG)->assertOk()->assertJsonCount(0, 'data');
        $this->getJson($activePath)->assertForbidden();
        $this->getJson($activeImage)->assertForbidden();
    }

    public static function catalogRoles(): array
    {
        return [
            'Master Franchise' => [Role::MASTER_FRANCHISE, 'PPMF100001'],
            'Franchise' => [Role::FRANCHISE, 'PPFR100001'],
        ];
    }

    private function user(string $role, string $publicId): User
    {
        $user = User::factory()->create(['public_id' => $publicId]);
        $user->roles()->attach(Role::query()->where('name', $role)->firstOrFail());

        return $user;
    }

    private function createPackage(string $name): array
    {
        return $this->post(self::ADMIN, $this->payload($name) + [
            'images' => [UploadedFile::fake()->image('cover.jpg', 20, 20)],
        ], ['Accept' => 'application/json'])->assertCreated()->json('data');
    }

    private function payload(string $name): array
    {
        return [
            'name' => $name,
            'destination' => 'Kerala',
            'category' => 'domestic',
            'days' => 2,
            'nights' => 1,
            'departure_date' => '2030-01-10',
            'return_date' => '2030-01-11',
            'price_per_person_rupees' => '12000.00',
            'gst_percentage' => '5.00',
            'seat_capacity' => 20,
        ];
    }

    private function assertPrivateImageResponse(string $url): void
    {
        $response = $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
    }
}
