# AgendaDent · versión 1

Sistema de gestión e historia clínica electrónica odontológica, multiempresa, para
clínicas del Perú. GRUPO DE SOLUCIONES CREATIVAS · organización `intelectalab`.

**Antes de tocar código, lee `CLAUDE.md` completo.** La documentación de traspaso
está en `docs/`.

## Módulos

| Módulo | Qué hace | Reglas que se cumplen en la base de datos |
| --- | --- | --- |
| Acceso | Inicio de sesión, seis perfiles, contraseña temporal, segundo factor (TOTP) | Correo único; secreto cifrado |
| Usuarios | El administrador crea usuarios, asigna roles y datos del profesional, restablece claves | Nadie combina caja y clínica salvo el titular |
| Agenda | Día por sillón, citas, reprogramación, estados, sala de espera, tiempo de espera | Sin cruces por sillón ni por profesional (restricción de exclusión) |
| Pacientes | Registro con RENIEC simulado, ficha administrativa, estado de cuenta, próximas citas | Aislamiento por empresa |
| Historia clínica | Atenciones en borrador, firma, corrección como atención nueva, vínculo con la cita | Atención firmada inmutable (trigger) |
| Consentimientos | Textos versionados, impresión con datos del paciente, registro del documento firmado a mano | Sin firma electrónica del paciente; documento inmutable con huella |
| Recetas | Medicamentos con dosis, frecuencia y duración; firma e impresión | Receta firmada inmutable (trigger) |
| Odontograma | Carta FDI con cinco superficies por pieza, dentición permanente, decidua o mixta, evoluciones con cambios respecto de la versión anterior | Odontograma firmado inmutable (trigger); un solo inicial por historia; catálogo cerrado |
| Auditoría | Registro de cada acceso a la historia clínica | Tabla de solo inserción |
| Servicios | Catálogo con precio de lista y afectación al IGV elegida por la clínica | Sin tasa ni afectación en código (2.8) |
| Planes de tratamiento | Presupuesto por pieza, aceptación total o parcial, cuotas | Precio congelado al aceptar (trigger) |
| Cobros | Pagos aplicados a cuotas por antigüedad, constancia imprimible | Saldo derivado; pago inmutable; sin aplicar de más |
| Caja | Apertura, movimientos, cierre ciego con arqueo por medio, historial de descuadres | Una caja abierta por sede; efectivo exige caja abierta; caja cerrada inmutable |
| Inicio | Resumen del día según el rol | — |
| Reportes | Cobranza por día y medio, por cobrar y vencido, procedimientos aceptados, atenciones, asistencia, exportación CSV | Solo cifras, sin contenido clínico |
| Dashboard | Indicadores del mes contra el anterior, producción vs. cobranza de 12 meses, ocupación de sillones, embudo de presupuestos, cobranza esperada por semana y asuntos que piden decisión | Solo cifras; solo administrador y titular |
| Recordatorios de control | El control nace solo al firmar la atención, según la regla del procedimiento principal; aviso por WhatsApp, agendar y descartar con motivo | No existe control sin atención firmada; no se borra; se respeta la preferencia de contacto (Ley 29733) |
| Gastos | Registro con comprobante y documento adjunto, egresos desde caja, por pagar, comparación mensual por categoría | Total = subtotal + IGV; egreso en efectivo solo con caja abierta |
| Inventario | Productos, lotes con vencimiento, ingresos, ajustes y mermas con motivo, insumos usados en cada atención (primero lo que vence antes) | Stock solo cambia por movimientos; movimientos de solo inserción; nunca negativo |
| Recuperar contraseña | Enlace por correo válido 60 minutos | Token guardado como hash, de un solo uso |
| Copias de seguridad | `php artisan agendadent:respaldo` diario a las 02:30, guarda 14 días | — |
| Suscripción | `php artisan agendadent:suscripcion <RUC> <plan> --completas=N --temporales=N --cuota-citas=N ...` carga lo contratado; lo que no se indica queda sin tope | — |
| Periodontograma | Sondaje de seis sitios por pieza, recesión, sangrado, placa, movilidad y furca; índices y comparación con el anterior | Queda fijo al firmar la atención (trigger) |
| Endodoncia | Pruebas de vitalidad, diagnóstico pulpar y periapical, conductometría por conducto | Longitud de trabajo con referencia obligatoria; fijo al firmar |
| Implantes | Marca, medidas, lote, torque y estabilidad; controles, fallas con motivo, pasaporte imprimible y búsqueda inversa por lote | Lote obligatorio; tras firmar solo cambia el ciclo de vida; no se borra |
| Estética facial | Sesiones con zona, unidades e inyectable por lote; descuenta inventario | Exige consentimiento de la misma atención; insumos de solo inserción |
| Ortodoncia | Casos con fases, controles numerados, arcos, aparatología, recementados, extensiones con motivo e imágenes privadas | Un caso abierto por paciente; fin solo se mueve con extensión registrada; aparato solo se retira |
| Laboratorio dental | Órdenes con correlativo, estados con historial, reenvíos ligados, costo a gastos, cita de instalación e indicadores por laboratorio (reprocesos, atrasos, por liquidar) | La cita de instalación solo se agenda con el trabajo recibido (trigger); historial de solo inserción |
| Esterilización | Autoclaves con calibraciones y reparaciones, ciclos con controles, paquetes con código de etiqueta, uso en la atención, documentos que vencen y trazabilidad para fiscalización | Ciclo cerrado solo se anula con motivo; ciclo no conforme genera paquetes descartados; paquete caducado o usado no se reutiliza |
| Comisiones y margen | Tratamientos marcados como hechos, reglas por profesional y procedimiento (sobre bruto o descontando laboratorio e insumos), al ejecutar o a medida que el paciente paga, liquidaciones imprimibles y margen por profesional y procedimiento | La regla más específica gana; lo liquidado no se repite; una liquidación solo se paga o se anula |
| Campañas | Reactivación por meses sin venir, presupuesto sin aceptar o tratamiento pendiente; vista previa obligatoria con quién queda fuera y por qué; envío automático o desde el WhatsApp de recepción; mide quién agendó | Sin aceptación expresa de campañas no se envía (Ley 29733); se vuelve a consultar al enviar |
| Formularios de admisión | Editor de preguntas, versiones, respuestas desde el portal o en recepción, avisos (alergias, medicación) y revisión del profesional | Una versión publicada no cambia; lo que el paciente declaró no se modifica |
| Portal del paciente | Acceso propio por invitación: próximas citas, saldo y cuotas, constancias, pedir cita y completar formularios | Otro dominio de autenticación; nada clínico; una solicitud no ocupa sillón hasta que recepción la confirma |
| Aranceles y convenios | Listas de precio particulares y de convenio (empresa, EPS, IAFAS) con descuento máximo; cada paciente puede pertenecer a un convenio | El precio y la lista que lo originó se congelan al aceptar el plan |
| Presupuesto con opciones | Alternativas lado a lado (monto, procedimientos, sesiones); al aceptar una, las demás quedan descartadas | Lo ofrecido no se borra; solo una opción aceptada por grupo |
| Insumos por procedimiento | Receta de insumos por servicio; al marcar un tratamiento como hecho se proponen las cantidades desde el almacén del gabinete y se ajustan antes de descontar | Su costo va directo al margen del tratamiento |
| Avance del plan | Avance clínico frente a lo pagado, con aviso configurable por la clínica | Avisa, no bloquea |
| Almacenes | Almacén central, gabinetes, esterilización y laboratorio; transferencias y mínimos por almacén | Una transferencia es un solo movimiento con dos extremos |
| Lista de espera | Pacientes que quieren venir antes; cuando se cancela una cita la agenda propone a quién llamar | Agendar al paciente lo saca de la lista |
| Campos propios | La clínica agrega sus propios datos a la ficha del paciente, la atención, la ortodoncia y la estética | No reemplazan lo normado; en una atención firmada no se editan |
| Suscripción y licencias | Licencia completa, administrativa o temporal (con cuota mensual); panel de uso | Agotar la cuota no interrumpe lo iniciado; bajar de licencia rige el mes siguiente |
| Importar pacientes | Desde Excel o CSV, con revisión fila por fila antes de registrar | Mismas reglas que el registro manual; los importados no reciben campañas sin aceptar |
| WhatsApp | Recordatorios automáticos de cita y de control, bitácora de envíos, estados de entrega por webhook; simulado sin credenciales | Consulta la preferencia de contacto antes de cada envío; bitácora que no se borra |

Lo que depende de algo externo o no decidido está marcado con `DECISIÓN ABIERTA`:

```bash
grep -rn "DECISIÓN ABIERTA" app config database
```

Los pendientes principales: catálogo oficial NTS 188 para el odontograma, CIE-10,
credenciales de GestorPro360 (comprobantes electrónicos), proveedor de firma
digital, pasarela de pago y WhatsApp. Todos están detrás de una interfaz con un
simulado en `app/Integrations/`, de modo que conectarlos no cambia el resto.

## Cómo correrlo

### Lo que se necesita

- PHP 8.3 o superior (en Windows sirve [Laravel Herd](https://herd.laravel.com)), con las extensiones `pdo_pgsql` y `pgsql`.
- [Composer](https://getcomposer.org).
- PostgreSQL 16, instalado o con Docker.
- Git.

### 1. Descargar el proyecto

```bash
git clone https://github.com/intelectalab/agendadent.intelectalab.git agendadent
cd agendadent
composer install
```

### 2. Crear la base de datos

Con PostgreSQL instalado, entra con `psql -U postgres` y ejecuta:

```sql
CREATE ROLE agendadent LOGIN PASSWORD 'elige_una_clave';
CREATE DATABASE agendadent OWNER agendadent;
CREATE DATABASE agendadent_test OWNER agendadent;
```

O con Docker, en una sola línea:

```bash
docker run -d --name agendadent-db -p 5432:5432 -e POSTGRES_USER=agendadent -e POSTGRES_PASSWORD=elige_una_clave -e POSTGRES_DB=agendadent postgres:16
docker exec agendadent-db createdb -U agendadent agendadent_test
```

Si el puerto 5432 ya está ocupado en tu PC, usa otro (por ejemplo `-p 5440:5432`) y ponlo en `DB_PORT`.

### 3. Configurar

Copia el archivo de ejemplo (en Windows PowerShell: `copy .env.example .env`):

```bash
cp .env.example .env
php artisan key:generate
```

Abre `.env` y completa `DB_PASSWORD` con la clave que elegiste (y `DB_PORT` si lo cambiaste).

### 4. Crear las tablas con datos de ejemplo y arrancar

```bash
php artisan migrate:fresh --seed
php artisan serve
```

Abre http://127.0.0.1:8000.

Con `APP_ENV=local` se cargan dos clínicas ficticias, con un año de actividad
inventada para que el dashboard tenga historia (tarda unos 20 segundos). Todas las cuentas usan la
contraseña `demo1234`:

| Cuenta | Rol | Clínica |
| --- | --- | --- |
| `dra.ana@sonrisa.demo` | Odontólogo titular | Clínica Sonrisa |
| `recepcion@sonrisa.demo` | Recepción y caja | Clínica Sonrisa |
| `admin@sonrisa.demo` | Administrador | Clínica Sonrisa |
| `dr.luis@sonrisa.demo` | Odontólogo asociado | Clínica Sonrisa |
| `asistente@sonrisa.demo` | Asistente (esterilización, inventario) | Clínica Sonrisa |

El **portal del paciente** de Clínica Sonrisa se abre desde el enlace que aparece
debajo de las cuentas de prueba, con `paciente@sonrisa.demo` y la misma contraseña.
| `dr.carlos@norte.demo` | Odontólogo titular | Dental Norte |

## Pruebas

```bash
php artisan test                        # 134 pruebas
php artisan test --group=tenancy        # aislamiento multiempresa
php artisan test --filter=CobranzaYCaja # cobranza y caja
```

Las pruebas corren contra PostgreSQL real (base `agendadent_test`), porque las
reglas críticas viven en triggers y restricciones que SQLite no tiene.

## Subdominios

El sistema tiene tres caras. En producción cada una va en su propio subdominio:

| Variable | Ejemplo | Qué muestra |
| --- | --- | --- |
| `DOMINIO_COMERCIAL` | `agendadent.intelectalab.com` | Página comercial |
| `DOMINIO_APP` | `app.agendadent.intelectalab.com` | Panel del staff |
| `DOMINIO_PACIENTES` | `pacientes.agendadent.intelectalab.com` | Portal del paciente (`/{clínica}/ingresar`) |

Si falta alguna de las tres, todo responde en un solo dominio: el panel en `/`, la página
comercial en `/conoce` y el portal en `/portal/{clínica}`. Cada subdominio tiene su propia
cookie de sesión. Con `CONTACTO_COMERCIAL_CORREO` aparece el botón de contacto en la página
comercial.

## Antes de producción

- `APP_ENV=production`, `APP_DEBUG=false` y HTTPS.
- El segundo factor queda obligatorio para roles clínicos y administrador.
- Revisar con el contador la afectación al IGV de cada servicio.
- Reemplazar los simulados de `app/Integrations/` por los proveedores contratados.
- Configurar el correo (`MAIL_MAILER`, `MAIL_HOST`, `MAIL_USERNAME`, `MAIL_PASSWORD`,
  `MAIL_FROM_ADDRESS`) para que llegue el enlace de recuperar contraseña.
- Activar las tareas programadas (copias de seguridad diarias) con una línea en el cron
  del servidor:

  ```
  * * * * * cd /ruta/a/agendadent && php artisan schedule:run >> /dev/null 2>&1
  ```

  Las copias quedan en `storage/app/respaldos` (o en `RESPALDOS_CARPETA`). Conviene
  copiarlas también fuera del servidor.

## WhatsApp

Todos los días a las 09:00 (con el cron de arriba) el sistema envía los
recordatorios de las citas del día siguiente y de los controles por vencer. También se
pueden lanzar a mano desde **Controles → Mensajes enviados**. Cada envío consulta la
preferencia de contacto del paciente y queda en la bitácora `mensaje_enviado`.

Sin credenciales funciona en **modo simulado**: registra los mensajes, pero no salen.
Para activarlo, la empresa necesita una cuenta de WhatsApp Business en Meta con un
número verificado, y crear y aprobar dos plantillas de tipo *Utilidad* en español:

| Nombre | Texto sugerido |
| --- | --- |
| `recordatorio_cita` | Hola {{1}}, te recordamos tu cita en {{2}} el {{3}} a las {{4}}. Dirección: {{5}}. Si no puedes asistir, responde a este mensaje para reprogramarla. |
| `recordatorio_control` | Hola {{1}}, te saludamos de {{2}}. Ya te toca tu control dental. Responde a este mensaje y te reservamos una cita. |
| `reactivacion_paciente` (tipo *Marketing*, para campañas) | Hola {{1}}, te saludamos de {{2}}. Hace tiempo que no te vemos y queremos saber cómo estás. Responde a este mensaje y te reservamos una cita. |

Luego se completan en el `.env`: `WHATSAPP_TOKEN`, `WHATSAPP_PHONE_NUMBER_ID`,
`WHATSAPP_APP_SECRET` y `WHATSAPP_VERIFY_TOKEN`. Para recibir los estados de entrega
(entregado, leído, fallido), en Meta se registra el webhook
`https://<dominio>/webhooks/whatsapp` con el mismo `WHATSAPP_VERIFY_TOKEN`.

Los mensajes nunca llevan datos clínicos: solo nombre, clínica, fecha, hora y dirección.

## Atajos de la interfaz

- **Ctrl+K** abre el buscador rápido: pacientes por nombre, DNI o número de historia, y accesos a cada pantalla según el rol.
- En la **agenda**, las citas programadas o confirmadas se arrastran a otra hora u otro sillón. Si hay cruce, se rechaza y la cita vuelve a su lugar.

## Catálogo de hallazgos del odontograma

El catálogo oficial de la NTS 188 no se inventa. Mientras no se cargue el archivo
`database/seeders/catalogos/datos/nts188-hallazgos.csv` (o se conecte a la fuente
oficial), los datos de ejemplo traen un catálogo básico con códigos `DEMO-*`. Al cargar
el catálogo oficial, el básico deja de sembrarse.
