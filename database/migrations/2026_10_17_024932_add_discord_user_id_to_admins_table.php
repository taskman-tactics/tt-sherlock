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
        Schema::table('admins', function (Blueprint $table) {
            $table->string('discord_user_id')->nullable()->unique();
        });

        foreach (DB::table('admins')->whereNull('discord_user_id')->orderBy('id')->get() as $admin) {
            DB::table('admins')
                ->where('id', $admin->id)
                ->update([
                    'discord_user_id' => (string) (1_000_000_000_000_000_000 + $admin->id),
                ]);
        }

        Schema::table('admins', function (Blueprint $table) {
            $table->string('discord_user_id')->nullable(false)->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('admins', function (Blueprint $table) {
            $table->dropUnique(['discord_user_id']);
            $table->dropColumn('discord_user_id');
        });
    }
};
