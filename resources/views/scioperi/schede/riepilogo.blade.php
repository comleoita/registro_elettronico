@use('App\Models\Scioperi\Sciopero')
<div class="row">
    <div class="col-lg-6"><x-scheda titolo="Lo sciopero">
        <dl><dt>Sindacati</dt><dd class="testo-libero">{!! nl2br(e($s->sigle)) !!}</dd>@if ($s->motivazioni)<dt>Motivazioni</dt><dd>{!! nl2br(e($s->motivazioni)) !!}</dd>@endif
            <dt>Riguarda</dt><dd>{{ Sciopero::PERSONALE[$s->personale] }}, {{ mb_strtolower(Sciopero::DURATE[$s->durata]) }}</dd><dt>Assenze degli alunni</dt><dd>{{ Sciopero::ASSENZE[$s->assenze_alunni] }}</dd></dl>
        @if ($precedenti->isNotEmpty())<h3 class="h6">Scioperi precedenti nel registro</h3><ul class="mb-0">@foreach ($precedenti as $p)<li>{{ $p }}</li>@endforeach</ul>@endif
    </x-scheda></div>
    <div class="col-lg-6"><x-scheda titolo="Scadenze"><x-tabella :colonne="['Che cosa', 'Entro il', '']">
        @foreach ($scadenze as [$che, $entro, $fatto])<tr><td>{{ $che }}</td><td>@giorno($entro)</td><td>@if ($fatto)<span class="stato stato-accolta">Fatto</span>@elseif ($s->attivo() && $entro->lt(today()))<span class="stato stato-respinta">In ritardo</span>@endif</td></tr>@endforeach
    </x-tabella></x-scheda></div>
</div>
@if ($s->attivo())
<x-scheda titolo="Personale">
    @if ($s->invitati_il)
        <p>Avvisato il {{ $s->invitati_il->format('d/m/Y') }}, risposte fino al @giorno($s->risposte_entro). Rispondere non è obbligatorio: il registro non manda solleciti.</p>
        <ul class="legenda">@foreach ($conta as $n => $quanti)<li><strong>{{ $quanti }}</strong> {{ mb_strtolower($n) }}</li>@endforeach</ul>
    @else
        <p>Ogni persona riceve un avviso e può dire se aderisce, se non aderisce o se non ha deciso. Chi dichiara di aderire non può più cambiare.</p>
        <x-azione :url="route('scioperi.invita', $s)" conferma="Avvisare adesso tutto il personale interessato? Dopo non si potranno cambiare giorno, durata e personale." classe="btn btn-primary btn-sm">Avvisa il personale</x-azione>
    @endif
    @if ($s->circolare_personale_id)<a class="btn btn-outline-primary btn-sm" href="{{ route('circolari.show', $s->circolare_personale_id) }}">Apri la circolare al personale</a>@else<x-azione :url="route('scioperi.circolare', [$s, 'personale'])" classe="btn btn-outline-primary btn-sm">Prepara la circolare al personale</x-azione>@endif
</x-scheda>
<x-scheda titolo="Famiglie">
    <p>Prima decidi che cosa fanno le classi, poi prepara la circolare: riporta sindacati, motivazioni, adesioni precedenti e decisioni per classe, senza nomi del personale. Resta in bozza finché non la pubblichi.</p>
    @if ($s->circolare_famiglie_id)<a class="btn btn-primary btn-sm" href="{{ route('circolari.show', $s->circolare_famiglie_id) }}">Apri la circolare alle famiglie</a>@else<x-azione :url="route('scioperi.circolare', [$s, 'famiglie'])" classe="btn btn-primary btn-sm">Prepara la circolare alle famiglie</x-azione>@endif
</x-scheda>
<p><x-azione :url="route('scioperi.revoca', $s)" conferma="Lo sciopero è stato revocato? Si cancellano risposte, presenze e riduzioni d'orario già scritte in agenda, e il personale viene avvisato." classe="btn btn-outline-danger btn-sm">Sciopero revocato</x-azione>
    @unless ($s->invitati_il)<x-azione :url="route('scioperi.destroy', $s)" metodo="delete" conferma="Eliminare questa scheda inserita per errore?" classe="btn btn-link btn-sm">Elimina la scheda</x-azione>@endunless</p>
@endif
