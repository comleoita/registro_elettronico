<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $chiave = match (config('firma-tessera.chiavi')) {
            'uuid' => 'uuidMorphs', 'ulid' => 'ulidMorphs', default => 'numericMorphs'
        };
        $facoltativa = 'nullable'.ucfirst($chiave);

        Schema::create(config('firma-tessera.tabelle.documenti'), function (Blueprint $t) use ($facoltativa) {
            $t->id();
            $t->{$facoltativa}('modello');
            $t->string('nome', 200);
            $t->string('titolo', 300);
            $t->string('dettaglio', 200)->nullable();
            $t->string('motivo', 200)->nullable();
            // Il documento com'era prima di qualsiasi firma.
            $t->string('percorso', 200);
            $t->string('sha256', 64);
            $t->timestamps();
        });

        Schema::create(config('firma-tessera.tabelle.firme'), function (Blueprint $t) use ($chiave, $facoltativa) {
            $t->id();
            $t->foreignId('documento_id')->constrained(config('firma-tessera.tabelle.documenti'))->cascadeOnDelete();
            $t->{$chiave}('firmatario');
            $t->{$facoltativa}('richiedente');
            $t->string('stato', 12)->default('da_firmare')->index();
            $t->string('nota', 300)->nullable();
            $t->unsignedInteger('ordine')->nullable(); // 1 per la prima firma messa sul documento
            $t->string('formato', 5)->nullable(); // pades, cades
            $t->string('modo', 10)->nullable(); // tessera, file
            $t->string('nome', 200)->nullable();
            $t->string('percorso', 200)->nullable();
            $t->string('sha256', 64)->nullable();
            $t->unsignedInteger('dimensione')->nullable();
            $t->json('certificato')->nullable();
            $t->dateTime('firmata_il')->nullable();
            $t->timestamps();
            $t->unique(['documento_id', 'ordine']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(config('firma-tessera.tabelle.firme'));
        Schema::dropIfExists(config('firma-tessera.tabelle.documenti'));
    }
};
