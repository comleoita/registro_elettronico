<?php

namespace App\Services\Erasmus;

use App\Models\Erasmus\Mobilita;
use App\Models\Erasmus\Progetto;
use App\Models\Erasmus\Spesa;
use App\Models\Impostazione;

/** Contributo europeo previsto, con i costi unitari della guida. È una stima: vale la convenzione firmata. */
class Contributo
{
    /** Fino a questo giorno si paga la quota intera di soggiorno. */
    private const INTERA = 14;

    /** Azioni finanziate a costi unitari per partecipante; i partenariati ricevono somme forfettarie. */
    public const A_COSTI_UNITARI = ['ka121', 'ka122', 'consorzio'];

    /** Importi in uso: quelli della scuola, dove li ha cambiati, altrimenti quelli del registro. */
    public function importi(): array
    {
        return once(function () {
            $suoi = json_decode((string) impostazione('erasmus_importi'), true) ?: [];

            return array_replace_recursive(collect(config('erasmus'))->only(['anno', 'viaggio', 'soggiorno', 'importi'])->all(), $suoi);
        });
    }

    public function salva(array $importi): void
    {
        Impostazione::scrivi('erasmus_importi', json_encode($importi, JSON_UNESCAPED_UNICODE));
    }

    /** Giorni pagati per il soggiorno: attività più viaggio, al massimo 2 giorni o 6 con mezzi a basse emissioni. */
    public function giorni(Mobilita $m): int
    {
        return $m->giorni + min($m->giorni_viaggio, $m->verde ? 6 : 2);
    }

    /** @return array<string, float> importo per ogni categoria di bilancio */
    public function mobilita(Mobilita $m, int $precedenti = 0): array
    {
        $i = $this->importi();
        $tutti = $m->partecipanti;
        $chi = $tutti->where('ruolo', 'partecipante');
        $n = $chi->count();
        $accompagnano = $tutti->count() - $n;
        [, $destinatari, , , $organizzativo] = Mobilita::TIPI[$m->tipo];
        if ($m->tipo === 'visita') {
            return $n ? ['visita' => (float) $n * $i['importi']['visita']] : [];
        }
        if (! $n || ! $organizzativo) {
            return [];
        }
        $v = ['organizzativo' => $this->organizzativo($organizzativo, $n, $precedenti)];
        if ($m->tipo !== 'tirocinante') {
            $fascia = $i['viaggio'][$m->distanza] ?? null;
            $v['viaggio'] = $fascia ? $fascia[$m->verde ? 1 : 2] * ($n + $accompagnano) : 0;
            $gruppo = config("erasmus.paesi.{$m->paese}.1");
            $quota = fn (string $categoria) => $gruppo ? $this->soggiorno($i['soggiorno'][$categoria][$gruppo], $this->giorni($m)) : 0;
            $v['soggiorno'] = $quota($destinatari === 'alunni' ? 'alunni' : 'personale') * $n + $quota('personale') * $accompagnano;
        }
        if ($m->tipo === 'corso') {
            $v['corso'] = $i['importi']['corso'] * min($m->giorni_corso ?? $m->giorni, 10) * $n;
        }
        if (in_array($m->tipo, ['affiancamento', 'insegnamento', 'tirocinante', 'breve', 'lunga'], true)) {
            $v['lingua'] = $i['importi']['lingua'] * ($chi->where('lingua', true)->count() + ($m->tipo === 'lunga' ? $n : 0));
        }
        $v['inclusione'] = $i['importi']['inclusione'] * $chi->where('minori_opportunita', true)->count();

        return array_filter(array_map('floatval', $v));
    }

    private function soggiorno(array $quote, int $giorni): float
    {
        return min($giorni, self::INTERA) * $quote[0] + max(0, $giorni - self::INTERA) * $quote[1];
    }

    /** Dal centounesimo partecipante dello stesso tipo la quota si riduce. */
    private function organizzativo(string $tipo, int $n, int $precedenti): float
    {
        $i = $this->importi()['importi'];
        if ($tipo !== 'medio') {
            return $n * $i["organizzativo_$tipo"];
        }
        $interi = max(0, min($n, 100 - $precedenti));

        return $interi * $i['organizzativo_medio'] + ($n - $interi) * $i['organizzativo_ridotto'];
    }

    /**
     * Previsto e speso di tutto il progetto.
     *
     * @return array{mobilita: array<int, float>, voci: array<string, array{previsto: float, speso: float}>, previsto: float, speso: float, resta: ?float, corsi: ?array{importo: float, limite: float}}
     */
    public function progetto(Progetto $p): array
    {
        $p->loadMissing(['mobilita.partecipanti', 'spese']);
        $voci = array_fill_keys(array_keys(Spesa::VOCI), ['previsto' => 0.0, 'speso' => 0.0]);
        $per = $visti = [];
        $corsi = 0.0;
        if (in_array($p->tipo, self::A_COSTI_UNITARI, true)) {
            foreach ($p->mobilita->where('stato', '!=', 'annullata') as $m) {
                $v = $this->mobilita($m, $visti[$m->tipo] ?? 0);
                $visti[$m->tipo] = ($visti[$m->tipo] ?? 0) + $m->partecipanti->where('ruolo', 'partecipante')->count();
                $per[$m->id] = array_sum($v);
                $corsi += $m->tipo === 'corso' ? $per[$m->id] : 0;
                foreach ($v as $voce => $importo) {
                    $voci[$voce]['previsto'] += $importo;
                }
            }
        }
        foreach ($p->spese as $s) {
            $voci[$s->voce]['speso'] += (float) $s->importo;
        }
        $speso = array_sum(array_column($voci, 'speso'));
        $c = (float) $p->contributo;

        return [
            'mobilita' => $per, 'voci' => array_filter($voci, fn ($v) => $v['previsto'] || $v['speso']), 'previsto' => array_sum(array_column($voci, 'previsto')), 'speso' => $speso,
            'resta' => $c ? $c - $speso : null,
            'corsi' => $c && $corsi ? ['importo' => $corsi, 'limite' => $c <= 50000 ? 20000.0 : $c * .4] : null,
        ];
    }
}
