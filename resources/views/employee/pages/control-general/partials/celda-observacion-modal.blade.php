{{--
    Celda de Observaciones: muestra el texto y trae el modal de
    Observaciones, que abre el lápiz de Acciones (se guardan
    juntos con un solo "Guardar"). Qué campos trae el modal lo decide
    $camposModal según la etapa (Asesor y Cuadrilla solo se muestran).
--}}
@if ($editable('observacion'))
    <td class="px-2 py-1.5 {{ $celdaManual }}">
        <div class="flex items-center gap-1.5">
            <span class="max-w-[12rem] flex-1 truncate" :title="f.observacion" x-text="f.observacion || '—'"></span>
        </div>
    </td>

    {{-- x-teleport mueve el modal al final de <body>: así no queda "atrapado"
         dentro de la fila de la tabla (un <tr> solo admite <td>/<th>), pero
         sigue viendo "modal", "f", etc. de esta fila con normalidad. --}}
    <template x-teleport="body">
        <div x-show="modal.abierto" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-gray-900/40 p-4" @keydown.escape.window="cerrarModal()">
            <div class="w-full max-w-md rounded-lg bg-white p-5 shadow-xl">
                <h3 class="text-sm font-semibold text-gray-900">Editar datos</h3>
                <p class="mt-0.5 truncate text-xs text-gray-500">
                    {{ $cliente?->nombre ?? ('Suministro ' . ($s?->numero_suministro ?? '—')) }} ·
                    N° {{ $s?->numero_solicitud }}
                </p>

                <div class="mt-4 space-y-4">
                    @if (in_array('tecnico_id', $camposModal, true))
                        @include('employee.pages.control-general.partials.modal-buscador', ['campo' => 'tecnico_id', 'etiqueta' => 'Técnico (habilita)'])
                    @endif
                    @if (in_array('contratista_id', $camposModal, true))
                        @include('employee.pages.control-general.partials.modal-buscador', ['campo' => 'contratista_id', 'etiqueta' => 'Contratista'])
                    @endif
                    @if (in_array($etapa, [\App\Models\ControlGeneral::APROBADA, \App\Models\ControlGeneral::TC_CONSTRUIDA, \App\Models\ControlGeneral::HABILITACION], true))
                        {{-- El enlace lleva a las solicitudes de quien ya está asignado o,
                             sin asignación, a la lista para elegir (con el N° de solicitud). --}}
                        @php
                            $puede = fn (string $ruta) => $s && \App\Support\Permisos::puedeRuta($ruta);

                            $asesorAsignado = $s?->asesor;
                            $urlAsesor = match (true) {
                                !$puede('employee.advisers.requests.index') => null,
                                (bool) $asesorAsignado => route('employee.advisers.requests.index', $asesorAsignado->id),
                                $puede('employee.advisers.index') => route('employee.advisers.index', ['solicitud' => $s->numero_solicitud]),
                                default => null,
                            };
                            $urlCuadrilla = match (true) {
                                !$puede('employee.technicals.requests.index') => null,
                                $cg->estaAsignada() => route('employee.technicals.requests.index', $cuadrilla->id),
                                $puede('employee.technicals.index') => route('employee.technicals.index', ['solicitud' => $s->numero_solicitud]),
                                default => null,
                            };
                        @endphp
                        @include('employee.pages.control-general.partials.modal-asignado', ['etiqueta' => 'Asesor', 'nombre' => $asesor?->nombre, 'motivo' => $cg->motivoAsesorBloqueado(), 'url' => $urlAsesor])
                        @include('employee.pages.control-general.partials.modal-asignado', ['etiqueta' => 'Cuadrilla', 'nombre' => $cuadrilla?->nombre, 'motivo' => $cuadrillaBloqueada, 'url' => $urlCuadrilla])
                    @endif
                    <div>
                        <label class="form-label">Observaciones</label>
                        <textarea x-model="modal.observacion" rows="4" class="{{ $input }} mt-1 w-full"
                            placeholder="Escribe una observación…"></textarea>
                    </div>
                </div>

                <div class="mt-5 flex justify-end gap-2">
                    <button type="button" @click="cerrarModal()" class="btn-secondary px-3 py-1.5 text-sm">Cancelar</button>
                    <button type="button" @click="guardarModal(@js($camposModal))" class="btn-brand px-3 py-1.5 text-sm">Guardar</button>
                </div>
            </div>
        </div>
    </template>
@else
    <td class="max-w-[16rem] truncate px-2 py-1.5 text-gray-600" title="{{ $cg->observacion }}">{{ $cg->observacion ?? '—' }}</td>
@endif
