<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\TourPackageImage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TourPackageTest extends TestCase
{
    use RefreshDatabase;

    private const ENDPOINT = '/api/admin/tour-packages';

    private function user(string $role, string $email): User
    {
        $user = User::factory()->create(['public_id' => $role === Role::ADMIN ? 'PPAD0001' : 'PPMF900001', 'email' => $email]);
        $user->roles()->attach(Role::query()->where('name', $role)->firstOrFail());
        return $user;
    }

    private function payload(array $overrides = []): array
    {
        return array_replace([
            'name' => 'Kerala Discovery', 'destination' => 'Kerala', 'category' => 'domestic', 'description' => 'A curated Kerala itinerary.', 'days' => 5, 'nights' => 4,
            'departure_date' => '2027-01-10', 'return_date' => '2027-01-14', 'price_per_person_rupees' => '25000.00', 'gst_percentage' => '5.00', 'seat_capacity' => 30,
            'facilities' => ['hotel_accommodation', 'breakfast', 'sightseeing'], 'accommodation_details' => 'Four nights in selected hotels.', 'transportation_details' => 'AC coach.', 'inclusions' => 'Breakfast and transfers.', 'exclusions' => 'Personal expenses.',
            'itinerary' => [['day_number' => 1, 'title' => 'Arrival', 'description' => 'Airport transfer.'], ['day_number' => 2, 'title' => 'Sightseeing', 'description' => 'Local tour.']],
        ], $overrides);
    }

    public function test_admin_can_create_package_with_sequential_id_and_calculated_pricing(): void
    {
        $admin = $this->user(Role::ADMIN, 'admin@example.test'); $this->actingAs($admin, 'sanctum');
        $this->getJson(self::ENDPOINT)->assertOk()->assertJsonCount(0, 'data');
        $response = $this->postJson(self::ENDPOINT, $this->payload())->assertCreated()->assertJsonPath('data.id', 'PPTR100001')->assertJsonPath('data.gst_amount_paise', 125000)->assertJsonPath('data.total_price_paise', 2625000);
        $this->postJson(self::ENDPOINT, $this->payload(['name' => 'Rajasthan Explorer', 'destination' => 'Rajasthan']))->assertCreated()->assertJsonPath('data.id', 'PPTR100002');
        $this->getJson(self::ENDPOINT.'?search=Rajasthan&category=domestic&status=inactive&per_page=1')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', 'PPTR100002');
        $this->getJson('/api/admin/dashboard')->assertOk()->assertJsonPath('data.metrics.packages', 2);
        $this->assertNotNull($response->json('data.created_at'));
    }

    public function test_validation_rejects_inconsistent_dates_pricing_and_capacity(): void
    {
        $this->actingAs($this->user(Role::ADMIN, 'admin@example.test'), 'sanctum');
        $this->postJson(self::ENDPOINT, $this->payload(['return_date' => '2027-01-15']))->assertUnprocessable()->assertJsonValidationErrors('return_date');
        $this->postJson(self::ENDPOINT, $this->payload(['price_per_person_rupees' => '0', 'seat_capacity' => 0]))->assertUnprocessable()->assertJsonValidationErrors(['price_per_person_rupees', 'seat_capacity']);
    }

    public function test_pricing_is_saved_in_paise_and_gst_is_rounded_half_up_on_edit(): void
    {
        $this->actingAs($this->user(Role::ADMIN, 'admin@example.test'), 'sanctum');
        $packageId = $this->postJson(self::ENDPOINT, $this->payload(['price_per_person_rupees' => '12000', 'gst_percentage' => '5']))
            ->assertCreated()
            ->assertJsonPath('data.price_per_person_paise', 1_200_000)
            ->assertJsonPath('data.gst_amount_paise', 60_000)
            ->assertJsonPath('data.total_price_paise', 1_260_000)
            ->json('data.id');

        $this->assertDatabaseHas('tour_packages', [
            'public_id' => $packageId,
            'price_per_person_paise' => 1_200_000,
            'gst_percentage' => '5.00',
            'gst_amount_paise' => 60_000,
            'total_price_paise' => 1_260_000,
        ]);

        // At 2.50%, 180 paise yields exactly 4.5 paise of GST.
        $this->putJson(self::ENDPOINT.'/'.$packageId, $this->payload(['price_per_person_rupees' => '1.80', 'gst_percentage' => '2.50']))
            ->assertOk()
            ->assertJsonPath('data.gst_amount_paise', 5)
            ->assertJsonPath('data.total_price_paise', 185);

        $this->assertDatabaseHas('tour_packages', [
            'public_id' => $packageId,
            'price_per_person_paise' => 180,
            'gst_percentage' => '2.50',
            'gst_amount_paise' => 5,
            'total_price_paise' => 185,
        ]);

        $this->getJson(self::ENDPOINT.'/'.$packageId)
            ->assertOk()
            ->assertJsonPath('data.gst_amount_paise', 5)
            ->assertJsonPath('data.total_price_paise', 185);
    }

    public function test_images_are_validated_and_stored_privately(): void
    {
        Storage::fake('local'); $this->actingAs($this->user(Role::ADMIN, 'admin@example.test'), 'sanctum');
        $payload = $this->payload(); $payload['images'] = [UploadedFile::fake()->image('cover.jpg', 800, 600)];
        $response = $this->post(self::ENDPOINT, $payload)->assertCreated();
        $image = $response->json('data.images.0'); $this->assertNotNull($image); Storage::disk('local')->assertExists(TourPackageImage::query()->firstOrFail()->path);
        $invalid = $this->payload(['name' => 'Invalid Image']); $invalid['images'] = [UploadedFile::fake()->create('script.exe', 10, 'application/octet-stream')];
        $this->post(self::ENDPOINT, $invalid)->assertUnprocessable()->assertJsonValidationErrors('images.0');
    }

    public function test_status_change_edit_and_role_restrictions_work(): void
    {
        $admin = $this->user(Role::ADMIN, 'admin@example.test'); $this->actingAs($admin, 'sanctum'); $this->postJson(self::ENDPOINT, $this->payload())->assertCreated();
        $this->patchJson(self::ENDPOINT.'/PPTR100001/status', ['status' => 'active'])->assertOk()->assertJsonPath('data.status', 'active');
        $this->putJson(self::ENDPOINT.'/PPTR100001', $this->payload(['name' => 'Updated Kerala']))->assertOk()->assertJsonPath('data.name', 'Updated Kerala');
        $this->actingAs($this->user(Role::MASTER_FRANCHISE, 'master@example.test'), 'sanctum')->getJson('/api/tour-packages')->assertOk()->assertJsonCount(1, 'data');
        $this->postJson(self::ENDPOINT, $this->payload(['email' => 'ignored']))->assertForbidden();
    }
}
