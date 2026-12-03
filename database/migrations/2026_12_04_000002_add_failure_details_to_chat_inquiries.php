<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Why an answer fell back, which model answered, and how long it took, kept
 * with each logged question: the live host keeps no log file to look in.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('chat_inquiries', function (Blueprint $table) {
            $table->string('failure_reason', 255)->nullable()->after('for_staff');
            $table->string('answered_by', 60)->nullable()->after('failure_reason');
            $table->unsignedInteger('response_ms')->nullable()->after('answered_by');
        });
    }

    public function down(): void
    {
        Schema::table('chat_inquiries', function (Blueprint $table) {
            $table->dropColumn(['failure_reason', 'answered_by', 'response_ms']);
        });
    }
};
