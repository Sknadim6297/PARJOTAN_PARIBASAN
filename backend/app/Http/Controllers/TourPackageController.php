<?php

namespace App\Http\Controllers;

use App\Http\Resources\TourPackageResource;
use App\Models\Role;
use App\Models\TourPackage;
use App\Models\TourPackageImage;
use App\Services\TourPackageService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class TourPackageController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $admin = $request->user()?->hasRole(Role::ADMIN);
        $filters = $request->validate(['search' => ['nullable', 'string', 'max:120'], 'category' => ['nullable', Rule::in(['domestic', 'international'])], 'status' => ['nullable', Rule::in(['active', 'inactive'])], 'page' => ['sometimes', 'integer', 'min:1'], 'per_page' => ['sometimes', 'integer', 'min:1', 'max:100']]);
        $query = TourPackage::query()->with(['images.package', 'itineraries', 'creator:id,public_id,name'])->orderByDesc('id');
        if (! $admin) $query->where('status', 'active');
        if (! empty($filters['category'])) $query->where('category', $filters['category']);
        if ($admin && ! empty($filters['status'])) $query->where('status', $filters['status']);
        if (! empty($filters['search'])) {
            $term = '%'.strtr($filters['search'], ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $query->where(fn (Builder $builder) => $builder->whereRaw("name LIKE ? ESCAPE '!'", [$term])->orWhereRaw("public_id LIKE ? ESCAPE '!'", [$term])->orWhereRaw("destination LIKE ? ESCAPE '!'", [$term]));
        }
        return TourPackageResource::collection($query->paginate($filters['per_page'] ?? 20)->withQueryString());
    }

    public function store(Request $request, TourPackageService $service): TourPackageResource
    {
        $data = $this->validated($request);
        $package = $service->create($request->user(), $data, $request->file('images', []));
        return new TourPackageResource($package->load(['images.package', 'itineraries', 'creator:id,public_id,name']));
    }

    public function show(Request $request, string $id): TourPackageResource
    {
        $package = $this->find($id);
        abort_unless($request->user()?->hasRole(Role::ADMIN) || $package->status === 'active', 403, 'This package is not available.');
        return new TourPackageResource($package->load(['images.package', 'itineraries', 'creator:id,public_id,name']));
    }

    public function update(Request $request, string $id, TourPackageService $service): TourPackageResource
    {
        $data = $this->validated($request);
        $package = $service->update($this->find($id), $request->user(), $data, $request->file('images', []));
        return new TourPackageResource($package->load(['images.package', 'itineraries', 'creator:id,public_id,name']));
    }

    public function status(Request $request, string $id): TourPackageResource
    {
        $data = $request->validate(['status' => ['required', Rule::in(['active', 'inactive'])]]);
        $package = $this->find($id);
        $package->status = $data['status']; $package->save();
        return new TourPackageResource($package->load(['images.package', 'itineraries', 'creator:id,public_id,name']));
    }

    public function image(Request $request, string $packageId, int $imageId)
    {
        $package = $this->find($packageId);
        abort_unless($request->user()?->hasRole(Role::ADMIN) || $package->status === 'active', 403);
        $image = $package->images()->findOrFail($imageId);
        abort_unless(Storage::disk('local')->exists($image->path), 404);
        return Storage::disk('local')->response($image->path, $image->original_name, ['Content-Type' => $image->mime_type]);
    }

    private function find(string $id): TourPackage { return TourPackage::query()->where('public_id', $id)->firstOrFail(); }

    private function validated(Request $request): array
    {
        if (is_string($request->input('facilities'))) $request->merge(['facilities' => json_decode($request->input('facilities'), true) ?: []]);
        if (is_string($request->input('itinerary'))) $request->merge(['itinerary' => json_decode($request->input('itinerary'), true) ?: []]);
        if (is_string($request->input('remove_image_ids'))) {
            $request->merge(['remove_image_ids' => json_decode($request->input('remove_image_ids'), true) ?? $request->input('remove_image_ids')]);
        }
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'], 'destination' => ['required', 'string', 'max:255'], 'category' => ['required', Rule::in(['domestic', 'international'])], 'description' => ['nullable', 'string', 'max:10000'],
            'days' => ['required', 'integer', 'min:1', 'max:365'], 'nights' => ['required', 'integer', 'min:0', 'max:364'], 'departure_date' => ['required', 'date'], 'return_date' => ['required', 'date', 'after_or_equal:departure_date'],
            'price_per_person_rupees' => ['required', 'numeric', 'gt:0', 'regex:/^\d+(?:\.\d{1,2})?$/D'], 'gst_percentage' => ['required', 'numeric', 'min:0', 'max:100', 'regex:/^\d+(?:\.\d{1,2})?$/D'], 'seat_capacity' => ['required', 'integer', 'min:1', 'max:100000'],
            'facilities' => ['nullable', 'array'], 'facilities.*' => [Rule::in(['hotel_accommodation', 'transportation', 'breakfast', 'lunch', 'dinner', 'sightseeing', 'tour_guide'])], 'accommodation_details' => ['nullable', 'string', 'max:5000'], 'transportation_details' => ['nullable', 'string', 'max:5000'], 'inclusions' => ['nullable', 'string', 'max:10000'], 'exclusions' => ['nullable', 'string', 'max:10000'],
            'itinerary' => ['nullable', 'array', 'max:365'], 'itinerary.*.day_number' => ['required', 'integer', 'min:1', 'max:365'], 'itinerary.*.title' => ['required', 'string', 'max:255'], 'itinerary.*.description' => ['nullable', 'string', 'max:5000'],
            'images' => ['nullable', 'array', 'max:20'], 'images.*' => ['file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
            'remove_image_ids' => ['nullable', 'array', 'list'], 'remove_image_ids.*' => ['integer', 'min:1'],
            'cover_image_id' => ['nullable', 'integer', 'min:1', 'prohibits:cover_image_index'],
            'cover_image_index' => ['nullable', 'integer', 'min:0'],
        ]);
        $departure = new \DateTimeImmutable($data['departure_date']); $return = new \DateTimeImmutable($data['return_date']);
        if ((int) $data['nights'] !== (int) $data['days'] - 1 || $return->diff($departure)->days !== (int) $data['days'] - 1) throw ValidationException::withMessages(['return_date' => 'Return date and nights must match the selected tour duration.']);
        return $data;
    }
}
