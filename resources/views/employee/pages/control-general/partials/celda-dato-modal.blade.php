{{--
    Asesor y Cuadrilla: solo para ver, se asignan desde Asesores y Técnicos.
    Variable: $campo ('asesor' | 'cuadrilla').
--}}
@php
    $asignado = $campo === 'cuadrilla' ? $cg->estaAsignada() : (bool) $cg->solicitud?->asesor;
    $motivo = $campo === 'cuadrilla' ? $cuadrillaBloqueada : $cg->motivoAsesorBloqueado();
@endphp
<td class="px-2 py-1.5">
    <div class="flex items-center gap-1">
        @if ($asignado)
            <span class="shrink-0 cursor-help text-[10px]" title="{{ $motivo }}">🔒</span>
        @endif
        <span class="block max-w-[10rem] truncate text-gray-700" :title="f.{{ $campo }}" x-text="f.{{ $campo }} || '—'"></span>
    </div>
</td>
