# 11 — Facturación electrónica SUNAT (API propia)

> Estado: Borrador · Fecha: 2026-11-27

## 1. Contexto

La facturación electrónica es **requisito** del lanzamiento. Se hace con la API de facturación propia del negocio (que también se vende por separado). MultiFarma ya la integra; MiniMarket reutiliza esa integración.

Lo que existe en `~/hyper/apps/multifarma` y se porta:

| Pieza | Qué hace |
|-------|----------|
| `app/Contracts/ElectronicInvoicingContract.php` | Contrato: `register()`, `send()`, `ping()`, `download(pdf\|xml\|cdr, formato A4/A5/80mm/58mm)` |
| `app/Services/Invoicing/ApiSunatClient.php` | Cliente HTTP de tu API: `POST /api/v1/{boletas\|invoices}`, `POST /{id}/send-sunat`, `GET /{id}/download-{pdf\|xml\|cdr}`, `GET /companies/{id}`, con token Bearer y timeouts |
| `ElectronicDocumentPayload`, `CompanyBillingPayload` | Arman el JSON del comprobante y de la empresa emisora |
| `ReadSigningCertificate`, `BillingReadiness` | Validan el certificado `.p12/.pfx` y si la empresa está lista para emitir |
| `CompanyBillingSettings` (modelo + RLS) | Ficha fiscal por empresa con secretos cifrados (SOL, certificado, token) |
| `Jobs/SendElectronicDocument`, `Actions/Invoicing/ProcessElectronicDocument` | Envío asíncrono en cola `sunat` |

Documentación de referencia: `multifarma/docs/CONFIGURACION_FISCAL_EMPRESA.md` y `INTEGRACION_API_Y_NAVEGACION.md`.

## 2. Flujo en el minimarket

```
Venta confirmada (POS / storefront / marketplace)
  └─ transacción: sale + items + stock + número de serie (B001-000123) ──▶ commit
       └─ evento SaleCompleted ──▶ cola "sunat" ──▶ register() ──▶ send() ──▶ accepted / rejected / observed
                                                                              └─ guarda hash, código SUNAT; PDF/XML/CDR bajo demanda
```

- **La venta nunca espera a SUNAT.** La caja imprime el ticket de inmediato; el estado del comprobante se actualiza después y se ve en el panel ("Pendiente de envío", "Aceptado", "Rechazado: motivo").
- **Idempotencia**: el `remote_id` se guarda al registrar; un reintento consulta el estado antes de volver a crear, para no emitir dos veces el mismo número.
- **Reintentos** con backoff y circuit breaker (si la API o SUNAT no responden, se pausan los envíos y se reanudan solos).
- **Tipos**: boleta (consumidor final, por defecto), factura (cliente con RUC), nota de crédito (devoluciones y anulaciones). Resumen diario o comunicación de baja según lo que soporte tu API.
- **Series por sucursal**: `document_series` (B001, F001…) vinculadas al código de establecimiento SUNAT de la sucursal.
- **Límite del plan**: cada emisión suma a `usage_counters`; al agotar el paquete se avisa al dueño antes de bloquear (ver [09](09-planes-y-monetizacion.md)).

## 3. API de consultas DNI/RUC

`config/services.php` ya tiene `APIS_PERU_TOKEN`; MultiFarma documenta la colección de consultas (DNI, RUC, tipo de cambio, validación de CPE). Uso en el minimarket:

- Autocompletar el cliente en caja por DNI o RUC (solo el nombre y la dirección fiscal), **detrás de autenticación del personal y con rate limit**.
- Reemplaza el endpoint público actual `customer-by-dni`, que expone datos personales (hallazgo C4 de la [auditoría](00-auditoria-estado-actual.md)).

## 4. Pendiente de tu lado (para cerrar la integración)

1. Documentación o colección Postman actualizada de la API de facturación: respuestas de éxito y error, límites, notas de crédito, resumen diario y anulaciones.
2. ¿Cómo se da de alta un emisor (minimarket) en tu API? ¿Lo hace Hyper automáticamente o lo haces tú y entregas un token por empresa?
3. Costo por comprobante, para definir el precio de los paquetes.
4. Entorno beta o sandbox para las pruebas automáticas.

## 5. Criterios de aceptación

- Una venta en caja con la API caída se completa e imprime; el comprobante se envía solo cuando la API vuelve.
- Repetir el job no genera un segundo comprobante (test con `Http::fake`).
- Las credenciales SOL y el certificado nunca aparecen en logs, props de Inertia ni respuestas HTTP.
- La ficha fiscal y los comprobantes de un tenant no son visibles desde otro (tests de RLS).
