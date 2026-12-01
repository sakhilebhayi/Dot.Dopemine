<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * EA-4 (D-02): a person who closed their account on the platform that knows who they are. Only the uuid and when:
 * the ledger keeps its rows (append-only, for audit), but once InfoDot has deleted the person the uuid points at
 * nobody. Nothing is paid to, spent by or delivered for a closed uuid again.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('closed_accounts', function (Blueprint $table) {
            $table->uuid('user_uuid')->primary();
            $table->string('platform', 32);
            $table->timestamp('closed_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('closed_accounts');
    }
};
