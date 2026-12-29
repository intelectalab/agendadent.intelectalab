# Diccionario de datos

AgendaDent · GRUPO DE SOLUCIONES CREATIVAS

Este documento es la fuente de verdad del esquema. Un *pull request* que agregue o
cambie un campo actualiza este archivo en el mismo PR.

Convenciones:

- Todas las tablas llevan `id` (clave primaria), `creado_en`, `actualizado_en`.
- Todas las tablas de negocio llevan `empresa_id` no nulo, indexado, con *scope*
  global obligatorio (ver `CLAUDE.md`, invariante 2.1).
- `borrado_en` (borrado lógico) **solo** donde se indica. Las entidades clínicas no
  lo llevan: no se borran.
- Los montos son `decimal(12,2)`. Nunca `float`.
- Las fechas de evento son `timestamp` con zona horaria.

---

## 1. Contexto multiempresa

### `empresa`

| Campo | Tipo | Nulo | Nota |
| --- | --- | --- | --- |
| `ruc` | char(11) | no | Único |
| `razon_social` | varchar(255) | no | |
| `nombre_comercial` | varchar(255) | sí | |
| `plan` | enum | no | `consultorio`, `clinica`, `multisede` |
| `estado` | enum | no | `activa`, `suspendida`, `cancelada` |
| `borrado_en` | timestamp | sí | Borrado lógico permitido |

### `sede`

| Campo | Tipo | Nulo | Nota |
| --- | --- | --- | --- |
| `empresa_id` | FK → `empresa` | no | |
| `nombre` | varchar(255) | no | |
| `codigo_renipress` | varchar(20) | sí | Código de la IPRESS en RENIPRESS |
| `categoria` | varchar(20) | sí | Categorización vigente de la IPRESS |
| `direccion` | varchar(255) | no | |
| `ubigeo` | char(6) | sí | |
| `serie_comprobante` | varchar(4) | sí | Serie SUNAT asignada a la sede |

### `profesional`

| Campo | Tipo | Nulo | Nota |
| --- | --- | --- | --- |
| `empresa_id` | FK → `empresa` | no | |
| `usuario_id` | FK → `usuario` | sí | Un profesional puede no tener acceso al sistema |
| `tipo_documento` | enum | no | `DNI`, `CE`, `PASAPORTE` |
| `numero_documento` | varchar(20) | no | Único por empresa |
| `nombres`, `apellidos` | varchar(120) | no | |
| `numero_colegiatura` | varchar(20) | sí | COP. Obligatorio para firmar actos |
| `especialidad` | varchar(120) | sí | |
| `certificado_huella` | varchar(128) | sí | Huella del certificado digital autorizado |
| `es_asociado` | boolean | no | Determina si genera comisiones |

### `profesional_sede`

Tabla puente. `profesional_id`, `sede_id`.

---

## 2. Pacientes e historia clínica

### `paciente`

| Campo | Tipo | Nulo | Nota |
| --- | --- | --- | --- |
| `empresa_id` | FK → `empresa` | no | |
| `tipo_documento` | enum | no | `DNI`, `CE`, `PASAPORTE`, `SIN_DOCUMENTO` |
| `numero_documento` | varchar(20) | sí | Único por empresa cuando no es nulo |
| `validado_reniec_en` | timestamp | sí | Fecha de validación contra RENIEC (RBA_03) |
| `nombres`, `apellido_paterno`, `apellido_materno` | varchar(120) | no / no / sí | |
| `fecha_nacimiento` | date | no | |
| `sexo` | enum | no | |
| `telefono`, `correo` | varchar(120) | sí | Datos anonimizables bajo Ley 29733 |
| `direccion` | varchar(255) | sí | Anonimizable |
| `apoderado_nombres` | varchar(240) | sí | **Obligatorio si el paciente es menor** |
| `apoderado_documento` | varchar(20) | sí | Obligatorio si es menor |
| `anonimizado_en` | timestamp | sí | Marca de ejercicio del derecho de supresión |

> El registro clínico asociado **no se borra** aunque el paciente solicite supresión.
> Se anonimizan los campos de contacto y se marca `anonimizado_en`.

### `historia_clinica`

| Campo | Tipo | Nulo | Nota |
| --- | --- | --- | --- |
| `empresa_id` | FK | no | |
| `paciente_id` | FK → `paciente` | no | Único: una historia por paciente y empresa |
| `numero` | varchar(20) | no | Correlativo por empresa |
| `abierta_en` | timestamp | no | |
| `ultima_atencion_en` | timestamp | sí | Base del cómputo de los 20 años |

### `atencion`

Acto clínico. **Inmutable una vez firmada.**

| Campo | Tipo | Nulo | Nota |
| --- | --- | --- | --- |
| `empresa_id` | FK | no | |
| `historia_clinica_id` | FK | no | |
| `sede_id` | FK → `sede` | no | |
| `profesional_id` | FK → `profesional` | no | |
| `cita_id` | FK → `cita` | sí | |
| `tipo` | enum | no | `primera_vez`, `continuadora`, `emergencia` |
| `motivo_consulta` | text | no | |
| `anamnesis` | text | sí | |
| `examen_estomatologico` | jsonb | sí | Estructurado |
| `diagnostico_cie10` | varchar(10)[] | sí | Validado contra catálogo CIE-10 |
| `plan_terapeutico` | text | sí | |
| `firmada_en` | timestamp | sí | Null = borrador editable |
| `firma_valor` | text | sí | Firma digital |
| `firma_certificado` | text | sí | Certificado usado |
| `firma_sello_tiempo` | text | sí | Sello de tiempo de entidad acreditada |
| `hash_contenido` | char(64) | sí | Para detectar alteración en base de datos |
| `corrige_atencion_id` | FK → `atencion` | sí | Mecanismo de corrección |

> Trigger obligatorio: `UPDATE` y `DELETE` se rechazan cuando `firmada_en` no es nulo.
> La única excepción es escribir `corrige_atencion_id` en la atención corregida.

Los cuatro campos clínicos siguen la estructura de la NTS 139 y equivalen al formato
SOAP: `motivo_consulta` y `anamnesis` son lo subjetivo, `examen_estomatologico` lo
objetivo, `diagnostico_cie10` la evaluación y `plan_terapeutico` el plan. Se nombran
como la norma peruana, no como el acrónimo.

Las fotografías clínicas y radiografías de la atención se guardan en
`registro_imagen` (sección 11), que admite `atencion_id` sin caso de ortodoncia ni
sesión estética. Son archivos adjuntos: el sistema no lee equipos de rayos X ni
escáneres intraorales, y no incluye visor DICOM ni 3D (ver
`requisitos-no-funcionales.md`, sección 10).

### `consentimiento`

| Campo | Tipo | Nulo | Nota |
| --- | --- | --- | --- |
| `atencion_id` | FK | no | |
| `tipo` | enum | no | `informado`, `tratamiento_datos`, `uso_imagenes` |
| `texto_version` | varchar(20) | no | Versión del texto aceptado |
| `medio` | enum | no | `manuscrito_digitalizado`, `biometrico_presencial` |
| `documento_url` | varchar(512) | sí | PDF en almacén S3 |

> **No existe** medio `firma_electronica_paciente` para el tipo `informado`.
> Restricción prohibida por NTS 139.

### `auditoria_acceso`

*Append-only*. Sin UPDATE ni DELETE desde la aplicación.

`empresa_id`, `usuario_id`, `paciente_id`, `accion`, `recurso`, `ip`,
`agente_usuario`, `autorizacion_id`, `ocurrido_en`.

---

## 3. Odontograma

### `odontograma`

| Campo | Tipo | Nulo | Nota |
| --- | --- | --- | --- |
| `empresa_id` | FK | no | |
| `historia_clinica_id` | FK | no | |
| `atencion_id` | FK → `atencion` | sí | Null solo en el inicial si se captura fuera de atención |
| `tipo` | enum | no | `inicial`, `evolucion` |
| `dentadura` | enum | no | `permanente`, `decidua`, `mixta` |
| `odontograma_previo_id` | FK → `odontograma` | sí | Encadenamiento de versiones |
| `firmado_en` | timestamp | sí | |
| `hash_contenido` | char(64) | sí | |

> Índice único parcial: `(historia_clinica_id)` donde `tipo = 'inicial'`.

### `hallazgo`

| Campo | Tipo | Nulo | Nota |
| --- | --- | --- | --- |
| `odontograma_id` | FK | no | |
| `pieza_fdi` | smallint | no | Validado contra `catalogo_pieza_fdi` |
| `superficie` | enum | sí | `vestibular`, `palatina_lingual`, `mesial`, `distal`, `oclusal_incisal` |
| `codigo_hallazgo` | FK → `catalogo_hallazgo` | no | Catálogo cerrado NTS 188 |
| `posicion_recuadro` | enum | no | `superior`, `inferior` |
| `estado` | enum | sí | `bueno`, `malo`, `por_hacer` |
| `especificaciones` | varchar(255) | sí | Ítem previsto por la norma |
| `observaciones` | text | sí | Ítem previsto por la norma |

### `periodontograma` y `periodontograma_medicion`

Mismo patrón de inmutabilidad y versionado. La medición lleva `pieza_fdi`, `sitio`
(seis por pieza), `profundidad_sondaje`, `recesion`, `sangrado`, `placa`,
`movilidad`, `furca`.

### Catálogos normativos

| Tabla | Contenido | Fuente |
| --- | --- | --- |
| `catalogo_pieza_fdi` | Piezas por cuadrante y dentición | FDI, sistema Dígito Dos |
| `catalogo_hallazgo` | Código, nombre, representación gráfica, vigencia | NTS 188-MINSA/DGIESP-2022 |
| `catalogo_cie10` | Código, descripción | MINSA |
| `catalogo_cpms` | Procedimientos médicos y sanitarios | RBA_03 |
| `catalogo_digemid` | Producto, ATC, DCI | DIGEMID |

> Todos llevan `vigente_desde` y `vigente_hasta`. **Pendiente de carga:** el contenido
> literal de la nomenclatura de NTS 188 debe extraerse del texto oficial de la norma.
> No inventar códigos.

---

## 4. Planes de tratamiento y cobranza

### Simbología del catálogo

Cada entrada del catálogo de hallazgos de la NTS 188 lleva su representación, que es
parte de la norma y no configuración de la empresa:

| Atributo | Valores |
| --- | --- |
| `color` | `rojo` para hallazgo o patología, `azul` para tratamiento ejecutado, `gris` para estado de la pieza (ausente, en erupción) |
| `ambito` | `superficie` cuando se pinta sobre una cara, `pieza` cuando ocupa el recuadro |
| `sigla` | Las letras del recuadro cuando el hallazgo es de pieza completa |

> El color no es decorativo ni elegible: un auditor que abre el odontograma lee
> rojo como "pendiente" y azul como "hecho". Ver invariante 2.21.

### `plan_tratamiento`

`empresa_id`, `historia_clinica_id`, `version`, `estado`
(`borrador`, `presentado`, `aceptado_total`, `aceptado_parcial`, `rechazado`,
`ejecutado`, `anulado`), `vigente_hasta`, `aceptado_en`, `monto_total`,
`profesional_responsable_id`.

### `plan_item`

| Campo | Tipo | Nulo | Nota |
| --- | --- | --- | --- |
| `plan_tratamiento_id` | FK | no | |
| `pieza_fdi` | smallint | sí | Null en procedimientos no ligados a pieza |
| `superficie` | enum | sí | |
| `procedimiento_id` | FK → `servicio` | no | |
| `precio_unitario` | decimal(12,2) | no | Congelado al aceptar |
| `cantidad` | smallint | no | |
| `sesiones_previstas` | smallint | sí | |
| `estado` | enum | no | `propuesto`, `aceptado`, `rechazado`, `ejecutado`, `anulado` |
| `profesional_asignado_id` | FK | sí | Base del cálculo de comisión |

### `sesion`

`plan_tratamiento_id`, `atencion_id` (no nulo: no hay sesión sin acto clínico
firmado), `numero`, `realizada_en`, `profesional_id`.

### `sesion_item`

Puente `sesion_id` ↔ `plan_item_id`, con `avance_porcentaje`.

### `cuota`

`plan_tratamiento_id`, `numero`, `vence_el`, `monto`, `estado`
(`pendiente`, `parcial`, `pagada`, `vencida`, `condonada`).

> Sin columna `saldo`. El saldo se deriva de `monto` menos la suma de aplicaciones.

### `pago`

`empresa_id`, `sede_id`, `paciente_id`, `medio` (`efectivo`, `tarjeta`,
`transferencia`, `billetera`, `nota_credito`), `monto`, `recibido_en`,
`usuario_id`, `referencia`.

### `pago_aplicacion`

Puente `pago_id` ↔ `cuota_id` con `monto`. Permite que un pago cubra varias cuotas y
que una cuota reciba varios pagos.

### `comision_profesional`

`profesional_id`, `plan_item_id`, `modo` (`porcentaje`, `monto_fijo`),
`valor_configurado`, `devengue` (`al_ejecutar`, `al_cobrar`), `monto_devengado`,
`liquidacion_id`.

### `liquidacion`

`empresa_id`, `profesional_id`, `periodo_inicio`, `periodo_fin`, `monto_total`,
`estado`, `documento_url`.

---

## 5. Catálogo comercial e inventario

### `servicio`

| Campo | Tipo | Nulo | Nota |
| --- | --- | --- | --- |
| `empresa_id` | FK | no | |
| `codigo` | varchar(30) | no | Único por empresa |
| `nombre` | varchar(255) | no | |
| `cpms_codigo` | varchar(20) | sí | Homologación con catálogo del Estado |
| `precio_lista` | decimal(12,2) | no | |
| `tipo_afectacion_igv` | varchar(2) | no | **Configurable. Ver invariante 2.8** |
| `requiere_pieza` | boolean | no | Si exige indicar pieza FDI |

### `producto`

Igual que `servicio`, más `digemid_codigo`, `requiere_receta`, `unidad_medida`,
`stock_minimo` y `controlado` (marca los insumos que exigen lote obligatorio, como
los inyectables de estética facial).

### `stock_minimo_almacen`

`producto_id`, `almacen_id`, `cantidad`. Sobrescribe el `stock_minimo` del producto
cuando un almacén necesita un umbral distinto. La alerta compara contra la suma de
`lote.cantidad_disponible` de ese almacén, no contra el total de la empresa (ver
sección 17).

> Sin esta tabla la alerta de stock bajo no existe, y un gabinete con el umbral de la
> bodega central vive en alerta permanente hasta que el personal la ignora.

### `lote`

`producto_id`, `sede_id`, `numero_lote`, `vence_el`, `cantidad_disponible`.

### `movimiento_inventario`

`lote_id`, `tipo` (`ingreso`, `salida`, `ajuste`, `merma`), `cantidad`,
`atencion_id` (si el consumo viene de un procedimiento), `motivo`, `usuario_id`.

### `receta` y `receta_item`

`receta`: `atencion_id`, `profesional_id`, `firmada_en`, `firma_valor`.
`receta_item`: `producto_id` o `denominacion_libre`, `dosis`, `frecuencia`,
`duracion`, `indicaciones`.

---

## 6. Agenda y facturación

### `cita`

`empresa_id`, `sede_id`, `sillon_id`, `profesional_id`, `paciente_id`,
`inicia_en`, `termina_en`, `estado` (`programada`, `confirmada`, `en_atencion`,
`atendida`, `no_asistio`, `cancelada`), `recordatorio_enviado_en`.

### `sillon`

`sede_id`, `nombre`, `activo`.

### `comprobante`

| Campo | Tipo | Nulo | Nota |
| --- | --- | --- | --- |
| `empresa_id` | FK | no | |
| `sede_id` | FK | no | |
| `pago_id` | FK → `pago` | sí | |
| `paciente_id` | FK | no | |
| `tipo` | enum | no | `boleta`, `factura`, `nota_credito` |
| `serie`, `numero` | varchar(4) / int | no | |
| `clave_idempotencia` | varchar(64) | no | Única. Evita doble emisión en reintentos |
| `estado` | enum | no | `pendiente`, `aceptado`, `rechazado`, `anulado` |
| `total_gravado`, `total_exonerado`, `total_igv`, `total` | decimal(12,2) | no | |
| `cdr_codigo`, `cdr_mensaje` | varchar | sí | Respuesta de SUNAT, mostrada literal |
| `xml_url`, `pdf_url` | varchar(512) | sí | Almacén S3 |
| `referencia_comprobante_id` | FK | sí | Para notas de crédito |

### `comprobante_item`

`comprobante_id`, `servicio_id` o `producto_id`, `descripcion`, `cantidad`,
`precio_unitario`, `tipo_afectacion_igv`, `monto_igv`, `total_linea`.

> Un mismo comprobante admite líneas con distinto `tipo_afectacion_igv`. Los totales
> se separan. Ver invariante 2.8.

---

## 7. Acceso

`usuario` (`empresa_id`, `correo`, `clave_hash`, `segundo_factor_secreto`,
`activo`), `rol`, `permiso`, `rol_permiso`, `usuario_rol`, `usuario_sede`.

La matriz de roles y permisos está en `docs/convenciones.md`, sección 6.

---

## 8. Portal del paciente

El paciente es un actor externo. **No usa la tabla `usuario`.** Ver `CLAUDE.md`,
invariante 2.10.

### `usuario_paciente`

| Campo | Tipo | Nulo | Nota |
| --- | --- | --- | --- |
| `empresa_id` | FK | no | Un paciente de la clínica A no entra a la B |
| `paciente_id` | FK → `paciente` | no | Único |
| `correo` | varchar(120) | no | Único por empresa |
| `clave_hash` | varchar(255) | sí | Null mientras no active la cuenta |
| `token_activacion` | varchar(64) | sí | Caduca |
| `ultimo_acceso_en` | timestamp | sí | |
| `activo` | boolean | no | La clínica puede revocar el acceso |

### `solicitud_cita`

Reserva hecha por el paciente, pendiente de confirmación de la clínica.

`empresa_id`, `sede_id`, `paciente_id`, `profesional_preferido_id` (nulo),
`motivo`, `franja_preferida`, `estado` (`pendiente`, `confirmada`, `rechazada`,
`caducada`), `cita_id` (al confirmarse), `solicitada_en`.

> Una solicitud **no ocupa el sillón** hasta que recepción la confirma. Reservar
> directamente en la agenda abre la puerta a bloqueos maliciosos o por error.

### `formulario_admision` y `formulario_respuesta`

`formulario_admision`: `empresa_id`, `nombre`, `version`, `campos` (jsonb),
`activo`.

`formulario_respuesta`: `formulario_id`, `version_formulario`, `paciente_id`,
`cita_id`, `respuestas` (jsonb), `completado_en`, `revisado_por_id`.

> La versión del formulario se congela en la respuesta. Un formulario que cambia no
> altera lo que el paciente ya declaró.

---

## 9. Recordatorios de control y campañas

### `regla_control`

Define cuándo toca el siguiente control tras un procedimiento. Es el motor del
recordatorio recurrente.

| Campo | Tipo | Nulo | Nota |
| --- | --- | --- | --- |
| `empresa_id` | FK | no | |
| `servicio_id` | FK → `servicio` | sí | Null = regla general de la clínica |
| `meses_hasta_control` | smallint | no | Ej. 6 para profilaxis |
| `canal` | enum | no | `whatsapp`, `correo`, `ambos` |
| `dias_antelacion` | smallint | no | |
| `activa` | boolean | no | |

### `control_programado`

`empresa_id`, `paciente_id`, `regla_control_id`, `atencion_origen_id`,
`vence_el`, `estado` (`programado`, `avisado`, `agendado`, `descartado`),
`avisado_en`, `cita_id`.

> Se genera automáticamente al firmar la atención que lo origina. Si el paciente
> agenda, el control se cierra solo.

### `campania` y `campania_destinatario`

`campania`: `empresa_id`, `nombre`, `tipo` (`reactivacion`, `control`,
`promocional`), `criterio` (jsonb: meses sin venir, procedimientos pendientes,
tratamientos no aceptados), `canal`, `plantilla_mensaje`, `estado`, `creada_por_id`.

`campania_destinatario`: `campania_id`, `paciente_id`, `estado` (`pendiente`,
`enviado`, `fallido`, `respondio`, `agendo`, `excluido`), `enviado_en`, `cita_id`.

### `preferencia_contacto`

`paciente_id`, `acepta_recordatorios`, `acepta_campanias`, `canal_preferido`,
`revocado_en`.

> **Obligatorio consultarlo antes de todo envío.** Un paciente que pidió no recibir
> campañas no las recibe, aunque entre en el criterio. Es cumplimiento de la Ley
> 29733, no una cortesía.

### `mensaje_enviado`

Bitácora única de todo envío al paciente, venga de donde venga.

`empresa_id`, `paciente_id`, `canal`, `origen` (`cita`, `control`, `campania`,
`cobranza`), `referencia_id`, `plantilla`, `estado` (`encolado`, `enviado`,
`entregado`, `leido`, `fallido`), `error`, `enviado_en`.

---

## 10. Esterilización y cumplimiento operativo

Hoy las clínicas llevan esto en cuaderno. Existe software regional con bitácora de
esterilización, pero evidencia los controles con una foto adjunta al ciclo; aquí el
control es un registro estructurado, el equipo tiene ficha de calibración y el ciclo
cerrado no se reescribe.

### `equipo_esterilizacion`

`empresa_id`, `sede_id`, `nombre`, `marca`, `modelo`, `serie`, `clase`,
`ultima_calibracion_en`, `proxima_calibracion_en`, `activo`.

### `ciclo_esterilizacion`

**Registro append-only.** Un ciclo cerrado no se edita: se anula con motivo y se
repite.

| Campo | Tipo | Nulo | Nota |
| --- | --- | --- | --- |
| `empresa_id` | FK | no | |
| `equipo_id` | FK → `equipo_esterilizacion` | no | |
| `numero_ciclo` | int | no | Correlativo por equipo |
| `programa` | varchar(60) | no | Ciclo del autoclave usado |
| `inicio_en`, `fin_en` | timestamp | no / sí | |
| `temperatura`, `presion`, `duracion_min` | numeric | sí | |
| `tipo_instrumental` | varchar(120) | sí | Exploración, quirúrgico, profilaxis |
| `resultado` | enum | no | `conforme`, `no_conforme`, `anulado` |
| `responsable_id` | FK → `usuario` | no | Quien ejecutó el ciclo |
| `motivo_anulacion` | text | sí | |

### `paquete_esterilizado`

Lo que sale del ciclo y se etiqueta.

`ciclo_id`, `codigo` (único, el que va impreso en la etiqueta), `contenido`,
`esterilizado_en`, `caduca_el`, `estado` (`disponible`, `usado`, `vencido`,
`descartado`), `usado_en_atencion_id`.

> `usado_en_atencion_id` cierra la trazabilidad: de un paciente se puede llegar al
> paquete, al ciclo, al equipo y al responsable. Ese es el punto del módulo.

### `control_esterilizacion`

`ciclo_id` (nulo para los periódicos), `equipo_id`, `tipo` (`quimico_clase_1` a
`clase_6`, `biologico`, `bowie_dick`, `vacio`), `resultado`
(`conforme`, `no_conforme`), `realizado_en`, `responsable_id`, `observaciones`.

> El control biológico tiene periodicidad propia y además es obligatorio tras
> reparar o cambiar el equipo. El sistema alerta cuando toca.

### `documento_regulatorio`

Control de vencimientos de la clínica, no del paciente.

| Campo | Tipo | Nulo | Nota |
| --- | --- | --- | --- |
| `empresa_id` | FK | no | |
| `sede_id` | FK | sí | Null si es de la empresa |
| `profesional_id` | FK | sí | Para colegiaturas |
| `tipo` | enum | no | `licencia_ipen`, `calibracion_autoclave`, `colegiatura`, `categorizacion_renipress`, `licencia_funcionamiento`, `otro` |
| `identificador` | varchar(80) | sí | Número de licencia o certificado |
| `emitido_el`, `vence_el` | date | sí / no | |
| `dias_alerta` | smallint | no | Antelación del aviso |
| `documento_url` | varchar(512) | sí | Escaneo en el almacén S3 |
| `estado` | enum | no | `vigente`, `por_vencer`, `vencido`, `renovado` |

---

## 11. Ortodoncia

El tratamiento de mayor ticket, el más largo y el que más se paga en cuotas. No es un
servicio más del catálogo: tiene su propio ciclo de vida, controles periódicos
durante uno o dos años y aparatología instalada que hay que poder reconstruir pieza
por pieza.

### `caso_ortodoncia`

| Campo | Tipo | Nulo | Nota |
| --- | --- | --- | --- |
| `empresa_id` | FK | no | |
| `paciente_id` | FK | no | |
| `profesional_id` | FK → `usuario` | no | Ortodoncista responsable |
| `plan_id` | FK → `plan_tratamiento` | sí | De dónde sale el financiamiento |
| `tipo_aparatologia` | enum | no | `brackets_metalicos`, `brackets_esteticos`, `autoligado`, `alineadores`, `ortopedia_funcional`, `removible`, `mixto` |
| `diagnostico_clase` | enum | sí | `clase_i`, `clase_ii_div_1`, `clase_ii_div_2`, `clase_iii` |
| `objetivo` | text | sí | Texto libre del profesional |
| `inicio_el` | date | no | |
| `duracion_estimada_meses` | smallint | no | Base del plan de cuotas |
| `fin_estimado_el` | date | no | Derivado de `inicio_el` + duración |
| `fin_real_el` | date | sí | |
| `estado` | enum | no | `evaluacion`, `activo`, `retencion`, `finalizado`, `abandonado`, `derivado` |
| `motivo_cierre` | text | sí | Obligatorio si `abandonado` o `derivado` |

> La duración estimada no es decorativa: es lo que determina cuántas cuotas tiene el
> plan. Si el caso se extiende, se extiende el plan, y eso es una decisión explícita
> con registro, no un ajuste silencioso del saldo.

### `fase_ortodoncia`

`caso_id`, `orden`, `nombre` (`alineacion`, `nivelacion`, `cierre_espacios`,
`correccion_sobremordida`, `detallado`, `retencion`), `inicio_estimado_el`,
`fin_estimado_el`, `inicio_real_el`, `fin_real_el`, `estado`.

### `control_ortodoncia`

El control mensual. **No es una bitácora aparte: cuelga de una `atencion`** y por lo
tanto hereda su firma y su inmutabilidad (ver invariante 2.14).

| Campo | Tipo | Nulo | Nota |
| --- | --- | --- | --- |
| `caso_id` | FK | no | |
| `atencion_id` | FK → `atencion` | no | Único por atención |
| `numero_control` | int | no | Correlativo por caso |
| `fase_id` | FK → `fase_ortodoncia` | sí | |
| `arco_superior` | varchar(60) | sí | Calibre y material |
| `arco_inferior` | varchar(60) | sí | |
| `elasticos` | varchar(120) | sí | Clase y configuración |
| `procedimientos` | text | sí | Lo hecho en la sesión |
| `adherencia_paciente` | enum | sí | `buena`, `regular`, `deficiente` |
| `proximo_control_el` | date | sí | Alimenta `control_programado` |

> Al firmar el control, el sistema programa solo el siguiente y, si el paciente tiene
> cuotas vencidas, lo advierte en pantalla. Advierte: no bloquea. La decisión de
> atender o no es del profesional, no del software.

### `aparatologia_instalada`

| Campo | Tipo | Nulo | Nota |
| --- | --- | --- | --- |
| `caso_id` | FK | no | |
| `pieza_fdi` | varchar(2) | sí | Null si el dispositivo no es por pieza |
| `dispositivo` | enum | no | `bracket`, `tubo`, `banda`, `boton`, `arco`, `placa`, `expansor`, `retenedor_fijo`, `retenedor_removible`, `alineador` |
| `marca`, `modelo` | varchar(80) | sí | |
| `instalado_en` | timestamp | no | |
| `atencion_instalacion_id` | FK | no | |
| `retirado_en` | timestamp | sí | |
| `motivo_retiro` | enum | sí | `fin_tratamiento`, `descementado`, `fractura`, `cambio_plan` |

> Un recementado no reescribe la fila: cierra la anterior con motivo y crea una
> nueva. Así se puede contar cuántas veces se descementó un bracket, que es
> exactamente lo que nadie puede responder hoy.

### `registro_imagen`

Compartida entre ortodoncia y estética facial. No se duplica por módulo.

| Campo | Tipo | Nulo | Nota |
| --- | --- | --- | --- |
| `empresa_id` | FK | no | |
| `paciente_id` | FK | no | |
| `atencion_id` | FK | sí | Null si es un registro de evaluación previa |
| `caso_id` | FK → `caso_ortodoncia` | sí | |
| `sesion_estetica_id` | FK | sí | |
| `tipo` | enum | no | `intraoral_frontal`, `intraoral_lateral_der`, `intraoral_lateral_izq`, `oclusal_superior`, `oclusal_inferior`, `extraoral_frontal`, `extraoral_perfil`, `sonrisa`, `panoramica`, `cefalometrica`, `modelo_3d`, `otro` |
| `etapa` | enum | no | `inicial`, `progreso`, `final`, `control` |
| `archivo_url` | varchar(512) | no | Almacén S3 |
| `tomado_el` | timestamp | no | |

> Las imágenes del paciente son dato de salud bajo la Ley 29733. No se sirven por URL
> pública: van por ruta autenticada con verificación de empresa y registro de acceso
> en la auditoría clínica.

---

## 12. Estética facial

Procedimientos de armonización orofacial. Lo que distingue a este módulo del resto
del catálogo es que **consume insumos inyectables con lote y vencimiento**, y eso
tiene que quedar trazado hasta el paciente.

### `sesion_estetica`

| Campo | Tipo | Nulo | Nota |
| --- | --- | --- | --- |
| `empresa_id` | FK | no | |
| `atencion_id` | FK | no | El acto clínico, con su firma |
| `paciente_id` | FK | no | |
| `profesional_id` | FK | no | |
| `servicio_id` | FK → `servicio` | no | |
| `consentimiento_id` | FK → `consentimiento` | no | **Obligatorio.** Sin consentimiento firmado no se registra la sesión |
| `zona` | enum | no | `tercio_superior`, `glabela`, `patas_de_gallo`, `surco_nasogeniano`, `labios`, `menton`, `pomulos`, `linea_mandibular`, `atm`, `otro` |
| `tecnica` | varchar(120) | sí | |
| `observaciones` | text | sí | |

### `sesion_estetica_insumo`

| Campo | Tipo | Nulo | Nota |
| --- | --- | --- | --- |
| `sesion_estetica_id` | FK | no | |
| `producto_id` | FK → `producto` | no | |
| `lote_id` | FK → `lote` | no | **No admite null. Ver invariante 2.16** |
| `cantidad` | numeric(10,3) | no | Unidades o mililitros |
| `unidad` | varchar(10) | no | `ui`, `ml` |
| `movimiento_inventario_id` | FK | no | La salida de stock que generó |

> Esta tabla es la razón de existir del módulo. Si mañana hay un reporte de reacción
> adversa a un lote, la pregunta es "a qué pacientes se les aplicó" y se responde con
> una consulta, no revisando cuadernos.

El registro fotográfico antes/después usa `registro_imagen` con `etapa` `inicial` y
`final`, apuntando a `sesion_estetica_id`.

> **Nota de alcance para el negocio.** El límite entre odontología y procedimientos
> estéticos no faciales es materia de discusión profesional en el Perú. El software
> no opina: registra lo que el profesional ejecuta bajo su responsabilidad. Si se
> decide restringir el catálogo, es configuración de empresa, no regla de código.

---

## 13. Laboratorio dental

El costo de laboratorio es la fuga de margen más grande de una clínica y hoy casi
nadie lo tiene en el sistema. Una corona vendida a S/ 800 con laboratorio de S/ 280
deja S/ 520. Sin este módulo, el reporte de rentabilidad por tratamiento miente.

### `laboratorio`

`empresa_id`, `razon_social`, `ruc`, `contacto`, `telefono`, `email`, `direccion`,
`dias_entrega_promedio`, `activo`.

### `orden_laboratorio`

| Campo | Tipo | Nulo | Nota |
| --- | --- | --- | --- |
| `empresa_id` | FK | no | |
| `sede_id` | FK | no | |
| `laboratorio_id` | FK | no | |
| `paciente_id` | FK | no | |
| `plan_item_id` | FK → `plan_item` | sí | A qué tratamiento pertenece |
| `numero` | varchar(20) | no | Correlativo por empresa |
| `tipo_trabajo` | enum | no | `corona_metal_porcelana`, `corona_zirconio`, `corona_emax`, `incrustacion`, `carilla`, `protesis_total`, `protesis_parcial_removible`, `protesis_flexible`, `ferula_descarga`, `guarda_oclusal`, `aparato_ortodoncia`, `modelo_estudio`, `otro` |
| `piezas_fdi` | varchar(60) | sí | Lista de piezas involucradas |
| `especificaciones` | text | sí | |
| `color_vita` | varchar(10) | sí | |
| `enviado_el` | date | sí | |
| `prometido_para_el` | date | sí | Base de la alerta de atraso |
| `recibido_el` | date | sí | |
| `instalado_el` | date | sí | |
| `estado` | enum | no | `borrador`, `enviada`, `en_proceso`, `recibida`, `probada`, `instalada`, `reenviada`, `anulada` |
| `costo` | decimal(12,2) | sí | Lo que cobra el laboratorio |
| `comprobante_proveedor` | varchar(40) | sí | |
| `gasto_id` | FK → `gasto` | sí | Si ya se registró como egreso |
| `reenvio_de_id` | FK → `orden_laboratorio` | sí | Encadena reprocesos |
| `motivo_reenvio` | text | sí | |

> **La cita de instalación no se puede agendar mientras la orden no esté `recibida`.**
> Esa sola regla elimina el problema más común de la recepción: citar al paciente, que
> venga, y que el trabajo no haya llegado.

### `orden_laboratorio_evento`

Traza *append-only* del avance: `orden_id`, `estado_anterior`, `estado_nuevo`,
`ocurrio_en`, `usuario_id`, `nota`.

> Los reenvíos son el indicador que importa. Un laboratorio con 20 % de reprocesos
> cuesta más que uno 15 % más caro, y hoy eso no se mide porque no se registra.

### `liquidacion_laboratorio`

`empresa_id`, `laboratorio_id`, `periodo_inicio`, `periodo_fin`, `monto_total`,
`estado`, `documento_url`. El monto es derivado de las órdenes del periodo; no es un
campo editable.

---

## 14. Gastos, caja y liquidaciones

### `categoria_gasto`

`empresa_id`, `nombre`, `tipo` (`fijo`, `variable`), `activo`.

Semilla sugerida: alquiler, servicios, personal, insumos odontológicos, laboratorio,
mantenimiento de equipos, publicidad, impuestos y tasas, honorarios profesionales,
otros.

### `gasto`

| Campo | Tipo | Nulo | Nota |
| --- | --- | --- | --- |
| `empresa_id` | FK | no | |
| `sede_id` | FK | no | Imputación por sede, para el reporte comparativo |
| `categoria_id` | FK | no | |
| `proveedor_ruc`, `proveedor_nombre` | varchar | sí / no | |
| `tipo_comprobante` | enum | no | `factura`, `boleta`, `recibo_honorarios`, `nota_credito`, `sin_comprobante` |
| `serie`, `numero` | varchar(20) | sí | |
| `emitido_el` | date | no | |
| `moneda` | char(3) | no | |
| `subtotal`, `igv`, `total` | decimal(12,2) | no | |
| `forma_pago` | enum | no | |
| `pagado_el` | date | sí | Null si está por pagar |
| `estado` | enum | no | `registrado`, `pagado`, `anulado` |
| `documento_url` | varchar(512) | sí | Escaneo |
| `usuario_id` | FK | no | |

### `sesion_caja`

| Campo | Tipo | Nulo | Nota |
| --- | --- | --- | --- |
| `empresa_id` | FK | no | |
| `sede_id` | FK | no | |
| `abierta_en` | timestamp | no | |
| `usuario_apertura_id` | FK | no | |
| `monto_apertura` | decimal(12,2) | no | |
| `cerrada_en` | timestamp | sí | |
| `usuario_cierre_id` | FK | sí | |
| `estado` | enum | no | `abierta`, `cerrada` |

Una sola sesión abierta por sede a la vez. Ver invariante 2.15.

### `arqueo_caja`

`sesion_caja_id`, `medio_pago`, `monto_contado`, `monto_sistema`,
`motivo_diferencia`.

> `monto_sistema` y la diferencia son **derivados**, nunca campos editables (ver
> invariante 2.7). El cajero declara lo que contó; el sistema dice lo que debería
> haber. Si no cuadra, se cierra igual, con el motivo escrito. Un cierre que obliga a
> cuadrar es un cierre que se falsea.

### `regla_comision`

Reemplaza la configuración suelta por profesional. Ya existía
`comision_profesional` como devengo; esta tabla es la regla que lo origina.

| Campo | Tipo | Nulo | Nota |
| --- | --- | --- | --- |
| `empresa_id` | FK | no | |
| `profesional_id` | FK | sí | Null = aplica a todos |
| `servicio_id` | FK | sí | Null = aplica a todos |
| `modo` | enum | no | `porcentaje`, `monto_fijo` |
| `valor` | decimal(12,2) | no | |
| `base` | enum | no | `bruto`, `neto_de_laboratorio`, `neto_de_insumos`, `neto_total` |
| `devengue` | enum | no | `al_ejecutar`, `al_cobrar` |
| `vigente_desde`, `vigente_hasta` | date | no / sí | |

Resolución, de más específica a más general: profesional + servicio → profesional →
servicio → general. La primera que coincida gana.

> `base` es la parte que importa y la que ningún competidor expone. Si el asociado
> cobra 40 % de una corona de S/ 800 con laboratorio de S/ 280, la diferencia entre
> calcular sobre bruto (S/ 320) y sobre neto de laboratorio (S/ 208) es de S/ 112 en
> un solo tratamiento. Es la discusión real de toda clínica con asociados, y aquí es
> configuración, no una pelea mensual.

---

## 15. Cobro remoto

Una cuota vencida se cobra por WhatsApp, no esperando que el paciente vuelva al
local. Sin esto, el módulo de cobranza solo funciona cuando el paciente ya está
sentado, que es justo cuando menos falta hace.

### `pasarela`

| Campo | Tipo | Nulo | Nota |
| --- | --- | --- | --- |
| `empresa_id` | FK | no | |
| `proveedor` | enum | no | `culqi`, `izipay`, `niubiz`, `mercadopago`, `yape_qr`, `plin_qr`, `transferencia_manual` |
| `credencial_ref` | varchar(120) | no | **Referencia al gestor de secretos, nunca la llave** |
| `comision_porcentaje` | numeric(5,3) | sí | |
| `comision_fija` | decimal(8,2) | sí | |
| `activa` | boolean | no | |

> Las llaves de pasarela no viven en la base de datos de la aplicación. La columna
> guarda una referencia; el valor se resuelve contra el gestor de secretos en
> ejecución. Un volcado de la base no puede contener credenciales de cobro.

### `solicitud_pago`

| Campo | Tipo | Nulo | Nota |
| --- | --- | --- | --- |
| `empresa_id` | FK | no | |
| `paciente_id` | FK | no | |
| `token` | uuid | no | Único, impredecible. Es la URL pública |
| `monto`, `moneda` | | no | |
| `concepto` | varchar(120) | no | Texto genérico. **Nunca el diagnóstico** |
| `estado` | enum | no | `emitida`, `vista`, `pagada`, `vencida`, `anulada` |
| `vence_el` | timestamp | no | Por defecto 72 horas |
| `canal_envio` | enum | sí | `whatsapp`, `correo`, `sms`, `copiado` |
| `enviada_el`, `vista_el`, `pagada_el` | timestamp | sí | |
| `pasarela_id` | FK | sí | Null en QR estático |
| `pasarela_referencia` | varchar(120) | sí | Identificador del cobro en el proveedor |
| `pago_id` | FK → `pago` | sí | Se llena al confirmarse |
| `creada_por` | FK → `usuario` | no | |

### `solicitud_pago_cuota`

Puente `solicitud_pago_id` ↔ `cuota_id` con `monto`. Una solicitud puede cubrir
varias cuotas vencidas en un solo link.

### `solicitud_pago_evento`

Traza *append-only*: `solicitud_id`, `tipo` (`emitida`, `enviada`, `vista`,
`intento_fallido`, `pagada`, `vencida`, `anulada`), `ocurrio_en`, `origen`
(`usuario`, `paciente`, `webhook`), `detalle`.

### Comisión de la pasarela

El `pago.monto` es **lo que pagó el paciente**, no lo que llegó a la cuenta. La
comisión se registra como `gasto` de la categoría correspondiente, vinculada a la
solicitud.

> Netear la comisión contra el pago rompe la conciliación: el paciente pagó S/ 300 y
> su estado de cuenta tiene que decir S/ 300. Que al banco hayan entrado S/ 289.50 es
> un costo de la clínica, no una deuda del paciente.

---

## 16. Licenciamiento y cuotas de uso

Responde a la objeción de "el otro me da usuarios ilimitados" sin regalar el modelo:
el asociado que viene dos veces por semana no cuesta lo mismo que el titular.

### `suscripcion`

`empresa_id`, `plan`, `licencias_completas`, `licencias_administrativas`,
`licencias_temporales`, `sedes_incluidas`, `almacenamiento_gb`, `vigente_desde`,
`vigente_hasta`, `estado`.

### `usuario.tipo_licencia`

| Valor | Qué es |
| --- | --- |
| `completa` | Profesional o administrador sin tope de uso |
| `administrativa` | Recepción, asistente, contador. Sin acceso clínico. No consume licencia completa |
| `temporal` | Profesional con cuota mensual de uso |

### `cuota_uso`

`usuario_id`, `periodo` (`YYYY-MM`), `citas_usadas`, `atenciones_usadas`,
`registros_caja_usados`. Los topes viven en el plan, no en la fila.

### Reglas

- **El tipo de licencia no es un rol.** Un `temporal` tiene exactamente los mismos
  permisos clínicos que un `completa`; lo único que cambia es cuánto puede hacer en
  el mes. Ver invariante 2.18.
- Al agotarse la cuota, **no se interrumpe un acto clínico en curso**. Se bloquea
  iniciar uno nuevo y se avisa al administrador de la empresa.
- El contador de cuota se reinicia el primer día de cada mes y queda histórico.
- Subir a `completa` a mitad de mes es inmediato y proporcional; bajar surte efecto
  el periodo siguiente.

---

## 17. Almacenes e inventario por ubicación

El stock de bodega y el del gabinete no son el mismo stock. Hoy el modelo los
confunde y por eso el conteo nunca cuadra.

### `almacen`

`empresa_id`, `sede_id`, `nombre`, `tipo` (`central`, `gabinete`, `esterilizacion`,
`laboratorio`), `responsable_id`, `activo`.

### Cambios sobre el modelo existente

- `lote` pasa a llevar `almacen_id` en lugar de `sede_id`. La sede se deriva del
  almacén.
- `movimiento_inventario` admite `almacen_origen_id` y `almacen_destino_id` para el
  tipo `transferencia`.
- `stock_minimo_sede` pasa a ser `stock_minimo_almacen`: el umbral del gabinete no
  es el de la bodega central.

> Una transferencia es un solo movimiento con dos extremos, no dos movimientos
> sueltos. Si se registra como salida en un lado e ingreso en el otro, un fallo entre
> ambos hace desaparecer insumo del sistema.

---

## 18. Campos personalizables

Permite que cada clínica agregue lo suyo sin tocar la ficha normada.

### `campo_personalizado`

| Campo | Tipo | Nulo | Nota |
| --- | --- | --- | --- |
| `empresa_id` | FK | no | |
| `ambito` | enum | no | `paciente`, `atencion`, `caso_ortodoncia`, `sesion_estetica` |
| `especialidad` | varchar(60) | sí | Null = aplica a todas |
| `clave` | varchar(60) | no | Único por empresa y ámbito |
| `etiqueta` | varchar(120) | no | |
| `tipo` | enum | no | `texto`, `texto_largo`, `numero`, `fecha`, `seleccion`, `booleano` |
| `opciones` | jsonb | sí | Para `seleccion` |
| `obligatorio` | boolean | no | |
| `orden` | smallint | no | |
| `activo` | boolean | no | |

### `valor_campo_personalizado`

`campo_id`, `entidad_id`, `valor`. Sigue la inmutabilidad de la entidad que
acompaña: si la atención está firmada, su valor personalizado tampoco se edita.

> Un campo personalizado **se agrega**, nunca reemplaza ni oculta la estructura
> normada, y no entra en la exportación normativa. Ver invariante 2.19.

---

## 19. Agente conversacional de WhatsApp

Atiende fuera de horario, agenda, reprograma y persigue al que no contesta. **No da
información clínica.** Esa frontera es lo que mantiene el producto fuera de la
definición de dispositivo médico.

### `agente_config`

`empresa_id`, `activo`, `horario_atencion_humana`, `nombre_visible`, `tono`,
`deriva_a_usuario_id`, `mensaje_derivacion`, `permite_agendar`,
`permite_reprogramar`, `permite_informar_saldo`.

### `conversacion`

`empresa_id`, `paciente_id` (nulo si aún no se identifica), `telefono`, `canal`,
`iniciada_el`, `ultimo_mensaje_el`, `estado` (`abierta`, `derivada`, `cerrada`),
`atendida_por` (`agente`, `humano`), `motivo_derivacion`.

### `mensaje`

`conversacion_id`, `direccion` (`entrante`, `saliente`), `autor` (`paciente`,
`agente`, `usuario`), `texto`, `enviado_el`, `intencion`, `confianza`,
`plantilla_id`.

### `accion_agente`

`conversacion_id`, `tipo` (`cita_creada`, `cita_reprogramada`, `cita_cancelada`,
`saldo_informado`, `link_pago_enviado`, `derivada_humano`), `referencia_id`,
`ejecutada_el`.

### Alcance, que es lo que importa

Lo que **sí** hace: horarios y disponibilidad, agendar, reprogramar, cancelar,
confirmar asistencia, informar el saldo pendiente, enviar un link de pago, recordar
un control vencido, y derivar.

Lo que **no** hace, por diseño y no por configuración: responder sobre síntomas,
orientar un diagnóstico, recomendar o ajustar medicación, interpretar una
radiografía, dar resultados, opinar sobre si un tratamiento conviene.

**Deriva de inmediato a un humano** cuando el paciente lo pide, cuando el agente no
entiende dos veces seguidas, y cuando aparece cualquier señal de dolor, sangrado,
trauma o urgencia. En ese último caso no intenta clasificar la urgencia: avisa que
una persona va a responder y notifica a la clínica. Ver invariante 2.20.

> Un agente que contesta "eso suena a una pulpitis, tome ibuprofeno" convirtió el
> software en un dispositivo médico y a la clínica en responsable de un consejo que
> nadie dio. La restricción no es de producto: es la línea que hace vendible al
> producto.

---

## 20. Implantología

El tratamiento de mayor ticket después de la ortodoncia, y el único donde se deja un
dispositivo médico dentro del paciente. La trazabilidad no es una comodidad: tiene
que sobrevivir a que el paciente cambie de clínica.

### `implante_colocado`

| Campo | Tipo | Nulo | Nota |
| --- | --- | --- | --- |
| `empresa_id` | FK | no | |
| `paciente_id` | FK | no | |
| `atencion_id` | FK | no | El acto quirúrgico, con su firma |
| `pieza_fdi` | varchar(2) | no | Posición donde se colocó |
| `marca` | varchar(80) | no | |
| `sistema` | varchar(80) | sí | Línea o plataforma del fabricante |
| `diametro_mm` | numeric(4,2) | no | |
| `longitud_mm` | numeric(4,1) | no | |
| `lote` | varchar(60) | no | **Obligatorio.** Es lo que se consulta ante un retiro del fabricante |
| `torque_insercion_ncm` | smallint | sí | Determina si se puede cargar de inmediato |
| `tipo_carga` | enum | no | `inmediata`, `diferida`, `sin_definir` |
| `injerto_oseo`, `membrana` | boolean | no | |
| `colocado_el` | date | no | |
| `profesional_id` | FK | no | |
| `estado` | enum | no | `osteointegrando`, `cargado`, `fallido`, `explantado` |
| `cargado_el`, `falla_el` | date | sí | |
| `motivo_falla` | text | sí | Obligatorio si `fallido` o `explantado` |

### `implante_control`

`implante_id`, `atencion_id`, `fecha`, `estabilidad` (`firme`, `movilidad_leve`,
`movil`), `sangrado_perimplantario`, `profundidad_sondaje_mm`,
`registro_imagen_id`, `observaciones`.

> El torque de inserción decide la conducta clínica del mes siguiente. Anotado en un
> cuaderno se pierde; anotado aquí, el control a los tres meses lo tiene al lado.

### Trazabilidad del lote

Igual que los inyectables de estética facial, un implante exige lote y la consulta
inversa tiene que existir: **dado un lote, qué pacientes lo llevan puesto**. Los
retiros de mercado de implantes dentales ocurren, y la clínica responde por sus
pacientes aunque el implante lo haya puesto un asociado que ya no trabaja ahí.

El sistema exporta un **pasaporte del implante** por paciente: marca, sistema,
medidas, lote, fecha y profesional. Es el documento que el paciente se lleva si
cambia de clínica, y lo que cualquier otro odontólogo necesita para intervenir sobre
ese implante.

---

## 21. Endodoncia

### `tratamiento_endodoncia`

`atencion_id`, `pieza_fdi`, `diagnostico_pulpar` (`pulpa_sana`, `pulpitis_reversible`,
`pulpitis_irreversible_sintomatica`, `pulpitis_irreversible_asintomatica`,
`necrosis_pulpar`, `previamente_tratado`, `previamente_iniciado`),
`diagnostico_periapical` (`tejidos_normales`, `periodontitis_apical_sintomatica`,
`periodontitis_apical_asintomatica`, `absceso_apical_agudo`,
`absceso_apical_cronico`, `osteitis_condensante`), `tecnica_instrumentacion`,
`tecnica_obturacion`, `cemento`, `sesiones`, `complicaciones`.

### `conducto`

| Campo | Tipo | Nulo | Nota |
| --- | --- | --- | --- |
| `tratamiento_id` | FK | no | |
| `nombre` | enum | no | `unico`, `MB`, `MB2`, `DB`, `P`, `MV`, `DV`, `V`, `L`, `M`, `D` |
| `longitud_trabajo_mm` | numeric(4,1) | no | Conductometría |
| `referencia_cuspidea` | varchar(40) | no | Desde dónde se midió. Sin esto la medida no sirve |
| `lima_maestra` | varchar(20) | sí | |
| `obturado` | boolean | no | |

> La longitud de trabajo sin la referencia cuspídea es un número inútil: 21 mm
> medidos desde la cúspide mesiovestibular no son los mismos 21 mm medidos desde el
> borde incisal. Los dos campos van juntos y los dos son obligatorios.

### `prueba_vitalidad`

`atencion_id`, `pieza_fdi`, `tipo` (`frio`, `calor`, `electrica`, `percusion_vertical`,
`percusion_horizontal`, `palpacion`), `resultado` (`normal`, `exagerada`,
`disminuida`, `negativa`, `dolorosa`, `no_dolorosa`), `pieza_control_fdi`.

> La pieza de control es parte de la prueba: una respuesta al frío solo significa
> algo comparada con un diente sano del mismo paciente.

---

## 22. Aranceles y convenios

Una clínica de tres sillones casi siempre tiene algún convenio. Hoy el modelo solo
sabe de precio particular.

### `lista_precio`

`empresa_id`, `nombre`, `tipo` (`particular`, `convenio_corporativo`, `eps`,
`iafas`), `vigente_desde`, `vigente_hasta`, `activa`. Una y solo una lista de tipo
`particular` está activa a la vez.

### `lista_precio_item`

`lista_precio_id`, `servicio_id`, `precio`, `descuento_max_porcentaje`.

### `convenio`

`empresa_id`, `nombre`, `ruc`, `tipo`, `lista_precio_id`, `contacto`, `telefono`,
`vigente_hasta`, `activo`.

### Cambios sobre el modelo existente

- `paciente` lleva `convenio_id` (nulo = particular).
- `plan_item` lleva `lista_precio_id` y conserva `precio_unitario`.

> **El precio se congela al aceptar.** Un `plan_item` de un plan aceptado guarda el
> precio con el que el paciente aceptó y la lista que lo originó. Subir la lista de
> precios en enero no puede reescribir lo que un paciente aceptó en noviembre. Ver
> invariante 2.22.

---

## 23. Alternativas de presupuesto

Distinto de las versiones. Una **versión** reemplaza a la anterior; una
**alternativa** compite con sus hermanas y el paciente elige una.

### Cambios sobre `plan_tratamiento`

- `grupo_alternativas_id` (uuid, nulo si el plan no tiene alternativas).
- `etiqueta_alternativa` (`Opción A — prótesis fija`, `Opción B — implante`).
- Estado nuevo: `descartada`.

### Reglas

- Aceptar una alternativa pasa a sus hermanas del grupo a `descartada`, con fecha y
  usuario. No se borran: saber qué se le ofreció al paciente y qué eligió es parte
  del expediente.
- Todas las alternativas de un grupo cuelgan de la misma historia clínica y del mismo
  diagnóstico. No se usan para presentar tratamientos distintos.
- La pantalla las muestra lado a lado con su monto, duración estimada y número de
  sesiones. El paciente no compara lo que no ve junto.

---

## 24. Insumos por procedimiento y avance del plan

### `servicio_insumo`

`servicio_id`, `producto_id`, `cantidad`, `obligatorio`.

Es la receta de insumos del procedimiento: marcar "restauración de resina" descuenta
ácido grabador, adhesivo, resina y microbrush en las cantidades definidas.

### Cómo descuenta

Al marcar un `plan_item` como ejecutado, el sistema arma los movimientos de
inventario desde el **almacén del gabinete donde se atendió** (ver sección 17) y los
presenta para confirmar. El profesional puede ajustar cantidades antes de confirmar,
porque el consumo real varía.

> Sin esto, el inventario depende de que alguien registre cada insumo a mano después
> de cada paciente. Nadie lo hace, y por eso el stock de toda clínica está mal.

### Avance del plan: dos medidas, las dos derivadas

| Medida | Cómo se calcula |
| --- | --- |
| `avance_clinico_pct` | Monto de los ítems ejecutados sobre el monto aceptado |
| `avance_financiero_pct` | Pagado aplicado sobre el monto aceptado |

Ninguna de las dos se almacena (ver invariante 2.7).

La diferencia entre ambas es tratamiento entregado y no cobrado. Cuando el avance
clínico supera al financiero por encima del umbral configurado por la empresa, la
pantalla lo advierte al agendar la siguiente sesión.

> **Advierte, no bloquea.** Negarle una sesión a un paciente con un tratamiento a
> medio hacer es una decisión clínica y comercial de la clínica, no del software. El
> sistema pone el dato delante de quien decide.

---

## 25. Sala de espera y lista de espera

### Cambios sobre `cita`

- `estado` incorpora `en_sala_espera`, entre `confirmada` y `en_atencion`.
- `llego_el` y `paso_a_sillon_el` (timestamps).
- La espera es derivada: `paso_a_sillon_el − llego_el`. No se almacena.

### `lista_espera`

`empresa_id`, `sede_id`, `paciente_id`, `profesional_id` (nulo = cualquiera),
`servicio_id`, `prioridad` (`normal`, `alta`), `disponible_desde`,
`disponible_hasta`, `notas`, `estado` (`activa`, `agendada`, `vencida`,
`cancelada`), `registrada_el`.

> Al cancelarse o liberarse un espacio, la agenda propone los candidatos de la lista
> cuya disponibilidad y profesional calzan con el hueco. Es ocupación de sillón que
> hoy se pierde porque nadie se acuerda de a quién llamar.

---

## 26. Pendientes del esquema

Campos y tablas que dependen de decisiones abiertas y que no deben implementarse por
criterio propio (ver `CLAUDE.md`, sección 5):

1. **Paciente global entre empresas.** Si se adopta, aparece `paciente_global_id`.
   Mientras tanto, el paciente es estrictamente por empresa.
2. **Antecedentes y alergias del paciente.** Entidad propia, aún sin especificar.
3. **Motor de base de datos.** Este diccionario usa tipos de PostgreSQL (`jsonb`,
   arreglos de columna). Si se adopta MySQL, esos campos se ajustan antes de la
   primera migración.
