<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** Un solo logo, un solo nome e un solo codice IPA per registro, protocollo e sito. */
return new class extends Migration
{
    public function up(): void
    {
        $leggi = fn (string $k) => DB::table('impostazioni')->where('chiave', $k)->value('valore');
        $scrivi = fn (string $k, string $v) => DB::table('impostazioni')->updateOrInsert(['chiave' => $k], ['valore' => $v]);
        if (! $leggi('protocollo_ipa') && $ipa = $leggi('sito_ipa')) {
            $scrivi('protocollo_ipa', $ipa);
        }
        if (! $leggi('istituto_logo') && preg_match('#/file/(\d+)/#', (string) $leggi('sito_logo'), $m) && $f = DB::table('sito_file')->find($m[1])) {
            $copia = 'istituto/'.basename($f->percorso);
            if (in_array($f->mime, ['image/png', 'image/jpeg'], true) && Storage::exists($f->percorso) && Storage::copy($f->percorso, $copia)) {
                $scrivi('istituto_logo', $copia);
            }
        }
        DB::table('impostazioni')->whereIn('chiave', ['sito_ipa', 'sito_nome', 'sito_citta', 'sito_logo'])->delete();
    }

    public function down(): void {}
};
