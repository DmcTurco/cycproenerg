{{--
    Celda de una persona elegida de lista (técnico en 3-Habilitación,
    contratista en 2-TC Construidas): muestra el nombre y, si se puede editar,
    al hacer clic en el nombre abre el modal de la fila, donde se elige de la
    lista. Variable: $campo ('tecnico_id' | 'contratista_id').
--}}
@php
    $nombre = \Illuminate\Support\Str::beforeLast($campo, '_id');
    $etiquetaPersona = $campo === 'tecnico_id' ? 'técnico' : 'contratista';
@endphp
@if ($editable($campo))
    <td class="px-2 py-1.5 {{ $celdaManual }}">
        <div class="flex items-center gap-1.5">
            <button type="button" @click="abrirModal()" class="max-w-[12rem] flex-1 truncate text-left text-gray-700 hover:text-brand-700"
                :title="f.{{ $nombre }} || 'Seleccionar {{ $etiquetaPersona }}'" :class="f.{{ $nombre }} ? '' : 'text-gray-400'"
                x-text="f.{{ $nombre }} || 'Seleccionar…'"></button>
        </div>
    </td>
@else
    <td class="max-w-[16rem] truncate px-2 py-1.5 text-gray-600" title="{{ $cg->{$nombre}?->nombre }}">{{ $cg->{$nombre}?->nombre ?? '—' }}</td>
@endif
