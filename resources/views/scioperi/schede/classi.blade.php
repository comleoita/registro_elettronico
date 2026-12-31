@use('App\Models\Scioperi\ClasseSciopero')
<x-scheda titolo="Previsione per classe">
    <p>Si basa sull'orario, sulle assenze già registrate e su chi ha risposto. Le ore di chi non ha risposto sono incerte.</p>
    <ul class="legenda"><li><span class="stato stato-accolta">1ª</span> c'è un docente</li><li><span class="stato stato-inviata">1ª</span> incerta</li><li><span class="stato stato-respinta">1ª</span> manca il docente</li></ul>
    <form method="post" action="{{ route('scioperi.classi', $s) }}">@csrf @method('put')
        <x-tabella :colonne="['Classe', 'Ore', 'Che cosa fa la classe', 'Ora', 'In agenda']" vuoto="Nessuna lezione in orario in questo giorno.">
            @foreach ($classi as $r)
                @php
                    $id = $r->classe->id;
                    $d = $r->decisione;
                    $segni = ['coperta' => ['stato-accolta', 'c\'è un docente'], 'incerta' => ['stato-inviata', 'incerta'], 'mancante' => ['stato-respinta', 'manca il docente']];
                @endphp
                <tr><td><strong>{{ $r->classe->nome }}</strong>@if ($r->classe->sede)<br><small>{{ $r->classe->sede }}</small>@endif</td>
                    <td>@foreach ($r->ore as $n => $x)<span class="stato {{ $segni[$x][0] }}">{{ $n }}ª<span class="visually-hidden"> {{ $segni[$x][1] }}</span></span> @endforeach</td>
                    <td><select class="form-select" name="classi[{{ $id }}][decisione]" aria-label="Decisione per la {{ $r->classe->nome }}" @disabled(! $s->attivo())><option value="">Da decidere</option>@foreach (ClasseSciopero::DECISIONI as $k => $n)<option value="{{ $k }}" @selected(old("classi.$id.decisione", $d?->decisione) === $k)>{{ $n }}</option>@endforeach</select></td>
                    <td><select class="form-select" name="classi[{{ $id }}][ora]" aria-label="Ora per la {{ $r->classe->nome }}" @disabled(! $s->attivo())><option value=""></option>@foreach ($r->ore->keys() as $n)<option value="{{ $n }}" @selected((int) old("classi.$id.ora", $d?->ora) === $n)>{{ $n }}ª</option>@endforeach</select></td>
                    <td>{{ $d?->variazione_id ? 'Sì' : ($d && $d->decisione !== 'regolare' ? 'Non ancora' : '') }}</td></tr>
            @endforeach
        </x-tabella>
        <p class="small text-secondary">L'ora serve solo se la classe entra più tardi (prima ora di lezione) o esce prima (ultima ora di lezione). Le ore tolte non contano come assenze degli alunni.</p>
        @if ($s->attivo() && $classi->isNotEmpty())<button class="btn btn-primary btn-sm">Salva le decisioni</button>@endif
    </form>
    @if ($s->attivo() && $classi->contains(fn ($r) => $r->decisione && $r->decisione->decisione !== 'regolare' && ! $r->decisione->variazione_id))<div class="mt-3"><x-azione :url="route('scioperi.comunica', $s)" conferma="Scrivere le decisioni salvate nell'agenda delle classi? Le vedono subito studenti e genitori." classe="btn btn-outline-primary btn-sm">Scrivi in agenda</x-azione></div>@endif
</x-scheda>
