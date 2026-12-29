<?php

use App\Http\Controllers\AccesoController;
use App\Http\Controllers\AtencionController;
use App\Http\Controllers\AuditoriaController;
use App\Http\Controllers\PacienteController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/pacientes');

Route::middleware('guest')->group(function () {
    Route::get('/login', [AccesoController::class, 'formulario'])->name('login');
    Route::post('/login', [AccesoController::class, 'ingresar'])->middleware('throttle:10,1');
});

Route::middleware(['auth', 'empresa'])->group(function () {
    Route::post('/salir', [AccesoController::class, 'salir'])->name('salir');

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
    Route::get('/atenciones/{atencion}', [AtencionController::class, 'show'])->name('atenciones.show')->middleware('permiso:ver_historia_clinica');

    Route::get('/auditoria', [AuditoriaController::class, 'index'])->name('auditoria.index')->middleware('permiso:ver_auditoria_accesos');
});
