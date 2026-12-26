<?php

use App\Services\CaricaIndirizzi;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('indirizzi', function (Blueprint $t) {
            $t->id();
            $t->string('codice', 20)->unique();
            $t->string('nome', 160);
            $t->string('ordine', 20);
            $t->string('gruppo', 80);
            // Anno di avvio delle classi prime a cui si applica: due ordinamenti possono convivere.
            $t->unsignedSmallInteger('coorte_da')->nullable();
            $t->unsignedSmallInteger('coorte_a')->nullable();
            $t->string('autonomia', 20)->nullable();
            $t->string('compresenza', 160)->nullable();
            $t->string('ore', 20);
            $t->string('da_verificare', 10)->nullable();
            $t->string('fonte', 160)->nullable();
            $t->boolean('personalizzato')->default(false);
            $t->timestamps();
        });
        Schema::create('quadri_orari', function (Blueprint $t) {
            $t->id();
            $t->foreignId('indirizzo_id')->constrained('indirizzi')->cascadeOnDelete();
            $t->unsignedSmallInteger('posizione');
            $t->string('materia', 120);
            foreach (range(1, 5) as $n) {
                $t->string("ore$n", 5)->default('0');
            }
            $t->string('classi_concorso', 160)->nullable();
            $t->unique(['indirizzo_id', 'materia']);
        });
        Schema::table('classi', fn (Blueprint $t) => $t->foreignId('indirizzo_id')->nullable()->after('ordine')->constrained('indirizzi')->nullOnDelete());

        (new CaricaIndirizzi)->esegui();
        foreach (DB::table('indirizzi')->whereNull('coorte_da')->get() as $i) {
            DB::table('classi')->where('ordine', $i->ordine)->where('indirizzo', $i->nome)->update(['indirizzo_id' => $i->id]);
        }
    }

    public function down(): void
    {
        Schema::table('classi', fn (Blueprint $t) => $t->dropConstrainedForeignId('indirizzo_id'));
        Schema::dropIfExists('quadri_orari');
        Schema::dropIfExists('indirizzi');
    }
};
