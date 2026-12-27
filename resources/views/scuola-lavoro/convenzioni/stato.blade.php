<span class="stato stato-conv-{{ $c?->stato ?? 'manca' }}">{{ $c ? \App\Models\Fsl\Convenzione::STATI[$c->stato] : 'Manca' }}</span>
