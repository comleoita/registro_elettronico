<?php

namespace App\Services;

use App\Models\Alunno;
use App\Models\Classe;
use App\Models\ClasseConcorso;
use App\Models\Docente;
use App\Models\Genitore;
use App\Models\GruppoClasse;
use App\Models\Iscrizione;
use App\Support\CodiceFiscale;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\Csv;
use PhpOffice\PhpSpreadsheet\Shared\Date as DataExcel;

class ImportaAnagrafica
{
    public const MAX_RIGHE = 5000;

    /** Campi importabili: [etichetta, sinonimi accettati nella riga di intestazione]. */
    public const CAMPI = [
        'alunni' => [
            'cognome' => ['Cognome', ['cognome alunno']],
            'nome' => ['Nome', ['nome alunno']],
            'codice_fiscale' => ['Codice fiscale', ['cf', 'cod fiscale', 'codice fiscale alunno']],
            'sesso' => ['Sesso', ['genere']],
            'data_nascita' => ['Data di nascita', ['data nascita', 'nato il']],
            'luogo_nascita' => ['Luogo di nascita', ['comune nascita', 'comune di nascita', 'luogo nascita']],
            'provincia_nascita' => ['Provincia di nascita', ['prov nascita', 'provincia nascita']],
            'cittadinanza' => ['Cittadinanza', []],
            'indirizzo' => ['Indirizzo', ['via', 'indirizzo residenza', 'residenza']],
            'cap' => ['CAP', []],
            'comune' => ['Comune', ['comune residenza', 'comune di residenza']],
            'provincia' => ['Provincia', ['prov', 'provincia residenza']],
            'email' => ['Email', ['e mail', 'mail']],
            'telefono' => ['Telefono', ['tel']],
            'cellulare' => ['Cellulare', ['cell']],
            'matricola' => ['Matricola', ['numero matricola']],
            'codice_sidi' => ['Codice SIDI', ['codice alunno', 'codice alunno sidi', 'codice sidi alunno', 'cod sidi', 'codice ministeriale alunno']],
            'irc' => ['Religione cattolica', ['irc', 'religione', 'si avvale irc', 'scelta religione', 'ora di religione', 'attivita alternativa']],
            'classe' => ['Classe', ['classe sezione', 'classe e sezione']],
            'gruppo' => ['Gruppo', ['gruppo classe', 'articolazione']],
            'gen1_cognome' => ['Cognome genitore 1', ['cognome genitore', 'cognome madre', 'cognome tutore']],
            'gen1_nome' => ['Nome genitore 1', ['nome genitore', 'nome madre', 'nome tutore']],
            'gen1_cf' => ['Codice fiscale genitore 1', ['cf genitore 1', 'cf genitore', 'cf madre']],
            'gen1_email' => ['Email genitore 1', ['email genitore', 'email madre']],
            'gen1_telefono' => ['Telefono genitore 1', ['telefono genitore', 'telefono madre']],
            'gen2_cognome' => ['Cognome genitore 2', ['cognome padre']],
            'gen2_nome' => ['Nome genitore 2', ['nome padre']],
            'gen2_cf' => ['Codice fiscale genitore 2', ['cf genitore 2', 'cf padre']],
            'gen2_email' => ['Email genitore 2', ['email padre']],
            'gen2_telefono' => ['Telefono genitore 2', ['telefono padre']],
        ],
        'inventario' => [
            'numero' => ['Numero', ['n', 'numero inventario', 'numero di inventario']],
            'descrizione' => ['Descrizione', ['bene', 'denominazione']],
            'categoria' => ['Categoria', []],
            'matricola' => ['Matricola', ['numero di serie']],
            'quantita' => ['Quantità', ['quantita', 'q ta']],
            'valore' => ['Valore', ['valore con iva', 'importo']],
            'data_acquisto' => ['Data di acquisto', ['data acquisto', 'acquistato il']],
            'titolo' => ['Titolo di provenienza', ['titolo', 'fattura', 'documento']],
            'note' => ['Note', []],
        ],
        'docenti' => [
            'cognome' => ['Cognome', []],
            'nome' => ['Nome', []],
            'codice_fiscale' => ['Codice fiscale', ['cf', 'cod fiscale']],
            'data_nascita' => ['Data di nascita', ['data nascita', 'nato il']],
            'email' => ['Email', ['e mail', 'mail']],
            'telefono' => ['Telefono', ['cellulare', 'tel']],
            'classe_concorso' => ['Classe di concorso', ['cdc', 'classe concorso']],
            'tipo' => ['Contratto', ['tipo contratto', 'tipo', 'posizione giuridica']],
            'contratto_dal' => ['Contratto dal', ['dal', 'inizio contratto', 'data inizio']],
            'contratto_al' => ['Contratto al', ['al', 'fine contratto', 'data fine']],
            'ore' => ['Ore settimanali', ['ore']],
        ],
    ];

    public static function normalizza(string $s): string
    {
        return trim(preg_replace('/[^a-z0-9]+/', ' ', strtolower(Str::ascii($s))));
    }

    /** @return array{righe: array, ignorate: array} righe con chiavi di campo e numero di riga del file */
    public function leggi(string $tipo, string $percorso, string $estensione): array
    {
        $lettore = IOFactory::createReader(['csv' => 'Csv', 'txt' => 'Csv', 'xlsx' => 'Xlsx', 'xls' => 'Xls'][strtolower($estensione)]);
        $lettore->setReadDataOnly(true);
        if ($lettore instanceof Csv) {
            $lettore->setInputEncoding(Csv::guessEncoding($percorso, 'CP1252'));
        }
        // Le formule non vengono calcolate: il file arriva dall'esterno.
        $dati = $lettore->load($percorso)->getSheet(0)->toArray(null, false, false);
        $intestazione = array_map(fn ($c) => self::normalizza((string) $c), array_shift($dati) ?? []);
        $mappa = [];
        foreach (self::CAMPI[$tipo] as $campo => [$etichetta, $sinonimi]) {
            foreach ([self::normalizza($etichetta), str_replace('_', ' ', $campo), ...$sinonimi] as $nome) {
                $i = array_search($nome, $intestazione, true);
                if ($i !== false && ! in_array($i, $mappa, true)) {
                    $mappa[$campo] = $i;
                    break;
                }
            }
        }
        $righe = [];
        foreach ($dati as $n => $r) {
            if (trim(implode('', array_map('strval', $r))) === '') {
                continue;
            }
            $riga = ['_riga' => $n + 2];
            foreach ($mappa as $campo => $i) {
                $riga[$campo] = trim((string) ($r[$i] ?? ''));
            }
            $righe[] = $riga;
            if (count($righe) > self::MAX_RIGHE) {
                break;
            }
        }

        return ['righe' => $righe, 'ignorate' => array_values(array_filter($intestazione, fn ($c, $i) => $c !== '' && ! in_array($i, $mappa, true), ARRAY_FILTER_USE_BOTH)), 'campi' => array_keys($mappa)];
    }

    /** Controlla e normalizza le righe: a ognuna aggiunge _errori e _esiste. */
    public function verifica(string $tipo, array $righe): array
    {
        $classi = Classe::correnti()->with('gruppi')->get()->keyBy(fn ($c) => $c->anno.strtoupper($c->sezione));
        $concorso = ClasseConcorso::pluck('id', 'codice');
        $visti = [];
        $sidi = [];
        foreach ($righe as &$r) {
            $e = [];
            foreach (['cognome', 'nome'] as $c) {
                if (($r[$c] ?? '') === '') {
                    $e[] = ucfirst($c).' mancante';
                }
                $r[$c] = Str::limit($r[$c] ?? '', 80, '');
            }
            foreach (['codice_fiscale', 'gen1_cf', 'gen2_cf'] as $c) {
                $g = substr($c, 0, 4);
                if (($r[$c] ?? '') !== '') {
                    $r[$c] = CodiceFiscale::pulito($r[$c]);
                    if (! CodiceFiscale::valido($r[$c])) {
                        $e[] = 'Codice fiscale non valido: '.$r[$c];
                    }
                } elseif ($c === 'codice_fiscale') {
                    $e[] = 'Codice fiscale mancante';
                } elseif (($r["{$g}_cognome"] ?? '') !== '' && ($r["{$g}_nome"] ?? '') !== '') {
                    $e[] = "Codice fiscale mancante per {$r["{$g}_cognome"]} {$r["{$g}_nome"]}";
                }
            }
            $cf = $r['codice_fiscale'] ?? '';
            if ($cf !== '') {
                if (isset($visti[$cf])) {
                    $e[] = "Codice fiscale ripetuto (riga {$visti[$cf]})";
                }
                $visti[$cf] ??= $r['_riga'];
            }
            foreach (['data_nascita', 'contratto_dal', 'contratto_al'] as $c) {
                if (($r[$c] ?? '') !== '' && ($r[$c] = self::data($r[$c])) === null) {
                    $e[] = self::CAMPI[$tipo][$c][0].' non riconosciuta';
                }
            }
            $nato = CodiceFiscale::dati($cf, $tipo === 'alunni' ? 0 : CodiceFiscale::ETA_ADULTI)['data_nascita'] ?? null;
            if ($nato && ($r['data_nascita'] ?? '') !== '' && $r['data_nascita'] !== null && $r['data_nascita'] !== $nato) {
                $e[] = 'La data di nascita non corrisponde al codice fiscale';
            }
            foreach (['email', 'gen1_email', 'gen2_email'] as $c) {
                if (($r[$c] ?? '') !== '' && ! filter_var($r[$c], FILTER_VALIDATE_EMAIL)) {
                    $e[] = 'Email non valida: '.$r[$c];
                }
            }
            if (($r['classe'] ?? '') !== '') {
                $chiave = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', str_replace('ª', '', $r['classe'])));
                isset($classi[$chiave]) ? $r['_classe_id'] = $classi[$chiave]->id : $e[] = "Classe {$r['classe']} inesistente";
            }
            if (($r['gruppo'] ?? '') !== '') {
                $gruppo = isset($r['_classe_id']) ? $classi[$chiave]->gruppi->first(fn ($g) => self::normalizza($g->nome) === self::normalizza($r['gruppo'])) : null;
                $gruppo ? $r['_gruppo_id'] = $gruppo->id : $e[] = "Gruppo {$r['gruppo']} inesistente nella classe";
            }
            if (($r['codice_sidi'] ?? '') !== '' && $tipo === 'alunni') {
                if (! preg_match('/^\d{1,12}$/', $r['codice_sidi'])) {
                    $e[] = 'Codice SIDI non valido: solo cifre, al massimo 12';
                } elseif (isset($sidi[$r['codice_sidi']])) {
                    $e[] = "Codice SIDI ripetuto (riga {$sidi[$r['codice_sidi']]})";
                } elseif (Alunno::where('codice_sidi', $r['codice_sidi'])->where(fn ($q) => $q->whereNull('codice_fiscale')->orWhere('codice_fiscale', '!=', $cf))->exists()) {
                    $e[] = 'Codice SIDI già assegnato a un altro studente';
                }
                $sidi[$r['codice_sidi']] ??= $r['_riga'];
            }
            if (($r['irc'] ?? '') !== '' && self::religione($r['irc']) === null) {
                $e[] = "Scelta su religione non riconosciuta: {$r['irc']}";
            }
            if (($r['classe_concorso'] ?? '') !== '') {
                $codice = strtoupper(str_replace(' ', '', $r['classe_concorso']));
                $codice = preg_replace('/^([AB])-?0*(\d{1,2})$/', '$1-$2', $codice);
                $codice = preg_replace('/^([AB])-(\d)$/', '$1-0$2', $codice);
                isset($concorso[$codice]) ? $r['_classe_concorso_id'] = $concorso[$codice] : $e[] = "Classe di concorso {$r['classe_concorso']} inesistente";
            }
            if ($tipo === 'docenti') {
                $r['_determinato'] = (bool) preg_match('/\b(determinato|td|supplen|annuale|breve)/i', $r['tipo'] ?? '') && ! preg_match('/indeterminato/i', $r['tipo'] ?? '');
                if ($r['_determinato'] && (empty($r['contratto_dal']) || empty($r['contratto_al']))) {
                    $e[] = 'Contratto a tempo determinato senza date';
                }
            }
            $modello = $tipo === 'alunni' ? Alunno::class : Docente::class;
            $m = $cf !== '' ? $this->trova($modello, $cf, $r) : null;
            $r['_esiste'] = $m !== null;
            $a = [];
            if ($m && ($motivo = self::ostacolo($m, $cf))) {
                $e[] = $motivo;
            } elseif (CodiceFiscale::valido($cf) && ! CodiceFiscale::corrisponde($cf, $r['cognome'], $r['nome'])) {
                $a[] = 'Il codice fiscale non corrisponde a cognome e nome';
            }
            foreach ($tipo === 'alunni' ? ['gen1', 'gen2'] : [] as $g) {
                [$gcf, $gc, $gn] = [$r["{$g}_cf"] ?? '', $r["{$g}_cognome"] ?? '', $r["{$g}_nome"] ?? ''];
                if ($gc === '' || $gn === '' || ! CodiceFiscale::valido($gcf)) {
                    continue;
                }
                if ($m && ($gen = self::daCompletare($m, $gc, $gn, $gcf)) && ($motivo = self::ostacolo($gen, $gcf))) {
                    $e[] = "$gc $gn: $motivo";
                } elseif (! CodiceFiscale::corrisponde($gcf, $gc, $gn)) {
                    $a[] = "$gc $gn: il codice fiscale non corrisponde a cognome e nome";
                }
            }
            $r['_errori'] = $e;
            $r['_avvisi'] = $a;
        }

        return $righe;
    }

    /**
     * Con il codice fiscale si entra da SPID, CIE e CNS: un file non lo aggiunge a una scheda che non ne ha se non torna con il nome,
     * se è di chi fa parte della dirigenza o se l'utenza ne ha già un altro. Restituisce il motivo.
     */
    public static function ostacolo(Model $m, string $cf): ?string
    {
        $suo = CodiceFiscale::pulito($m->user?->codice_fiscale);

        return match (true) {
            filled($m->codice_fiscale) => null,
            (bool) $m->user?->dirigenza() => 'Fa parte della dirigenza: il codice fiscale lo scrive il dirigente dalla scheda',
            $suo !== null && $suo !== CodiceFiscale::pulito($cf) => 'La sua utenza ha già un altro codice fiscale: correggilo dalla scheda',
            ! CodiceFiscale::corrisponde($cf, $m->cognome, $m->nome) => 'La scheda è senza codice fiscale e questo non corrisponde a cognome e nome: controllalo e scrivilo dalla scheda',
            default => null,
        };
    }

    /** Genitore già collegato allo studente ma ancora senza codice fiscale. */
    private static function daCompletare(Alunno $a, string $cognome, string $nome, string $cf): ?Genitore
    {
        return Genitore::where('codice_fiscale', $cf)->exists() ? null : $a->genitori()->whereNull('codice_fiscale')->where(['cognome' => $cognome, 'nome' => $nome])->first();
    }

    /** Chi ha già un'utenza sa sempre quando un file gli aggiunge il codice fiscale. */
    private function aggiorna(Model $m, array $dati): void
    {
        $mancava = blank($m->codice_fiscale);
        $m->update($dati);
        if ($mancava && filled($m->codice_fiscale) && $m->user && $m->user_id !== auth()->id()) {
            app(Notifiche::class)->invia([$m->user], 'accesso', 'Il tuo codice fiscale è stato aggiunto', 'Con il codice fiscale si entra da SPID, CIE e CNS. Se non è corretto, avvisa subito la segreteria.', route('profilo.show'));
        }
    }

    /** Scelta sull'ora di religione: sì, no, la voce per esteso o la lettera del modulo ministeriale (A-D). */
    public static function religione(string $v): ?string
    {
        $t = self::normalizza($v);

        return match (true) {
            in_array($t, ['si', 's', '1', 'true', 'vero', 'x', 'avvale', 'si avvale'], true) || str_starts_with($t, 'si avvale') || str_contains($t, 'avvale') && ! preg_match('/\bnon\b/', $t) => 'avvale',
            $t === 'a' || str_contains($t, 'alternativ') => 'alternativa',
            $t === 'b' || str_contains($t, 'assisti') || str_contains($t, 'con docente') => 'assistito',
            $t === 'd' || preg_match('/\b(uscita|esce|entra|posticipat|anticipat|non frequenza)/', $t) === 1 => 'uscita',
            $t === 'c' || preg_match('/\b(individuale|libero|libera|studio)\b/', $t) === 1 => 'libero',
            in_array($t, ['no', 'n', '0', 'false', 'falso'], true) || str_starts_with($t, 'non si avvale') => 'non_avvale',
            default => null,
        };
    }

    public static function data(string $v): ?string
    {
        if (is_numeric($v) && $v > 1000 && $v < 80000) {
            return DataExcel::excelToDateTimeObject((float) $v)->format('Y-m-d');
        }
        foreach (['d/m/Y', 'Y-m-d', 'd-m-Y', 'd.m.Y'] as $f) {
            $d = \DateTime::createFromFormat("!$f", $v);
            if ($d && $d->format($f) === $v) {
                return $d->format('Y-m-d');
            }
        }

        return null;
    }

    /** Importa le righe senza errori; chi ha già lo stesso codice fiscale viene aggiornato. */
    public function esegui(string $tipo, array $righe): array
    {
        $conteggio = ['creati' => 0, 'aggiornati' => 0, 'scartati' => 0];
        DB::transaction(function () use ($tipo, $righe, &$conteggio) {
            foreach ($righe as $r) {
                if ($r['_errori']) {
                    $conteggio['scartati']++;

                    continue;
                }
                $nuovo = $tipo === 'alunni' ? $this->alunno($r) : $this->docente($r);
                $conteggio[$nuovo ? 'creati' : 'aggiornati']++;
            }
        });

        return $conteggio;
    }

    /** Per codice fiscale o, se la scheda non lo ha ancora, per cognome, nome e data di nascita: così si completa senza doppioni. */
    private function trova(string $modello, string $cf, array $dati): ?Model
    {
        if ($m = $modello::firstWhere('codice_fiscale', $cf)) {
            return $m;
        }
        $nato = CodiceFiscale::dati($cf, $modello::etaMinima())['data_nascita'] ?? ($dati['data_nascita'] ?? null);
        // Fra i genitori gli omonimi sono frequenti e la data spesso manca: si completano solo quelli già collegati allo studente.
        if ($modello === Genitore::class || ! $nato) {
            return null;
        }
        $trovati = $modello::whereNull('codice_fiscale')->where(['cognome' => $dati['cognome'], 'nome' => $dati['nome']])->where('data_nascita', $nato)->get();

        return $trovati->count() === 1 ? $trovati[0] : null;
    }

    private function valori(array $r, array $campi): array
    {
        return array_filter(array_intersect_key($r, array_flip($campi)), fn ($v) => $v !== '' && $v !== null);
    }

    private function salva(string $modello, ?string $cf, array $dati): array
    {
        $m = $cf ? $this->trova($modello, $cf, $dati) : null;
        $nuovo = $m === null;
        $nuovo ? $m = $modello::create($dati) : $this->aggiorna($m, $dati);

        return [$m, $nuovo];
    }

    private function alunno(array $r): bool
    {
        $dati = $this->valori($r, ['cognome', 'nome', 'codice_fiscale', 'data_nascita', 'luogo_nascita', 'cittadinanza', 'indirizzo', 'comune', 'email', 'telefono', 'cellulare', 'matricola', 'codice_sidi']);
        foreach (['provincia_nascita' => 2, 'provincia' => 2, 'cap' => 5, 'sesso' => 1] as $c => $l) {
            if (($r[$c] ?? '') !== '') {
                $dati[$c] = strtoupper(Str::limit($r[$c], $l, ''));
            }
        }
        if (($r['irc'] ?? '') !== '') {
            // Un semplice "no" non cancella la scelta già indicata dalla segreteria.
            $scelta = self::religione($r['irc']);
            $dati += $scelta === 'non_avvale' ? ['irc' => false] : ['religione' => $scelta];
        }
        [$alunno, $nuovo] = $this->salva(Alunno::class, $r['codice_fiscale'] ?? null, $dati);
        if (isset($r['_classe_id'])) {
            self::iscrivi($alunno, Classe::find($r['_classe_id']), isset($r['_gruppo_id']) ? GruppoClasse::find($r['_gruppo_id']) : null);
        }
        foreach (['gen1', 'gen2'] as $g) {
            if (($r["{$g}_cognome"] ?? '') === '' || ($r["{$g}_nome"] ?? '') === '') {
                continue;
            }
            $genitore = array_filter(['cognome' => $r["{$g}_cognome"], 'nome' => $r["{$g}_nome"], 'codice_fiscale' => $r["{$g}_cf"] ?? null, 'email' => $r["{$g}_email"] ?? null, 'telefono' => $r["{$g}_telefono"] ?? null]);
            // Un genitore già collegato ma ancora senza codice fiscale si completa.
            if ($gen = self::daCompletare($alunno, $genitore['cognome'], $genitore['nome'], $genitore['codice_fiscale'])) {
                $this->aggiorna($gen, $genitore);
            } else {
                $gen = $this->salva(Genitore::class, $genitore['codice_fiscale'], $genitore)[0];
            }
            $alunno->genitori()->syncWithoutDetaching([$gen->id]);
        }

        return $nuovo;
    }

    private function docente(array $r): bool
    {
        $dati = $this->valori($r, ['cognome', 'nome', 'codice_fiscale', 'data_nascita', 'email', 'telefono']);
        $dati['tempo_determinato'] = $r['_determinato'];
        if (isset($r['_classe_concorso_id'])) {
            $dati['classe_concorso_id'] = $r['_classe_concorso_id'];
        }
        [$d, $nuovo] = $this->salva(Docente::class, $r['codice_fiscale'] ?? null, $dati);
        if ($r['_determinato']) {
            $d->contratti()->firstOrCreate(['dal' => $r['contratto_dal'], 'al' => $r['contratto_al']], [
                'tipo' => str_ends_with($r['contratto_al'], '-08-31') ? 'annuale' : (str_ends_with($r['contratto_al'], '-06-30') ? 'termine_attivita' : 'breve'),
                'classe_concorso_id' => $r['_classe_concorso_id'] ?? null,
                'ore_settimanali' => max(1, min(24, (int) ($r['ore'] ?? 18) ?: 18)),
            ]);
        }

        return $nuovo;
    }

    /** Iscrive l'alunno alla classe chiudendo l'eventuale iscrizione aperta nello stesso anno. */
    public static function iscrivi(Alunno $alunno, Classe $classe, ?GruppoClasse $gruppo = null, ?Carbon $dal = null): void
    {
        $aperta = Iscrizione::where('alunno_id', $alunno->id)->whereNull('al')
            ->whereHas('classe', fn ($q) => $q->where('anno_scolastico_id', $classe->anno_scolastico_id))->first();
        if ($aperta?->classe_id === $classe->id) {
            if ($gruppo) {
                $aperta->update(['gruppo_id' => $gruppo->id]);
                $alunno->unsetRelation('iscrizioneCorrente');
            }

            return;
        }
        $inizio = $classe->annoScolastico->inizio;
        $dal ??= $aperta ? today()->max($inizio) : $inizio;
        $aperta?->update(['al' => $dal->copy()->subDay(), 'motivo_uscita' => 'Cambio classe']);
        Iscrizione::updateOrCreate(['alunno_id' => $alunno->id, 'classe_id' => $classe->id], ['dal' => $dal, 'al' => null, 'motivo_uscita' => null, 'gruppo_id' => $gruppo?->id]);
        $alunno->unsetRelation('iscrizioneCorrente');
    }
}
