<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('head_divisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('divisi');
            $table->timestamps();

            $table->unique(['user_id', 'divisi']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('head_divisions');
    }
};
