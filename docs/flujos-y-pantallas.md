# Flujos y pantallas

AgendaDent · GRUPO DE SOLUCIONES CREATIVAS

Especificación funcional de la interfaz. El prototipo HTML navegable acompaña a este
documento y es la referencia visual; aquí está el comportamiento que el prototipo no
alcanza a mostrar.

---

## 1. Mapa de navegación

Barra lateral fija con los módulos. El contenido cambia en el área principal. La sede
activa se elige en la cabecera y afecta a todo lo que se ve.

```
Inicio (tablero del día)
Dashboard gerencial (solo admin y titular)
Agenda
Pacientes
  └ Ficha del paciente
      ├ Historia clínica
      │   └ Atención  →  Odontograma
      ├ Planes de tratamiento
      ├ Estado de cuenta
      └ Documentos
Caja
  ├ Cobros del día
  ├ Links de pago enviados
  ├ Apertura y cierre
  ├ Gastos
  └ Comprobantes
Conversaciones (bandeja del agente)
Inventario
  ├ Productos y lotes
  └ Movimientos
Captación
  ├ Controles programados
  ├ Campañas
  └ Formularios de admisión
Implantes
  ├ Por paciente
  └ Consulta por lote
Ortodoncia
  ├ Casos activos
  └ Ficha del caso (fases, controles, aparatología, galería)
Estética facial
  ├ Sesiones
  └ Trazabilidad de lotes
Laboratorio
  ├ Órdenes (tablero por estado)
  ├ Laboratorios y desempeño
  └ Liquidaciones
Esterilización
  ├ Ciclos
  ├ Paquetes y trazabilidad
  └ Controles biológicos
Reportes
  ├ Producción y cobranza
  ├ Margen por tratamiento
  └ Comparativo por sede
Configuración
  ├ Vencimientos regulatorios
  ├ Suscripción, licencias y cuotas
  ├ Aranceles y convenios
  ├ Insumos por procedimiento
  ├ Almacenes
  ├ Campos personalizables
  ├ Pasarelas de cobro
  ├ Alcance del agente
  ├ Sedes y sillones
  ├ Profesionales y reglas de comisión
  ├ Catálogo de servicios
  ├ Categorías de gasto
  ├ Usuarios y roles
  └ Auditoría
```

La barra lateral solo muestra los módulos para los que el usuario tiene permiso. Un
usuario de caja no ve Historia clínica; no basta con bloquear la ruta.

---

## 2. Flujos críticos

### 2.1 Admisión y primera atención

```
Recepción busca paciente por documento
  ├ Existe        → abre ficha
  └ No existe     → alta con validación RENIEC
                      ├ RENIEC responde → datos precargados, validado
                      └ RENIEC no responde → alta igual, validación encolada
Recepción agenda o registra llegada
Odontólogo abre la atención
  ├ Si no hay odontograma inicial → el sistema lo exige antes de continuar
  └ Registra anamnesis, examen, diagnóstico CIE-10, plan terapéutico
Odontólogo firma
  └ Desde aquí la atención es inalterable
```

Decisión de diseño: **el odontograma inicial se exige, no se sugiere.** Si falta, la
pantalla de atención lo abre primero. Es un requisito normativo y además es el dato
del que depende el presupuestador.

### 2.2 Presupuesto y aceptación

```
Desde el odontograma, el odontólogo marca hallazgos a tratar
  → El sistema propone procedimientos y precios de catálogo
  → Se arma el plan en borrador, editable
Se presenta al paciente (vista limpia, sin códigos internos)
Paciente acepta total o parcialmente
  → Se eligen los ítems aceptados
  → Se define el cronograma de cuotas
  → El sistema valida que las cuotas cuadren con el total aceptado
  → Los precios quedan congelados
Los ítems rechazados quedan registrados para el reporte de no aceptados
```

### 2.3 Sesión de tratamiento

```
Se abre la cita del día
  → Se registra la atención clínica
  → Se firma
  → Recién entonces se pueden marcar los ítems ejecutados en la sesión
```

El orden importa: **no hay sesión sin acto clínico firmado.** La interfaz debe hacer
evidente el orden, no permitir el atajo y luego rechazarlo.

### 2.4 Cobro y emisión

```
Caja abre el estado de cuenta del paciente
  → Registra el pago y lo aplica a cuotas
  → Si sobra, queda saldo a favor explícito
  → Pregunta si emite comprobante
      → Emisión asíncrona: la pantalla libera de inmediato
      → El comprobante aparece como "pendiente" y cambia solo
      → Si SUNAT rechaza, se muestra el mensaje literal junto al comprobante
```

La caja **nunca** muestra una rueda de espera por SUNAT.

---

## 3. Pantallas principales

### 3.1 Inicio — tablero del día

Lo que el dueño o el recepcionista necesitan ver al abrir el sistema:

- Citas de hoy por sillón, con estado.
- Pacientes en espera.
- Cobros del día frente a la meta.
- Cuotas que vencen hoy y vencidas.
- Alertas: lotes por vencer, comprobantes rechazados, validaciones RENIEC pendientes.

No es un tablero configurable. Son cinco bloques fijos.

### 3.2 Dashboard gerencial

Pantalla distinta del Inicio y con otro destinatario. El Inicio responde "qué pasa
hoy"; el dashboard responde "cómo va el negocio". Solo la ven `admin` y
`odontologo_titular`.

Lleva un selector de periodo y uno de sede arriba, en una sola fila. Todo lo demás
responde a esos dos filtros.

**Indicadores, con variación contra el periodo anterior:** producción, cobrado,
margen de tratamientos, mora acumulada. La variación es parte del indicador, no un
adorno: un número sin comparación no permite decidir nada.

**Producción y cobranza, doce meses.** Dos líneas, con la franja entre ambas
sombreada. Esa franja es la cartera que la clínica no está persiguiendo y es el
gráfico que el dueño mira primero.

**Facturación y margen por tratamiento.** Barras ordenadas por facturación, con el
margen de cada una como etiqueta. El valor está en que los dos órdenes no coinciden:
se ve de un golpe que el tercero que más factura es el que menos deja.

**Ocupación de sillones por día y franja.** Mapa de calor. Hace visibles las horas de
local pagadas sin producir, que es el costo fijo que nadie mira.

**Embudo del presupuesto.** Presentados, aceptados, ejecutados y cobrados, con la
caída entre etapas. La caída grande casi siempre está en la primera.

**Cobros por canal.** Barras apiladas de lo cobrado en mostrador contra lo cobrado
por link de pago. Hace visible cuánto de la cobranza ya no depende de que el paciente
venga al local.

**Ausentismo mensual**, con la marca del mes en que entró a operar el agente. Es el
único gráfico del tablero que mide el efecto de un módulo sobre la operación.

**Agente de WhatsApp**, con conversaciones atendidas, resueltas sin intervención,
citas agendadas y derivaciones, separando las derivadas por señal de dolor. El número
que importa no es cuántas resolvió: es cuántas citas se agendaron fuera del horario
de atención, porque esas son las que antes se perdían.

**Consumo de la cuenta:** licencias completas y temporales, sedes y almacenamiento
contra lo contratado, con aviso al 80 %. Saber que las sedes están al tope conviene
antes de la inauguración de la cuarta, no el día de la inauguración.

**Comparativo por sede** y un bloque final de asuntos que requieren decisión del
dueño, no del operador: un laboratorio con demasiados reprocesos, un cajero que
descuadra siempre, un caso de ortodoncia que se extendió sin cobrar, links de pago
vistos y no pagados.

#### Reglas del dashboard

- Ningún gráfico usa dos ejes verticales. Dos medidas de escala distinta son dos
  gráficos, o una medida con la otra como etiqueta.
- El color nunca es el único canal: toda serie lleva leyenda y las series principales
  llevan etiqueta directa. Los colores se validaron para daltonismo.
- Cada gráfico tiene su tabla de datos desplegable. Lo que está en el gráfico tiene
  que poder leerse como números.
- Los ejes de monto empiezan en cero. Recortar el eje para que una tendencia parezca
  más pronunciada es falsear el reporte.
- Si un dato está incompleto, el gráfico lo declara y no lo estima. Igual que el
  reporte de margen.

> No es configurable por el usuario en esta etapa. Un dashboard que cada clínica
> arma a su gusto es un dashboard que nadie termina de armar y que el soporte no
> puede explicar por teléfono.

### 3.3 Agenda

Vista semanal por sillón, con columna por sillón y filas por franja horaria. Cambio
a vista por profesional. Arrastrar para mover una cita; el sistema impide solapar en
el mismo sillón o profesional.

Estados con color: programada, confirmada, en atención, atendida, no asistió,
cancelada. El color no es el único indicador: cada estado lleva etiqueta de texto.

Un odontólogo asociado solo ve y mueve su propia agenda.

### 3.4 Historia clínica

Columna izquierda con la línea de tiempo de atenciones, de la más reciente a la más
antigua. Cada entrada muestra fecha, profesional, motivo y si está firmada.

Una atención firmada se abre en **modo lectura, sin controles de edición visibles**.
No se muestra un botón de editar que luego responda error. El único control es
"Corregir", que crea una atención nueva enlazada.

Las atenciones que corrigen a otra muestran el enlace a la original, y la original
muestra que fue corregida. Ninguna se oculta.

### 3.5 Odontograma

La pantalla más compleja del producto.

- Arcada superior e inferior, numeración FDI visible sobre cada pieza.
- Cada pieza con cinco superficies seleccionables: vestibular, palatina o lingual,
  mesial, distal, oclusal o incisal.
- Al seleccionar una superficie se abre el selector de hallazgos, que es una lista
  **cerrada** del catálogo NTS 188 con buscador. No hay campo de texto libre ahí.
- Los recuadros superior e inferior de cada pieza muestran hasta dos hallazgos, como
  establece la norma.
- Campos de especificaciones y observaciones, los únicos de texto libre.
- Selector de dentición: permanente, decidua o mixta. Cambia las piezas visibles.
- Marcar pieza supernumeraria.

Indicadores de estado, siempre visibles:

- **Si es el odontograma inicial:** aviso de que una vez firmado no podrá
  modificarse. El aviso aparece antes de firmar, no después.
- **Si ya existe inicial:** se está creando una evolución; se muestra de qué versión
  parte y qué cambió respecto de la anterior.
- Selector de versión para ver el inicial o cualquier intermedia, en modo lectura.

Desde el odontograma se marcan hallazgos para presupuestar, que alimentan el plan.

### 3.6 Plan de tratamiento

Dos vistas de los mismos datos:

- **Vista de trabajo:** tabla con pieza, procedimiento, precio, cantidad, sesiones
  previstas, profesional asignado y estado.
- **Vista de presentación al paciente:** limpia, sin códigos internos ni costos
  internos, con el total y las opciones de cronograma. Pensada para girar la pantalla
  o imprimir.

La aceptación abre el armado de cuotas, con validación visible de que la suma cuadra.

### 3.7 Caja y estado de cuenta

Estado de cuenta con plan, cuotas, pagos aplicados y saldo. El saldo se muestra como
resultado de un cálculo, con el desglose a la vista: **no es un número que alguien
pueda escribir.**

El registro de pago permite aplicar a varias cuotas en la misma operación. El
excedente se muestra como saldo a favor explícito, nunca se reparte en silencio.

### 3.8 Comprobantes

Lista con serie, número, tipo, estado, totales separados en gravado y exonerado, y
acceso a PDF y XML.

El estado se actualiza solo. Un comprobante rechazado muestra el código y el mensaje
de SUNAT tal cual, con la acción de corregir y reemitir.

### 3.9 Configuración de comisiones

Por profesional y procedimiento, con los dos modos coexistiendo y el selector de
devengue. La pantalla muestra un ejemplo calculado en vivo con un monto de prueba,
porque la diferencia entre devengar al ejecutar y al cobrar es la fuente de conflicto
más frecuente entre clínica y asociado.

---

## 4. Reglas transversales de interfaz

1. **Nunca mostrar un control que el permiso prohíbe.** Ocultar, no deshabilitar con
   mensaje de error posterior.
2. **Nunca mostrar un control que el estado prohíbe.** Si la atención está firmada,
   no hay botón de editar.
3. **Ninguna acción irreversible sin confirmación explícita** que nombre lo que va a
   pasar: firmar un acto, firmar el odontograma inicial, aceptar un plan, anular un
   comprobante.
4. **Los errores de servicios externos se muestran literales**, con su código, y con
   la acción siguiente disponible.
5. **Nada bloquea la pantalla esperando a un tercero.** Toda espera por un servicio
   externo es asíncrona y con estado visible.
6. **El color nunca es el único portador de información.** Todo estado lleva texto.
7. Las pantallas de información clínica sensible son diferenciadas, como exige la
   normativa de acceso.

---

## 5. Módulos de captación y cumplimiento operativo

### 5.1 Portal del paciente

Aplicación aparte, con su propia entrada. No es una sección del sistema de la
clínica: es otro producto que comparte base de datos.

Pantallas: acceso y activación de cuenta, mis citas, solicitar cita, mi cuenta con
saldo y cuotas, mis documentos, formularios pendientes, preferencias de contacto.

Reglas de interfaz:

- **Solicitar cita no reserva el sillón.** La pantalla lo dice con esas palabras:
  "Enviaremos tu solicitud y la clínica te confirmará". Prometer una reserva que
  luego no existe es peor que no tener el portal.
- El paciente elige franja preferida y profesional preferido, nunca un horario
  exacto del calendario interno.
- Cancelar tiene antelación mínima configurable por la clínica.
- No hay ninguna vista de historia clínica, odontograma ni diagnóstico.

Del lado de la clínica aparece una bandeja de **solicitudes pendientes** en la
agenda, con un control para confirmar o rechazar con motivo.

### 5.2 Recordatorios de control

Pantalla de controles programados, agrupados por fecha de vencimiento, con el
paciente, el procedimiento que lo originó y el canal. Acciones: avisar ahora,
agendar directamente, descartar con motivo.

El control se genera solo al firmar la atención. **Nadie lo crea a mano**, y la
interfaz no ofrece esa opción: si falta, lo que está mal es la regla del servicio.

La configuración de reglas vive en el catálogo de servicios: cada servicio dice a
cuántos meses toca control.

### 5.3 Campañas de reactivación

Armado por criterio: meses sin venir, tratamientos aceptados sin ejecutar,
tratamientos presentados y no aceptados, última profilaxis anterior a cierta fecha.

**La previsualización es obligatoria antes de enviar.** Muestra la lista completa de
destinatarios, y marca en gris los excluidos por preferencia de contacto con el
motivo visible. El botón de enviar no existe hasta haber previsualizado.

Resultados: enviados, fallidos, respondidos y —la métrica que importa— cuántos
agendaron.

### 5.4 Formularios de admisión

La clínica arma formularios por tipo de atención. El paciente los recibe al confirmar
la cita y los responde desde el portal.

En la pantalla de admisión, recepción ve si el formulario llegó respondido y puede
revisarlo antes de que el paciente pase. Las respuestas quedan vinculadas a la cita,
con la versión del formulario congelada.

### 5.5 Esterilización

El módulo que se proyecta en una fiscalización. Hay software regional que lleva la
bitácora, pero evidencia los controles con una foto adjunta; aquí el control es un
registro con periodicidad vigilada y el ciclo cerrado no se reescribe.

**Pantalla de ciclo:** se abre el ciclo eligiendo equipo y programa, se registra el
instrumental, y al cerrarlo se anotan resultado y controles. Al cerrar conforme, el
sistema genera los paquetes con su código y fecha de caducidad, listos para imprimir
la etiqueta.

Un ciclo cerrado se muestra en lectura, sin controles de edición, igual que una
atención firmada. El único control es anular con motivo.

**Pantalla de uso:** al registrar la atención, se escanea o teclea el código del
paquete. Un paquete vencido o descartado se rechaza con el motivo a la vista.

**Pantalla de trazabilidad:** desde una atención, qué paquetes se usaron, de qué
ciclo vienen, en qué equipo, quién fue responsable y qué controles tuvo ese ciclo.
Esa es la pantalla que se proyecta cuando llega una inspección.

**Alertas propias del módulo:** control biológico pendiente, paquetes próximos a
caducar, calibración de equipo por vencer.

### 5.6 Vencimientos regulatorios

Tablero con los documentos de la clínica y su estado: licencia de funcionamiento,
licencia IPEN de rayos X, calibración de autoclave, colegiaturas de los
profesionales, categorización ante RENIPRESS.

Cada uno con fecha de vencimiento, días de antelación de alerta y el escaneo
adjunto. Semáforo simple: vigente, por vencer, vencido.

No es un módulo complejo. Es una tabla con fechas y alertas, y resuelve un dolor que
hoy se maneja con memoria y sustos.

## 6. Módulos clínicos especializados y control económico

### 6.1 Ortodoncia

La pantalla del caso es el centro del módulo y tiene que responder cuatro cosas de un
vistazo: en qué fase va, cuántos controles lleva, qué aparatología tiene puesta y
cuánto debe.

**Cabecera del caso:** paciente, ortodoncista, tipo de aparatología, fase actual,
control número N de M estimados, y un indicador de cuotas vencidas. Ese indicador no
bloquea nada; está para que el profesional sepa antes de sentar al paciente.

**Línea de tiempo del caso:** las fases con su duración estimada y la real. Es la
pantalla que hace visible el atraso, que es el problema económico de la ortodoncia:
un caso de 18 meses que va por el 26 se pagó 18 veces.

**Registro del control mensual:** se abre desde la atención, no desde el caso. Arcos,
elásticos, procedimientos, adherencia, próximo control. Al firmar, programa el
siguiente control y, si hay deuda, lo advierte en pantalla.

**Mapa de aparatología:** las piezas con lo que tienen instalado. Un bracket
descementado se cierra con motivo y se instala uno nuevo; la pantalla muestra el
historial de recementados por pieza. Es el dato que hoy nadie puede responder.

**Galería del caso:** fotos agrupadas por etapa, inicial, progreso y final, en pares
comparables. Las imágenes van por ruta autenticada y cada visualización queda en la
auditoría.

> La extensión del caso es una acción explícita con motivo, no un cambio de fecha.
> Al extender, el sistema muestra el efecto en el plan de cuotas antes de confirmar.

### 6.2 Estética facial

**Registro de la sesión:** servicio, zona sobre un esquema facial clicable, insumos
con su lote, cantidad y unidad. El selector de lote muestra vencimiento y stock, y no
ofrece lotes vencidos.

El consentimiento es un paso previo obligatorio, no una casilla: la pantalla no
permite guardar la sesión sin el consentimiento firmado adjunto. Firma en papel
escaneada o firma digital del profesional, nunca firma electrónica del paciente.

**Comparador antes/después:** dos fotos de la misma vista, con un control deslizante.
Es la pantalla que vende el tratamiento al siguiente paciente, con autorización de uso
de imagen registrada por separado.

**Trazabilidad inversa del lote:** desde un lote, la lista de pacientes a los que se
les aplicó. Pantalla de uso infrecuente y valor alto: existe para el día en que haya
una alerta sanitaria.

### 6.3 Laboratorio dental

**Tablero de órdenes:** columnas por estado, de enviada a instalada. Lo primero que
se ve es el bloque de atrasadas, con los días de atraso y el paciente afectado.

**Ficha de la orden:** laboratorio, tipo de trabajo, piezas, especificaciones, color,
fechas prometida y real, costo. El historial de eventos abajo, en orden.

**Reenvío:** crea una orden encadenada con motivo. La orden original queda cerrada
como `reenviada` y las dos quedan vinculadas, para que el conteo de reprocesos por
laboratorio sea real.

**Ficha del laboratorio:** órdenes del periodo, costo acumulado, días de entrega
promedio real contra prometido, y porcentaje de reprocesos. Es la pantalla con la que
se negocia o se cambia de proveedor.

> La agenda consulta este módulo. Al citar la instalación de un trabajo cuya orden no
> está recibida, la agenda no deja agendar y muestra la fecha prometida. Esa sola
> interacción paga el módulo.

### 6.4 Gastos

**Registro de gasto:** categoría, proveedor, comprobante, montos, sede. El escaneo se
adjunta desde el teléfono, que es donde está la foto de la factura.

**Listado por periodo:** agrupado por categoría, con el total y el comparativo contra
el periodo anterior. Filtro por sede, porque el gasto imputado a la sede equivocada
arruina el reporte de rentabilidad por sede.

Los gastos de laboratorio se crean desde la liquidación del laboratorio, no a mano.
Así no se registran dos veces.

### 6.5 Apertura y cierre de caja

**Apertura:** monto inicial y confirmación. Hasta que no hay sesión abierta, la
pantalla de cobros está bloqueada con el aviso de qué falta.

**Cierre:** una línea por medio de pago. El sistema muestra lo que debería haber; el
cajero escribe lo que contó. La diferencia se calcula y, si existe, el motivo es
obligatorio.

El cierre acepta descuadre. Se imprime el comprobante de cierre con la diferencia
declarada y queda firmado por quien cerró.

> Una pantalla que no deja cerrar hasta que cuadre es una pantalla que produce cifras
> inventadas. El cajero va a forzar el número. Mejor que declare la diferencia.

**Historial de cierres:** por sede y por cajero, con las diferencias acumuladas. Es
el reporte que detecta el problema real, que nunca es un cierre descuadrado sino un
cajero que descuadra siempre.

### 6.6 Comisiones y liquidación

**Reglas de comisión:** tabla de reglas con su orden de resolución visible. Al crear
una regla, la pantalla muestra un ejemplo calculado con un tratamiento real para que
el dueño vea el efecto antes de guardar.

El selector de `base` es el control importante: bruto, neto de laboratorio, neto de
insumos o neto total. La pantalla muestra los cuatro montos del mismo ejemplo lado a
lado.

**Liquidación del periodo:** por profesional, el detalle de lo devengado con su
tratamiento, su paciente y su base de cálculo. Se cierra y queda inmutable; lo que
llegue después entra en la siguiente con nota.

### 6.7 Margen por tratamiento

El reporte que cierra el círculo. Por tratamiento ejecutado: precio cobrado, costo de
laboratorio, costo de insumos, comisión devengada y neto para la clínica.

Si falta el costo de laboratorio de una orden, la fila se marca como incompleta y el
reporte lo dice en la cabecera. No se estima.

> Este reporte es la respuesta a la pregunta que ningún software dental del mercado
> contesta hoy: cuál de los tratamientos que más vendo me deja menos.

---

## 7. Cobro remoto, licencias, almacenes y agente

### 7.1 Enviar un link de pago

Desde el estado de cuenta del paciente se marcan una o varias cuotas vencidas y se
genera un solo link. La pantalla muestra el texto exacto que va a ver el paciente
**antes de enviar**, porque ese texto sale de la clínica con su nombre.

El envío es por WhatsApp, correo o copiando el link. Tras enviarlo, el estado de la
solicitud se sigue en la misma pantalla: emitida, vista, pagada o vencida. Que el
paciente la haya abierto y no pagado es información de cobranza.

**La página que ve el paciente** lleva el nombre de la clínica, el monto, un concepto
genérico y el botón de pago. Nada más. Ni el diagnóstico, ni las piezas, ni el nombre
clínico del tratamiento.

> Es un link que circula por WhatsApp y se reenvía. Cualquier dato clínico ahí es una
> filtración, y bajo la Ley 29733 es dato sensible. Ver invariante 2.17.

Al confirmarse el pago, la cuota se aplica sola y el saldo del paciente se actualiza.
La comisión de la pasarela aparece como gasto, no como menor cobro: el paciente pagó
lo que pagó.

### 7.2 Licencias y cuotas

**Pantalla de suscripción:** plan vigente, licencias usadas contra contratadas,
almacenamiento consumido y las cuotas del periodo de cada usuario temporal.

**Asignar licencia:** al crear un usuario se elige tipo de licencia y rol por
separado, en dos controles distintos. La pantalla lo dice con todas sus letras: la
licencia define cuánto, el rol define qué.

**Aviso de cuota:** el usuario temporal ve su consumo en su propio encabezado. Al
llegar al 80 % aparece el aviso; al 100 %, no puede abrir una atención nueva, pero
**sí termina y firma la que tiene abierta**.

> Ninguna pantalla deja a un profesional con una atención a medio firmar por un
> límite comercial. Si eso pasa una sola vez, la clínica deja de confiar en el
> sistema para lo clínico, que es lo único que no se puede permitir.

### 7.3 Almacenes

El inventario se ve por almacén, no por sede: bodega central, gabinete de cada
sillón, esterilización. El selector de almacén está arriba y manda sobre toda la
pantalla.

**Transferencia:** origen, destino, producto, lote y cantidad, en una sola
operación. La pantalla muestra el disponible del origen y no deja pasarse.

El consumo de una atención descuenta del gabinete donde se atendió. Es la diferencia
entre un inventario que cuadra y uno que nadie revisa.

### 7.4 Campos personalizables

En configuración, una lista por ámbito: paciente, atención, caso de ortodoncia,
sesión estética. Cada campo con su etiqueta, tipo, si es obligatorio y su orden.

Los campos normados aparecen en la misma lista, **marcados y bloqueados**, para que
se vea que están y que no se tocan. Intentar crear uno con una clave reservada da
error con el nombre del campo normado que la ocupa.

En la ficha, los campos personalizados se muestran en un bloque aparte, después de la
estructura normada, con un encabezado que dice de qué clínica son.

### 7.5 Bandeja del agente

**Lista de conversaciones** con estado, último mensaje y si la atiende el agente o
una persona. Las derivadas van arriba, con el motivo.

**La conversación** muestra los mensajes y, intercaladas, las acciones que ejecutó el
agente: cita creada, saldo informado, link de pago enviado. Cada una enlaza a lo que
hizo.

**Tomar la conversación** la pasa a humano y el agente no vuelve a intervenir en esa
sesión. El botón está siempre visible, sin confirmación: quitarle el teclado al robot
tiene que ser inmediato.

**Configuración del alcance:** qué puede hacer el agente, horario de atención humana,
a quién deriva y el texto de derivación. Lo que **no** puede hacer no es
configurable y la pantalla lo muestra como una lista fija, no como casillas
desactivadas, para que nadie busque cómo activarlas.

> Una conversación con señal de dolor o urgencia se deriva de inmediato, se le avisa
> al paciente que una persona va a responder y se notifica a la clínica. El agente no
> clasifica la urgencia. Decidir qué tan grave es un dolor ya es orientar.

---

## 8. Implantes, endodoncia, aranceles y agenda

### 8.1 Ficha de implantes

**Listado por paciente** con pieza, marca, medidas, fecha y estado. El estado es lo
que se mira: osteointegrando, cargado, fallido o explantado.

**Registro de la colocación:** marca, sistema, diámetro, longitud, lote y torque de
inserción. El torque decide la conducta del mes siguiente, así que la pantalla lo
pide en el mismo momento que el resto, no después.

**Controles**, cada uno sobre su atención: estabilidad, sangrado perimplantario,
sondaje y la radiografía de control enlazada.

**Consulta por lote:** dado un lote, qué pacientes lo llevan puesto. Pantalla de uso
infrecuente y valor alto, igual que la de los inyectables.

**Pasaporte del implante:** un PDF por paciente con marca, sistema, medidas, lote,
fecha y profesional. Es lo que el paciente se lleva si cambia de clínica.

> Un implante es un dispositivo médico que queda dentro de una persona por décadas.
> El cuaderno donde hoy se anota la marca se pierde, y el siguiente odontólogo
> interviene a ciegas sobre una plataforma que no sabe cuál es.

### 8.2 Ficha de endodoncia

Diagnóstico pulpar y periapical de catálogo cerrado, y una tabla de conductos con
nombre, longitud de trabajo y referencia cuspídea.

**Los dos campos de la conductometría van juntos y los dos son obligatorios.** La
pantalla no deja guardar una longitud sin su punto de referencia.

Las pruebas de vitalidad se registran con su pieza de control, porque una respuesta
al frío solo significa algo comparada con un diente sano del mismo paciente.

### 8.3 Aranceles y convenios

**Listas de precios** por tipo: particular, convenio corporativo, EPS. Una sola
particular activa a la vez.

**Ficha del convenio:** empresa, RUC, lista asociada, vigencia. El paciente se
asocia al convenio desde su ficha, y desde ese momento sus presupuestos salen con
esa lista.

Al generar el presupuesto, cada línea muestra de qué lista salió el precio. Si el
usuario aplica un descuento por encima del tope de la lista, la pantalla lo rechaza
con el tope a la vista.

> Subir la lista de precios en enero no cambia lo que un paciente aceptó en
> noviembre. La pantalla de listas lo dice arriba, para que nadie piense que está
> actualizando la cartera.

### 8.4 Alternativas de presupuesto

Las alternativas se muestran **lado a lado**, con monto, número de sesiones y
duración estimada. El paciente no compara lo que no ve junto.

Al aceptar una, las otras pasan a descartadas con fecha y usuario. No se borran:
saber qué se le ofreció y qué eligió es parte del expediente, y es lo primero que se
revisa si después reclama.

### 8.5 Avance del plan

Dos barras, una encima de la otra: **ejecutado** y **pagado**. La diferencia entre
ambas, en soles, se muestra al costado.

Cuando el clínico supera al financiero por encima del umbral de la empresa, al
agendar la siguiente sesión aparece el aviso con el monto. Aparece; no bloquea.

> Negarle una sesión a un paciente con un tratamiento a medio hacer es una decisión
> de la clínica, no del software. La pantalla pone el número delante de quien
> decide y se calla.

### 8.6 Consumo de insumos al ejecutar

Al marcar un tratamiento como ejecutado, el sistema arma la lista de insumos del
procedimiento con sus cantidades y la presenta para confirmar. El profesional ajusta
lo que realmente usó y confirma.

Si el gabinete no tiene stock, la pantalla lo marca y deja confirmar igual eligiendo
otro almacén de origen. **El consumo real no se bloquea por un descuadre de
inventario**: lo que pasó, pasó, y el sistema registra la realidad.

### 8.7 Sala de espera y lista de espera

En recepción, la cita pasa por un estado intermedio al llegar el paciente. El
tablero muestra quién está esperando y hace cuánto, con el contador en vivo.

**Lista de espera:** pacientes que quieren adelantar. Al cancelarse una cita, la
agenda ofrece los candidatos cuya disponibilidad y profesional calzan con el hueco,
ordenados por prioridad y antigüedad.

> Es ocupación de sillón que hoy se pierde entera, porque la recepcionista no se
> acuerda de a quién llamar y no tiene dónde haberlo anotado.

---

## 9. Móvil y PWA

**Decisión tomada: aplicación web adaptable instalable como PWA. No hay app nativa.**

Una app nativa resolvería problemas que este producto no tiene. La distribución de un
SaaS B2B es venta directa, no búsqueda en tienda; el costo de dos bases de código
adicionales y el ciclo de revisión de tienda no compran nada a cambio.

### El segundo dispositivo real es la tablet

El odontólogo quiere el sistema en una tablet junto al sillón, para consultar la
historia y el odontograma mientras atiende. Eso lo resuelve la web adaptable con el
mismo código. El teléfono sirve para otra cosa, mucho más acotada.

### Alcance por dispositivo

| Función | Teléfono | Tablet | Escritorio |
| --- | --- | --- | --- |
| Agenda, consulta y confirmación de citas | Sí | Sí | Sí |
| Historia clínica en lectura | Sí | Sí | Sí |
| Estado de cuenta y saldo | Sí | Sí | Sí |
| Registro rápido de pago | Sí | Sí | Sí |
| Alertas y recordatorios | Sí | Sí | Sí |
| **Odontograma y periodontograma** | **No** | Sí | Sí |
| **Registro y firma de la atención** | **No** | Sí | Sí |
| Armado de plan de tratamiento | No | Sí | Sí |
| Caja y emisión de comprobantes | No | Parcial | Sí |
| Inventario, reportes y configuración | No | Parcial | Sí |

El odontograma exige precisión al seleccionar superficies. Forzarlo en pantalla de
teléfono produce errores de registro clínico, que es precisamente lo que el sistema
no puede permitir.

### Advertencia de diseño

**Este proyecto no es mobile-first.** Es una aplicación densa de escritorio con un
subconjunto móvil deliberado. Si el equipo diseña desde el teléfono hacia arriba,
simplificará pantallas que no deben simplificarse y habrá que rehacerlas.

### Especificación PWA

| Requisito | Detalle |
| --- | --- |
| Manifiesto | `name`, `short_name`, iconos 192 y 512 px (incluido `maskable`), `display: standalone`, `theme_color`, `background_color`, `lang: es-PE` |
| Instalación | Invitación a instalar solo tras la segunda sesión, nunca al primer ingreso |
| Service worker | Caché de la aplicación con estrategia *stale-while-revalidate*; los datos clínicos **nunca** se cachean |
| Sin conexión | Pantalla de estado con lo último consultado, en solo lectura, con marca de antigüedad visible. No se permite registrar nada sin conexión |
| Notificaciones push | Para recordatorios de cita y alertas de cobranza. Requiere PWA instalada en iOS |
| Cámara | Mediante `input type="file" capture`, no API de cámara. Suficiente para fotos clínicas |
| Actualización | Aviso en pantalla cuando hay versión nueva, con recarga a elección del usuario |
| Sesión | Cierre por inactividad a los 30 minutos también en móvil, sin excepción por comodidad |

**Qué no se cachea nunca:** historia clínica, odontogramas, datos de pacientes,
documentos firmados. Un teléfono perdido no puede ser una fuga de datos de salud.

### Cuándo se reevaluaría la app nativa

Tres casos, ninguno en el alcance actual: una aplicación para el paciente, que es
otro producto con otro público donde la tienda sí es canal; firma biométrica
presencial con tableta de firma; y operación sin conexión real.

## 10. Lo que el prototipo no resuelve

El prototipo HTML muestra navegación, estructura y comportamiento del odontograma con
datos simulados. Quedan fuera y deben definirse con diseño gráfico antes de la
implementación final:

- Identidad visual: marca, paleta, tipografía.
- Representación gráfica exacta de cada hallazgo del odontograma, que la NTS 188
  especifica (por ejemplo, el aparato ortodóntico fijo se dibuja como cuadrados con
  una cruz en su interior a nivel de los ápices). El prototipo usa marcas genéricas.
- Comportamiento responsive detallado en tablet.
- Estados de carga, vacío y error de cada pantalla.
