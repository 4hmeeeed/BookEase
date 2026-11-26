<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Marks questions the owner asked from "Test the assistant" on the audit log,
 * so they stay in the log but never count as guest traffic or missed questions.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('chat_inquiries', function (Blueprint $table) {
            $table->boolean('is_admin_test')->default(false)->after('was_fallback');
        });
    }

    public function down(): void
    {
        Schema::table('chat_inquiries', function (Blueprint $table) {
            $table->dropColumn('is_admin_test');
        });
    }
};
