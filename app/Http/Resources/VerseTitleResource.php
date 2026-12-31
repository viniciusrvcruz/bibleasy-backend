<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Services\Chapter\DTOs\VerseTitleDTO;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin VerseTitleDTO
 */
class VerseTitleResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'text' => $this->text,
            'type' => $this->type->value,
            'position' => $this->position->value,
            'slug' => $this->slug,
        ];
    }
}
