<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_positions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('jabatan');
            $table->string('divisi');
            $table->boolean('is_head')->default(false);
            $table->timestamps();

            $table->unique(['user_id', 'jabatan', 'divisi']);
        });

        // Pindahkan penugasan lama dari head_divisions, lalu hapus tabelnya
        if (Schema::hasTable('head_divisions')) {
            foreach (DB::table('head_divisions')->get() as $row) {
                DB::table('user_positions')->insert([
                    'user_id' => $row->user_id,
                    'jabatan' => 'Head',
                    'divisi' => $row->divisi,
                    'is_head' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
            Schema::drop('head_divisions');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('user_positions');
    }
};
