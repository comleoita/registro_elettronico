<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Numeri del giornalino da impaginare: pagine e riquadri stanno in "documento".
        Schema::create('minisito_impaginati', function (Blueprint $t) {
            $t->id();
            $t->foreignId('minisito_id')->constrained('minisiti')->cascadeOnDelete();
            $t->string('titolo', 200);
            $t->date('data')->nullable();
            $t->longText('documento');
            $t->unsignedInteger('versione')->default(1);
            $t->foreignId('contenuto_id')->nullable()->constrained('minisito_contenuti')->nullOnDelete();
            $t->timestamp('pubblicato_il')->nullable();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('minisito_impaginati');
    }
};
