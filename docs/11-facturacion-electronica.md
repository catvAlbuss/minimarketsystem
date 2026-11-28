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

## 3. Consultas de DNI y RUC ✅ (2026-11-28)

**Decisión:** el RUC sale de una copia propia del padrón de SUNAT (gratis); el DNI, de [json.pe](https://docs.json.pe) (de pago por consulta). Se descartaron las librerías que leen las páginas de SUNAT/RENIEC (p. ej. `giansalex/peru-consult`, archivada en 2025): se rompen cuando cambia la web y el DNI son datos personales (Ley 29733). El repositorio `jsonperu/api-consulta` solo trae ejemplos de cliente; seguimos su contrato.

| | Fuente | Costo | Dónde |
|---|---|---|---|
| RUC | Padrón reducido de SUNAT (`padron_reducido_ruc.zip`, ~400 MB, ~1,6 GB en texto, actualizado a diario) cargado en `sunat_taxpayers` | Gratis | `App\Documents\PadronImporter`, `sunat:padron-import` |
| DNI | json.pe `POST /api/dni` con `Authorization: Bearer` | 1 crédito por consulta (100 gratis/30 días; desde S/ 15 al mes por 20 000) | `App\Documents\JsonPeProvider` |
| RUC sin padrón cargado | json.pe `POST /api/ruc` (respaldo) | 1 crédito | igual |

- **Módulo `App\Documents`:** `DocumentLookup` (servicio), `DocumentProvider` (contrato) con `JsonPeProvider` y `FakeProvider` (`DOCUMENTS_DRIVER=fake`, solo fuera de producción), `Ruc::isValid` (dígito verificador módulo 11), `PersonRecord` y `CompanyRecord` (`canBeInvoiced`, `warning`).
- **Padrón:** tabla de plataforma, sin `tenant_id` ni RLS (son datos públicos). `sunat:padron-import` descarga solo si cambió el `Last-Modified`, lee el ZIP como flujo y procesa bloques de 20 000 filas: COPY a una tabla temporal y upsert que **solo reescribe lo que cambió**. No usa DDL, así que corre con `mini_app` desde el scheduler (04:30 hora Lima, con `SUNAT_PADRON_SCHEDULE=true`). Cada carga queda en `sunat_padron_imports`. En local: `./mini artisan sunat:padron-import` (o `--file=` con un ZIP ya descargado).
- **DNI:** json.pe con caché global de 30 días (el "no existe", 1 día) bajo un hash del número, para no pagar dos veces. Un 404 es "no existe"; cualquier otro error (token, créditos, caída) pide registrar a mano y queda en el log sin el token.
- **Caja** (`customers.lookup`, POST con CSRF y permiso): base del minimarket → padrón/json.pe → registra al cliente. Un RUC trae `sunat.warning` si está de baja o no habido. Límite `document-lookup`: 20 por minuto por usuario y 500 al día por minimarket.
- **Tienda online:** `GET /api/storefront/ruc/{ruc}` muestra la razón social al escribir el RUC de la factura, **solo desde el padrón** (nunca json.pe, nunca DNI), con un límite de 15 por minuto. El checkout rechaza una factura a un RUC inválido, inexistente o de baja si el padrón está cargado.
- **Pendiente:** registrar el consumo de json.pe por minimarket en `usage_counters` si se cobra en los planes; tabla de ubigeos para mostrar el distrito.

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
