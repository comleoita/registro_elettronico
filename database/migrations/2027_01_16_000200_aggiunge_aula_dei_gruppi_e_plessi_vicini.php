<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('gruppi_classe', function (Blueprint $t) {
            $t->foreignId('aula_id')->nullable()->constrained('aule')->nullOnDelete();
        });
        Schema::table('plessi', function (Blueprint $t) {
            $t->foreignId('stesso_edificio_id')->nullable()->constrained('plessi')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('gruppi_classe', fn (Blueprint $t) => $t->dropConstrainedForeignId('aula_id'));
        Schema::table('plessi', fn (Blueprint $t) => $t->dropConstrainedForeignId('stesso_edificio_id'));
    }
};
