<?php

namespace App\Services;

use App\Models\TourPackage;
use App\Models\User;
use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class TourPackageService
{
    public function create(User $creator, array $data, array $files = []): TourPackage
    {
        return $this->saveWithUploads($files, function (array $uploads) use ($creator, $data): TourPackage {
            $sequence = DB::table('public_id_sequences')->where('prefix', 'PPTR')->lockForUpdate()->firstOrFail();
            $number = (int) $sequence->next_number;
            abort_if($number > 999999, 409, 'The Tour Package ID range is exhausted.');
            $package = new TourPackage($this->attributes($data));
            $package->public_id = sprintf('PPTR%06d', $number); $package->creator()->associate($creator); $package->save();
            DB::table('public_id_sequences')->where('prefix', 'PPTR')->update(['next_number' => $number + 1]);
            $this->replaceItinerary($package, $data['itinerary'] ?? []);
            $this->syncImages($package, $uploads, $data);
            return $package;
        });
    }

    public function update(TourPackage $package, User $actor, array $data, array $files = []): TourPackage
    {
        [$package, $removedPaths] = $this->saveWithUploads($files, function (array $uploads) use ($package, $data): array {
            $package = TourPackage::query()->lockForUpdate()->findOrFail($package->getKey());
            $package->fill($this->attributes($data + ['status' => $package->status])); $package->save();
            $this->replaceItinerary($package, $data['itinerary'] ?? []);
            $removedPaths = $this->syncImages($package, $uploads, $data);

            return [$package, $removedPaths];
        });

        if ($removedPaths !== []) {
            DB::afterCommit(fn () => Storage::disk('local')->delete($removedPaths));
        }

        return $package;
    }

    private function attributes(array $data): array
    {
        $pricePaise = $this->hundredths($data['price_per_person_rupees']);
        $gstBasisPoints = $this->hundredths($data['gst_percentage']);
        $rateScale = 10_000;
        $whole = intdiv($pricePaise, $rateScale);
        $remainder = $pricePaise % $rateScale;

        // Round half-up once, at the paise level, without using floats.
        $gst = $whole * $gstBasisPoints + intdiv($remainder * $gstBasisPoints + intdiv($rateScale, 2), $rateScale);
        return Arr::only($data, ['name', 'destination', 'category', 'description', 'days', 'nights', 'departure_date', 'return_date', 'seat_capacity', 'facilities', 'accommodation_details', 'transportation_details', 'inclusions', 'exclusions']) + ['price_per_person_paise' => $pricePaise, 'gst_percentage' => $data['gst_percentage'], 'gst_amount_paise' => $gst, 'total_price_paise' => $pricePaise + $gst, 'status' => $data['status'] ?? 'inactive'];
    }

    private function hundredths(string|int|float $value): int
    {
        [$whole, $fraction] = array_pad(explode('.', (string) $value, 2), 2, '');

        return (int) $whole * 100 + (int) str_pad($fraction, 2, '0');
    }
    private function replaceItinerary(TourPackage $package, array $items): void { $package->itineraries()->delete(); foreach ($items as $item) $package->itineraries()->create(Arr::only($item, ['day_number', 'title', 'description'])); }

    private function saveWithUploads(array $files, Closure $save): mixed
    {
        $uploads = [];

        try {
            foreach ($files as $file) {
                if (! $file instanceof UploadedFile) {
                    continue;
                }

                $metadata = [
                    'original_name' => $file->getClientOriginalName(),
                    'mime_type' => $file->getMimeType() ?: 'application/octet-stream',
                    'size_bytes' => $file->getSize() ?: 0,
                ];
                $path = $file->store('tour-packages', 'local');
                if ($path === false) {
                    throw new RuntimeException('Could not store a tour package image.');
                }

                $uploads[] = $metadata + ['path' => $path];
            }

            return DB::transaction(fn () => $save($uploads), 3);
        } catch (Throwable $failure) {
            if ($uploads !== []) {
                Storage::disk('local')->delete(array_column($uploads, 'path'));
            }

            throw $failure;
        }
    }

    private function syncImages(TourPackage $package, array $uploads, array $data): array
    {
        $removed = $package->images()->whereKey($data['remove_image_ids'] ?? []);
        $removedPaths = $removed->pluck('path')->all();
        $removed->delete();

        $kept = $package->images()->get()->keyBy('id');
        $coverId = isset($data['cover_image_id']) ? (int) $data['cover_image_id'] : null;
        $coverIndex = isset($data['cover_image_index']) ? (int) $data['cover_image_index'] : null;

        if ($coverId !== null && ! $kept->has($coverId)) {
            throw ValidationException::withMessages(['cover_image_id' => 'Choose a cover image that belongs to this package and is not marked for removal.']);
        }
        if ($coverIndex !== null && ! isset($uploads[$coverIndex])) {
            throw ValidationException::withMessages(['cover_image_index' => 'Choose a cover image from the selected uploads.']);
        }

        $nextOrder = $kept->isEmpty() ? 0 : $kept->max('sort_order') + 1;
        $added = [];
        foreach ($uploads as $upload) {
            $added[] = $package->images()->create($upload + ['is_cover' => false, 'sort_order' => $nextOrder++]);
        }

        $cover = $coverId !== null ? $kept->get($coverId) : ($added[$coverIndex ?? -1] ?? null);
        $cover ??= $kept->firstWhere('is_cover', true) ?? $kept->first() ?? ($added[0] ?? null);
        if ($cover !== null) {
            $package->images()->whereKeyNot($cover->getKey())->where('is_cover', true)->update(['is_cover' => false]);
            if (! $cover->is_cover) {
                $cover->update(['is_cover' => true]);
            }
        }

        return $removedPaths;
    }
}
