<?php

use App\Models\Modello;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A chi e come sono state consegnate le credenziali. Le password non si scrivono mai qui.
        Schema::create('consegne_credenziali', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('autore_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('modo', 10);
            $t->string('stato', 12)->index();
            $t->string('classe', 60)->nullable();
            $t->text('indirizzi')->nullable();
            $t->boolean('anche_entrati')->default(false);
            $t->string('errore')->nullable();
            $t->timestamps();
        });
        Modello::installa(['lettera_credenziali']);
    }

    public function down(): void
    {
        Schema::dropIfExists('consegne_credenziali');
        Modello::where('tipo', 'lettera_credenziali')->delete();
    }
};
