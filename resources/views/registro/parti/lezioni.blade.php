<x-scheda titolo="Lezioni e firme">
    <x-tabella :colonne="['Ora', 'Materia', 'Docente', 'Argomento e attività', '']">
        @foreach ($ore->where('numero', '<=', $ultima) as $o)
            @foreach ($lezioni[$o->numero] ?? [] as $l)
                <tr><td>@if ($loop->first){{ $o->numero }}ª <small class="text-secondary">{{ $o->inizio }}</small>@endif</td><td>{{ $l->materia_gruppo ?: 'Supplenza' }}{{ $l->materia || ! $l->gruppo ? '' : " ({$l->gruppo->nome})" }}</td>
                    <td>{{ $l->docente->nominativo }}@if ($l->tipo !== 'ordinaria') <span class="badge bg-secondary">{{ $l->tipo }}</span>@endif</td>
                    <td class="testo-libero">{{ $l->argomento }}@if ($l->educazione_civica) <span class="badge bg-primary">Ed. civica</span>@endif @if ($l->orientamento) <span class="badge bg-primary">Orientamento</span>@endif
                        @if ($l->tipo === 'sostegno' && ($diario = $sostegno[$l->docente_id.'-'.$l->ora] ?? null))<details class="mt-1"><summary class="small">Attività di sostegno, riservata</summary>@foreach ($diario as $s)<p class="mb-1"><strong>{{ $s->alunno->nominativo }}</strong>: {{ $s->testo }}</p>@endforeach</details>@endif</td>
                    <td>@if (! $bloccato && ($u->dirigenza() || $l->docente_id === $u->docente?->id))<x-azione :url="route('registro.eliminaLezione', $l)" metodo="delete" conferma="Annullare la firma?" classe="btn btn-link btn-xs">Annulla</x-azione>@endif</td></tr>
            @endforeach
            @if (! isset($lezioni[$o->numero]) || isset($previste[$o->numero]))
                @php($attese = collect($previste[$o->numero] ?? []))
                @php($mia = $attese->first(fn ($c) => $cattedre->contains($c)))
                <tr class="text-secondary"><td>@if (! isset($lezioni[$o->numero])){{ $o->numero }}ª <small>{{ $o->inizio }}</small>@endif</td><td>{{ $attese->map->materia_gruppo->join(', ') }}</td><td>{{ $attese->map(fn ($c) => $c->docente->nominativo)->join(', ') }}</td><td>Da firmare</td>
                    <td>@if ($puoFirmare && (! isset($lezioni[$o->numero]) || $mia))<button type="button" class="btn btn-primary btn-xs" data-modale="#modale-firma" data-dati="{{ json_encode(['campi' => ['ora' => $o->numero] + ($mia ? ['materia_id' => $mia->materia_id, 'gruppo_id' => $mia->gruppo_id, 'tipo' => $mia->sostegno() ? 'sostegno' : 'ordinaria'] : [])]) }}">Firma<span class="visually-hidden"> la {{ $o->numero }}ª ora</span></button>@endif</td></tr>
            @endif
        @endforeach
    </x-tabella>
    @if ($puoFirmare)<button type="button" class="btn btn-outline-primary btn-sm" data-modale="#modale-firma" data-dati="{{ json_encode(['campi' => ['ora' => $prossima ?? $ore->first()?->numero]]) }}">Firma un'altra ora</button>@endif
</x-scheda>
