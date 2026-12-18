<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('dispatch_loads')) {
            Schema::table('dispatch_loads', function (Blueprint $table) {
                $table->index(['work_day', 'sequence', 'id'], 'dispatch_loads_day_sequence_idx');
            });
        }

        if (Schema::hasTable('message_reads')) {
            Schema::table('message_reads', function (Blueprint $table) {
                $table->index(['user_id', 'message_id'], 'message_reads_user_message_idx');
            });
        }

        if (Schema::hasTable('messages')) {
            Schema::table('messages', function (Blueprint $table) {
                $table->index(['conversation_id', 'sender_id', 'id'], 'messages_conversation_sender_idx');
            });
        }

        if (Schema::hasTable('conversations')) {
            Schema::table('conversations', function (Blueprint $table) {
                $table->index(['last_message_at', 'id'], 'conversations_inbox_order_idx');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('dispatch_loads')) {
            Schema::table('dispatch_loads', function (Blueprint $table) {
                $table->dropIndex('dispatch_loads_day_sequence_idx');
            });
        }

        if (Schema::hasTable('conversations')) {
            Schema::table('conversations', function (Blueprint $table) {
                $table->dropIndex('conversations_inbox_order_idx');
            });
        }

        if (Schema::hasTable('messages')) {
            Schema::table('messages', function (Blueprint $table) {
                $table->dropIndex('messages_conversation_sender_idx');
            });
        }

        if (Schema::hasTable('message_reads')) {
            Schema::table('message_reads', function (Blueprint $table) {
                $table->dropIndex('message_reads_user_message_idx');
            });
        }
    }
};
