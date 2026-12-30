<?php

namespace App\Services\Sidi;

use App\Models\Alunno;
use App\Models\Classe;
use App\Services\ImportaAnagrafica;
use App\Support\CodiceFiscale;
use App\Support\Comuni;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Confronta un elenco di studenti scaricato dal SIDI con le schede del registro. Da solo non cambia nulla: applica le scelte della segreteria. */
class Confronto
{
    /** Campo => [etichetta, altri nomi con cui può comparire]. Il Ministero non pubblica le intestazioni: la segreteria può correggere l'abbinamento. */
    public const CAMPI = [
        'codice_sidi' => ['Codice SIDI', ['codice alunno', 'codice alunno sidi', 'codice sidi alunno', 'cod alunno', 'cod sidi', 'codalunnosidi', 'id alunno', 'codice ministeriale alunno', 'codice alunno ministeriale']],
        'codice_fiscale' => ['Codice fiscale', ['cf', 'cod fiscale', 'codice fiscale alunno', 'cf alunno', 'codicefiscale']],
        'cognome' => ['Cognome', ['cognome alunno']],
        'nome' => ['Nome', ['nome alunno']],
        'sesso' => ['Sesso', ['genere', 'sesso alunno']],
        'data_nascita' => ['Data di nascita', ['data nascita', 'data nascita alunno', 'data di nascita alunno', 'datanascita']],
        'luogo_nascita' => ['Luogo di nascita', ['comune nascita', 'comune di nascita', 'luogo nascita', 'comune o stato estero di nascita', 'comune nascita alunno']],
        'provincia_nascita' => ['Provincia di nascita', ['provincia nascita', 'prov nascita']],
        'cittadinanza' => ['Cittadinanza', ['prima cittadinanza', 'cittadinanza alunno']],
        'indirizzo' => ['Indirizzo di residenza', ['indirizzo', 'indirizzo residenza', 'via', 'residenza']],
        'cap' => ['CAP', ['cap residenza', 'cap di residenza']],
        'comune' => ['Comune di residenza', ['comune residenza', 'comune']],
        'provincia' => ['Provincia di residenza', ['provincia residenza', 'prov residenza', 'provincia', 'prov']],
        'email' => ['Email', ['e mail', 'indirizzo email', 'email alunno']],
        'telefono' => ['Telefono', ['recapito telefonico', 'numero telefono']],
        'cellulare' => ['Cellulare', ['numero cellulare']],
        'anno' => ['Anno di corso', ['anno corso', 'classe', 'anno cronologico']],
        'sezione' => ['Sezione', ['sez']],
        'gen1_cognome' => ['Genitore 1: cognome', ['cognome genitore 1', 'cognome genitore', 'cognome primo genitore', 'cognome genitore richiedente', 'cognome tutore', 'cognome madre']],
        'gen1_nome' => ['Genitore 1: nome', ['nome genitore 1', 'nome genitore', 'nome primo genitore', 'nome genitore richiedente', 'nome tutore', 'nome madre']],
        'gen1_cf' => ['Genitore 1: codice fiscale', ['codice fiscale genitore 1', 'codice fiscale genitore', 'codice fiscale primo genitore', 'codice fiscale genitore richiedente', 'cf genitore 1', 'cf genitore', 'codice fiscale tutore']],
        'gen1_email' => ['Genitore 1: email', ['email genitore 1', 'email genitore', 'email primo genitore', 'email genitore richiedente']],
        'gen1_telefono' => ['Genitore 1: telefono', ['telefono genitore 1', 'telefono genitore', 'telefono primo genitore', 'cellulare genitore 1', 'cellulare genitore']],
        'gen2_cognome' => ['Genitore 2: cognome', ['cognome genitore 2', 'cognome secondo genitore', 'cognome altro genitore', 'cognome padre']],
        'gen2_nome' => ['Genitore 2: nome', ['nome genitore 2', 'nome secondo genitore', 'nome altro genitore', 'nome padre']],
        'gen2_cf' => ['Genitore 2: codice fiscale', ['codice fiscale genitore 2', 'codice fiscale secondo genitore', 'codice fiscale altro genitore', 'cf genitore 2']],
        'gen2_email' => ['Genitore 2: email', ['email genitore 2', 'email secondo genitore', 'email altro genitore']],
        'gen2_telefono' => ['Genitore 2: telefono', ['telefono genitore 2', 'telefono secondo genitore', 'cellulare genitore 2']],
    ];

    /** Dati della scheda che si confrontano. */
    private const SCHEDA = ['codice_fiscale', 'cognome', 'nome', 'luogo_nascita', 'cittadinanza', 'indirizzo', 'cap', 'comune', 'provincia', 'email', 'telefono', 'cellulare'];

    /** Dati ricavati dal codice fiscale o che dipendono da un altro campo: da soli non sono una differenza da mostrare. */
    private const NOMI_PROPRI = ['cognome', 'nome', 'luogo_nascita', 'cittadinanza', 'indirizzo', 'comune'];

    public function __construct(private ImportaAnagrafica $anagrafica) {}

    /** @param list<string> $colonne @return array<int, ?string> campo proposto per ogni colonna, ognuno una volta sola */
    public static function riconosci(array $colonne): array
    {
        $nomi = array_map(ImportaAnagrafica::normalizza(...), $colonne);
        $esito = array_fill(0, count($colonne), null);
        foreach (self::CAMPI as $campo => [$etichetta, $altri]) {
            foreach ([ImportaAnagrafica::normalizza($etichetta), str_replace('_', ' ', $campo), ...$altri] as $n) {
                $i = array_search($n, $nomi, true);
                if ($i !== false && $esito[$i] === null) {
                    $esito[$i] = $campo;
                    break;
                }
            }
        }

        return $esito;
    }

    /**
     * @param  array{colonne: list<string>, righe: list<list<string>>}  $tabella
     * @param  array<int, string>  $abbinamento  colonna => campo
     * @return array{uguali: int, collegare: list<array>, diversi: list<array>, nuovi: list<array>, assenti: Collection, scartate: list<array>}
     */
    public function esegui(array $tabella, array $abbinamento, bool $soloIscrizioni = false): array
    {
        $alunni = Alunno::with(['iscrizioneCorrente.classe', 'genitori'])->get();
        $perSidi = $alunni->whereNotNull('codice_sidi')->keyBy('codice_sidi');
        $perCf = $alunni->whereNotNull('codice_fiscale')->keyBy('codice_fiscale');
        $chi = fn (string $c, string $n, ?string $d) => self::semplice($c).'|'.self::semplice($n).'|'.$d;
        $perNome = $alunni->groupBy(fn ($a) => $chi($a->cognome, $a->nome, $a->data_nascita?->format('Y-m-d')));
        $classi = Classe::correnti()->get()->keyBy(fn ($c) => $c->anno.strtoupper($c->sezione));
        $r = ['uguali' => 0, 'collegare' => [], 'diversi' => [], 'nuovi' => [], 'assenti' => collect(), 'scartate' => []];
        $visti = [];
        foreach ($tabella['righe'] as $n => $riga) {
            $d = $this->riga($riga, $abbinamento);
            $scarta = function (string $perche) use (&$r, $d, $n) {
                $r['scartate'][] = ['riga' => $n + 1, 'nome' => trim(($d['cognome'] ?? '').' '.($d['nome'] ?? '')), 'perche' => $perche];
            };
            if (($d['cognome'] ?? '') === '' || ($d['nome'] ?? '') === '') {
                $scarta('mancano cognome o nome');

                continue;
            }
            $sidi = $d['codice_sidi'] ?? '';
            if ($sidi !== '' && ! preg_match('/^\d{1,12}$/', $sidi)) {
                $scarta("codice SIDI non valido ($sidi)");

                continue;
            }
            $cf = $d['codice_fiscale'] ?? '';
            $a = $sidi !== '' ? $perSidi->get($sidi) : null;
            $delCf = $cf !== '' ? $perCf->get($cf) : null;
            if ($a && $delCf && $a->id !== $delCf->id) {
                $scarta("il codice SIDI è di {$a->nominativo}, il codice fiscale è di {$delCf->nominativo}");

                continue;
            }
            $a ??= $delCf;
            if (! $a && ($d['data_nascita'] ?? '') !== '') {
                $omonimi = $perNome[$chi($d['cognome'], $d['nome'], $d['data_nascita'])] ?? collect();
                if ($omonimi->count() > 1) {
                    $scarta('nel registro ci sono più studenti con lo stesso nome e la stessa data di nascita');

                    continue;
                }
                $a = $omonimi->first();
            }
            if ($a && $a->codice_sidi && $sidi !== '' && $a->codice_sidi !== $sidi) {
                $scarta("{$a->nominativo} nel registro ha un altro codice SIDI ({$a->codice_sidi})");

                continue;
            }
            $chiave = $a ? "a{$a->id}" : ($cf ?: $sidi ?: $chi($d['cognome'], $d['nome'], $d['data_nascita'] ?? null));
            if (isset($visti[$chiave])) {
                $scarta("ripete la riga {$visti[$chiave]}");

                continue;
            }
            $visti[$chiave] = $n + 1;
            $classe = $classi->get(preg_replace('/\D/', '', $d['anno'] ?? '').strtoupper($d['sezione'] ?? ''));
            if (! $a) {
                $r['nuovi'][] = ['n' => $n, 'dati' => $d, 'classe' => $classe, 'problema' => $this->problema($d)];

                continue;
            }
            $differenze = $this->differenze($a, $d, $classe);
            $genitori = $this->genitoriNuovi($a, $d);
            $voce = ['n' => $n, 'alunno' => $a, 'dati' => $d, 'sidi' => ! $a->codice_sidi && $sidi !== '' ? $sidi : null, 'differenze' => $differenze, 'genitori' => $genitori];
            if ($differenze || $genitori) {
                $r['diversi'][] = $voce;
            } elseif ($voce['sidi']) {
                $r['collegare'][] = $voce;
            } else {
                $r['uguali']++;
            }
        }
        if (! $soloIscrizioni) {
            $r['assenti'] = $alunni->filter(fn ($a) => $a->iscrizioneCorrente && $a->iscrizioneCorrente->al === null && ! isset($visti["a{$a->id}"]))->sortBy(fn ($a) => Str::ascii($a->nominativo))->values();
        }

        return $r;
    }

    /** @return array<string, string> dati di una riga, ripuliti */
    private function riga(array $riga, array $abbinamento): array
    {
        $d = [];
        foreach ($abbinamento as $i => $campo) {
            $v = trim($riga[$i] ?? '');
            if ($campo === 'codice_sidi') {
                $v = preg_replace('/[.,]0+$/', '', $v); // Excel può aver letto il codice come numero con la virgola
            }
            $d[$campo] = mb_substr($v, 0, 120);
        }
        foreach (['codice_fiscale', 'gen1_cf', 'gen2_cf'] as $c) {
            if (($d[$c] ?? '') !== '') {
                $d[$c] = (string) CodiceFiscale::pulito($d[$c]);
            }
        }
        if (($d['data_nascita'] ?? '') !== '') {
            $d['data_nascita'] = ImportaAnagrafica::data(explode(' ', $d['data_nascita'])[0]) ?? '';
        }
        foreach (['luogo_nascita', 'comune'] as $c) {
            // I comuni possono arrivare come codice catastale.
            if (preg_match('/^[A-Z]\d{3}$/', $d[$c] ?? '')) {
                $trovato = Comuni::trova($d[$c], today()->format('Y-m-d'));
                $d[$c] = $trovato['nome'] ?? '';
                $p = $c === 'comune' ? 'provincia' : 'provincia_nascita';
                $d[$p] = ($d[$p] ?? '') ?: ($trovato['provincia'] ?? '');
            }
        }

        return $d;
    }

    /** @return array<string, array{registro: string, sidi: string}> */
    private function differenze(Alunno $a, array $d, ?Classe $classe): array
    {
        $diverse = [];
        foreach (self::SCHEDA as $c) {
            $v = $d[$c] ?? '';
            if ($v === '' || self::semplice($v) === self::semplice((string) $a->$c)) {
                continue;
            }
            if (in_array($c, ['telefono', 'cellulare'], true) && str_ends_with(preg_replace('/\D/', '', $v), substr(preg_replace('/\D/', '', (string) $a->$c), -9)) && $a->$c) {
                continue;
            }
            $diverse[$c] = ['registro' => (string) $a->$c, 'sidi' => $this->bello($c, $v)];
        }
        $attuale = $a->iscrizioneCorrente?->al === null ? $a->iscrizioneCorrente?->classe : null;
        if ($classe && $attuale && $classe->id !== $attuale->id) {
            $diverse['classe'] = ['registro' => $attuale->nome, 'sidi' => $classe->nome];
        }

        return $diverse;
    }

    /** Genitori dell'elenco, con codice fiscale valido, non ancora collegati allo studente. @return list<string> gen1, gen2 */
    private function genitoriNuovi(Alunno $a, array $d): array
    {
        return array_values(array_filter(['gen1', 'gen2'], fn ($g) => ($d["{$g}_cognome"] ?? '') !== '' && ($d["{$g}_nome"] ?? '') !== '' && CodiceFiscale::valido($d["{$g}_cf"] ?? '')
            && ! $a->genitori->contains('codice_fiscale', $d["{$g}_cf"])));
    }

    private function problema(array $d): ?string
    {
        return match (true) {
            ($d['codice_fiscale'] ?? '') === '' => 'manca il codice fiscale',
            ! CodiceFiscale::valido($d['codice_fiscale']) => 'codice fiscale non valido',
            default => null,
        };
    }

    private static function semplice(string $v): string
    {
        return preg_replace('/[^A-Z0-9@]/', '', strtoupper(Str::ascii($v)));
    }

    /** Il SIDI scrive in maiuscolo: nelle schede i nomi vanno in minuscolo con l'iniziale grande. */
    private function bello(string $campo, string $v): string
    {
        if (! in_array($campo, self::NOMI_PROPRI, true) || $v !== mb_strtoupper($v)) {
            return $campo === 'email' ? mb_strtolower($v) : $v;
        }

        return preg_replace_callback('/(?<=[\'’])\p{Ll}(?=\p{L})/u', fn ($m) => mb_strtoupper($m[0]), mb_convert_case(mb_strtolower($v), MB_CASE_TITLE));
    }

    /**
     * @param  array{collega: bool, completa: bool, genitori: bool, sostituisci: list<int>, nuovi: list<int>}  $scelte  numeri di riga
     * @return array{collegati: int, aggiornati: int, creati: int, genitori: int, problemi: list<string>}
     */
    public function applica(array $c, array $scelte): array
    {
        $esito = ['collegati' => 0, 'aggiornati' => 0, 'creati' => 0, 'genitori' => 0, 'problemi' => []];
        DB::transaction(function () use ($c, $scelte, &$esito) {
            foreach ([...$c['collegare'], ...$c['diversi']] as $v) {
                /** @var Alunno $a */
                $a = $v['alunno'];
                $nuovi = [];
                foreach ($v['differenze'] as $campo => $x) {
                    if ($campo !== 'classe' && (($x['registro'] === '' && $scelte['completa']) || in_array($v['n'], $scelte['sostituisci'], true))) {
                        $nuovi[$campo] = $x['sidi'];
                    }
                }
                if (isset($nuovi['codice_fiscale']) && (! CodiceFiscale::valido($nuovi['codice_fiscale']) || Alunno::where('codice_fiscale', $nuovi['codice_fiscale'])->where('id', '!=', $a->id)->exists())) {
                    $esito['problemi'][] = "{$a->nominativo}: il codice fiscale del SIDI non è valido o è di un altro studente, resta quello del registro.";
                    unset($nuovi['codice_fiscale']);
                }
                if (isset($nuovi['codice_fiscale']) && ($motivo = ImportaAnagrafica::ostacolo($a, $nuovi['codice_fiscale']))) {
                    $esito['problemi'][] = "{$a->nominativo}: $motivo.";
                    unset($nuovi['codice_fiscale']);
                }
                if (isset($nuovi['email']) && ! filter_var($nuovi['email'], FILTER_VALIDATE_EMAIL)) {
                    unset($nuovi['email']);
                }
                foreach (['cap' => 5, 'provincia' => 2] as $k => $l) {
                    if (isset($nuovi[$k]) && strlen($nuovi[$k]) > $l) {
                        unset($nuovi[$k]);
                    }
                }
                if ($nuovi) {
                    $a->update($nuovi);
                    $esito['aggiornati']++;
                }
                if ($v['sidi'] && $scelte['collega']) {
                    $a->update(['codice_sidi' => $v['sidi']]);
                    $esito['collegati']++;
                }
                if ($v['genitori'] && $scelte['genitori'] && $a->codice_fiscale) {
                    $riga = ['_riga' => $v['n'] + 1, 'cognome' => $a->cognome, 'nome' => $a->nome, 'codice_fiscale' => $a->codice_fiscale] + $this->genitori($v['dati'], $v['genitori']);
                    $this->importa([$riga], $esito, 'genitori', count($v['genitori']));
                }
            }
            foreach ($c['nuovi'] as $v) {
                if ($v['problema'] || ! in_array($v['n'], $scelte['nuovi'], true)) {
                    continue;
                }
                $riga = ['_riga' => $v['n'] + 1, 'classe' => $v['classe'] ? $v['classe']->anno.$v['classe']->sezione : ''];
                foreach ([...self::SCHEDA, 'codice_sidi', 'sesso', 'provincia_nascita'] as $k) {
                    $riga[$k] = $this->bello($k, $v['dati'][$k] ?? '');
                }
                $this->importa([$riga + $this->genitori($v['dati'], ['gen1', 'gen2'])], $esito, 'creati', 1);
            }
        });

        return $esito;
    }

    /** I genitori senza un codice fiscale valido non entrano: nel registro è obbligatorio. */
    private function genitori(array $d, array $quali): array
    {
        $r = [];
        foreach ($quali as $g) {
            if (CodiceFiscale::valido($d["{$g}_cf"] ?? '')) {
                $r += ["{$g}_cognome" => $this->bello('cognome', $d["{$g}_cognome"] ?? ''), "{$g}_nome" => $this->bello('nome', $d["{$g}_nome"] ?? ''), "{$g}_cf" => $d["{$g}_cf"],
                    "{$g}_email" => filter_var($d["{$g}_email"] ?? '', FILTER_VALIDATE_EMAIL) ?: '', "{$g}_telefono" => mb_substr($d["{$g}_telefono"] ?? '', 0, 30)];
            }
        }

        return $r;
    }

    private function importa(array $righe, array &$esito, string $conto, int $quanti): void
    {
        $righe = $this->anagrafica->verifica('alunni', $righe);
        if ($righe[0]['_errori']) {
            $esito['problemi'][] = "{$righe[0]['cognome']} {$righe[0]['nome']}: ".implode('; ', $righe[0]['_errori']);

            return;
        }
        $this->anagrafica->esegui('alunni', $righe);
        $esito[$conto] += $quanti;
    }
}
