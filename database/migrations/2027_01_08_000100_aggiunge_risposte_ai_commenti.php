<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('corso_commenti', function (Blueprint $t) {
            $t->foreignId('risposta_a')->nullable()->constrained('corso_commenti')->cascadeOnDelete();
            $t->json('menzioni')->nullable(); // nomi citati con la chiocciola, com'erano quando si è scritto
            $t->timestamp('eliminato_il')->nullable(); // resta il posto, perché sotto ci sono risposte di altri
        });
    }

    public function down(): void
    {
        Schema::table('corso_commenti', function (Blueprint $t) {
            $t->dropConstrainedForeignId('risposta_a');
            $t->dropColumn(['menzioni', 'eliminato_il']);
        });
    }
};
