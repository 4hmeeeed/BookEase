<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What each unit has (table and benches, electric fan, …), as the owner lists
 * it in Admin → Cottages: shown on the unit's page and used by the chatbot.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cottages', function (Blueprint $table) {
            $table->json('amenities')->nullable()->after('description');
        });
    }

    public function down(): void
    {
        Schema::table('cottages', function (Blueprint $table) {
            $table->dropColumn('amenities');
        });
    }
};
