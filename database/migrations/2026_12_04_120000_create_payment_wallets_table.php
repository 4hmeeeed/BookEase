<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Wallets the owner sets up in the console (Maya, Dec 2026). A row means the
 * owner manages that wallet: its number decides, and an empty number means
 * the wallet is off for guests. Without a row, .env still applies.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_wallets', function (Blueprint $table) {
            $table->id();
            $table->string('method', 20)->unique();
            $table->string('account_name', 80)->nullable();
            $table->string('number', 20)->nullable();
            $table->string('qr_path')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_wallets');
    }
};
