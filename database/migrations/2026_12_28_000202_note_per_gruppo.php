<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Annotazione senza alunno: riguarda tutta la classe o, se indicato, il solo gruppo.
        Schema::table('note', fn (Blueprint $t) => $t->foreignId('gruppo_id')->nullable()->constrained('gruppi_classe')->nullOnDelete());
    }

    public function down(): void
    {
        Schema::table('note', fn (Blueprint $t) => $t->dropConstrainedForeignId('gruppo_id'));
    }
};
