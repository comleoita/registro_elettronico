<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('protocollo_firme', function (Blueprint $t) {
            $t->id();
            $t->foreignId('documento_id')->constrained('protocollo_documenti');
            $t->foreignId('user_id')->constrained('users');
            $t->foreignId('richiesta_da')->nullable()->constrained('users')->nullOnDelete();
            $t->string('stato', 12)->default('da_firmare')->index();
            $t->string('nota', 300)->nullable();
            // Copia con il timbro, fissata prima della prima firma: è quella che tutti firmano.
            $t->string('base_percorso', 120);
            $t->string('base_sha256', 64);
            $t->string('formato', 5)->nullable(); // pades, cades
            $t->string('modo', 10)->nullable(); // tessera, file
            $t->string('nome', 200)->nullable();
            $t->string('percorso', 120)->nullable();
            $t->string('sha256', 64)->nullable();
            $t->unsignedInteger('dimensione')->nullable();
            $t->json('certificato')->nullable();
            $t->dateTime('firmata_il')->nullable()->index();
            $t->timestamps();
        });
        Schema::table('protocollo_regole', fn (Blueprint $t) => $t->string('firma', 12)->nullable());
    }

    public function down(): void
    {
        Schema::table('protocollo_regole', fn (Blueprint $t) => $t->dropColumn('firma'));
        Schema::dropIfExists('protocollo_firme');
    }
};
