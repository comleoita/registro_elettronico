<?php

namespace App\Support;

use App\Models\Impostazione;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Testata dei documenti in PDF, composta a riquadri dalla dirigenza. Finché non se ne salva una vale quella iniziale.
 * Le posizioni in orizzontale sono in millimetri su un A4 in piedi e diventano percentuali: così la testata
 * occupa tutta la larghezza anche nei fogli in orizzontale.
 */
class Testata
{
    public const CHIAVE = 'documenti_testata';

    public const CARTELLA = 'istituto/testata';

    /** Larghezza utile di un A4 con i margini dei documenti, in millimetri. */
    public const LARGA = 182;

    public const ALTA = [10, 70];

    public const TIPI = ['raccolta', 'logo', 'immagine', 'testo', 'linea'];

    /**
     * Loghi già pronti: l'editor usa il disegno vettoriale in public/svg/loghi, i PDF la copia in resources/stampe/loghi
     * perché il motore dei PDF non disegna bene tutti gli SVG. Con il terzo valore il colore si può scegliere.
     */
    public const LOGHI = [
        'repubblica' => ['Emblema della Repubblica a colori', 'svg'], 'repubblica-tinta' => ['Emblema della Repubblica in un solo colore', 'svg', true],
        'mim' => ['Emblema e Ministero dell\'Istruzione e del Merito', 'svg'], 'ministero' => ['Scritta del Ministero', 'png'],
        'europa' => ['Bandiera dell\'Unione europea', 'svg'],
        'cofinanziato-it' => ['Cofinanziato dall\'Unione europea', 'svg'], 'cofinanziato-en' => ['Co-funded by the European Union', 'svg'],
        'finanziato-it' => ['Finanziato dall\'Unione europea', 'svg'], 'finanziato-en' => ['Funded by the European Union', 'svg'],
        'pnrr-futura' => ['PNRR Istruzione, Futura', 'svg'], 'italia-domani' => ['Italia Domani, PNRR', 'svg'],
    ];

    public const CARATTERI = ['sans' => 'DejaVu Sans', 'serif' => 'DejaVu Serif'];

    /** Gli stessi file usati per i PDF: l'editor va a capo negli stessi punti. */
    public const FONTI = ['DejaVuSans', 'DejaVuSans-Bold', 'DejaVuSans-Oblique', 'DejaVuSans-BoldOblique', 'DejaVuSerif', 'DejaVuSerif-Bold', 'DejaVuSerif-Italic', 'DejaVuSerif-BoldItalic'];

    /** Da completare a mano nei modelli: con questo segno la testata non si salva. */
    public const DA_COMPLETARE = '____';

    public static function leggi(): ?array
    {
        return json_decode((string) impostazione(self::CHIAVE), true) ?: null;
    }

    public static function scrivi(?array $doc): void
    {
        Impostazione::scrivi(self::CHIAVE, $doc ? json_encode($doc, JSON_UNESCAPED_UNICODE) : null);
        self::pulisci($doc);
    }

    /** Dati che si aggiornano da soli. Il dirigente non c'è: il suo nome dipende dalla data del documento e sta nella firma. */
    public static function dati(): array
    {
        $i = fn (string $k) => trim((string) impostazione($k));

        return [
            'nome_scuola' => ['Nome completo della scuola', nome_scuola()], 'denominazione' => ['Solo il nome', $i('istituto_nome')], 'tipo_scuola' => ['Tipo di scuola', $i('sito_tipo')],
            'indirizzo' => ['Indirizzo', $i('istituto_indirizzo')], 'comune' => ['CAP, comune e provincia', $i('istituto_comune')],
            'codice' => ['Codice meccanografico', $i('istituto_codice')], 'cf' => ['Codice fiscale', $i('istituto_cf')], 'ipa' => ['Codice IPA', $i('protocollo_ipa')],
            'telefono' => ['Telefono', $i('istituto_telefono')], 'email' => ['Email', $i('istituto_email')], 'pec' => ['PEC', $i('istituto_pec')],
            'sito' => ['Sito web', preg_replace('#^https?://#', '', rtrim((string) config('app.url'), '/'))], 'anno' => ['Anno scolastico in corso', (string) anno_corrente()?->nome],
        ];
    }

    /** Un pezzo fra due trattini sparisce se i suoi dati sono vuoti: niente "Tel." senza numero. */
    public static function testo(string $testo, array $valori): string
    {
        $righe = [];
        foreach (explode("\n", str_replace("\r", '', $testo)) as $riga) {
            $pezzi = [];
            foreach (explode(' - ', $riga) as $p) {
                preg_match_all('/\{([a-z_]+)\}/', $p, $m);
                $noti = array_filter($m[1], fn ($k) => array_key_exists($k, $valori));
                if (! $noti || array_filter($noti, fn ($k) => $valori[$k] !== '')) {
                    $pezzi[] = trim(preg_replace_callback('/\{([a-z_]+)\}/', fn ($x) => $valori[$x[1]] ?? $x[0], $p));
                }
            }
            if ($pezzi) {
                $righe[] = implode(' - ', $pezzi);
            }
        }

        return implode("\n", $righe);
    }

    /** @return array<string, array{nome: string, alta: float, blocchi: list<array>}> */
    public static function modelli(): array
    {
        $b = fn (string $tipo, float $x, float $y, float $w, float $h, array $altro = []) => compact('tipo', 'x', 'y', 'w', 'h') + $altro;
        $t = fn (string $testo, float $x, float $y, float $w, float $h, float $corpo, array $altro = []) => $b('testo', $x, $y, $w, $h, $altro + ['testo' => $testo, 'corpo' => $corpo, 'allinea' => 'center', 'carattere' => 'sans', 'colore' => '#1a1a1a']);
        $nero = ['grassetto' => true];
        $grigio = ['colore' => '#444444'];
        $sx = ['allinea' => 'left'];
        $linea = fn (float $y) => $b('linea', 0, $y, self::LARGA, 1, ['spesso' => 1.2, 'colore' => '#333333']);
        $contatti = "{indirizzo} - {comune}\nCod. mecc. {codice} - C.F. {cf} - Tel. {telefono} - {email} - {pec}";
        $lunghi = "{indirizzo} - {comune}\nCod. mecc. {codice} - C.F. {cf} - Tel. {telefono}\n{email} - {pec}";

        return [
            'iniziale' => ['nome' => 'Emblema e Ministero', 'alta' => 39, 'blocchi' => [$b('raccolta', 81, 0, 20, 15.5, ['nome' => 'repubblica']), $b('raccolta', 46, 16, 90, 6, ['nome' => 'ministero']), $t('{nome_scuola}', 0, 22.5, 182, 5.5, 12, $nero), $t($contatti, 0, 28.5, 182, 7, 7.5, $grigio), $linea(38)]],
            'logo' => ['nome' => 'Solo il logo della scuola', 'alta' => 28, 'blocchi' => [$b('logo', 0, 0, 32, 25), $t('{nome_scuola}', 36, 3, 146, 6.5, 14, $nero + $sx), $t($lunghi, 36, 11, 146, 11, 7.5, $grigio + $sx), $linea(27)]],
            'due' => ['nome' => 'Logo ed emblema ai lati', 'alta' => 30, 'blocchi' => [$b('logo', 0, 1, 28, 25), $b('raccolta', 46, 1, 90, 6, ['nome' => 'ministero']), $t('{nome_scuola}', 31, 8.5, 120, 5.5, 12, $nero), $t($lunghi, 31, 15, 120, 11, 7.5, $grigio), $b('raccolta', 154, 1, 28, 25, ['nome' => 'repubblica']), $linea(29)]],
            'ufficio' => ['nome' => 'Con l\'Ufficio scolastico', 'alta' => 45, 'blocchi' => [$b('raccolta', 81, 0, 20, 15.5, ['nome' => 'repubblica']), $b('raccolta', 46, 16, 90, 6, ['nome' => 'ministero']), $t('Ufficio Scolastico Regionale per '.self::DA_COMPLETARE, 0, 22.5, 182, 4.5, 9), $t('{nome_scuola}', 0, 28.5, 182, 5.5, 12, $nero), $t($contatti, 0, 34.5, 182, 7, 7.5, $grigio), $linea(44)]],
            'compatta' => ['nome' => 'Su poche righe', 'alta' => 17, 'blocchi' => [$b('raccolta', 0, 0, 14, 14, ['nome' => 'repubblica']), $t('{nome_scuola}', 18, 0.5, 164, 5, 11, $nero + $sx), $t($contatti, 18, 6.5, 164, 7, 7.5, $grigio + $sx), $linea(16)]],
        ];
    }

    /** Tiene solo le voci conosciute, dentro la testata e con immagini caricate davvero. */
    public static function valida(mixed $doc, bool $completa = true): array
    {
        $misura = fn (float $min, float $max) => ['required', 'numeric', "between:$min,$max"];
        $colore = ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'];
        $v = Validator::make(['doc' => is_array($doc) ? $doc : []], [
            'doc.alta' => $misura(...self::ALTA), 'doc.blocchi' => 'required|array|list|min:1|max:30', 'doc.blocchi.*' => 'array:id,tipo,x,y,w,h,testo,corpo,allinea,carattere,grassetto,corsivo,colore,file,nome,spesso',
            'doc.blocchi.*.tipo' => ['required', Rule::in(self::TIPI)], 'doc.blocchi.*.x' => $misura(0, self::LARGA), 'doc.blocchi.*.y' => $misura(0, self::ALTA[1]), 'doc.blocchi.*.w' => $misura(1, self::LARGA), 'doc.blocchi.*.h' => $misura(1, self::ALTA[1]),
            'doc.blocchi.*.testo' => 'nullable|string|max:1000', 'doc.blocchi.*.corpo' => 'nullable|numeric|between:5,40', 'doc.blocchi.*.allinea' => 'nullable|in:left,center,right', 'doc.blocchi.*.carattere' => ['nullable', Rule::in(array_keys(self::CARATTERI))],
            'doc.blocchi.*.grassetto' => 'nullable|boolean', 'doc.blocchi.*.corsivo' => 'nullable|boolean', 'doc.blocchi.*.colore' => $colore, 'doc.blocchi.*.spesso' => 'nullable|numeric|between:0.3,6',
            'doc.blocchi.*.nome' => ['nullable', 'required_if:doc.blocchi.*.tipo,raccolta', Rule::in(array_keys(self::LOGHI))],
            'doc.blocchi.*.file' => ['nullable', 'regex:/^[A-Za-z0-9]{40}\.(png|jpg)$/D'],
        ], ['doc.blocchi.required' => 'La testata è vuota: aggiungi almeno un elemento.', 'doc.blocchi.max' => 'La testata può avere al massimo 30 elementi.'],
            ['doc.alta' => 'altezza', 'doc.blocchi.*.colore' => 'colore', 'doc.blocchi.*.corpo' => 'grandezza del testo', 'doc.blocchi.*.testo' => 'testo', 'doc.blocchi.*.x' => 'posizione', 'doc.blocchi.*.y' => 'posizione', 'doc.blocchi.*.w' => 'larghezza', 'doc.blocchi.*.h' => 'altezza']);
        $doc = $v->validate()['doc'];
        $alta = round((float) $doc['alta'], 1);
        $blocchi = [];
        foreach ($doc['blocchi'] as $b) {
            [$x, $y, $w, $h] = array_map(fn ($k) => round((float) $b[$k], 1), ['x', 'y', 'w', 'h']);
            if ($x + $w > self::LARGA + 0.2 || $y + $h > $alta + 0.2) {
                throw ValidationException::withMessages(['testata' => 'Un elemento esce dalla testata: spostalo o aumenta l\'altezza.']);
            }
            $n = ['tipo' => $b['tipo'], 'x' => $x, 'y' => $y, 'w' => $w, 'h' => $h];
            if ($b['tipo'] === 'testo') {
                $n += ['testo' => trim((string) ($b['testo'] ?? '')), 'corpo' => round((float) ($b['corpo'] ?? 9), 1), 'allinea' => $b['allinea'] ?? 'left', 'carattere' => $b['carattere'] ?? 'sans', 'grassetto' => (bool) ($b['grassetto'] ?? false), 'corsivo' => (bool) ($b['corsivo'] ?? false), 'colore' => $b['colore'] ?? '#1a1a1a'];
                if ($completa && str_contains($n['testo'], self::DA_COMPLETARE)) {
                    throw ValidationException::withMessages(['testata' => 'Completa il testo dove ci sono i trattini "'.self::DA_COMPLETARE.'", poi salva.']);
                }
            } elseif ($b['tipo'] === 'linea') {
                $n += ['spesso' => round((float) ($b['spesso'] ?? 1), 1), 'colore' => $b['colore'] ?? '#333333'];
            } elseif ($b['tipo'] === 'raccolta') {
                $n += ['nome' => $b['nome']] + (isset(self::LOGHI[$b['nome']][2]) ? ['colore' => $b['colore'] ?? '#1a1a1a'] : []);
            } elseif ($b['tipo'] === 'immagine') {
                $n['file'] = $b['file'] ?? null;
                if ($completa && ! ($n['file'] && Storage::exists(self::CARTELLA.'/'.$n['file']))) {
                    throw ValidationException::withMessages(['testata' => 'Manca un\'immagine: caricala o togli il suo riquadro.']);
                }
            }
            $blocchi[] = $n;
        }

        return ['alta' => $alta, 'blocchi' => $blocchi];
    }

    /** @param float $k ingrandimento, per i manifesti in A3 */
    public static function html(array $doc, float $k = 1): string
    {
        $valori = array_map(fn ($d) => $d[1], self::dati());
        $mm = fn (float $v) => round($v * $k, 2).'mm';
        $html = '';
        foreach ($doc['blocchi'] as $b) {
            $dentro = match ($b['tipo']) {
                'testo' => nl2br(e(self::testo($b['testo'], $valori)), false),
                'linea' => '',
                default => self::immagine($b, $k),
            };
            $stile = 'position:absolute;left:'.round($b['x'] / self::LARGA * 100, 3).'%;top:'.$mm($b['y']).';width:'.round($b['w'] / self::LARGA * 100, 3).'%;';
            $stile .= match ($b['tipo']) {
                'testo' => "font-family:'".self::CARATTERI[$b['carattere'] ?? 'sans']."';font-size:".round($b['corpo'] * $k, 2)."pt;line-height:1.2;color:{$b['colore']};text-align:{$b['allinea']};".(($b['grassetto'] ?? false) ? 'font-weight:bold;' : '').(($b['corsivo'] ?? false) ? 'font-style:italic;' : ''),
                'linea' => $b['w'] >= $b['h'] ? 'border-top:'.round($b['spesso'] * $k, 2)."pt solid {$b['colore']};" : 'height:'.$mm($b['h']).';border-left:'.round($b['spesso'] * $k, 2)."pt solid {$b['colore']};",
                default => 'text-align:center;line-height:0;',
            };
            $html .= "<div style=\"$stile\">$dentro</div>";
        }

        return '<div class="testata-libera" style="position:relative;height:'.$mm($doc['alta']).';margin-bottom:'.round(10 * $k).'pt">'.$html.'</div>';
    }

    /** L'immagine sta tutta nel suo riquadro, al centro, senza deformarsi. */
    private static function immagine(array $b, float $k): string
    {
        $dati = match ($b['tipo']) {
            'raccolta' => isset(self::LOGHI[$b['nome']]) ? self::tingi(file_get_contents(resource_path("stampe/loghi/{$b['nome']}.png")), $b['colore'] ?? null) : null,
            'logo' => ($file = impostazione('istituto_logo')) ? Storage::get($file) : null,
            default => ($b['file'] ?? null) ? Storage::get(self::CARTELLA.'/'.$b['file']) : null,
        };
        $info = $dati ? @getimagesizefromstring($dati) : false;
        if (! $info || ! $info[0] || ! $info[1]) {
            return '';
        }
        $alta = min($b['h'], $b['w'] * $info[1] / $info[0]);
        $misure = 'height:'.round($alta * $k, 2).'mm;width:'.round($alta * $info[0] / $info[1] * $k, 2).'mm;margin-top:'.round(($b['h'] - $alta) / 2 * $k, 2).'mm';
        $nome = ['raccolta' => self::LOGHI[$b['nome'] ?? ''][0] ?? '', 'logo' => 'Logo della scuola'][$b['tipo']] ?? '';

        return '<img style="'.$misure.'" src="data:'.$info['mime'].';base64,'.base64_encode($dati).'" alt="'.e($nome).'">';
    }

    /** Il disegno in un solo colore ha una tavolozza di grigi: il nero diventa il colore scelto, il bianco resta. */
    private static function tingi(string $png, ?string $colore): string
    {
        if (! $colore || ! ($i = @imagecreatefromstring($png)) || imageistruecolor($i)) {
            return $png;
        }
        $c = sscanf($colore, '#%02x%02x%02x');
        for ($n = 0; $n < imagecolorstotal($i); $n++) {
            $luce = imagecolorsforindex($i, $n)['red'] / 255;
            imagecolorset($i, $n, ...array_map(fn ($v) => (int) round($v + (255 - $v) * $luce), $c));
        }
        ob_start();
        imagepng($i);

        return (string) ob_get_clean();
    }

    /** Le immagini non più usate si tolgono dopo un giorno: intanto qualcuno può averle in una prova non salvata. */
    private static function pulisci(?array $doc): void
    {
        $usate = array_column($doc['blocchi'] ?? [], 'file');
        foreach (Storage::files(self::CARTELLA) as $f) {
            if (! in_array(basename($f), $usate, true) && Storage::lastModified($f) < now()->subDay()->timestamp) {
                Storage::delete($f);
            }
        }
    }
}
