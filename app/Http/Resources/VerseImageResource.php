<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Services\VerseImage\DTOs\VerseImageDTO;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin VerseImageDTO
 */
class VerseImageResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'passage_id' => $this->passageId,
            'urls' => [
                'thumb' => $this->thumbUrl,
                'card' => $this->cardUrl,
                'full' => $this->fullUrl,
            ],
            'width' => $this->width,
            'height' => $this->height,
            'aspect_ratio' => $this->aspectRatio,
            'attribution' => $this->attribution,
        ];
    }
}
