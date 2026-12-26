<?php

namespace App\Models;

use App\Models\Concerns\Tracciabile;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Tipo di riunione: chi si convoca, ordine del giorno, modelli e firma proposti. */
class TipoRiunione extends Model
{
    use Tracciabile;

    protected $table = 'riunioni_tipi';

    protected $guarded = ['id'];

    /** nome, ambito, gruppi convocati, dirigente come presidente, ordine del giorno */
    private const FORNITI = [
        ['Consiglio di classe', 'classe', ['classe_docenti'], false, "Andamento didattico e disciplinare\nVarie ed eventuali"],
        ['Consiglio di classe con i rappresentanti', 'classe', ['classe_docenti', 'classe_rappresentanti'], false, "Andamento didattico e disciplinare\nProposte dei rappresentanti\nVarie ed eventuali"],
        ['Consiglio di interclasse', 'istituto', [], false, "Andamento didattico delle classi\nVarie ed eventuali"],
        ['Consiglio di intersezione', 'istituto', [], false, "Andamento delle attività educative\nVarie ed eventuali"],
        ['Collegio dei docenti', 'istituto', ['docenti'], true, "Approvazione del verbale della seduta precedente\nComunicazioni del Dirigente scolastico\nVarie ed eventuali"],
        ['Dipartimento disciplinare', 'materia', ['materia_docenti'], false, "Programmazione comune\nProve e criteri di valutazione\nVarie ed eventuali"],
        ['Consiglio di istituto', 'istituto', ['dirigenza', 'consiglio_istituto'], false, "Approvazione del verbale della seduta precedente\nVarie ed eventuali"],
        ['Giunta esecutiva', 'istituto', ['dirigenza'], true, "Preparazione dei lavori del Consiglio di istituto\nVarie ed eventuali"],
        ['Gruppo di lavoro per l\'inclusione', 'istituto', ['dirigenza'], true, "Piano per l'inclusione\nVarie ed eventuali"],
        ['Altra riunione', 'istituto', [], false, null],
    ];

    protected function casts(): array
    {
        return ['gruppi' => 'array', 'con_dirigente' => 'boolean', 'di_sistema' => 'boolean', 'attivo' => 'boolean', 'scrutinio' => 'boolean'];
    }

    public static function installa(): void
    {
        self::withoutEvents(function () {
            foreach (self::FORNITI as [$nome, $ambito, $gruppi, $dirigente, $odg]) {
                self::firstOrCreate(['nome' => $nome, 'di_sistema' => true], ['ambito' => $ambito, 'gruppi' => $gruppi, 'con_dirigente' => $dirigente, 'odg' => $odg]);
            }
        });
    }

    public function modelloConvocazione(): BelongsTo
    {
        return $this->belongsTo(Modello::class);
    }

    public function modelloVerbale(): BelongsTo
    {
        return $this->belongsTo(Modello::class);
    }

    public function riunioni(): HasMany
    {
        return $this->hasMany(Riunione::class, 'tipo_id');
    }
}
