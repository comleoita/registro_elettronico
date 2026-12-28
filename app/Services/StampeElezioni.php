<?php

namespace App\Services;

use App\Models\Elezioni\Collegio;
use App\Models\Elezioni\Elezione;
use App\Models\Elezioni\Nomina;
use App\Models\Modello;
use App\Support\Segnaposto;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as DocumentoPdf;
use Illuminate\Support\Collection;
use Illuminate\Support\HtmlString;
use InvalidArgumentException;

/** Testi e PDF delle elezioni: manifesti, verbale e decreti. I testi partono dai modelli modificabili dal dirigente. */
class StampeElezioni
{
    /** @param Elezione|Nomina $di la nomina serve solo per il decreto */
    public function pdf(string $quale, Elezione|Nomina $di, string $formato = 'a3'): DocumentoPdf
    {
        if ($quale === 'decreto') {
            return Pdf::loadView('pdf.elezioni.decreto', ['n' => $di->loadMissing(['collegio.elezione', 'collegio.classe'])])->setPaper('a4');
        }
        $di->load(['annoScolastico', 'collegi.classe', 'collegi.liste.candidati', 'collegi.candidati', 'collegi.nomine.candidato.lista', 'commissione']);
        $dati = ['e' => $di, 'a3' => $formato === 'a3'];

        return match ($quale) {
            'manifesto' => Pdf::loadView('pdf.elezioni.manifesto', $dati + ['testo' => $this->manifesto($di)])->setPaper($formato),
            'eletti' => Pdf::loadView('pdf.elezioni.eletti', $dati + ['testo' => $this->testo('manifesto_eletti', $di, ['ricorsi' => $di->ricorsiFinoAl()?->format('d/m/Y')])])->setPaper($formato),
            'verbale' => Pdf::loadView('pdf.elezioni.verbale', $dati)->setPaper('a4'),
            default => throw new InvalidArgumentException('Documento non previsto.'),
        };
    }

    private function testo(string $modello, Elezione $e, array $valori): string
    {
        return Segnaposto::applica(Modello::scelto($modello, $e->modelli[$modello] ?? null)->testo, $valori + ['titolo' => $e->titolo, 'organo' => $e->organo, 'periodo' => $e->periodo, 'anno_scolastico' => $e->annoScolastico->nome]);
    }

    private static function regolamento(Elezione $e): string
    {
        return $e->regolamento ? 'Il voto con strumenti elettronici è disciplinato da: '.rtrim($e->regolamento, '. ').'.' : '';
    }

    /** Foglio di tagliandi vuoti, per chi non ha una stampante termica. */
    public function tagliandi(Elezione $e, string $formato): DocumentoPdf
    {
        return Pdf::loadView('pdf.elezioni.tagliandi', config("elezioni.fogli.$formato") + ['e' => $e, 'aVoce' => $e->opzioniSeggio()['codice'] === 'voce'])->setPaper($formato);
    }

    public function manifesto(Elezione $e): string
    {
        return $this->testo('manifesto_elezione', $e, $this->valoriManifesto($e));
    }

    private function valoriManifesto(Elezione $e): array
    {
        $chi = $e->collegi->unique('componente')->map(fn ($c) => match ($c->componente) {
            'genitori' => $e->tipo === 'classe' ? 'Votano entrambi i genitori, in ogni classe frequentata da un figlio.' : 'Votano entrambi i genitori, una volta sola anche se hanno più figli nella scuola.',
            'studenti' => $e->tipo === 'classe' ? 'Votano tutti gli studenti, anche minorenni, nella propria classe.' : 'Votano tutti gli studenti, anche minorenni.',
            'docenti' => 'Votano i docenti in servizio, esclusi i supplenti temporanei.',
            'ata' => 'Vota il personale amministrativo, tecnico e ausiliario.',
        });
        $quante = fn ($c) => $c->preferenze === 1 ? 'una sola preferenza' : "al massimo {$c->preferenze} preferenze";
        $diverse = $e->collegi->unique(fn ($c) => $c->componente.$c->preferenze);
        $preferenze = $diverse->unique('preferenze')->count() === 1 ? 'Si può esprimere '.$quante($diverse->first()).'.'
            : 'Si può esprimere: '.$diverse->map(fn ($c) => $c->in_frase.($diverse->where('componente', $c->componente)->count() > 1 ? ' ('.$c->seggi.' posti)' : '').', '.$quante($c))->join('; ').'.';
        $come = match (config("elezioni.tipi.{$e->tipo}.modo")) {
            'tutti' => 'Non ci sono liste: si sceglie tra tutti gli elettori della propria componente nella classe. ',
            'liste' => 'Si sceglie una lista e, se si vuole, i candidati preferiti della stessa lista. ',
            default => 'Si sceglie tra i candidati. ',
        };

        return ['chi_vota' => $chi->join(' '), 'come_si_vota' => config("elezioni.modi.{$e->modo_voto}.manifesto"), 'preferenze' => $come.$preferenze, 'regolamento' => $e->regolamento ? 'considerato quanto previsto da: '.rtrim($e->regolamento, '. ').';' : ''];
    }

    public function decreto(Nomina $n): string
    {
        $c = $n->collegio;
        $e = $c->elezione->loadMissing('annoScolastico');
        $prima = $n->alPostoDi;
        $premessa = match (true) {
            $prima !== null => "considerato che {$prima->nome} non fa più parte dell'organo e che {$n->nome} è tra i non eletti la prima persona che può subentrare;",
            $c->diDiritto() => 'considerato che gli elettori della componente non superano i posti da assegnare e ne fanno parte tutti;',
            isset($c->esito['a_sorte']) => "considerato che {$n->nome} è tra le persone sorteggiate per la componente ".$c->in_frase.';',
            default => "considerato che {$n->nome} risulta tra gli eletti della componente ".$c->in_frase.';',
        };
        $durata = match (true) {
            $prima !== null || $e->suppletiva => 'La nomina vale fino alla normale scadenza dell\'organo.',
            $e->tipo === 'classe' => "La nomina vale per l'anno scolastico {$e->annoScolastico->nome}.",
            $e->tipo === 'istituto' => $c->componente === 'studenti' ? 'Il mandato degli studenti dura un anno.' : 'Il Consiglio di istituto dura in carica tre anni scolastici.',
            $e->tipo === 'consulta' => 'Il mandato dura due anni.',
            default => 'Il mandato dura quanto previsto dal regolamento di istituto.',
        };

        return $this->testo('decreto_elezione', $e, ['nominativo' => $n->nome, 'carica' => $n->carica, 'classe' => $c->classe?->nome, 'premessa' => $premessa, 'durata' => $durata, 'decorrenza' => $n->dal->format('d/m/Y')]);
    }

    public function verbale(Elezione $e): string
    {
        $e->load(['annoScolastico', 'commissione', 'collegi.classe', 'collegi.liste', 'collegi.candidati']);
        [$votanti, $schede, $aventi] = [$e->collegi->sum('votanti'), $e->collegi->sum('schede'), $e->collegi->sum('aventi')];
        $diversi = $e->collegi->reject->coincide();
        $controllo = "Iscritti negli elenchi: $aventi. Hanno votato: $votanti. Schede trovate: $schede. "
            .($diversi->isEmpty() ? 'In ogni elenco il numero delle schede coincide con quello dei votanti.' : 'ATTENZIONE: il numero delle schede non coincide con quello dei votanti in: '.$diversi->map->nome->join(', ').'.');
        $commissione = $e->commissione->isEmpty() ? '' : 'Commissione elettorale: '.$e->commissione->map(fn ($u) => $u->nominativo.' ('.mb_strtolower(config('elezioni.commissione')[$u->pivot->ruolo]).')')->join(', ').'.';

        return $this->testo('verbale_elezione', $e, [
            'data_scrutinio' => $e->scrutinata_il->format('d/m/Y'), 'ora_scrutinio' => $e->scrutinata_il->format('H:i'), 'modo_voto' => config("elezioni.modi.{$e->modo_voto}.verbale"), 'commissione' => $commissione, 'controllo' => $controllo, 'regolamento' => self::regolamento($e),
            'risultati' => new HtmlString($e->collegi->map(fn ($c) => $this->risultati($c))->join('')), 'sorteggi' => new HtmlString($this->sorteggi($e->collegi)), 'osservazioni' => $e->osservazioni ?: 'Nessuna.',
        ]);
    }

    private function risultati(Collegio $c): string
    {
        $h = '<h4>'.e($c->nome).'</h4><p>Posti: '.$c->seggi.'. Elettori: '.$c->aventi.'. Votanti: '.$c->votanti.'. Schede: '.$c->schede;
        $eletti = $c->candidati->where('eletto', true)->sortBy('posizione')->map->nome->join(', ');
        if ($c->diDiritto() || isset($c->esito['a_sorte'])) {
            return $h.'.</p><p>'.($c->diDiritto() ? 'Gli elettori non superano i posti: ne fanno parte tutti, senza votazione (art. 6, c. 8, O.M. 215/1991).' : 'Gli elettori sono uno in più dei posti: si procede per sorteggio (art. 6, c. 9, O.M. 215/1991).').' <strong>Nominati: '.e($eletti).'.</strong></p>';
        }
        if ($c->votiNascosti()) {
            $h .= '.</p><p>I votanti sono meno di '.config('elezioni.minimo_votanti').': per la segretezza del voto non si riporta quanti voti ha avuto ciascuno.';
        } else {
            $h .= " (bianche {$c->bianche}, nulle {$c->nulle})";
            $righe = $c->modo === 'liste'
                ? $c->liste->where('stato', 'ammessa')->map(fn ($l) => '<tr><td>'.e($l->nome).'</td><td>'.$l->voti.'</td><td>'.$l->posti.'</td><td>'.e($c->candidati->where('lista_id', $l->id)->sortBy('posizione')->map(fn ($x) => "{$x->nome} ({$x->voti})")->join(', ')).'</td></tr>')->join('')
                : $c->candidati->where('voti', '>', 0)->sortBy('posizione')->map(fn ($x) => '<tr><td>'.e($x->nome).'</td><td>'.$x->voti.'</td></tr>')->join('');
            $titoli = $c->modo === 'liste' ? '<th>Lista</th><th>Voti di lista</th><th>Posti</th><th>Candidati e preferenze</th>' : '<th>Nome</th><th>Voti</th>';
            $h .= '.</p>'.($righe ? "<table><thead><tr>$titoli</tr></thead><tbody>$righe</tbody></table>" : '');
            if ($passi = $c->esito['passi'] ?? []) {
                $nomi = $c->liste->mapWithKeys(fn ($l) => [$l->id => $l->romano]);
                $h .= '<p>Quozienti in ordine: '.collect($passi)->map(fn ($p, $i) => ($i + 1)."° posto alla lista {$nomi[$p['lista']]} ({$p['cifra']} : {$p['divisore']} = ".number_format($p['cifra'] / $p['divisore'], 2, ',', '').')')->join('; ').'.</p>';
            }
            $h .= '<p>';
        }
        $liberi = $c->seggi - $c->candidati->where('eletto', true)->count();

        return $h.' <strong>'.($eletti ? 'Eletti: '.e($eletti).'.' : 'Nessun eletto.').'</strong>'.($liberi > 0 ? ($liberi === 1 ? ' Un posto resta scoperto.' : " $liberi posti restano scoperti.") : '').'</p>';
    }

    private function sorteggi(Collection $collegi): string
    {
        $righe = $collegi->flatMap(function ($c) {
            $nomi = $c->candidati->keyBy('id');
            $persone = collect($c->esito['sorteggi'] ?? [])->where('decisivo', true)->map(fn ($s) => $c->nome.', '.($s['voti'] ? "parità a {$s['voti']} voti" : (isset($c->esito['a_sorte']) ? 'elettori uno in più dei posti' : 'parità di voti')).'. Ordine estratto: '.collect($s['ordine'])->map(fn ($id) => $nomi[$id]->nome)->join(', ').'.');
            $liste = $c->liste->keyBy('id');
            $seggi = collect($c->esito['passi'] ?? [])->filter(fn ($p) => $p['sorteggio'])->map(fn ($p) => $c->nome.', parità tra le liste '.collect($p['sorteggio'])->map(fn ($id) => $liste[$id]->romano)->join(', ')." per un posto: estratta la lista {$liste[$p['lista']]->romano}.");

            return $persone->concat($seggi);
        });
        $altri = $collegi->contains(fn ($c) => collect($c->esito['sorteggi'] ?? [])->contains('decisivo', false));

        return ($righe->isEmpty() ? '<p>Nessun posto è stato assegnato per sorteggio.</p>' : '<ul>'.$righe->map(fn ($r) => '<li>'.e($r).'</li>')->join('').'</ul>').($altri ? '<p>Tra le altre persone alla pari il registro ha estratto a sorte solo l\'ordine per eventuali subentri.</p>' : '');
    }
}
