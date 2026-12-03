<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Contingency live chat: the owner or staff take over a guest's chatbot
 * conversation. A handover lasts until staff hand back or stay quiet for
 * 15 minutes; staff replies are kept like the rest of the chat log.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chat_handovers', function (Blueprint $table) {
            $table->id();
            $table->string('session_id', 36)->index();
            $table->foreignId('started_by')->nullable()->constrained('users')->nullOnDelete();
            // An explicit default, so MariaDB doesn't make it ON UPDATE CURRENT_TIMESTAMP.
            $table->timestamp('last_staff_at')->useCurrent();
            $table->timestamp('ended_at')->nullable();
            $table->timestamps();
        });

        Schema::create('chat_staff_replies', function (Blueprint $table) {
            $table->id();
            $table->string('session_id', 36);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->text('body');
            $table->timestamps();

            $table->index(['session_id', 'id']);
        });

        Schema::table('chat_inquiries', function (Blueprint $table) {
            // A guest message sent while a person had taken over: no bot answer.
            $table->boolean('for_staff')->default(false)->after('is_admin_test');
        });
    }

    public function down(): void
    {
        Schema::table('chat_inquiries', function (Blueprint $table) {
            $table->dropColumn('for_staff');
        });
        Schema::dropIfExists('chat_staff_replies');
        Schema::dropIfExists('chat_handovers');
    }
};
