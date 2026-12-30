<?php

namespace App\Services;

use App\Models\Alunno;
use App\Models\Assemblea;
use App\Models\Autorizzazione;
use App\Models\Chiusura;
use App\Models\Classe;
use App\Models\Consultazione;
use App\Models\EventoPresenza;
use App\Models\Magazzino\RichiestaMateriale;
use App\Models\Modulo;
use App\Models\Richiesta;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Ciò che i moduli per le famiglie mostrano altrove: home, registro di classe e scheda dello studente. */
class ModuliFamiglie
{
    public function __construct(private DestinatariCircolare $destinatari) {}

    /**
     * Che cosa attende un'azione dell'utente.
     *
     * @return list<array{testo: string, url: string}>
     */
    public function attese(User $u): array
    {
        $voci = [];
        $aggiungi = function (int $n, string $uno, string $molti, string $url) use (&$voci) {
            if ($n) {
                $voci[] = ['testo' => $n === 1 ? $uno : "$n $molti", 'url' => $url];
            }
        };
        if ($u->famiglia()) {
            foreach (modulo('registro') ? app(LettureScrutinio::class)->daConfermare($u) : [] as $r) {
                $aggiungi($r['quanti'], "Un documento dello scrutinio di {$r['alunno']->nome} da leggere e confermare", "documenti dello scrutinio di {$r['alunno']->nome} da leggere e confermare", route('famiglia.show', [$r['alunno'], 'scrutini']));
            }
            foreach ($this->daFirmare($u) as [$a, $alunno]) {
                $voci[] = ['testo' => "Autorizzazione per {$alunno->nome}: {$a->titolo}, entro il ".$a->scadenza->format('d/m/Y'), 'url' => route('moduli.autorizzazioni.show', $a)];
            }
        } else {
            foreach (app(ApprovazioneUscite::class)->daDecidere($u) as $a) {
                $voci[] = ['testo' => "Da approvare: {$a->titolo}, {$a->periodo}, di {$a->autore->nominativo}", 'url' => route('moduli.autorizzazioni.show', $a)];
            }
            foreach (Autorizzazione::where('autore_id', $u->id)->whereNotNull('approvata_il')->whereNull('pubblicata_il')->whereNull('annullata_il')->where('dal', '>=', today()->format('Y-m-d'))->get() as $a) {
                $voci[] = ['testo' => "\"{$a->titolo}\" è approvata: avvia la raccolta delle adesioni", 'url' => route('moduli.autorizzazioni.show', $a)];
            }
            $aggiungi(Richiesta::daDecidere($u)->count(), 'Una richiesta da gestire', 'richieste da gestire', route('moduli.richieste.index', ['vista' => 'gestione']));
            $aggiungi($u->dirigenza() ? Assemblea::where('stato', 'inviata')->where('data', '>=', today()->format('Y-m-d'))->count() : 0, 'Un\'assemblea degli studenti da approvare', 'assemblee degli studenti da approvare', route('moduli.assemblee.index'));
            if ($u->gestisceMagazzino()) {
                $materiale = RichiestaMateriale::whereIn('stato', ['inviata', 'approvata'])->toBase()->selectRaw('stato, count(*) as n')->groupBy('stato')->pluck('n', 'stato');
                $aggiungi((int) ($materiale['inviata'] ?? 0), 'Una richiesta di materiale da decidere', 'richieste di materiale da decidere', route('magazzino.richieste.index', ['stato' => 'inviata']));
                $aggiungi((int) ($materiale['approvata'] ?? 0), 'Materiale da consegnare per una richiesta', 'richieste con materiale da consegnare', route('magazzino.richieste.index', ['stato' => 'approvata']));
            }
            $mie = Autorizzazione::with(['alunni', 'risposte'])->aperte()->where('scadenza', '<=', today()->addDays(3)->format('Y-m-d'))->where('autore_id', $u->id)->get();
            foreach ($mie as $a) {
                $mancano = $a->esiti()->filter(fn ($e) => $e === 'manca')->count();
                $aggiungi($mancano, "\"{$a->titolo}\" scade a breve: manca una risposta", "risposte mancanti per \"{$a->titolo}\", che scade a breve", route('moduli.autorizzazioni.show', $a));
            }
        }
        foreach (Consultazione::daCompilare($u)->orderBy('chiude')->get() as $c) {
            $voci[] = ['testo' => "Consultazione: {$c->titolo}, entro il ".$c->chiude->format('d/m/Y'), 'url' => route('moduli.consultazioni.show', $c)];
        }

        return $voci;
    }

    /** @return Collection<int, array{0: Autorizzazione, 1: Alunno}> autorizzazioni aperte senza alcuna risposta, che l'utente può firmare */
    public function daFirmare(User $u): Collection
    {
        $miei = $u->alunniSeguiti()->filter(fn ($a) => Autorizzazione::puoFirmare($u, $a));
        if ($miei->isEmpty()) {
            return collect();
        }

        return Autorizzazione::with(['alunni' => fn ($q) => $q->whereIn('alunni.id', $miei->pluck('id')), 'risposte' => fn ($q) => $q->whereIn('alunno_id', $miei->pluck('id'))])->aperte()
            ->whereHas('alunni', fn ($q) => $q->whereIn('alunni.id', $miei->pluck('id')))->orderBy('scadenza')->get()
            ->flatMap(fn ($a) => $a->alunni->filter(fn ($s) => ! $a->risposte->contains('alunno_id', $s->id))->map(fn ($s) => [$a, $s]));
    }

    /** Permessi d'orario e autorizzazioni di una classe in un giorno. */
    public function registro(Classe $classe, Carbon $data, Collection $alunni): array
    {
        $ids = $alunni->pluck('id');
        $g = $data->format('Y-m-d');
        $permessi = Richiesta::valideIl($data)->whereIn('alunno_id', $ids)->orderBy('ora')->get()->filter->valeNelGiorno($data);
        $eventi = $permessi->isEmpty() ? collect() : EventoPresenza::where('data', $g)->whereIn('alunno_id', $permessi->pluck('alunno_id'))->get()->groupBy('alunno_id');
        $nomi = $alunni->keyBy('id');

        return [
            'permessi' => $permessi->map(fn ($r) => ['richiesta' => $r, 'alunno' => $nomi[$r->alunno_id], 'evento' => ($eventi[$r->alunno_id] ?? collect())->firstWhere('tipo', $r->tipoEvento()), 'assente' => ($eventi[$r->alunno_id] ?? collect())->contains('tipo', 'assenza')])->values(),
            'iniziative' => Autorizzazione::with(['alunni' => fn ($q) => $q->whereIn('alunni.id', $ids), 'risposte' => fn ($q) => $q->whereIn('alunno_id', $ids), 'accompagnatori'])
                ->whereNotNull('pubblicata_il')->whereNull('annullata_il')->where('dal', '<=', $g)->where('al', '>=', $g)->whereHas('alunni', fn ($q) => $q->whereIn('alunni.id', $ids))->orderBy('inizio')->get()
                ->map(fn ($a) => ['autorizzazione' => $a, 'gruppi' => $a->alunni->groupBy(fn ($s) => $a->esiti()[$s->id])]),
        ];
    }

    /** Deroghe d'orario ancora valide di uno studente. */
    public function deroghe(Alunno $alunno): Collection
    {
        return Richiesta::where('alunno_id', $alunno->id)->where('codice', 'deroga')->where('esito', 'accolta')->whereIn('stato', ['accolta', 'archiviata'])->where('al', '>=', today()->format('Y-m-d'))->orderBy('dal')->get();
    }

    /** Motivo per cui un giorno non è di lezione, oppure null. */
    public static function giornoSenzaLezioni(Carbon $data): ?string
    {
        $anno = anno_corrente();
        $g = $data->format('Y-m-d');

        return match (true) {
            $data->isSunday() => 'La domenica non è un giorno di lezione.',
            ! $anno || $g < $anno->inizio->format('Y-m-d') || $g > $anno->fine->format('Y-m-d') => 'La data è fuori dall\'anno scolastico corrente.',
            Chiusura::sospesa($data) => 'In questa data le lezioni sono sospese.',
            default => null,
        };
    }

    /** Utenti che gestiscono un tipo di richiesta, per una classe. */
    public function gestori(Modulo $m, ?Classe $classe): Collection
    {
        $regole = collect(['dirigenza' => ['dirigenza', null], 'segreteria' => ['segreteria', null], 'docenti' => ['classe_docenti', $classe?->id]])->only($m->gestisce)
            ->reject(fn ($r, $k) => $k === 'docenti' && ! $classe)->map(fn ($r) => (object) ['gruppo' => $r[0], 'riferimento_id' => $r[1]]);
        $ids = $regole->isEmpty() ? collect() : $this->destinatari->utenti($regole);
        if (in_array('coordinatore', $m->gestisce, true) && $classe?->coordinatore?->user_id) {
            $ids->push($classe->coordinatore->user_id);
        }

        return User::whereIn('id', $ids->unique())->where('attivo', true)->get();
    }
}
