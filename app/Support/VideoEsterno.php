<?php

namespace App\Support;

use App\Services\Importa\Html;

/** Video di YouTube e Vimeo nelle pagine pubbliche. Il lettore si carica solo quando il visitatore lo chiede. */
class VideoEsterno
{
    /** Un paragrafo che contiene solo un collegamento, o solo un indirizzo. */
    private const DA_SOLO = '#<p\b[^>]*>(?:\s|&nbsp;|\x{A0})*(?:<a\b[^>]*\bhref="([^"]+)"[^>]*>((?:(?!</a>|<img\b).)*)</a>|(https?://[^\s<]+))(?:\s|&nbsp;|\x{A0}|<br\s*/?>)*</p>#isu';

    /** @return ?array{src: string, servizio: string} */
    public static function lettore(string $url): ?array
    {
        $p = parse_url($url) ?: [];
        $host = preg_replace('/^(www|m|music)\./', '', strtolower($p['host'] ?? ''));
        parse_str($p['query'] ?? '', $q);
        $via = $p['path'] ?? '';
        if (in_array($host, ['youtube.com', 'youtube-nocookie.com', 'youtu.be'], true)) {
            $id = $host === 'youtu.be' ? ltrim($via, '/') : (preg_match('#^/(?:embed|shorts|live)/([^/]+)#', $via, $m) ? $m[1] : ($via === '/watch' ? ($q['v'] ?? '') : ''));
            if (! is_string($id) || ! preg_match('/^[\w-]{11}$/', $id)) {
                return null;
            }
            $da = $q['start'] ?? $q['t'] ?? '';
            $da = is_string($da) && preg_match('/^(?:(\d+)h)?(?:(\d+)m)?(?:(\d+)s?)?$/', $da, $m) ? (int) ($m[1] ?? 0) * 3600 + (int) ($m[2] ?? 0) * 60 + (int) ($m[3] ?? 0) : 0;

            return ['src' => "https://www.youtube-nocookie.com/embed/$id".($da ? "?start=$da" : ''), 'servizio' => 'YouTube'];
        }
        // Un video non in elenco ha anche un codice, dopo il numero oppure in "h".
        if (in_array($host, ['vimeo.com', 'player.vimeo.com'], true) && preg_match('#^/(?:video/)?(\d+)(?:/(\w+))?/?$#', $via, $m)) {
            $h = $m[2] ?? $q['h'] ?? '';

            return ['src' => "https://player.vimeo.com/video/$m[1]?dnt=1".(is_string($h) && preg_match('/^\w+$/', $h) ? "&h=$h" : ''), 'servizio' => 'Vimeo'];
        }

        return null;
    }

    /** Nel testo già ripulito mette il lettore al posto dei collegamenti a un video che stanno da soli su una riga. */
    public static function nelTesto(?string $html): string
    {
        return (string) preg_replace_callback(self::DA_SOLO, function ($m) {
            $url = html_entity_decode($m[1] !== '' ? $m[1] : $m[3], ENT_QUOTES | ENT_HTML5);
            if (! self::lettore($url)) {
                return $m[0];
            }
            $nome = Html::piano($m[2]);

            return view('sito.parti.video', ['url' => $url, 'nome' => preg_match('#^https?://#i', $nome) ? '' : $nome])->render();
        }, (string) $html);
    }
}
