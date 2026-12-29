<?php

namespace App\Services\Erasmus;

use App\Models\Erasmus\Atto;
use App\Models\Erasmus\Avviso;
use App\Models\Erasmus\Mobilita;
use App\Models\Erasmus\Partecipante;
use App\Models\Modello;
use App\Services\Protocollo;
use App\Support\Segnaposto;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;

/** Accordi, programmi, attestati e avvisi preparati dai modelli della scuola. */
class Atti
{
    public function __construct(private Protocollo $protocollo) {}

    /** Prepara il testo, oppure lo rifà se non è ancora emesso. */
    public function prepara(Partecipante|Mobilita $di, string $tipo, ?int $modello = null): Atto
    {
        return DB::transaction(function () use ($di, $tipo, $modello) {
            $a = $di->atti()->where('tipo', $tipo)->lockForUpdate()->first() ?? $di->atti()->make(['tipo' => $tipo, 'codice' => $this->codice()]);
            abort_if($a->emesso_il, 422, 'Il documento è già emesso: per cambiarlo va prima riaperto.');
            $a->fill(['modello_id' => $modello, 'autore_id' => auth()->id()]);
            $a->testo = Segnaposto::applica(Modello::scelto(Atto::TIPI[$tipo][1], $modello)->testo, ['numero' => $a->codice] + ($di instanceof Partecipante ? $this->persona($di) : $this->gruppo($di)));
            $a->save();

            return $a;
        });
    }

    public function emetti(Atto $a): void
    {
        abort_if($a->emesso_il, 422, 'Il documento è già emesso.');
        if (in_array($a->tipo, ['attestato', 'risultati'], true) && $a->mobilitaDi()->al->isFuture()) {
            throw ValidationException::withMessages(['testo' => 'Attesta attività già svolte: si emette dopo l\'ultimo giorno.']);
        }
        $a->update(['emesso_il' => now()]);
        $this->protocollo->evento('atto_erasmus', $a);
    }

    private function codice(): string
    {
        $prefisso = 'ERA-'.now()->year.'-';
        $ultimo = Atto::where('codice', 'like', "$prefisso%")->lockForUpdate()->max('codice');

        return $prefisso.str_pad((string) ((int) substr((string) $ultimo, -4) + 1), 4, '0', STR_PAD_LEFT);
    }

    /** Un testo su più righe diventa paragrafi. */
    private static function righe(?string $t): HtmlString
    {
        return new HtmlString(collect(preg_split('/\R/', trim((string) $t)))->filter()->map(fn ($r) => '<p>'.e($r).'</p>')->join('') ?: '<p>-</p>');
    }

    /** @param iterable<string> $voci */
    private static function elenco(iterable $voci): HtmlString
    {
        $v = collect($voci);

        return new HtmlString($v->isEmpty() ? '<p>-</p>' : '<ul>'.$v->map(fn ($x) => '<li>'.e($x).'</li>')->join('').'</ul>');
    }

    /** @param array<string, ?string> $righe */
    private static function tabella(array $righe): HtmlString
    {
        return new HtmlString('<table><tbody>'.collect($righe)->filter()->map(fn ($v, $k) => '<tr><th>'.e($k).'</th><td>'.e($v).'</td></tr>')->join('').'</tbody></table>');
    }

    private function comuni(Mobilita $m): array
    {
        $m->loadMissing(['progetto.referente', 'partner']);
        $p = $m->progetto;

        return [
            'progetto' => $p->titolo, 'codice_progetto' => $p->codice ?? '-', 'cup' => $p->cup ?? '-', 'mobilita' => $m->titolo, 'tipo' => Mobilita::TIPI[$m->tipo][0], 'dal' => $m->dal->format('d/m/Y'), 'al' => $m->al->format('d/m/Y'),
            'luogo' => $m->dove, 'ospitante' => $m->partner?->nome ?? '-', 'referente' => $p->referente?->nominativo ?? '-', 'obiettivi' => self::righe($m->obiettivi ?? $p->obiettivi),
        ];
    }

    private function persona(Partecipante $p): array
    {
        $p->loadMissing(['alunno.iscrizioneCorrente.classe', 'user', 'tutor']);
        $m = $p->mobilita;
        $a = $p->alunno;
        $nascita = $a?->data_nascita ? trim(($a->luogo_nascita ? $a->luogo_nascita.', ' : '').$a->data_nascita->format('d/m/Y')) : null;

        return $this->comuni($m) + [
            'nominativo' => $p->nominativo, 'nascita' => $nascita ?? '-', 'classe' => $a?->classe?->nome ?? '-', 'ruolo' => $a ? 'studente' : ($p->ruolo === 'accompagnatore' ? 'accompagnatore' : ($p->ente ?: ($p->user?->ruolo->etichetta() ?? 'partecipante'))),
            'dati' => self::tabella(['Partecipante' => $p->nominativo, 'Nascita' => $nascita, 'Classe' => $a?->classe?->nome, 'Attività' => Mobilita::TIPI[$m->tipo][0], 'Periodo' => $m->periodo, 'Dove' => $m->dove, 'Ente ospitante' => $m->partner?->nome, 'Contatto dell\'ente ospitante' => $m->partner ? implode(', ', array_filter([$m->partner->referente, $m->partner->email, $m->partner->telefono])) : null, 'Tutor della scuola' => $p->tutor?->nominativo, 'Tutor dell\'ente ospitante' => $p->tutor_ospitante]),
            'risultati' => self::righe($p->risultati), 'attivita' => self::righe($p->attivita), 'valutazione' => self::righe($p->valutazione), 'riconoscimento' => self::righe($p->riconoscimento),
            'tutor' => $p->tutor?->nominativo ?? '-', 'tutor_ospitante' => $p->tutor_ospitante ?? '-',
        ];
    }

    private function gruppo(Mobilita $m): array
    {
        $m->loadMissing(['partecipanti.alunno.iscrizioneCorrente.classe', 'partecipanti.user']);
        [$chi, $con] = $m->partecipanti->sortBy('nominativo')->partition('ruolo', 'partecipante');

        return $this->comuni($m) + ['partecipanti' => self::elenco($chi->map(fn ($p) => $p->nominativo.($p->alunno?->classe ? " ({$p->alunno->classe->nome})" : ''))), 'accompagnatori' => self::elenco($con->pluck('nominativo'))];
    }

    /** Testo di partenza di un avviso. */
    public function avviso(Avviso $a, ?int $modello = null): string
    {
        $m = $a->mobilita;
        $p = $a->progetto;
        $criteri = new HtmlString('<table><thead><tr><th>Criterio</th><th>Punti, al massimo</th></tr></thead><tbody>'.collect($a->criteri)->map(fn ($c) => '<tr><td>'.e($c['nome']).'</td><td>'.e(rtrim(rtrim(number_format($c['massimo'], 2, ',', ''), '0'), ',')).'</td></tr>')->join('').'</tbody></table>');

        return Segnaposto::applica(Modello::scelto('avviso_erasmus', $modello)->testo, [
            'titolo' => $a->titolo, 'progetto' => $p->titolo, 'codice_progetto' => $p->codice ?? '-', 'cup' => $p->cup ?? '-', 'destinatari' => mb_strtolower(Avviso::DESTINATARI[$a->destinatari]), 'posti' => (string) $a->posti, 'scadenza' => $a->scade_il->format('d/m/Y'),
            'mobilita' => $m ? new HtmlString('<p>'.e("{$m->titolo}: {$m->dove}, {$m->periodo}.").'</p>') : new HtmlString('<p>Destinazione e date saranno comunicate appena definite.</p>'),
            'criteri' => $criteri, 'reclami' => (string) $a->reclami_giorni, 'referente' => $p->referente?->nominativo ?? 'il referente Erasmus',
        ]);
    }
}
