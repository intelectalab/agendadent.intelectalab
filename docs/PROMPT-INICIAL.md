# Prompt inicial para la primera sesión de Claude Code

Copiar y pegar como primer mensaje, con el repositorio ya clonado y esta
documentación dentro.

---

```
Vas a arrancar el desarrollo de AgendaDent, un SaaS odontologico para el mercado
peruano. El dominio es agendadent.com.

Antes de escribir una sola línea de código, lee en este orden:

1. CLAUDE.md completo. Las veintidós invariantes de la sección 2 no se negocian.
2. docs/modelo-datos.md
3. docs/convenciones.md
4. docs/api.md

Después de leer, NO empieces a programar. Respóndeme primero con:

a) Un resumen en diez líneas de lo que entendiste que hace diferente a este
   proyecto frente a un CRUD de gestión de citas.

b) Las contradicciones, ambigüedades o vacíos que encuentres en la documentación.
   Quiero que la critiques, no que la aceptes. Si algo está mal especificado o es
   imposible de implementar como está escrito, dímelo ahora.

c) Las decisiones que necesitas que yo tome antes de que puedas avanzar, separando
   las que bloquean el inicio de las que pueden esperar.

d) Tu propuesta del orden en que construirías los primeros módulos, con el
   razonamiento. El backlog está priorizado en backlog-jira.csv pero no tiene fases:
   esa planificación es tuya.

Contexto que necesitas saber y que no está en los documentos:

- Desarrollamos con Claude Code. La documentación está escrita para que la leas tú
  en cada sesión, no solo para humanos.
- La empresa es GRUPO DE SOLUCIONES CREATIVAS. Los repositorios van en la
  organización de GitHub intelectalab.
- Ya tenemos un SaaS de facturación electrónica propio, GestorPro360, que emite
  directo a SUNAT. Este sistema lo consume, no reimplementa la emisión.
- El motor de base de datos todavía no está confirmado. El diccionario de datos usa
  tipos de PostgreSQL. Si vamos a MySQL, señálame qué campos hay que cambiar antes
  de la primera migración.

Estas cosas están bloqueadas y no debes resolverlas por tu cuenta. Si una tarea
depende de alguna, no elijas tú:

1. **El catálogo literal de hallazgos de la NTS 188.** No inventes códigos de
   catálogo normativo bajo ninguna circunstancia. Es el único bloqueo que detiene
   trabajo de verdad el día uno.
2. El tratamiento tributario exacto de cada concepto de la cartera odontológica.
3. El proveedor de firma digital, el de WhatsApp Business API y el de pasarela de
   pago. Impleméntalos detrás de una interfaz; no acoples a un proveedor concreto.
4. Los límites comerciales de cada plan: cuántas licencias completas,
   administrativas y temporales trae, y cuál es la cuota mensual del usuario
   temporal. Déjalos en configuración, nunca en el código.
5. El umbral de aviso cuando el avance clínico supera al financiero. Es
   configuración por empresa y la define el negocio.

Si una tarea depende de una de estas, impleméntala detrás de una interfaz que admita
ambas opciones, márcala en el código con el comentario DECISIÓN ABIERTA y repórtamelo.
```

---

## Por qué está escrito así

**No pide código en el primer mensaje.** Un agente que empieza a programar de
inmediato sobre documentación que no ha cuestionado construye rápido sobre
malentendidos.

**Pide crítica explícita.** El punto (b) existe porque esta documentación la escribió
alguien que no va a mantener el código. Lo que esté mal especificado conviene saberlo
en la primera hora, no en la tercera semana.

**Nombra los bloqueos al inicio.** Un agente útil intenta desatascarse solo. En este
proyecto, desatascarse solo en cualquiera de esos tres puntos significa inventar un
código de catálogo normativo o un criterio tributario, y eso no se detecta en una
revisión de código: se detecta en una fiscalización.

**Deja la planificación al agente, no al documento.** El backlog viene priorizado
pero sin fases, como se acordó.

---

## Para las sesiones siguientes

```
Lee CLAUDE.md antes de empezar.

Vamos a trabajar el ticket <CLAVE>: <resumen>.

Antes de implementar, dime qué invariantes de CLAUDE.md toca este ticket y cómo
piensas respetarlas. Si el ticket contradice alguna, no lo implementes: repórtalo.

Incluye en el mismo cambio las pruebas de aislamiento multiempresa e inmutabilidad
que correspondan, y actualiza docs/modelo-datos.md si tocas el esquema.
```
