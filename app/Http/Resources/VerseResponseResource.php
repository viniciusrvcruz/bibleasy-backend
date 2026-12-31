<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Services\Chapter\DTOs\VerseResponseDTO;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin VerseResponseDTO
 */
class VerseResponseResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'number' => $this->number,
            'number_end' => $this->numberEnd,
            'prefix' => $this->prefix,
            'text' => $this->text,
            'titles' => VerseTitleResource::collection($this->titles),
            'references' => VerseReferenceResponseResource::collection($this->references),
        ];
    }
}
