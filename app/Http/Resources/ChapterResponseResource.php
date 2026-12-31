<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Services\Chapter\DTOs\ChapterResponseDTO;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ChapterResponseDTO
 */
class ChapterResponseResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'number' => $this->number,
            'book' => [
                'name' => $this->bookName,
                'abbreviation' => $this->bookAbbreviation->value,
            ],
            'verses' => VerseResponseResource::collection($this->verses),
            'tracking' => $this->tracking ? [
                'provider' => $this->tracking->provider->value,
                'token' => $this->tracking->token,
            ] : null,
        ];
    }
}
