<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** EA-5 (F-01): the InfoDot user id a local account is linked to by the shared sign-in package (dot-sso-client). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->uuid('infodot_user_uuid')->nullable()->unique();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['infodot_user_uuid']);
            $table->dropColumn('infodot_user_uuid');
        });
    }
};
