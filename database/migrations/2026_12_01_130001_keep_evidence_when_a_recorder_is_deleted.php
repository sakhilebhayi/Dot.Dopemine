<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * EA-4 (D-01): deleting an account used to delete every mechanic outcome and wellbeing observation that person had
 * recorded (`recorded_by` was cascadeOnDelete). Those rows are shared evidence: wellbeing observations feed the ethics
 * gate for mechanics every team uses, and outcomes belong to the team's deployment, not to whoever typed them in.
 * They now outlive their recorder: `recorded_by` becomes nullable and is set to null when the account goes.
 */
return new class extends Migration
{
    private const TABLES = ['mechanic_outcomes', 'wellbeing_observations'];

    public function up(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropForeign(['recorded_by']);
            });
            Schema::table($name, function (Blueprint $table) {
                $table->unsignedBigInteger('recorded_by')->nullable()->change();
                $table->foreign('recorded_by')->references('id')->on('users')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropForeign(['recorded_by']);
            });
            Schema::table($name, function (Blueprint $table) {
                $table->foreign('recorded_by')->references('id')->on('users')->cascadeOnDelete();
            });
        }
    }
};
