# Observabilidad

AgendaDent · GRUPO DE SOLUCIONES CREATIVAS

Regla que gobierna todo este documento: **los registros, las métricas y las trazas
nunca contienen datos clínicos ni documentos de identidad.** Se registra el
identificador interno del recurso, nunca el DNI, el nombre del paciente ni el
contenido de una atención.

La auditoría de acceso clínico es otra cosa y vive en la base de datos, no en los
registros de aplicación. Ver `docs/modelo-datos.md`, tabla `auditoria_acceso`.

---

## 1. Registros de aplicación

Formato estructurado en JSON, un evento por línea.

### Campos obligatorios en todo evento

| Campo | Contenido |
| --- | --- |
| `momento` | ISO 8601 con zona |
| `nivel` | `debug`, `info`, `warning`, `error`, `critical` |
| `traza_id` | Correlaciona toda la petición, incluidas las colas |
| `empresa_id` | Siempre presente; permite aislar incidentes por cliente |
| `usuario_id` | Identificador interno |
| `ruta`, `metodo`, `estado_http` | |
| `duracion_ms` | |

### Prohibido en los registros

DNI o cualquier documento de identidad, nombres de pacientes, contenido de anamnesis
o diagnóstico, códigos de hallazgo asociados a un paciente identificable, montos
asociados a un paciente identificable, tokens, certificados y claves.

Si un mensaje de error de un servicio externo contiene un documento de identidad, se
enmascara antes de registrarlo.

### Niveles

- `error` y `critical` generan alerta. Si algo se registra como error y nadie va a
  actuar, es `warning`.
- `debug` está apagado en producción.

---

## 2. Métricas

### Técnicas

| Métrica | Alerta |
| --- | --- |
| Latencia p95 por endpoint | Supera el objetivo de `requisitos-no-funcionales.md` |
| Tasa de error 5xx | > 1% en 5 minutos |
| Tasa de error 4xx | Desvío significativo de la línea base |
| Saturación de colas | > 500 trabajos pendientes o antigüedad > 10 min |
| Trabajos fallidos | Cualquiera en colas de facturación o firma |
| Conexiones de base de datos | > 80% del máximo |
| Consultas lentas | > 1 s |
| Espacio en disco y en almacén S3 | < 20% libre |

### De negocio

Estas detectan incidentes que las métricas técnicas no ven, porque el sistema
responde 200 mientras hace algo incorrecto:

| Métrica | Por qué importa |
| --- | --- |
| Atenciones firmadas por hora | Una caída a cero con agenda activa indica falla de firma |
| Comprobantes rechazados por SUNAT | Un salto indica catálogo o afectación mal configurados |
| Comprobantes pendientes con antigüedad > 15 min | Cola o integración caída |
| Validaciones RENIEC encoladas sin resolver | RENIEC caído de forma prolongada |
| Odontogramas iniciales creados | Debe seguir a los pacientes nuevos |
| Pagos registrados por hora | Caída en horario de atención indica problema en caja |
| Diferencia entre saldo derivado y recálculo independiente | **Cualquier diferencia es crítica** |

La última es la más importante del sistema. Se ejecuta como verificación periódica y
cualquier descuadre es incidente crítico, porque significa que el dinero del cliente
está mal contado.

---

## 3. Trazas

Se instrumentan con `traza_id` propagado a colas y servicios externos:

- Emisión de comprobante, de extremo a extremo hasta el CDR de SUNAT.
- Firma de acto clínico.
- Composición del odontograma vigente.
- Validación RENIEC.
- Generación de reportes.

Toda llamada a servicio externo registra el servicio, la duración, el resultado y el
número de reintento.

---

## 4. Alertas

| Severidad | Qué la dispara | Respuesta |
| --- | --- | --- |
| Crítica | Descuadre de saldos, base de datos caída, pérdida de datos, firma no verificable | Inmediata, cualquier hora |
| Alta | Cola de facturación detenida, 5xx > 5%, almacén inaccesible | Dentro de 1 hora, horario hábil extendido |
| Media | Servicio externo caído con degradación funcionando, consultas lentas | Siguiente día hábil |
| Baja | Umbral de disco, catálogos desactualizados | Semanal |

Una alerta que se dispara seguido y se ignora deja de ser una alerta. Si una regla
genera ruido dos semanas seguidas, se ajusta o se elimina: no se silencia.

---

## 5. Tableros

**Operación (diario):** peticiones por minuto, latencia p95, tasa de error, estado de
colas, estado de servicios externos.

**Negocio (diario):** atenciones firmadas, pagos registrados, comprobantes emitidos y
rechazados, clínicas activas en el día.

**Cumplimiento (mensual):** accesos a historia clínica por usuario, exportaciones de
datos, anonimizaciones ejecutadas, resultado de la última prueba de restauración,
antigüedad de los catálogos normativos.

El tablero de cumplimiento es el que se muestra ante una fiscalización o una
auditoría de un cliente. Debe existir antes de que lo pidan, no después.

---

## 6. Retención

| Dato | Retención |
| --- | --- |
| Registros de aplicación | 90 días en línea, 1 año en frío |
| Métricas | 15 meses, con resolución decreciente |
| Trazas | 30 días; las de error, 90 días |
| Auditoría de acceso clínico | **Lo que dure la historia clínica: 20 años** |

La auditoría de acceso no es un registro de aplicación y no sigue su política de
retención. Es parte del expediente de cumplimiento.

---

## 7. Qué revisar cada semana

Lista corta para que la revisión exista de verdad:

1. Alertas disparadas y cuáles se ignoraron.
2. Verificación de saldos: cualquier diferencia.
3. Comprobantes rechazados y su causa agrupada.
4. Endpoints que se salieron del objetivo de latencia.
5. Trabajos fallidos sin reprocesar.
6. Antigüedad de los catálogos normativos.
