<?php

namespace App\Http\Controllers\Minisiti;

use App\Http\Controllers\Controller;
use App\Models\Sito\Minisito;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Controlli comuni alla gestione dei minisiti. */
abstract class BaseController extends Controller
{
    protected const URL = '#^(https?://|mailto:|/(?![/\\\\]))[^\s\\\\]+$#i';

    protected function redige(Request $request, Minisito $m): void
    {
        $this->consenti($m->redige($request->user()));
    }

    protected function amministra(Request $request, Minisito $m): void
    {
        $this->consenti($m->amministra($request->user()));
    }

    /** Che cosa può aprire una voce di menu o un pulsante. @return array<string, string> */
    protected function destinazioni(Minisito $m): array
    {
        $g = $m->giornalino();

        return ['home' => 'Pagina iniziale', 'notizie' => $g ? 'Tutti gli articoli' : 'Elenco delle notizie']
            + ($g ? ['numeri' => 'Elenco dei numeri'] + collect($m->rubriche)->mapWithKeys(fn ($r) => ['r:'.$r['id'] => 'Rubrica: '.$r['nome']])->all() : [])
            + ['giochi' => 'Giochi']
            + $m->contenuti()->where('tipo', '!=', 'home')->whereIn('tipo', $m->tipi())->orderByDesc('tipo')->orderBy('titolo')->get()->each->setRelation('minisito', $m)->mapWithKeys(fn ($c) => ["c:{$c->id}" => $c->tipo('nome').': '.$c->titolo.($c->inLinea() ? '' : ' (non in linea)')])->all()
            + ['url' => 'Un altro indirizzo'];
    }

    /**
     * Righe "nome, che cosa apre, indirizzo" di menu, pulsanti e piè di pagina; quelle senza nome si ignorano.
     *
     * @return list<array{nome: string, apre: string, url?: string, sotto?: bool}>
     */
    protected function righe(Request $request, Minisito $m, string $campo, int $massimo): array
    {
        $dati = $request->validate([
            $campo => "nullable|array|max:$massimo", "$campo.*.nome" => 'nullable|string|max:60',
            "$campo.*.apre" => ['nullable', Rule::in(array_keys($this->destinazioni($m)))], "$campo.*.url" => ['nullable', 'string', 'max:500', 'regex:'.self::URL],
        ], ["$campo.*.url.regex" => 'L\'indirizzo deve iniziare con https://, oppure con / se è una pagina del sito della scuola.', "$campo.max" => "Al massimo $massimo voci."]);
        $righe = [];
        foreach (data_get($dati, $campo) ?? [] as $r) {
            if (trim((string) ($r['nome'] ?? '')) === '') {
                continue;
            }
            $r['apre'] ??= 'home';
            if ($r['apre'] === 'url' && empty($r['url'])) {
                throw ValidationException::withMessages([$campo => 'Scrivi l\'indirizzo da aprire con "'.$r['nome'].'".']);
            }
            $righe[] = ['nome' => $r['nome'], 'apre' => $r['apre']] + ($r['apre'] === 'url' ? ['url' => $r['url']] : []);
        }

        return $righe;
    }
}
