<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Blade;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/** Ogni vista deve compilare: due direttive attaccate possono rompere una pagina o finire nel testo. */
class SintassiVisteTest extends TestCase
{
    public function test_tutte_le_viste_compilano(): void
    {
        $errori = [];
        foreach (Finder::create()->files()->in(resource_path('views'))->name('*.blade.php') as $f) {
            $php = Blade::compileString($f->getContents());
            try {
                token_get_all($php, TOKEN_PARSE);
            } catch (\ParseError $e) {
                $errori[] = $f->getRelativePathname().': '.$e->getMessage();

                continue;
            }
            foreach (token_get_all($php) as $t) {
                if (is_array($t) && $t[0] === T_INLINE_HTML && preg_match('/@(if|else|elseif|endif|foreach|endforeach|unless|endunless|include)\b/', $t[1], $m)) {
                    $errori[] = $f->getRelativePathname().": resta {$m[0]} nel testo";
                }
            }
        }
        $this->assertSame([], $errori);
    }
}
