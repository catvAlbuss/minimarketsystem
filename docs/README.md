# Documentación — Hyper MiniMarket (multi-minimarket)

Carpeta de planes, decisiones de arquitectura y guías del proyecto. Todo documento nuevo va aquí como `.md`.

## Índice

| # | Documento | Contenido |
|---|-----------|-----------|
| 00 | [Auditoría del estado actual](00-auditoria-estado-actual.md) | Qué hay hoy, deuda técnica, bugs y riesgos encontrados |
| 01 | [Arquitectura multi-tenant](01-arquitectura-multitenant.md) | Tenancy, dominios, aislamiento, roles, cuentas Hyper (ADRs) |
| 02 | [Modelo de datos](02-modelo-de-datos.md) | Esquema objetivo en PostgreSQL y re-baseline |
| 03 | [Branding por tenant](03-branding-por-tenant.md) | Portada, logo, colores, theming dinámico |
| 04 | [Lector de código de barras](04-lector-codigo-barras.md) | Escáner USB/Bluetooth, cámara, búsqueda, etiquetas |
| 05 | [Infraestructura Docker](05-infraestructura-docker.md) | Contenedores, desarrollo, VPS, proxy de borde, backups, correo |
| 06 | [Roadmap por fases](06-roadmap-fases.md) | Fases, entregables, decisiones respondidas y pendientes |
| 07 | [Herramientas IA: skills y agentes](07-herramientas-ia-skills-agentes.md) | Subagentes del proyecto, skills y flujo de trabajo |
| 08 | [Rendimiento y escala](08-rendimiento-y-escala.md) | Metas con 5k–200k productos y cómo se verifican |
| 09 | [Planes y monetización](09-planes-y-monetizacion.md) | Planes, add-ons, ingresos del marketplace, suscripciones |
| 10 | [Marketplace Hyper](10-marketplace-hyper.md) | Una cuenta para varios minimarkets: comparar y pedir |
| 11 | [Facturación electrónica](11-facturacion-electronica.md) | SUNAT con la API propia, reutilizando MultiFarma |
| 12 | [Fase 0: auditoría de seguridad](12-fase-0-seguridad.md) | Hallazgos de rutas, autorización, SQLi, fuga de datos y plan de corrección |
| 13 | [Dirección de diseño](13-direccion-de-diseno.md) | Patrones de Promart, Falabella, Plaza Vea y Tottus aplicados al storefront y al marketplace |
| 14 | [Pagos](14-pagos.md) | Culqi frente a Izipay, Mercado Pago, Niubiz y Openpay; regulación BCRP 2027; recomendación por caso |
| 15 | [Despliegue en el VPS](15-despliegue-vps.md) | Paso a paso: DNS, instalación desde GitHub, HTTPS automático, primer minimarket, respaldos, actualizaciones y modo tienda (PC con Docker en el local) |

## Relación con las otras apps de `~/hyper`

MultiFarma (`~/hyper/apps/multifarma`) ya resolvió tenancy con RLS, facturación con la API propia, suscripciones con Culqi y despliegue con FrankenPHP. MiniMarket reutiliza esas piezas (ADR-002 y ADR-007) en lugar de reinventarlas.

## Convenciones de esta carpeta

- Un tema por archivo, numerado según el orden de lectura.
- Las decisiones de arquitectura se registran como **ADR** (contexto → decisión → consecuencias) dentro del documento del área. Si una decisión cambia, se actualiza y se indica la fecha.
- Cada fase del roadmap tiene criterios de aceptación verificables (tests, comandos), no solo descripciones.
- Estado de cada documento en su cabecera: `Borrador` → `En revisión` → `Aprobado`.
- En los documentos se usa `hyper.pe` como dominio de **ejemplo** hasta confirmar la extensión.

## Glosario

- **Plataforma / Hyper**: nosotros, quienes alquilamos el sistema.
- **Tenant / Minimarket**: cada negocio cliente que alquila el servicio. Tiene su dominio, marca y datos aislados.
- **Sucursal (branch)**: local físico de un minimarket (planes con sedes).
- **Storefront**: tienda online de un minimarket (`tienda.hyper.pe`).
- **Marketplace**: `hyper.pe`, donde los clientes comparan y piden a varios minimarkets.
- **Cuenta Hyper**: cuenta global de un cliente final, válida en todos los minimarkets.
- **POS**: punto de venta (caja) que usa el personal del minimarket.
- **EAN/GTIN**: código de barras comercial del producto; permite comparar entre tiendas.
