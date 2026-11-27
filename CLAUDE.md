@AGENTS.md

# Hyper MiniMarket — reglas del proyecto

- Idioma: español en código de dominio visible al usuario, mensajes, commits y documentación.
- Planes y decisiones viven en `docs/` (índice en `docs/README.md`). Antes de diseñar algo, lee el documento del área; al terminar, actualízalo y marca el avance en `docs/06-roadmap-fases.md`.
- Todo corre en Docker con `./mini` (ver `./mini ayuda`). El PHP del host no se usa: el proyecto exige PHP 8.4.
  - Migraciones, seeders y tests: `./mini migrate`, `./mini seed`, `./mini test` (se conectan como `mini_owner`).
  - La app, la cola y el scheduler corren como `mini_app` (sin permisos de DDL; quedará sujeto a RLS en la Fase 2).
- Multi-tenant (docs/01, Fase 2.1): el minimarket se resuelve por el host (`ResolveTenantFromHost`) y vive en `App\Tenancy\TenantContext`.
  - Todo modelo de negocio usa `BelongsToTenant`; toda tabla de negocio nueva lleva `tenant_id` + `RowLevelSecurity::enable()` en su migración.
  - Jobs, comandos y seeders que tocan datos de un minimarket corren dentro de `TenantContext::run($tenant, ...)`; sin tenant, RLS no devuelve filas.
  - Nunca tomes `tenant_id` del request. Los roles de Spatie son globales; sus asignaciones son por tenant.
  - Desarrollo: `bodega-demo.hyper.localhost:8020`, `market-norte.hyper.localhost:8020` (y `localhost` → bodega-demo).
- Plataforma (Fase 3.1): panel en `admin.hyper.localhost:8020` (guard `platform`, `php artisan platform:create-admin`). Los límites del plan se consultan con `App\Billing\Entitlements`; una suscripción suspendida deja la tienda en solo lectura.
- Seguridad (docs/12-fase-0-seguridad.md):
  - Precios, totales, stock y sucursal se deciden en el servidor, nunca desde el request.
  - Cada acción sobre un registro pasa por una Policy que comprueba la sucursal del usuario; el alcance falla cerrado.
  - Nunca registres requests completos ni secretos en logs; nunca envíes a Inertia modelos completos de `User`.
  - Seeders: `SystemSeeder` es seguro en producción; `DemoSeeder` (contraseña `password`) solo en local/testing.
- Cada corrección lleva un test de Pest que falla antes y pasa después.
- Subagentes del proyecto en `.claude/agents/` (arquitecto-software, dba-postgresql, secops, sre-monitoreo, clean-code, ux-ui-designer, soporte-l1-l2).
- Referentes de diseño del storefront: `docs/13-direccion-de-diseno.md` (patrones, nunca marcas ajenas).
