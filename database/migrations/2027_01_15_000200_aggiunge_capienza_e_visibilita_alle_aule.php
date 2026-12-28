<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('aule', function (Blueprint $t) {
            $t->boolean('pubblica')->default(false); // la vedono anche gli esterni
            $t->boolean('accessibile')->nullable(); // vuoto: si ricava dal disegno
            $t->date('capienza_confermata_il')->nullable();
            $t->foreignId('luogo_id')->nullable()->constrained('sito_contenuti')->nullOnDelete();
        });
        // Nei siti già avviati la voce entra in fondo alla sezione "Scuola": resta nascosta finché non c'è un'aula pubblica.
        $scuola = DB::table('sito_menu')->where('chiave', 'scuola')->value('id');
        if ($scuola && ! DB::table('sito_menu')->where('chiave', 'dove')->exists()) {
            DB::table('sito_menu')->insert(['genitore_id' => $scuola, 'chiave' => 'dove', 'nome' => 'Dove si trova', 'url' => 'la-scuola/dove-si-trova', 'ordine' => DB::table('sito_menu')->where('genitore_id', $scuola)->max('ordine') + 1, 'visibile' => true]);
        }
    }

    public function down(): void
    {
        DB::table('sito_menu')->where('chiave', 'dove')->delete();
        Schema::table('aule', function (Blueprint $t) {
            $t->dropConstrainedForeignId('luogo_id');
            $t->dropColumn(['pubblica', 'accessibile', 'capienza_confermata_il']);
        });
    }
};
