<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/** Carica gli indirizzi di studio ministeriali. Quelli modificati dalla scuola non vengono toccati. */
class CaricaIndirizzi
{
    public function esegui(): int
    {
        $quadri = collect($this->leggi('quadri_orari.csv'))->groupBy('indirizzo');
        $n = 0;
        DB::transaction(function () use ($quadri, &$n) {
            foreach ($this->leggi('indirizzi.csv') as $r) {
                $r = array_map(fn ($v) => $v === '' ? null : $v, $r);
                $attuale = DB::table('indirizzi')->where('codice', $r['codice'])->first();
                if ($attuale?->personalizzato) {
                    continue;
                }
                DB::table('indirizzi')->updateOrInsert(['codice' => $r['codice']], $r + ['updated_at' => now(), 'created_at' => $attuale->created_at ?? now()]);
                $id = $attuale->id ?? DB::table('indirizzi')->where('codice', $r['codice'])->value('id');
                DB::table('quadri_orari')->where('indirizzo_id', $id)->delete();
                DB::table('quadri_orari')->insert($quadri[$r['codice']]->values()->map(fn ($q, $k) => ['indirizzo_id' => $id, 'posizione' => $k + 1] + array_diff_key($q, ['indirizzo' => 1]))->all());
                $n++;
            }
        });

        return $n;
    }

    private function leggi(string $file): array
    {
        $f = fopen(database_path("dati/$file"), 'r');
        $campi = fgetcsv($f, 0, ';', '"', '');
        $righe = [];
        while ($r = fgetcsv($f, 0, ';', '"', '')) {
            $righe[] = array_combine($campi, $r);
        }
        fclose($f);

        return $righe;
    }
}
