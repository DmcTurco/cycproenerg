<div x-data="{ pageIds: @js($solicitudesAsignadas->pluck('id')->map(fn ($id) => (string) $id)->all()) }" class="flex flex-1 flex-col lg:min-h-0">
    <div class="min-h-0 flex-1 overflow-auto rounded-lg border border-gray-200">
        <table class="min-w-full divide-y divide-gray-200 text-sm">
            <thead>
                <tr class="text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                    <th class="sticky top-0 z-10 bg-white px-4 py-2.5">
                        <input type="checkbox" class="h-4 w-4 rounded border-gray-300 text-brand-600 focus:ring-brand-500"
                            title="Seleccionar todos (página actual)"
                            :checked="pageIds.length > 0 && pageIds.every((id) => selectedAssigned.includes(id))"
                            @change="selectedAssigned = $event.target.checked
                                ? [...new Set([...selectedAssigned, ...pageIds])]
                                : selectedAssigned.filter((id) => !pageIds.includes(id))">
                    </th>
                    <th class="sticky top-0 z-10 bg-white px-4 py-2.5">N° Soli.</th>
                    <th class="sticky top-0 z-10 bg-white px-4 py-2.5">Solicitante</th>
                    <th class="sticky top-0 z-10 bg-white px-4 py-2.5">Ubicación</th>
                    <th class="sticky top-0 z-10 bg-white px-4 py-2.5">Estado</th>
                    <th class="sticky top-0 z-10 bg-white px-4 py-2.5 text-center">Acciones</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse ($solicitudesAsignadas as $solicitud)
                    <tr>
                        <td class="px-4 py-2">
                            <input type="checkbox" class="h-4 w-4 rounded border-gray-300 text-brand-600 focus:ring-brand-500"
                                value="{{ $solicitud->id }}" x-model="selectedAssigned">
                        </td>
                        <td class="whitespace-nowrap px-4 py-2 font-medium text-gray-900">{{ $solicitud->numero_solicitud }}</td>
                        <td class="px-4 py-2 text-gray-600"><span class="block max-w-56 truncate" title="{{ $solicitud->solicitante_nombre }}">{{ $solicitud->solicitante_nombre }}</span></td>
                        <td class="px-4 py-2">
                            <div class="flex items-center gap-1">
                            <button type="button"
                                @class([
                                    'btn-icon h-7 w-7 shrink-0',
                                    'text-brand-600 hover:bg-brand-50 hover:text-brand-700' => !empty($solicitud->ubicacion),
                                ])
                                title="Ver ubicación"
                                @disabled(empty($solicitud->ubicacion))
                                @click="openUbicacion(@js($solicitud->ubicacion ?? ''), @js($solicitud->departamento), @js($solicitud->provincia), @js($solicitud->distrito))">
                                <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 10.5a3 3 0 11-6 0 3 3 0 016 0z" />
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 10.5c0 7.142-7.5 11.25-7.5 11.25S4.5 17.642 4.5 10.5a7.5 7.5 0 1115 0z" />
                                </svg>
                            </button>
                            <span class="whitespace-nowrap text-xs text-gray-500">{{ $solicitud->departamento }} - {{ $solicitud->distrito }}</span>
                            </div>
                        </td>
                        <td class="px-4 py-2">
                            <span class="badge whitespace-nowrap {{ $solicitud->estado_badge }}">
                                {{ $solicitud->estado_nombre }}@if($solicitud->abreviatura) - {{ $solicitud->abreviatura }}@endif
                            </span>
                        </td>
                        <td class="px-4 py-2 text-center">
                            <button type="button" class="btn-icon h-7 w-7 text-red-500 hover:bg-red-50" title="Quitar del {{ $pantalla['rol'] }}"
                                :disabled="busyRowId === {{ $solicitud->id }}"
                                @click="deleteOne({{ $solicitud->id }})">
                                <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                </svg>
                            </button>
                        </td>
                    </tr>
                @empty
                    <x-empty-state colspan="6" message="No hay solicitudes asignadas." />
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-4 shrink-0">
        {{ $solicitudesAsignadas->links('pagination::tailwind') }}
    </div>
</div>
