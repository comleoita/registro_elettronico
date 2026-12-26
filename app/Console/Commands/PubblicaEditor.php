<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class PubblicaEditor extends Command
{
    protected $signature = 'registro:editor';

    protected $description = 'Copia in public/vendor/tinymce i file dell\'editor installati da Composer';

    private const FILE = ['tinymce.min.js', 'license.md', 'themes/silver/theme.min.js', 'models/dom/model.min.js', 'icons/default/icons.min.js'];

    private const CARTELLE = ['skins/ui/oxide', 'skins/content/default', 'plugins/lists', 'plugins/link', 'plugins/table', 'plugins/image', 'plugins/code', 'plugins/wordcount'];

    public function handle(): int
    {
        $da = base_path('vendor/tinymce/tinymce');
        $a = public_path('vendor/tinymce');
        if (! is_dir($da)) {
            $this->error('TinyMCE non è installato: esegui composer install.');

            return self::FAILURE;
        }
        foreach (self::FILE as $f) {
            File::ensureDirectoryExists(dirname("$a/$f"));
            File::copy("$da/$f", "$a/$f");
        }
        foreach (self::CARTELLE as $c) {
            File::copyDirectory("$da/$c", "$a/$c");
        }
        $this->info('Editor pronto.');

        return self::SUCCESS;
    }
}
