<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Paper sheets: results are written on paper, a handful of athletes per sheet in no particular
 * order. A participant's sheet number and column on it let result entry follow the paper.
 * Both are null until the participant is put on a sheet; a slot holds one athlete.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('session_participants', function (Blueprint $table) {
            $table->unsignedSmallInteger('sheet')->nullable()->after('gender_unmapped');
            $table->unsignedTinyInteger('sheet_position')->nullable()->after('sheet');

            $table->unique(['testing_session_id', 'sheet', 'sheet_position'], 'session_participants_sheet_slot');
        });
    }

    public function down(): void
    {
        Schema::table('session_participants', function (Blueprint $table) {
            $table->dropUnique('session_participants_sheet_slot');
            $table->dropColumn(['sheet', 'sheet_position']);
        });
    }
};
