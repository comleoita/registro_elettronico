<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('circolari', function (Blueprint $t) {
            $t->timestamp('firma_richiesta_il')->nullable();
            $t->string('firma_rifiutata', 300)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('circolari', fn (Blueprint $t) => $t->dropColumn(['firma_richiesta_il', 'firma_rifiutata']));
    }
};
