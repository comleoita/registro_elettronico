@php
    $modifica = ! $p->confermata_il;
    $bloccate = $p->bloccate ?? [];
    $per = collect($p->assegnazioni)->filter()->groupBy(fn ($a) => $a, true)->map->keys();
    $gruppi = $d->aule()->groupBy(fn ($a) => $a->spazio ? $a->spazio->piano->nome_completo : ($a->sede ? "{$a->sede}, da disegnare" : 'Aule da disegnare'));
    $senza = $d->classi()->filter(fn ($c) => ! isset($d->aule()[$p->assegnazioni[$c->id] ?? 0]));
@endphp
<div class="numeri"><div><strong>{{ $esito['obbligatorie'] }}</strong>Regole obbligatorie non rispettate</div><div><strong>{{ $esito['preferenze'] }}</strong>Classi con qualche preferenza non rispettata</div><div><strong>{{ $esito['fuori'] }}</strong>Classi senza aula</div><div><strong>{{ $esito['cambiano'] }}</strong>Classi che cambiano aula</div></div>
@if ($modifica)<form method="post" action="{{ route('aule.disposizione.sposta', $p) }}" class="sposta-riga">@csrf @method('put')
    <div><label for="m-classe">Classe</label><select id="m-classe" name="classe">@foreach ($d->classi() as $c)<option value="{{ $c->id }}">{{ $c->nome }}{{ in_array($c->id, $bloccate) ? ' (bloccata)' : '' }}</option>@endforeach</select></div>
    <div><label for="m-aula">Aula</label><select id="m-aula" name="aula"><option value="">Nessuna</option>@foreach ($d->aule() as $a)<option value="{{ $a->id }}">{{ $a->nome }}{{ $a->posti ? ", {$a->posti} posti" : '' }}</option>@endforeach</select></div>
    <button class="btn btn-outline-primary btn-sm">Sposta</button><button class="btn btn-outline-primary btn-sm" name="blocca" value="1">Blocca</button><button class="btn btn-outline-primary btn-sm" name="blocca" value="0">Sblocca</button></form>@endif
@if ($senza->isNotEmpty())<div class="senza-aula" data-aula=""><h2 class="h6">Senza aula</h2><ul class="tavola">@foreach ($senza as $c)<li>@include('aule.parti.classe')</li>@endforeach</ul></div>@endif
@foreach ($gruppi as $nome => $aule)<h2 class="h6">{{ $nome }}</h2><ul class="tavola">@foreach ($aule as $a)<li data-aula="{{ $a->id }}" @class(['vuota' => ! isset($per[$a->id])])><div class="nome"><span>{{ $a->nome }}</span><span>{{ $a->posti ? "{$a->posti} posti" : '' }}</span></div>
    @foreach ($per[$a->id] ?? [] as $id) @if ($c = $d->classi()[$id] ?? null) @include('aule.parti.classe') @endif @endforeach</li>@endforeach</ul>@endforeach
@foreach ($d->aule()->pluck('spazio.piano')->filter()->unique('id') as $piano)<figure class="dove-pianta"><figcaption class="text-start"><strong>{{ $piano->nome_completo }}</strong></figcaption>{!! app(\App\Services\Aule\Pianta::class)->svg($piano->spazi, fn ($s) => $s->tipo === 'perimetro' || $s->tipo === 'corridoio' ? null : (($per[$s->aula_id] ?? null) ? [...collect($per[$s->aula_id])->map(fn ($id) => $d->classi()[$id]->nome ?? ''), $s->etichetta] : [$s->etichetta]), ['titolo' => $piano->nome_completo.': le classi sono elencate qui sopra']) !!}</figure>@endforeach
<x-scheda titolo="Come vanno le regole"><ul class="mb-0">@foreach ($esito['regole'] as $r)<li>{{ $d->descrivi($r['regola']) }}: <strong>{{ $r['no'] === 0 ? 'rispettata' : ($r['regola']->tipo === 'conserva' ? ($r['no'] === 1 ? 'una classe cambia aula' : $r['no'].' classi cambiano aula') : ($r['no'] === 1 ? 'una classe non la rispetta' : $r['no'].' classi non la rispettano')) }}</strong></li>@endforeach</ul></x-scheda>
