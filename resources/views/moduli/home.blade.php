@include('elezioni.da-votare', ['daVotare' => app(\App\Services\Elezioni::class)->daVotare(auth()->user())])
@php($attese = app(\App\Services\ModuliFamiglie::class)->attese(auth()->user()))
@if ($attese)<x-scheda titolo="Da fare"><ul class="da-fare">@foreach ($attese as $v)<li><a href="{{ $v['url'] }}">{{ $v['testo'] }}</a></li>@endforeach</ul></x-scheda>@endif
