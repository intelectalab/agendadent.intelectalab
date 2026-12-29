<?php

use App\Http\Controllers\AccesoController;
use App\Http\Controllers\AgendaController;
use App\Http\Controllers\AtencionController;
use App\Http\Controllers\BuscadorController;
use App\Http\Controllers\OdontogramaController;
use App\Http\Controllers\AuditoriaController;
use App\Http\Controllers\CajaController;
use App\Http\Controllers\ConsentimientoController;
use App\Http\Controllers\PlantillaConsentimientoController;
use App\Http\Controllers\RecetaController;
use App\Http\Controllers\CuentaController;
use App\Http\Controllers\InicioController;
use App\Http\Controllers\ReporteController;
use App\Http\Controllers\SegundoFactorController;
use App\Http\Controllers\UsuarioController;
use App\Http\Controllers\PagoController;
use App\Http\Controllers\PlanController;
use App\Http\Controllers\ServicioController;
use App\Http\Controllers\PacienteController;
use Illuminate\Support\Facades\Route;


Route::middleware('guest')->group(function () {
    Route::get('/login', [AccesoController::class, 'formulario'])->name('login');
    Route::post('/login', [AccesoController::class, 'ingresar'])->middleware('throttle:10,1');
});

Route::middleware(['auth', 'empresa', 'seguridad'])->group(function () {
    Route::post('/salir', [AccesoController::class, 'salir'])->name('salir');
    Route::get('/', [InicioController::class, 'index'])->name('inicio');
    Route::get('/buscar', BuscadorController::class)->name('buscar');

    // Mi cuenta y segundo factor
    Route::get('/segundo-factor', [SegundoFactorController::class, 'formulario'])->name('segundo-factor');
    Route::post('/segundo-factor', [SegundoFactorController::class, 'verificar'])->name('segundo-factor.verificar')->middleware('throttle:10,1');
    Route::get('/mi-cuenta', [CuentaController::class, 'index'])->name('cuenta.index');
    Route::put('/mi-cuenta/clave', [CuentaController::class, 'cambiarClave'])->name('cuenta.clave');
    Route::get('/mi-cuenta/segundo-factor', [CuentaController::class, 'configurarSegundoFactor'])->name('cuenta.segundo-factor');
    Route::post('/mi-cuenta/segundo-factor', [CuentaController::class, 'activarSegundoFactor'])->name('cuenta.segundo-factor.activar');

    // Reportes
    Route::middleware('permiso:ver_reportes')->group(function () {
        Route::get('/reportes', [ReporteController::class, 'index'])->name('reportes.index');
        Route::get('/reportes/pagos.csv', [ReporteController::class, 'pagosCsv'])->name('reportes.pagos-csv');
    });

    // Usuarios
    Route::middleware('permiso:gestionar_usuarios')->group(function () {
        Route::get('/usuarios', [UsuarioController::class, 'index'])->name('usuarios.index');
        Route::get('/usuarios/nuevo', [UsuarioController::class, 'create'])->name('usuarios.create');
        Route::post('/usuarios', [UsuarioController::class, 'store'])->name('usuarios.store');
        Route::get('/usuarios/{usuario:uuid}/editar', [UsuarioController::class, 'edit'])->name('usuarios.edit');
        Route::put('/usuarios/{usuario:uuid}', [UsuarioController::class, 'update'])->name('usuarios.update');
        Route::post('/usuarios/{usuario:uuid}/restablecer-clave', [UsuarioController::class, 'restablecerClave'])->name('usuarios.restablecer-clave');
        Route::post('/usuarios/{usuario:uuid}/quitar-segundo-factor', [UsuarioController::class, 'quitarSegundoFactor'])->name('usuarios.quitar-segundo-factor');
    });

    Route::middleware('permiso:ver_agenda')->group(function () {
        Route::get('/agenda', [AgendaController::class, 'index'])->name('agenda.index');
        Route::middleware('permiso:gestionar_citas')->group(function () {
            Route::get('/agenda/citas/nueva', [AgendaController::class, 'create'])->name('agenda.citas.create');
            Route::post('/agenda/citas', [AgendaController::class, 'store'])->name('agenda.citas.store');
            Route::get('/agenda/citas/{cita}/editar', [AgendaController::class, 'edit'])->name('agenda.citas.edit');
            Route::put('/agenda/citas/{cita}', [AgendaController::class, 'update'])->name('agenda.citas.update');
            Route::patch('/agenda/citas/{cita}/mover', [AgendaController::class, 'mover'])->name('agenda.citas.mover');
        });
        Route::get('/agenda/citas/{cita}', [AgendaController::class, 'show'])->name('agenda.citas.show');
        Route::post('/agenda/citas/{cita}/estado', [AgendaController::class, 'estado'])->name('agenda.citas.estado');
    });

    Route::middleware('permiso:ver_pacientes')->group(function () {
        Route::get('/pacientes', [PacienteController::class, 'index'])->name('pacientes.index');
        Route::get('/pacientes/nuevo', [PacienteController::class, 'create'])->name('pacientes.create')->middleware('permiso:registrar_paciente');
        Route::post('/pacientes', [PacienteController::class, 'store'])->name('pacientes.store')->middleware('permiso:registrar_paciente');
        Route::get('/pacientes/{paciente}', [PacienteController::class, 'show'])->name('pacientes.show');
    });

    Route::middleware('permiso:registrar_atencion')->group(function () {
        Route::get('/pacientes/{paciente}/atenciones/nueva', [AtencionController::class, 'create'])->name('atenciones.create');
        Route::post('/pacientes/{paciente}/atenciones', [AtencionController::class, 'store'])->name('atenciones.store');
        Route::get('/atenciones/{atencion}/editar', [AtencionController::class, 'edit'])->name('atenciones.edit');
        Route::put('/atenciones/{atencion}', [AtencionController::class, 'update'])->name('atenciones.update');
        Route::post('/atenciones/{atencion}/corregir', [AtencionController::class, 'corregir'])->name('atenciones.corregir');
    });
    Route::post('/atenciones/{atencion}/firmar', [AtencionController::class, 'firmar'])->name('atenciones.firmar')->middleware('permiso:firmar_acto_clinico');
    Route::middleware('permiso:ver_historia_clinica')->group(function () {
        Route::get('/atenciones/{atencion}/odontograma', [OdontogramaController::class, 'show'])->name('odontogramas.show');
        Route::get('/odontogramas/{odontograma}', [OdontogramaController::class, 'version'])->name('odontogramas.version');
    });
    Route::middleware('permiso:registrar_atencion')->group(function () {
        Route::post('/atenciones/{atencion}/odontograma', [OdontogramaController::class, 'iniciar'])->name('odontogramas.iniciar');
        Route::put('/atenciones/{atencion}/odontograma/denticion', [OdontogramaController::class, 'dentadura'])->name('odontogramas.dentadura');
        Route::post('/atenciones/{atencion}/odontograma/hallazgos', [OdontogramaController::class, 'agregar'])->name('odontogramas.agregar');
        Route::delete('/atenciones/{atencion}/odontograma/hallazgos/{hallazgo}', [OdontogramaController::class, 'quitar'])->whereNumber('hallazgo')->name('odontogramas.quitar');
    });
    Route::post('/atenciones/{atencion}/odontograma/firmar', [OdontogramaController::class, 'firmar'])->name('odontogramas.firmar')->middleware('permiso:firmar_acto_clinico');
    Route::get('/atenciones/{atencion}', [AtencionController::class, 'show'])->name('atenciones.show')->middleware('permiso:ver_historia_clinica');

    // Consentimientos
    Route::middleware('permiso:registrar_consentimiento')->group(function () {
        Route::get('/atenciones/{atencion}/consentimientos/{plantilla}/imprimir', [ConsentimientoController::class, 'imprimir'])->name('consentimientos.imprimir');
        Route::post('/atenciones/{atencion}/consentimientos', [ConsentimientoController::class, 'store'])->name('consentimientos.store');
    });
    Route::get('/consentimientos/{consentimiento}/documento', [ConsentimientoController::class, 'documento'])->name('consentimientos.documento')->middleware('permiso:ver_historia_clinica');
    Route::middleware('permiso:gestionar_plantillas')->group(function () {
        Route::get('/plantillas-consentimiento', [PlantillaConsentimientoController::class, 'index'])->name('plantillas.index');
        Route::get('/plantillas-consentimiento/nueva', [PlantillaConsentimientoController::class, 'create'])->name('plantillas.create');
        Route::post('/plantillas-consentimiento', [PlantillaConsentimientoController::class, 'store'])->name('plantillas.store');
    });

    // Recetas
    Route::middleware('permiso:emitir_receta')->group(function () {
        Route::get('/atenciones/{atencion}/recetas/nueva', [RecetaController::class, 'create'])->name('recetas.create');
        Route::post('/atenciones/{atencion}/recetas', [RecetaController::class, 'store'])->name('recetas.store');
        Route::get('/recetas/{receta}/editar', [RecetaController::class, 'edit'])->name('recetas.edit');
        Route::put('/recetas/{receta}', [RecetaController::class, 'update'])->name('recetas.update');
        Route::post('/recetas/{receta}/firmar', [RecetaController::class, 'firmar'])->name('recetas.firmar');
    });
    Route::get('/recetas/{receta}', [RecetaController::class, 'show'])->name('recetas.show')->middleware('permiso:ver_historia_clinica');

    // Planes de tratamiento
    Route::middleware('permiso:ver_planes')->group(function () {
        Route::get('/pacientes/{paciente}/planes/nuevo', [PlanController::class, 'create'])->name('planes.create')->middleware('permiso:crear_plan');
        Route::post('/pacientes/{paciente}/planes', [PlanController::class, 'store'])->name('planes.store')->middleware('permiso:crear_plan');
        Route::get('/planes/{plan}', [PlanController::class, 'show'])->name('planes.show');
        Route::get('/planes/{plan}/editar', [PlanController::class, 'edit'])->name('planes.edit')->middleware('permiso:crear_plan');
        Route::put('/planes/{plan}', [PlanController::class, 'update'])->name('planes.update')->middleware('permiso:crear_plan');
        Route::middleware('permiso:aceptar_plan')->group(function () {
            Route::post('/planes/{plan}/aceptar', [PlanController::class, 'aceptar'])->name('planes.aceptar');
            Route::post('/planes/{plan}/rechazar', [PlanController::class, 'rechazar'])->name('planes.rechazar');
            Route::post('/planes/{plan}/anular', [PlanController::class, 'anular'])->name('planes.anular');
        });
    });

    // Cobros
    Route::middleware('permiso:registrar_pagos')->group(function () {
        Route::get('/pacientes/{paciente}/pagos/nuevo', [PagoController::class, 'create'])->name('pagos.create');
        Route::post('/pacientes/{paciente}/pagos', [PagoController::class, 'store'])->name('pagos.store');
    });
    Route::get('/pagos/{pago}', [PagoController::class, 'show'])->name('pagos.show')->middleware('permiso:ver_planes');

    // Caja
    Route::middleware('permiso:abrir_cerrar_caja')->group(function () {
        Route::get('/caja', [CajaController::class, 'index'])->name('caja.index');
        Route::post('/caja/abrir', [CajaController::class, 'abrir'])->name('caja.abrir');
        Route::post('/caja/{sesion}/cerrar', [CajaController::class, 'cerrar'])->name('caja.cerrar');
    });
    Route::middleware('permiso:ver_cierres_caja')->group(function () {
        Route::get('/caja/historial', [CajaController::class, 'historial'])->name('caja.historial');
        Route::get('/caja/sesiones/{sesion}', [CajaController::class, 'show'])->name('caja.sesiones.show');
    });

    // Configuración
    Route::middleware('permiso:gestionar_servicios')->group(function () {
        Route::get('/servicios', [ServicioController::class, 'index'])->name('servicios.index');
        Route::get('/servicios/nuevo', [ServicioController::class, 'create'])->name('servicios.create');
        Route::post('/servicios', [ServicioController::class, 'store'])->name('servicios.store');
        Route::get('/servicios/{servicio}/editar', [ServicioController::class, 'edit'])->name('servicios.edit');
        Route::put('/servicios/{servicio}', [ServicioController::class, 'update'])->name('servicios.update');
    });

    Route::get('/auditoria', [AuditoriaController::class, 'index'])->name('auditoria.index')->middleware('permiso:ver_auditoria_accesos');
});
