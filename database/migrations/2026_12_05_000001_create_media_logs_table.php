<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('media_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('media_item_id')->constrained()->cascadeOnDelete();
            // Status, reaction and date precisions are plain strings backed by PHP
            // enums, so adding a value needs no migration.
            $table->string('status', 20);
            $table->date('started_on')->nullable();
            $table->string('started_on_precision', 20)->nullable();
            $table->date('finished_on')->nullable();
            $table->string('finished_on_precision', 20)->nullable();
            $table->string('reaction', 20)->nullable();
            $table->timestamps();

            $table->index('user_id');
            $table->index('media_item_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('media_logs');
    }
};
