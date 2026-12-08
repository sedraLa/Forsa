<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class JobListingResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'                   => $this->id,
            'company_id'           => $this->company_id,
            'created_by'           => $this->created_by,
            'title'                => $this->title,
            'slug'                 => $this->slug,
            'description'          => $this->description,
            'city'                 => $this->city,
            'salary_min'           => $this->salary_min,
            'salary_max'           => $this->salary_max,
            'currency'             => $this->currency,
            'employment_type'      => $this->employment_type->value,
            'status'               => $this->status->value,
            'application_deadline' => $this->application_deadline,
            'published_at'         => $this->published_at,
            'created_at'           => $this->created_at,
            'updated_at'           => $this->updated_at,
            'skills'               => SkillResource::collection($this->whenLoaded('skills')),
            'company'              => new CompanyResource($this->whenLoaded('company')),
        ];
    }
}
