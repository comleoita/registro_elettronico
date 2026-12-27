<?php

use App\Models\Modello;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('incarichi', function (Blueprint $t) {
            $t->string('titolo', 150)->nullable();
            $t->longText('decreto')->nullable();
            $t->timestamp('decreto_il')->nullable();
            $t->timestamp('inviato_il')->nullable();
            $t->foreignId('nomina_id')->nullable()->constrained('elezioni_nomine')->nullOnDelete();
        });
        Modello::installa(['decreto_incarico']);
        // Gli incarichi nati da un'elezione si collegano al decreto che hanno già.
        foreach (DB::table('elezioni_nomine')->join('elezioni_collegi', 'elezioni_collegi.id', '=', 'elezioni_nomine.collegio_id')->whereNotNull('elezioni_nomine.user_id')->orderBy('elezioni_nomine.id')->get(['elezioni_nomine.id', 'elezioni_nomine.user_id', 'elezioni_nomine.dal', 'elezioni_collegi.classe_id']) as $n) {
            DB::table('incarichi')->where('user_id', $n->user_id)->where('classe_id', $n->classe_id)->where('dal', $n->dal)->where('note', 'like', 'Elezioni del%')->whereNull('nomina_id')->update(['nomina_id' => $n->id]);
        }
    }

    public function down(): void
    {
        DB::table('modelli')->where('tipo', 'decreto_incarico')->delete();
        Schema::table('incarichi', function (Blueprint $t) {
            $t->dropConstrainedForeignId('nomina_id');
            $t->dropColumn(['titolo', 'decreto', 'decreto_il', 'inviato_il']);
        });
    }
};
