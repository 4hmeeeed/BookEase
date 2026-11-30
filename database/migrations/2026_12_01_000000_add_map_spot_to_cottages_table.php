<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Where a unit sits on the beach map (see App\Support\BeachMap); one unit per spot. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cottages', function (Blueprint $table) {
            $table->string('map_spot', 30)->nullable()->unique()->after('type');
        });
    }

    public function down(): void
    {
        Schema::table('cottages', function (Blueprint $table) {
            $table->dropUnique(['map_spot']);
            $table->dropColumn('map_spot');
        });
    }
};
