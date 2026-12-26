@php($deroghe = app(\App\Services\ModuliFamiglie::class)->deroghe($alunno))
@if ($deroghe->isNotEmpty())<x-scheda titolo="Deroghe d'orario"><ul class="mb-0">@foreach ($deroghe as $d)<li>{{ $d->permesso }}, {{ $d->periodo }}</li>@endforeach</ul></x-scheda>@endif
