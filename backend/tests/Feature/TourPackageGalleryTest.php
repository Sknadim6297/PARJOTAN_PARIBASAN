<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\TourPackageImage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class TourPackageGalleryTest extends TestCase
{
    use RefreshDatabase;

    private const ENDPOINT = '/api/admin/tour-packages';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $admin = User::factory()->create(['public_id' => 'PPAD0001']);
        $admin->roles()->attach(Role::query()->where('name', Role::ADMIN)->firstOrFail());
        $this->actingAs($admin, 'sanctum');
    }

    public function test_existing_images_are_returned_and_preserved_without_reupload(): void
    {
        [$path, $original, $other] = $this->createGallery();
        $images = $this->getJson($path)->assertOk()->assertJsonCount(2, 'data.images')->json('data.images');
        $this->assertSame($path.'/images/'.$original->id, $images[0]['url']);
        $this->assertTrue($images[0]['is_cover']);
        $this->get($images[0]['url'])->assertOk()->assertHeader('Content-Type', 'image/jpeg');

        $this->save($path)->assertOk()->assertJsonPath('data.images.0.is_cover', true)->assertJsonCount(2, 'data.images');
        $this->save($path, ['cover_image_id' => $other->id])->assertOk()->assertJsonPath('data.images.1.is_cover', true);
        $this->assertFalse($original->fresh()->is_cover);
        Storage::disk('local')->assertExists([$original->path, $other->path]);
    }

    public function test_uploading_a_new_cover_and_removing_an_old_image_updates_the_gallery(): void
    {
        [$path, $original, $other] = $this->createGallery();
        $this->save($path, [
            'images' => [UploadedFile::fake()->image('new-cover.jpg')],
            'cover_image_index' => 0,
            'remove_image_ids' => json_encode([$other->id]),
        ])->assertOk()->assertJsonCount(2, 'data.images')
            ->assertJsonPath('data.images.0.is_cover', false)
            ->assertJsonPath('data.images.1.original_name', 'new-cover.jpg')
            ->assertJsonPath('data.images.1.is_cover', true);

        $this->assertModelMissing($other);
        $this->getJson($path.'/images/'.$other->id)->assertNotFound();
        Storage::disk('local')->assertMissing($other->path);
        Storage::disk('local')->assertExists($original->path);
    }

    public function test_a_failed_gallery_save_leaves_existing_rows_and_files_intact(): void
    {
        [$path, $original, $other] = $this->createGallery();

        $this->save($path, ['remove_image_ids' => json_encode([$original->id]), 'cover_image_id' => $original->id])
            ->assertUnprocessable()->assertJsonValidationErrors('cover_image_id');

        TourPackageImage::created(function (TourPackageImage $image): void {
            if ($image->original_name === 'fail.jpg') {
                throw new RuntimeException('Simulated persistence failure after image changes.');
            }
        });

        $this->save($path, [
            'images' => [UploadedFile::fake()->image('fail.jpg')],
            'cover_image_index' => 0,
            'remove_image_ids' => json_encode([$original->id]),
        ])->assertInternalServerError();

        $this->getJson($path)->assertOk()->assertJsonCount(2, 'data.images')->assertJsonPath('data.images.0.is_cover', true);
        Storage::disk('local')->assertExists([$original->path, $other->path]);
        $this->assertCount(2, Storage::disk('local')->allFiles('tour-packages'));
    }

    public function test_removing_the_cover_promotes_the_remaining_image(): void
    {
        [$path, $original, $other] = $this->createGallery();
        $this->save($path, ['remove_image_ids' => json_encode([$original->id])])
            ->assertOk()->assertJsonCount(1, 'data.images')
            ->assertJsonPath('data.images.0.id', $other->id)->assertJsonPath('data.images.0.is_cover', true);
    }

    private function createGallery(): array
    {
        $data = $this->post(self::ENDPOINT, $this->payload() + [
            'images' => [UploadedFile::fake()->image('original.jpg'), UploadedFile::fake()->image('other.jpg')],
        ], ['Accept' => 'application/json'])->assertCreated()->json('data');

        return [
            self::ENDPOINT.'/'.$data['id'],
            TourPackageImage::query()->findOrFail($data['images'][0]['id']),
            TourPackageImage::query()->findOrFail($data['images'][1]['id']),
        ];
    }

    private function save(string $path, array $gallery = [])
    {
        return $this->post($path, ['_method' => 'PUT'] + $this->payload() + $gallery, ['Accept' => 'application/json']);
    }

    private function payload(): array
    {
        return [
            'name' => 'Gallery Tour',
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
}
