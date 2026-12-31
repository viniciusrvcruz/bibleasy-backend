<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Verse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Verse
 */
class VerseResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'number' => $this->number,
            'text' => $this->text,
            'references' => VerseReferenceResource::collection($this->whenLoaded('references')),
        ];
    }
}
