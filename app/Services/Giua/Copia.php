<?php

namespace App\Services\Giua;

use App\Enums\Ruolo;
use App\Models\Alunno;
use App\Models\AttivitaSostegno;
use App\Models\Cattedra;
use App\Models\Classe;
use App\Models\CreditoPrecedente;
use App\Models\Docente;
use App\Models\GruppoClasse;
use App\Models\Indirizzo;
use App\Models\Materia;
use App\Models\Scrutinio;
use App\Models\Sostituzione;
use App\Models\User;
use App\Services\Importazione\Copia as Base;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Porta nel registro l'anno in corso letto da giua@school.
 * Lì un gruppo di una classe articolata è una classe a sé, con lo stesso anno e sezione: qui diventa un gruppo della classe.
 */
class Copia extends Base
{
    private const TIPI_VOTO = ['S' => 'scritto', 'P' => 'pratico', 'O' => 'orale'];

    private const RELIGIONE = ['S' => 'avvale', 'A' => 'alternativa', 'D' => 'assistito', 'I' => 'libero', 'U' => 'uscita'];

    private const BES = ['H' => 'L104', 'D' => 'DSA', 'B' => 'BES', 'A' => 'BES'];

    private const RECUPERO = ['A' => 'studio', 'C' => 'corso', 'I' => 'corso', 'S' => 'sportello', 'P' => 'itinere'];

    /** @var array<int, ?int> gruppo di ogni classe di giua@school, vuoto se è la classe intera */
    private array $gruppi = [];

    /** @var array<int, string> tipo di ogni materia di giua@school */
    private array $tipi = [];

    /** @var array<int, string> scelta sull'ora di religione di ogni studente */
    private array $religione = [];

    /** @var array<int, array<string, ?string>> studenti di giua@school copiati */
    private array $schede = [];

    /** @var array<string, array{0: string, 1: string}> prima e ultima firma per docente, classe e materia */
    private array $periodiFirme = [];

    /** @var array<string, true> codici fiscali già usati in questa copia */
    private array $codiciVisti = [];

    private ?int $alternativa = null;

    private array $scale = [];

    protected function archivio(string $percorso): Archivio
    {
        return new Archivio($percorso);
    }

    protected function primaLezione(): ?string
    {
        return $this->a->estremo('lezione', 'data', 'min');
    }

    protected function azzera(): void
    {
        $this->gruppi = $this->tipi = $this->religione = $this->schede = $this->periodiFirme = $this->codiciVisti = [];
        $this->alternativa = null;
    }

    protected function passi(): void
    {
        $this->scale = Scale::leggi($this->a->configurazione());
        $this->materie();
        $this->docenti();
        $this->classi();
        $this->alunni();
        $this->genitori();
        $this->cattedre();
        $this->lezioni();
        $this->voti();
        $this->presenze();
        $this->note();
        if ($this->analisi['scrutini']) {
            $this->scrutini();
        } else {
            $this->salta('Scrutini: il registro ha un numero di periodi diverso', $this->a->conta('scrutinio', "stato <> 'N'"));
        }
        $this->crediti();
    }

    /** Religione, educazione civica e sostegno si riconoscono dal tipo; condotta e sostituzione qui non sono materie. */
    private function materie(): void
    {
        $speciali = ['R' => ['irc', 'Religione cattolica', 'IRC'], 'E' => ['civica', 'Educazione civica', 'CIV'], 'S' => ['sostegno', 'Sostegno', 'SOS']];
        foreach ($this->a->perNumero('materia') as $id => $m) {
            $this->tipi[$id] = $tipo = (string) $m['tipo'];
            if (isset($speciali[$tipo])) {
                $this->materie[$id] = $this->materiaDiTipo(...$speciali[$tipo]);
            } elseif ($tipo === 'N' && isset($this->analisi['materie'][$id])) {
                $scelta = $this->analisi['materie'][$id]['uguale'] ?? $this->scelte['materie'][$id] ?? null;
                if (! $scelta || ! Materia::whereKey($scelta)->exists()) {
                    $nuova = Materia::firstOrCreate(['nome' => Str::limit($m['nome'], 80, '')], ['sigla' => Str::limit(Str::upper(Str::ascii($m['nome_breve'] ?: $m['nome'])), 5, ''), 'fa_media' => $m['media'] !== '0', 'ordine' => 90]);
                    $scelta = $nuova->id;
                    $this->conta('Materie nuove', (int) $nuova->wasRecentlyCreated);
                }
                $this->materie[$id] = (int) $scelta;
            }
        }
    }

    private function materiaDiTipo(string $tipo, string $nome, string $sigla): int
    {
        if ($id = Materia::where('tipo', $tipo)->value('id')) {
            return (int) $id;
        }
        $this->conta('Materie nuove');

        return Materia::create(['nome' => $nome, 'sigla' => $sigla, 'tipo' => $tipo, 'fa_media' => $tipo === 'civica', 'ordine' => 90])->id;
    }

    /** Materia del registro per quella di giua@school: la religione di chi fa l'attività alternativa è un'altra materia. */
    private function materia(int $id, ?string $religione = null): ?int
    {
        if (($this->tipi[$id] ?? null) === 'R' && $religione === 'A') {
            return $this->alternativa ??= $this->materiaDiTipo('alternativa', 'Attività alternativa', 'ALT');
        }

        return $this->materie[$id] ?? null;
    }

    /** Codice fiscale della persona, senza ripetere lo stesso su due schede. */
    private function codiceUnico(string $tipo, ?string $cf): ?string
    {
        if (($cf = $this->codice($cf)) === null) {
            return null;
        }
        if (isset($this->codiciVisti["$tipo|$cf"])) {
            $this->salta('Codici fiscali ripetuti in giua@school, lasciati vuoti');

            return null;
        }
        $this->codiciVisti["$tipo|$cf"] = true;

        return $cf;
    }

    protected static function email(?string $e): ?string
    {
        // giua@school riempie con indirizzi inventati chi non ne ha.
        return $e && filter_var($e, FILTER_VALIDATE_EMAIL) && ! preg_match('/(@noemail\.|\.local$)/i', $e) ? $e : null;
    }

    /** @return array<string, ?string> anagrafica comune a studenti, docenti e genitori */
    private static function anagrafica(array $u, ?string $cf): array
    {
        $numeri = array_values(array_filter(array_map(fn ($n) => is_string($n) ? trim($n) : '', Archivio::elenco($u['numeri_telefono']))));
        $cellulare = array_find($numeri, fn ($n) => preg_match('/^(\+39|0039)?\s*3/', $n));
        $fisso = array_find($numeri, fn ($n) => $n !== $cellulare);

        return [
            'codice_fiscale' => $cf, 'sesso' => in_array($u['sesso'], ['M', 'F'], true) ? $u['sesso'] : null, 'data_nascita' => $u['data_nascita'],
            'luogo_nascita' => self::testo($u['comune_nascita'], 80), 'provincia_nascita' => self::testo($u['provincia_nascita'], 2), 'indirizzo' => self::testo($u['indirizzo'], 160),
            'comune' => self::testo($u['citta'], 80), 'provincia' => self::testo($u['provincia'], 2), 'email' => self::email($u['email']),
            'telefono' => self::testo($fisso, 30), 'cellulare' => self::testo($cellulare, 30),
        ];
    }

    /** La scheda già presente con quel codice vince; se il codice è di un'altra, non si scrive due volte. */
    private function trova(string $modello, ?int $scelta, array &$dati): Alunno|Docente|null
    {
        $conCodice = $dati['codice_fiscale'] ? $modello::firstWhere('codice_fiscale', $dati['codice_fiscale']) : null;
        $nostro = $scelta ? $modello::find($scelta) : $conCodice;
        if ($nostro && $conCodice && ! $conCodice->is($nostro)) {
            $dati['codice_fiscale'] = null;
            $this->salta('Codici fiscali già di un\'altra scheda del registro, non copiati');
        }

        return $nostro;
    }

    private function docenti(): void
    {
        $usati = [];
        foreach (['cattedra', 'firma'] as $t) {
            foreach ($this->a->righe($t) as $r) {
                $usati[$r['docente_id']] = true;
            }
        }
        foreach ($this->a->perNumero('utente', "ruolo in ('DOC', 'STA', 'PRE')") as $id => $u) {
            // Chi non insegna (il dirigente, chi è andato via) qui non serve come docente.
            if (! $u['cognome'] || (! isset($usati[$id]) && ($u['ruolo'] === 'PRE' || $u['abilitato'] === '0'))) {
                continue;
            }
            $dati = self::anagrafica($u, $this->codiceUnico('docenti', $u['codice_fiscale']));
            if ($nostro = $this->trova(Docente::class, $this->nota('docenti', $id), $dati)) {
                $this->completa($nostro, $dati);
                $this->conta('Docenti già presenti');
            } else {
                $nostro = Docente::create(['cognome' => $u['cognome'], 'nome' => $u['nome'] ?? '-', 'attivo' => $u['abilitato'] !== '0'] + $dati);
                $this->conta('Docenti nuovi');
            }
            if (! $nostro->user_id) {
                // Il vicedirigente che insegna ha già la sua utenza.
                $utente = $nostro->codice_fiscale ? User::where('codice_fiscale', $nostro->codice_fiscale)->whereIn('ruolo', [Ruolo::Dirigente, Ruolo::Vicedirigente])->whereDoesntHave('docente')->first() : null;
                $utente ? $nostro->user()->associate($utente)->save() : $this->credenziali->genera($nostro, senzaCodice: true);
            }
            $this->docenti[$id] = $nostro;
        }
    }

    private function classi(): void
    {
        $sedi = $this->a->perNumero('sede');
        $corsi = $this->a->perNumero('corso');
        $nostre = Classe::where('anno_scolastico_id', $this->anno->id)->get();
        $prese = [];
        $insieme = [];
        foreach ($this->a->perNumero('classe') as $id => $c) {
            $insieme[(int) $c['anno'].'|'.mb_strtoupper((string) $c['sezione']).'|'.$c['sede_id']][$id] = $c;
        }
        ksort($insieme, SORT_NATURAL);
        foreach ($insieme as $righe) {
            $intere = array_filter($righe, fn ($c) => ! $c['gruppo']);
            $gruppi = array_diff_key($righe, $intere);
            $c = $intere ? reset($intere) : reset($gruppi);
            $anno = (int) $c['anno'];
            if ($anno < 1 || $anno > 5) {
                $this->salta('Classi con un anno di corso non valido');

                continue;
            }
            $sede = count($sedi) > 1 ? self::testo($sedi[(int) $c['sede_id']]['nome_breve'] ?? $sedi[(int) $c['sede_id']]['nome'] ?? null, 80) : null;
            $corso = $intere ? $corsi[(int) $c['corso_id']] ?? null : null;
            $indirizzo = $corso ? $this->indirizzo($corso) : null;
            $docente = fn (string $campo) => array_find(array_map(fn ($r) => ($this->docenti[(int) $r[$campo]] ?? null)?->id, array_values($intere + $gruppi)), fn ($x) => $x !== null);
            $ore = max(array_map(fn ($r) => (int) $r['ore_settimanali'], $righe));
            $nostra = $this->classeNostra($nostre, $prese, 'secondo_grado', $anno, self::testo(mb_strtoupper((string) $c['sezione']), 10) ?: 'U', $sede, $indirizzo?->nome ?? self::testo($corso['nome'] ?? null, 120), $corso['nome_breve'] ?? $corso['nome'] ?? null, [
                'indirizzo_id' => $indirizzo?->id, 'ore_settimanali' => $ore >= 10 && $ore <= 50 ? $ore : 30, 'coordinatore_id' => $docente('coordinatore_id'), 'segretario_id' => $docente('segretario_id'),
            ]);
            foreach ($intere as $id => $r) {
                $this->classi[$id] = $nostra;
            }
            foreach ($gruppi as $id => $r) {
                $del = $corsi[(int) $r['corso_id']] ?? null;
                $suo = $del ? $this->indirizzo($del) : null;
                $gruppo = GruppoClasse::firstOrCreate(['classe_id' => $nostra->id, 'nome' => self::testo($r['gruppo'], 40)], [
                    'indirizzo_id' => $suo?->id, 'indirizzo' => $suo?->nome ?? self::testo($del['nome'] ?? null, 120), 'ore_settimanali' => (int) $r['ore_settimanali'] ?: null,
                ]);
                $this->conta('Gruppi di classi articolate', (int) $gruppo->wasRecentlyCreated);
                $this->classi[$id] = $nostra;
                $this->gruppi[$id] = $gruppo->id;
            }
        }
    }

    private function indirizzo(array $corso): ?Indirizzo
    {
        return Indirizzo::where('ordine', 'secondo_grado')->find($this->scelte['indirizzi']['secondo_grado|'.$corso['nome']] ?? 0);
    }

    /**
     * Le classi frequentate: giua@school tiene in ogni studente quella attuale e, a parte, i periodi in cui era altrove
     * (senza classe se non era a scuola).
     */
    private function percorso(?string $attuale, array $cambi): array
    {
        $dal = $this->anno->inizio->format('Y-m-d');
        $tratto = fn (int $classe, string $da, ?string $al) => [$this->classi[$classe]->id, $da, $al, $this->gruppi[$classe] ?? null];
        $percorso = [];
        foreach ($cambi as $c) {
            if (! $c['inizio'] || ! $c['fine'] || $c['fine'] < $dal) {
                continue;
            }
            $inizio = max($c['inizio'], $dal);
            if ($inizio > $dal && isset($this->classi[(int) $attuale])) {
                $percorso[] = $tratto((int) $attuale, $dal, Carbon::parse($inizio)->subDay()->format('Y-m-d'));
            }
            if (isset($this->classi[(int) $c['classe_id']])) {
                $percorso[] = $tratto((int) $c['classe_id'], $inizio, $c['fine']);
            }
            $dal = Carbon::parse($c['fine'])->addDay()->format('Y-m-d');
        }
        if (isset($this->classi[(int) $attuale])) {
            $percorso[] = $tratto((int) $attuale, $dal, null);
        }

        return $percorso;
    }

    private function alunni(): void
    {
        $cambi = [];
        foreach ($this->a->righe('cambio_classe', 'inizio, cast(id as integer)') as $c) {
            $cambi[(int) $c['alunno_id']][] = $c;
        }
        foreach ($this->a->perNumero('utente', "ruolo = 'ALU'") as $id => $u) {
            $percorso = $this->percorso($u['classe_id'], $cambi[$id] ?? []);
            if (! $percorso || ! $u['cognome']) {
                $this->salta('Studenti senza classe in quest\'anno');

                continue;
            }
            $dati = self::anagrafica($u, $this->codiceUnico('alunni', $u['codice_fiscale']));
            $religione = self::RELIGIONE[$u['religione']] ?? null;
            $dati += [
                'bes' => self::BES[$u['bes']] ?? null,
                'note_riservate' => collect(['BES' => $u['note_bes'], 'Entrata' => $u['autorizza_entrata'], 'Uscita' => $u['autorizza_uscita'], 'Note' => $u['note']])->filter()->map(fn ($t, $k) => "$k (da giua@school): $t")->join("\n") ?: null,
            ];
            if ($nostro = $this->trova(Alunno::class, $this->nota('alunni', $id), $dati)) {
                // "Si avvale" è il valore di partenza: se l'altro registro sa di più, vale quello.
                if ($religione && $nostro->religione === 'avvale') {
                    $nostro->religione = $religione;
                }
                $this->completa($nostro, $dati);
                $this->conta('Studenti già presenti');
            } else {
                $nostro = Alunno::create(['cognome' => $u['cognome'], 'nome' => $u['nome'] ?? '-', 'religione' => $religione ?? 'avvale'] + $dati);
                $this->conta('Studenti nuovi');
            }
            $this->salta('Studenti che frequentano all\'estero: indica il periodo nella loro scheda', (int) ($u['frequenza_estero'] === '1'));
            $this->alunni[$id] = $nostro->id;
            $this->schede[$id] = $u;
            $this->religione[$id] = (string) $u['religione'];
            $this->percorsi[$id] = $percorso;
            $this->iscrivi($nostro, $percorso);
        }
    }

    private function genitori(): void
    {
        $visti = [];
        foreach ($this->a->perNumero('utente', "ruolo = 'GEN'") as $u) {
            $figlio = (int) $u['alunno_id'];
            if (! isset($this->alunni[$figlio])) {
                continue;
            }
            $s = $this->schede[$figlio];
            $cf = strtoupper((string) $u['codice_fiscale']);
            $cf = $cf === strtoupper((string) $s['codice_fiscale']) ? null : $u['codice_fiscale'];
            // Gli accessi delle famiglie creati in automatico non hanno il nome del genitore o portano quello del figlio.
            if (! $u['cognome'] || ! $u['nome'] || (! $cf && Analisi::chiave("{$u['cognome']} {$u['nome']}") === Analisi::chiave("{$s['cognome']} {$s['nome']}"))) {
                $this->salta('Accessi delle famiglie senza il nome del genitore');

                continue;
            }
            $dati = self::anagrafica($u, $this->codice($cf));
            $this->genitore($u['cognome'], $u['nome'], $dati, $u['data_nascita'], [$this->alunni[$figlio]], ['M' => 'padre', 'F' => 'madre'][$u['sesso']] ?? 'genitore', $visti);
        }
    }

    private function cattedre(): void
    {
        $sostegno = Materia::where('tipo', 'sostegno')->value('id');
        foreach ($this->a->cerca('SELECT f.docente_id, l.classe_id, l.materia_id, min(l.data) AS prima, max(l.data) AS ultima FROM firma f JOIN lezione l ON l.id = f.lezione_id WHERE l.data IS NOT NULL GROUP BY 1, 2, 3') as $f) {
            $this->periodiFirme["{$f['docente_id']}|{$f['classe_id']}|{$f['materia_id']}"] = [$f['prima'], $f['ultima']];
        }
        $righe = $this->a->perNumero('cattedra');
        // Le ore non sono scritte nella cattedra: si contano nell'orario, prendendo quello più pieno se ce n'è più di uno.
        $conto = $ore = [];
        foreach ($this->a->righe('orario_docente') as $o) {
            $n = $conto[(int) $o['cattedra_id']][(int) $o['orario_id']] = ($conto[(int) $o['cattedra_id']][(int) $o['orario_id']] ?? 0) + 1;
            $ore[(int) $o['cattedra_id']] = max($ore[(int) $o['cattedra_id']] ?? 1, $n);
        }
        $chiave = fn (array $c, string $docente) => "$docente|{$c['classe_id']}|{$c['materia_id']}";
        $proprie = $sostituiti = [];
        foreach ($righe as $c) {
            if ($c['supplenza'] !== '1') {
                $proprie[$chiave($c, (string) $c['docente_id'])] = true;
            }
        }
        foreach ($righe as $c) {
            if ($c['supplenza'] === '1' && isset($proprie[$chiave($c, (string) $c['docente_supplenza_id'])])) {
                $sostituiti[$chiave($c, (string) $c['docente_supplenza_id'])] = true;
            }
        }
        $titolari = $supplenti = [];
        foreach ($righe as $c) {
            $tipoMateria = $this->tipi[(int) $c['materia_id']] ?? null;
            [$docente, $classe] = [$this->docenti[(int) $c['docente_id']] ?? null, $this->classi[(int) $c['classe_id']] ?? null];
            $materia = $tipoMateria === 'S' || $c['alunno_id'] ? ($sostegno ??= $this->materiaDiTipo('sostegno', 'Sostegno', 'SOS')) : $this->materia((int) $c['materia_id'], $c['tipo'] === 'A' ? 'A' : null);
            if (! $materia || ! $docente || ! $classe) {
                continue;
            }
            $firme = $this->periodiFirme[$chiave($c, (string) $c['docente_id'])] ?? null;
            $k = $chiave($c, (string) $c['docente_id']);
            if ($c['supplenza'] === '1' && isset($sostituiti[$chiave($c, (string) $c['docente_supplenza_id'])])) {
                $supplenti[] = [$c, $docente, $firme];

                continue;
            }
            // Una cattedra chiusa resta fino all'ultima lezione, tranne se al suo posto c'è solo un supplente.
            $al = null;
            if ($c['attiva'] === '0' && ! isset($sostituiti[$k])) {
                if (! $firme) {
                    $this->salta('Cattedre chiuse senza lezioni');

                    continue;
                }
                $al = $firme[1];
            }
            $tipo = $materia === $sostegno ? 'sostegno' : (['I' => 'compresenza', 'P' => 'potenziamento'][$c['tipo']] ?? 'titolare');
            $nostra = Cattedra::firstOrCreate(['docente_id' => $docente->id, 'classe_id' => $classe->id, 'materia_id' => $materia, 'gruppo_id' => $tipo === 'sostegno' ? null : $this->gruppi[(int) $c['classe_id']] ?? null],
                ['tipo' => $tipo, 'ore_settimanali' => min(40, $ore[(int) $c['id']] ?? 1), 'al' => $al]);
            $this->conta('Cattedre nuove', (int) $nostra->wasRecentlyCreated);
            $titolari[$k] = $nostra;
            if (isset($this->alunni[(int) $c['alunno_id']])) {
                $nostra->alunniSeguiti()->syncWithoutDetaching([$this->alunni[(int) $c['alunno_id']]]);
            }
        }
        foreach ($supplenti as [$c, $docente, $firme]) {
            // giua@school non registra le date della supplenza: si ricavano dalle firme.
            $dal = $firme[0] ?? $this->fino;
            $al = $c['attiva'] === '0' ? $firme[1] ?? $this->fino : $this->anno->fine->format('Y-m-d');
            if ($titolare = $titolari[$chiave($c, (string) $c['docente_supplenza_id'])] ?? null) {
                $s = Sostituzione::firstOrCreate(['cattedra_id' => $titolare->id, 'supplente_id' => $docente->id], ['dal' => $dal, 'al' => max($al, $dal)]);
                $this->conta('Supplenze', (int) $s->wasRecentlyCreated);
            }
        }
    }

    private function lezioni(): void
    {
        $civica = Materia::where('tipo', 'civica')->pluck('id')->flip();
        $sostegno = null;
        $gruppiPerNome = $attivita = [];
        $proposte = 0;
        $prima = $this->fatti['Ore di lezione'] ?? 0;
        $this->scrivi('lezioni', 'Ore di lezione', (function () use ($civica, &$sostegno, &$gruppiPerNome, &$attivita, &$proposte) {
            $this->a->cerca('CREATE INDEX IF NOT EXISTS firme_di_lezione ON firma (lezione_id)');
            $righe = $this->a->cerca('SELECT l.*, f.docente_id AS firma_docente, f.tipo AS firma_tipo, f.argomento AS firma_argomento, f.attivita AS firma_attivita, f.alunno_id AS firma_alunno
                FROM lezione l LEFT JOIN firma f ON f.lezione_id = l.id ORDER BY cast(l.id as integer), cast(f.id as integer)');
            $lezione = null;
            $firmata = true;
            foreach ($righe as $l) {
                $giua = (int) $l['classe_id'];
                $classe = $this->classi[$giua] ?? null;
                if (! $this->valida($l['data']) || ! $classe) {
                    continue;
                }
                if ($l['id'] !== $lezione) {
                    $this->salta('Lezioni senza docente o materia riconosciuti', (int) ! $firmata);
                    [$lezione, $firmata] = [$l['id'], false];
                }
                $ora = (int) $l['ora'];
                if ($ora < 1 || $ora > 12) {
                    $this->salta('Firme di lezioni senza un\'ora valida');
                    $firmata = true;

                    continue;
                }
                if (! $docente = $this->docenti[(int) $l['firma_docente']] ?? null) {
                    continue;
                }
                $gruppo = $this->gruppi[$giua] ?? null;
                if (! $gruppo && $l['tipo_gruppo'] === 'C' && $l['gruppo']) {
                    $gruppo = $gruppiPerNome[$classe->id.'|'.$l['gruppo']] ??= GruppoClasse::where(['classe_id' => $classe->id, 'nome' => self::testo($l['gruppo'], 40)])->value('id');
                }
                $sostituzione = $l['sostituzione'] === '1' || ($this->tipi[(int) $l['materia_id']] ?? '') === 'U';
                $materia = $this->materia((int) $l['materia_id'], $l['tipo_gruppo'] === 'R' ? $l['gruppo'] : null);
                $riga = ['classe_id' => $classe->id, 'gruppo_id' => $gruppo, 'docente_id' => $docente->id, 'materia_id' => $materia, 'data' => $l['data'], 'ora' => $ora, 'tipo' => $sostituzione ? 'supplenza' : 'ordinaria',
                    'argomento' => implode("\n", array_unique(array_filter([$l['argomento'], $l['attivita']]))) ?: null, 'educazione_civica' => isset($civica[$materia])];
                if ($l['firma_tipo'] === 'S') {
                    $sostegno ??= $this->materiaDiTipo('sostegno', 'Sostegno', 'SOS');
                    $riga = ['materia_id' => $sostegno, 'gruppo_id' => null, 'tipo' => 'sostegno', 'argomento' => null, 'educazione_civica' => false] + $riga;
                    $testo = implode("\n", array_unique(array_filter([$l['firma_argomento'], $l['firma_attivita']])));
                    if ($testo !== '' && isset($this->alunni[(int) $l['firma_alunno']])) {
                        $attivita[] = ['alunno_id' => $this->alunni[(int) $l['firma_alunno']], 'classe_id' => $classe->id, 'docente_id' => $docente->id, 'data' => $l['data'], 'ora' => $ora, 'testo' => $testo];
                    }
                } elseif (! $materia && ! $sostituzione) {
                    continue;
                }
                $firmata = true;
                $proposte++;
                yield $riga;
            }
            $this->salta('Lezioni senza docente o materia riconosciuti', (int) ! $firmata);
        })());
        // Il registro tiene un'ora sola per docente e classe: in due gruppi insieme ne resta una.
        $this->salta('Firme dello stesso docente in due gruppi alla stessa ora, unite', $proposte - (($this->fatti['Ore di lezione'] ?? 0) - $prima));
        // Ciò che il docente di sostegno scrive sull'alunno resta riservato, come le altre attività di sostegno.
        foreach ($attivita as $a) {
            if (! AttivitaSostegno::where('alunno_id', $a['alunno_id'])->where('docente_id', $a['docente_id'])->where('data', $a['data'])->where('ora', $a['ora'])->exists()) {
                AttivitaSostegno::create($a);
                $this->conta('Attività di sostegno');
            }
        }
    }

    private function voti(): void
    {
        $this->scriviVoti((function () {
            $righe = $this->a->cerca('SELECT v.*, l.data, l.classe_id FROM valutazione v JOIN lezione l ON l.id = v.lezione_id ORDER BY l.data, cast(v.id as integer)');
            foreach ($righe as $v) {
                if (! $this->valida($v['data'])) {
                    continue;
                }
                // Qui ogni voto si vede in famiglia: quelli che il docente teneva nascosti restano fuori.
                if ($v['visibile'] === '0') {
                    $this->salta('Voti nascosti alle famiglie in giua@school, non copiati');

                    continue;
                }
                $id = (int) $v['alunno_id'];
                [$alunno, $materia, $docente, $classe] = [$this->alunni[$id] ?? null, $this->materia((int) $v['materia_id'], $this->religione[$id] ?? null), $this->docenti[(int) $v['docente_id']] ?? null, $this->classi[(int) $v['classe_id']] ?? null];
                if (! $alunno || ! $materia || ! $docente || ! $classe) {
                    $this->salta('Voti senza studente, materia o docente riconosciuti');

                    continue;
                }
                $voto = (float) $v['voto'];
                if (($this->tipi[(int) $v['materia_id']] ?? '') === 'R' && $voto >= 20) {
                    $voto = (float) Scale::voto($this->scale, 'R', $v['voto'])[0];
                }
                $numero = $voto > 0 && $voto <= 10;
                if (! $numero && ! $v['giudizio']) {
                    $this->salta('Voti vuoti, senza numero né giudizio');

                    continue;
                }
                yield ['alunno_id' => $alunno, 'classe_id' => $classe->id, 'materia_id' => $materia, 'docente_id' => $docente->id, 'data' => $v['data'], 'tipo' => self::TIPI_VOTO[$v['tipo']] ?? 'orale',
                    'valore' => $numero ? $voto : null, 'codice' => $numero ? null : 'NV', 'peso' => $v['media'] === '0' ? 0 : 100, 'descrizione' => self::testo($v['argomento'], 255), 'commento' => $v['giudizio']];
            }
        })());
    }

    private function presenze(): void
    {
        $classi = collect($this->classi)->keyBy('id');
        $ore = [];
        foreach (['assenza' => ['assenza', 'Assenze'], 'entrata' => ['ritardo', 'Ritardi'], 'uscita' => ['uscita', 'Uscite anticipate']] as $tabella => [$tipo, $cosa]) {
            $this->scrivi('eventi_presenza', $cosa, (function () use ($tabella, $tipo, $classi, &$ore) {
                foreach ($this->a->righe($tabella) as $e) {
                    $id = (int) $e['alunno_id'];
                    if (! $this->valida($e['data']) || ! isset($this->alunni[$id]) || ! $classe = $this->classeIl($id, $e['data'])) {
                        continue;
                    }
                    $sue = $ore[$classe] ??= $classi[$classe]->ore();
                    $alle = self::orario($e['ora'] ?? null);
                    $quando = $e['giustificato'];
                    $motivo = self::testo($e['motivazione'], 255);
                    // Il ritardo breve non va giustificato.
                    if (! $quando && ($e['ritardo_breve'] ?? null) === '1') {
                        [$quando, $motivo] = [$e['data'], $motivo ?? 'Ritardo breve'];
                    }
                    yield ['alunno_id' => $this->alunni[$id], 'classe_id' => $classe, 'data' => $e['data'], 'tipo' => $tipo, 'ora' => self::oraDi($tipo, $sue, $alle), 'orario' => $alle,
                        'giustificata_il' => $quando ? "$quando 00:00:00" : null, 'motivazione' => $quando ? $motivo ?? 'Giustificata in giua@school' : $motivo];
                }
            })());
        }
    }

    private function note(): void
    {
        $chi = [];
        foreach ($this->a->righe('nota_alunno') as $n) {
            $chi[$n['nota_id']][] = (int) $n['alunno_id'];
        }
        $riga = fn (array $n, ?int $alunno, string $tipo) => ['classe_id' => $this->classi[(int) $n['classe_id']]->id, 'gruppo_id' => $alunno ? null : $this->gruppi[(int) $n['classe_id']] ?? null, 'alunno_id' => $alunno,
            'autore_id' => ($this->docenti[(int) $n['docente_id']] ?? null)?->user_id ?? $this->autore, 'data' => $n['data'], 'tipo' => $tipo, 'testo' => $n['testo'],
            'provvedimento' => self::testo($n['provvedimento'] ?? null, 255), 'annullata_il' => ($n['annullata'] ?? null) ? "{$n['annullata']} 00:00:00" : null];
        $buona = fn (array $n) => $this->valida($n['data']) && $n['testo'] && isset($this->classi[(int) $n['classe_id']]);
        $this->scrivi('note', 'Note', (function () use ($chi, $riga, $buona) {
            foreach ($this->a->righe('nota', 'cast(id as integer)') as $n) {
                if (! $buona($n)) {
                    continue;
                }
                if ($n['tipo'] === 'C') {
                    yield $riga($n, null, 'disciplinare');

                    continue;
                }
                foreach (array_unique($chi[$n['id']] ?? []) as $id) {
                    if (isset($this->alunni[$id])) {
                        yield $riga($n, $this->alunni[$id], 'disciplinare');
                    }
                }
            }
        })());
        $this->scrivi('note', 'Annotazioni', (function () use ($riga, $buona) {
            foreach ($this->a->righe('annotazione', 'cast(id as integer)') as $n) {
                // Quelle degli avvisi ripetono una circolare.
                if (! $buona($n) || $n['avviso_id']) {
                    continue;
                }
                if ($n['visibile'] !== '1') {
                    $this->salta('Annotazioni nascoste alle famiglie, non copiate');

                    continue;
                }
                yield $riga($n, null, 'generica');
            }
        })());
    }

    /**
     * Scrutini: P primo periodo, S secondo (con tre periodi), F finale; G e R sono gli esami di chi aveva il giudizio
     * sospeso, X il rinvio di quello finale. I gruppi di una classe articolata confluiscono nello stesso scrutinio.
     */
    private function scrutini(): void
    {
        $periodi = $this->anno->periodi->sortBy('inizio')->values();
        $finale = $periodi->count() - 1;
        $posto = ['P' => 0, 'S' => $finale === 2 ? 1 : null, 'F' => $finale, 'X' => $finale, 'G' => $finale, 'R' => $finale];
        $condotta = array_flip(array_keys($this->tipi, 'C'));
        $proposte = [];
        foreach ($this->a->righe('proposta_voto', 'cast(id as integer)') as $p) {
            $proposte["{$p['classe_id']}|{$p['periodo']}"][] = $p;
        }
        $definitivi = $esitiLetti = [];
        foreach ($this->a->righe('voto_scrutinio', 'cast(id as integer)') as $v) {
            $definitivi[$v['scrutinio_id']][] = $v;
        }
        foreach ($this->a->righe('esito', 'cast(id as integer)') as $e) {
            $esitiLetti[$e['scrutinio_id']][] = $e;
        }
        $righe = iterator_to_array($this->a->righe('scrutinio', 'cast(id as integer)'), false);
        usort($righe, fn ($x, $y) => array_search($x['periodo'], ['P', 'S', 'F', 'X', 'G', 'R']) <=> array_search($y['periodo'], ['P', 'S', 'F', 'X', 'G', 'R']));

        $nostri = $voti = $esiti = $civiche = [];
        foreach ($righe as $s) {
            $classe = $this->classi[(int) $s['classe_id']] ?? null;
            $n = $posto[$s['periodo']] ?? null;
            $sue = in_array($s['periodo'], ['P', 'S', 'F'], true) ? $proposte["{$s['classe_id']}|{$s['periodo']}"] ?? [] : [];
            if (! $classe || $n === null || ($s['stato'] === 'N' && ! $sue)) {
                continue;
            }
            $periodo = $periodi[$n];
            if (! ($s['data'] ? $this->valida($s['data']) : $periodo->fine->format('Y-m-d') <= $this->fino)) {
                $this->salta('Scrutini senza data o successivi alla data scelta');

                continue;
            }
            $chiuso = $s['stato'] === 'C';
            $giorno = $chiuso ? ($s['data'] ?? $periodo->fine->format('Y-m-d')).' 00:00:00' : null;
            if (in_array($s['periodo'], ['P', 'S', 'F'], true)) {
                $nostro = Scrutinio::firstOrCreate(['classe_id' => $classe->id, 'periodo_id' => $periodo->id], ['stato' => $chiuso ? 'chiuso' : 'aperto', 'data' => $s['data'], 'ora_inizio' => self::orario($s['inizio']), 'ora_fine' => self::orario($s['fine']),
                    'chiuso_il' => $giorno, 'civica_discussa' => $chiuso, 'pubblicato_il' => $chiuso && $s['visibile'] && $s['visibile'] <= now()->format('Y-m-d H:i:s') ? $s['visibile'] : null]);
                if ($nostro->wasRecentlyCreated) {
                    $this->conta('Scrutini');
                    $nostri[$classe->id][$n] = $nostro;
                } elseif (($nostri[$classe->id][$n] ?? null)?->is($nostro)) {
                    if (! $chiuso && $nostro->chiuso()) {
                        $nostri[$classe->id][$n]->update(['stato' => 'aperto', 'chiuso_il' => null, 'pubblicato_il' => null]);
                    }
                } else {
                    $this->salta('Scrutini già presenti nel registro dopo la data scelta');

                    continue;
                }
            } elseif (! $nostro = $nostri[$classe->id][$n] ?? null) {
                $this->salta('Scrutini successivi senza lo scrutinio finale, non copiati');

                continue;
            }
            $sid = $nostro->id;
            $recupero = in_array($s['periodo'], ['G', 'R'], true);
            if ($recupero) {
                Scrutinio::whereKey($sid)->first()->update(['data_integrativo' => $s['data'], 'integrativo_chiuso_il' => $giorno]);
            }
            foreach ([...$sue, ...($definitivi[$s['id']] ?? [])] as $v) {
                $id = (int) $v['alunno_id'];
                if (! isset($this->alunni[$id])) {
                    continue;
                }
                $alunno = $this->alunni[$id];
                $esiti[$sid][$alunno] ??= self::esitoVuoto($sid, $alunno);
                $tipo = $this->tipi[(int) $v['materia_id']] ?? null;
                [$voto, $nc] = $this->votoScrutinio($tipo, $v);
                $proposta = ! isset($v['scrutinio_id']);
                if (isset($condotta[(int) $v['materia_id']])) {
                    if (! $proposta && ! $recupero) {
                        $esiti[$sid][$alunno]['comportamento'] = $voto;
                    }

                    continue;
                }
                if (! $materia = $this->materia((int) $v['materia_id'], $this->religione[$id] ?? null)) {
                    continue;
                }
                $r = $voti[$sid][$alunno][$materia] ?? ['scrutinio_id' => $sid, 'alunno_id' => $alunno, 'materia_id' => $materia, 'proposto' => null, 'definitivo' => null, 'non_classificato' => false, 'ore_assenza' => null, 'recupero' => null, 'carenze' => null, 'voto_recupero' => null];
                if ($recupero) {
                    $r['voto_recupero'] = $voto;
                } else {
                    if ($proposta) {
                        // L'educazione civica ha una proposta per ogni docente: si tiene la media.
                        if ($voto !== null) {
                            $civiche[$sid][$alunno][$materia][] = $voto;
                            $r['proposto'] = (int) floor(array_sum($civiche[$sid][$alunno][$materia]) / count($civiche[$sid][$alunno][$materia]) + 0.5);
                        }
                    } else {
                        $r['definitivo'] = $voto;
                    }
                    $r['non_classificato'] = $nc;
                    $r['ore_assenza'] = max(0, min(65000, (int) $v['assenze'])) ?: $r['ore_assenza'];
                    $r['recupero'] = self::RECUPERO[$v['recupero']] ?? $r['recupero'];
                    $r['carenze'] = $v['debito'] ?? $r['carenze'];
                }
                $voti[$sid][$alunno][$materia] = $r;
            }
            foreach ($esitiLetti[$s['id']] ?? [] as $e) {
                $id = (int) $e['alunno_id'];
                if (! isset($this->alunni[$id]) || $n !== $finale) {
                    continue;
                }
                $alunno = $this->alunni[$id];
                $r = $esiti[$sid][$alunno] ?? self::esitoVuoto($sid, $alunno);
                $credito = (int) $e['credito'] && $classe->haCredito() ? min(25, (int) $e['credito']) : null;
                if ($recupero) {
                    $dopo = ['A' => 'ammesso', 'N' => 'non_ammesso'][$e['esito']] ?? null;
                    $r['esito_integrativo'] = $r['esito'] === 'sospeso' ? $dopo : null;
                    $r['credito'] = $credito ?? $r['credito'];
                } elseif ($e['esito'] !== 'X') {
                    $esito = $this->scelte['esiti'][$e['esito']] ?? null;
                    // In quinta "ammesso" vuol dire ammesso all'esame di Stato.
                    if ($classe->terminale() && in_array($esito, ['ammesso', 'non_ammesso'], true)) {
                        $esito .= '_esame';
                    }
                    $giudizio = Archivio::elenco($e['dati'])['giudizio'] ?? null;
                    [$r['esito'], $r['credito'], $r['giudizio']] = [$esito, $credito, is_string($giudizio) ? $giudizio : null];
                }
                $esiti[$sid][$alunno] = $r;
            }
            if ($s['periodo'] === 'F') {
                foreach ((array) (Archivio::elenco($s['dati'])['no_scrutinabili'] ?? []) as $id => $x) {
                    if (! isset($this->alunni[(int) $id])) {
                        continue;
                    }
                    $alunno = $this->alunni[(int) $id];
                    $r = $esiti[$sid][$alunno] ?? self::esitoVuoto($sid, $alunno);
                    if (! empty($x['deroga'])) {
                        $r['deroga_frequenza'] = true;
                    } elseif ($r['esito'] === null) {
                        $r['esito'] = 'non_validato';
                    }
                    $esiti[$sid][$alunno] = $r;
                }
            }
        }
        $this->scrivi('scrutinio_voti', 'Voti di scrutinio', (function () use ($voti) {
            foreach ($voti as $perAlunno) {
                foreach ($perAlunno as $perMateria) {
                    yield from array_values($perMateria);
                }
            }
        })());
        $this->scrivi('scrutinio_esiti', 'Esiti', (function () use ($esiti) {
            foreach ($esiti as $perAlunno) {
                yield from array_values($perAlunno);
            }
        })());
    }

    private static function esitoVuoto(int $scrutinio, int $alunno): array
    {
        return ['scrutinio_id' => $scrutinio, 'alunno_id' => $alunno, 'comportamento' => null, 'giudizio' => null, 'esito' => null, 'esito_integrativo' => null, 'credito' => null, 'deroga_frequenza' => false];
    }

    /** Il voto unico; dove lo scrutinio chiedeva scritto, orale e pratico separati, la loro media arrotondata. @return array{0: ?int, 1: bool} */
    private function votoScrutinio(?string $tipo, array $v): array
    {
        if ($v['unico'] !== null) {
            return Scale::voto($this->scale, $tipo, $v['unico']);
        }
        $parti = array_map(fn ($k) => Scale::voto($this->scale, $tipo, $v[$k]), ['scritto', 'orale', 'pratico']);
        $numeri = array_filter(array_column($parti, 0));
        if ($numeri) {
            $this->conta('Voti separati uniti in uno', (int) (count($numeri) > 1));

            return [(int) floor(array_sum($numeri) / count($numeri) + 0.5), false];
        }

        return [null, in_array(true, array_column($parti, 1), true)];
    }

    /** Degli anni passati restano i crediti del terzo e quarto anno, che servono per l'esame. */
    private function crediti(): void
    {
        $storico = [];
        foreach ($this->a->righe('storico_esito') as $s) {
            $storico[(int) $s['alunno_id']][(int) $s['classe']] = (int) $s['credito'];
        }
        $classi = collect($this->classi)->keyBy('id');
        foreach ($this->schede as $id => $u) {
            $anno = $classi[end($this->percorsi[$id])[0]]->anno;
            foreach ([3, 4] as $corso) {
                $credito = (int) ($u["credito$corso"] ?? 0) ?: ($storico[$id][$corso] ?? 0);
                if ($anno > $corso && $credito > 0 && $credito <= 25) {
                    $c = CreditoPrecedente::firstOrCreate(['alunno_id' => $this->alunni[$id], 'anno_corso' => $corso], ['credito' => $credito]);
                    $this->conta('Crediti degli anni passati', (int) $c->wasRecentlyCreated);
                }
            }
        }
    }
}
