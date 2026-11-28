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

**Decisión (actualizada):**
- El RUC sale de una copia propia del padrón de SUNAT (gratis, ilimitado en todos los planes).
- El DNI va **incluido en el plan** con la cuenta de Hyper en APIsPERU, con un cupo mensual por plan ([09](09-planes-y-monetizacion.md)).
- Opcionalmente, la tienda conecta su propia cuenta de APIsPERU o json.pe y deja de usar el cupo.
- Se descartaron:
  - **las librerías que leen las páginas de SUNAT o RENIEC** (p. ej. `giansalex/peru-consult`, archivada en 2025): se rompen cuando cambia la web, y el DNI son datos personales (Ley 29733);
  - **json.pe como cuenta de la plataforma:** su licencia es "personal, intransferible" y prohíbe transferir el acceso a terceros.
- **Pendiente:** confirmar por escrito con APIsPERU el uso multiempresa desde el servidor de Hyper, o pasar a su plan de socios.

**Orden de resolución** (`DocumentProviders::forCurrentTenant`):
1. Cuenta propia de la tienda, si la conectó y está activa (sin tope de Hyper).
2. Cupo del plan con la cuenta de Hyper (`IncludedLookupProvider`, nombre `hyper`), si `limits.dni_lookups` ≠ 0 y existe `APISPERU_TOKEN`.
3. Ninguno: registro manual.

**Formato verificado con la cuenta real (2026-11-28):**
- `GET dniruc.apisperu.com/api/v1/ruc/{ruc}?token=` devuelve `razonSocial`, `estado`, `condicion`, `direccion`, `ubigeo`.
- `/dni/{dni}` devuelve `success`, `nombres`, `apellidoPaterno`, `apellidoMaterno`.
- Un token inválido devuelve 401.

| Proveedor | Gratis | Pago | Cómo se llama |
|---|---|---|---|
| APIsPERU | 1000 consultas al mes | S/ 30 al mes, sin límite (+IGV) | `GET dniruc.apisperu.com/api/v1/dni/{dni}?token=` |
| json.pe | 100 consultas cada 30 días | S/ 15 al mes por 20 000 (+IGV) | `POST api.json.pe/api/dni` con `Authorization: Bearer` |
| Padrón SUNAT (RUC) | ilimitado | — | `sunat_taxpayers`, carga nocturna |

- **Módulo `App\Documents`:** `DocumentLookup` (servicio) y `DocumentProviders::forCurrentTenant()`, que elige el proveedor de la tienda (`JsonPeProvider`, `ApisPeruProvider`, `UnconfiguredProvider`, o `FakeProvider` con `DOCUMENTS_DRIVER=fake` fuera de producción). Además, `Ruc::isValid` (dígito verificador módulo 11), `PersonRecord` y `CompanyRecord` (`canBeInvoiced`, `warning`).
- **Cuenta propia opcional:** Ajustes → Consultas DNI (solo la administración general). La pantalla muestra primero el cupo del plan usado este mes. El token va cifrado en `document_lookup_settings` (con RLS) y se prueba antes de guardarlo con el RUC de SUNAT, en una sola consulta. Nunca vuelve al navegador; solo se muestra una pista del tipo `abcd••••wxyz`.
- **Consumo contable:** `document_lookup_usage` cuenta por tienda, mes y proveedor las consultas pagadas (`queries`) y las que salieron del caché (`cache_hits`). Ajustes muestra cuánto queda del plan gratis.
- **Caché por tienda:** un DNI se guarda 30 días en el caché de ESA tienda (un "no existe", 1 día). Un dato que pagó una tienda no se reparte a otra.
- **Padrón:** tabla de plataforma, sin `tenant_id` ni RLS (son datos públicos). `sunat:padron-import` descarga solo si cambió el `Last-Modified`, lee el ZIP como flujo y procesa bloques de 20 000 filas: COPY a una tabla temporal y un upsert que **solo reescribe lo que cambió**. No usa DDL, así que corre con `mini_app` desde el scheduler (04:30 hora Lima, con `SUNAT_PADRON_SCHEDULE=true`). Primera carga real: 18,56 millones de filas en 23 minutos, 2,5 GB, 0,08 ms por consulta. Cada carga queda en `sunat_padron_imports`.
- **Caja** (`customers.lookup`, POST con CSRF y permiso): primero la base del minimarket, luego el padrón o el proveedor de la tienda, y registra al cliente. Un RUC trae `sunat.warning` si está de baja o no habido. Límite `document-lookup`: 20 por minuto por usuario y 500 al día por minimarket.
- **Tienda online:** `GET /api/storefront/ruc/{ruc}` muestra la razón social al escribir el RUC de la factura, **solo desde el padrón** (nunca el proveedor, nunca DNI), con un límite de 15 por minuto. El checkout rechaza una factura a un RUC inválido, inexistente o de baja si el padrón está cargado.
- **Pendiente:**
  - mostrar el consumo por tienda en el panel de la plataforma;
  - avisar al dueño cuando pase el 90 % del plan gratis;
  - agregar Factiliza o Decolecta si alguna tienda lo pide;
  - una tabla de ubigeos para mostrar el distrito.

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
