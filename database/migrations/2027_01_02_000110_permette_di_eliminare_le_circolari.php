<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Una circolare pubblicata ed eliminata resta in archivio con il motivo; il suo numero torna libero. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('circolari', function (Blueprint $t) {
            $t->softDeletes();
            $t->unsignedInteger('numero_eliminato')->nullable();
            $t->string('eliminata_motivo', 300)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('circolari', fn (Blueprint $t) => $t->dropColumn(['deleted_at', 'numero_eliminato', 'eliminata_motivo']));
    }
};
