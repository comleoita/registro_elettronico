<?php

namespace App\Services;

use App\Enums\Ruolo;
use App\Models\Allegato;
use App\Models\Delibera;
use App\Models\Modello;
use App\Models\Partecipante;
use App\Models\Riunione;
use App\Models\User;
use App\Services\Calendario\Impegni;
use App\Support\Segnaposto;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\HtmlString;

/** Convocati, documenti e passaggi di stato delle riunioni. */
class Riunioni
{
    public function __construct(private DestinatariCircolare $destinatari) {}

    private function dirigente(): ?int
    {
        return User::where('ruolo', Ruolo::Dirigente)->where('attivo', true)->value('id');
    }

    /** Convoca i gruppi previsti dal tipo e assegna presidente e segretario; il dirigente è sempre invitato. */
    public function componi(Riunione $r, array $altri = []): void
    {
        $rif = ['classe' => $r->classe_id, 'materia' => $r->materia_id];
        $regole = collect($r->tipo->gruppi ?? [])->map(fn ($g) => (object) ['gruppo' => $g, 'riferimento_id' => $rif[config("registro.gruppi_destinatari.$g")[1] ?? ''] ?? null]);
        $ids = $this->destinatari->utenti($regole)->concat($altri);
        $dirigente = $this->dirigente();
        $presidente = $r->tipo->con_dirigente ? $dirigente : $r->classe?->coordinatore?->user_id;
        $segretario = $r->classe?->segretario?->user_id;
        $ids = $ids->push($presidente, $segretario, $dirigente)->filter()->unique();
        foreach (User::whereIn('id', $ids)->where('attivo', true)->get() as $u) {
            $this->aggiungi($r, $u, match (true) {
                $u->id === $presidente => 'presidente', $u->id === $segretario => 'segretario', $u->id === $dirigente => 'dirigente',
                $u->famiglia() => 'rappresentante', default => 'membro',
            });
        }
    }

    public function aggiungi(Riunione $r, User $u, string $ruolo): Partecipante
    {
        return $r->partecipanti()->firstOrCreate(['user_id' => $u->id], ['nome' => $u->nominativo, 'ruolo' => $ruolo, 'vota' => ! in_array($ruolo, ['dsga', 'esterno'], true)]);
    }

    /** Se apre la riunione il dirigente la presiede: chi era presidente fa da segretario, e il segretario torna membro. I ruoli si possono poi cambiare. */
    public function presiede(Riunione $r, User $dirigente): void
    {
        $presidenti = $r->partecipanti()->where('ruolo', 'presidente')->where(fn ($q) => $q->whereNull('user_id')->orWhere('user_id', '!=', $dirigente->id))->get();
        if ($presidenti->isNotEmpty()) {
            $r->partecipanti()->where('ruolo', 'segretario')->get()->each->update(['ruolo' => 'membro']);
            $presidenti->each->update(['ruolo' => 'segretario']);
        }
        $this->aggiungi($r, $dirigente, 'presidente')->update(['ruolo' => 'presidente', 'vota' => true]);
        $r->unsetRelation('partecipanti');
    }

    /** Convocati già impegnati in un'altra riunione alla stessa ora. */
    public function sovrapposizioni(Riunione $r): Collection
    {
        // Il dirigente è invitato a tutte: conta solo dove presiede.
        return Partecipante::with('riunione')->whereIn('user_id', $r->partecipanti->where('ruolo', '!=', 'dirigente')->pluck('user_id')->filter())->where('ruolo', '!=', 'dirigente')->where('riunione_id', '!=', $r->id)
            ->whereHas('riunione', fn ($q) => $q->where('stato', '!=', 'annullata')->where('data', $r->data->format('Y-m-d'))->where('inizio', '<', $r->fine)->where('fine', '>', $r->inizio))->orderBy('nome')->get();
    }

    /** Convocati che a quell'ora hanno lezione oppure sono assenti. @return list<string> */
    public function occupati(Riunione $r): array
    {
        $impegni = (new Impegni)->carica($r->data, $r->data, riunioni: false);
        [$da, $a] = [Impegni::minuti($r->inizio), Impegni::minuti($r->fine)];

        return $r->partecipanti->filter(fn ($p) => $p->user_id && $p->ruolo !== 'dirigente' && ! $impegni->libera($impegni->persona($p->user_id), $r->data->format('Y-m-d'), $da, $a))->pluck('nome')->values()->all();
    }

    private function elenco(iterable $voci, string $tag = 'ul'): HtmlString
    {
        $li = collect($voci)->map(fn ($v) => '<li>'.e($v).'</li>')->join('');

        return new HtmlString($li ? "<$tag>$li</$tag>" : '');
    }

    private function valori(Riunione $r): array
    {
        $r->load(['partecipanti', 'punti', 'delibere', 'votazioni.opzioni', 'classe', 'materia', 'aula', 'tipo', 'annoScolastico']);
        $nome = fn ($ruolo) => $r->partecipanti->firstWhere('ruolo', $ruolo)?->nome ?? '________________';
        $presenti = $r->partecipanti->filter->presente();
        $assenti = $r->partecipanti->filter(fn ($p) => $p->presenza && ! $p->presente());
        $orari = fn ($p) => $p->nome.(in_array($p->ruolo, ['membro'], true) ? '' : ' ('.Riunione::RUOLI[$p->ruolo].')').($p->entrata ? ", entra alle {$p->entrata}" : '').($p->uscita ? ", esce alle {$p->uscita}" : '');

        return [
            'titolo' => $r->titolo, 'classe' => $r->classe?->nome_completo, 'materia' => $r->materia?->nome, 'data' => $r->data->format('d/m/Y'), 'orario' => "{$r->inizio} alle ore {$r->fine}",
            'luogo' => $r->sede_riunione, 'collegamento' => $r->collegamento ? new HtmlString('<p>Collegamento a distanza: <a href="'.e($r->collegamento).'">'.e($r->collegamento).'</a></p>') : new HtmlString(''),
            'odg' => $this->elenco($r->punti->pluck('titolo'), 'ol'), 'partecipanti' => $this->elenco($r->partecipanti->pluck('nome')), 'presidente' => $nome('presidente'), 'segretario' => $nome('segretario'),
            'presenti' => new HtmlString('<p><strong>Presenti ('.$presenti->count().'):</strong> '.e($presenti->map($orari)->join('; ')).'</p>'),
            'assenti' => new HtmlString($assenti->isEmpty() ? '<p><strong>Assenti:</strong> nessuno</p>' : '<p><strong>Assenti ('.$assenti->count().'):</strong> '.e($assenti->map(fn ($p) => $p->nome.' ('.mb_strtolower(str_replace('Assente ', '', Riunione::PRESENZE[$p->presenza])).')')->join('; ')).'</p>'),
            'apertura' => $r->aperta_alle ?? $r->inizio, 'chiusura' => $r->chiusa_alle ?? '____', 'anno_scolastico' => $r->annoScolastico->nome,
            'discussione' => new HtmlString($this->daScrutinio($r) ?? $r->punti->values()->map(fn ($p, $i) => '<p><strong>Punto '.($i + 1).': '.e($p->titolo).'</strong></p>'.(($libri = LibriDiTesto::riguarda($p) ? app(LibriDiTesto::class)->perVerbale($r) : '') ? $p->testo.$libri : ($p->testo ?: '<p>&hellip;</p>')))->join('')),
            'delibere' => new HtmlString($this->esiti($r)),
        ];
    }

    /** Per una riunione di scrutinio: discussione della seduta ed esiti. */
    private function daScrutinio(Riunione $r): ?string
    {
        $s = $r->scrutinio();

        return $s ? ((($r->integrativo ? null : $s->verbale) ?: app(SeduteScrutinio::class)->discussione($r)) ?? '').app(SeduteScrutinio::class)->esiti($r) ?: null : null;
    }

    /** Testo di una delibera da riportare nel verbale. */
    public static function testoDelibera(Delibera $d): string
    {
        return "<p><strong>Delibera n. {$d->numero}: ".e($d->oggetto).'</strong></p>'.$d->testo.'<p>Favorevoli '.$d->favorevoli.', contrari '.$d->contrari.', astenuti '.$d->astenuti.'. La delibera è '.($d->approvata ? 'approvata' : 'respinta').'.</p>';
    }

    private function esiti(Riunione $r): string
    {
        $senza = $r->votazioni->filter(fn ($v) => $v->aperta_il && $v->conclusa() && ! $r->delibere->contains('votazione_id', $v->id));

        return $senza->map(fn ($v) => '<p><strong>Votazione '.($v->segreta ? 'segreta' : 'palese').':</strong> '.e($v->domanda).' '.e($v->opzioni->map(fn ($o) => "{$o->nome} {$o->voti}")->join(', ')).'. Votanti '.$v->votanti().' su '.$v->aventi_diritto.($v->dalPresidente() ? ', voti registrati dal presidente' : '').($v->valida() ? '' : ', votazione non valida per mancanza del numero legale').'.</p>')->join('')
            .$r->delibere->map(self::testoDelibera(...))->join('');
    }

    public function convocazione(Riunione $r): string
    {
        return Segnaposto::applica(($r->tipo->modelloConvocazione ?? Modello::predefinito('convocazione'))->testo, $this->valori($r));
    }

    public function verbale(Riunione $r): string
    {
        return Segnaposto::applica(($r->tipo->modelloVerbale ?? Modello::predefinito('verbale'))->testo, $this->valori($r));
    }

    public function delibera(Delibera $d): string
    {
        return Segnaposto::applica(Modello::scelto('delibera', $d->modello_id)->testo, ['numero' => $d->numero, 'oggetto' => $d->oggetto, 'testo' => new HtmlString($d->testo), 'favorevoli' => (string) $d->favorevoli, 'contrari' => (string) $d->contrari, 'astenuti' => (string) $d->astenuti, 'esito' => $d->approvata ? 'approvata' : 'respinta'] + $this->valori($d->riunione));
    }

    /** Inserisce i dati della riunione in un messaggio di convocazione. */
    public function messaggio(string $testo, Riunione $r): string
    {
        $v = ['titolo' => $r->titolo, 'classe' => $r->classe?->nome, 'materia' => $r->materia?->nome, 'luogo' => $r->sede_riunione, 'aula' => $r->aula?->nome, 'data' => $r->data->format('d/m/Y'), 'orario' => "{$r->inizio}-{$r->fine}"];

        return preg_replace_callback('/\[([a-z]+)\]/', fn ($m) => array_key_exists($m[1], $v) ? (string) $v[$m[1]] : $m[0], $testo);
    }

    /** @param array{0: ?string, 1: ?string} $avviso oggetto e testo del messaggio, se diversi da quelli abituali */
    public function convoca(Riunione $r, ?string $testo = null, array $avviso = [null, null]): void
    {
        DB::transaction(function () use ($r, $testo) {
            $r->update(['convocazione' => $testo ?? $r->convocazione ?? $this->convocazione($r), 'stato' => 'convocata', 'convocata_il' => now()]);
            // Dopo una modifica tutti devono rileggere la convocazione.
            $r->partecipanti()->reorder()->update(['letta_il' => null]);
            app(SeduteScrutinio::class)->apri($r);
        });
        $this->avvisa($r, 'riunione', $avviso[0] ? $this->messaggio($avviso[0], $r) : "Convocazione: {$r->titolo}", null, $avviso[1] ? $this->messaggio($avviso[1], $r) : null);
        app(Protocollo::class)->evento('convocazione', $r);
    }

    /** A riunione terminata prendono il numero il verbale e le delibere. */
    public function protocolla(Riunione $r): void
    {
        if ($r->stato === 'terminata' && $r->verbale) {
            app(Protocollo::class)->evento('verbale', $r);
            foreach ($r->delibere()->get() as $d) {
                app(Protocollo::class)->evento('delibera', $d);
            }
        }
    }

    /** Chi riceve convocazione e avvisi: il dirigente solo se è stato scelto. */
    public function daAvvisare(Riunione $r): Collection
    {
        return $r->partecipanti()->reorder()->whereNotNull('user_id')->pluck('user_id')->when(! $r->avvisa_dirigente, fn ($ids) => $ids->reject(fn ($id) => $id === $this->dirigente()))->values();
    }

    public function avvisa(Riunione $r, string $evento, string $titolo, ?iterable $utenti = null, ?string $testo = null): void
    {
        app(Notifiche::class)->invia($utenti ?? $this->daAvvisare($r), $evento, $titolo, $testo ?? $r->data->format('d/m/Y').' alle '.substr($r->inizio, 0, 5).', '.$r->sede_riunione, $evento === 'firma' ? route('riunioni.firma') : route('riunioni.show', $r));
    }

    /** Impronta di quanto si firma: se il testo cambiasse, le firme non corrisponderebbero più. */
    public function impronta(Riunione $r): string
    {
        // I documenti in più entrano nell'impronta solo se sono da firmare: quelle già calcolate restano valide.
        $altri = array_filter(['convocazione' => in_array('convocazione', $r->documenti_firma ?? [], true) ? $r->convocazione : null, 'allegati' => in_array('allegati', $r->documenti_firma ?? [], true) ? $r->allegati()->orderBy('id')->get()->mapWithKeys(fn ($a) => [$a->id => $this->improntaFile($a)])->all() : null]);

        return hash('sha256', json_encode([$r->id, $r->titolo, $r->data->format('Y-m-d'), $r->verbale, $r->delibere()->get(['numero', 'oggetto', 'testo', 'favorevoli', 'contrari', 'astenuti', 'approvata'])->toArray(), $r->partecipanti()->reorder('id')->get(['id', 'nome', 'ruolo', 'presenza', 'entrata', 'uscita'])->toArray(), ...($altri ? [$altri] : [])]));
    }

    private function improntaFile(Allegato $a): string
    {
        return Storage::exists($a->percorso) ? hash('sha256', Storage::get($a->percorso)) : 'mancante';
    }

    private function improntaDocumento(Riunione $r, string $documento): string
    {
        [$tipo, $id] = [...explode('-', $documento), null];

        return match ($tipo) {
            'verbale' => $r->impronta,
            'convocazione' => hash('sha256', $r->convocazione),
            'delibera' => hash('sha256', json_encode($r->delibere->firstWhere('id', (int) $id)->only(['numero', 'oggetto', 'testo', 'favorevoli', 'contrari', 'astenuti', 'approvata']))),
            'allegato' => $this->improntaFile($r->allegati->firstWhere('id', (int) $id)),
        };
    }

    /** Verbale definitivo: si raccolgono le firme, oppure si archivia subito se non ne servono. */
    public function chiudi(Riunione $r): void
    {
        DB::transaction(function () use ($r) {
            $firma = false;
            foreach ($r->partecipanti()->get() as $p) {
                // Chi ha un tipo di firma indicato per sé firma comunque; "nessuna" lo esclude.
                $deve = $p->tipoFirma($r) !== 'nessuna' && $p->user_id && $p->presente() && ($p->firma_prevista || $r->firmatari === 'presenti' || in_array($p->ruolo, ['presidente', 'segretario'], true));
                $firma = $firma || $deve;
                $p->firme()->delete();
                $p->update(['deve_firmare' => $deve, 'firmata_il' => null, 'firma_tipo' => null, 'firma_immagine' => null, 'firma_impronta' => null]);
            }
            $r->update(['stato' => $firma ? 'in_firma' : 'terminata', 'terminata_il' => $firma ? null : now(), 'impronta' => $this->impronta($r)]);
            app(LibriDiTesto::class)->verbaleChiuso($r);
        });
        if ($r->stato === 'in_firma') {
            $this->avvisa($r, 'firma', "Verbale da firmare: {$r->titolo}", $r->partecipanti()->where('deve_firmare', true)->pluck('user_id'));
        }
        $this->protocolla($r);
    }

    /** @param list<string>|null $documenti chiavi dei documenti scelti, tutti se manca */
    public function firma(Riunione $r, Partecipante $p, ?string $immagine = null, ?array $documenti = null): void
    {
        DB::transaction(function () use ($r, $p, $immagine, $documenti) {
            $tutti = array_keys($r->documentiDaFirmare());
            $tipo = $p->tipoFirma($r);
            foreach (array_intersect($tutti, $documenti ?? $tutti) as $d) {
                $p->firme()->firstOrCreate(['documento' => $d], ['tipo' => $tipo, 'impronta' => $this->improntaDocumento($r, $d), 'firmata_il' => now()]);
            }
            $completa = ! array_diff($tutti, $p->firme()->pluck('documento')->all());
            $p->update(['firma_immagine' => $immagine] + ($completa ? ['firmata_il' => now(), 'firma_tipo' => $tipo, 'firma_impronta' => $r->impronta] : []));
            if (! $r->partecipanti()->where('deve_firmare', true)->whereNull('firmata_il')->exists()) {
                $r->update(['stato' => 'terminata', 'terminata_il' => now()]);
            }
        });
        $this->protocolla($r);
    }

    /** Riapertura: le firme raccolte non valgono più. */
    public function riapri(Riunione $r, bool $verbale): void
    {
        DB::transaction(function () use ($r, $verbale) {
            foreach ($r->partecipanti()->get() as $p) {
                $p->firme()->delete();
                $p->update(['firmata_il' => null, 'firma_tipo' => null, 'firma_immagine' => null, 'firma_impronta' => null] + ($verbale ? ['deve_firmare' => false] : []));
            }
            $r->update(['stato' => $verbale ? 'in_corso' : 'in_firma', 'terminata_il' => null]);
            if ($verbale) {
                app(LibriDiTesto::class)->verbaleRiaperto($r);
            }
        });
    }
}
