<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            if (! Schema::hasColumn('employees', 'nickname')) {
                $table->string('nickname', 60)->nullable()->after('full_name');
            }
        });

        $map = [
            'adinda' => 'Dinda',
            'dwiari' => 'Ari',
            'tari_affiliate' => 'Tari',
            'afif_manager' => 'Afif',
            'pujirijal' => 'Rizal',
            'reza_teknisi' => 'Reza',
            'rinoefendy' => 'Rino',
            'icha_admin' => 'Icha',
            'silvi_editor' => 'Silvi',
            'triyas' => 'Triyas',
            'ayusulis' => 'Ayu',
            'diska' => 'Diska',
            'faizal' => 'Faizal',
            'prayoga' => 'Prayoga',
            'nazua_admin' => 'Nazua',
            'piyu' => 'Piyu',
            'yono' => 'Yono',
        ];

        foreach ($map as $username => $nick) {
            DB::table('employees')
                ->whereRaw('LOWER(username) = ?', [$username])
                ->whereNull('nickname')
                ->update(['nickname' => $nick]);
        }
    }

    public function down(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            if (Schema::hasColumn('employees', 'nickname')) {
                $table->dropColumn('nickname');
            }
        });
    }
};
