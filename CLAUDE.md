# CLAUDE.md — AgendaDent

Instrucciones para cualquier agente o persona que escriba código en este repositorio.
Léelo completo antes de tu primer cambio en cada sesión.

Producto: **AgendaDent** (agendadent.com), sistema de gestión e historia clínica
electrónica odontológica, multiempresa y en la nube, para clínicas y consultorios
dentales del Perú.
Empresa: GRUPO DE SOLUCIONES CREATIVAS. Organización de GitHub: `intelectalab`.

---

## 1. Lo que hace diferente a este proyecto

No es un CRUD de citas. Es un sistema sujeto a normativa sanitaria peruana. Buena
parte de lo que parecería una decisión de diseño libre está fijado por norma: la
NTS 188 para el odontograma y la NTS 139 para la historia clínica.

Si una tarea te pide hacer algo que contradice las invariantes de la sección 2,
**no la implementes: detente y reporta el conflicto.** Una invariante rota aquí no
es un bug de producto, es un incumplimiento legal del cliente.

---

## 2. Invariantes no negociables

Estas veintidós reglas no se relajan por conveniencia, por urgencia ni porque un ticket
lo pida. Si un ticket las contradice, el ticket está mal escrito.

### 2.1 Aislamiento multiempresa

- Toda tabla de negocio lleva `empresa_id`, no nulo, indexado.
- El filtro se aplica con un *global scope* obligatorio en el modelo base, no con
  `where` escritos consulta por consulta.
- Una consulta que llegue a la base de datos sin filtro de empresa debe **fallar**
  en los entornos de desarrollo y pruebas, no devolver filas.
- Nunca confíes en un `empresa_id` que venga del cliente. Se deriva siempre del
  usuario autenticado.

### 2.2 La historia clínica es inmutable

- Una `atencion` con `firmada_en` no nulo **no admite UPDATE ni DELETE**, ni desde
  la aplicación ni desde un *seeder*, ni desde un comando de mantenimiento.
- La restricción vive en la base de datos (trigger o regla), no solo en el modelo.
- Corregir un acto clínico firmado significa crear una atención nueva con
  `corrige_atencion_id` apuntando a la anterior. Ambas quedan visibles.
- Lo mismo aplica a `odontograma`, `hallazgo` y `receta` una vez firmados.

### 2.3 El odontograma inicial es inalterable

- Hay como máximo un `odontograma` con `tipo = 'inicial'` por historia clínica
  (índice único parcial).
- Nunca se modifica. Todo cambio posterior es un odontograma `tipo = 'evolucion'`
  ligado a la atención que lo originó.
- Base normativa: NTS 188-MINSA/DGIESP-2022.

### 2.4 Nomenclatura normada, no texto libre

- `pieza_fdi` se valida contra el catálogo FDI (sistema Dígito Dos / Binario).
  Cuadrantes 1–4 dentición permanente, 5–8 decidua.
- `codigo_hallazgo` se valida contra el catálogo cerrado derivado de NTS 188.
- El texto libre solo existe en los campos `especificaciones` y `observaciones`,
  que la propia norma contempla.
- Los catálogos son **datos de referencia versionados en tablas**, nunca constantes
  en código ni *enums* de PHP. La NTS 188 ya reemplazó a la NTS 150 y volverá a cambiar.

### 2.5 Firma digital sobre el acto, no sobre el PDF

- Se firma una representación canónica y estable del acto clínico.
- Se almacenan firma, certificado y sello de tiempo.
- No asumas que la clave privada está en el servidor. El diseño debe soportar firma
  en el cliente con el certificado del profesional.
- **Prohibido por norma:** usar firma electrónica del paciente para el consentimiento
  informado. Esta regla se codifica, no se deja a la interfaz.

### 2.6 Conservación 20 años

- Nada que forme parte de la historia clínica se borra físicamente mientras corra el
  plazo de 20 años desde la última atención (NTS 139-MINSA/2018).
- Una solicitud de eliminación bajo Ley 29733 se resuelve anonimizando datos de
  contacto, nunca borrando el registro clínico.
- Todo documento firmado reserva campos de sello de tiempo y cadena de verificación.

### 2.7 Saldos derivados, nunca almacenados

- El saldo de un plan de tratamiento, de una cuota o de un paciente se **calcula**.
- No existe columna `saldo` editable. Si el rendimiento lo exige, se usa una vista
  materializada o una columna de solo lectura recalculada por la propia base de datos.

### 2.8 Impuestos configurables

- El tipo de afectación de IGV es un atributo del catálogo de servicios y productos.
- **Nunca** una constante, un `if` por categoría ni una tasa escrita en código.
- Un comprobante puede llevar líneas exoneradas y gravadas a la vez, con totales
  separados. Esto debe funcionar desde el primer día.

### 2.9 Los servicios del Estado no son dependencias duras

- RENIEC, DIGEMID, CPMS y SUNAT se consumen detrás de una interfaz propia con
  contrato estable y respuesta simulada en desarrollo.
- La caída de cualquiera de ellos **no impide** registrar una atención ni cerrar caja.
  Se degrada con elegancia y se reintenta.

### 2.10 El portal del paciente es otro dominio de autenticación

- El paciente **no** es un registro de `usuario`. Vive en `usuario_paciente`, con su
  propio flujo de acceso y su propio prefijo de rutas (`/api/v1/portal`).
- Un token de paciente no sirve en ninguna ruta clínica ni administrativa. Un token
  de personal no sirve en el portal. No hay roles compartidos entre ambos mundos.
- El portal expone **solo** citas, cuenta, documentos y formularios del propio
  paciente. Nunca historia clínica, odontograma, diagnósticos, notas del profesional
  ni precios internos.
- Una solicitud de cita del paciente **no ocupa el sillón**: queda pendiente hasta
  que la clínica la confirma.

### 2.11 Nada sale sin consentimiento de contacto

- Todo envío a un paciente —recordatorio, control, campaña, cobranza— consulta
  `preferencia_contacto` antes de salir.
- Un paciente que revocó el consentimiento no recibe el mensaje aunque entre en el
  criterio. La previsualización de campaña lo muestra como excluido.
- Todo envío queda registrado en `mensaje_enviado`, cualquiera sea su origen.

### 2.12 Los ciclos de esterilización son append-only

- Un `ciclo_esterilizacion` cerrado no se edita. La corrección es anularlo con motivo
  y repetirlo.
- Un ciclo con resultado `no_conforme` genera paquetes en estado `descartado`, que no
  pueden usarse.
- La cadena paciente → atención → paquete → ciclo → equipo → responsable debe poder
  recorrerse completa. Es lo que se muestra en una fiscalización.

### 2.13 Auditoría de acceso clínico

- Todo acceso a historia clínica se registra: quién, cuándo, qué paciente, desde
  dónde, con qué autorización.
- La tabla de auditoría es *append-only* y está fuera del alcance de borrado de la
  aplicación.

### 2.14 El control de ortodoncia es un acto clínico

- Un `control_ortodoncia` **siempre** cuelga de una `atencion`. No existe una bitácora
  de ortodoncia paralela a la historia clínica.
- Por lo tanto hereda la inmutabilidad de la invariante 2.2: control firmado, control
  cerrado. La corrección es una nota de enmienda, no un `update`.
- La tentación de construir un registro ligero de ortodoncia "para que el
  ortodoncista no tenga que firmar cada mes" es exactamente lo que esta regla prohíbe.
  Son dos años de actos clínicos sin trazabilidad.
- El caso de ortodoncia tampoco altera el odontograma inicial. Los cambios de posición
  se registran en el seguimiento del caso y en `registro_imagen`, nunca sobre la
  invariante 2.3.

### 2.15 Todo movimiento de caja exige una sesión abierta

- Un `pago` en efectivo no se registra si la sede no tiene una `sesion_caja` en estado
  `abierta`. La validación es de base de datos, no solo de formulario.
- Una sola sesión abierta por sede a la vez.
- Una sesión cerrada no acepta movimientos nuevos ni modificaciones. Lo que llegó
  después pertenece a la sesión siguiente.
- El arqueo puede cerrar descuadrado. Lo que no puede es cerrar sin motivo escrito
  cuando hay diferencia. Un cierre que obliga a cuadrar produce cifras falsas.

### 2.16 Un insumo inyectable no se registra sin lote

- `sesion_estetica_insumo.lote_id` no admite null y el lote debe pertenecer a la misma
  empresa y tener stock.
- Registrar la sesión descuenta el stock en el mismo movimiento transaccional. No hay
  sesión registrada sin salida de inventario.
- Un lote vencido no se puede seleccionar. El sistema lo bloquea, no lo advierte.
- Esto vale para la trazabilidad sanitaria: ante un reporte de reacción adversa a un
  lote, la lista de pacientes expuestos debe salir de una consulta.

### 2.17 Un link de pago no expone datos clínicos

- El token de `solicitud_pago` da acceso a una página pública. Esa página muestra el
  nombre de la clínica, el monto, un concepto genérico y nada más.
- **Nunca** el diagnóstico, las piezas tratadas, el tratamiento por nombre clínico ni
  el historial del paciente. `concepto` es texto genérico tipo "Tratamiento
  odontológico" o "Cuota 3 de 8".
- El token es impredecible, de un solo propósito y vence. Un link vencido o pagado no
  vuelve a mostrar nada.
- El webhook de la pasarela es idempotente por `pasarela_referencia`: una entrega
  duplicada no genera un segundo `pago`.
- El `pago.monto` es lo que pagó el paciente. La comisión de la pasarela es un gasto
  de la clínica y nunca se netea contra el saldo del paciente (ver invariante 2.7).

### 2.18 La licencia no es un permiso

- `usuario.tipo_licencia` controla **cuánto** puede hacer un usuario en el mes. El
  rol controla **qué** puede hacer. Son dos ejes independientes y no se mezclan.
- Un profesional con licencia `temporal` tiene exactamente los mismos permisos
  clínicos que uno `completa`. Confundir los dos ejes termina dando acceso clínico a
  quien no debe, o negándoselo a quien sí.
- **Agotar la cuota nunca interrumpe un acto clínico en curso.** Se impide abrir uno
  nuevo y se avisa al administrador. Un límite comercial no deja una atención a
  medio firmar.
- Ninguna restricción de licencia bloquea el acceso de lectura a la historia clínica
  de un paciente ya atendido. La retención a 20 años es una obligación legal y no
  depende del estado comercial de la cuenta.

### 2.19 Los campos personalizables se agregan, no reemplazan

- `motivo_consulta`, `anamnesis`, `examen_estomatologico`, `diagnostico_cie10` y
  `plan_terapeutico` no se pueden desactivar, ocultar ni renombrar desde
  configuración.
- Un campo personalizado no es un campo clínico normado: no entra en la exportación
  normativa ni sustituye ningún campo de la NTS 139.
- El valor de un campo personalizado hereda la inmutabilidad de la entidad que
  acompaña. Si la atención está firmada, su valor tampoco se edita.
- Desactivar un campo lo oculta de la captura; nunca borra los valores ya
  registrados.

### 2.20 El agente conversacional no da información clínica

- El agente agenda, reprograma, cancela, confirma, informa saldo, envía un link de
  pago y deriva. Nada más.
- **No responde sobre síntomas, diagnóstico, medicación, resultados ni conveniencia
  de un tratamiento.** Esta restricción no es configurable por el cliente: no existe
  una casilla para activarla.
- El agente **no accede a la historia clínica**. Su credencial tiene alcance
  restringido a agenda, contacto y estado de cuenta. No es un usuario con permisos
  clínicos y un error de configuración no puede convertirlo en uno.
- Ante cualquier señal de dolor, sangrado, trauma o urgencia, deriva de inmediato a
  un humano y notifica a la clínica. **No clasifica la urgencia**: clasificar es
  orientar.
- Toda acción del agente queda identificada como tal en la auditoría. Una cita creada
  por el agente se distingue de una creada por recepción.

> Las invariantes 2.20 y 2.16 son las dos que mantienen el producto fuera de la
> definición legal de dispositivo médico. Un agente que opina sobre un síntoma
> convierte al software en dispositivo médico y a la clínica en responsable de un
> consejo que ningún profesional dio.

### 2.21 La simbología del odontograma es normada

- Rojo para hallazgo o patología, azul para tratamiento ejecutado, gris para estado
  de la pieza. Viene con el catálogo de la NTS 188, no se configura por empresa.
- No existe una pantalla donde el cliente elija otros colores, ni un tema que los
  altere. Un auditor que abre el odontograma lee rojo como pendiente y azul como
  hecho, y eso tiene que valer en cualquier instalación.
- El modo oscuro ajusta el fondo, nunca el significado del color del hallazgo.

### 2.22 El precio aceptado no cambia

- Un `plan_item` de un plan aceptado conserva el `precio_unitario` con el que el
  paciente aceptó y el `lista_precio_id` que lo originó.
- Actualizar una lista de precios **nunca** reescribe planes ya aceptados. Afecta
  solo a presupuestos en borrador y a los que se generen después.
- Lo mismo aplica al convenio: si el paciente cambia de convenio, los planes ya
  aceptados mantienen su precio.
- Cambiar el precio de un ítem aceptado exige una nueva versión del plan, con nueva
  aceptación del paciente. No hay `UPDATE` de precio sobre un plan aceptado.

> Es la misma lógica que los saldos derivados de la invariante 2.7: lo que el
> paciente aceptó es un hecho con fecha, no un valor que se recalcula.

---

## 3. Stack y estructura

| Capa | Tecnología |
| --- | --- |
| API | Laravel (PHP), REST, JSON |
| Cliente | React, SPA |
| Base de datos | Relacional, aislamiento por columna `tenant_id` / `empresa_id` |
| Almacenamiento | S3-compatible (imágenes clínicas, PDF y XML firmados) |
| Infraestructura | VPS (no AWS en el arranque) |
| Colas | Para emisión de comprobantes y notificaciones |
| Repositorio | GitHub, organización `intelectalab` |
| Backlog | Jira |

El idioma del producto es **español únicamente**. No se implementa sistema de
idiomas ni se preparan cadenas para traducción.

```
app/
  Domain/<Contexto>/         Modelos, acciones y reglas de negocio
  Http/Controllers/Api/      Controladores delgados
  Integrations/              RENIEC, DIGEMID, CPMS, SUNAT, firma digital
  Support/Tenancy/           Scope global de empresa
database/
  migrations/
  seeders/catalogos/         NTS 188, FDI, CIE-10, CPMS
docs/
  modelo-datos.md            Diccionario de datos
  api.md                     Contratos REST
  convenciones.md            Estándares de desarrollo
tests/
  Feature/Tenancy/           Suite de aislamiento, obligatoria
  Feature/Inmutabilidad/     Pruebas de actos firmados
```

---

## 4. Cómo trabajar en este repositorio

1. **Antes de escribir código**, localiza la entidad en `docs/modelo-datos.md`. Si el
   ticket pide un campo que no está ahí, el diccionario se actualiza en el mismo
   *pull request*.
2. **Una rama por ticket**, nombrada `tipo/CLAVE-descripcion-corta`
   (`feat/ODO-14-odontograma-inicial`).
3. **Migraciones**: una por cambio, reversible, sin datos de negocio dentro. Los
   catálogos van en *seeders*, no en migraciones.
4. **Pruebas obligatorias en cada PR que toque datos**: aislamiento multiempresa e
   inmutabilidad. Un PR sin ellas no se aprueba.
5. **No agregues dependencias** sin justificarlo en la descripción del PR.
6. Los mensajes de *commit* y la descripción del PR van en español.

### Comandos

```bash
composer install && npm install
php artisan migrate --seed        # incluye catálogos normativos
php artisan test                  # suite completa
php artisan test --group=tenancy  # aislamiento multiempresa
npm run dev                       # cliente en desarrollo
./vendor/bin/pint                 # formato PHP
```

---

## 5. Cuando tengas dudas

Este proyecto tiene decisiones abiertas. Las que afectan al código:

- Dónde vive la clave privada de firma.
- Si existe una entidad de paciente global desduplicada entre clínicas.
- El tratamiento tributario exacto de cada concepto de la cartera.
- El motor de base de datos. El diccionario de datos usa tipos de PostgreSQL.

**Si tu tarea depende de una de ellas, no elijas por tu cuenta.** Implementa detrás
de una interfaz que admita ambas opciones, deja la decisión documentada en el código
con un comentario `// DECISIÓN ABIERTA:` y repórtalo.

No inventes códigos de catálogo normativo, números de norma, plazos legales ni
tasas tributarias. Si un dato normativo no está en `docs/`, pídelo.
