<?php

namespace App\Services;

use App\Models\Alunno;
use App\Models\Certificato;
use App\Models\Contratto;
use App\Models\Docente;
use App\Models\EsameStato;
use App\Models\Iscrizione;
use App\Models\Modello;
use App\Models\Scrutinio;
use App\Models\User;
use App\Support\Segnaposto;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;
use Symfony\Component\HttpFoundation\Response;

/** Certificati della segreteria: testo dal modello, numero dal registro, protocollo e consegna. */
class Certificati
{
    /** Segna un dato che manca nel registro: finché c'è, il certificato non si emette. */
    public const MANCA = '…';

    public function __construct(private Protocollo $protocollo, private CopieProtocollate $copie, private Pagella $pagella) {}

    /** Testo proposto, con i dati del registro già al loro posto. La persona manca se non è in anagrafica. */
    public function bozza(string $tipo, Alunno|Docente|User|null $persona, ?Iscrizione $iscrizione = null, ?EsameStato $esame = null, ?int $modello = null): string
    {
        $f = $this->femminile($persona);
        $o = $f === null ? 'o/a' : ($f ? 'a' : 'o');
        $m = self::MANCA;
        $diEsame = in_array($tipo, ['esame', 'sostitutivo'], true);
        $classe = $iscrizione?->classe;
        $in_corso = $iscrizione && ! $iscrizione->al && $classe->annoScolastico->corrente;
        $corso = $classe ? mb_strtolower(etichetta('ordini', $classe->ordine)).(($i = $iscrizione->gruppo?->denominazione ?? $classe->indirizzo) ? ", $i" : '') : $m;
        $corso = preg_replace('/\bi grado\b/', 'I grado', preg_replace('/\bii grado\b/', 'II grado', $corso));

        return Segnaposto::applica(Modello::scelto("certificato_$tipo", $modello)->testo, [
            'persona' => $this->persona($persona, $o), 'iscritto' => "iscritt$o",
            'iscrizione' => $in_corso ? "è iscritt$o" : "è stat$o iscritt$o", 'frequenza' => $in_corso ? 'frequenta' : 'ha frequentato',
            'periodo' => match (true) {
                ! $iscrizione => "$m", $in_corso => 'dal '.$iscrizione->dal->format('d/m/Y'), default => 'dal '.$iscrizione->dal->format('d/m/Y').' al '.($iscrizione->al ?? $classe->annoScolastico->fine)->format('d/m/Y'),
            },
            'anno' => ($diEsame ? $esame?->anno_scolastico : $classe?->annoScolastico->nome) ?? $m, 'classe' => $classe?->nome ?? $m, 'corso' => $diEsame ? ($esame?->indirizzo ?: $m) : $corso,
            'esame' => $esame->nome ?? "l'esame di Stato $m", 'voto' => $esame->punteggio ?? $m, 'diploma' => $esame?->diploma ?: $m,
            'dettagli' => $esame ? implode(' ', array_filter([$esame->commissione ? "Commissione {$esame->commissione}." : null, $esame->data ? "Esito del {$esame->data->format('d/m/Y')}." : null, $esame->diploma ? "Diploma n. {$esame->diploma}." : null])) : '',
            'servizi' => $this->servizi($persona),
        ] + $this->risultato($tipo, $iscrizione));
    }

    /** Il sesso serve solo per scrivere "nato" o "nata": dall'anagrafica o dal codice fiscale. */
    private function femminile(Alunno|Docente|User|null $p): ?bool
    {
        if ($p instanceof Alunno && in_array($p->sesso, ['M', 'F'], true)) {
            return $p->sesso === 'F';
        }
        $giorno = substr((string) self::fiscale($p), 9, 2);

        return ctype_digit($giorno) ? (int) $giorno > 40 : null;
    }

    public static function fiscale(Alunno|Docente|User|null $p): ?string
    {
        return $p instanceof User ? $p->fiscale() : ($p?->codice_fiscale ?: null);
    }

    private function persona(Alunno|Docente|User|null $p, string $o): HtmlString
    {
        $m = self::MANCA;
        if (! $p) {
            return new HtmlString("<strong>COGNOME NOME $m</strong>, nat$o a $m il $m, codice fiscale $m");
        }
        $luogo = $p instanceof Alunno ? ($p->luogo_nascita ? $p->luogo_nascita.($p->provincia_nascita ? " ({$p->provincia_nascita})" : '') : $m) : $m;
        $nato = $p instanceof User ? null : $p->data_nascita;
        $cf = self::fiscale($p);

        return new HtmlString('<strong>'.e(mb_strtoupper($p->nominativo)).'</strong>, nat'.$o.' a '.e($luogo).' il '.($nato?->format('d/m/Y') ?? $m).($cf ? ', codice fiscale '.e($cf) : ''));
    }

    private function servizi(Alunno|Docente|User|null $p): HtmlString
    {
        $m = self::MANCA;
        $righe = [];
        if ($p instanceof Docente) {
            $cdc = fn ($x) => $x ? ", classe di concorso {$x->codice}" : '';
            $righe = $p->contratti()->with('classeConcorso')->orderBy('dal')->get()->map(fn (Contratto $c) => 'docente a tempo determinato'.$cdc($c->classeConcorso)." dal {$c->dal->format('d/m/Y')} al {$c->al->format('d/m/Y')}, {$c->ore_settimanali} ore settimanali")->all();
            if (! $p->tempo_determinato) {
                $righe[] = 'docente a tempo indeterminato'.$cdc($p->classeConcorso)." dal $m a oggi";
            }
        }

        return new HtmlString('<ul>'.implode('', array_map(fn ($r) => '<li>'.e($r).'</li>', $righe ?: ["profilo $m, dal $m al $m"])).'</ul>');
    }

    /** Scrutinio finale chiuso e pubblicato della classe frequentata. */
    public function finale(?Iscrizione $i): ?Scrutinio
    {
        return $i ? Scrutinio::with(['periodo', 'classe', 'voti.materia', 'esiti'])->where('classe_id', $i->classe_id)->where('stato', 'chiuso')->whereNotNull('pubblicato_il')->whereRelation('periodo', 'finale', true)->whereHas('esiti', fn ($q) => $q->where('alunno_id', $i->alunno_id))->first() : null;
    }

    private function risultato(string $tipo, ?Iscrizione $i): array
    {
        $m = self::MANCA;
        $s = $tipo === 'esito' ? $this->finale($i) : null;
        if (! $s) {
            return ['voti' => $m, 'esito' => $m, 'credito' => ''];
        }
        $a = $i->alunno;
        $e = $this->pagella->esito($s, $a);
        $righe = $s->voti->where('alunno_id', $a->id)->reject(fn ($v) => $v->materia->aGiudizio())->sortBy('materia.nome')
            ->map(fn ($v) => '<tr><td>'.e($v->materia->nome).'</td><td>'.e(implode(' - ', array_filter(array_map(mb_strtolower(...), $this->pagella->testo($v, $s->classe->ordine)))) ?: $m).'</td></tr>');
        if ($e->comportamento) {
            $righe->push('<tr><td>Comportamento</td><td>'.e(implode(' - ', array_filter(array_map(mb_strtolower(...), $this->pagella->numero($e->comportamento, $s->classe->ordine))))).'</td></tr>');
        }

        return [
            'voti' => new HtmlString('<table><tbody><tr><th>Disciplina</th><th>Valutazione</th></tr>'.$righe->implode('').'</tbody></table>'),
            'esito' => $e->esito_integrativo ? etichetta('esiti_integrativi', $e->esito_integrativo) : ($e->esito ? $s->classe->nomeEsito($e->esito) : $m),
            'credito' => $e->credito ? "Credito scolastico dell'anno: {$e->credito}.".$this->triennio($s, $a) : '',
        ];
    }

    /** Totale del triennio, se si conoscono tutti gli anni. */
    private function triennio(Scrutinio $s, Alunno $a): string
    {
        $r = app(CreditiTriennio::class)->riepilogo($s->classe, collect([$a]), $s->esiti->keyBy('alunno_id'))->get($a->id);

        return ($r['totale'] ?? null) === null ? '' : " Totale del triennio: {$r['totale']} su ".CreditiTriennio::TOTALE.'.';
    }

    /** Motivo dell'esenzione dal bollo per i certificati di studio. */
    public static function esenzione(?string $ordine): string
    {
        return $ordine === 'secondo_grado' ? 'art. 7, c. 5, L. 29 dicembre 1990, n. 405' : 'art. 11, tabella allegato B, D.P.R. 26 ottobre 1972, n. 642';
    }

    /** Prende il numero e, secondo le regole della scuola, il protocollo. Un modulo inviato due volte dà lo stesso certificato. */
    public function emetti(array $dati, ?User $u): Certificato
    {
        if ($gia = Certificato::firstWhere('gettone', $dati['gettone'])) {
            return $gia;
        }
        try {
            $c = DB::transaction(fn () => Certificato::create($dati + ['anno' => now()->year, 'numero' => $this->protocollo->successivo("certificati:{$dati['registro']}", now()->year), 'emesso_il' => now(), 'emesso_da' => $u?->id]));
        } catch (UniqueConstraintViolationException $e) {
            return Certificato::firstWhere('gettone', $dati['gettone']) ?? throw $e;
        }
        $this->protocollo->evento('certificato', $c);
        if ($c->visibile) {
            app(Notifiche::class)->invia($this->interessati($c)->pluck('id'), 'documento', 'Certificato disponibile', "{$c->titolo}: {$c->intestatario}.", route('certificati.pdf', $c));
        }

        return $c;
    }

    /** Utenti che possono scaricarlo: studente e genitori, oppure la persona della scuola. */
    public function interessati(Certificato $c)
    {
        return $c->alunno ? collect([$c->alunno->user])->concat($c->alunno->genitori()->with('user')->get()->pluck('user'))->filter()->values() : collect([$c->user])->filter()->values();
    }

    public function annulla(Certificato $c, string $motivo, User $u): void
    {
        DB::transaction(function () use ($c, $motivo, $u) {
            $c->update(['annullato_il' => now(), 'annullato_da' => $u->id, 'annullamento_motivo' => $motivo]);
            foreach ($c->protocolli()->get() as $r) {
                $this->protocollo->annulla($r, "Certificato annullato: $motivo", "Annullamento disposto da {$u->nominativo} il ".now()->format('d/m/Y').'.', $u);
            }
        });
    }

    public function pdf(Certificato $c): string
    {
        return Pdf::loadView('pdf.certificato', ['c' => $c])->setPaper('a4')->output();
    }

    public function scarica(Certificato $c): Response
    {
        $altrimenti = fn () => CopieProtocollate::risposta($this->pdf($c), $c->nome_file);

        return $c->annullato_il ? $altrimenti() : $this->copie->scarica('certificato', $c, $c->nome_file, $altrimenti);
    }

    /** Copia con il timbro, come allegato di un'email protocollata. */
    public function allegato(Certificato $c): UploadedFile
    {
        $temp = tempnam(sys_get_temp_dir(), 'cert');
        file_put_contents($temp, $this->copie->file($this->copie->registrazione('certificato', $c)) ?? $this->pdf($c));

        return new UploadedFile($temp, $c->nome_file, 'application/pdf', null, true);
    }
}
