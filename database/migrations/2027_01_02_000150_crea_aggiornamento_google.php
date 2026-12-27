<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Differenze fra registro e Google Workspace: si ricalcolano ogni volta, quindi non serve conservarle.
        Schema::create('google_azioni', function (Blueprint $t) {
            $t->id();
            $t->string('tipo', 12)->index();
            $t->string('testo', 300);
            $t->json('dati');
            $t->string('stato', 10)->default('da_fare')->index();
            $t->string('errore', 300)->nullable();
            $t->text('password')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('google_azioni');
    }
};
