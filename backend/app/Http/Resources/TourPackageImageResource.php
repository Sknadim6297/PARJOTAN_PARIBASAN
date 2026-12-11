<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TourPackageImageResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $route = $request->user()?->hasRole('admin') ? 'admin-tour-package-image' : 'tour-package-image';
        return ['id' => $this->id, 'original_name' => $this->original_name, 'mime_type' => $this->mime_type, 'size_bytes' => (int) $this->size_bytes, 'is_cover' => (bool) $this->is_cover, 'url' => route($route, [$this->package->public_id, $this->id], absolute: false)];
    }
}
