<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lampschool_importazioni', function (Blueprint $t) {
            $t->id();
            $t->string('stato', 12)->default('scelte');
            $t->string('origine', 150);
            $t->string('nome_anno', 9);
            $t->date('fino')->nullable();
            $t->json('analisi');
            $t->json('scelte')->nullable();
            $t->json('risultato')->nullable();
            $t->string('copia')->nullable();
            $t->text('messaggio')->nullable();
            $t->foreignId('autore_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lampschool_importazioni');
    }
};
