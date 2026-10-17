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
        Schema::table('players', function (Blueprint $table) {
            $table->string('avatar_url')->nullable()->after('name');
        });

        foreach (DB::table('players')->whereNull('avatar_url')->orderBy('id')->get() as $player) {
            DB::table('players')
                ->where('id', $player->id)
                ->update([
                    'avatar_url' => 'https://ui-avatars.com/api/?name='.urlencode($player->name).'&background=random',
                ]);
        }

        Schema::table('players', function (Blueprint $table) {
            $table->string('avatar_url')->nullable(false)->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('players', function (Blueprint $table) {
            $table->dropColumn('avatar_url');
        });
    }
};
