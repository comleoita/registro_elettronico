<?php

namespace App\Http\Controllers\Erasmus;

use App\Http\Controllers\Controller;
use App\Models\Erasmus\Candidatura;
use App\Models\Erasmus\Documento;
use App\Models\Erasmus\Mobilita;
use App\Models\Erasmus\Partecipante;
use App\Models\Erasmus\Progetto;
use App\Models\User;
use App\Services\Erasmus\Archivio;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class DocumentoController extends Controller
{
    /** Che cosa può caricare chi parte: i documenti del viaggio, non accordi o attestati ufficiali. */
    public const DEL_PARTECIPANTE = ['presenza', 'viaggio', 'spesa', 'altro'];

    private function puo(User $u, object $di, ?string $tipo = null): bool
    {
        return match (true) {
            $di instanceof Progetto => $di->contabilita($u),
            $di instanceof Mobilita => $di->progetto->contabilita($u) || $di->accompagna($u),
            $di instanceof Partecipante => $di->mobilita->progetto->contabilita($u) || ($di->suo($u) && in_array($tipo, self::DEL_PARTECIPANTE, true)),
            default => $di->suo($u) && $di->avviso->stato === 'aperto',
        };
    }

    public function store(Request $request, string $di, int $id, Archivio $archivio)
    {
        $oggetto = ['progetto' => Progetto::class, 'mobilita' => Mobilita::class, 'partecipante' => Partecipante::class, 'candidatura' => Candidatura::class][$di]::findOrFail($id);
        $dati = $request->validate(['tipo' => ['required', Rule::in(array_keys(Documento::TIPI[$di]))], 'file' => 'required|file|max:10240']);
        $u = $request->user();
        $this->consenti($this->puo($u, $oggetto, $dati['tipo']));
        $archivio->carica($oggetto, $dati['tipo'], $request->file('file'), $u, $u->vedeErasmus() && $request->boolean('protocolla'));

        return $this->fatto('Documento caricato.');
    }

    public function show(Request $request, Documento $documento, Archivio $archivio)
    {
        $this->consenti($documento->vede($request->user()));

        return $archivio->scarica($documento);
    }

    public function destroy(Request $request, Documento $documento, Archivio $archivio)
    {
        $u = $request->user();
        $gestisce = $documento->progettoDi()->contabilita($u);
        $this->consenti($gestisce || ($documento->autore_id === $u->id && $this->puo($u, $documento->soggetto, $documento->tipo)));
        $archivio->elimina($documento);

        return $this->fatto('Documento eliminato.');
    }
}
