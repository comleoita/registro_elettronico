<?php

use App\Models\Impostazione;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Una sola pagina per la posta: casella ordinaria (peo) e casella certificata (pec), ognuna con arrivo e uscita. */
return new class extends Migration
{
    private const CAMPI = ['attiva', 'host', 'porta', 'protezione', 'utente', 'password', 'cartella', 'ultimo', 'errore', 'letta'];

    public function up(): void
    {
        Schema::create('posta_letti', function (Blueprint $t) {
            $t->id();
            $t->string('casella', 3);
            $t->char('messaggio', 64);
            $t->unique(['casella', 'messaggio']);
        });
        // La casella già collegata passa al suo posto: dal nome del server si capisce se è certificata.
        $prima = Impostazione::where('chiave', 'like', 'protocollo\_imap\_%')->orWhere('chiave', 'like', 'protocollo_imap_%')->pluck('valore', 'chiave');
        $dove = preg_match('/pec|legalmail|cert/i', ($prima['protocollo_imap_host'] ?? '').' '.($prima['protocollo_imap_utente'] ?? '')) ? 'pec' : 'peo';
        foreach (self::CAMPI as $c) {
            if (isset($prima["protocollo_imap_$c"])) {
                Impostazione::scrivi("casella_{$dove}_$c", $prima["protocollo_imap_$c"]);
            }
        }
        Impostazione::whereIn('chiave', $prima->keys())->get()->each->delete();
    }

    public function down(): void
    {
        $dove = Impostazione::whereNotNull('valore')->where('chiave', 'casella_pec_host')->exists() ? 'pec' : 'peo';
        foreach (self::CAMPI as $c) {
            if (($v = Impostazione::where('chiave', "casella_{$dove}_$c")->value('valore')) !== null) {
                Impostazione::scrivi("protocollo_imap_$c", $v);
            }
        }
        Impostazione::where('chiave', 'like', 'casella_pe%')->get()->each->delete();
        Schema::dropIfExists('posta_letti');
    }
};
