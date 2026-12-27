@php($nomi = \App\Models\Corsi\Consegna::STATI)
<span class="stato corso-stato-{{ $stato }}">{{ $nome ?? $nomi[$stato] }}</span>
