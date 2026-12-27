<?php

namespace App\Services;

use App\Models\Alunno;
use App\Models\Attestato;
use App\Models\Impostazione;
use App\Models\Incarico;
use App\Models\Scrutinio;
use App\Support\CreditoScolastico;

/**
 * Criteri con cui il Consiglio di classe sceglie fra minimo e massimo della fascia di credito.
 *
 * La legge fissa la fascia (Allegato A del D.Lgs. 62/2017) e il comportamento minimo per il massimo (art. 15, comma 2-bis);
 * tutto il resto lo delibera il Collegio dei docenti e lo riporta qui la dirigenza.
 */
class CriteriCredito
{
    /** Criteri che il registro sa verificare da solo. */
    public const AUTOMATICI = [
        'decimale' => 'Media con parte decimale pari o superiore a 0,5',
        'rappresentante' => 'Rappresentante di classe, di istituto o in altri organi della scuola',
        'attivita' => 'Attività extrascolastica della scuola con attestato',
        'frequenza' => 'Frequenza assidua',
    ];

    private const CARICHE = ['rappresentante_studenti', 'rappresentante_istituto', 'consulta', 'consiglio_istituto', 'organo_garanzia'];

    /** @return array{attivi: list<string>, assenze: int, altri: list<string>, minimo: int, sospesi_minimo: bool} */
    public function regole(): array
    {
        return (json_decode((string) impostazione('credito_regole'), true) ?: [])
            + ['attivi' => ['decimale', 'rappresentante', 'attivita'], 'assenze' => 10, 'altri' => [], 'minimo' => 1, 'sospesi_minimo' => false];
    }

    public function salva(array $regole): void
    {
        Impostazione::scrivi('credito_regole', json_encode($regole, JSON_UNESCAPED_UNICODE));
    }

    /** @return list<string> criteri che il Consiglio può indicare */
    public function elenco(): array
    {
        $r = $this->regole();

        return [...array_map(fn ($k) => $this->testo($k), array_values(array_intersect(array_keys(self::AUTOMATICI), $r['attivi']))), ...$r['altri']];
    }

    private function testo(string $chiave): string
    {
        return self::AUTOMATICI[$chiave].($chiave === 'frequenza' ? " (assenze non oltre il {$this->regole()['assenze']}%)" : '');
    }

    /** @return list<string> criteri che risultano soddisfatti dai dati del registro */
    public function risultano(Scrutinio $s, Alunno $a, ?float $media, float $assenze): array
    {
        $anno = $s->classe->annoScolastico;
        $r = $this->regole();
        $prove = [
            'decimale' => fn () => CreditoScolastico::decimale($media),
            'rappresentante' => fn () => $a->user_id && Incarico::where('user_id', $a->user_id)->whereIn('tipo', self::CARICHE)->where('dal', '<=', $anno->fine->format('Y-m-d'))
                ->where(fn ($q) => $q->whereNull('al')->orWhere('al', '>=', $anno->inizio->format('Y-m-d')))
                ->where(fn ($q) => $q->whereIn('tipo', Incarico::pluriennali())->orWhere('anno_scolastico_id', $anno->id))->exists(),
            'attivita' => fn () => Attestato::where(['alunno_id' => $a->id, 'anno_scolastico_id' => $anno->id])->whereNotNull('emesso_il')->whereNull('annullato_il')->exists(),
            'frequenza' => fn () => $assenze <= $r['assenze'],
        ];

        return array_values(array_map(fn ($k) => $this->testo($k), array_filter(array_keys(self::AUTOMATICI), fn ($k) => in_array($k, $r['attivi'], true) && $prove[$k]())));
    }

    public function bastano(array $criteri): bool
    {
        return count($criteri) >= $this->regole()['minimo'];
    }

    /** Spiega perché un credito non è ammesso; null se va bene. */
    public function errore(int $anno, ?float $media, ?int $comportamento, int $credito, array $criteri): ?string
    {
        $banda = CreditoScolastico::banda($anno, $media);
        if (! $banda) {
            return 'la media non rientra in alcuna fascia';
        }
        if (! in_array($credito, $banda, true)) {
            return "con questa media si può scegliere solo fra {$banda[0]} e {$banda[1]}";
        }
        if ($credito === $banda[1] && CreditoScolastico::massimo($anno, $media, $comportamento) !== $credito) {
            return "il massimo della fascia ({$banda[1]}) richiede almeno 9 in comportamento";
        }
        if ($credito === $banda[1] && ! $this->bastano($criteri)) {
            $n = $this->regole()['minimo'];

            return "per il massimo della fascia ({$banda[1]}) indica almeno ".($n === 1 ? 'un criterio' : "$n criteri").' fra quelli della scuola';
        }

        return null;
    }
}
