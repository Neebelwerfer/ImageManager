<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M6: one personal rating (1 to 5 whole stars) per person and image. "Unrated" is the absence of a row.
 * Guarded so a repeated run changes nothing. Rows go with the user or with the image when it is deleted for good
 * (a soft delete keeps them, so a restore brings the ratings back).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('image_ratings')) {
            return;
        }

        Schema::create('image_ratings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignUuid('image_uuid')->constrained('images', 'uuid')->cascadeOnDelete();
            $table->unsignedSmallInteger('rating');
            $table->timestamps();
            $table->unique(['user_id', 'image_uuid']);
            $table->index('image_uuid');
        });

        // The database refuses a bad value even if some code path forgets to check.
        DB::statement('ALTER TABLE image_ratings ADD CONSTRAINT image_ratings_rating_between_1_and_5 CHECK (rating BETWEEN 1 AND 5)');
    }

    public function down(): void
    {
        Schema::dropIfExists('image_ratings');
    }
};
