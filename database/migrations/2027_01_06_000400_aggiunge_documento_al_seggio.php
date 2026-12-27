<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('elezioni', fn (Blueprint $t) => $t->boolean('chiede_documento')->default(false));
        Schema::table('elezioni_elettori', function (Blueprint $t) {
            $t->string('documento_tipo', 20)->nullable();
            $t->string('documento_altro', 100)->nullable();
            $t->text('documento_numero')->nullable(); // cifrato
        });
    }

    public function down(): void
    {
        Schema::table('elezioni', fn (Blueprint $t) => $t->dropColumn('chiede_documento'));
        Schema::table('elezioni_elettori', fn (Blueprint $t) => $t->dropColumn(['documento_tipo', 'documento_altro', 'documento_numero']));
    }
};
