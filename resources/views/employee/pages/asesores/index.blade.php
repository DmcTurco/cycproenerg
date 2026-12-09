@extends('employee.layouts.user_type.auth')

@php($fullBleed = true)
{{-- Viene de Control General: la solicitud que se quiere asignar. --}}
@php($solicitud = ctype_digit((string) request()->query('solicitud')) ? request()->query('solicitud') : null)

@section('content')
    <div
        x-data="crudModal({
            baseUrl: '{{ route('employee.advisers.index') }}',
            unwrap: 'asesor',
            defaults: { id: null, nombre: '', tipo_documento: '', numero_documento_identificacion: '', telefono: '', email: '', direccion: '', fecha_contratacion: '', comision: '', estado: '', observaciones: '' },
        })"
        class="flex flex-1 flex-col overflow-hidden rounded-md bg-white shadow-sm ring-1 ring-gray-200"
    >
        <div class="flex items-center justify-between bg-brand-600 px-4 py-2 sm:px-4">
            <h2 class="text-base font-semibold text-white">Asesores</h2>
            @can('asesores.crear')
            <button type="button" @click="openCreate()" class="rounded-lg bg-white px-3 py-1.5 text-sm font-semibold text-brand-700 shadow-sm hover:bg-brand-50">Registrar</button>
            @endcan
        </div>

        <div class="flex flex-1 flex-col p-3 sm:p-4 lg:min-h-0 lg:p-4">
            @if ($solicitud)
                <p class="mb-2 shrink-0 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-800 ring-1 ring-amber-200">
                    Elige a quién asignar la solicitud <strong>N° {{ $solicitud }}</strong> con el botón "Asignar solicitudes".
                </p>
            @endif
            <form method="GET" action="{{ route('employee.advisers.index') }}" class="mb-2 flex shrink-0 items-center justify-end gap-2">
                @if ($solicitud)
                    <input type="hidden" name="solicitud" value="{{ $solicitud }}" />
                @endif
                <input type="text" name="search" value="{{ $search }}" placeholder="Buscar por nombre, documento o correo"
                    class="w-64 rounded-lg border border-gray-300 px-3 py-1.5 text-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500" />
                <button type="submit" class="btn-brand px-3 py-1.5 text-sm">Buscar</button>
                @if ($search !== '')
                    <a href="{{ route('employee.advisers.index', $solicitud ? ['solicitud' => $solicitud] : []) }}" class="btn-secondary px-3 py-1.5 text-sm">Limpiar</a>
                @endif
            </form>

            <div class="min-h-0 flex-1 overflow-auto rounded-lg border border-gray-100">
                <table class="min-w-full divide-y divide-gray-200 text-xs">
                    <thead>
                        <tr class="text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                            <th class="sticky top-0 z-10 bg-white px-2 py-2.5">Nombre</th>
                            <th class="sticky top-0 z-10 bg-white px-2 py-2.5">Documento</th>
                            <th class="sticky top-0 z-10 bg-white px-2 py-2.5">Contacto</th>
                            <th class="sticky top-0 z-10 bg-white px-2 py-2.5 text-center">Ventas</th>
                            <th class="sticky top-0 z-10 bg-white px-2 py-2.5">Estado</th>
                            <th class="sticky top-0 z-10 bg-white px-2 py-2.5 text-center">Acciones</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($asesores as $asesor)
                            <tr>
                                <td class="px-2 py-1.5 font-medium text-gray-900">{{ $asesor->nombre }}</td>
                                <td class="px-2 py-1.5 whitespace-nowrap">
                                    <span class="badge bg-gray-100 text-gray-700">{{ $asesor->tipo_documento ?? 'N/A' }}</span>
                                    <span class="ml-1 text-gray-600">{{ $asesor->numero_documento_identificacion ?? '—' }}</span>
                                </td>
                                <td class="px-2 py-1.5 text-gray-600">
                                    <p class="text-xs">{{ $asesor->email ?? '—' }}</p>
                                    <p class="text-[11px] text-gray-400">{{ $asesor->telefono ?? '—' }}</p>
                                </td>
                                <td class="px-2 py-1.5 text-center text-gray-600">{{ $asesor->numero_ventas ?? 0 }}</td>
                                <td class="px-2 py-1.5">
                                    @if ($asesor->estado === 'activo')
                                        <span class="badge bg-green-100 text-green-700">Activo</span>
                                    @elseif ($asesor->estado === 'inactivo')
                                        <span class="badge bg-gray-100 text-gray-700">Inactivo</span>
                                    @else
                                        <span class="badge bg-gray-100 text-gray-500">Sin definir</span>
                                    @endif
                                </td>
                                <td class="px-2 py-1.5">
                                    <div class="flex items-center justify-center gap-1">
                                        @can('asesores.editar')
                                        <a href="{{ route('employee.advisers.requests.index', [$asesor->id] + ($solicitud ? ['terminos' => [$solicitud]] : [])) }}"
                                            {{-- Asesor inactivo: en vez de entrar a asignar, modal informativo --}}
                                            @if ($asesor->estaActivo())
                                                class="btn-icon" title="Asignar solicitudes"
                                            @else
                                                class="btn-icon opacity-50" title="INACTIVO: no se le pueden asignar solicitudes"
                                                @click.prevent="window.Swal?.fire({
                                                    icon: 'info',
                                                    title: 'Asesor inactivo',
                                                    text: @js($asesor->nombre . ' está INACTIVO, por eso no se le pueden asignar solicitudes. Cámbielo a Activo para poder asignarle.'),
                                                    confirmButtonText: 'Entendido',
                                                })"
                                            @endif>
                                            <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h3.75M9 15h3.75M9 18h3.75m3 .75H18a2.25 2.25 0 002.25-2.25V6.108c0-1.135-.845-2.098-1.976-2.192a48.424 48.424 0 00-1.123-.08m-5.801 0c-.065.21-.1.433-.1.664 0 .414.336.75.75.75h4.5a.75.75 0 00.75-.75 2.25 2.25 0 00-.1-.664m-5.8 0A2.251 2.251 0 0113.5 2.25H15c1.012 0 1.867.668 2.15 1.586m-5.8 0c-.376.023-.75.05-1.124.08C9.095 4.01 8.25 4.973 8.25 6.108V8.25m0 0H4.875c-.621 0-1.125.504-1.125 1.125v11.25c0 .621.504 1.125 1.125 1.125h9.75c.621 0 1.125-.504 1.125-1.125V9.375c0-.621-.504-1.125-1.125-1.125H8.25z" />
                                            </svg>
                                        </a>
                                        <button type="button" @click="openEdit({{ $asesor->id }})" class="btn-icon" title="Editar asesor">
                                            <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                                            </svg>
                                        </button>
                                        @endcan
                                        @can('asesores.eliminar')
                                        <button type="button" @click="remove({{ $asesor->id }})" class="btn-icon text-red-500 hover:bg-red-50" title="Eliminar asesor">
                                            <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                            </svg>
                                        </button>
                                        @endcan
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <x-empty-state colspan="6" :message="$search !== '' ? 'Ningún asesor coincide con la búsqueda.' : 'No existen asesores registrados.'" />
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="mt-2 shrink-0">
                {{ $asesores->links('pagination::tailwind') }}
            </div>
        </div>

        <x-crud-modal>
            @include('employee.pages.asesores.form')
        </x-crud-modal>
    </div>
@endsection
