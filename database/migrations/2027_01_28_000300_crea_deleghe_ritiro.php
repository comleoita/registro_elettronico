<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Persone delegate a ritirare gli alunni della primaria e della secondaria di I grado. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('deleghe_ritiro', function (Blueprint $t) {
            $t->id();
            $t->foreignId('alunno_id')->constrained('alunni')->cascadeOnDelete();
            $t->string('nominativo', 120);
            $t->string('legame', 60);
            // Documento e telefono sono cifrati.
            $t->text('documento');
            $t->text('telefono')->nullable();
            $t->date('dal');
            $t->date('al');
            $t->string('stato', 12)->default('attesa');
            $t->string('motivo', 300)->nullable();
            $t->foreignId('chiesta_da')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('decisa_da')->nullable()->constrained('users')->nullOnDelete();
            $t->dateTime('decisa_il')->nullable();
            $t->timestamps();
            $t->index(['alunno_id', 'stato']);
        });
        Schema::table('alunni', fn (Blueprint $t) => $t->text('avviso_ritiro')->nullable());
    }

    public function down(): void
    {
        Schema::table('alunni', fn (Blueprint $t) => $t->dropColumn('avviso_ritiro'));
        Schema::dropIfExists('deleghe_ritiro');
    }
};
