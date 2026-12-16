<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Admin as Admin;
use App\Http\Controllers\Company as Company;
use App\Http\Controllers\Employee as Employee;
use App\MyApp;


/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "web" middleware group. Make something great!
|
*/

Route::get('/', function () {
    return redirect('/' . MyApp::EMPLOYEE_SUBDIR . '/login');
});


Route::prefix(MyApp::ADMINS_SUBDIR)->middleware('auth:admin')->name('admin.')->group(function () {
    Route::get('/', function () {
        return redirect()->route('admin.home');
    })->withoutMiddleware('auth:admin');
    // Route::get('/home', [Admin\HomeController::class, 'index'])->name('home');

});

Route::prefix(MyApp::COMPANIES_SUBDIR)->middleware('auth:company')->name('company.')->group(function () {
    Route::get('/', function () {
        return redirect()->route('company.home');
    })->withoutMiddleware('auth:company');
    Route::get('/home', [Company\CompanyController::class, 'index'])->name('home');
});


// "permiso": cada ruta exige el permiso que le asigna config/permisos.php.
Route::prefix(MyApp::EMPLOYEE_SUBDIR)->middleware(['auth:employee', 'permiso'])->name('employee.')->group(function () {
    Route::get('/', function () {
        return redirect()->route('employee.home');
    })->withoutMiddleware(['auth:employee', 'permiso']);
    Route::get('/home', [Employee\EmployeeController::class, 'index'])->name('home');
    Route::get('/client/carga-excel', function () {
        return view('employee.pages.clients.excel');
    })->name('client.excel');
    Route::resource('client', Employee\ClientController::class);
    // Personal de campo (antes "Técnicos" + "Cuadrillas" de Materiales).
    // Se mantiene la URL/nombre "technicals" para no romper las pantallas
    // de asignar solicitudes e historial que cuelgan de acá.
    Route::resource('technicals', Employee\PersonaCampoController::class)->only(['index', 'store', 'edit', 'destroy']);
    Route::resource('advisers', Employee\AsesorController::class);
    Route::delete('advisers/{adviser}/requests/bulk-delete', [Employee\AsesorSolicitudController::class, 'destroyMultiple'])->name('advisers.requests.bulk-delete');
    Route::resource('advisers.requests', Employee\AsesorSolicitudController::class)->only(['index', 'store', 'destroy']);
    Route::delete('technicals/{tecnico}/requests/bulk-delete', [Employee\SolicitudTecnicoController::class, 'destroyMultiple'])->name('technicals.requests.bulk-delete');

    Route::resource('technicals.requests', Employee\SolicitudTecnicoController::class);
    Route::resource('technicals.record', Employee\HistorialController::class);
    Route::post('/change', [Employee\ClientController::class, 'change'])->name('change');
    Route::get('/getFullSolicitudDetails/{id}',[Employee\SolicitudController::class, 'getFullSolicitudDetails'])->name('getFullSolicitudDetails');
    Route::get('/solicitudes/{id}/detalle', function ($id) {
        return view('employee.pages.clients.detail', compact('id'));
    })->name('solicitudes.detalle');
    Route::get('/solicitudes/{solicitud}/fotos', [Employee\FotoSolicitudController::class, 'index'])->name('solicitudes.fotos');
    Route::post('/solicitudes/{solicitud}/fotos', [Employee\FotoSolicitudController::class, 'subir'])->name('solicitudes.fotos.subir');
    Route::get('/solicitudes/{solicitud}/fotos/{foto}', [Employee\FotoSolicitudController::class, 'ver'])->name('solicitudes.fotos.ver');
    Route::delete('/solicitudes/{solicitud}/fotos/{foto}', [Employee\FotoSolicitudController::class, 'eliminar'])->name('solicitudes.fotos.eliminar');
    Route::get('/check-progress/{fileId}', [Employee\ClientController::class, 'checkProgress'])->name('check-progress');

    // Control General: Internas · TC · Habilitación (migración del Excel
    // "Control General CLB - C&C.xlsm", ver docs/modulos/control-general.md).
    Route::prefix('control-general')->name('control-general.')->group(function () {
        Route::get('/', [Employee\ControlGeneralController::class, 'index'])->name('index');
        Route::get('/resumen', [Employee\ControlGeneralController::class, 'resumen'])->name('resumen');
        Route::get('/parametros', [Employee\ParametroControlGeneralController::class, 'edit'])->name('parametros.edit');
        Route::put('/parametros', [Employee\ParametroControlGeneralController::class, 'update'])->name('parametros.update');
        Route::patch('/{controlGeneral}', [Employee\ControlGeneralController::class, 'update'])->name('update');
        Route::get('/{controlGeneral}/documentos', [Employee\DocumentosHabilitacionController::class, 'index'])->name('documentos');
        Route::put('/{controlGeneral}/documentos', [Employee\DocumentosHabilitacionController::class, 'guardar'])->name('documentos.guardar');
        Route::post('/{controlGeneral}/documentos/archivos', [Employee\DocumentosHabilitacionController::class, 'subir'])->name('documentos.archivos.subir');
        Route::get('/{controlGeneral}/documentos/archivos/{archivo}', [Employee\DocumentosHabilitacionController::class, 'archivo'])->name('documentos.archivos.ver');
        Route::delete('/{controlGeneral}/documentos/archivos/{archivo}', [Employee\DocumentosHabilitacionController::class, 'eliminarArchivo'])->name('documentos.archivos.eliminar');
        Route::get('/{controlGeneral}/documentos/zip', [Employee\DocumentosHabilitacionController::class, 'zip'])->name('documentos.zip');
        Route::get('/{controlGeneral}/documentos/{documento}', [Employee\DocumentosHabilitacionController::class, 'pdf'])->name('documentos.pdf');
    });

    // Empresas instaladoras: datos, logo y sello para los documentos de habilitación.
    Route::prefix('empresas')->name('empresas.')->group(function () {
        Route::get('/', [Employee\EmpresaController::class, 'index'])->name('index');
        Route::get('/{empresa}/editar', [Employee\EmpresaController::class, 'edit'])->name('edit');
        Route::put('/{empresa}', [Employee\EmpresaController::class, 'update'])->name('update');
        Route::get('/{empresa}/imagen/{tipo}', [Employee\EmpresaController::class, 'imagen'])->name('imagen');
    });

    // Control de Materiales (migración de CONTROL_MATERIALES_CC_08-2026 rev 02.xlsm).
    // Auditoría: quién hizo qué (solo lectura).
    Route::get('auditoria', [Employee\AuditoriaController::class, 'index'])->name('auditoria.index');

    // Usuarios del panel y roles/permisos (config/permisos.php).
    Route::get('usuarios', [Employee\UsuarioController::class, 'index'])->name('usuarios.index');
    Route::post('usuarios', [Employee\UsuarioController::class, 'store'])->name('usuarios.store');
    Route::get('usuarios/{usuario}/edit', [Employee\UsuarioController::class, 'edit'])->name('usuarios.edit');
    Route::delete('usuarios/{usuario}', [Employee\UsuarioController::class, 'destroy'])->name('usuarios.destroy');
    Route::resource('roles', Employee\RolController::class)->except('show')->parameters(['roles' => 'rol']);

    // Control de Materiales (ver docs/modulos/control-materiales.md).
    Route::prefix('materiales')->name('materiales.')->group(function () {
        // CM-1: pantalla de Catálogo (pestañas Materiales / Herramientas).
        Route::get('/', [Employee\CatalogoController::class, 'index'])->name('index');
        Route::get('/parametros', [Employee\ParametroControlMaterialController::class, 'edit'])->name('parametros.edit');
        Route::put('/parametros', [Employee\ParametroControlMaterialController::class, 'update'])->name('parametros.update');
        // Rutas explícitas (en vez de Route::resource) para no depender de
        // que Str::singular() adivine bien el nombre del parámetro en
        // español ("items" -> {item} es correcto, pero no vale la pena
        // arriesgarse con "herramientas" -> {herramienta}).
        Route::get('items', [Employee\MaterialController::class, 'index'])->name('items.index');
        Route::post('items', [Employee\MaterialController::class, 'store'])->name('items.store');
        // Agregar materiales: vista propia (uno por uno o desde Excel).
        Route::get('items/crear', [Employee\MaterialController::class, 'create'])->name('items.create');
        Route::get('items/plantilla', [Employee\MaterialController::class, 'plantilla'])->name('items.plantilla');
        Route::post('items/importar', [Employee\MaterialController::class, 'importar'])->name('items.importar');
        Route::get('items/{item}/edit', [Employee\MaterialController::class, 'edit'])->name('items.edit');
        Route::delete('items/{item}', [Employee\MaterialController::class, 'destroy'])->name('items.destroy');

        Route::get('herramientas', [Employee\HerramientaController::class, 'index'])->name('herramientas.index');
        Route::post('herramientas', [Employee\HerramientaController::class, 'store'])->name('herramientas.store');
        Route::get('herramientas/{herramienta}/edit', [Employee\HerramientaController::class, 'edit'])->name('herramientas.edit');
        Route::delete('herramientas/{herramienta}', [Employee\HerramientaController::class, 'destroy'])->name('herramientas.destroy');

        // CM-2: las cuadrillas ahora son Personal de campo (employee.technicals.*).

        // CM-3: ingresos (kardex de entradas de materiales al almacén).
        Route::get('ingresos', [Employee\IngresoController::class, 'index'])->name('ingresos.index');
        Route::post('ingresos', [Employee\IngresoController::class, 'store'])->name('ingresos.store');
        Route::get('ingresos/{ingreso}/edit', [Employee\IngresoController::class, 'edit'])->name('ingresos.edit');
        Route::delete('ingresos/{ingreso}', [Employee\IngresoController::class, 'destroy'])->name('ingresos.destroy');

        // CM-4/CM-5: cotización (contratistas) / vale de entrega (personal
        // directo) + su registro. Formulario de página completa (no
        // crudModal): tiene una lista dinámica de ítems, a diferencia de
        // los CRUDs simples de arriba.
        Route::get('cotizaciones', [Employee\CotizacionController::class, 'index'])->name('cotizaciones.index');
        Route::get('cotizaciones/crear', [Employee\CotizacionController::class, 'create'])->name('cotizaciones.create');
        Route::post('cotizaciones', [Employee\CotizacionController::class, 'store'])->name('cotizaciones.store');
        Route::get('cotizaciones/{cotizacion}/editar', [Employee\CotizacionController::class, 'edit'])->name('cotizaciones.edit');
        Route::put('cotizaciones/{cotizacion}', [Employee\CotizacionController::class, 'update'])->name('cotizaciones.update');
        Route::get('cotizaciones/{cotizacion}/pdf', [Employee\CotizacionController::class, 'pdf'])->name('cotizaciones.pdf');
        Route::post('cotizaciones/{cotizacion}/descontar', [Employee\CotizacionController::class, 'marcarDescontado'])->name('cotizaciones.descontar');
        Route::post('cotizaciones/{cotizacion}/confirmar', [Employee\CotizacionController::class, 'confirmar'])->name('cotizaciones.confirmar');
        Route::delete('cotizaciones/{cotizacion}', [Employee\CotizacionController::class, 'destroy'])->name('cotizaciones.destroy');

        // CM-6: registro rápido + ejecutado (solo personal directo).
        Route::get('ejecutados', [Employee\EjecutadoController::class, 'index'])->name('ejecutados.index');
        Route::get('ejecutados/crear', [Employee\EjecutadoController::class, 'create'])->name('ejecutados.create');
        Route::post('ejecutados', [Employee\EjecutadoController::class, 'store'])->name('ejecutados.store');
        Route::delete('ejecutados/{ejecutado}', [Employee\EjecutadoController::class, 'destroy'])->name('ejecutados.destroy');

        // CM-7: entregas de herramientas (ENTREGA/DEVOLUCION). Sin macro
        // dedicada en el Excel -> CRUD simple (crudModal), como CM-1/2/3.
        Route::get('entregas', [Employee\EntregaController::class, 'index'])->name('entregas.index');
        Route::post('entregas', [Employee\EntregaController::class, 'store'])->name('entregas.store');
        Route::get('entregas/{entrega}/edit', [Employee\EntregaController::class, 'edit'])->name('entregas.edit');
        Route::delete('entregas/{entrega}', [Employee\EntregaController::class, 'destroy'])->name('entregas.destroy');

        // CM-8: resumen / panel de control (indicadores generales +
        // corte por cuadrilla, macro GenerarResumenPDF traducida en
        // App\Services\ControlMaterialesResumen).
        Route::get('resumen', [Employee\MaterialesResumenController::class, 'index'])->name('resumen.index');
        Route::get('resumen/{cuadrilla}/corte', [Employee\MaterialesResumenController::class, 'corte'])->name('resumen.corte');
        Route::post('resumen/{cuadrilla}/cerrar', [Employee\MaterialesResumenController::class, 'cerrar'])->name('resumen.cerrar');
        Route::get('resumen/{cuadrilla}/pdf', [Employee\MaterialesResumenController::class, 'pdf'])->name('resumen.pdf');

        // CM-9: imprimibles (actas en blanco para firmar en campo +
        // stickers de herramientas). Sin macro dedicada en el Excel.
        Route::get('imprimibles', [Employee\ImprimibleController::class, 'index'])->name('imprimibles.index');
        Route::get('imprimibles/acta-materiales', [Employee\ImprimibleController::class, 'actaMateriales'])->name('imprimibles.acta-materiales');
        Route::get('imprimibles/acta-herramientas', [Employee\ImprimibleController::class, 'actaHerramientas'])->name('imprimibles.acta-herramientas');
        Route::get('imprimibles/stickers', [Employee\ImprimibleController::class, 'stickers'])->name('imprimibles.stickers');

        // CM-10: inventario físico de fin de mes (hoja "INVENTARIO
        // FISICO"). Con historial, a diferencia del Excel (ver
        // App\Models\InventarioFisico).
        Route::get('inventario-fisico', [Employee\InventarioFisicoController::class, 'index'])->name('inventario-fisico.index');
        Route::get('inventario-fisico/crear', [Employee\InventarioFisicoController::class, 'create'])->name('inventario-fisico.create');
        Route::post('inventario-fisico', [Employee\InventarioFisicoController::class, 'store'])->name('inventario-fisico.store');
        Route::get('inventario-fisico/{inventarioFisico}', [Employee\InventarioFisicoController::class, 'show'])->name('inventario-fisico.show');
        Route::delete('inventario-fisico/{inventarioFisico}', [Employee\InventarioFisicoController::class, 'destroy'])->name('inventario-fisico.destroy');

        // CM-11: cierre de mes (macro CerrarMes traducida en
        // App\Services\ControlMaterialesCierre — archiva en vez de
        // borrar, ver ese servicio).
        Route::get('cierres', [Employee\CierreMaterialesController::class, 'index'])->name('cierres.index');
        Route::post('cierres', [Employee\CierreMaterialesController::class, 'store'])->name('cierres.store');
        Route::get('cierres/{cierre}', [Employee\CierreMaterialesController::class, 'show'])->name('cierres.show');
    });
});
