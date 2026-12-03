<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('companies', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('initial', 20)->unique();
            $table->string('location')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        // [id, nama, singkatan, lokasi] — id mengikuti data sumber
        $companies = [
            [44, 'Sawit Lestari Group', 'BKEM', 'Musi Banyuasin, Sumatera Selatan'],
            [45, 'Sawit Lestari Group', 'MHBP', 'Penajam Paser Utara, Kalimantan Timur'],
            [46, 'Sawit Lestari Group', 'MHBM', 'Muara Merang, Sumatera Selatan'],
            [47, 'Sawit Lestari Group', 'MHBK', 'Kepayang, Sumatera Selatan'],
            [48, 'Sawit lestari Group', 'MHL', 'Penajam Paser Utara'],
            [49, 'Sawit Lestari Group', 'OSL', 'Bengkulu'],
            [50, 'Sawit Lestari Group', 'PGL', 'Mamuju Tengah, Sulawesi Barat'],
            [51, 'Sawit Lestari Group', 'ASL', 'Pasang Kayu, Sulawesi Barat'],
            [52, 'Sawit Lestari Group', 'BSLK', 'Bengkulu'],
            [53, 'Sawit Lestari Group', 'PTL', 'Pasang Kayu, Sulawesi Barat'],
            [54, 'Sawit Lestari Group', 'SLG', 'Jakarta'],
            [55, 'Sawit Lestari Group', 'BSL2', 'Bengkulu'],
            [56, 'Sawit Lestari Group', 'BSL1', 'Air Sulau, Bengkulu'],
            [58, 'PT. Test', 'TES', 'Pantai Indah Kapuk'],
            [59, 'Sawit Lestari Group', 'JS', 'Bengkulu Selatan'],
            [60, 'PT. ANGIN TIMUR SEGAR', 'ATS', 'Balikpapan, Kalimantan Timur'],
            [61, 'Sawit Lestari Group', 'MPA', 'Bengkulu Selatan'],
        ];

        DB::table('companies')->insert(array_map(fn ($c) => [
            'id' => $c[0],
            'name' => $c[1],
            'initial' => $c[2],
            'location' => $c[3],
            'active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ], $companies));
    }

    public function down(): void
    {
        Schema::dropIfExists('companies');
    }
};
