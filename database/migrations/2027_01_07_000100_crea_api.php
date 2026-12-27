<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** API per l'app: dispositivi collegati e token, di cui si conserva solo l'impronta. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('api_dispositivi', function (Blueprint $t) {
            $t->id();
            $t->foreignId('applicazione_id')->constrained('sso_applicazioni')->cascadeOnDelete();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->string('nome', 100);
            $t->string('ip', 45)->nullable();
            $t->string('metodo', 20);
            $t->string('versione', 64); // Impronta della password: se cambia, il dispositivo si scollega.
            $t->timestamp('ultimo_uso')->nullable();
            $t->timestamp('scade_il')->nullable()->index();
            $t->timestamp('revocato_il')->nullable()->index();
            $t->string('motivo')->nullable();
            $t->string('spinta_piattaforma', 10)->nullable();
            $t->text('spinta_token')->nullable();
            $t->timestamps();
        });
        Schema::create('api_token', function (Blueprint $t) {
            $t->id();
            $t->foreignId('dispositivo_id')->constrained('api_dispositivi')->cascadeOnDelete();
            $t->string('tipo', 10); // accesso, rinnovo
            $t->string('impronta', 64)->unique();
            $t->timestamp('scade_il')->nullable()->index();
            $t->timestamp('usato_il')->nullable();
            $t->timestamp('created_at')->nullable();
        });
        Schema::table('sso_concessioni', function (Blueprint $t) {
            $t->string('metodo', 20)->nullable();
            $t->string('versione', 64)->nullable();
            $t->unsignedBigInteger('dispositivo_id')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('sso_concessioni', fn (Blueprint $t) => $t->dropColumn(['metodo', 'versione', 'dispositivo_id']));
        Schema::dropIfExists('api_token');
        Schema::dropIfExists('api_dispositivi');
    }
};
