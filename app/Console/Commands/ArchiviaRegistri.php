<?php

namespace App\Console\Commands;

use App\Models\AnnoScolastico;
use App\Models\RegistroArchiviato;
use App\Services\ArchivioRegistri;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class ArchiviaRegistri extends Command
{
    protected $signature = 'registro:archivia {--anno= : Anno scolastico, per esempio 2026/2027 (predefinito: quello in corso)} {--cartella= : Copia anche i file, non cifrati, in questa cartella}';

    protected $description = 'Crea i PDF mancanti dell\'archivio di un anno scolastico';

    public function handle(ArchivioRegistri $archivio): int
    {
        ini_set('memory_limit', '1G');
        $anno = $this->option('anno') ? AnnoScolastico::firstWhere('nome', $this->option('anno')) : anno_corrente();
        if (! $anno) {
            $this->error('Anno scolastico non trovato.');

            return self::FAILURE;
        }
        $mancanti = $archivio->mancanti($anno);
        $this->withProgressBar($mancanti, fn ($voce) => $archivio->crea($anno, $voce));
        $this->newLine();
        $this->info("Anno {$anno->nome}: {$mancanti->count()} documenti creati.");
        if ($cartella = $this->option('cartella')) {
            foreach (RegistroArchiviato::with('classe')->where('anno_scolastico_id', $anno->id)->cursor() as $r) {
                $dove = rtrim($cartella, '/\\').'/'.Str::slug($anno->nome).'/'.Str::slug($r->classe ? $r->classe->anno.$r->classe->sezione : 'altro');
                is_dir($dove) || mkdir($dove, 0700, true);
                file_put_contents("$dove/{$r->id}-".ArchivioRegistri::nomeFile($r), $archivio->leggi($r));
            }
            $this->warn('I file copiati non sono cifrati: conservali in un luogo protetto.');
        }

        return self::SUCCESS;
    }
}
