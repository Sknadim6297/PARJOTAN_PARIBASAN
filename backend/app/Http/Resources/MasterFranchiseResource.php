<?php

namespace App\Http\Resources;

use App\Models\MasterFranchise;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin MasterFranchise */
class MasterFranchiseResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->user->public_id,
            'name' => $this->user->name,
            'email' => $this->user->email,
            'mobile' => $this->mobile,
            'address' => $this->address,
            'city' => $this->city,
            'state' => $this->state,
            'pin_code' => $this->pin_code,
            'registration_date' => $this->registration_date->toDateString(),
            'status' => $this->status,
            'created_by' => [
                'id' => $this->creator->public_id,
                'name' => $this->creator->name,
            ],
            'created_at' => $this->created_at->toISOString(),
            'updated_at' => $this->updated_at->toISOString(),
            'franchises' => FranchiseResource::collection($this->whenLoaded('franchises')),
        ];
    }
}
