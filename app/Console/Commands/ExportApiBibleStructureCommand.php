<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Exceptions\Version\VersionImportException;
use App\Services\Version\ApiBibleStructureService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class ExportApiBibleStructureCommand extends Command
{
    protected $signature = 'api-bible:export-structure {external_version_id : The Api.Bible version ID}';

    protected $description = 'Export the structure of an Api.Bible version as JSON, ready to import with the json_youversion adapter';

    public function handle(ApiBibleStructureService $service): int
    {
        $externalVersionId = (string) $this->argument('external_version_id');

        // The ID becomes part of the request URL and of the file name
        if (preg_match('/^[a-z0-9-]+$/i', $externalVersionId) !== 1) {
            $this->error("Invalid Api.Bible version ID: {$externalVersionId}");

            return Command::FAILURE;
        }

        $progress = $this->output->createProgressBar();

        try {
            $structure = $service->fetch($externalVersionId, fn () => $progress->advance());
        } catch (VersionImportException $e) {
            $this->newLine();
            $this->error($e->getMessage());

            return Command::FAILURE;
        }

        $progress->finish();
        $this->newLine();

        $path = "version-structures/{$externalVersionId}.json";
        $json = json_encode($structure, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        if (! Storage::disk('local')->put($path, $json)) {
            $this->error("Could not write {$path}");

            return Command::FAILURE;
        }

        $chapters = collect($structure['books'])->flatMap(fn (array $book) => $book['chapters']);

        $this->info(sprintf(
            'Exported %d books, %d chapters and %d verses.',
            count($structure['books']),
            $chapters->count(),
            $chapters->sum(fn (array $chapter) => count($chapter['verses']))
        ));
        $this->line(Storage::disk('local')->path($path));

        return Command::SUCCESS;
    }
}
