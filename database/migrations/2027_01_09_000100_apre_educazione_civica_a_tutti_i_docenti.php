<?php

use App\Services\EducazioneCivica;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('scrutini', fn (Blueprint $t) => $t->boolean('civica_discussa')->default(false));
        Schema::table('scrutinio_esiti', fn (Blueprint $t) => $t->json('criteri_credito')->nullable());
        EducazioneCivica::allineaTutte();
    }

    public function down(): void
    {
        Schema::table('scrutini', fn (Blueprint $t) => $t->dropColumn('civica_discussa'));
        Schema::table('scrutinio_esiti', fn (Blueprint $t) => $t->dropColumn('criteri_credito'));
    }
};
