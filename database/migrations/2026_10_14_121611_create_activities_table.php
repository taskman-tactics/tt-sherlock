<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('territory_id')->constrained()->restrictOnDelete();
            $table->string('name');
            $table->unsignedInteger('kph')->default(0);
            $table->timestamps();

            $table->unique(['territory_id', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activities');
    }
};
