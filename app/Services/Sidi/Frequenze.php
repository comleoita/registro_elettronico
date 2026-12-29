<?php

namespace App\Services\Sidi;

use App\Models\Iscrizione;
use App\Support\CodiceFiscale;
use App\Support\Comuni;
use Illuminate\Support\Collection;

/**
 * Flusso 00NF: chi frequenta e chi se n'è andato. Tracciato "Flusso Frequenze, dettaglio" 2.0 del Ministero.
 * I campi sono indicati con il numero del documento; quelli non elencati restano vuoti.
 */
class Frequenze extends Flusso
{
    private const SCUOLA = [4001, 4026];

    private const ALUNNO = [16001, 16041];

    /** Il documento salta alcuni numeri: nel file non occupano posto. */
    private const CURRICULUM = [21001, 21071, [21021, 21068]];

    public static function nome(): string
    {
        return 'Frequenze';
    }

    public static function descrizione(): string
    {
        return 'Chi frequenta, in quale classe e con quale piano di studi, e chi si è trasferito o ha lasciato. Si manda a inizio anno. Non riguarda infanzia e corsi serali.';
    }

    public static function sigla(): string
    {
        return '00NF';
    }

    public static function versione(): string
    {
        return 'sidi_versione_frequenze';
    }

    public static function archivio(): string
    {
        return 'NUOVOAVVIOSCUOLA';
    }

    public function ammesse(Collection $classi): Collection
    {
        return $classi->values();
    }

    /** Nomi dei campi che il registro compila, per chi guarda le righe in Excel. */
    private const NOMI = [
        4002 => 'Codice fiscale scuola', 4004 => 'Codice meccanografico', 4005 => 'Codice comune', 4006 => 'Email', 4014 => 'Identificativo scuola', 4016 => 'Nome', 4017 => 'Ordine',
        16002 => 'Data di nascita', 16003 => 'Codice SIDI', 16004 => 'Codice fiscale provvisorio', 16011 => 'CAP', 16012 => 'Codice fiscale', 16013 => 'Cittadinanza', 16015 => 'Comune di nascita', 16016 => 'Cognome',
        16017 => 'Comune di residenza', 16024 => 'Identificativo studente', 16025 => 'Indirizzo', 16027 => 'Matricola', 16030 => 'Nome', 16032 => 'Identificativo scuola', 16033 => 'Sesso', 16036 => 'Stato di nascita',
        21001 => 'Data di iscrizione', 21002 => 'Data di uscita', 21004 => 'Anno di corso', 21006 => 'Ore settimanali', 21011 => 'Identificativo studente', 21012 => 'Anno scolastico', 21024 => 'Indirizzo di studio',
        21031 => 'Frequenta', 21039 => 'Motivo di uscita', 21054 => 'Progressivo', 21056 => 'Piano di studi', 21058 => 'Identificativo scuola', 21060 => 'Sezione', 21070 => 'Sede',
    ];

    /** @param array<int, string> $valori */
    private static function campi(array $intervallo, array $valori): array
    {
        $numeri = array_diff(range($intervallo[0], $intervallo[1]), $intervallo[2] ?? []);

        return array_map(fn ($n) => $valori[$n] ?? '', array_values($numeri));
    }

    protected function componi(string $scuola, Collection $classi): void
    {
        $prenotazione = (string) $this->codici->di('prenotazione', $scuola);
        $locale = $this->codici->locale($scuola);
        $comune = Comuni::codice((string) impostazione('istituto_comune'), impostazione('istituto_provincia') ?: null);
        if (! $comune) {
            $this->blocchi['Comune della scuola: manca o non è riconosciuto'] = auth()->user()?->dirigenza() ? route('impostazioni.istituto') : route('sidi.index');
        }
        $ordine = ['primaria' => 'EE', 'primo_grado' => 'MM', 'secondo_grado' => 'SS'][$classi->first()?->ordine] ?? '';
        $scuole = [self::campi(self::SCUOLA, [
            4002 => self::testo(impostazione('istituto_cf'), 16), 4004 => $scuola, 4005 => (string) $comune, 4006 => self::testo(impostazione('istituto_email'), 50),
            4014 => $prenotazione.$locale, 4016 => self::testo(impostazione('istituto_nome'), 80), 4017 => $ordine,
        ])];
        $iscrizioni = $this->iscrizioni($classi);
        $anni = Iscrizione::with('classe:id,anno_scolastico_id')->whereIn('alunno_id', $iscrizioni->pluck('alunno_id'))->get()->groupBy('alunno_id')->map(fn ($g) => $g->pluck('classe.anno_scolastico_id')->unique()->count());
        [$alunni, $curricoli] = [[], []];
        foreach ($iscrizioni as $i) {
            [$a, $c] = [$i->alunno, $i->classe];
            $errori = [];
            $cf = (string) $a->codice_fiscale;
            $provvisorio = CodiceFiscale::provvisorio($cf);
            if (! CodiceFiscale::valido($cf)) {
                $errori[] = $cf === '' ? 'manca il codice fiscale' : 'codice fiscale non valido';
            }
            $nascita = CodiceFiscale::dati($cf);
            $belfiore = $nascita['belfiore'] ?? '';
            $estero = str_starts_with($belfiore, 'Z');
            if (! $a->data_nascita) {
                $errori[] = 'manca la data di nascita';
            }
            if (! in_array($a->sesso, ['M', 'F'], true)) {
                $errori[] = 'manca il sesso';
            }
            $nato = $estero ? '' : ($belfiore ?: (string) Comuni::codice((string) $a->luogo_nascita, $a->provincia_nascita));
            $stato = $estero ? (string) $this->codici->stato($a->luogo_nascita) : '';
            if ($nato === '' && $stato === '') {
                $errori[] = $estero ? "manca il codice SIDI dello Stato di nascita ({$a->luogo_nascita})" : 'luogo di nascita non riconosciuto';
            }
            $residenza = Comuni::codice((string) $a->comune, $a->provincia);
            if (! $residenza) {
                $errori[] = $a->comune ? "comune di residenza non riconosciuto ({$a->comune})" : 'manca il comune di residenza';
            }
            $cittadinanza = $this->codici->stato($a->cittadinanza);
            if (! $cittadinanza) {
                $errori[] = $a->cittadinanza ? "manca il codice SIDI della cittadinanza ({$a->cittadinanza})" : 'manca la cittadinanza';
            }
            $indirizzo = $this->codici->indirizzo($c, $a);
            $piano = $this->codici->piano($c, $a);
            if ($c->ordine !== 'primaria') {
                $indirizzo ?: $errori[] = 'manca il codice SIDI dell\'indirizzo di studio';
                $piano ?: $errori[] = 'manca il codice SIDI del piano di studi';
            }
            $sede = $this->codici->sede($c);
            if (! $sede) {
                $errori[] = 'manca il codice SIDI della sede';
            }
            if ($errori) {
                $this->escludi($a, $c, $errori);

                continue;
            }
            $id = $prenotazione.$a->id;
            $frequenta = $i->al === null || $i->al->gte(today());
            $alunni[] = self::campi(self::ALUNNO, [
                16002 => $a->data_nascita->format('Y-m-d'), 16003 => (string) $a->codice_sidi, 16004 => $provvisorio ? '1' : '0', 16011 => self::testo($a->cap, 5), 16012 => $cf,
                16013 => $cittadinanza, 16015 => $nato, 16016 => strtoupper(self::testo($a->cognome, 40)), 16017 => $residenza, 16024 => $id, 16025 => self::testo($a->indirizzo, 50),
                16027 => self::testo($a->matricola, 16), 16030 => strtoupper(self::testo($a->nome, 40)), 16032 => $prenotazione.$locale, 16033 => $a->sesso, 16036 => $stato,
            ]);
            $curricoli[] = self::campi(self::CURRICULUM, [
                21001 => $i->dal->format('Y-m-d'), 21002 => $frequenta ? '' : $i->al->format('Y-m-d'), 21004 => (string) $c->anno, 21006 => (string) $c->orePer($a), 21011 => $id, 21012 => self::anno($c),
                21024 => (string) $indirizzo, 21031 => $frequenta ? '1' : '0', 21039 => $frequenta ? '' : (self::interrotta($i) ? '4' : '1'),
                21054 => str_pad((string) ($anni[$a->id] ?? 1), 4, '0', STR_PAD_LEFT), 21056 => (string) $piano, 21058 => $prenotazione.$locale, 21060 => self::testo($c->sezione, 4), 21070 => $sede,
            ]);
        }
        $senza = collect($alunni)->filter(fn ($r) => $r[2] === '')->count();
        if ($senza) {
            $this->avvisi[] = $senza === 1 ? '1 studente non ha ancora il codice SIDI: va bene solo se entra nel sistema per la prima volta.' : "$senza studenti non hanno ancora il codice SIDI: va bene solo se entrano nel sistema per la prima volta.";
        }
        $this->alunni = count($alunni);
        $numeri = fn (array $x) => array_map(fn ($n) => trim($n.' '.(self::NOMI[$n] ?? '')), array_values(array_diff(range($x[0], $x[1]), $x[2] ?? [])));
        $this->strutture = [
            '001TB_USR_USER.TXT' => ['colonne' => $numeri(self::SCUOLA), 'righe' => $scuole],
            '002TB_ALU_ALUNNI.TXT' => ['colonne' => $numeri(self::ALUNNO), 'righe' => $alunni],
            '003TB_ALU_SIT.TXT' => ['colonne' => $numeri(self::CURRICULUM), 'righe' => $curricoli],
        ];
    }

    /** Ha smesso di studiare, invece di passare a un'altra scuola. */
    public static function interrotta(Iscrizione $i): bool
    {
        $m = (string) $i->motivo_uscita;

        return ! preg_match('/trasf|altra scuola|altro istituto/i', $m) && preg_match('/abbandon|interr|ritir|cessat|dispers/i', $m) === 1;
    }
}
