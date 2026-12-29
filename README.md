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

Lo que depende de algo externo o no decidido está marcado con `DECISIÓN ABIERTA`:

```bash
grep -rn "DECISIÓN ABIERTA" app config database
```

Los pendientes principales: catálogo oficial NTS 188 para el odontograma, CIE-10,
credenciales de GestorPro360 (comprobantes electrónicos), proveedor de firma
digital, pasarela de pago y WhatsApp. Todos están detrás de una interfaz con un
simulado en `app/Integrations/`, de modo que conectarlos no cambia el resto.

## Cómo correrlo

Requiere PHP 8.3 o superior, Composer y PostgreSQL 16.

```bash
composer install
cp .env.example .env && php artisan key:generate
# crear la base agendadent y el usuario en PostgreSQL (ver .env)
php artisan migrate:fresh --seed
php artisan serve
```

Con `APP_ENV=local` se cargan dos clínicas ficticias. Todas las cuentas usan la
contraseña `demo1234`:

| Cuenta | Rol | Clínica |
| --- | --- | --- |
| `dra.ana@sonrisa.demo` | Odontólogo titular | Clínica Sonrisa |
| `recepcion@sonrisa.demo` | Recepción y caja | Clínica Sonrisa |
| `admin@sonrisa.demo` | Administrador | Clínica Sonrisa |
| `dr.carlos@norte.demo` | Odontólogo titular | Dental Norte |

## Pruebas

```bash
php artisan test                        # 108 pruebas
php artisan test --group=tenancy        # aislamiento multiempresa
php artisan test --filter=CobranzaYCaja # cobranza y caja
```

Las pruebas corren contra PostgreSQL real (base `agendadent_test`), porque las
reglas críticas viven en triggers y restricciones que SQLite no tiene.

## Antes de producción

- `APP_ENV=production`, `APP_DEBUG=false` y HTTPS.
- El segundo factor queda obligatorio para roles clínicos y administrador.
- Revisar con el contador la afectación al IGV de cada servicio.
- Reemplazar los simulados de `app/Integrations/` por los proveedores contratados.

## Atajos de la interfaz

- **Ctrl+K** abre el buscador rápido: pacientes por nombre, DNI o número de historia, y accesos a cada pantalla según el rol.
- En la **agenda**, las citas programadas o confirmadas se arrastran a otra hora u otro sillón. Si hay cruce, se rechaza y la cita vuelve a su lugar.

## Catálogo de hallazgos del odontograma

El catálogo oficial de la NTS 188 no se inventa. Mientras no se cargue el archivo
`database/seeders/catalogos/datos/nts188-hallazgos.csv`, los datos de prueba traen un
catálogo mínimo marcado con códigos `DEMO-*` y norma "Prueba, no normativo", que la
pantalla identifica como tal. Al cargar el catálogo oficial, el de prueba deja de sembrarse.
