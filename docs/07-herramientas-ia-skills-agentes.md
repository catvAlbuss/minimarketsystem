# 07 — Herramientas de IA: skills y agentes

> Estado: En revisión · Actualizado: 2026-11-27

## 1. Subagentes del proyecto (`.claude/agents/`, versionados con git)

Adaptados de los de MultiFarma (React → Vue; farmacia → minimarket, marketplace, dominios y planes):

| Agente | Edita código | Úsalo para |
|--------|:---:|-----------|
| `arquitecto-software` | no | Diseñar una fase o módulo y revisar cambios grandes antes del commit |
| `dba-postgresql` | no | Cada migración, consulta pesada o lógica de stock o ventas; `EXPLAIN` con catálogos grandes |
| `secops` | no | Antes de cerrar cada fase y en cambios de auth, permisos, pagos, SUNAT, marketplace o datos de clientes |
| `sre-monitoreo` | no | Jobs, integraciones externas, Docker, proxy y rendimiento |
| `clean-code` | sí | Refactorizar código que ya funciona y tiene tests |
| `ux-ui-designer` | sí | Crear o rediseñar pantallas: POS, storefront, marketplace, panel |
| `soporte-l1-l2` | sí | Mensajes de error, estados de espera y diagnóstico de errores reportados |

Se invocan pidiéndolo en el chat ("revisa esta migración con dba-postgresql") o Claude los elige según su descripción.

## 2. Skills

**En el repositorio** (`.agents/skills`, enlazadas desde `.claude/skills`, copiadas de MultiFarma; no dependen de React):
`better-accessibility`, `better-colors`, `better-interface`, `better-layout`, `better-typography`, `better-ui`, `better-writing`, `frontend-design`, `interface-review`, `web-design-guidelines`.

**Instaladas en Claude Code** (disponibles en todas tus sesiones):

| Skill | Para qué en este proyecto |
|-------|---------------------------|
| `impeccable` | Dirección visual, rediseño y crítica del storefront, POS y marketplace; genera `DESIGN.md` |
| `design-system` | Tokens primitivo → semántico → componente: base del branding por tenant |
| `ui-ux-pro-max` | Paletas para retail y alimentos, tipografía, reglas UX |
| `ui-styling` | shadcn-vue + Tailwind v4 |
| `brand` | Identidad de la marca Hyper (landing `negocios.hyper.pe`) |
| `dataviz` | Dashboards y reportes de ventas |
| `banner-design` | Plantillas de portada para minimarkets sin diseñador |
| `playwright-cli`, `run` | Probar flujos reales en el navegador (checkout, escaneo, theming) |

**Pendiente (Fase 0)**: `php artisan boost:install` eligiendo Claude Code, *guidelines* y MCP. Instala skills de Laravel Boost alineadas a las versiones exactas del proyecto (`laravel-best-practices`, `testing-best-practices`, `wayfinder-development`, `tailwindcss-development`, `fortify-development` y la de Inertia para **Vue**) y el servidor MCP con documentación, esquema de BD, rutas y logs.

## 3. Comandos de revisión

| Comando | Cuándo |
|---------|--------|
| `/code-review` | Antes de cada PR |
| `/security-review` | PRs de tenancy, marketplace, pagos y facturación |
| `/simplify` | Después de refactors grandes |
| `/init` | Generar `CLAUDE.md` (Fase 0) |

## 4. Flujo de trabajo por tarea

1. **Diseñar**: `arquitecto-software` (+ `dba-postgresql` si hay esquema nuevo). Si es una decisión relevante, se guarda en `docs/`.
2. **Implementar** en una rama de feature, con Boost activo; `ux-ui-designer` para las pantallas.
3. **Probar**: tests de Pest (incluidos los de aislamiento y rendimiento) + Playwright para los flujos de UI.
4. **Revisar**: `/code-review` + `secops`; `sre-monitoreo` si hay jobs o infraestructura.
5. **Documentar**: actualizar el `.md` del área y el checklist del [roadmap](06-roadmap-fases.md).
