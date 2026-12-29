<?php

namespace App\Services\Sidi;

use App\Models\Alunno;
use App\Models\Classe;
use App\Models\Iscrizione;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/** Un file da caricare sul SIDI: raccoglie i dati, li controlla con le regole del Ministero e prepara le righe. */
abstract class Flusso
{
    /** Codice => classe. */
    public const TUTTI = ['frequenze' => Frequenze::class, 'scrutini' => Scrutini::class, 'esiti' => Esiti::class];

    /** Problemi che fermano tutto il file. @var array<string, string> testo => indirizzo della pagina dove si risolve */
    public array $blocchi = [];

    /** Problemi di un singolo studente, che resta fuori dal file. @var array<int, array{alunno: Alunno, classe: Classe, errori: list<string>}> */
    public array $esclusi = [];

    /** Cose da sapere che non fermano il file. @var list<string> */
    public array $avvisi = [];

    /** Nome del file => intestazioni e righe. @var array<string, array{colonne: list<string>, righe: list<list<string>>}> */
    public array $strutture = [];

    public int $alunni = 0;

    public function __construct(protected Codici $codici) {}

    abstract public static function nome(): string;

    abstract public static function descrizione(): string;

    /** Codice del flusso di quattro caratteri. */
    abstract public static function sigla(): string;

    /** Impostazione che contiene la versione certificata. */
    abstract public static function versione(): string;

    /** Nome del file compresso, se il Ministero ne prevede uno per il caricamento a mano. */
    abstract public static function archivio(): ?string;

    /** @return Collection<int, Classe> classi che possono stare in questo flusso */
    abstract public function ammesse(Collection $classi): Collection;

    abstract protected function componi(string $scuola, Collection $classi): void;

    /** Vero se all'inizio si propongono tutte le classi. */
    public static function proponeTutte(): bool
    {
        return true;
    }

    public static function crea(string $codice): self
    {
        abort_unless(isset(self::TUTTI[$codice]), 404);

        return app(self::TUTTI[$codice]);
    }

    public static function attivo(string $codice): bool
    {
        return $codice === 'frequenze' || modulo('registro');
    }

    public function prepara(string $scuola, Collection $classi): static
    {
        $manca = fn (string $k) => $this->blocchi['Manca: '.lcfirst(Codici::PACCHETTO[$k][0])] = route('sidi.codici').'#pacchetto';
        foreach (['sidi_fornitore', static::versione()] as $k) {
            if (! impostazione($k)) {
                $manca($k);
            }
        }
        if (! $this->codici->di('prenotazione', $scuola)) {
            $this->blocchi["Manca: codice di prenotazione di $scuola"] = route('sidi.codici').'#prenotazione';
        }
        if (! preg_match('/^[A-Z]{4}[A-Z0-9]{6}$/', $scuola)) {
            $this->blocchi['Codice meccanografico della scuola: non è di 10 caratteri'] = route('sidi.codici').'#scuola';
        }
        if ($classi->isEmpty()) {
            $this->blocchi['Scegli almeno una classe'] = '#classi';
        }
        $this->componi($scuola, $classi);
        if (! $this->alunni) {
            $this->blocchi['Non c\'è nessuno studente da comunicare'] = '#esclusi';
        }

        return $this;
    }

    protected function escludi(Alunno $a, Classe $c, array $errori): void
    {
        $this->esclusi[$a->id] = ['alunno' => $a, 'classe' => $c, 'errori' => array_values(array_unique($errori))];
    }

    /** Anno in cui comincia l'anno scolastico: 2026 per il 2026/2027. */
    protected static function anno(Classe $c): string
    {
        return $c->annoScolastico->inizio->format('Y');
    }

    /**
     * Ultima iscrizione di ogni studente nelle classi indicate; chi è passato a un'altra classe della scuola sta in quella nuova.
     *
     * @return Collection<int, Iscrizione>
     */
    protected function iscrizioni(Collection $classi): Collection
    {
        $anno = $classi->first()?->dellAnno();

        return ! $anno ? collect() : Iscrizione::with('alunno')->whereIn('classe_id', $anno)->orderBy('dal')->orderBy('id')->get()->keyBy('alunno_id')
            ->filter(fn ($i) => $classi->contains('id', $i->classe_id))->sortBy(fn ($i) => Str::ascii($i->alunno->nominativo))
            ->each(fn ($i) => $i->setRelation('classe', $classi->firstWhere('id', $i->classe_id)))->values();
    }

    /** Il tracciato è ASCII e usa la barra verticale come separatore. */
    public static function testo(mixed $v, int $massimo): string
    {
        // Le lettere accentate diventano lettera più apostrofo, come nei documenti dell'anagrafe.
        $t = preg_replace('/([aeiouAEIOU])\x{0300}|([aeiouAEIOU])\x{0301}/u', "$1$2'", \Normalizer::normalize((string) $v, \Normalizer::FORM_D));
        $t = preg_replace('/[^\x20-\x7e]/', '', Str::ascii(preg_replace('/\s+/u', ' ', $t)));

        return substr(trim(str_replace('|', ' ', $t)), 0, $massimo);
    }

    /** Ogni campo è seguito dal separatore, compreso l'ultimo. */
    public static function riga(array $campi): string
    {
        return implode('|', $campi)."|\r\n";
    }

    /** Parte iniziale, uguale per tutti i file del pacchetto. */
    public function prefisso(string $scuola, string $anno, string $momento): string
    {
        return $scuola.$this->codici->di('prenotazione', $scuola).$this->codici->locale($scuola).$anno.static::sigla().impostazione('sidi_fornitore').impostazione(static::versione()).$momento;
    }
}
