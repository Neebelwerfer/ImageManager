<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * M3: the browser now does the upload work and the server stores directly, so the staging tables of the old
 * pipeline are gone. Children first (foreign keys). Guarded so a repeated or partial run changes nothing twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('upload_errors');
        Schema::dropIfExists('image_uploads');
        Schema::dropIfExists('uploads');
    }

    public function down(): void
    {
        // Not restored on purpose: the old pipeline is deleted, and staged files were temporary by design.
        // Git history has the old create migration (2025_01_21_160221_create_image_uploads_table.php) if ever needed.
    }
};
