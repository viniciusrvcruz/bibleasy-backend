<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Chapter;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Chapter
 */
class ChapterResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'number' => $this->number,
            'verses_count' => $this->whenCounted('verses'),
            'book' => new BookResource($this->whenLoaded('book')),
            'verses' => VerseResource::collection($this->whenLoaded('verses')),
        ];
    }
}
