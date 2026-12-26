<?php

use App\Models\Modulo;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('richieste', function (Blueprint $t) {
            $t->unsignedTinyInteger('ora_fine')->nullable();
            // Scambio orario: chi prende l'ora e quando viene restituita.
            $t->foreignId('collega_id')->nullable()->constrained('docenti')->nullOnDelete();
            $t->date('rende_il')->nullable();
            $t->unsignedTinyInteger('rende_ora')->nullable();
        });
        Schema::table('assenze_docenti', function (Blueprint $t) {
            // Senza ore l'assenza vale per tutto il giorno.
            $t->unsignedTinyInteger('ora_da')->nullable();
            $t->unsignedTinyInteger('ora_a')->nullable();
            $t->foreignId('richiesta_id')->nullable()->constrained('richieste')->nullOnDelete();
        });
        Schema::table('supplenze_orarie', fn (Blueprint $t) => $t->foreignId('richiesta_id')->nullable()->constrained('richieste')->nullOnDelete());
        Modulo::installa();
    }

    public function down(): void
    {
        Schema::table('supplenze_orarie', fn (Blueprint $t) => $t->dropConstrainedForeignId('richiesta_id'));
        Schema::table('assenze_docenti', function (Blueprint $t) {
            $t->dropConstrainedForeignId('richiesta_id');
            $t->dropColumn(['ora_da', 'ora_a']);
        });
        Schema::table('richieste', function (Blueprint $t) {
            $t->dropConstrainedForeignId('collega_id');
            $t->dropColumn(['ora_fine', 'rende_il', 'rende_ora']);
        });
    }
};
