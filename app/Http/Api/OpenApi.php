<?php

namespace App\Http\Api;

use App\Services\AccessoUnico;

/** Descrizione OpenAPI 3.1 composta dal contratto. */
class OpenApi
{
    private const PERMESSI = [
        'tutti' => 'chiunque abbia un\'utenza', 'famiglia' => 'studenti e genitori', 'personale' => 'docenti, segreteria e dirigenza', 'insegnante' => 'docenti', 'conduce-corsi' => 'docenti e dirigenza', 'gestione' => 'segreteria e dirigenza', 'dirigenza' => 'dirigenza', 'dirigente' => 'dirigente',
    ];

    public static function permesso(string $p): string
    {
        return self::PERMESSI[$p] ?? $p;
    }

    public static function documento(): array
    {
        $e = AccessoUnico::emittente();
        $percorsi = [];
        foreach (Contratto::rotte() as $r) {
            $percorsi['/'.$r['percorso']][strtolower($r['metodo'])] = self::operazione($r);
        }

        return [
            'openapi' => '3.1.0',
            'info' => ['title' => 'Registro elettronico', 'version' => '1.0.0', 'summary' => 'API per l\'app della scuola', 'license' => ['name' => 'AGPL-3.0', 'identifier' => 'AGPL-3.0-only'],
                'description' => 'Ogni persona vede e fa soltanto ciò che può vedere e fare nelle pagine del registro. Le date sono AAAA-MM-GG, i momenti ISO 8601 con fuso orario, le ore OO:MM.'],
            'servers' => [['url' => $e.'/'.Contratto::PREFISSO]],
            'security' => [['accesso' => ['registro']]],
            'tags' => array_values(array_map(fn ($g) => ['name' => $g['nome'], 'description' => $g['descrizione']], Contratto::gruppi())),
            'paths' => $percorsi,
            'components' => [
                'securitySchemes' => ['accesso' => ['type' => 'oauth2', 'description' => 'Codice di autorizzazione con PKCE (S256) nel browser del telefono. Il token va nell\'intestazione Authorization: Bearer.',
                    'flows' => ['authorizationCode' => ['authorizationUrl' => $e.route('sso.autorizza', [], false), 'tokenUrl' => $e.route('sso.token', [], false), 'refreshUrl' => $e.route('sso.token', [], false), 'scopes' => ['registro' => 'Usare il registro a nome della persona']]]]],
                'schemas' => array_map(self::oggetto(...), Contratto::schemi()) + [
                    'Pagine' => self::oggetto(['pagina' => 'int', 'per_pagina' => 'int', 'totale' => 'int', 'pagine' => 'int']),
                    'Errore' => ['type' => 'object', 'required' => ['errore'], 'properties' => ['errore' => ['type' => 'object', 'required' => ['codice', 'messaggio', 'campi'], 'properties' => [
                        'codice' => ['type' => 'string', 'enum' => array_keys(Errori::CODICI)], 'messaggio' => ['type' => 'string', 'description' => 'Testo da mostrare'],
                        'campi' => ['type' => 'object', 'description' => 'Messaggi per ogni campo sbagliato', 'additionalProperties' => ['type' => 'array', 'items' => ['type' => 'string']]],
                        'indirizzo' => ['type' => 'string', 'format' => 'uri', 'description' => 'Pagina del sito in cui proseguire, solo con accesso_da_completare'],
                    ]]]],
                ],
                'responses' => collect(Errori::CODICI)->groupBy(0, true)->mapWithKeys(fn ($c, $stato) => ["Errore$stato" => ['description' => $c->map(fn ($x, $k) => "$k: $x[1]")->implode(' '), 'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/Errore']]]]])->all(),
            ],
        ];
    }

    private static function oggetto(array $campi, bool $arrivo = false): array
    {
        $obbligatori = $arrivo ? array_keys(array_filter($campi, fn ($c) => Contratto::leggi($c)['obbligatorio'])) : array_keys($campi);

        return array_filter(['type' => 'object', 'required' => array_values($obbligatori), 'properties' => (object) array_map(fn ($c) => (object) Contratto::schema($c), $campi)] + ($arrivo ? [] : ['additionalProperties' => false]), fn ($v) => $v !== []);
    }

    private static function operazione(array $r): array
    {
        preg_match_all('/\{(\w+)\}/', $r['percorso'], $m);
        $parametri = array_map(fn ($p) => ['name' => $p, 'in' => 'path', 'required' => true, 'schema' => isset($r['testi'][$p]) ? ['type' => 'string', 'enum' => $r['testi'][$p]] : ['type' => 'integer']], $m[1]);
        foreach ($r['query'] + ($r['pagine'] ? ['page' => 'int Pagina, da 1'] : []) as $nome => $tipo) {
            $parametri[] = array_filter(['name' => $nome, 'in' => 'query', 'required' => Contratto::leggi($tipo)['obbligatorio'], 'description' => Contratto::leggi($tipo)['testo'], 'schema' => (object) array_diff_key(Contratto::schema($tipo), ['description' => 1])], fn ($v) => $v !== '');
        }
        $file = $r['corpo'] && collect($r['corpo'])->contains(fn ($c) => str_contains(Contratto::leggi($c)['tipo'], 'file'));
        $corpo = $r['corpo'] ? ['requestBody' => ['content' => array_fill_keys($file ? ['multipart/form-data'] : ['application/json'], ['schema' => self::oggetto($r['corpo'], true)])]] : [];
        if ($r['scarica']) {
            $ok = ['description' => 'File', 'content' => [$r['scarica'] => (object) []]];
        } else {
            $dati = Contratto::schema($r['pagine'] ? "[{$r['risposta']}]" : $r['risposta']);
            $ok = ['description' => 'Riuscita', 'content' => ['application/json' => ['schema' => ['type' => 'object', 'required' => $r['pagine'] ? ['dati', 'meta'] : ['dati'], 'properties' => ['dati' => $dati] + ($r['pagine'] ? ['meta' => ['$ref' => '#/components/schemas/Pagine']] : [])]]]];
        }
        $errori = array_merge([401, 403], $m[1] ? [404] : [], $r['corpo'] || $r['metodo'] !== 'GET' ? [422] : [], [429, 503]);

        return ['tags' => [Contratto::gruppi()[$r['gruppo']]['nome']], 'operationId' => str_replace('.', '_', substr($r['nome'], 4)), 'summary' => $r['titolo'], 'description' => trim($r['note'].' Per: '.self::permesso($r['permesso']).'.')]
            + ($parametri ? ['parameters' => $parametri] : []) + $corpo
            + ['responses' => ['200' => $ok] + array_combine($errori, array_map(fn ($e) => ['$ref' => "#/components/responses/Errore$e"], $errori))];
    }
}
