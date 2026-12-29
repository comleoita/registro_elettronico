<?php

namespace App\Services\Sidi;

use App\Models\Classe;
use App\Models\Periodo;
use App\Models\Scrutinio;
use App\Models\ScrutinioEsito;
use App\Support\Valutazione;
use Illuminate\Support\Collection;

/** Flusso 00VA: voti ed esito dello scrutinio finale. Specifica "Scrutini finali analitici" 6.0, allegati A-F. */
class Scrutini extends Flusso
{
    /** Allegato C: esito del registro => codice, per ordine di scuola. */
    private const ESITI = [
        'secondo_grado' => ['ammesso' => 22, 'non_ammesso' => 27, 'non_validato' => 27, 'sospeso' => 46],
        'primo_grado' => ['ammesso' => 2, 'non_ammesso' => 11, 'non_validato' => 11, 'ammesso_esame' => 1, 'non_ammesso_esame' => 10],
    ];

    public const NOMI_ESITI = [
        22 => 'AMMESSO/A', 27 => 'NON AMMESSO/A', 46 => 'SOSPENSIONE DAL GIUDIZIO', 2 => 'AMMESSO/A ALLA CLASSE SUCCESSIVA', 11 => 'NON AMMESSO/A ALLA CLASSE SUCCESSIVA',
        1 => 'AMMESSO/A ALL\'ESAME DI STATO', 10 => 'NON AMMESSO/A ALL\'ESAME DI STATO',
    ];

    /** Allegato E. "SEX" è scritto così nel documento: è la forma usata nelle pagelle perché non si possa correggere in "sette". */
    public const VOTI = ['NON CLASSIFICATO', 'UNO', 'DUE', 'TRE', 'QUATTRO', 'CINQUE', 'SEX', 'SETTE', 'OTTO', 'NOVE', 'DIECI'];

    /** Allegato B: giudizi ammessi per religione e attività alternativa. */
    private const GIUDIZI = ['Insufficiente', 'Sufficiente', 'Buono', 'Molto', 'Distinto', 'Moltissimo', 'Ottimo'];

    /** Allegato F. */
    public const VALIDITA = ['Frequenza regolare', 'Sotto i tre quarti, con deroga', 'Sotto i tre quarti, senza deroga'];

    public const COLONNE = ['Codice Ministeriale Scuola', 'Anno Scolastico', 'ID Frazione Temporale SIDI', 'Codice Alunno SIDI', 'Anno di corso', 'Codice Indirizzo Ministeriale', 'Validità dell\'anno scolastico',
        'Codice Esito scrutinio SIDI', 'Codice Materia Ministeriale', 'Codice Materia Locale', 'Descrizione Materia Locale', 'Descrizione voto', 'Numero assenze totali per materia in ore', 'Codice Esito di integrazione dello scrutinio SIDI'];

    public static function nome(): string
    {
        return 'Scrutini finali con i voti';
    }

    public static function descrizione(): string
    {
        return 'Voti, assenze ed esito dello scrutinio finale: classi della secondaria di primo grado e prime quattro della secondaria di secondo grado.';
    }

    public static function sigla(): string
    {
        return '00VA';
    }

    public static function versione(): string
    {
        return 'sidi_versione_scrutini';
    }

    public static function archivio(): ?string
    {
        return null;
    }

    public function ammesse(Collection $classi): Collection
    {
        return $classi->filter(fn ($c) => $c->ordine === 'primo_grado' || ($c->ordine === 'secondo_grado' && $c->anno <= 4))->values();
    }

    /** Allegato D: la frazione finale dipende da come è diviso l'anno. */
    public static function frazione(Classe $c): int
    {
        $periodi = $c->annoScolastico->periodi;

        return match (true) {
            $periodi->count() >= 3 => 3,
            $periodi->contains(fn (Periodo $p) => preg_match('/penta/i', $p->nome) === 1) => 7,
            default => 5,
        };
    }

    public static function esito(Classe $c, ?ScrutinioEsito $e): ?int
    {
        if ($c->ordine === 'primo_grado' && $c->anno === 3 && in_array($e?->esito, ['non_validato', 'non_ammesso'], true)) {
            return 10;
        }

        return self::ESITI[$c->ordine][$e?->esito] ?? null;
    }

    public static function validita(?ScrutinioEsito $e): int
    {
        return $e?->esito === 'non_validato' ? 2 : ($e?->deroga_frequenza ? 1 : 0);
    }

    public static function integrazione(?ScrutinioEsito $e): ?int
    {
        return $e?->esito === 'sospeso' ? ['ammesso' => 22, 'non_ammesso' => 27][$e->esito_integrativo] ?? null : null;
    }

    public static function giudizio(?int $v, Classe $c, string $tipo): string
    {
        $g = $v === null ? '' : Valutazione::finale($v, $c->ordine, $tipo);

        return in_array($g, self::GIUDIZI, true) ? $g : '';
    }

    /** Scrutinio finale chiuso di una classe. */
    public static function finale(Classe $c): ?Scrutinio
    {
        return Scrutinio::with(['periodo', 'voti.materia', 'esiti'])->where('classe_id', $c->id)->whereHas('periodo', fn ($q) => $q->where('finale', true))->where('stato', 'chiuso')->first()?->setRelation('classe', $c);
    }

    protected function componi(string $scuola, Collection $classi): void
    {
        if (! impostazione('sidi_file_scrutini')) {
            $this->blocchi['Manca: '.lcfirst(Codici::PACCHETTO['sidi_file_scrutini'][0]).', che il Ministero non pubblica'] = route('sidi.codici').'#pacchetto';
        }
        $righe = [];
        $iscrizioni = $this->iscrizioni($classi)->groupBy('classe_id');
        foreach ($classi as $c) {
            $s = self::finale($c);
            if (! $s) {
                $this->avvisi[] = "{$c->nome}: lo scrutinio finale non è chiuso, la classe resta fuori.";

                continue;
            }
            $voti = $s->voti->groupBy('alunno_id');
            $esiti = $s->esiti->keyBy('alunno_id');
            $materie = $s->materie();
            foreach ($iscrizioni[$c->id] ?? [] as $i) {
                $a = $i->alunno;
                $e = $esiti[$a->id] ?? null;
                if ($i->al && $s->data && $i->al->lt($s->data)) {
                    continue; // se n'è andato prima dello scrutinio
                }
                if ($e?->esito === 'estero') {
                    $this->escludi($a, $c, ['anno all\'estero: l\'esito si inserisce a mano sul SIDI']);

                    continue;
                }
                $errori = [];
                $esito = self::esito($c, $e);
                $indirizzo = $this->codici->indirizzo($c, $a);
                $a->codice_sidi ?: $errori[] = 'manca il codice SIDI';
                $esito ?: $errori[] = 'manca l\'esito';
                $indirizzo ?: $errori[] = 'manca il codice SIDI dell\'indirizzo di studio';
                $validita = self::validita($e);
                $testa = [$scuola, self::anno($c), (string) self::frazione($c), (string) $a->codice_sidi, (string) $c->anno, (string) $indirizzo, (string) $validita, (string) $esito];
                $coda = (string) self::integrazione($e);
                if ($validita === 2) {
                    // Anno non valido: una riga sola, senza materie.
                    $sue = [[...$testa, '', '', '', '', '', $coda]];
                } else {
                    $sue = [];
                    $usati = [];
                    $sotto = false;
                    foreach ($c->materiePer($a, $materie) as $m) {
                        $codice = $this->codici->di('materia', $m->id);
                        $v = ($voti[$a->id] ?? collect())->firstWhere('materia_id', $m->id);
                        if (! $codice) {
                            $errori[] = "manca il codice SIDI di {$m->nome}";

                            continue;
                        }
                        if (isset($usati[$codice]) && $codice !== impostazione('sidi_autonomia')) {
                            $errori[] = "{$m->nome} e {$usati[$codice]} hanno lo stesso codice SIDI";
                        }
                        $usati[$codice] = $m->nome;
                        if ($m->aGiudizio()) {
                            $testo = self::giudizio($v?->definitivo, $c, $m->tipo);
                        } elseif ($v?->non_classificato || $v?->definitivo !== null) {
                            $n = $v->non_classificato ? 0 : (int) $v->definitivo;
                            $sotto = $sotto || $n < 6;
                            $testo = self::VOTI[$n] ?? '';
                        } else {
                            $testo = '';
                            $errori[] = "manca il voto di {$m->nome}";
                        }
                        $sue[] = [...$testa, $codice, self::testo($m->sigla, 13), self::testo($m->nome, 120), $testo, (string) ($v?->ore_assenza ?? 0), $coda];
                    }
                    $condotta = $this->codici->di('materia', Codici::COMPORTAMENTO);
                    $condotta ?: $errori[] = 'manca il codice SIDI del comportamento';
                    if ($e?->comportamento === null) {
                        $errori[] = 'manca il voto di comportamento';
                    } else {
                        $sotto = $sotto || $e->comportamento < 6;
                        $sue[] = [...$testa, (string) $condotta, 'COMP', 'Comportamento', self::VOTI[$e->comportamento] ?? '', '0', $coda];
                    }
                    // Nel secondo grado l'esito deve andare d'accordo con i voti, finché non c'è l'integrazione di settembre.
                    if ($c->ordine === 'secondo_grado' && $coda === '' && $esito) {
                        if ($esito === 22 && $sotto) {
                            $errori[] = 'ammesso con un voto sotto il sei';
                        } elseif ($esito !== 22 && ! $sotto) {
                            $errori[] = 'non ammesso o sospeso senza voti sotto il sei';
                        }
                    }
                }
                if ($errori) {
                    $this->escludi($a, $c, $errori);

                    continue;
                }
                $this->alunni++;
                array_push($righe, ...$sue);
            }
        }
        $this->strutture = [(impostazione('sidi_file_scrutini') ?: 'SCRUTINI') => ['colonne' => self::COLONNE, 'righe' => $righe]];
    }
}
