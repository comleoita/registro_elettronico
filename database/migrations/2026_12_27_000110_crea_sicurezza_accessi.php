<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->timestamp('email_verificata_il')->nullable();
            $t->index('email');
            $t->index('codice_fiscale');
        });

        Schema::create('due_fattori', function (Blueprint $t) {
            $t->foreignId('user_id')->primary()->constrained('users')->cascadeOnDelete();
            $t->text('segreto');
            $t->text('recupero')->nullable();
            $t->unsignedBigInteger('ultimo_passo')->nullable();
            $t->timestamp('attivo_il')->nullable();
        });

        // Dei codici inviati agli utenti si conserva solo l'impronta.
        Schema::create('codici_monouso', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->string('tipo', 20);
            $t->char('impronta', 64)->unique();
            $t->string('dato')->nullable();
            $t->timestamp('scade_il');
            $t->timestamp('usato_il')->nullable();
        });

        Schema::create('identita_esterne', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->string('fornitore', 20);
            $t->string('soggetto');
            $t->timestamp('created_at')->nullable();
            $t->unique(['fornitore', 'soggetto']);
            $t->unique(['user_id', 'fornitore']);
        });
    }

    public function down(): void
    {
        foreach (['identita_esterne', 'codici_monouso', 'due_fattori'] as $t) {
            Schema::dropIfExists($t);
        }
        Schema::table('users', function (Blueprint $t) {
            $t->dropIndex(['email']);
            $t->dropIndex(['codice_fiscale']);
            $t->dropColumn('email_verificata_il');
        });
    }
};
