<?php

namespace App\Models\Sito;

use App\Services\Importa\Html;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\Request;

/** Indirizzo del vecchio sito e dove si trova ora quel contenuto. */
class Reindirizzamento extends Model
{
    protected $table = 'sito_reindirizzamenti';

    protected $guarded = ['id'];

    public $timestamps = false;

    public function contenuto(): BelongsTo
    {
        return $this->belongsTo(Contenuto::class);
    }

    public function file(): BelongsTo
    {
        return $this->belongsTo(File::class);
    }

    /** I file di altri domini si riconoscono dall'indirizzo intero, quelli del sito dal solo percorso. */
    public static function chiave(string $url, ?string $sito = null): string
    {
        return sha1($sito && ! Html::stessoSito($url, $sito) ? $url : mb_strtolower(Html::percorso($url)));
    }

    public static function segna(string $url, string $sito, Importazione $i, ?Contenuto $c = null, ?File $f = null): void
    {
        self::updateOrCreate(['chiave' => self::chiave($url, $sito)], ['percorso' => mb_substr($url, 0, 1000), 'importazione_id' => $i->id, 'contenuto_id' => $c?->id, 'file_id' => $f?->id]);
    }

    /** Dove si trova ora l'indirizzo chiesto, se è pubblico; ciò che è ancora in bozza non si rivela. */
    public static function per(Request $request): ?string
    {
        return rescue(function () use ($request) {
            // Prima con i parametri (?p=12), poi senza: i collegamenti dei social ne aggiungono di propri.
            $r = self::whereIn('chiave', [self::chiave($request->fullUrl()), self::chiave($request->url())])->with('contenuto', 'file.contenuto')->first();
            $c = $r?->contenuto ?? $r?->file?->contenuto;

            return match (true) {
                ! $r || ! modulo('sito') || ($c && ! $c->inLinea()) => null,
                $r->contenuto !== null => $r->contenuto->url,
                default => $r->file ? url($r->file->indirizzo) : null,
            };
        }, null, false);
    }
}
