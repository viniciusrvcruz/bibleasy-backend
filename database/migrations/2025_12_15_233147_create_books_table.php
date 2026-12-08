<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('books', function (Blueprint $table) {
            $table->id();
            $table->foreignId('version_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('abbreviation')->index();
            $table->integer('order')->index();

            $table->unique(['version_id', 'abbreviation']);

            $table->index(['version_id', 'order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('books');
    }
};
