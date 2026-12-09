<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ApplicationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'           => $this->id,
            'status'       => $this->status->value,
            'cover_letter' => $this->cover_letter,
            'created_at'   => $this->created_at,
            'updated_at'   => $this->updated_at,
            'job'          => new JobListingResource($this->whenLoaded('jobListing')),
            'candidate'    => $this->whenLoaded('candidateProfile', fn() => [
                'name'  => $this->candidateProfile->user?->name,
                'email' => $this->candidateProfile->user?->email,
                'phone' => $this->candidateProfile->phone,
                'city'  => $this->candidateProfile->city,
                'bio'   => $this->candidateProfile->bio,
                'cv'    => $this->candidateProfile->attachments
                    ->where('type', 'cv')
                    ->map(fn($a) => [
                        'original_name' => $a->original_name,
                        'mime_type'     => $a->mime_type,
                        'size'          => $a->size,
                    ])
                    ->values(),
            ]),
        ];
    }
}
