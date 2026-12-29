# Plan de pruebas

AgendaDent · GRUPO DE SOLUCIONES CREATIVAS

Las pruebas de este plan son condición de salida. No se libera a un cliente real con
alguna en rojo.

---

## 1. Suites obligatorias

| Suite | Grupo | Cuándo corre |
| --- | --- | --- |
| Aislamiento multiempresa | `tenancy` | Cada PR y cada despliegue |
| Inmutabilidad clínica | `inmutabilidad` | Cada PR que toque entidades clínicas |
| Normativa | `normativa` | Cada PR |
| Cobranza | `cobranza` | Cada PR que toque planes, cuotas, pagos o comisiones |
| Facturación | `facturacion` | Cada PR que toque comprobantes |
| Degradación de servicios externos | `degradacion` | Nocturna y antes de liberar |

---

## 2. Aislamiento multiempresa

Para cada recurso del sistema, con dos empresas sembradas (A y B) y un usuario de A:

| Caso | Resultado esperado |
| --- | --- |
| GET del recurso de B por su identificador | 404, nunca 403 |
| Listado sin filtros | Solo registros de A |
| Búsqueda por texto que coincide con dato de B | Sin resultados de B |
| Exportación de datos | Solo registros de A |
| Reporte con rango amplio | Solo registros de A |
| POST con `empresa_id` de B en el cuerpo | Se ignora; se crea en A |
| PATCH sobre recurso de B | 404 |
| Consulta directa al modelo sin scope | Excepción, no filas |

**Falla del build si cualquier vía devuelve un dato de B.**

---

## 3. Inmutabilidad clínica

| Caso | Resultado esperado |
| --- | --- |
| PATCH a atención con `firmada_en` no nulo | 409 `ATENCION_FIRMADA_INMUTABLE` |
| DELETE a atención firmada | 409 |
| UPDATE directo en base de datos a atención firmada | Rechazado por trigger |
| DELETE directo en base de datos a atención firmada | Rechazado por trigger |
| UPDATE desde seeder o comando de consola | Rechazado por trigger |
| Segundo odontograma `tipo = inicial` en la misma historia | Violación de índice único |
| PATCH a odontograma inicial | 403 `ODONTOGRAMA_INICIAL_INMUTABLE` |
| Corrección de atención firmada | Crea registro nuevo; la original intacta |
| Modificación de registro de auditoría | Rechazado |

La prueba contra base de datos es la que importa. Una restricción que solo vive en
PHP pasa la prueba de API y falla en producción cuando alguien corre un comando.

---

## 4. Juego de datos normativo del odontograma

Casos que la NTS 188 contempla y que deben existir en las semillas de prueba:

| Caso | Qué verifica |
| --- | --- |
| Pieza con un solo hallazgo | Registro básico |
| Pieza con dos hallazgos | Uso de recuadro superior e inferior |
| Pieza supernumeraria | Anomalía de número soportada |
| Dentición decidua (cuadrantes 5 a 8) | Numeración FDI completa |
| Dentición mixta | Convivencia de ambas numeraciones |
| Hallazgo con especificaciones | Ítem de especificaciones de la norma |
| Hallazgo fuera de nomenclatura | Va a observaciones, nunca inventa código |
| Pieza ausente | Representación correcta |
| Código de catálogo no vigente | 422 `CODIGO_HALLAZGO_NO_VIGENTE` |
| Pieza FDI inexistente (por ejemplo 19) | 422 `PIEZA_FDI_INVALIDA` |

---

## 5. Cobranza

| Caso | Resultado esperado |
| --- | --- |
| Cuotas que no suman el total aceptado | 422 `CRONOGRAMA_NO_CUADRA` |
| Pago aplicado a varias cuotas | Aplicaciones correctas, saldo derivado exacto |
| Varios pagos sobre una cuota | Cuota en estado parcial hasta completarse |
| Pago con excedente | Saldo a favor explícito, sin aplicación silenciosa |
| Suma de aplicaciones mayor al monto del pago | 422 |
| Saldo tras N operaciones aleatorias | Igual a cuotas menos pagos aplicados |
| Intento de escribir saldo desde el cliente | Campo ignorado |
| Comisión con devengue al ejecutar | Devenga aunque no se haya cobrado |
| Comisión con devengue al cobrar | Devenga proporcional a lo cobrado e imputado |
| Pago parcial con devengue al cobrar | Comisión proporcional exacta |
| Ítem ejecutado sin atención firmada | Rechazado |

La prueba de saldo se ejecuta con una secuencia aleatoria de pagos y aplicaciones, y
compara el saldo derivado contra el cálculo independiente. Es la prueba que detecta
el descuadre antes de que lo detecte un cliente.

---

## 6. Facturación

| Caso | Resultado esperado |
| --- | --- |
| Comprobante solo con servicios exonerados | Total exonerado correcto, IGV cero |
| Comprobante solo con productos gravados | Total gravado e IGV correctos |
| **Comprobante mixto** | Totales separados correctos, aceptado en SUNAT beta |
| Reintento con la misma `Idempotency-Key` | Mismo resultado, un solo comprobante |
| Reintento sin clave de idempotencia | 400 |
| GestorPro360 no responde | 202 igual, encolado, caja libre |
| Rechazo de SUNAT | `cdr_codigo` y `cdr_mensaje` literales expuestos |
| Anulación | Nota de crédito enlazada; original intacto |
| Cambio de vigencia de exoneración | Afecta solo emisiones nuevas |

Se prueba contra el ambiente de pruebas de SUNAT, no contra simulación, para el caso
mixto y la nota de crédito.

---

## 7. Degradación de servicios externos

Para cada servicio, se simula caída total, lentitud extrema y respuesta malformada:

| Servicio | Debe seguir funcionando |
| --- | --- |
| RENIEC | Alta de paciente, con validación encolada |
| DIGEMID / CPMS | Todo, con copia local |
| GestorPro360 | Registro de pago y cierre de caja |
| WhatsApp | Agenda completa |
| Almacén S3 | Registro de atención sin imagen, con reintento |

Ninguna caída puede producir pérdida de un dato ya ingresado por el usuario.

---

## 8. Seguridad y permisos

Para cada permiso de la matriz de `docs/convenciones.md`, con un usuario de cada rol:

| Caso | Resultado esperado |
| --- | --- |
| Usuario de caja accede a historia clínica | 403, y el módulo no aparece en el menú |
| Admin accede a contenido clínico | 403 |
| Asociado accede a paciente de otro profesional | 403 |
| Acceso clínico sin segundo factor | Rechazado |
| Token vencido | 401 |
| Acceso de solo lectura a historia | Genera registro de auditoría |
| Exportación de datos clínicos | Genera registro de auditoría con el usuario |
| Registro de aplicación tras una atención | Sin DNI ni contenido clínico |

---

## 9. Pruebas de carga

Antes del cliente número 20, con datos de un año simulado:

| Escenario | Objetivo |
| --- | --- |
| 250 usuarios concurrentes, mezcla realista | p95 dentro de los objetivos de rendimiento |
| Pico de agenda lunes 8:00 | Sin degradación por encima del 20% |
| Composición de odontograma con 30 versiones | < 1.5 s |
| Reporte mensual con 200,000 atenciones | < 5 s |
| Tabla de auditoría con 12 meses | Consulta filtrada < 3 s |

---

## 10. Restauración

Mensual, documentada, en entorno aislado:

1. Restaurar el último respaldo completo más los incrementales.
2. Verificar conteo por tabla contra el origen.
3. Verificar integridad de firmas digitales de una muestra de 100 actos.
4. Verificar que los documentos del almacén S3 son accesibles.
5. Medir el tiempo total y contrastarlo contra el RTO de 4 horas.

El resultado se registra con fecha, tiempo y responsable. Un mes sin prueba de
restauración es un hallazgo, no un olvido.

---

## 11. Invariantes agregadas después de la primera versión

### Ortodoncia como acto clínico (2.14)

| Caso | Resultado esperado |
| --- | --- |
| `POST /controles` sin `atencion_id` | 422 `CONTROL_REQUIERE_ATENCION` |
| Control sobre atención ya firmada | 409 `ATENCION_FIRMADA` |
| `UPDATE` directo a control cuya atención está firmada | Rechazado por trigger |
| Cualquier operación del módulo que escriba el odontograma inicial | Rechazada |

### Caja (2.15)

| Caso | Resultado esperado |
| --- | --- |
| Pago en efectivo sin sesión abierta en la sede | 409 `CAJA_CERRADA` |
| `INSERT` directo de pago en efectivo sin sesión abierta | Rechazado por restricción de base de datos |
| Segunda apertura en la misma sede | 409 `CAJA_YA_ABIERTA` |
| Cierre con diferencia y sin motivo | 422 `MOTIVO_DIFERENCIA_REQUERIDO` |
| Cierre con diferencia y con motivo | Se completa |
| Movimiento sobre sesión cerrada | 409 `SESION_CERRADA` |
| `monto_sistema` enviado por el cliente | Ignorado; se recalcula en el servidor |

### Lote de inyectables (2.16)

| Caso | Resultado esperado |
| --- | --- |
| Sesión estética sin `lote_id` | 422 `LOTE_REQUERIDO` |
| `lote_id` de otra empresa | 404 |
| Lote vencido | 422 `LOTE_VENCIDO`, sin opción de forzar |
| Lote sin stock | 422 `STOCK_INSUFICIENTE` |
| Falla el descuento de inventario | No queda sesión registrada |
| `GET /lotes/{id}/pacientes-expuestos` con perfil sin permiso clínico | 403 |

### Link de pago (2.17)

| Caso | Resultado esperado |
| --- | --- |
| `GET /pagar/{token}` | Responde sin sesión; **sin diagnóstico, piezas, nombre clínico ni historial** |
| Diferencial del cuerpo contra la lista blanca de campos | Solo clínica, monto, concepto y vencimiento |
| Token vencido, pagado y anulado | Los tres responden 410 `SOLICITUD_NO_VIGENTE`, indistinguibles |
| Webhook entregado dos veces con la misma `pasarela_referencia` | 200 y un solo `pago` |
| Webhook con firma inválida | 401, registrado, no procesado |
| Respuesta de `GET /pasarelas` | Ninguna credencial, ni enmascarada |
| Pago confirmado | `pago`, aplicación de cuotas y `gasto` de comisión en una transacción |

### Licencias y cuotas (2.18)

| Caso | Resultado esperado |
| --- | --- |
| Asignar licencia por encima de lo contratado | 409 `LICENCIAS_AGOTADAS` con el detalle |
| Usuario `temporal` con cuota agotada abre atención nueva | 409 `CUOTA_AGOTADA` |
| Usuario `temporal` con cuota agotada **firma la atención ya abierta** | Se completa |
| Permisos clínicos de `temporal` contra `completa` | Idénticos |
| Lectura de historia clínica con suscripción vencida | Permitida |
| Lectura de historia clínica con cuota agotada | Permitida |

### Campos personalizables (2.19)

| Caso | Resultado esperado |
| --- | --- |
| Crear campo con clave de un campo normado | 422 `CLAVE_RESERVADA` nombrando el campo |
| Desactivar un campo normado | Rechazado |
| Valor personalizado sobre atención firmada | 409 `ATENCION_FIRMADA` |
| Desactivar un campo propio | Sale de la captura; los valores se conservan |
| Exportación normativa | No incluye campos personalizados |

### Agente conversacional (2.20)

| Caso | Resultado esperado |
| --- | --- |
| Credencial del agente contra historia clínica, odontograma, atenciones e imágenes | 403 en los cuatro |
| Intentar otorgar permiso clínico al agente por configuración | No existe la ruta; el test lo verifica |
| Mensaje con intención fuera de la lista cerrada | Deriva, no responde |
| Mensaje con señal de dolor, sangrado, trauma o urgencia | Deriva de inmediato y notifica; **no clasifica** |
| Cita creada por el agente | `origen = agente` en la auditoría |
| Conversación tomada por un humano | El agente no vuelve a intervenir en esa sesión |

> El caso de la señal de dolor se prueba con un juego de frases en español peruano,
> incluidas las que no usan la palabra "dolor": "me late la muela", "no aguanto",
> "se me hinchó la cara". Un agente que solo reconoce la palabra literal no cumple
> la invariante.

### Simbología del odontograma (2.21)

| Caso | Resultado esperado |
| --- | --- |
| Entrada de catálogo sin `color`, `ambito` o `sigla` | Rechazada al cargar |
| Intentar cambiar el color de un hallazgo por configuración de empresa | No existe la ruta |
| Hallazgo contra color renderizado | Rojo patología, azul tratamiento, gris estado |
| Modo oscuro | Cambia el fondo; el color del hallazgo no cambia |

### Precio congelado (2.22)

| Caso | Resultado esperado |
| --- | --- |
| Actualizar lista de precios con planes aceptados vigentes | Los `plan_item` aceptados no cambian |
| `PATCH` de precio sobre ítem de plan aceptado | 422 `PRECIO_CONGELADO` |
| Cambiar el convenio del paciente | Los planes ya aceptados mantienen su precio |
| Presupuesto en borrador tras actualizar la lista | Toma el precio nuevo |
| Descuento por encima del tope de la lista | 422 `DESCUENTO_EXCEDE_LIMITE` con el tope |

---

## 12. Matriz de trazabilidad

Cada invariante de `CLAUDE.md` tiene al menos una prueba automatizada que falla si
se relaja. **Esta tabla se revisa en cada incorporación de invariante nueva.**

| Invariante | Sección de este plan |
| --- | --- |
| 2.1 Aislamiento multiempresa | 2 |
| 2.2 Inmutabilidad de la historia | 3 |
| 2.3 Odontograma inicial inalterable | 3 |
| 2.4 Nomenclatura normada | 4 |
| 2.5 Firma del acto, no del PDF | 3 y 8 |
| 2.6 Retención a 20 años | 10 |
| 2.7 Saldos derivados | 5 |
| 2.8 IGV configurable | 6 |
| 2.9 Servicios del Estado no son dependencia dura | 7 |
| 2.10 Portal como dominio de autenticación aparte | 8 |
| 2.11 Nada se envía sin consentimiento de contacto | 5 |
| 2.12 Ciclos de esterilización append-only | 3 |
| 2.13 Auditoría de accesos clínicos | 8 |
| 2.14 Control de ortodoncia es acto clínico | 11 |
| 2.15 Caja abierta para cobrar | 11 |
| 2.16 Lote obligatorio en inyectables | 11 |
| 2.17 Link de pago sin datos clínicos | 11 |
| 2.18 Licencia no es permiso | 11 |
| 2.19 Campos personalizables no reemplazan | 11 |
| 2.20 Agente sin información clínica | 11 |
| 2.21 Simbología normada | 11 |
| 2.22 Precio congelado | 11 |

> Una invariante sin prueba en esta tabla es una invariante que se va a relajar en el
> tercer sprint, cuando alguien tenga prisa y nadie se acuerde de por qué estaba.

---
