<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('teams', function (Blueprint $table) {
            $table->string('color')->nullable()->after('name');
        });

        foreach (DB::table('teams')->whereNull('color')->orderBy('id')->get() as $team) {
            DB::table('teams')
                ->where('id', $team->id)
                ->update([
                    'color' => sprintf('#%06X', crc32((string) $team->id) & 0xFFFFFF),
                ]);
        }

        Schema::table('teams', function (Blueprint $table) {
            $table->string('color')->nullable(false)->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('teams', function (Blueprint $table) {
            $table->dropColumn('color');
        });
    }
};
