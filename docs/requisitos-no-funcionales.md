# Requisitos no funcionales

AgendaDent · GRUPO DE SOLUCIONES CREATIVAS

Las cifras de esta sección son objetivos de diseño, no mediciones. Se derivan del
modelo de negocio documentado en el paquete de traspaso y deben revisarse cuando se
tengan los primeros 20 clientes reales.

---

## 1. Volumen esperado

Supuestos del modelo: clínicas de 2 a 10 sillones, objetivo de 200 clientes en el
horizonte de planificación.

| Magnitud | Cálculo | Objetivo de diseño |
| --- | --- | --- |
| Atenciones por clínica y mes | 5 sillones × 8 atenciones/día × 25 días | 1,000 |
| Atenciones totales por mes | 200 clínicas × 1,000 | 200,000 |
| Registros de odontograma por mes | ~1.2 por atención (inicial más evoluciones) | 240,000 |
| Hallazgos por odontograma | Promedio observado en práctica clínica | 8 a 25 |
| Comprobantes por mes | ~0.7 por atención | 140,000 |
| Eventos de auditoría por mes | ~6 por atención | 1,200,000 |

**Consecuencia para el diseño:** la tabla de auditoría crece un orden de magnitud
más rápido que cualquier otra. Debe particionarse por mes desde el inicio y tener su
propia política de archivado en almacenamiento frío a partir de los 24 meses, sin
perder la capacidad de consulta.

## 2. Concurrencia

| Métrica | Objetivo |
| --- | --- |
| Usuarios con sesión activa en hora pico | 1,000 |
| Usuarios concurrentes efectivos (hora pico) | 250 |
| Peticiones por segundo en pico | 120 |
| Picos de agenda | Lunes 8:00 a 10:00 y 15:00 a 17:00 |

El pico de agenda es predecible. No se dimensiona para el promedio.

## 3. Rendimiento

Medido en el percentil 95, con la base de datos a volumen de un año.

| Operación | Objetivo p95 |
| --- | --- |
| Carga de agenda del día | < 800 ms |
| Búsqueda de paciente | < 500 ms |
| Apertura de historia clínica | < 1 s |
| Renderizado del odontograma vigente | < 1.5 s |
| Guardado de atención en borrador | < 600 ms |
| Firma de acto clínico | < 3 s |
| Registro de pago | < 800 ms |
| Emisión de comprobante (respuesta 202) | < 500 ms |
| Reporte de producción mensual | < 5 s |

**La emisión de comprobante responde en menos de medio segundo porque es asíncrona.**
El tiempo de SUNAT no cuenta contra este objetivo y nunca bloquea la caja.

El odontograma vigente se compone de versiones encadenadas. Si la composición no
alcanza el objetivo a partir de cierta cantidad de versiones, se materializa el
estado vigente en una tabla de proyección, recalculada al crear cada versión. Nunca
se resuelve rompiendo la inmutabilidad.

## 4. Disponibilidad

| Concepto | Objetivo |
| --- | --- |
| Disponibilidad mensual | 99.5% (≈ 3.6 h de inactividad al mes) |
| Ventana de mantenimiento | Domingos 02:00 a 05:00, hora de Perú |
| Degradación aceptable | Pérdida de servicios externos sin pérdida de operación local |

99.5% es honesto para un arranque en VPS. **No se promete más de lo que la
infraestructura sostiene**, porque el acuerdo de nivel de servicio se vuelve una
obligación comercial.

### Degradación por servicio

| Servicio caído | Qué deja de funcionar | Qué sigue funcionando |
| --- | --- | --- |
| RENIEC | Validación automática de identidad | Admisión, con validación encolada |
| DIGEMID / CPMS | Sincronización de catálogos | Todo, con la copia local |
| GestorPro360 / SUNAT | Emisión inmediata | Caja, cobro y encolado de comprobantes |
| WhatsApp | Recordatorios | Agenda completa |

## 5. Respaldo y recuperación

| Concepto | Objetivo |
| --- | --- |
| RPO (pérdida máxima de datos) | 15 minutos |
| RTO (tiempo máximo de recuperación) | 4 horas |
| Frecuencia de respaldo completo | Diario |
| Respaldo incremental / WAL | Continuo |
| Retención de respaldos | 30 días en línea, 12 meses en almacenamiento frío |
| Prueba de restauración | Mensual, documentada |

**Un respaldo que no se ha restaurado en una prueba no cuenta como respaldo.** La
prueba mensual restaura en un entorno aislado y verifica integridad de firmas y
conteos por tabla.

Los documentos firmados y las imágenes clínicas tienen su propio respaldo con
versionado en el almacén S3-compatible. Se replican a una región o proveedor
distinto del de la base de datos.

## 6. Almacenamiento

| Concepto | Estimación |
| --- | --- |
| Registro clínico por atención (sin imágenes) | ~15 KB |
| Radiografía o foto intraoral | 200 KB a 2 MB |
| Imágenes por atención | 0 a 6 |
| PDF y XML por comprobante | ~80 KB |
| Crecimiento mensual estimado a 200 clientes | 250 a 400 GB |

Las imágenes dominan el crecimiento. Se almacenan en S3-compatible, nunca en la base
de datos, con conversión a formato eficiente en la carga y generación de miniaturas.

### Cuota por plan

| Plan | Almacenamiento incluido |
| --- | --- |
| Consultorio | 15 GB |
| Clínica | 60 GB |
| Multisede | 200 GB |

A unos 2 GB mensuales por clínica activa, el plan Consultorio cubre cerca de siete
meses de uso normal y el de Clínica más de dos años. El excedente se factura por
bloque, no se bloquea de golpe.

**Al llegar al 80 % se avisa; al 100 % se impide cargar imágenes nuevas.** Nunca se
borra nada y nunca se bloquea la lectura. La retención a 20 años es una obligación
legal que no depende del estado comercial de la cuenta: un cliente moroso, o uno que
se dio de baja, conserva el derecho de acceso a su historia clínica, y la clínica
conserva el deber de conservarla.

> Esto tiene una consecuencia económica que hay que mirar de frente: el
> almacenamiento de un cliente que se va **sigue costando** hasta veinte años. El
> contrato tiene que decir qué pasa ahí, sea exportación y entrega, sea una tarifa de
> custodia. No es un detalle técnico.

La retención a 20 años aplica al registro clínico y a los documentos firmados. Las
imágenes siguen la misma política mientras formen parte de la historia clínica.

## 7. Seguridad

| Requisito | Detalle |
| --- | --- |
| Cifrado en tránsito | TLS 1.2 como mínimo |
| Cifrado en reposo | Base de datos, respaldos y almacén de objetos |
| Segundo factor | Obligatorio para roles clínicos y administración |
| Vigencia de token | 15 minutos, renovable por refresco |
| Cierre de sesión por inactividad | 30 minutos en roles clínicos |
| Intentos de acceso fallidos | Bloqueo temporal progresivo |
| Registros de aplicación | Sin datos clínicos ni documentos de identidad |

## 8. Compatibilidad del cliente

| Concepto | Soporte |
| --- | --- |
| Navegadores | Las dos últimas versiones de Chrome, Edge, Firefox y Safari |
| Resolución mínima | 1366 × 768 |
| Tablet | Soportado en consulta de historia, odontograma y registro de atención |
| Móvil | Instalable como PWA. Solo agenda, consulta y cobro; no se registra atención |
| App nativa | **No se desarrolla.** Ver `docs/flujos-y-pantallas.md`, sección 9 |
| Sin conexión | Solo lectura de lo último consultado, con marca de antigüedad |

El odontograma exige precisión al seleccionar superficies. No se diseña para pantalla
de teléfono.

Los datos clínicos nunca se almacenan en el dispositivo. Un teléfono perdido no puede
convertirse en una fuga de datos de salud.

## 9. Mantenibilidad

| Métrica | Objetivo |
| --- | --- |
| Cobertura de pruebas en el dominio | ≥ 80% |
| Cobertura en módulos clínicos y de cobranza | ≥ 95% |
| Tiempo de la suite completa | < 10 minutos |
| Tiempo de despliegue | < 15 minutos |
| Reversión de despliegue | < 5 minutos |

Los módulos clínicos y de cobranza llevan el umbral más alto porque un error ahí es
un incumplimiento normativo o una pérdida de dinero del cliente, no un defecto
cosmético.

## 10. Lo que está fuera de alcance

Declarado explícitamente para que nadie lo asuma:

- Operación sin conexión.
- Aplicación móvil nativa.
- Multi-idioma.
- Alta disponibilidad con conmutación automática entre regiones.
- Integración con equipos de rayos X o escáneres intraorales.
- Visor 3D, CBCT y DICOM.
