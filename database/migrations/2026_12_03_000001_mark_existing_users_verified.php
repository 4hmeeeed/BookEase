<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Email verification was switched on in Dec 2026. Accounts made before then
 * were never asked to verify, so mark them verified once (as of sign-up)
 * instead of locking current guests out of their bookings.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('users')
            ->whereNull('email_verified_at')
            ->update(['email_verified_at' => DB::raw('COALESCE(created_at, CURRENT_TIMESTAMP)')]);
    }

    public function down(): void
    {
        // Nothing to undo: which accounts were verified this way isn't recorded.
    }
};
