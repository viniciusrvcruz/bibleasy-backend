<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\VerseImage\GetVerseImagesAction;
use App\Http\Requests\VerseImageRequest;
use App\Http\Resources\VerseImageResource;
use Illuminate\Http\JsonResponse;

class VerseImageController extends Controller
{
    public function index(VerseImageRequest $request): JsonResponse
    {
        $result = app(GetVerseImagesAction::class)->execute(
            passage: $request->passage(),
            language: $request->language()
        );

        $cacheControl = $result->maxAge !== null
            ? "private, max-age={$result->maxAge}"
            : 'no-store';

        return VerseImageResource::collection($result->images)
            ->response()
            ->header('Cache-Control', $cacheControl);
    }
}
