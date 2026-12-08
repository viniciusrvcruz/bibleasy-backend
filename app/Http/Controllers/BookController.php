<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Book\GetBooksAction;
use App\Http\Resources\BookResource;
use App\Models\Version;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class BookController extends Controller
{
    /**
     * Display a listing of books for a specific version.
     */
    public function index(Version $version): AnonymousResourceCollection
    {
        $books = app(GetBooksAction::class)->execute($version);

        return BookResource::collection($books);
    }
}
