<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * M6: Traits are removed (Jakob, 2026-12-22). The values cannot be read back anywhere, so the tables are dropped with
 * no export; take a copy of a database whose trait values matter before running this on it. Guarded so a repeated run
 * changes nothing. down() brings the two tables back empty, in the shape the earlier migrations left them.
 */
return new class extends Migration
{
    public function up(): void
    {
        // The values first: they point at the traits.
        Schema::dropIfExists('image_traits');
        Schema::dropIfExists('traits');
    }

    public function down(): void
    {
        if (!Schema::hasTable('traits')) {
            Schema::create('traits', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->enum('type', ['integer', 'float', 'text', 'boolean', 'date']);
                $table->integer('min')->nullable();
                $table->integer('max')->nullable();
                $table->string('default');
                $table->foreignId('owner_id')->constrained('users')->onDelete('cascade');
            });
        }

        if (!Schema::hasTable('image_traits')) {
            Schema::create('image_traits', function (Blueprint $table) {
                $table->id();
                $table->foreignUuid('image_uuid')->constrained('images', 'uuid')->onDelete('cascade');
                $table->foreignId('trait_id')->constrained('traits')->onDelete('cascade');
                $table->foreignId('owner_id')->constrained('users')->onDelete('cascade');
                $table->unique(['image_uuid', 'trait_id', 'owner_id']);
                $table->string('value');
                $table->timestamps();
            });
        }
    }
};