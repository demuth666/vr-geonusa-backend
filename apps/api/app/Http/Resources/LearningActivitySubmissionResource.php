<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class LearningActivitySubmissionResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'activity_number' => $this->activity_number,
            'completed_indicators' => $this->completed_indicators,
            'total_indicators' => $this->total_indicators,
            'reflection' => $this->reflection,
            'payload' => $this->payload,
            'submitted_at' => $this->submitted_at->toISOString(),
            'updated_at' => $this->updated_at->toISOString(),
        ];
    }
}
