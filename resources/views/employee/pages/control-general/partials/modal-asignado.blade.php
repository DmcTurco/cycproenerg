{{--
    Asesor / Cuadrilla en el modal: solo se ven, con el motivo y el enlace (en
    otra pestaña) a donde se cambian. Variables: $etiqueta, $nombre, $motivo,
    $url (null si el usuario no puede asignar).
--}}
<div>
    <span class="form-label">{{ $etiqueta }}</span>
    <p class="mt-1 text-sm font-medium text-gray-700">🔒 {{ $nombre ?? 'Sin asignar' }}</p>
    <p class="mt-1 rounded bg-amber-50 px-2 py-1.5 text-xs text-amber-800">
        {{ $motivo }}
        @if ($url)
            <a href="{{ $url }}" target="_blank" rel="noopener" class="whitespace-nowrap font-semibold text-brand-700 underline">Ir a Asignar solicitudes ↗</a>
        @endif
    </p>
</div>
