<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('surat_dinas_approvals', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('surat_dinas_id')->index();
            $table->string('slot', 20);
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('nama');
            $table->string('jabatan')->nullable();
            $table->string('status', 20);
            $table->string('catatan', 500)->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
            $table->unique(['surat_dinas_id', 'slot']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('surat_dinas_approvals');
    }
};
