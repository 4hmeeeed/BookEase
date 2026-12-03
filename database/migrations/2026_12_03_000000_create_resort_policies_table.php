<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * House rules the owner types in (extra-person fee, pets, outside food).
 * Plain text only; the chatbot quotes the active ones and nothing else.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('resort_policies', function (Blueprint $table) {
            $table->id();
            $table->string('title', 120);
            $table->text('body');
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('resort_policies');
    }
};
