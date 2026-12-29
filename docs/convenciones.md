# Convenciones de desarrollo

AgendaDent · GRUPO DE SOLUCIONES CREATIVAS

Las reglas que no se negocian están en `CLAUDE.md`. Este documento cubre el cómo:
código, ramas, entornos, pruebas y permisos.

---

## 1. Idioma y nomenclatura

- El producto es **solo en español**. No hay sistema de idiomas ni archivos de
  traducción.
- **Dominio en español**: tablas, columnas, modelos, rutas y campos JSON
  (`paciente`, `historia_clinica`, `firmada_en`).
- **Infraestructura en inglés**: nombres de patrones y utilidades técnicas
  (`Repository`, `Middleware`, `JobDispatcher`).
- Tablas en singular (`paciente`, no `pacientes`). Columnas en `snake_case`.
  Clases en `PascalCase`. Métodos y variables en `camelCase`.
- Fechas y marcas de tiempo terminan en `_en` (`firmada_en`, `aceptado_en`).
  Booleanos empiezan por `es_` o `tiene_` (`es_asociado`).

---

## 2. Organización del código

Controladores delgados. La lógica vive en clases de acción de un solo propósito,
dentro de `app/Domain/<Contexto>/`.

```
app/Domain/Odontograma/
  Acciones/CrearOdontogramaInicial.php
  Acciones/RegistrarEvolucion.php
  Modelos/Odontograma.php
  Modelos/Hallazgo.php
  Reglas/PiezaFdiValida.php
```

Reglas:

- Una acción hace una cosa y devuelve un resultado, no una respuesta HTTP.
- Validación en *Form Requests*, nunca dentro del controlador.
- Las consultas complejas van en clases de consulta, no en el modelo.
- Nada de lógica de negocio en *observers*. Los *observers* solo disparan eventos.
- Sin *facades* dentro del dominio: las dependencias se inyectan.

---

## 3. Base de datos

- Una migración por cambio, reversible.
- **Sin datos de negocio en migraciones.** Los catálogos normativos van en
  *seeders* bajo `database/seeders/catalogos/`, versionados.
- Claves foráneas siempre declaradas, con `restrict` por defecto.
  `cascade` solo donde el hijo no tiene sentido sin el padre y no es clínico.
- Índice en toda columna por la que se filtra. `empresa_id` entra en el índice
  compuesto, en primera posición.
- Las restricciones de inmutabilidad (invariantes 2.2 y 2.3 de `CLAUDE.md`) se
  implementan con *triggers* en la base de datos, no solo en el modelo. Una
  restricción que vive únicamente en PHP no protege contra un comando de consola.

---

## 4. Pruebas

| Tipo | Cuándo es obligatorio |
| --- | --- |
| Aislamiento multiempresa | Todo PR que agregue un modelo o un endpoint |
| Inmutabilidad | Todo PR que toque entidades clínicas |
| Caso de uso completo | Toda historia de usuario del backlog |
| Integración simulada | Todo consumo de RENIEC, DIGEMID, CPMS o SUNAT |

La suite `--group=tenancy` intenta acceder a datos de otra empresa por cada vía
disponible: endpoint directo, manipulación de identificadores en la URL, búsqueda,
exportación y reporte. Si alguna devuelve datos, el *build* falla.

No se escriben pruebas contra servicios reales del Estado. Se usan respuestas
simuladas con los códigos de error documentados, incluidos los de rechazo.

---

## 5. Ramas, commits y entornos

### Ramas

`tipo/CLAVE-descripcion-corta`, donde tipo es `feat`, `fix`, `refactor`, `docs`,
`test` o `chore`. Ejemplo: `feat/ODO-14-odontograma-inicial`.

Rama base: `develop`. `main` solo recibe versiones liberadas.

### Commits

En español, imperativo, con la clave del ticket:

```
ODO-14: registrar odontograma inicial con bloqueo de edición
```

### Pull requests

Descripción en español con: qué resuelve, qué invariantes toca, qué pruebas se
agregaron y qué quedó fuera. Un PR que toca el esquema actualiza
`docs/modelo-datos.md` en el mismo PR.

### Entornos

| Entorno | Propósito | Datos |
| --- | --- | --- |
| `local` | Desarrollo | Semillas, integraciones simuladas |
| `pruebas` | QA y demostraciones comerciales | Datos ficticios, SUNAT beta |
| `produccion` | Clientes | Reales |

El ambiente de pruebas no es opcional. Además de QA, es donde se hacen las demos
comerciales: nunca se demuestra sobre datos de un cliente real.

### Integración continua

En cada PR: formato (`pint`), análisis estático, suite completa, suite de
aislamiento. Ningún PR se fusiona con la suite en rojo.

---

## 6. Matriz de roles y permisos

Perfiles base. Cada empresa puede crear roles propios combinando permisos, pero
**ningún rol puede combinar caja y acceso clínico** salvo `odontologo_titular`.

| Permiso | Admin | Odontólogo titular | Odontólogo asociado | Asistente | Recepción / caja | Contador |
| --- | --- | --- | --- | --- | --- | --- |
| Ver agenda | Sí | Sí | Propia | Sí | Sí | No |
| Crear y mover citas | Sí | Sí | Propia | Sí | Sí | No |
| Ver historia clínica | No | Sí | De sus pacientes | Lectura | **No** | No |
| Registrar atención | No | Sí | Sí | No | No | No |
| Firmar acto clínico | No | Sí | Sí | No | No | No |
| Crear odontograma inicial | No | Sí | Sí | No | No | No |
| Emitir receta | No | Sí | Sí | No | No | No |
| Crear plan de tratamiento | No | Sí | Sí | No | Sí | No |
| Aceptar plan y generar cuotas | Sí | Sí | No | No | Sí | No |
| Registrar pagos | Sí | No | No | No | Sí | No |
| Emitir comprobante | Sí | No | No | No | Sí | No |
| Anular comprobante | Sí | No | No | No | No | No |
| Ver liquidación de comisiones | Sí | Sí | Propia | No | No | Sí |
| Configurar comisiones | Sí | No | No | No | No | No |
| Gestionar inventario | Sí | No | No | Sí | No | No |
| Ver reportes de producción | Sí | Sí | Propia | No | No | Sí |
| Exportar datos | Sí | No | No | No | No | Sí |
| Gestionar usuarios y roles | Sí | No | No | No | No | No |
| Ver auditoría de accesos | Sí | No | No | No | No | No |
| Ver casos de ortodoncia | No | Sí | De sus pacientes | Lectura | Agenda y deuda | No |
| Registrar control de ortodoncia | No | Sí | Sí | No | No | No |
| Registrar sesión de estética facial | No | Sí | Sí | No | No | No |
| Ver trazabilidad de lotes aplicados | No | Sí | Sí | Sí | No | No |
| Crear órdenes de laboratorio | Sí | Sí | Sí | Sí | Sí | No |
| Registrar costo de laboratorio | Sí | Sí | No | No | Sí | No |
| Liquidar laboratorio | Sí | No | No | No | No | Sí |
| Registrar gastos | Sí | Sí | No | No | Sí | No |
| Ver gastos y margen | Sí | Sí | **No** | No | No | Sí |
| Ver el dashboard gerencial | Sí | Sí | No | No | No | No |
| Generar y enviar links de pago | Sí | Sí | No | No | Sí | No |
| Configurar pasarelas de cobro | Sí | No | No | No | No | No |
| Asignar licencias y ver consumo | Sí | Sí | No | No | No | No |
| Transferir stock entre almacenes | Sí | Sí | No | Sí | Sí | No |
| Definir campos personalizables | Sí | Sí | No | No | No | No |
| Atender la bandeja del agente | Sí | Sí | No | No | Sí | No |
| Configurar el alcance del agente | Sí | Sí | No | No | No | No |
| Registrar colocación de implante | No | Sí | Sí | No | No | No |
| Consultar implantes por lote | No | Sí | Sí | Sí | No | No |
| Registrar endodoncia y conductometría | No | Sí | Sí | No | No | No |
| Administrar listas de precios y convenios | Sí | Sí | No | No | No | No |
| Aplicar descuento dentro del tope | Sí | Sí | No | No | Sí | No |
| Crear alternativas de presupuesto | No | Sí | Sí | Sí | Sí | No |
| Confirmar consumo de insumos | No | Sí | Sí | Sí | No | No |
| Marcar llegada y pasar a sillón | Sí | Sí | No | Sí | Sí | No |
| Administrar la lista de espera | Sí | Sí | No | Sí | Sí | No |
| Abrir y cerrar caja | Sí | No | No | No | Sí | No |
| Ver historial de cierres y descuadres | Sí | Sí | No | No | Propia | Sí |

Notas:

- El rol `admin` **no accede a contenido clínico**. Es administración del sistema.
  Separar ambos accesos es un requisito de confidencialidad, no una preferencia.
- "Propia" significa limitado a los registros donde el usuario es el profesional
  asignado.
- Todo acceso a historia clínica genera registro en `auditoria_acceso`, incluido el
  de solo lectura.
- Segundo factor obligatorio para todo rol con acceso clínico y para `admin`.
- El odontólogo asociado **no ve gastos ni margen**. Ve su propia liquidación con la
  base de cálculo aplicada, que es lo que necesita para verificar su pago, pero no la
  estructura de costos de la clínica.
- Recepción ve del caso de ortodoncia solo lo que necesita para agendar y cobrar:
  próximo control y deuda. No ve el registro clínico del caso.

---

## 7. Manejo de datos personales

- Los campos de contacto del paciente son anonimizables. El registro clínico no.
- Las exportaciones de datos clínicos quedan registradas en auditoría con el usuario
  que las solicitó.
- Los registros de aplicación nunca contienen datos clínicos ni documentos de
  identidad. Se registra el identificador interno, no el DNI.
- Los respaldos se cifran. Un respaldo que no se ha restaurado en una prueba no
  cuenta como respaldo.
