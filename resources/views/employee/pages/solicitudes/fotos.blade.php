@extends('employee.layouts.user_type.auth')

@php
    $fullBleed = true;
    $titlePage = 'Fotos de la solicitud';
    // Vuelve a la pantalla de origen (con sus filtros) si viene con ?volver=.
    $volver = (string) request('volver');
    $backUrl = $volver !== '' && str_starts_with($volver, url('/') . '/') ? $volver : route('employee.client.index');
@endphp

@section('content')
    <div class="flex flex-1 flex-col overflow-y-auto rounded-xl bg-gray-50 ring-1 ring-gray-200 lg:min-h-0 lg:overflow-hidden"
        x-data="fotosSolicitud(@js($js))"
        @keydown.escape.window="visto = null"
        @keydown.arrow-right.window="visto && mover(1)"
        @keydown.arrow-left.window="visto && mover(-1)">

        {{-- Cabecera --}}
        <div class="shrink-0 bg-gradient-to-r from-brand-700 to-brand-500 px-5 py-4 text-white">
            <div class="flex flex-wrap items-center justify-between gap-4">
                <div class="flex min-w-0 items-center gap-4">
                    <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-white/15 ring-1 ring-white/30">
                        <svg class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="1.7" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6.827 6.175A2.31 2.31 0 015.186 7.23c-.38.054-.757.112-1.134.175C2.999 7.58 2.25 8.507 2.25 9.574V18a2.25 2.25 0 002.25 2.25h15A2.25 2.25 0 0021.75 18V9.574c0-1.067-.75-1.994-1.802-2.169a47.865 47.865 0 00-1.134-.175 2.31 2.31 0 01-1.64-1.055l-.822-1.316a2.192 2.192 0 00-1.736-1.039 48.774 48.774 0 00-5.232 0 2.192 2.192 0 00-1.736 1.039l-.821 1.316z"/><path stroke-linecap="round" stroke-linejoin="round" d="M16.5 12.75a4.5 4.5 0 11-9 0 4.5 4.5 0 019 0z"/></svg>
                    </span>
                    <div class="min-w-0">
                        <p class="text-xs font-medium uppercase tracking-wide text-brand-100">Fotos de la instalación</p>
                        <p class="truncate text-lg font-semibold leading-tight">{{ $solicitud->solicitante?->nombre ?? 'Sin cliente' }}</p>
                        <div class="mt-1.5 flex flex-wrap gap-1.5 text-xs">
                            <span class="rounded-full bg-white/15 px-2.5 py-0.5">Solicitud {{ $solicitud->numero_solicitud }}</span>
                            <span class="rounded-full bg-white/15 px-2.5 py-0.5">Suministro {{ $solicitud->numero_suministro ?? '—' }}</span>
                        </div>
                    </div>
                </div>
                <div class="flex items-center gap-4">
                    <div class="w-44">
                        <div class="flex items-baseline justify-between text-xs text-brand-100">
                            <span x-text="completa ? 'Completo' : 'Faltan ' + (minimo - fotos.length)"></span>
                            <span><b class="text-base text-white" x-text="fotos.length"></b> / mín. <span x-text="minimo"></span></span>
                        </div>
                        <div class="mt-1 h-1.5 overflow-hidden rounded-full bg-white/20">
                            <div class="h-full rounded-full transition-all duration-500" :class="completa ? 'bg-green-300' : 'bg-amber-300'"
                                :style="'width:' + Math.min(100, fotos.length / minimo * 100) + '%'"></div>
                        </div>
                    </div>
                    <a href="{{ $backUrl }}" class="inline-flex items-center gap-1.5 rounded-lg bg-white/15 px-3 py-1.5 text-sm font-semibold ring-1 ring-white/30 transition hover:bg-white/25">
                        <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 19.5L8.25 12l7.5-7.5"/></svg>
                        Volver
                    </a>
                </div>
            </div>
        </div>

        <div class="grid w-full gap-4 p-4 lg:min-h-0 lg:flex-1 lg:grid-cols-2 lg:grid-rows-[minmax(0,1fr)]">

            {{-- Subida --}}
            <section x-show="puedeEditar" class="flex min-h-0 flex-col rounded-2xl bg-white p-5 shadow-sm ring-1 ring-gray-200">
                <div class="mb-3 flex shrink-0 items-center gap-2">
                    <h2 class="text-sm font-semibold text-gray-900">Por subir</h2>
                    <span x-show="cola.length" x-cloak class="rounded-full bg-amber-50 px-2 py-0.5 text-xs font-semibold text-amber-700" x-text="cola.length"></span>
                </div>
                <input type="file" multiple x-ref="archivos" class="hidden" :accept="formatos.map(f => '.' + f).join(',')"
                    @change="recibir([...$refs.archivos.files])" />
                <div @click="$refs.archivos.click()" @dragover.prevent="arrastrando = true" @dragleave.prevent="arrastrando = false" @drop.prevent="arrastrando = false; recibir([...$event.dataTransfer.files])"
                    class="flex cursor-pointer flex-col items-center justify-center rounded-2xl border-2 border-dashed border-brand-200 bg-brand-50/40 px-4 text-center transition"
                    :class="[arrastrando ? 'border-brand-500 bg-brand-50' : 'border-brand-200 bg-brand-50/40 hover:border-brand-400 hover:bg-brand-50', cola.length ? 'shrink-0 py-4' : 'min-h-[12rem] flex-1 py-8']">
                    <span x-show="!cola.length" class="flex h-14 w-14 items-center justify-center rounded-full bg-white text-brand-600 shadow-sm ring-1 ring-brand-100">
                        <svg class="h-7 w-7" fill="none" stroke="currentColor" stroke-width="1.6" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M2.25 15.75l5.159-5.159a2.25 2.25 0 013.182 0l5.159 5.159m-1.5-1.5l1.409-1.409a2.25 2.25 0 013.182 0l2.909 2.909M3.75 21h16.5A1.5 1.5 0 0021.75 19.5v-15A1.5 1.5 0 0020.25 3H3.75a1.5 1.5 0 00-1.5 1.5v15A1.5 1.5 0 003.75 21zm10.5-11.25h.008v.008h-.008V9.75z"/></svg>
                    </span>
                    <p class="text-sm font-semibold text-gray-800" :class="cola.length ? '' : 'mt-3'">Arrastra las fotos aquí o <span class="text-brand-600 underline">haz clic para elegirlas</span></p>
                    <p class="mt-1 text-xs text-gray-500"
                        x-text="formatos.join(', ').toUpperCase() + ' · hasta ' + (maxKb / 1024) + ' MB cada una · mínimo ' + minimo + ' por solicitud · máximo ' + maxEnvio + ' por envío'"></p>
                </div>

                {{-- Fotos elegidas, listas para enviar --}}
                <div x-show="cola.length" x-cloak class="mt-4 flex min-h-0 flex-1 flex-col">
                    <ul class="grid min-h-0 flex-1 grid-cols-2 content-start gap-3 overflow-y-auto sm:grid-cols-3 lg:grid-cols-4">
                        <template x-for="c in cola" :key="c.id">
                            <li class="group relative overflow-hidden rounded-xl ring-1" :class="c.error ? 'ring-red-400' : 'ring-gray-200'">
                                <img :src="c.preview" alt="" class="aspect-square w-full object-cover" :class="c.error ? 'opacity-40' : ''" />
                                <div class="absolute inset-x-0 bottom-0 bg-gradient-to-t from-black/70 to-transparent px-2 pb-1.5 pt-6">
                                    <p class="truncate text-[11px] font-medium text-white" x-text="c.nombre" :title="c.nombre"></p>
                                    <p class="truncate text-[11px]" :class="c.error ? 'text-red-200' : 'text-white/70'" x-text="c.error || tamano(c.tamano)"></p>
                                </div>
                                <button type="button" x-show="!subiendo" @click="quitar(c)" title="Quitar"
                                    class="absolute right-1.5 top-1.5 flex h-6 w-6 items-center justify-center rounded-full bg-white/90 text-gray-600 shadow hover:bg-red-600 hover:text-white">
                                    <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
                                </button>
                            </li>
                        </template>
                    </ul>

                    {{-- Barra de avance del envío --}}
                    <div x-show="subiendo" class="mt-4 h-2 shrink-0 overflow-hidden rounded-full bg-gray-100">
                        <div class="h-full rounded-full bg-brand-600 transition-all" :style="'width:' + avance + '%'"></div>
                    </div>

                    <div class="mt-4 flex shrink-0 flex-wrap items-center gap-3">
                        <button type="button" @click="enviar()" :disabled="subiendo" class="btn-brand px-4 py-2 text-sm">
                            <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5m-13.5-9L12 3m0 0l4.5 4.5M12 3v13.5"/></svg>
                            <span x-text="subiendo ? 'Subiendo… ' + avance + '%' : 'Subir ' + validas().length + (validas().length === 1 ? ' foto' : ' fotos')"></span>
                        </button>
                        <button type="button" x-show="!subiendo" @click="cola = []; errorGeneral = ''" class="btn-secondary px-3 py-2 text-sm">Descartar todas</button>
                        <p class="text-xs text-gray-500" x-show="!errorGeneral && faltan() > 0" x-text="'Elige ' + faltan() + (faltan() === 1 ? ' foto más' : ' fotos más') + ' para llegar al mínimo de ' + minimo + '.'"></p>
                        <p class="text-xs font-medium text-red-600" x-show="errorGeneral" x-text="errorGeneral"></p>
                    </div>
                </div>
            </section>

            {{-- Ya subidas --}}
            <section class="flex min-h-0 flex-col rounded-2xl bg-white p-5 shadow-sm ring-1 ring-gray-200">
                <div class="mb-3 flex shrink-0 items-center gap-2">
                    <h2 class="text-sm font-semibold text-gray-900">Ya subidas</h2>
                    <span class="rounded-full bg-green-50 px-2 py-0.5 text-xs font-semibold text-green-700" x-text="fotos.length"></span>
                </div>

                <div x-show="fotos.length" x-cloak class="grid min-h-0 flex-1 grid-cols-2 content-start gap-3 overflow-y-auto sm:grid-cols-3 lg:grid-cols-4">
                    <template x-for="f in fotos" :key="f.id">
                        <figure class="group relative overflow-hidden rounded-xl bg-gray-200 shadow-sm ring-1 ring-gray-200 transition hover:shadow-lg">
                            <button type="button" @click="visto = f" class="block aspect-[4/3] w-full">
                                <img :src="f.url" :alt="f.original" loading="lazy" class="h-full w-full object-cover transition duration-300 group-hover:scale-105" />
                            </button>
                            <div class="pointer-events-none absolute inset-x-0 bottom-0 bg-gradient-to-t from-black/70 to-transparent px-2 pb-1.5 pt-6">
                                <p class="truncate text-[11px] font-medium text-white" x-text="f.fecha"></p>
                            </div>
                            <button type="button" x-show="puedeEditar" @click="eliminar(f)" title="Eliminar"
                                class="absolute right-1.5 top-1.5 flex h-6 w-6 items-center justify-center rounded-full bg-white/90 text-gray-600 opacity-0 shadow transition hover:bg-red-600 hover:text-white group-hover:opacity-100 focus:opacity-100">
                                <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
                            </button>
                        </figure>
                    </template>
                </div>

                <div x-show="!fotos.length" class="flex min-h-[14rem] flex-1 flex-col items-center justify-center rounded-2xl border-2 border-dashed border-gray-200 py-14 text-center">
                    <span class="flex h-14 w-14 items-center justify-center rounded-full bg-gray-100 text-gray-400">
                        <svg class="h-7 w-7" fill="none" stroke="currentColor" stroke-width="1.6" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M2.25 15.75l5.159-5.159a2.25 2.25 0 013.182 0l5.159 5.159m-1.5-1.5l1.409-1.409a2.25 2.25 0 013.182 0l2.909 2.909M3.75 21h16.5A1.5 1.5 0 0021.75 19.5v-15A1.5 1.5 0 0020.25 3H3.75a1.5 1.5 0 00-1.5 1.5v15A1.5 1.5 0 003.75 21z"/></svg>
                    </span>
                    <p class="mt-3 text-sm font-medium text-gray-700">Todavía no hay fotos subidas</p>
                    <p class="mt-0.5 text-xs text-gray-500" x-show="puedeEditar" x-text="'Sube al menos ' + minimo + ' para completar la solicitud.'"></p>
                </div>
            </section>
        </div>

        {{-- Visor --}}
        <template x-teleport="body">
            <div x-show="visto" x-cloak @click.self="visto = null"
                class="fixed inset-0 z-50 flex items-center justify-center bg-gray-950/85 p-4 backdrop-blur-sm">
                <button type="button" @click="visto = null" title="Cerrar"
                    class="absolute right-4 top-4 flex h-10 w-10 items-center justify-center rounded-full bg-white/10 text-white transition hover:bg-white/25">
                    <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
                <button type="button" x-show="fotos.length > 1" @click="mover(-1)" title="Anterior"
                    class="absolute left-4 flex h-11 w-11 items-center justify-center rounded-full bg-white/10 text-white transition hover:bg-white/25">
                    <svg class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 19.5L8.25 12l7.5-7.5"/></svg>
                </button>
                <button type="button" x-show="fotos.length > 1" @click="mover(1)" title="Siguiente"
                    class="absolute right-4 flex h-11 w-11 items-center justify-center rounded-full bg-white/10 text-white transition hover:bg-white/25">
                    <svg class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M8.25 4.5l7.5 7.5-7.5 7.5"/></svg>
                </button>
                <figure class="flex max-h-full max-w-5xl flex-col items-center">
                    <template x-if="visto"><img :src="visto.url" :alt="visto.original" class="max-h-[84vh] rounded-xl object-contain shadow-2xl" /></template>
                    <figcaption class="mt-3 text-center text-sm text-white/70" x-text="visto && visto.fecha"></figcaption>
                </figure>
            </div>
        </template>
    </div>

    <script>
        document.addEventListener('alpine:init', () => {
            Alpine.data('fotosSolicitud', (cfg) => ({
                ...cfg,
                arrastrando: false,
                subiendo: false,
                avance: 0,
                errorGeneral: '',
                cola: [],
                visto: null,
                n: 0,

                get completa() { return this.fotos.length >= this.minimo; },
                tamano(b) { return b >= 1048576 ? (b / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(b / 1024)) + ' KB'; },
                validas() { return this.cola.filter(c => !c.error); },
                quitar(c) { this.cola = this.cola.filter(x => x.id !== c.id); this.errorGeneral = ''; },
                // Fotos que aún hacen falta para que la solicitud llegue al mínimo.
                faltan() { return Math.max(0, this.minimo - this.fotos.length - this.validas().length); },
                // Cuántas caben en este envío (tope por envío y por solicitud).
                cupo() { return Math.max(0, Math.min(this.maxEnvio, this.maxTotal - this.fotos.length)); },
                mover(paso) {
                    const i = this.fotos.findIndex(f => f.id === this.visto.id);
                    this.visto = this.fotos[(i + paso + this.fotos.length) % this.fotos.length];
                },

                // Mismos límites que el servidor (config/fotos_solicitud.php); el servidor vuelve a validar.
                validarArchivo(file) {
                    const ext = (file.name.split('.').pop() || '').toLowerCase();
                    if (!this.formatos.includes(ext)) return 'Formato no permitido';
                    if (file.size > this.maxKb * 1024) return 'Pesa más de ' + (this.maxKb / 1024) + ' MB';
                    return null;
                },

                recibir(archivos) {
                    this.$refs.archivos.value = '';
                    this.errorGeneral = '';
                    this.cola = [...this.cola, ...archivos.map(file => ({
                        id: ++this.n, file, nombre: file.name, tamano: file.size,
                        preview: URL.createObjectURL(file), error: this.validarArchivo(file),
                    }))];
                },

                enviar() {
                    if (this.subiendo) return;
                    const validas = this.validas();
                    if (this.cola.length > validas.length) return this.errorGeneral = 'Quita las fotos marcadas en rojo.';
                    if (this.faltan() > 0) return this.errorGeneral = 'La solicitud necesita al menos ' + this.minimo + ' fotos: elige ' + this.faltan() + ' más.';
                    if (validas.length > this.cupo()) return this.errorGeneral = 'Solo caben ' + this.cupo() + ' fotos en este envío (máximo ' + this.maxEnvio + ' por envío y ' + this.maxTotal + ' por solicitud).';

                    const fd = new FormData();
                    validas.forEach(c => fd.append('fotos[]', c.file));
                    this.errorGeneral = '';
                    this.subiendo = true;
                    this.avance = 0;

                    // XHR (y no fetch) para poder mostrar el avance de la subida.
                    const xhr = new XMLHttpRequest();
                    xhr.open('POST', this.urlSubir);
                    xhr.setRequestHeader('Accept', 'application/json');
                    xhr.setRequestHeader('X-CSRF-TOKEN', document.querySelector('meta[name="csrf-token"]')?.content || '');
                    xhr.upload.onprogress = (e) => { if (e.lengthComputable) this.avance = Math.round(e.loaded / e.total * 100); };
                    xhr.onerror = () => { this.subiendo = false; this.errorGeneral = 'No se pudo conectar. Intenta de nuevo.'; };
                    xhr.onload = () => {
                        this.subiendo = false;
                        let data = {};
                        try { data = JSON.parse(xhr.responseText); } catch (e) {}
                        if (xhr.status >= 200 && xhr.status < 300) {
                            this.fotos = data.fotos;
                            this.cola = [];
                        } else {
                            // Todo o nada: si el servidor rechaza, no se guardó ninguna.
                            this.errorGeneral = (data.errors ? Object.values(data.errors)[0][0] : null) || data.message || 'No se pudo subir. No se guardó ninguna foto.';
                        }
                    };
                    xhr.send(fd);
                },

                async eliminar(f) {
                    const r = await window.Swal.fire({
                        title: '¿Eliminar esta foto?',
                        icon: 'warning',
                        showCancelButton: true,
                        confirmButtonText: 'Sí, eliminar',
                        cancelButtonText: 'Cancelar',
                        confirmButtonColor: '#dc2626',
                    });
                    if (!r.isConfirmed) return;
                    const resp = await fetch(this.urlFoto.replace('__ID__', f.id), { method: 'DELETE', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '' } });
                    if (resp.ok) {
                        this.fotos = (await resp.json()).fotos;
                    } else {
                        window.Swal.fire({ icon: 'error', title: 'No se pudo eliminar la foto' });
                    }
                },
            }));
        });
    </script>
@endsection
