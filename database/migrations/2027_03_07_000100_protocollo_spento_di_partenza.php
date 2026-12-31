<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** Il protocollo ora parte spento: dove si usa già, senza una scelta scritta, resta acceso. */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('protocollo_registrazioni')->exists() && ! DB::table('impostazioni')->where('chiave', 'modulo_protocollo')->exists()) {
            DB::table('impostazioni')->insert(['chiave' => 'modulo_protocollo', 'valore' => '1']);
            Cache::forget('impostazioni');
        }
    }

    public function down(): void {}
};
