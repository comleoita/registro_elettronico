<?php

namespace App\Services\Aule;

use App\Models\Aule\Spazio;
use Illuminate\Support\Collection;

/** Disegna un piano in SVG, per le pagine e per le stampe. I colori sono negli attributi: nei PDF gli stili non valgono. */
class Pianta
{
    /** Tipo di spazio => riempimento. */
    public const COLORI = [
        'perimetro' => '#ffffff', 'aula' => '#dbeafe', 'laboratorio' => '#dcf5e3', 'palestra' => '#fdebc8', 'altro' => '#ece4fa', 'corridoio' => '#f3f4f6', 'scala' => '#d5d9de',
        'ascensore' => '#c3c9d1', 'servizi' => '#e3f1f4', 'ufficio' => '#fbe6ea', 'tecnico' => '#e5e0d8',
    ];

    /** Unità del disegno per ogni metro. */
    private float $k = 1;

    /**
     * @param  Collection<int, Spazio>  $spazi  solo quelli che chi guarda può vedere
     * @param  callable(Spazio): (list<string>|null)  $testi  righe da scrivere in uno spazio, la prima in grassetto
     * @param  array{evidenzia?: ?int, indirizzo?: callable(Spazio): ?string, titolo?: string, gruppo?: string, scala?: float}  $opzioni
     *                                                                                                                                    Con "scala" le misure escono già ingrandite, con larghezza e altezza indicate: il motore dei PDF non ingrandisce il disegno da solo.
     */
    public function svg(Collection $spazi, callable $testi, array $opzioni = []): string
    {
        [$x, $y, $w, $h] = Geometria::riquadro($spazi->pluck('punti')->all(), 1);
        $this->k = $opzioni['scala'] ?? 1;
        $n = $this->n(...);
        // Il disegno si sposta nell'origine: il motore dei PDF non accetta un riquadro con coordinate negative.
        $px = fn (float $v) => $n($v - $x);
        $py = fn (float $v) => $n($v - $y);
        $ordine = array_flip(['perimetro', 'corridoio']);
        $r = '';
        foreach ($spazi->sortBy(fn ($s) => $ordine[$s->tipo] ?? 9) as $s) {
            $scelto = ($opzioni['evidenzia'] ?? null) === $s->id;
            $punti = implode(' ', array_map(fn ($p) => $px($p[0]).','.$py($p[1]), $s->punti));
            $g = '<polygon points="'.$punti.'" fill="'.($scelto ? '#0066cc' : self::COLORI[$s->tipo]).'" stroke="'.($s->tipo === 'perimetro' ? '#17324d' : '#455b71').'" stroke-width="'.$n($s->tipo === 'perimetro' ? 0.3 : 0.12).'"/>';
            if ($s->tipo === 'scala') {
                $g .= $this->gradini($s->punti, $px, $py);
            }
            foreach ($s->porte ?? [] as $p) {
                $g .= $this->porta($p, $s->punti, $px, $py);
            }
            $righe = array_values(array_filter($testi($s) ?? [], fn ($t) => $t !== null && $t !== ''));
            if ($righe) {
                $g .= $this->scritte($righe, $s->punti, $px, $py, $scelto ? '#ffffff' : '#17324d');
            }
            $url = isset($opzioni['indirizzo']) ? $opzioni['indirizzo']($s) : null;
            $r .= $url ? '<a href="'.e($url).'" aria-label="'.e(implode(', ', $righe)).'">'.$g.'</a>' : $g;
        }
        $misure = isset($opzioni['scala']) ? ' width="'.$n($w).'" height="'.$n($h).'"' : '';

        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 '.$n($w).' '.$n($h).'"'.$misure.(isset($opzioni['titolo']) ? ' role="img" aria-label="'.e($opzioni['titolo']).'"' : (isset($opzioni['gruppo']) ? ' role="group" aria-label="'.e($opzioni['gruppo']).'"' : '')).' class="pianta">'.$r.'</svg>';
    }

    private function n(float $metri): string
    {
        return rtrim(rtrim(number_format($metri * $this->k, 2, '.', ''), '0'), '.') ?: '0';
    }

    /** Righe di testo centrate, ridotte finché entrano nello spazio. */
    private function scritte(array $righe, array $punti, callable $px, callable $py, string $colore): string
    {
        [$cx, $cy] = Geometria::etichetta($punti);
        [, , $w, $h] = Geometria::riquadro([$punti]);
        $misura = fn (array $r) => max(0.35, min(1.3, 0.92 * $w / max(1, max(array_map(mb_strlen(...), $r)) * 0.6), 0.8 * $h / (count($r) * 1.25)));
        // Un nome di più parole va a capo se così si legge meglio.
        if (count($righe) === 1 && count($parole = explode(' ', $righe[0])) > 1) {
            for ($i = 1; $i < count($parole); $i++) {
                $due = [implode(' ', array_slice($parole, 0, $i)), implode(' ', array_slice($parole, $i))];
                $righe = $misura($due) > $misura($righe) ? $due : $righe;
            }
        }
        $alto = $misura($righe);
        $r = '';
        foreach ($righe as $i => $t) {
            // Lo spazio fra le righe tiene separate le parole anche per chi ascolta la pagina.
            $r .= ($i ? ' ' : '').'<text x="'.$px($cx).'" y="'.$py($cy + ($i - (count($righe) - 1) / 2) * $alto * 1.25 + $alto * 0.35).'" font-size="'.$this->n($i ? $alto * 0.85 : $alto).'" text-anchor="middle" font-family="DejaVu Sans, Titillium Web, sans-serif" fill="'.$colore.'"'.($i ? '' : ' font-weight="bold"').'>'.e($t).'</text>';
        }

        return $r;
    }

    private function gradini(array $punti, callable $px, callable $py): string
    {
        [$x, $y, $w, $h] = Geometria::riquadro([$punti]);
        $r = '';
        $lungo = max($w, $h);
        for ($i = 1; $i < min(12, $lungo / 0.4); $i++) {
            $d = $i * $lungo / min(12, $lungo / 0.4);
            [$a, $b] = $w > $h ? [[$x + $d, $y], [$x + $d, $y + $h]] : [[$x, $y + $d], [$x + $w, $y + $d]];
            $m = [($a[0] + $b[0]) / 2, ($a[1] + $b[1]) / 2];
            if (Geometria::dentro($m, $punti)) {
                $r .= '<line x1="'.$px($a[0]).'" y1="'.$py($a[1]).'" x2="'.$px($b[0]).'" y2="'.$py($b[1]).'" stroke="#8a96a3" stroke-width="'.$this->n(0.05).'"/>';
            }
        }

        return $r;
    }

    /** Un'apertura chiara nel muro. */
    private function porta(array $p, array $punti, callable $px, callable $py): string
    {
        [$a, $b] = Geometria::lato([$p['x'], $p['y']], $punti);
        $l = Geometria::distanza($a, $b) ?: 1;
        $dx = ($b[0] - $a[0]) / $l * $p['l'] / 2;
        $dy = ($b[1] - $a[1]) / $l * $p['l'] / 2;

        return '<line x1="'.$px($p['x'] - $dx).'" y1="'.$py($p['y'] - $dy).'" x2="'.$px($p['x'] + $dx).'" y2="'.$py($p['y'] + $dy).'" stroke="#ffffff" stroke-width="'.$this->n(0.3).'"/>'
            .'<line x1="'.$px($p['x'] - $dx).'" y1="'.$py($p['y'] - $dy).'" x2="'.$px($p['x'] + $dx).'" y2="'.$py($p['y'] + $dy).'" stroke="#b36000" stroke-width="'.$this->n(0.1).'"/>';
    }
}
