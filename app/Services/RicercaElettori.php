<?php

namespace App\Services;

use App\Models\Alunno;
use App\Models\Docente;
use App\Models\Elezioni\Elettore;
use App\Models\Elezioni\Elezione;
use App\Models\Genitore;
use App\Models\User;
use Illuminate\Support\Collection;

/** Trova al seggio chi può votare, in tutti gli elenchi di un'elezione. Ogni persona compare una volta, con una riga per ogni voto che le spetta. */
class RicercaElettori
{
    /** Prima parte della chiave dell'elettore => anagrafica da cui viene. */
    private const FONTI = ['a' => Alunno::class, 'g' => Genitore::class, 'd' => Docente::class, 'u' => User::class];

    public const MASSIMO = 30;

    /** Codice fiscale letto dalla tessera o scritto a mano, anche con lettere al posto dei numeri (omocodia); null se non lo è. */
    public static function fiscale(?string $testo): ?string
    {
        $testo = preg_replace('/[^A-Z0-9]/', '', mb_strtoupper((string) $testo));

        return preg_match('/^[A-Z]{6}[\dLMNP-V]{2}[A-Z][\dLMNP-V]{2}[A-Z][\dLMNP-V]{3}[A-Z]$/', $testo) ? $testo : null;
    }

    /** @return Collection<int, array{nome: string, fiscale: ?string, righe: Collection<int, Elettore>, dubbio: bool}> */
    public function cerca(Elezione $e, string $cognome, string $nome, ?string $fiscale): Collection
    {
        $chiavi = [];
        foreach (self::FONTI as $lettera => $modello) {
            $q = $modello::query();
            if ($fiscale) {
                $uguale = fn ($w) => $w->whereRaw('lower(codice_fiscale) = ?', [mb_strtolower($fiscale)]);
                $q->where(fn ($w) => $lettera === 'u' ? $uguale($w) : $uguale($w)->orWhereHas('user', $uguale));
            } else {
                $q->when($cognome !== '', fn ($w) => $w->where('cognome', 'like', "$cognome%"))->when($nome !== '', fn ($w) => $w->where('nome', 'like', "$nome%"));
            }
            foreach ($q->pluck('id') as $id) {
                $chiavi[] = "$lettera:$id";
            }
        }
        $trovati = Elettore::with(['collegio.classe', 'collegio.elezione'])->whereIn('collegio_id', $e->collegi()->reorder()->select('id'))
            ->where(fn ($w) => $w->whereIn('chiave', $chiavi)->orWhere(fn ($x) => $x->where('aggiunto', true)->where(fn ($y) => $fiscale
                ? $y->where('codice_fiscale', $fiscale)
                : $y->where('nome', 'like', "$cognome%")->when($nome !== '', fn ($z) => $z->where('nome', 'like', "% $nome%")))))
            ->orderBy('nome')->orderBy('collegio_id')->get();
        $codici = $this->codici($trovati);

        // Stesso codice fiscale, stessa persona: per esempio un docente che è anche genitore.
        $persone = $trovati->groupBy(fn ($x) => $codici[$x->chiave] ?? $x->chiave)->map(fn ($righe) => [
            'nome' => $righe->first()->nome, 'fiscale' => $codici[$righe->first()->chiave] ?? null, 'righe' => $righe,
        ])->values();
        $omonimi = $persone->countBy(fn ($p) => mb_strtolower($p['nome']));

        // Senza codice fiscale due schede con lo stesso nome potrebbero essere la stessa persona inserita due volte.
        return $persone->map(fn ($p) => $p + ['dubbio' => $omonimi[mb_strtolower($p['nome'])] > 1
            && $persone->contains(fn ($x) => ! $x['fiscale'] && mb_strtolower($x['nome']) === mb_strtolower($p['nome']))]);
    }

    /** @return array<string, string> chiave dell'elettore => codice fiscale */
    private function codici(Collection $elettori): array
    {
        $codici = $elettori->whereNotNull('codice_fiscale')->mapWithKeys(fn ($x) => [$x->chiave => $x->codice_fiscale])->all();
        foreach (self::FONTI as $lettera => $modello) {
            $id = $elettori->pluck('chiave')->filter(fn ($k) => str_starts_with($k, "$lettera:"))->map(fn ($k) => (int) substr($k, 2))->unique();
            foreach ($id->isEmpty() ? [] : $modello::with($lettera === 'u' ? [] : ['user'])->whereIn('id', $id)->get() as $p) {
                if ($cf = $p->codice_fiscale ?: ($lettera === 'u' ? null : $p->user?->codice_fiscale)) {
                    $codici["$lettera:{$p->id}"] = mb_strtoupper($cf);
                }
            }
        }

        return $codici;
    }
}
