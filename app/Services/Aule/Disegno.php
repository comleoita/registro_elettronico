<?php

namespace App\Services\Aule;

use App\Models\Aula;
use App\Models\Aule\Piano;
use App\Models\Aule\Spazio;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Legge e salva il disegno di un piano. */
class Disegno
{
    /** @return list<array<string, mixed>> */
    public function spazi(Piano $p): array
    {
        return $p->spazi->map(fn ($s) => ['id' => $s->id, 'tipo' => $s->tipo, 'nome' => $s->aula?->nome ?? $s->nome ?? '', 'aula' => $s->aula_id, 'punti' => $s->punti, 'porte' => $s->porte ?? []])->all();
    }

    /**
     * Salva tutto il piano in una volta. Chi ha aperto una versione vecchia non cancella il lavoro degli altri.
     *
     * @param  array{versione: mixed, spazi: mixed}  $dati
     */
    public function salva(Piano $piano, array $dati): Piano
    {
        $v = Validator::make($dati, [
            'versione' => 'required|integer', 'spazi' => 'present|array|max:400', 'spazi.*.id' => 'nullable|integer', 'spazi.*.tipo' => ['required', Rule::in(array_keys(Spazio::TIPI))], 'spazi.*.nome' => 'nullable|string|max:60',
            'spazi.*.aula' => ['nullable', fn ($a, $x, $errore) => $x === 'nuova' || ctype_digit((string) $x) || $errore('Aula non valida.')],
            'spazi.*.punti' => 'required|array|min:3|max:200', 'spazi.*.punti.*' => 'required|array|size:2', 'spazi.*.punti.*.*' => 'required|numeric|between:-2000,2000',
            'spazi.*.porte' => 'nullable|array|max:12', 'spazi.*.porte.*.x' => 'required|numeric|between:-2000,2000', 'spazi.*.porte.*.y' => 'required|numeric|between:-2000,2000', 'spazi.*.porte.*.l' => 'required|numeric|between:0.5,6', 'spazi.*.porte.*.esodo' => 'nullable|boolean',
        ])->validate();

        return DB::transaction(function () use ($piano, $v) {
            $piano = Piano::whereKey($piano->id)->lockForUpdate()->firstOrFail();
            if ($piano->versione !== (int) $v['versione']) {
                throw ValidationException::withMessages(['versione' => 'Nel frattempo un\'altra persona ha salvato questo piano. Ricarica la pagina per vedere le sue modifiche.']);
            }
            $esistenti = $piano->spazi()->get()->keyBy('id');
            // I legami si sciolgono e si rifanno: due spazi possono essersi scambiati l'aula.
            $piano->spazi()->update(['aula_id' => null]);
            $tenuti = $usate = [];
            foreach (array_values($v['spazi']) as $i => $s) {
                $punti = array_map(fn ($p) => [round((float) $p[0], 2), round((float) $p[1], 2)], array_values(array_map(array_values(...), $s['punti'])));
                if (Geometria::area($punti) < 0.1) {
                    continue;
                }
                $spazio = $esistenti[$s['id'] ?? 0] ?? new Spazio(['piano_id' => $piano->id]);
                $aula = Spazio::TIPI[$s['tipo']][1] ? $this->aula($s, $piano, $usate) : null;
                $spazio->forceFill(['tipo' => $s['tipo'], 'nome' => trim((string) ($s['nome'] ?? '')) ?: null, 'aula_id' => $aula?->id, 'punti' => $punti, 'ordine' => $i,
                    'porte' => array_map(fn ($p) => ['x' => round((float) $p['x'], 2), 'y' => round((float) $p['y'], 2), 'l' => round((float) $p['l'], 2), 'esodo' => (bool) ($p['esodo'] ?? false)], array_values($s['porte'] ?? []))]);
                // L'id è già stato sciolto nel database: il modello non lo sa e va scritto comunque.
                $spazio->exists ? Spazio::whereKey($spazio->id)->update(['aula_id' => $aula?->id]) : null;
                $spazio->save();
                $tenuti[] = $spazio->id;
            }
            $piano->spazi()->whereNotIn('id', $tenuti)->delete();
            $piano->update(['versione' => $piano->versione + 1]);

            return $piano->load('spazi.aula');
        });
    }

    /** Aula scelta per uno spazio, o quella nuova creata con il nome scritto. @param array<int, true> $usate */
    private function aula(array $s, Piano $piano, array &$usate): ?Aula
    {
        if (empty($s['aula'])) {
            return null;
        }
        $sede = $piano->edificio->sede;
        if ($s['aula'] === 'nuova') {
            $nome = trim((string) ($s['nome'] ?? ''));
            if ($nome === '') {
                throw ValidationException::withMessages(['aula' => 'Per aggiungere un\'aula all\'elenco scrivi il nome dello spazio.']);
            }
            $aula = Aula::firstWhere('nome', $nome) ?? Aula::create(['nome' => $nome, 'tipo' => $s['tipo'], 'sede' => $sede, 'classi_insieme' => 1]);
        } else {
            $aula = Aula::find($s['aula']) ?? throw ValidationException::withMessages(['aula' => 'Un\'aula scelta non esiste più.']);
        }
        $altrove = Spazio::with('piano.edificio')->where('aula_id', $aula->id)->where('piano_id', '!=', $piano->id)->first();
        if (isset($usate[$aula->id]) || $altrove) {
            throw ValidationException::withMessages(['aula' => "{$aula->nome} è già disegnata".($altrove ? " in {$altrove->piano->edificio->nome}, {$altrove->piano->nome}" : ' in questo piano').'.']);
        }
        if ($sede && $aula->sede && $aula->sede !== $sede) {
            throw ValidationException::withMessages(['aula' => "{$aula->nome} è del plesso {$aula->sede}, questo edificio è di $sede."]);
        }
        if ($sede && ! $aula->sede) {
            $aula->update(['sede' => $sede]);
        }
        $usate[$aula->id] = true;

        return $aula;
    }
}
