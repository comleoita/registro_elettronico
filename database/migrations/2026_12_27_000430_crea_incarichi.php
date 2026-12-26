<?php

use App\Models\TipoRiunione;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('incarichi', function (Blueprint $t) {
            $t->id();
            $t->foreignId('anno_scolastico_id')->constrained('anni_scolastici')->cascadeOnDelete();
            $t->string('tipo', 30);
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->foreignId('classe_id')->nullable()->constrained('classi')->cascadeOnDelete();
            $t->date('dal');
            $t->date('al')->nullable();
            $t->string('note', 200)->nullable();
            $t->foreignId('autore_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['tipo', 'classe_id']);
            $t->index('user_id');
        });
        // Ai tipi già installati si aggiunge quello con i rappresentanti; quelli modificati dalla scuola restano com'erano.
        TipoRiunione::installa();
        foreach (DB::table('riunioni_tipi')->where('nome', 'Consiglio di istituto')->where('di_sistema', true)->get() as $t) {
            if (json_decode((string) $t->gruppi, true) === ['dirigenza']) {
                DB::table('riunioni_tipi')->where('id', $t->id)->update(['gruppi' => json_encode(['dirigenza', 'consiglio_istituto'])]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('incarichi');
    }
};
