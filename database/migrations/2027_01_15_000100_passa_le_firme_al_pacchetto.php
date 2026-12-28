<?php

use App\Models\Protocollo\Documento;
use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Le firme digitali passano alle tabelle del pacchetto firma-tessera. I file restano dove sono, nell'archivio del protocollo. */
return new class extends Migration
{
    public function up(): void
    {
        [$documento, $utente] = [(new Documento)->getMorphClass(), (new User)->getMorphClass()];
        DB::transaction(function () use ($documento, $utente) {
            foreach (DB::table('protocollo_firme')->orderBy('id')->get()->groupBy('documento_id') as $id => $firme) {
                $d = DB::table('protocollo_documenti')->find($id);
                $r = DB::table('protocollo_registrazioni')->find($d->registrazione_id);
                $progressivo = str_pad((string) $r->numero, 7, '0', STR_PAD_LEFT);
                $numero = "$progressivo/{$r->anno}";
                $date = ['created_at' => $firme[0]->created_at, 'updated_at' => $firme[0]->updated_at];
                $copia = DB::table('firma_tessera_documenti')->insertGetId([
                    'modello_type' => $documento, 'modello_id' => $id, 'nome' => mb_substr("prot-$progressivo-{$r->anno}-{$d->nome}", -200), 'titolo' => mb_substr($r->oggetto, 0, 300),
                    'dettaglio' => "Protocollo $numero del ".date('d/m/Y', strtotime($r->registrata_il)), 'motivo' => "Protocollo $numero",
                    'percorso' => $firme[0]->base_percorso, 'sha256' => $firme[0]->base_sha256,
                ] + $date);
                // Ogni versione firmata contiene le precedenti: la più piccola è la prima.
                $ordine = $firme->where('stato', 'firmata')->sortBy([['dimensione', 'asc'], ['id', 'asc']])->pluck('id')->flip();
                foreach ($firme as $f) {
                    DB::table('firma_tessera_firme')->insert([
                        'documento_id' => $copia, 'firmatario_type' => $utente, 'firmatario_id' => $f->user_id, 'richiedente_type' => $f->richiesta_da ? $utente : null, 'richiedente_id' => $f->richiesta_da,
                        'ordine' => $ordine->has($f->id) ? $ordine[$f->id] + 1 : null,
                    ] + collect((array) $f)->only(['stato', 'nota', 'formato', 'modo', 'nome', 'percorso', 'sha256', 'dimensione', 'certificato', 'firmata_il', 'created_at', 'updated_at'])->all());
                }
            }
        });
        Schema::drop('protocollo_firme');
    }

    public function down(): void
    {
        throw new LogicException('Le firme digitali sono già nelle tabelle nuove: per tornare indietro serve la copia del database.');
    }
};
