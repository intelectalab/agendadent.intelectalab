# AgendaDent — esqueleto inicial

Sistema de gestión e historia clínica electrónica odontológica, multiempresa, para
clínicas del Perú. GRUPO DE SOLUCIONES CREATIVAS · organización `intelectalab`.

**Antes de tocar código, lee `CLAUDE.md` completo.** La documentación de traspaso
está en `docs/` (incluye `backlog-jira.csv` y `PROMPT-INICIAL.md`).

## Qué hay en este esqueleto

Primera etapa del plan ("Fundación"), limitada a lo que no depende de decisiones abiertas:

| Pieza | Dónde | Invariante |
| --- | --- | --- |
| Scope global de empresa que **falla** sin empresa activa e ignora un `empresa_id` externo | `app/Support/Tenancy/` | 2.1 |
| Triggers de base de datos: atención y odontograma firmados no admiten UPDATE/DELETE; hijos de un padre firmado tampoco | `app/Support/BaseDeDatos/Restricciones.php`, `database/migrations/` | 2.2, 2.3 |
| Un solo odontograma inicial por historia (índice único parcial) | migración `..._crear_odontograma.php` | 2.3 |
| `auditoria_acceso` append-only | migración `..._crear_pacientes_e_historia_clinica.php` | 2.13 |
| Catálogos normativos versionados en tablas; FDI cargado; **NTS 188 vacío a propósito** | `database/seeders/catalogos/` | 2.4, 2.21 |
| Interfaces para RENIEC, firma digital, facturación (GestorPro360), pasarela y WhatsApp, con simulados | `app/Integrations/` | 2.5, 2.9, 2.17 |
| Límites de planes y umbrales en configuración, sin valores | `config/agendadent.php` | 2.18 |
| Suites `tenancy`, `inmutabilidad` y `normativa` (19 pruebas) | `tests/Feature/` | — |

Todo lo que depende de algo no decidido está marcado con `DECISIÓN ABIERTA`:

```bash
grep -rn "DECISIÓN ABIERTA" app config database
```

## Cómo correrlo

Requiere PHP 8.3+, Composer y PostgreSQL 16.

```bash
composer install
cp .env.example .env && php artisan key:generate
# crear la base agendadent y el usuario en PostgreSQL
php artisan migrate --seed
php artisan test                       # suite completa
php artisan test --group=tenancy       # aislamiento multiempresa
php artisan test --group=inmutabilidad # actos firmados
```

Las pruebas usan la base `agendadent_test` (ver `phpunit.xml`).

## Lo que todavía no hay

Autenticación y roles (siguiente paso de la Fundación), endpoints de la API,
cliente React, agenda, cobranza y facturación. El orden propuesto está en el
documento de análisis inicial.

**Sobre el motor de base de datos:** el esqueleto corre sobre PostgreSQL porque el
diccionario de datos está escrito con sus tipos. Si se adopta MySQL, las
restricciones de `Restricciones.php` y los índices parciales deben reescribirse
antes de la primera migración real.

## Ver las pantallas

```bash
php artisan migrate:fresh --seed   # en local crea dos clínicas de prueba con usuarios y pacientes
php artisan serve
```

Abrir http://127.0.0.1:8000 e iniciar sesión con una cuenta de prueba (contraseña `demo1234`):

| Correo | Rol | Qué puede hacer |
| --- | --- | --- |
| dra.ana@sonrisa.demo | Odontóloga titular | Ver la historia clínica, registrar, firmar y corregir atenciones |
| recepcion@sonrisa.demo | Recepción | Registrar pacientes; no ve la historia clínica |
| admin@sonrisa.demo | Administrador | Ver la auditoría de accesos; no ve contenido clínico |
| dr.carlos@norte.demo | Odontólogo titular (otra clínica) | No ve nada de Clínica Sonrisa |

Las pantallas están hechas en Blade como prototipo funcional; el cliente definitivo
es una SPA en React sobre la API REST (CLAUDE.md §3). Pendiente: segundo factor de
autenticación, obligatorio para roles clínicos y admin.
