const esc = (t) => String(t ?? '').replace(/[&<>"']/g, (c) => `&#${c.charCodeAt(0)};`);

document.addEventListener('alpine:init', () => {
    Alpine.data('tecnicoSolicitudes', (config) => ({
        selectedAvailable: [],
        selectedAssigned: [],
        busyAssignAll: false,
        busyDeleteAll: false,
        busyRowId: null,
        ubicacion: {
            open: false,
            hasCoords: false,
            embedUrl: '',
            departamento: '',
            provincia: '',
            distrito: '',
        },

        csrfToken() {
            return document.querySelector('meta[name="csrf-token"]')?.content;
        },

        toggleAll(list, ids) {
            if (list.length === ids.length) {
                return [];
            }
            return [...ids];
        },

        async handleResponse(response) {
            const data = await response.json().catch(() => ({}));

            if (!response.ok || !data.success) {
                window.Swal?.fire({ icon: 'error', title: data.message || 'Ocurrió un error' });
                return false;
            }

            window.location.reload();
            return true;
        },

        // Solo se asigna a personal ACTIVO (el servidor también lo valida):
        // si no lo está, se muestra un modal informativo en vez de asignar.
        avisoInactivo() {
            if (config.activo) return false;
            window.Swal?.fire({
                icon: 'info',
                title: 'No está activo',
                html: `<b>${esc(config.nombre)}</b> está <b>${esc(config.estado)}</b>, por eso no se le pueden asignar solicitudes.<br><br>Cámbielo a <b>ACTIVO</b> desde la lista de ${config.lista} para poder asignarle.`,
                confirmButtonText: 'Entendido',
            });
            return true;
        },

        // Texto de aviso si en Control General alguna de esas solicitudes
        // muestra a otra persona; vacío si no se reemplaza a nadie.
        avisoReemplazo(ids) {
            const filas = ids
                .map((id) => config.reemplazos[id])
                .filter(Boolean)
                .map((r) => `N° ${esc(r.numero)}: <b>${esc(r.actual)}</b>`);
            if (!filas.length) return '';

            return `En Control General figura otra persona:<br>${filas.join('<br>')}<br><br>Se cambiará por <b>${esc(config.nombre)}</b>.`;
        },

        async assignOne(id) {
            if (this.avisoInactivo()) return;

            const aviso = this.avisoReemplazo([id]);
            if (aviso) {
                const result = await window.Swal.fire({
                    title: '¿Cambiar el asignado?',
                    html: aviso,
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonText: 'Sí, cambiar',
                    cancelButtonText: 'Cancelar',
                });
                if (!result.isConfirmed) return;
            }

            this.busyRowId = id;
            try {
                const response = await fetch(config.assignUrl, {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': this.csrfToken(),
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                    },
                    body: JSON.stringify({ solicitud_id: id }),
                });
                const ok = await this.handleResponse(response);
                if (!ok) this.busyRowId = null;
            } catch (e) {
                window.Swal?.fire({ icon: 'error', title: 'No se pudo asignar la solicitud' });
                this.busyRowId = null;
            }
        },

        async assignSelected() {
            if (this.selectedAvailable.length === 0) return;
            if (this.avisoInactivo()) return;

            const result = await window.Swal.fire({
                title: `¿Asignar ${this.selectedAvailable.length} solicitud(es) al ${config.rol}?`,
                html: this.avisoReemplazo(this.selectedAvailable),
                icon: this.avisoReemplazo(this.selectedAvailable) ? 'warning' : 'question',
                showCancelButton: true,
                confirmButtonText: 'Sí, asignar',
                cancelButtonText: 'Cancelar',
            });
            if (!result.isConfirmed) return;

            this.busyAssignAll = true;
            try {
                const response = await fetch(config.assignUrl, {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': this.csrfToken(),
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                    },
                    body: JSON.stringify({ solicitudes: this.selectedAvailable }),
                });
                const ok = await this.handleResponse(response);
                if (!ok) this.busyAssignAll = false;
            } catch (e) {
                window.Swal?.fire({ icon: 'error', title: 'No se pudieron asignar las solicitudes' });
                this.busyAssignAll = false;
            }
        },

        async deleteOne(id) {
            const result = await window.Swal.fire({
                title: `¿Quitar esta solicitud del ${config.rol}?`,
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: 'Sí, quitar',
                cancelButtonText: 'Cancelar',
                confirmButtonColor: '#dc2626',
            });
            if (!result.isConfirmed) return;

            this.busyRowId = id;
            try {
                const response = await fetch(`${config.destroyUrlBase}/${id}`, {
                    method: 'DELETE',
                    headers: { 'X-CSRF-TOKEN': this.csrfToken(), Accept: 'application/json' },
                });
                const ok = await this.handleResponse(response);
                if (!ok) this.busyRowId = null;
            } catch (e) {
                window.Swal?.fire({ icon: 'error', title: 'No se pudo quitar la solicitud' });
                this.busyRowId = null;
            }
        },

        async deleteSelected() {
            if (this.selectedAssigned.length === 0) return;

            const result = await window.Swal.fire({
                title: `¿Quitar ${this.selectedAssigned.length} solicitud(es) seleccionada(s)?`,
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: 'Sí, quitar',
                cancelButtonText: 'Cancelar',
                confirmButtonColor: '#dc2626',
            });
            if (!result.isConfirmed) return;

            this.busyDeleteAll = true;
            try {
                const response = await fetch(config.bulkDeleteUrl, {
                    method: 'DELETE',
                    headers: {
                        'X-CSRF-TOKEN': this.csrfToken(),
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                    },
                    body: JSON.stringify({ solicitudes: this.selectedAssigned }),
                });
                const ok = await this.handleResponse(response);
                if (!ok) this.busyDeleteAll = false;
            } catch (e) {
                window.Swal?.fire({ icon: 'error', title: 'No se pudieron quitar las solicitudes' });
                this.busyDeleteAll = false;
            }
        },

        openUbicacion(ubicacionString, departamento, provincia, distrito) {
            this.ubicacion.departamento = departamento || 'No especificado';
            this.ubicacion.provincia = provincia || 'No especificado';
            this.ubicacion.distrito = distrito || 'No especificado';

            const parts = (ubicacionString || '').split(',').map((part) => Number(part.trim()));
            const [lat, lng] = parts;

            if (parts.length === 2 && !Number.isNaN(lat) && !Number.isNaN(lng)) {
                this.ubicacion.hasCoords = true;
                this.ubicacion.embedUrl = `https://www.google.com/maps/embed/v1/place?key=${config.mapsKey}&q=${lat},${lng}`;
            } else {
                this.ubicacion.hasCoords = false;
                this.ubicacion.embedUrl = '';
            }

            this.ubicacion.open = true;
        },

        closeUbicacion() {
            this.ubicacion.open = false;
        },
    }));
});
