<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A record of each backup the owner downloaded: when, by whom, and how big.
 * The backup file itself is never kept on the server.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('data_backups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedBigInteger('size_bytes');
            $table->unsignedInteger('files_count');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('data_backups');
    }
};
