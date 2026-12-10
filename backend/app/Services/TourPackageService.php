<?php

namespace App\Services;

use App\Models\TourPackage;
use App\Models\TourPackageImage;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class TourPackageService
{
    public function create(User $creator, array $data, array $files = []): TourPackage
    {
        return DB::transaction(function () use ($creator, $data, $files): TourPackage {
            $sequence = DB::table('public_id_sequences')->where('prefix', 'PPTR')->lockForUpdate()->firstOrFail();
            $number = (int) $sequence->next_number;
            abort_if($number > 999999, 409, 'The Tour Package ID range is exhausted.');
            $package = new TourPackage($this->attributes($data));
            $package->public_id = sprintf('PPTR%06d', $number); $package->creator()->associate($creator); $package->save();
            DB::table('public_id_sequences')->where('prefix', 'PPTR')->update(['next_number' => $number + 1]);
            $this->replaceItinerary($package, $data['itinerary'] ?? []); $this->storeImages($package, $files, $data);
            return $package;
        }, 3);
    }

    public function update(TourPackage $package, User $actor, array $data, array $files = []): TourPackage
    {
        return DB::transaction(function () use ($package, $data, $files): TourPackage {
            $package->fill($this->attributes($data + ['status' => $package->status])); $package->save();
            $this->replaceItinerary($package, $data['itinerary'] ?? []);
            $this->removeImages($package, $data['remove_image_ids'] ?? null);
            $this->storeImages($package, $files, $data);
            if (isset($data['cover_image_id'])) {
                $package->images()->update(['is_cover' => false]);
                $package->images()->whereKey((int) $data['cover_image_id'])->update(['is_cover' => true]);
            }
            return $package;
        }, 3);
    }

    private function attributes(array $data): array
    {
        $pricePaise = $this->paise($data['price_per_person_rupees']); $gstBps = (int) round((float) $data['gst_percentage'] * 100); $gst = intdiv($pricePaise * $gstBps, 10000);
        return Arr::only($data, ['name', 'destination', 'category', 'description', 'days', 'nights', 'departure_date', 'return_date', 'seat_capacity', 'facilities', 'accommodation_details', 'transportation_details', 'inclusions', 'exclusions']) + ['price_per_person_paise' => $pricePaise, 'gst_percentage' => $data['gst_percentage'], 'gst_amount_paise' => $gst, 'total_price_paise' => $pricePaise + $gst, 'status' => $data['status'] ?? 'inactive'];
    }

    private function paise(string|int|float $value): int { [$whole, $fraction] = array_pad(explode('.', (string) $value, 2), 2, ''); return ((int) $whole * 100) + (int) str_pad(substr($fraction, 0, 2), 2, '0'); }
    private function replaceItinerary(TourPackage $package, array $items): void { $package->itineraries()->delete(); foreach ($items as $item) $package->itineraries()->create(Arr::only($item, ['day_number', 'title', 'description'])); }

    private function storeImages(TourPackage $package, array $files, array $data): void
    {
        $existing = $package->images()->count(); $coverIndex = isset($data['cover_image_index']) ? (int) $data['cover_image_index'] : ($existing === 0 ? 0 : -1);
        foreach (array_values(array_filter($files, fn ($file): bool => $file instanceof UploadedFile)) as $index => $file) {
            $path = $file->store('tour-packages', 'local');
            $package->images()->create(['path' => $path, 'original_name' => $file->getClientOriginalName(), 'mime_type' => $file->getMimeType() ?: 'application/octet-stream', 'size_bytes' => $file->getSize() ?: 0, 'is_cover' => $index === $coverIndex && ! $package->images()->where('is_cover', true)->exists(), 'sort_order' => $existing + $index]);
        }
    }

    private function removeImages(TourPackage $package, mixed $ids): void
    {
        if (is_string($ids)) $ids = json_decode($ids, true) ?: [];
        foreach (array_filter((array) $ids, 'is_numeric') as $id) { $image = $package->images()->find($id); if ($image) { Storage::disk('local')->delete($image->path); $image->delete(); } }
    }
}
