<?php

namespace Tests\Feature;

use App\Support\VideoEsterno;
use Tests\TestCase;

class VideoEsternoTest extends TestCase
{
    public function test_indirizzi_riconosciuti(): void
    {
        $yt = 'https://www.youtube-nocookie.com/embed/UFZO70gDQLI';
        foreach ([
            'https://www.youtube.com/watch?v=UFZO70gDQLI' => $yt, 'https://m.youtube.com/watch?app=x&v=UFZO70gDQLI&t=1m5s' => "$yt?start=65", 'https://youtu.be/UFZO70gDQLI?si=abc' => $yt,
            'https://youtube.com/shorts/UFZO70gDQLI' => $yt, 'https://www.youtube-nocookie.com/embed/UFZO70gDQLI?start=364' => "$yt?start=364",
            'https://vimeo.com/76979871' => 'https://player.vimeo.com/video/76979871?dnt=1', 'https://vimeo.com/76979871/abc123' => 'https://player.vimeo.com/video/76979871?dnt=1&h=abc123',
            'https://www.youtube.com/@canale' => null, 'https://www.youtube.com/playlist?list=PLN3niz' => null, 'https://finto.example/youtube.com/watch?v=UFZO70gDQLI' => null, 'https://youtube.com.finto.example/watch?v=UFZO70gDQLI' => null, 'testo' => null,
        ] as $url => $atteso) {
            $this->assertSame($atteso, VideoEsterno::lettore($url)['src'] ?? null, $url);
        }
    }

    public function test_solo_i_video_soli_su_una_riga(): void
    {
        $u = 'https://youtu.be/UFZO70gDQLI';
        foreach (["<p><a href=\"$u\" rel=\"noopener noreferrer\">Trailer</a></p>", "<p>$u</p>", "<p style=\"text-align: center\"><a href=\"$u\">$u</a>&nbsp;</p>"] as $p) {
            $this->assertStringContainsString('data-video=', $x = VideoEsterno::nelTesto("<p>Prima</p>$p<p>Dopo</p>"));
            $this->assertStringStartsWith('<p>Prima</p>', $x);
            $this->assertStringEndsWith('<p>Dopo</p>', $x);
        }
        foreach (["<p>Guarda <a href=\"$u\">qui</a> il video</p>", '<p><a href="https://altro.example/">Altro</a></p>', '<p>Ciao</p>'] as $p) {
            $this->assertSame($p, VideoEsterno::nelTesto($p));
        }
        $this->assertStringContainsString('&lt;b&gt;', VideoEsterno::nelTesto("<p><a href=\"$u\">&lt;b&gt;x</a></p>"));
        $this->assertSame('', VideoEsterno::nelTesto(null));
    }
}
