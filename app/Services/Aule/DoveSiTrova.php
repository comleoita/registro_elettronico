<?php

namespace App\Services\Aule;

use App\Models\Aula;
use App\Models\Aule\Edificio;
use App\Models\Aule\Piano;
use App\Models\Aule\Spazio;
use App\Models\Incontro;
use App\Models\Sito\Contenuto;
use App\Models\User;
use App\Services\Sito;
use Illuminate\Support\Collection;

/**
 * Che cosa può vedere chi cerca un'aula.
 *
 * Agli esterni arrivano solo le aule rese pubbliche una per una, con muri, corridoi, scale e servizi senza nome. Uffici, locali
 * tecnici, aule nascoste e classi non lasciano il server. I locali tecnici li vede solo il personale.
 */
class DoveSiTrova
{
    public function __construct(private Sito $sito) {}

    /** Gli esterni possono cercare qualcosa? */
    public function pubblico(): bool
    {
        return $this->sito->mostra('aule') && Aula::where('attiva', true)->where('pubblica', true)->exists();
    }

    /** @return Collection<int, Aula> in ordine di nome, "Aula 2" prima di "Aula 10" */
    public function aule(?User $u, string $cerca = ''): Collection
    {
        $parole = array_filter(preg_split('/\s+/u', mb_strtolower($cerca)));

        return Aula::where('attiva', true)->when(! $u, fn ($q) => $q->where('pubblica', true))->with(['spazio.piano.edificio', 'spazio.piano.spazi'])
            ->when($u?->personale(), fn ($q) => $q->with(['classi' => fn ($c) => $c->correnti()]))->get()
            ->filter(function (Aula $a) use ($parole, $u) {
                $testo = mb_strtolower(implode(' ', [$a->nome, etichetta('tipi_aula', $a->tipo), $a->sede, $a->spazio?->piano->nome, $a->spazio?->piano->edificio->nome, ...($u?->personale() ? $a->classi->pluck('nome') : [])]));

                return collect($parole)->every(fn ($p) => str_contains($testo, $p));
            })->sort(fn ($a, $b) => strnatcasecmp($a->nome, $b->nome))->values();
    }

    /** Piani con almeno uno spazio da mostrare a chi guarda. @return Collection<int, Piano> */
    public function piani(?User $u): Collection
    {
        return Edificio::with(['piani.edificio', 'piani.spazi.aula'])->orderBy('nome')->get()->flatMap->piani->filter(fn ($p) => $u ? $p->spazi->isNotEmpty() : $p->spazi->contains(fn ($s) => $s->aula?->attiva && $s->aula->pubblica))->values();
    }

    /** @return Collection<int, Spazio> */
    public function spazi(Piano $p, ?User $u): Collection
    {
        return $p->spazi->filter(fn (Spazio $s) => match (true) {
            $s->tipo === 'tecnico' => (bool) $u?->personale(),
            $u !== null => true,
            $s->aula !== null => $s->aula->attiva && $s->aula->pubblica,
            default => in_array($s->tipo, Spazio::comuni(), true),
        })->values();
    }

    /** Nome da scrivere: agli esterni solo quello delle aule pubbliche. */
    public function nome(Spazio $s, ?User $u): ?string
    {
        return match (true) {
            $s->tipo === 'perimetro' => null,
            $s->aula !== null => $s->aula->nome,
            $u !== null => $s->etichetta,
            default => ['scala' => 'Scala', 'ascensore' => 'Ascensore', 'servizi' => 'Servizi'][$s->tipo] ?? null,
        };
    }

    /** Come arrivarci, a parole: serve a chi non vede la pianta. @return list<string> */
    public function indicazioni(Aula $a, ?User $u): array
    {
        $s = $a->spazio;
        if (! $s) {
            return [];
        }
        $altri = $this->spazi($s->piano, $u)->where('id', '!=', $s->id);
        $c = Geometria::etichetta($s->punti);
        $vicino = fn (Collection $x) => $x->map(fn ($v) => [$v, Geometria::distanza($c, Geometria::etichetta($v->punti))])->sortBy(1)->first();
        $r = [];
        foreach (['scala' => 'La scala più vicina', 'ascensore' => 'L\'ascensore più vicino'] as $tipo => $nome) {
            if ($v = $vicino($altri->where('tipo', $tipo))) {
                $r[] = "$nome è a circa ".max(1, (int) round($v[1])).' metri';
            }
        }
        // Le aule con un muro in comune o quasi.
        $accanto = $altri->whereNotNull('aula_id')->filter(fn ($v) => collect($v->punti)->contains(fn ($p) => Geometria::lato($p, $s->punti)[2] < 0.6) || collect($s->punti)->contains(fn ($p) => Geometria::lato($p, $v->punti)[2] < 0.6))->map(fn ($v) => $v->aula->nome)->sort(SORT_NATURAL)->take(3);
        if ($accanto->isNotEmpty()) {
            $r[] = 'Accanto a '.$accanto->join(', ', ' e ');
        }

        return $r;
    }

    /** Prossimi eventi nell'aula: solo quelli che il sito mostra già a tutti. @return Collection<int, array{titolo: string, quando: string, url: string}> */
    public function eventi(Aula $a): Collection
    {
        if (! $this->sito->attivo()) {
            return collect();
        }
        $luogo = $this->luogo($a)?->id;
        $sito = $luogo ? Contenuto::visibili(null)->where('tipo', 'evento')->where(fn ($q) => $q->where('fine', '>=', now())->orWhere(fn ($w) => $w->whereNull('fine')->where('inizio', '>=', today())))->orderBy('inizio')->get()
            ->filter(fn ($c) => (int) $c->dato('luogo') === $luogo)->map(fn ($c) => ['titolo' => $c->titolo, 'quando' => $c->periodo, 'url' => $c->url, 'ordine' => $c->inizio->format('Y-m-d H:i')]) : collect();
        $attivita = Incontro::where('aula_id', $a->id)->where('data', '>=', today()->format('Y-m-d'))->whereIn('attivita_id', $this->sito->attivita()->reorder()->select('id'))->with('attivita')->orderBy('data')->orderBy('inizio')->limit(20)->get()
            ->map(fn ($i) => ['titolo' => $i->attivita->titolo, 'quando' => $i->data->locale('it')->translatedFormat('j F Y').' dalle '.substr($i->inizio, 0, 5).' alle '.substr($i->fine, 0, 5), 'url' => route('sito.attivita', $i->attivita), 'ordine' => $i->data->format('Y-m-d').' '.$i->inizio]);

        return $sito->toBase()->concat($attivita)->sortBy('ordine')->take(5)->values();
    }

    /** Luogo del sito scelto dalla scuola, oppure quello con lo stesso nome. */
    private function luogo(Aula $a): ?Contenuto
    {
        return $a->luogo_id ? $a->luogo : Contenuto::where('tipo', 'luogo')->where('titolo', $a->nome)->first();
    }
}
