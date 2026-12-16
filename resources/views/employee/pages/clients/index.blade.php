@extends('employee.layouts.user_type.auth')

@php($fullBleed = true)

@section('content')
    <div class="flex flex-1 flex-col overflow-hidden rounded-md bg-white shadow-sm ring-1 ring-gray-200">
        <div class="flex items-center justify-between bg-brand-600 px-4 py-2 sm:px-4">
            <h2 class="text-base font-semibold text-white">Gestión de Clientes</h2>
            @can('clientes.cargar_excel')
            <a href="{{ route('employee.client.excel') }}" class="rounded-lg bg-white px-3 py-1.5 text-sm font-semibold text-brand-700 shadow-sm hover:bg-brand-50">Cargar Excel</a>
            @endcan
        </div>

        <div class="flex flex-1 flex-col p-3 sm:p-4 lg:min-h-0 lg:p-4">
        <form method="GET" action="{{ route('employee.client.index') }}" class="shrink-0">
            <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
                <div>
                    <label class="mb-1 block text-xs font-medium text-gray-600">Fecha Inicio</label>
                    <x-date-input name="fecha_inicio" value="{{ request('fecha_inicio', $fechas['fecha_inicio']) }}"
                        class="w-full rounded-lg border border-gray-300 px-2 py-1.5 text-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500" />
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-gray-600">Fecha Fin</label>
                    <x-date-input name="fecha_fin" value="{{ request('fecha_fin', $fechas['fecha_fin']) }}"
                        class="w-full rounded-lg border border-gray-300 px-2 py-1.5 text-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500" />
                </div>
                <div class="col-span-2">
                    <label class="mb-1 block text-xs font-medium text-gray-600">Buscar</label>
                    <input type="text" name="search" value="{{ request('search') }}" placeholder="N° solicitud, DNI, nombre o suministro"
                        class="w-full rounded-lg border border-gray-300 px-2 py-1.5 text-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500" />
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-gray-600">Estado</label>
                    <select name="estado"
                        class="w-full rounded-lg border border-gray-300 px-2 py-1.5 text-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500">
                        <option value="">Todos</option>
                        @foreach ($estados_Portal as $estado)
                            <option value="{{ $estado->id }}" {{ request('estado') == $estado->id ? 'selected' : '' }}>
                                {{ $estado->nombre }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="flex items-end gap-2">
                    <button type="submit" class="btn-brand px-3 py-1.5 text-sm">Buscar</button>
                    <a href="{{ route('employee.client.index') }}" class="btn-secondary px-3 py-1.5 text-sm">Limpiar</a>
                </div>
            </div>
        </form>

        <div class="mt-2"></div>

        <div class="min-h-0 flex-1 overflow-auto rounded-lg border border-gray-100">
            <table class="min-w-full divide-y divide-gray-200 text-xs">
                <thead>
                    <tr class="text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                        <th class="sticky top-0 z-10 bg-white px-2 py-2.5">Tipo y N° de Documento</th>
                        <th class="sticky top-0 z-10 bg-white px-2 py-2.5">Nombre</th>
                        <th class="sticky top-0 z-10 bg-white px-2 py-2.5">N° de Solicitud</th>
                        <th class="sticky top-0 z-10 bg-white px-2 py-2.5">N° de Suministro</th>
                        <th class="sticky top-0 z-10 bg-white px-2 py-2.5">N° de Contrato</th>
                        <th class="sticky top-0 z-10 bg-white px-2 py-2.5">Estado</th>
                        <th class="sticky top-0 z-10 bg-white px-2 py-2.5 text-center">Acciones</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($clientesConSolicitudes as $solicitud)
                        <tr>
                            <td class="px-2 py-1.5 whitespace-nowrap">
                                <span class="badge bg-gray-100 text-gray-700">{{ $solicitud->tipo_documento_nombre }}</span>
                                <span class="ml-1 font-medium text-gray-700">{{ optional($solicitud->solicitante)->numero_documento ?? 'N/A' }}</span>
                            </td>
                            <td class="px-2 py-1.5 font-medium text-gray-900">{{ optional($solicitud->solicitante)->nombre ?? 'N/A' }}</td>
                            <td class="px-2 py-1.5 text-gray-600">{{ $solicitud->numero_solicitud }}</td>
                            <td class="px-2 py-1.5 text-gray-600">{{ $solicitud->numero_suministro ?? 'Pendiente de Aprobación' }}</td>
                            <td class="px-2 py-1.5 text-gray-600">{{ $solicitud->numero_contrato_suministro ?? 'Sin contrato' }}</td>
                            <td class="px-2 py-1.5 text-gray-600">{{ optional($solicitud->estadoPortal)->nombre ?? 'N/A' }}</td>
                            <td class="px-2 py-1.5 text-center">
                                <a href="{{ route('employee.solicitudes.fotos', ['solicitud' => $solicitud->id, 'volver' => request()->fullUrl()]) }}" class="btn-icon" title="Fotos de la solicitud">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5"><path stroke-linecap="round" stroke-linejoin="round" d="M6.827 6.175A2.31 2.31 0 015.186 7.23c-.38.054-.757.112-1.134.175C2.999 7.58 2.25 8.507 2.25 9.574V18a2.25 2.25 0 002.25 2.25h15A2.25 2.25 0 0021.75 18V9.574c0-1.067-.75-1.994-1.802-2.169a47.865 47.865 0 00-1.134-.175 2.31 2.31 0 01-1.64-1.055l-.822-1.316a2.192 2.192 0 00-1.736-1.039 48.774 48.774 0 00-5.232 0 2.192 2.192 0 00-1.736 1.039l-.821 1.316z" /><path stroke-linecap="round" stroke-linejoin="round" d="M16.5 12.75a4.5 4.5 0 11-9 0 4.5 4.5 0 019 0z" /></svg>
                                </a>
                                <a href="{{ route('employee.solicitudes.detalle', $solicitud->id) }}" class="btn-icon" title="Ver detalle">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M11.25 11.25l.041-.02a.75.75 0 011.063.852l-.708 2.836a.75.75 0 001.063.853l.041-.021M21 12a9 9 0 11-18 0 9 9 0 0118 0zm-9-3.75h.008v.008H12V8.25z" />
                                    </svg>
                                </a>
                            </td>
                        </tr>
                    @empty
                        <x-empty-state colspan="7" message="No existen solicitudes registradas." />
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="mt-2 shrink-0">
            {{ $clientesConSolicitudes->links('pagination::tailwind') }}
        </div>
        </div>
    </div>
@endsection
