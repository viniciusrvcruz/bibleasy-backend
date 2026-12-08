<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\VersionRequest;
use App\Http\Resources\VersionResource;
use App\Models\Version;
use App\Services\Version\Factories\VersionImportDTOFactory;
use App\Services\Version\VersionImportService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class VersionController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        $versions = Version::query()
            ->when(request('language'), fn (Builder $q, mixed $lang) => $q->where('language', $lang))
            ->get();

        return VersionResource::collection($versions);
    }

    public function store(VersionRequest $request, VersionImportService $service): JsonResponse
    {
        $dto = VersionImportDTOFactory::fromRequest($request);

        $version = $service->import($dto);

        return VersionResource::make($version)
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function update(VersionRequest $request, Version $version): VersionResource
    {
        $version->update($request->validated());

        return VersionResource::make($version);
    }

    public function destroy(Version $version): Response
    {
        $version->delete();

        return response()->noContent();
    }
}
