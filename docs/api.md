# Contratos de API

AgendaDent · GRUPO DE SOLUCIONES CREATIVAS

API REST sobre JSON. Prefijo `/api/v1`. Todo recurso respeta el aislamiento por
empresa descrito en `CLAUDE.md`, invariante 2.1.

---

## 1. Convenciones generales

- Rutas en plural y en español: `/pacientes`, `/historias-clinicas`.
- Identificadores: UUID en la URL pública. No se exponen identificadores
  autoincrementales.
- Fechas en ISO 8601 con zona horaria.
- Montos como cadena decimal (`"1250.00"`), nunca como número de punto flotante.
- Paginación por cursor: `?cursor=&limite=` (máximo 100).
- Filtros como parámetros explícitos. No se acepta filtrado genérico por campo
  arbitrario.

### Cabeceras

| Cabecera | Uso |
| --- | --- |
| `Authorization: Bearer <token>` | Obligatoria salvo en autenticación |
| `X-Sede-Id` | Sede activa. Debe pertenecer a la empresa del usuario |
| `Idempotency-Key` | Obligatoria en `POST` de pagos y comprobantes |

**La empresa nunca viaja en la petición.** Se deriva del token. Un `empresa_id` en
el cuerpo de una petición se ignora; si no coincide con el del token, se responde
`403`.

### Respuesta de error

```json
{
  "error": {
    "codigo": "ATENCION_FIRMADA_INMUTABLE",
    "mensaje": "La atención ya fue firmada y no admite modificación.",
    "detalles": { "atencion_id": "..." }
  }
}
```

`codigo` es estable y en mayúsculas: el cliente decide por él, nunca por el texto.
`mensaje` está en español y es apto para mostrarse al usuario.

| HTTP | Uso |
| --- | --- |
| 400 | Petición malformada |
| 401 | Sin autenticación o token vencido |
| 403 | Sin permiso, o recurso de otra empresa |
| 404 | No existe **o** pertenece a otra empresa (no se distingue) |
| 409 | Conflicto de estado: acto ya firmado, comprobante ya emitido |
| 422 | Validación de negocio |
| 503 | Servicio externo no disponible; incluye `reintentar_en` |

> Un recurso de otra empresa responde `404`, no `403`. Distinguirlos filtra
> información sobre la existencia de registros ajenos.

---

## 2. Autenticación

| Método | Ruta | Nota |
| --- | --- | --- |
| POST | `/auth/login` | Devuelve token y si requiere segundo factor |
| POST | `/auth/segundo-factor` | Verifica el código |
| POST | `/auth/refrescar` | |
| POST | `/auth/salir` | Revoca el token |
| GET | `/auth/yo` | Usuario, empresa, sedes y permisos efectivos |

El token lleva `empresa_id`, `usuario_id` y la lista de permisos. Su vigencia es
corta; la sesión se mantiene con el refresco.

---

## 3. Pacientes e historia clínica

| Método | Ruta | Nota |
| --- | --- | --- |
| GET | `/pacientes` | Filtros: `documento`, `nombre`, `telefono` |
| POST | `/pacientes` | Si el documento es DNI, valida contra RENIEC |
| GET | `/pacientes/{id}` | |
| PATCH | `/pacientes/{id}` | Solo datos administrativos |
| POST | `/pacientes/{id}/anonimizar` | Ejercicio del derecho de supresión |
| GET | `/pacientes/{id}/historia-clinica` | |
| GET | `/historias-clinicas/{id}/atenciones` | |

### Validación RENIEC

`POST /pacientes` con `tipo_documento: "DNI"` consulta RENIEC. Si el servicio no
responde, **el paciente se crea igual** con `validado_reniec_en` nulo y se encola el
reintento. No se bloquea la admisión por un servicio externo caído.

---

## 4. Atención clínica

| Método | Ruta | Nota |
| --- | --- | --- |
| POST | `/historias-clinicas/{id}/atenciones` | Crea en borrador |
| PATCH | `/atenciones/{id}` | **Solo mientras `firmada_en` sea nulo** |
| POST | `/atenciones/{id}/firmar` | Operación terminal |
| POST | `/atenciones/{id}/corregir` | Crea una atención nueva enlazada |
| GET | `/atenciones/{id}` | |

### Firma

```http
POST /api/v1/atenciones/{id}/firmar
{
  "firma_valor": "<firma sobre la representación canónica>",
  "certificado": "<certificado en base64>",
  "algoritmo": "SHA256withRSA"
}
```

El servidor entrega previamente la representación canónica a firmar:

```http
GET /api/v1/atenciones/{id}/representacion-canonica
```

Esto permite firmar en el cliente sin que la clave privada salga del equipo del
profesional. Si la clave está custodiada en servidor, el cliente envía solo su
confirmación y el servidor firma; ambos caminos deben existir detrás de la misma
interfaz (ver decisión abierta 4 del paquete de traspaso).

Respuestas: `409 ATENCION_YA_FIRMADA`, `422 CERTIFICADO_NO_AUTORIZADO`
(la huella no coincide con `profesional.certificado_huella`),
`422 PROFESIONAL_SIN_COLEGIATURA`.

---

## 5. Odontograma

| Método | Ruta | Nota |
| --- | --- | --- |
| POST | `/historias-clinicas/{id}/odontograma-inicial` | Una sola vez por historia |
| GET | `/historias-clinicas/{id}/odontograma` | Versión vigente compuesta |
| GET | `/historias-clinicas/{id}/odontograma/historial` | Todas las versiones |
| GET | `/odontogramas/{id}` | Una versión concreta |
| POST | `/atenciones/{id}/odontograma-evolucion` | Nueva versión |

```json
{
  "dentadura": "permanente",
  "hallazgos": [
    {
      "pieza_fdi": 16,
      "superficie": "oclusal_incisal",
      "codigo_hallazgo": "<código del catálogo NTS 188>",
      "posicion_recuadro": "superior",
      "estado": "malo",
      "especificaciones": null,
      "observaciones": null
    }
  ]
}
```

Errores propios: `409 ODONTOGRAMA_INICIAL_YA_EXISTE`,
`422 PIEZA_FDI_INVALIDA`, `422 CODIGO_HALLAZGO_NO_VIGENTE`,
`403 ODONTOGRAMA_INICIAL_INMUTABLE` ante cualquier intento de modificación.

`GET /catalogos/hallazgos` y `GET /catalogos/piezas-fdi` entregan los catálogos
vigentes para que el cliente valide antes de enviar.

---

## 6. Planes, cuotas y cobranza

| Método | Ruta | Nota |
| --- | --- | --- |
| POST | `/historias-clinicas/{id}/planes` | Borrador |
| PATCH | `/planes/{id}` | Solo en borrador o presentado |
| POST | `/planes/{id}/presentar` | Congela la versión presentada |
| POST | `/planes/{id}/aceptar` | Recibe los ítems aceptados y el cronograma |
| GET | `/planes/{id}` | Incluye saldo derivado |
| POST | `/planes/{id}/sesiones` | Requiere `atencion_id` firmada |
| GET | `/pacientes/{id}/estado-cuenta` | `?formato=json\|pdf` |

### Aceptación

```json
{
  "items_aceptados": ["<uuid>", "<uuid>"],
  "cuotas": [
    { "numero": 1, "vence_el": "2027-01-15", "monto": "500.00" },
    { "numero": 2, "vence_el": "2027-02-15", "monto": "500.00" }
  ]
}
```

La suma de cuotas debe igualar el total de los ítems aceptados, o se responde
`422 CRONOGRAMA_NO_CUADRA`. Al aceptar, los precios quedan congelados.

### Pagos

```http
POST /api/v1/pagos
Idempotency-Key: <uuid>
{
  "paciente_id": "...",
  "medio": "efectivo",
  "monto": "500.00",
  "aplicaciones": [ { "cuota_id": "...", "monto": "500.00" } ]
}
```

La suma de `aplicaciones` no puede exceder `monto`. Un excedente queda como saldo a
favor, no como aplicación parcial silenciosa.

**El saldo nunca se envía ni se acepta desde el cliente.** Es siempre derivado.

---

## 7. Facturación

| Método | Ruta | Nota |
| --- | --- | --- |
| POST | `/comprobantes` | Asíncrono; requiere `Idempotency-Key` |
| GET | `/comprobantes/{id}` | Estado, CDR, enlaces a XML y PDF |
| POST | `/comprobantes/{id}/anular` | Genera nota de crédito |
| GET | `/comprobantes` | Filtros por fecha, tipo y estado |

La emisión devuelve `202 Accepted` con el comprobante en estado `pendiente`. El
resultado llega por *webhook* interno desde GestorPro360 y por consulta al recurso.
**La caja nunca se bloquea esperando a SUNAT.**

Las líneas llevan su propio `tipo_afectacion_igv`. Un comprobante con servicios
exonerados y productos gravados es un caso normal, no una excepción, y los totales
se devuelven separados en `total_gravado`, `total_exonerado` y `total_igv`.

Un rechazo de SUNAT se expone con `cdr_codigo` y `cdr_mensaje` literales. No se
traduce ni se reemplaza por un mensaje genérico: el usuario de caja necesita el
texto original para corregir.

---

## 8. Portal del paciente

**Dominio de autenticación separado.** Prefijo `/api/v1/portal`. Un token de
paciente no sirve en ninguna ruta clínica ni administrativa, y a la inversa. Ver
`CLAUDE.md`, invariante 2.10.

| Método | Ruta | Nota |
| --- | --- | --- |
| POST | `/portal/acceso` | Login del paciente |
| POST | `/portal/activar` | Activa cuenta con token enviado por la clínica |
| GET | `/portal/mis-citas` | Próximas y pasadas |
| POST | `/portal/solicitudes-cita` | Crea solicitud, **no** ocupa sillón |
| POST | `/portal/citas/{id}/confirmar` | |
| POST | `/portal/citas/{id}/cancelar` | Con antelación mínima configurable |
| GET | `/portal/mi-cuenta` | Plan, cuotas, saldo |
| GET | `/portal/mis-documentos` | Comprobantes, presupuestos, consentimientos |
| GET | `/portal/formularios/{id}` | Formulario de admisión pendiente |
| POST | `/portal/formularios/{id}/responder` | |
| PATCH | `/portal/preferencias` | Recordatorios y campañas |

### Lo que el portal nunca expone

Historia clínica completa, odontograma, diagnósticos CIE-10, notas del profesional,
datos de otros pacientes, precios internos, comisiones. El paciente ve **sus citas,
su cuenta y sus documentos**, nada más.

Una solicitud de cita responde `201` con estado `pendiente`. La clínica la confirma
desde la agenda: `POST /solicitudes-cita/{id}/confirmar` en el dominio interno.

---

## 9. Recordatorios de control y campañas

| Método | Ruta | Nota |
| --- | --- | --- |
| GET/POST | `/reglas-control` | Meses hasta control por servicio |
| GET | `/controles-programados` | Filtros: `vence_desde`, `vence_hasta`, `estado` |
| POST | `/controles-programados/{id}/avisar` | Envío manual anticipado |
| POST | `/controles-programados/{id}/descartar` | Con motivo |
| GET/POST | `/campanias` | |
| POST | `/campanias/{id}/previsualizar` | Devuelve destinatarios sin enviar |
| POST | `/campanias/{id}/enviar` | Asíncrono; requiere `Idempotency-Key` |
| GET | `/campanias/{id}/resultados` | Enviados, fallidos, agendados |

El control programado se crea automáticamente al firmar la atención, según la regla
del servicio ejecutado. **No se crea a mano.**

### Regla que no se negocia

Todo envío consulta `preferencia_contacto` antes de salir. Un paciente que revocó el
consentimiento no recibe el mensaje aunque entre en el criterio de la campaña, y la
previsualización lo muestra como `excluido` con el motivo. Esto es cumplimiento de la
Ley 29733.

`POST /campanias/{id}/previsualizar` es obligatorio en la interfaz antes de enviar:
nadie dispara una campaña sin ver a quién le llega.

---

## 10. Esterilización y cumplimiento operativo

| Método | Ruta | Nota |
| --- | --- | --- |
| GET/POST | `/equipos-esterilizacion` | Autoclaves de la sede |
| POST | `/ciclos-esterilizacion` | Abre un ciclo |
| POST | `/ciclos-esterilizacion/{id}/cerrar` | Registra resultado y genera paquetes |
| POST | `/ciclos-esterilizacion/{id}/anular` | Requiere motivo |
| GET | `/ciclos-esterilizacion` | Filtros por equipo, fecha y resultado |
| POST | `/paquetes/{codigo}/usar` | Vincula el paquete a una atención |
| GET | `/paquetes/{codigo}` | Trazabilidad completa del paquete |
| POST | `/controles-esterilizacion` | Químico, biológico, Bowie-Dick |
| GET | `/documentos-regulatorios` | Con estado de vencimiento |
| GET | `/trazabilidad/atencion/{id}` | Qué paquetes se usaron en esa atención |

### Reglas

- Un ciclo cerrado es **inmutable**: `409 CICLO_CERRADO_INMUTABLE`. La corrección es
  anular con motivo y repetir.
- Al cerrar un ciclo con resultado `no_conforme`, los paquetes generados nacen en
  estado `descartado` y no pueden usarse.
- Un paquete vencido no se puede usar: `422 PAQUETE_VENCIDO`.
- `GET /trazabilidad/atencion/{id}` es la consulta que se muestra en una
  fiscalización. Debe responder con equipo, ciclo, responsable, fecha y controles.

---

## 11. Ortodoncia

| Método | Ruta | Nota |
| --- | --- | --- |
| GET/POST | `/casos-ortodoncia` | Filtros por estado y profesional |
| GET | `/casos-ortodoncia/{id}` | Caso con fases, controles y aparatología |
| PATCH | `/casos-ortodoncia/{id}` | Objetivo, duración, estado |
| POST | `/casos-ortodoncia/{id}/extender` | Nueva duración + motivo. Recalcula el plan |
| POST | `/casos-ortodoncia/{id}/cerrar` | Estado final y motivo |
| GET/POST | `/casos-ortodoncia/{id}/fases` | |
| POST | `/casos-ortodoncia/{id}/controles` | Requiere `atencion_id` |
| GET | `/casos-ortodoncia/{id}/controles` | |
| POST | `/casos-ortodoncia/{id}/aparatologia` | Instalación |
| POST | `/aparatologia/{id}/retirar` | Motivo obligatorio |
| GET/POST | `/pacientes/{id}/imagenes` | `registro_imagen`, filtrable por etapa y caso |
| GET | `/imagenes/{id}/archivo` | Ruta autenticada. **Nunca URL pública** |

### Reglas

- `POST /controles` sin `atencion_id` válida: `422 CONTROL_REQUIERE_ATENCION`. No
  existe control sin acto clínico (invariante 2.14).
- Un control sobre una atención ya firmada: `409 ATENCION_FIRMADA`.
- `POST /extender` es la única vía para mover `fin_estimado_el`. Un `PATCH` directo
  sobre ese campo responde `422 USE_EXTENDER`.
- La respuesta de `GET /casos-ortodoncia/{id}` incluye `cuotas_vencidas` y
  `monto_vencido`. El cliente los usa para advertir en el control, sin bloquear.
- `GET /imagenes/{id}/archivo` registra el acceso en la auditoría clínica
  (invariante 2.13).

---

## 12. Estética facial

| Método | Ruta | Nota |
| --- | --- | --- |
| POST | `/sesiones-esteticas` | Requiere `atencion_id` y `consentimiento_id` |
| GET | `/sesiones-esteticas` | Filtros por paciente, profesional, zona |
| GET | `/sesiones-esteticas/{id}` | Con insumos y lotes aplicados |
| GET | `/lotes/{id}/pacientes-expuestos` | Trazabilidad inversa del lote |

### Reglas

- Sin `consentimiento_id` firmado: `422 CONSENTIMIENTO_REQUERIDO`. El consentimiento
  no admite firma electrónica del paciente (invariante 2.5).
- Cada insumo exige `lote_id`: `422 LOTE_REQUERIDO` (invariante 2.16).
- Lote vencido: `422 LOTE_VENCIDO`. Lote sin stock: `422 STOCK_INSUFICIENTE`.
- Registrar la sesión descuenta inventario en la misma transacción. Si falla el
  descuento, no hay sesión.
- `GET /lotes/{id}/pacientes-expuestos` es la consulta de alerta sanitaria. Solo para
  perfiles con permiso clínico.

---

## 13. Laboratorio dental

| Método | Ruta | Nota |
| --- | --- | --- |
| GET/POST | `/laboratorios` | Proveedores de la empresa |
| GET/POST | `/ordenes-laboratorio` | Filtros por estado, laboratorio, atraso |
| GET | `/ordenes-laboratorio/{id}` | Con su traza de eventos |
| POST | `/ordenes-laboratorio/{id}/enviar` | Fija `enviado_el` y `prometido_para_el` |
| POST | `/ordenes-laboratorio/{id}/recibir` | Fija `recibido_el` y `costo` |
| POST | `/ordenes-laboratorio/{id}/reenviar` | Crea orden encadenada + motivo |
| POST | `/ordenes-laboratorio/{id}/instalar` | Vincula a la atención de instalación |
| POST | `/ordenes-laboratorio/{id}/anular` | Motivo obligatorio |
| GET | `/ordenes-laboratorio/atrasadas` | `prometido_para_el` vencido y sin recibir |
| GET/POST | `/liquidaciones-laboratorio` | Por periodo y laboratorio |

### Reglas

- Las transiciones de estado son las del diccionario y no se saltan:
  `409 TRANSICION_INVALIDA`.
- Agendar una cita cuyo motivo es la instalación de un `plan_item` con orden no
  `recibida`: `422 TRABAJO_NO_RECIBIDO`. Es la regla que evita citar al paciente sin
  que el trabajo haya llegado.
- `POST /recibir` sin `costo`: se acepta, pero la orden queda marcada
  `costo_pendiente` y aparece en el reporte de margen como incompleta. No se inventa
  un costo.
- El monto de la liquidación es derivado de las órdenes del periodo. `PATCH` sobre
  `monto_total`: `422 MONTO_DERIVADO`.

---

## 14. Gastos, caja y liquidaciones

| Método | Ruta | Nota |
| --- | --- | --- |
| GET/POST | `/categorias-gasto` | |
| GET/POST | `/gastos` | Filtros por sede, categoría, periodo, estado |
| POST | `/gastos/{id}/pagar` | Fija `pagado_el` |
| POST | `/gastos/{id}/anular` | Motivo obligatorio |
| GET | `/caja/sesion-actual` | Sesión abierta de la sede, o 404 |
| POST | `/caja/abrir` | `monto_apertura` |
| GET | `/caja/sesion/{id}/resumen` | Ingresos por medio de pago, egresos, esperado |
| POST | `/caja/sesion/{id}/cerrar` | Arqueo por medio de pago |
| GET | `/reglas-comision` | Vigentes y su orden de resolución |
| POST | `/reglas-comision` | |
| GET | `/liquidaciones` | Por profesional y periodo |
| POST | `/liquidaciones/{id}/cerrar` | Congela el devengo del periodo |
| GET | `/reportes/margen-tratamiento` | Bruto, laboratorio, insumos, comisión, neto |
| GET | `/dashboard` | Un solo payload para todo el tablero, por periodo y sede |
| GET | `/dashboard/series` | Series de 12 meses de producción y cobranza |
| GET | `/dashboard/ocupacion` | Ocupación por día y franja |
| GET | `/dashboard/embudo` | Presentados, aceptados, ejecutados, cobrados |

### Reglas

- `POST /pagos` en efectivo sin sesión abierta: `409 CAJA_CERRADA` (invariante 2.15).
- `POST /caja/abrir` con una sesión ya abierta en la sede: `409 CAJA_YA_ABIERTA`.
- El cierre acepta diferencia, pero exige `motivo_diferencia` si
  `monto_contado != monto_sistema`: `422 MOTIVO_DIFERENCIA_REQUERIDO`.
- `monto_sistema` y la diferencia los calcula el servidor. Enviarlos desde el cliente
  no los sobrescribe.
- Una sesión cerrada no admite movimientos: `409 SESION_CERRADA`.
- Una liquidación cerrada es inmutable. Un devengo posterior del mismo periodo entra
  en la liquidación siguiente, con nota.
- `GET /reportes/margen-tratamiento` es el reporte que justifica los módulos de
  laboratorio e insumos. Sin ellos devuelve solo bruto y lo declara en la respuesta.
- `GET /dashboard` devuelve todo el tablero en una respuesta, con las variaciones
  contra el periodo anterior ya calculadas. Son consultas pesadas: se sirven de
  agregados materializados, refrescados por tarea programada, no de la consulta en
  vivo sobre las tablas transaccionales.
- La respuesta incluye `calculado_en`. El tablero muestra esa marca: un número de
  hace seis horas presentado como actual es peor que un número con su hora al lado.
- Solo `admin` y `odontologo_titular`. Cualquier otro perfil recibe `403`.

---

## 15. Cobro remoto

| Método | Ruta | Nota |
| --- | --- | --- |
| GET/POST | `/pasarelas` | Configuración por empresa. Nunca devuelve credenciales |
| POST | `/solicitudes-pago` | Una o varias cuotas en un solo link |
| GET | `/solicitudes-pago` | Filtros por estado, paciente, periodo |
| POST | `/solicitudes-pago/{id}/enviar` | Canal: whatsapp, correo, sms |
| POST | `/solicitudes-pago/{id}/anular` | Motivo obligatorio |
| GET | `/pagar/{token}` | **Pública.** Clínica, monto, concepto genérico |
| POST | `/pagar/{token}/iniciar` | Devuelve la redirección o el QR del proveedor |
| POST | `/webhooks/pasarela/{proveedor}` | Confirmación del proveedor |

### Reglas

- `GET /pagar/{token}` **no requiere sesión y no devuelve ningún dato clínico**: ni
  diagnóstico, ni piezas, ni nombre clínico del tratamiento, ni historial. Solo
  clínica, monto y `concepto` genérico (invariante 2.17).
- El token es un UUID versión 4, de un solo propósito, y vence a las 72 horas por
  defecto. Token vencido, pagado o anulado: `410 SOLICITUD_NO_VIGENTE`, sin revelar
  cuál de los tres es.
- `GET /pagar/{token}` tiene límite de intentos por IP. Un token no es un
  identificador enumerable, pero el límite cierra el sondeo.
- El webhook es **idempotente por `pasarela_referencia`**. Una entrega duplicada
  responde `200` y no crea un segundo `pago`.
- El webhook verifica la firma del proveedor antes de procesar. Firma inválida:
  `401`, se registra y no se procesa.
- Confirmado el pago, se crea el `pago`, se aplican las cuotas de
  `solicitud_pago_cuota` y se registra la comisión como `gasto`. Todo en una
  transacción.
- `POST /pasarelas` recibe la credencial una sola vez y la deriva al gestor de
  secretos. Ninguna respuesta de la API devuelve una credencial, ni enmascarada.

---

## 16. Licenciamiento y cuotas

| Método | Ruta | Nota |
| --- | --- | --- |
| GET | `/suscripcion` | Plan vigente y lo que incluye |
| GET | `/suscripcion/consumo` | Licencias usadas, almacenamiento, cuotas del periodo |
| PATCH | `/usuarios/{id}/licencia` | Cambia el tipo de licencia |
| GET | `/usuarios/{id}/cuota` | Consumo del periodo actual |

### Reglas

- Asignar una licencia por encima de lo contratado: `409 LICENCIAS_AGOTADAS`, con el
  detalle de cuántas hay y cuántas se usan.
- Un usuario `temporal` que alcanzó su cuota recibe `409 CUOTA_AGOTADA` **solo al
  iniciar** una cita, atención o registro de caja nuevo. Las operaciones sobre un
  acto ya abierto, incluida su firma, se completan siempre (invariante 2.18).
- La lectura de historia clínica no está sujeta a cuota ni a estado de suscripción.
- Subir de `temporal` a `completa` surte efecto de inmediato; bajar, el periodo
  siguiente.
- `GET /suscripcion/consumo` es la fuente del aviso de almacenamiento al 80 % y
  al 100 %.

---

## 17. Almacenes

| Método | Ruta | Nota |
| --- | --- | --- |
| GET/POST | `/almacenes` | Por sede |
| POST | `/inventario/transferencias` | Un movimiento con dos extremos |
| GET | `/inventario/existencias` | Por almacén, producto y lote |
| GET | `/inventario/bajo-minimo` | Umbral por almacén |

### Reglas

- Una transferencia es **un solo movimiento** con `almacen_origen_id` y
  `almacen_destino_id`, en una transacción. No se acepta registrar la salida y el
  ingreso por separado.
- Transferir más de lo disponible en el origen: `422 STOCK_INSUFICIENTE`.
- El consumo de una atención descuenta del almacén del gabinete donde se atendió, no
  del central.

---

## 18. Campos personalizables

| Método | Ruta | Nota |
| --- | --- | --- |
| GET/POST | `/campos-personalizados` | Por ámbito y especialidad |
| PATCH | `/campos-personalizados/{id}` | Etiqueta, orden, obligatorio, activo |

### Reglas

- Intentar crear un campo cuya `clave` coincide con un campo normado:
  `422 CLAVE_RESERVADA`. Los campos de la NTS 139 no se pueden sobrescribir ni
  ocultar (invariante 2.19).
- Desactivar un campo lo quita de la captura y conserva los valores registrados.
- El valor hereda la inmutabilidad de su entidad: sobre una atención firmada,
  `409 ATENCION_FIRMADA`.
- La exportación normativa ignora los campos personalizados.

---

## 19. Agente conversacional

| Método | Ruta | Nota |
| --- | --- | --- |
| GET/PATCH | `/agente/config` | Alcance, horario, derivación |
| GET | `/conversaciones` | Bandeja, filtrable por estado |
| GET | `/conversaciones/{id}` | Mensajes y acciones ejecutadas |
| POST | `/conversaciones/{id}/responder` | Toma humana de la conversación |
| POST | `/conversaciones/{id}/derivar` | Pasa a humano con motivo |
| POST | `/webhooks/whatsapp` | Entrada del proveedor |

### Reglas

- El agente opera con una credencial de alcance restringido: agenda, contacto y
  estado de cuenta. **No tiene permiso de lectura sobre historia clínica,
  odontograma, atenciones ni imágenes**, y no existe configuración que se lo
  otorgue (invariante 2.20).
- Las intenciones que puede resolver son una lista cerrada. Cualquier mensaje fuera
  de esa lista deriva; no se intenta responder.
- Señales de dolor, sangrado, trauma o urgencia: derivación inmediata, notificación
  a la clínica y respuesta fija al paciente. El agente **no clasifica** la urgencia.
- Una cita creada por el agente lleva `origen = agente` y así queda en la auditoría,
  distinguible de una creada por recepción.
- Tomada por un humano, la conversación no vuelve al agente en esa sesión.
- Fuera del horario de atención humana el agente responde y agenda; la derivación
  queda encolada para el inicio del horario, y así se le dice al paciente.

---

## 20. Implantología y endodoncia

| Método | Ruta | Nota |
| --- | --- | --- |
| GET/POST | `/implantes` | Filtros por paciente, estado, marca, lote |
| GET | `/implantes/{id}` | Con sus controles |
| POST | `/implantes/{id}/controles` | Requiere `atencion_id` |
| POST | `/implantes/{id}/cargar` | Fija `cargado_el` |
| POST | `/implantes/{id}/falla` | Estado y motivo obligatorio |
| GET | `/implantes/lote/{lote}` | **Pacientes que llevan ese lote puesto** |
| GET | `/pacientes/{id}/pasaporte-implantes` | PDF para llevarse a otra clínica |
| POST | `/endodoncias` | Diagnóstico pulpar y periapical |
| GET/POST | `/endodoncias/{id}/conductos` | Conductometría |
| POST | `/atenciones/{id}/pruebas-vitalidad` | |

### Reglas

- `lote` es obligatorio al registrar un implante: `422 LOTE_REQUERIDO`. Sin lote no
  hay respuesta posible ante un retiro del fabricante.
- `GET /implantes/lote/{lote}` es la consulta de alerta, equivalente a la de los
  insumos inyectables. Solo para perfiles con permiso clínico y queda en la
  auditoría.
- Un implante en estado `fallido` o `explantado` exige `motivo_falla`:
  `422 MOTIVO_REQUERIDO`.
- Un implante no se borra nunca. Lo que se registra es su explantación, con fecha y
  motivo.
- En `conducto`, `longitud_trabajo_mm` y `referencia_cuspidea` son ambos
  obligatorios: `422 REFERENCIA_REQUERIDA`. Una medida sin su punto de referencia no
  es un dato clínico.

---

## 21. Aranceles, convenios y alternativas

| Método | Ruta | Nota |
| --- | --- | --- |
| GET/POST | `/listas-precio` | Una sola activa de tipo particular |
| GET/POST | `/listas-precio/{id}/items` | Precio por servicio |
| GET/POST | `/convenios` | Con su lista asociada |
| PATCH | `/pacientes/{id}/convenio` | Null para volver a particular |
| POST | `/planes/{id}/alternativas` | Crea una hermana en el mismo grupo |
| POST | `/planes/{id}/aceptar` | Descarta las hermanas del grupo |
| GET | `/planes/grupo/{grupo_id}` | Las alternativas, para compararlas |

### Reglas

- Actualizar una lista de precios **no** modifica `plan_item` de planes aceptados.
  Un `PATCH` de precio sobre un ítem aceptado responde `422 PRECIO_CONGELADO`
  (invariante 2.22).
- Al generar un presupuesto, el precio sale de la lista del convenio del paciente, o
  de la lista particular si no tiene convenio. El `plan_item` guarda cuál se usó.
- Un descuento por encima de `descuento_max_porcentaje` de la lista:
  `422 DESCUENTO_EXCEDE_LIMITE`, con el tope en la respuesta.
- `POST /planes/{id}/aceptar` sobre un plan con grupo pasa a las hermanas a
  `descartada` con fecha y usuario, en la misma transacción. No se borran.
- Las alternativas de un grupo deben compartir historia clínica. Crear una contra
  otra historia: `422 GRUPO_INCONSISTENTE`.

---

## 22. Insumos, avance y agenda

| Método | Ruta | Nota |
| --- | --- | --- |
| GET/POST | `/servicios/{id}/insumos` | La receta de insumos del procedimiento |
| POST | `/plan-items/{id}/ejecutar` | Devuelve los movimientos propuestos |
| POST | `/plan-items/{id}/confirmar-consumo` | Cantidades ajustadas y confirmadas |
| GET | `/planes/{id}/avance` | Clínico y financiero, ambos derivados |
| POST | `/citas/{id}/llegada` | Pasa a `en_sala_espera` y fija `llego_el` |
| POST | `/citas/{id}/pasar-a-sillon` | Pasa a `en_atencion` |
| GET/POST | `/lista-espera` | Candidatos para adelantar |
| GET | `/lista-espera/candidatos` | Para un hueco concreto de la agenda |
| GET | `/dashboard/flujo-proyectado` | Cobranzas por vencer, por semana |

### Reglas

- `POST /ejecutar` **propone** los movimientos de inventario a partir de
  `servicio_insumo`; no los aplica. El profesional ajusta cantidades y
  `confirmar-consumo` los aplica en una transacción desde el almacén del gabinete.
- Si el gabinete no tiene stock del insumo obligatorio, la respuesta lo marca y
  permite confirmar igual indicando el almacén de origen alternativo. El consumo
  real no se bloquea por un descuadre de inventario.
- `GET /planes/{id}/avance` devuelve los dos porcentajes calculados y la diferencia.
  Ninguno se almacena (invariante 2.7).
- Cuando el avance clínico supera al financiero por encima del umbral de la empresa,
  la respuesta trae `advertencia_cobranza` con el monto. **Es una advertencia: la
  API no bloquea agendar.**
- La espera en sala es derivada de `llego_el` y `paso_a_sillon_el`. Enviarla desde el
  cliente no la sobrescribe.
- `GET /lista-espera/candidatos` recibe el hueco (sede, profesional, inicio, fin) y
  devuelve los de la lista cuya disponibilidad calza, por prioridad y antigüedad.

---

## 23. Integraciones del Estado

Todas detrás de `app/Integrations/`, con interfaz propia y respuesta simulada en
desarrollo.

| Servicio | Uso | Si está caído |
| --- | --- | --- |
| RENIEC | Validar identidad del paciente | Se crea sin validar y se reintenta |
| DIGEMID | Catálogo ATC y DCI | Se usa la última copia local |
| CPMS | Homologación de procedimientos | Se usa la última copia local |
| IAFAS | Consulta de aseguradoras | Se omite el dato |
| SUNAT (vía GestorPro360) | Comprobantes | Encolado, reintento con respaldo exponencial |

### Interoperabilidad con el RENHICE: fuera de alcance

El envío de historias clínicas al Registro Nacional de Historias Clínicas
Electrónicas **no se implementa en esta versión**. Es una decisión de negocio, no
técnica, y se revisará más adelante.

Lo único que el equipo debe hacer al respecto es **no cerrarse la puerta**: mantener
la historia clínica, el odontograma y las recetas como entidades bien delimitadas y
serializables de forma independiente. Nada más. No se construye proyección a FHIR,
ni tablas de autorización, ni endpoints de interoperabilidad hasta nueva indicación.

---

## 24. Idempotencia

`POST /pagos` y `POST /comprobantes` exigen `Idempotency-Key`. La clave se almacena
con el resultado durante 24 horas. Una repetición con la misma clave devuelve el
mismo resultado **sin crear un segundo registro**.

Un reintento de emisión sobre el mismo pago nunca debe producir dos comprobantes.
Es un criterio de aceptación, no una optimización.
