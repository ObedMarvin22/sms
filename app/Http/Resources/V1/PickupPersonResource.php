<?php

namespace App\Http\Resources\V1;

use App\Models\PickupPerson;
use App\Models\PickupPersonStudent;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A pickup person for the parent app. The PIN is never sent: it went to the person by SMS.
 *
 * @mixin PickupPerson
 */
class PickupPersonResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'phone' => $this->phone,
            'relationship' => $this->relationship,
            'kind' => $this->kind->value,
            'kind_label' => $this->kind->label(),
            'vehicle' => $this->kind->hasVehicle() ? trim("{$this->vehicle_type} {$this->vehicle_plate}") : null,
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'has_photo' => $this->photo_path !== null,
            'verified' => $this->verified_at !== null,
            'added_by' => $this->guardian->name,
            'added_by_me' => $request->attributes->get('guardian')?->id === $this->guardian_id,
            'children' => $this->links->map(fn (PickupPersonStudent $link) => [
                'id' => $link->student_id,
                'name' => $link->student->first_name,
                'from' => $link->valid_from?->toDateString(),
                'until' => $link->valid_until?->toDateString(),
            ])->values()->all(),
        ];
    }
}
