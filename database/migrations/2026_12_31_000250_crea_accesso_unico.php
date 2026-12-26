<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Il registro come punto di accesso per altri servizi: Google Workspace, siti e giornalini della scuola. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->string('account_scuola', 191)->nullable()->unique());
        Schema::create('sso_applicazioni', function (Blueprint $t) {
            $t->id();
            $t->string('nome', 100);
            $t->string('tipo', 10)->default('sito'); // google, sito
            $t->string('client_id', 40)->unique();
            $t->string('segreto', 64);
            $t->json('ritorni');
            $t->json('ruoli');
            $t->boolean('attiva')->default(false);
            $t->timestamps();
        });
        Schema::create('sso_concessioni', function (Blueprint $t) {
            $t->id();
            $t->foreignId('applicazione_id')->constrained('sso_applicazioni')->cascadeOnDelete();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->string('codice', 64)->unique();
            $t->string('token', 64)->nullable()->unique();
            $t->string('ritorno', 500);
            $t->string('ambiti', 200);
            $t->string('nonce', 500)->nullable();
            $t->string('verifica', 128)->nullable();
            $t->timestamp('accesso_il');
            $t->timestamp('scade_il')->index();
            $t->boolean('usato')->default(false);
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sso_concessioni');
        Schema::dropIfExists('sso_applicazioni');
        Schema::table('users', function (Blueprint $t) {
            $t->dropUnique(['account_scuola']);
            $t->dropColumn('account_scuola');
        });
    }
};
