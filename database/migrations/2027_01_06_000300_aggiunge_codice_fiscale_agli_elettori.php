<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Solo per chi è aggiunto a mano: gli altri lo hanno già in anagrafica. */
    public function up(): void
    {
        Schema::table('elezioni_elettori', fn (Blueprint $t) => $t->string('codice_fiscale', 16)->nullable());
    }

    public function down(): void
    {
        Schema::table('elezioni_elettori', fn (Blueprint $t) => $t->dropColumn('codice_fiscale'));
    }
};
