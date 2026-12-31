<?php

use App\Http\Controllers\AccesoController;
use App\Http\Controllers\AgendaController;
use App\Http\Controllers\AtencionController;
use App\Http\Controllers\AccesoPortalController;
use App\Http\Controllers\CampaniaController;
use App\Http\Controllers\FormularioController;
use App\Http\Controllers\PortalController;
use App\Http\Controllers\ComisionController;
use App\Http\Controllers\EsterilizacionController;
use App\Http\Controllers\InventarioController;
use App\Http\Controllers\LaboratorioController;
use App\Http\Controllers\GastoController;
use App\Http\Controllers\RecuperarClaveController;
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
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ControlController;
use App\Http\Controllers\MensajeController;
use App\Http\Controllers\PeriodontogramaController;
use App\Http\Controllers\EndodonciaController;
use App\Http\Controllers\ImplanteController;
use App\Http\Controllers\EsteticaController;
use App\Http\Controllers\OrtodonciaController;
use App\Http\Controllers\WebhookWhatsAppController;
use App\Http\Controllers\SegundoFactorController;
use App\Http\Controllers\UsuarioController;
use App\Http\Controllers\PagoController;
use App\Http\Controllers\PlanController;
use App\Http\Controllers\ServicioController;
use App\Http\Controllers\PacienteController;
use Illuminate\Support\Facades\Route;

/*
 * Tres caras del mismo sistema. En producción cada una va en su subdominio
 * (DOMINIO_COMERCIAL, DOMINIO_APP, DOMINIO_PACIENTES). Sin esos valores todo
 * responde en un solo dominio: el panel en /, la página comercial en /conoce y
 * el portal en /portal/{clínica}.
 */
$dominios = config('agendadent.dominios');
$separado = filled($dominios['comercial']) && filled($dominios['app']) && filled($dominios['pacientes']);

// Página comercial
if ($separado) {
    Route::domain($dominios['comercial'])->group(function () {
        Route::view('/', 'comercial.inicio')->name('comercial');
    });
} else {
    Route::view('/conoce', 'comercial.inicio')->name('comercial');
}

// Panel del staff
Route::domain($separado ? $dominios['app'] : null)->group(function () {

Route::middleware('guest')->group(function () {
    Route::get('/login', [AccesoController::class, 'formulario'])->name('login');
    Route::post('/login', [AccesoController::class, 'ingresar'])->middleware('throttle:10,1');
    Route::get('/olvide-mi-clave', [RecuperarClaveController::class, 'formulario'])->name('clave.olvide');
    Route::post('/olvide-mi-clave', [RecuperarClaveController::class, 'enviar'])->middleware('throttle:5,10')->name('clave.enviar');
    Route::get('/restablecer-clave/{token}', [RecuperarClaveController::class, 'restablecer'])->name('clave.restablecer');
    Route::post('/restablecer-clave/{token}', [RecuperarClaveController::class, 'guardar'])->middleware('throttle:10,1')->name('clave.guardar');
});

Route::middleware(['auth:web', 'empresa', 'seguridad'])->group(function () {
    Route::post('/salir', [AccesoController::class, 'salir'])->name('salir');
    Route::get('/', [InicioController::class, 'index'])->name('inicio');
    Route::get('/buscar', BuscadorController::class)->name('buscar');

    // Inventario
    Route::middleware('permiso:gestionar_esterilizacion')->prefix('esterilizacion')->name('esterilizacion.')->group(function () {
        Route::get('/', [EsterilizacionController::class, 'index'])->name('index');
        Route::post('/equipos', [EsterilizacionController::class, 'guardarEquipo'])->name('equipos.store');
        Route::get('/equipos/{equipo}', [EsterilizacionController::class, 'equipo'])->name('equipo');
        Route::post('/equipos/{equipo}/mantenimiento', [EsterilizacionController::class, 'mantenimiento'])->name('mantenimiento');
        Route::get('/ciclos/nuevo', [EsterilizacionController::class, 'nuevoCiclo'])->name('ciclos.create');
        Route::post('/ciclos', [EsterilizacionController::class, 'guardarCiclo'])->name('ciclos.store');
        Route::get('/ciclos/{ciclo}', [EsterilizacionController::class, 'ciclo'])->name('ciclo');
        Route::get('/ciclos/{ciclo}/etiquetas', [EsterilizacionController::class, 'etiquetas'])->name('etiquetas');
        Route::post('/ciclos/{ciclo}/anular', [EsterilizacionController::class, 'anular'])->name('anular');
        Route::post('/controles', [EsterilizacionController::class, 'guardarControl'])->name('controles.store');
        Route::get('/documentos', [EsterilizacionController::class, 'documentos'])->name('documentos');
        Route::post('/documentos', [EsterilizacionController::class, 'guardarDocumento'])->name('documentos.store');
        Route::get('/documentos/{documento}/archivo', [EsterilizacionController::class, 'archivoDocumento'])->name('documentos.archivo');
        Route::get('/trazabilidad', [EsterilizacionController::class, 'trazabilidad'])->name('trazabilidad');
    });
    Route::post('/atenciones/{atencion}/paquetes', [EsterilizacionController::class, 'usarPaquete'])->name('atenciones.paquetes');
    Route::middleware('permiso:gestionar_formularios')->group(function () {
        Route::get('/formularios', [FormularioController::class, 'index'])->name('formularios.index');
        Route::get('/formularios/nuevo', [FormularioController::class, 'create'])->name('formularios.create');
        Route::post('/formularios', [FormularioController::class, 'store'])->name('formularios.store');
        Route::post('/formularios/{formulario}/activar', [FormularioController::class, 'activar'])->name('formularios.activar');
    });
    Route::middleware('permiso:registrar_paciente')->group(function () {
        Route::get('/pacientes/{paciente}/formularios/{formulario}', [FormularioController::class, 'llenar'])->name('formularios.llenar');
        Route::post('/pacientes/{paciente}/formularios/{formulario}', [FormularioController::class, 'guardarRespuesta'])->name('formularios.guardar');
        Route::post('/pacientes/{paciente}/portal', [AccesoPortalController::class, 'invitar'])->name('acceso-portal.invitar');
        Route::post('/pacientes/{paciente}/portal/revocar', [AccesoPortalController::class, 'revocar'])->name('acceso-portal.revocar');
    });
    Route::get('/respuestas/{respuesta}', [FormularioController::class, 'respuesta'])->name('formularios.respuesta')->middleware('permiso:ver_pacientes');
    Route::post('/respuestas/{respuesta}/revisar', [FormularioController::class, 'revisar'])->name('formularios.revisar')->middleware('permiso:ver_historia_clinica');
    Route::middleware('permiso:gestionar_citas')->group(function () {
        Route::get('/solicitudes-cita', [AccesoPortalController::class, 'solicitudes'])->name('solicitudes.index');
        Route::post('/solicitudes-cita/{solicitud}/rechazar', [AccesoPortalController::class, 'rechazar'])->name('solicitudes.rechazar');
    });
    Route::middleware('permiso:gestionar_campanias')->prefix('campanias')->name('campanias.')->group(function () {
        Route::get('/', [CampaniaController::class, 'index'])->name('index');
        Route::get('/nueva', [CampaniaController::class, 'create'])->name('create');
        Route::post('/', [CampaniaController::class, 'store'])->name('store');
        Route::get('/{campania}', [CampaniaController::class, 'show'])->name('show');
        Route::post('/{campania}/rearmar', [CampaniaController::class, 'rearmar'])->name('rearmar');
        Route::post('/{campania}/destinatarios/{destinatario}/excluir', [CampaniaController::class, 'excluir'])->name('excluir');
        Route::post('/{campania}/enviar', [CampaniaController::class, 'enviar'])->name('enviar')->middleware('throttle:6,1');
        Route::post('/{campania}/destinatarios/{destinatario}/marcar', [CampaniaController::class, 'marcar'])->name('marcar');
        Route::post('/{campania}/cerrar', [CampaniaController::class, 'cerrar'])->name('cerrar');
    });
    Route::middleware('permiso:ver_comisiones')->prefix('comisiones')->name('comisiones.')->group(function () {
        Route::get('/', [ComisionController::class, 'index'])->name('index');
        Route::get('/reglas', [ComisionController::class, 'reglas'])->name('reglas');
        Route::post('/reglas', [ComisionController::class, 'guardarRegla'])->name('reglas.store');
        Route::post('/reglas/{regla}/terminar', [ComisionController::class, 'terminarRegla'])->name('reglas.terminar');
        Route::get('/margen', [ComisionController::class, 'margen'])->name('margen');
        Route::get('/profesionales/{profesional}', [ComisionController::class, 'profesional'])->name('profesional');
        Route::post('/profesionales/{profesional}/liquidar', [ComisionController::class, 'liquidar'])->name('liquidar');
        Route::post('/liquidaciones/{liquidacion}/pagar', [ComisionController::class, 'pagar'])->name('pagar');
        Route::post('/liquidaciones/{liquidacion}/anular', [ComisionController::class, 'anular'])->name('anular');
    });
    Route::get('/comisiones/liquidaciones/{liquidacion}', [ComisionController::class, 'liquidacion'])->name('comisiones.liquidacion');
    Route::get('/mis-comisiones', [ComisionController::class, 'mias'])->name('comisiones.mias');
    Route::middleware('permiso:gestionar_laboratorio')->group(function () {
        Route::get('/laboratorio', [LaboratorioController::class, 'index'])->name('laboratorio.index');
        Route::post('/laboratorio/laboratorios', [LaboratorioController::class, 'guardarLaboratorio'])->name('laboratorio.laboratorios.store');
        Route::get('/laboratorio/ordenes/nueva', [LaboratorioController::class, 'create'])->name('laboratorio.create');
        Route::post('/laboratorio/ordenes', [LaboratorioController::class, 'store'])->name('laboratorio.store');
        Route::get('/laboratorio/ordenes/{orden}', [LaboratorioController::class, 'show'])->name('laboratorio.show');
        Route::post('/laboratorio/ordenes/{orden}/estado', [LaboratorioController::class, 'estado'])->name('laboratorio.estado');
        Route::post('/laboratorio/ordenes/{orden}/reenviar', [LaboratorioController::class, 'reenviar'])->name('laboratorio.reenviar');
        Route::post('/laboratorio/ordenes/{orden}/gasto', [LaboratorioController::class, 'registrarGasto'])->name('laboratorio.gasto')->middleware('permiso:registrar_gastos');
    });
    Route::middleware('permiso:gestionar_inventario')->group(function () {
        Route::get('/inventario', [InventarioController::class, 'index'])->name('inventario.index');
        Route::get('/inventario/productos/nuevo', [InventarioController::class, 'create'])->name('inventario.create');
        Route::post('/inventario/productos', [InventarioController::class, 'store'])->name('inventario.store');
        Route::get('/inventario/productos/{producto}', [InventarioController::class, 'show'])->name('inventario.show');
        Route::get('/inventario/productos/{producto}/editar', [InventarioController::class, 'edit'])->name('inventario.edit');
        Route::put('/inventario/productos/{producto}', [InventarioController::class, 'update'])->name('inventario.update');
        Route::post('/inventario/productos/{producto}/ingreso', [InventarioController::class, 'ingreso'])->name('inventario.ingreso');
        Route::post('/inventario/lotes/{lote}/movimiento', [InventarioController::class, 'movimiento'])->name('inventario.movimiento');
        Route::post('/inventario/lotes/{lote}/transferir', [InventarioController::class, 'transferir'])->name('inventario.transferir');
        Route::post('/inventario/productos/{producto}/minimos', [InventarioController::class, 'minimo'])->name('inventario.minimos');
        Route::get('/inventario/almacenes', [InventarioController::class, 'almacenes'])->name('inventario.almacenes');
        Route::post('/inventario/almacenes', [InventarioController::class, 'guardarAlmacen'])->name('inventario.almacenes.store');
        Route::post('/inventario/almacenes/sillones', [InventarioController::class, 'sillones'])->name('inventario.almacenes.sillones');
    });
    Route::post('/atenciones/{atencion}/insumos', [InventarioController::class, 'consumo'])->name('inventario.consumo')->middleware('permiso:registrar_atencion');

    // Gastos
    Route::middleware('permiso:registrar_gastos')->group(function () {
        Route::get('/gastos/nuevo', [GastoController::class, 'create'])->name('gastos.create');
        Route::post('/gastos', [GastoController::class, 'store'])->name('gastos.store');
        Route::post('/gastos/{gasto}/pagar', [GastoController::class, 'pagar'])->name('gastos.pagar');
        Route::post('/gastos/{gasto}/anular', [GastoController::class, 'anular'])->name('gastos.anular');
    });
    Route::middleware('permiso:ver_gastos')->group(function () {
        Route::get('/gastos', [GastoController::class, 'index'])->name('gastos.index');
        Route::get('/gastos/{gasto}/documento', [GastoController::class, 'documento'])->name('gastos.documento');
    });

    // Mi cuenta y segundo factor
    Route::get('/segundo-factor', [SegundoFactorController::class, 'formulario'])->name('segundo-factor');
    Route::post('/segundo-factor', [SegundoFactorController::class, 'verificar'])->name('segundo-factor.verificar')->middleware('throttle:10,1');
    Route::get('/mi-cuenta', [CuentaController::class, 'index'])->name('cuenta.index');
    Route::put('/mi-cuenta/clave', [CuentaController::class, 'cambiarClave'])->name('cuenta.clave');
    Route::get('/mi-cuenta/segundo-factor', [CuentaController::class, 'configurarSegundoFactor'])->name('cuenta.segundo-factor');
    Route::post('/mi-cuenta/segundo-factor', [CuentaController::class, 'activarSegundoFactor'])->name('cuenta.segundo-factor.activar');

    // Reportes
    Route::middleware('permiso:gestionar_controles')->group(function () {
        Route::get('/controles', [ControlController::class, 'index'])->name('controles.index');
        Route::post('/controles/{control}/avisar', [ControlController::class, 'avisar'])->name('controles.avisar');
        Route::post('/controles/{control}/descartar', [ControlController::class, 'descartar'])->name('controles.descartar');
        Route::get('/mensajes', [MensajeController::class, 'index'])->name('mensajes.index');
        Route::post('/mensajes/recordatorios', [MensajeController::class, 'enviarAhora'])->middleware('throttle:6,1')->name('mensajes.enviar');
    });
    Route::post('/controles/reglas', [ControlController::class, 'reglas'])->middleware('permiso:gestionar_servicios')->name('controles.reglas');

    Route::get('/dashboard', [DashboardController::class, 'index'])->middleware('permiso:ver_dashboard')->name('dashboard');

    Route::middleware('permiso:ver_reportes')->group(function () {
        Route::get('/reportes', [ReporteController::class, 'index'])->name('reportes.index');
        Route::get('/reportes/pagos.csv', [ReporteController::class, 'pagosCsv'])->name('reportes.pagos-csv');
    });

    // Usuarios
    Route::middleware('permiso:gestionar_usuarios')->group(function () {
        Route::get('/usuarios', [UsuarioController::class, 'index'])->name('usuarios.index');
        Route::get('/suscripcion', [\App\Http\Controllers\SuscripcionController::class, 'index'])->name('suscripcion.index');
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
            Route::get('/lista-espera', [\App\Http\Controllers\ListaEsperaController::class, 'index'])->name('lista-espera.index');
            Route::post('/lista-espera', [\App\Http\Controllers\ListaEsperaController::class, 'store'])->name('lista-espera.store');
            Route::post('/lista-espera/{entrada}/cancelar', [\App\Http\Controllers\ListaEsperaController::class, 'cancelar'])->name('lista-espera.cancelar');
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
        Route::middleware('permiso:importar_pacientes')->group(function () {
            Route::get('/pacientes/importar', [\App\Http\Controllers\ImportacionPacientesController::class, 'create'])->name('pacientes.importar');
            Route::get('/pacientes/importar/plantilla', [\App\Http\Controllers\ImportacionPacientesController::class, 'plantilla'])->name('pacientes.importar.plantilla');
            Route::post('/pacientes/importar', [\App\Http\Controllers\ImportacionPacientesController::class, 'revisar'])->name('pacientes.importar.revisar');
            Route::post('/pacientes/importar/confirmar', [\App\Http\Controllers\ImportacionPacientesController::class, 'confirmar'])->name('pacientes.importar.confirmar');
        });
        Route::post('/pacientes', [PacienteController::class, 'store'])->name('pacientes.store')->middleware('permiso:registrar_paciente');
        Route::get('/pacientes/{paciente}', [PacienteController::class, 'show'])->name('pacientes.show');
        Route::post('/pacientes/{paciente}/convenio', [\App\Http\Controllers\ConvenioController::class, 'asignar'])->name('pacientes.convenio')->middleware('permiso:registrar_paciente');
        Route::post('/pacientes/{paciente}/preferencias', [PacienteController::class, 'preferencias'])->name('pacientes.preferencias')->middleware('permiso:registrar_paciente');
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
        Route::get('/atenciones/{atencion}/periodontograma', [PeriodontogramaController::class, 'show'])->name('periodontogramas.show');
        Route::get('/atenciones/{atencion}/endodoncia', [EndodonciaController::class, 'show'])->name('endodoncia.show');
        Route::get('/atenciones/{atencion}/implantes', [ImplanteController::class, 'show'])->name('implantes.show');
        Route::get('/pacientes/{paciente}/pasaporte-implantes', [ImplanteController::class, 'pasaporte'])->name('implantes.pasaporte');
        Route::get('/trazabilidad-lotes', [ImplanteController::class, 'lotes'])->name('implantes.lotes');
        Route::get('/atenciones/{atencion}/estetica', [EsteticaController::class, 'show'])->name('estetica.show');
        Route::get('/ortodoncia', [OrtodonciaController::class, 'index'])->name('ortodoncia.index');
        Route::get('/ortodoncia/{caso}', [OrtodonciaController::class, 'caso'])->name('ortodoncia.caso');
        Route::get('/atenciones/{atencion}/ortodoncia', [OrtodonciaController::class, 'atencion'])->name('ortodoncia.atencion');
        Route::get('/imagenes/{imagen}', [OrtodonciaController::class, 'imagen'])->name('imagenes.ver');
    });
    Route::middleware('permiso:registrar_atencion')->group(function () {
        Route::post('/atenciones/{atencion}/odontograma', [OdontogramaController::class, 'iniciar'])->name('odontogramas.iniciar');
        Route::post('/atenciones/{atencion}/periodontograma', [PeriodontogramaController::class, 'iniciar'])->name('periodontogramas.iniciar');
        Route::put('/atenciones/{atencion}/periodontograma', [PeriodontogramaController::class, 'guardar'])->name('periodontogramas.guardar');
        Route::post('/atenciones/{atencion}/endodoncia/pruebas', [EndodonciaController::class, 'prueba'])->name('endodoncia.prueba');
        Route::post('/atenciones/{atencion}/implantes', [ImplanteController::class, 'colocar'])->name('implantes.colocar');
        Route::delete('/atenciones/{atencion}/implantes/{implante}', [ImplanteController::class, 'quitar'])->name('implantes.quitar');
        Route::post('/atenciones/{atencion}/implantes/{implante}/controles', [ImplanteController::class, 'control'])->name('implantes.control');
        Route::post('/implantes/{implante}/estado', [ImplanteController::class, 'estado'])->name('implantes.estado');
        Route::post('/atenciones/{atencion}/estetica', [EsteticaController::class, 'registrar'])->name('estetica.registrar');
        Route::post('/pacientes/{paciente}/ortodoncia', [OrtodonciaController::class, 'crear'])->name('ortodoncia.crear');
        Route::post('/ortodoncia/{caso}/estado', [OrtodonciaController::class, 'estado'])->name('ortodoncia.estado');
        Route::post('/ortodoncia/{caso}/extender', [OrtodonciaController::class, 'extender'])->name('ortodoncia.extender');
        Route::post('/ortodoncia/{caso}/fases/{fase}', [OrtodonciaController::class, 'fase'])->whereNumber('fase')->name('ortodoncia.fase');
        Route::post('/atenciones/{atencion}/ortodoncia/control', [OrtodonciaController::class, 'control'])->name('ortodoncia.control');
        Route::post('/atenciones/{atencion}/ortodoncia/aparatos', [OrtodonciaController::class, 'instalar'])->name('ortodoncia.instalar');
        Route::post('/atenciones/{atencion}/ortodoncia/aparatos/{aparato}/retirar', [OrtodonciaController::class, 'retirar'])->whereNumber('aparato')->name('ortodoncia.retirar');
        Route::post('/atenciones/{atencion}/imagenes', [OrtodonciaController::class, 'subirImagen'])->name('imagenes.subir');
        Route::delete('/atenciones/{atencion}/endodoncia/pruebas/{prueba}', [EndodonciaController::class, 'quitarPrueba'])->whereNumber('prueba')->name('endodoncia.prueba.quitar');
        Route::post('/atenciones/{atencion}/endodoncia/tratamientos', [EndodonciaController::class, 'tratamiento'])->name('endodoncia.tratamiento');
        Route::delete('/atenciones/{atencion}/endodoncia/tratamientos/{tratamiento}', [EndodonciaController::class, 'quitarTratamiento'])->name('endodoncia.tratamiento.quitar');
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
        Route::post('/planes/{plan}/items/{item}/ejecutar', [PlanController::class, 'ejecutarItem'])->name('planes.items.ejecutar')->middleware('permiso:registrar_atencion');
        Route::get('/planes/{plan}/items/{item}/insumos', [\App\Http\Controllers\InsumoProcedimientoController::class, 'confirmar'])->name('planes.items.insumos')->middleware('permiso:registrar_atencion');
        Route::post('/planes/{plan}/items/{item}/insumos', [\App\Http\Controllers\InsumoProcedimientoController::class, 'registrar'])->name('planes.items.insumos.registrar')->middleware('permiso:registrar_atencion');
        Route::get('/planes/{plan}/editar', [PlanController::class, 'edit'])->name('planes.edit')->middleware('permiso:crear_plan');
        Route::put('/planes/{plan}', [PlanController::class, 'update'])->name('planes.update')->middleware('permiso:crear_plan');
        Route::post('/planes/{plan}/alternativa', [PlanController::class, 'alternativa'])->name('planes.alternativa')->middleware('permiso:crear_plan');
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
    Route::middleware('permiso:gestionar_campos')->group(function () {
        Route::get('/campos-propios', [\App\Http\Controllers\CampoPersonalizadoController::class, 'index'])->name('campos.index');
        Route::post('/campos-propios', [\App\Http\Controllers\CampoPersonalizadoController::class, 'store'])->name('campos.store');
        Route::put('/campos-propios/{campo}', [\App\Http\Controllers\CampoPersonalizadoController::class, 'update'])->name('campos.update');
    });
    Route::post('/campos-propios/{ambito}/{entidad}', [\App\Http\Controllers\CampoPersonalizadoController::class, 'guardarValores'])->name('campos.valores')->where('ambito', 'paciente|atencion|caso_ortodoncia|sesion_estetica');

    Route::middleware('permiso:gestionar_servicios')->group(function () {
        Route::get('/servicios/{servicio}/insumos', [\App\Http\Controllers\InsumoProcedimientoController::class, 'receta'])->name('servicios.insumos');
        Route::post('/servicios/{servicio}/insumos', [\App\Http\Controllers\InsumoProcedimientoController::class, 'agregar'])->name('servicios.insumos.store');
        Route::delete('/servicios/{servicio}/insumos/{insumo}', [\App\Http\Controllers\InsumoProcedimientoController::class, 'quitar'])->name('servicios.insumos.destroy');
        Route::get('/aranceles', [\App\Http\Controllers\ConvenioController::class, 'index'])->name('convenios.index');
        Route::post('/aranceles/listas', [\App\Http\Controllers\ConvenioController::class, 'guardarLista'])->name('convenios.listas.store');
        Route::get('/aranceles/listas/{lista}', [\App\Http\Controllers\ConvenioController::class, 'lista'])->name('convenios.lista');
        Route::put('/aranceles/listas/{lista}', [\App\Http\Controllers\ConvenioController::class, 'guardarPrecios'])->name('convenios.precios');
        Route::post('/aranceles/listas/{lista}/estado', [\App\Http\Controllers\ConvenioController::class, 'estadoLista'])->name('convenios.lista.estado');
        Route::post('/aranceles/convenios', [\App\Http\Controllers\ConvenioController::class, 'guardarConvenio'])->name('convenios.store');
        Route::post('/aranceles/convenios/{convenio}/estado', [\App\Http\Controllers\ConvenioController::class, 'estadoConvenio'])->name('convenios.estado');
        Route::post('/aranceles/umbral', [\App\Http\Controllers\ConvenioController::class, 'umbral'])->name('convenios.umbral');
        Route::get('/servicios', [ServicioController::class, 'index'])->name('servicios.index');
        Route::get('/servicios/nuevo', [ServicioController::class, 'create'])->name('servicios.create');
        Route::post('/servicios', [ServicioController::class, 'store'])->name('servicios.store');
        Route::get('/servicios/{servicio}/editar', [ServicioController::class, 'edit'])->name('servicios.edit');
        Route::put('/servicios/{servicio}', [ServicioController::class, 'update'])->name('servicios.update');
    });

    Route::get('/auditoria', [AuditoriaController::class, 'index'])->name('auditoria.index')->middleware('permiso:ver_auditoria_accesos');
});

});

// Webhook de WhatsApp (Meta). Fuera de la sesión y del CSRF; se valida con la firma.
Route::get('/webhooks/whatsapp', [WebhookWhatsAppController::class, 'verificar'])->name('webhooks.whatsapp.verificar');
Route::post('/webhooks/whatsapp', [WebhookWhatsAppController::class, 'recibir'])->name('webhooks.whatsapp')
    ->withoutMiddleware([\Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class, \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class]);

// Portal del paciente: otro dominio de autenticación (CLAUDE.md 2.10).
if ($separado) {
    // Sin clínica en la dirección: el paciente entra con el enlace que le mandó su clínica.
    Route::domain($dominios['pacientes'])->group(function () {
        Route::view('/', 'portal.sin-clinica')->name('portal.sin-clinica');
    });
}
Route::domain($separado ? $dominios['pacientes'] : null)->prefix($separado ? '{empresa}' : 'portal/{empresa}')->where(['empresa' => '[0-9a-fA-F-]{36}'])->middleware('portal')->name('portal.')->group(function () {
    Route::get('/ingresar', [PortalController::class, 'ingresar'])->name('ingresar');
    Route::post('/ingresar', [PortalController::class, 'autenticar'])->name('autenticar');
    Route::get('/activar/{token}', [PortalController::class, 'activar'])->name('activar');
    Route::post('/activar/{token}', [PortalController::class, 'guardarClave'])->name('activar.guardar')->middleware('throttle:10,1');
    Route::middleware('auth:paciente')->group(function () {
        Route::get('/', [PortalController::class, 'inicio'])->name('inicio');
        Route::post('/salir', [PortalController::class, 'salir'])->name('salir');
        Route::get('/solicitar-cita', [PortalController::class, 'solicitar'])->name('solicitar');
        Route::post('/solicitar-cita', [PortalController::class, 'guardarSolicitud'])->name('solicitar.guardar')->middleware('throttle:10,1');
        Route::post('/solicitudes/{solicitud}/cancelar', [PortalController::class, 'cancelarSolicitud'])->name('solicitud.cancelar');
        Route::get('/formularios/{formulario}', [PortalController::class, 'formulario'])->name('formulario');
        Route::post('/formularios/{formulario}', [PortalController::class, 'responder'])->name('formulario.responder');
        Route::get('/constancias/{pago}', [PortalController::class, 'constancia'])->name('constancia');
    });
});
