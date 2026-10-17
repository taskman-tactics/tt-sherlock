<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('activity_id')->constrained()->restrictOnDelete();
            $table->string('name');
            $table->enum('drop_table', ['main', 'pre', 'tertiary']);
            $table->decimal('drop_rate', 9, 9);
            $table->string('attack_roll');
            $table->timestamps();

            $table->unique(['activity_id', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tasks');
    }
};
