<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Annotazione per i soli colleghi: le famiglie non la vedono.
        Schema::table('note', fn (Blueprint $t) => $t->boolean('solo_docenti')->default(false));
        // Materiale legato a una lezione firmata; se la firma si annulla, il materiale resta.
        Schema::table('materiali', fn (Blueprint $t) => $t->foreignId('lezione_id')->nullable()->constrained('lezioni')->nullOnDelete());
    }

    public function down(): void
    {
        Schema::table('materiali', fn (Blueprint $t) => $t->dropConstrainedForeignId('lezione_id'));
        Schema::table('note', fn (Blueprint $t) => $t->dropColumn('solo_docenti'));
    }
};
