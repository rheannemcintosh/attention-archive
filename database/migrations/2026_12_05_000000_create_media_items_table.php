<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('media_items', function (Blueprint $table) {
            $table->id();
            // A plain string rather than a database enum, so a new kind of media
            // is a new MediaType case and needs no migration.
            $table->string('type', 20);
            // SQL Server rejects cascading deletes on a self-referencing foreign
            // key, so children are deleted by the MediaItem model instead.
            $table->foreignId('parent_id')->nullable()->constrained('media_items')->noActionOnDelete();
            $table->string('title');
            $table->unsignedInteger('number')->nullable();
            $table->date('released_on')->nullable();
            $table->unsignedBigInteger('tmdb_id')->nullable();
            $table->string('imdb_id', 20)->nullable();
            $table->timestamps();

            $table->index('parent_id');
        });

        // SQL Server treats NULLs as equal in a unique index, so an unfiltered
        // index would allow only one item of each type without a TMDB ID.
        DB::statement(
            'CREATE UNIQUE INDEX media_items_type_tmdb_id_unique ON media_items (type, tmdb_id) WHERE tmdb_id IS NOT NULL'
        );
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('media_items');
    }
};
