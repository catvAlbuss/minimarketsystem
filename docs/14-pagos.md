# 14 — Pagos: Culqi y alternativas en Perú

> Estado: Borrador · Fecha: 2026-11-27
> Investigación web al 27-11-2026. Las tarifas son de lista o "desde"; **la tasa real se negocia por rubro (MCC) y hay que pedirla por escrito**. Lo marcado como *no verificado* no se pudo confirmar en una fuente oficial.

## 1. Tres necesidades distintas

| | Quién cobra | A quién | Ejemplo |
|---|---|---|---|
| **A. Suscripción SaaS** | Hyper | Cada minimarket | Plan Negocio, S/ 89 al mes |
| **B. Venta online** | Cada minimarket | Sus clientes del storefront | Pedido con delivery pagado con Yape o tarjeta |
| **C. Venta en mostrador** | Cada minimarket | Clientes en la tienda física | Pago con tarjeta en POS o con Yape QR |

La misma tienda vende en mostrador y online sobre el mismo inventario. Por eso B y C terminan en la misma venta del sistema, con su medio de pago y su referencia de operación.

## 2. Comparación resumida

| | Culqi (BCP) | Izipay (Interbank) | Mercado Pago | Niubiz | Openpay (BBVA) |
|---|---|---|---|---|---|
| Tarjeta online | 3.44 % + US$0.20, sin mensualidad; tarifario de retail: promedio 2.65–2.85 %, máximo 3.90 % [1][2] | 3.44 % + IGV [3] | 3.49–4.99 % + IGV *(no verificado)* | Negociada *(no verificado)* | Hasta 3.44 % + IGV [4] |
| Yape online | Sí, 3.44 % (celular + código de la app) [1] | Sí *(tarifa no verificada)* | Sí (celular + OTP; tope por operación S/500–2000) [5] | Sí, por API [6] | *No verificado* |
| Plin online | Solo vía PagoEfectivo, 3.99 % (mínimo S/3.50) [1] | Sí por QR *(tarifa no verificada)* | No | QR Niubiz | *No verificado* |
| POS físico | CulqiFull S/199–319 una vez, 3.44 %, abono el mismo día [1] | Izi S/198 una vez, 3.44 % + IGV [3] | Point *(precio no verificado)* | POS + QR | Cobro al Toque (NFC en el celular) 2.30 % + IGV [4] |
| Suscripciones por API | **Sí** (planes y suscripciones, con tarjeta) [7] | *No verificado* | Sí | *No verificado* | Sí [8] |
| Split / marketplace | Culqi Connect para facilitadores *(sin split nativo verificado)* | *No verificado* | **Sí, Split 1:1** con OAuth por vendedor y comisión de marketplace [9] | *No verificado* | *No verificado* |
| Para desarrolladores | API REST v2, SDK PHP, 3DS, tokenización; **ya integrado en MultiFarma** | Repo oficial Laravel, IPN firmada HMAC-SHA256 [10] | Mejor documentación, webhooks firmados [11] | Documentación cerrada | SDK PHP oficial es de México |

**Yape Empresa directo** (QR o número propio del negocio): gratis por debajo de ~5 UIT al mes y 2.95 % por encima [12]. **No tiene API de cobro**, así que solo sirve para el mostrador.

## 3. Regulación: por qué Hyper no debe recibir el dinero de los clientes

- Hoy los facilitadores de pago se inscriben en el BCRP (Circular 0027-2022) [13].
- Desde el **01-01-2027** rige el Reglamento del Servicio de Aceptación de Pagos (Circular 0026-2026-BCRP). Adquirentes y facilitadores pasan a ser **"Aceptadores de Pagos"**, con obligaciones de [14]:
  - separar y conciliar los fondos de los comercios;
  - evaluar a cada comercio (KYC);
  - liquidar en plazos máximos;
  - firmar contratos con contenido mínimo;
  - aplicar el régimen de sanciones.
- **Si Hyper cobra y luego reparte, entra en ese régimen. Si cada minimarket cobra con sus propias credenciales y Hyper solo integra la tecnología, queda fuera.** *(Umbrales y exclusiones no verificados: confirmar con un abogado antes del marketplace con pago único.)*

## 4. Recomendación

### A. Suscripción SaaS → **Culqi** ✅
- MultiFarma ya tiene el cliente de Culqi, la sincronización de suscripciones y los planes con límites. Se portan.
- Las suscripciones son solo con tarjeta: para minimarkets que pagan con Yape, flujo de **pago manual del mes** (Yape o link de pago) que root registra, como ya prevé MultiFarma.
- No verificamos que los webhooks de Culqi vengan firmados: **toda confirmación se consulta a la API**, nunca se confía en el aviso entrante.

### B. Venta online del minimarket → **cada tenant con sus propias credenciales; Culqi primero, Izipay después**
- Contrato `PaymentGatewayContract` por tenant, con llaves cifradas en la ficha del minimarket (mismo patrón que la ficha fiscal de MultiFarma).
- **Driver 1: Culqi.** Yape y tarjeta en el mismo checkout, acepta RUC 10 y reutiliza el código existente. Debilidad: cada bodega crea su cuenta y pega sus llaves (no hay onboarding por OAuth).
- **Driver 2: Izipay.** Repo oficial de Laravel, IPN firmada y Plin por QR, para minimarkets que trabajan con Interbank.
- **Hasta tener pasarela, se mantiene el flujo actual**: Yape o Plin al número del negocio, captura y número de operación, aprobación del personal. Ya está asegurado (disco privado, expiración, CAPTCHA).
- **Marketplace con varias tiendas**: en el MVP, un cobro por tienda. Más adelante, Mercado Pago Split 1:1 es el único con split documentado; antes hay que confirmar su cobertura en Perú y sus tarifas.

### C. Mostrador → **sin integración en vivo; registrar medio y referencia**
- Yape o Plin con el **QR propio del negocio**: lo más barato.
- Tarjetas: un POS de pago único sin mensualidad (CulqiFull o Izi de Izipay) o Tap to Phone para comercios muy pequeños.
- No encontramos APIs documentadas para que el POS de Hyper dispare cobros en esos terminales *(no verificado; Mercado Pago Point sí tiene pagos presenciales integrables)*. El terminal funciona aparte, y en la caja el cajero elige el medio de pago e ingresa el número de operación. Así el arqueo de caja cuadra por medio de pago.

## 5. Cambios de modelo previstos

- `payments` (ya contemplada en [02](02-modelo-de-datos.md)): una venta puede tener **varios pagos** (parte en efectivo y parte con Yape), cada uno con medio, monto, referencia, quién lo verificó y cuándo.
- `tenant_payment_settings`: proveedor, llaves cifradas, modo prueba o producción, medios habilitados.
- Webhooks por tenant: `/webhooks/payments/{provider}/{tenant}`, con verificación de firma cuando exista y **confirmación consultando la API** siempre.

## 6. Aclaración: Culqi para el alquiler y para las ventas de cada empresa

**Sí, para los dos, pero con cuentas separadas:**

| | Cuenta de Culqi | Quién recibe el dinero | Qué hace Hyper |
|---|---|---|---|
| Alquiler del servicio (A) | **La de Hyper** | Hyper | Cobra la suscripción mensual o anual |
| Ventas online de cada minimarket (B) | **La de cada minimarket** (su RUC, su cuenta bancaria) | El minimarket, directo | Solo integra: guarda sus llaves cifradas y crea los cargos en su nombre |

Así cada bodega recibe su dinero sin pasar por Hyper, asume sus propios contracargos y Hyper queda fuera del régimen BCRP de 2027. Cada minimarket se afilia a Culqi por su cuenta (la afiliación es gratuita) y pega sus llaves en el panel. Hasta que lo haga, sigue vendiendo con Yape o Plin a su número y captura del pago, como hoy.

## 7. Decisiones pendientes

1. Confirmar con Culqi la tasa para el rubro supermercados/bodegas y si un SaaS puede gestionar varias cuentas de comercio.
2. ¿Se ofrece Izipay desde el inicio o solo Culqi?
3. Consulta legal antes del marketplace con pago único (régimen BCRP 2027).

## Fuentes

[1] https://culqi.com/precios · [2] https://www.culqi.com/static/files/tarifario_abril_26.pdf · [3] https://www.bbva.pe/empresas/productos/cobros-y-pagos/soluciones-de-pago/izipay.html, https://www.global66.com/blog/?p=16245 · [4] https://www.bbva.pe/pymes/productos/cobros/pasarela-de-pagos.html · [5] https://www.mercadopago.com.pe/developers/en/docs/checkout-api/integration-configuration/yape · [6] https://jentic.com/apis/swaggerhub.visanetperu/api-create-transaction-yape.md · [7] https://culqi.com/es/documentacion/pagos-online/recurrencia/suscripciones/resumen · [8] https://www.bbva.pe/content/dam/public-web/peru/documents/empresas/cobros-y-pagos/soluciones-de-pago/Manual_de_Integracion_Recurrente_API.pdf · [9] https://www.mercadopago.com.pe/developers/en/docs/split-payments/integration-configuration · [10] https://github.com/izipay-pe/Server-PaymentForm-Laravel · [11] https://www.mercadopago.com/developers/es/docs/your-integrations/notifications/webhooks · [12] https://www.peru-retail.com/yape-cobrara-comision-del-2-95-a-partir-del-1-de-mayo-a-quienes-y-como-se-aplicara/ · [13] https://www.bcrp.gob.pe/docs/Transparencia/Normas-Legales/Circulares/2022/circular-0027-2022-bcrp.pdf · [14] https://www.cuatrecasas.com/es/global/financiero/art/bcrp-aprueba-reglamento-servicio-aceptacion-pagos

## 8. Estado de la integración (2026-11-27)

Lista para probar en local; falta solo la cuenta de Culqi de cada minimarket.

- **Llaves por minimarket**: `payment_gateway_settings` (RLS); la secreta se guarda cifrada y nunca vuelve al navegador. Se pegan en *Ajustes → Pagos en línea* (`/settings/payments`, administración general). Se valida el formato `pk_/sk_` y que ambas sean del mismo modo (prueba o producción).
- **Cobro**: `App\Payments\CulqiGateway` llama a `POST /v2/charges` con la llave secreta, en céntimos y PEN, y verifica que el monto devuelto sea el cobrado. El token (`tkn_…` o `ype_…` de Yape) lo genera Culqi Checkout en el navegador con la llave pública, que el storefront recibe en `GET /api/storefront/branches` (`meta.payments`).
- **Checkout**: `payment_token` + `payer_email`. El pedido aparta el stock primero; el cargo se hace después, fuera de la transacción. Si la pasarela rechaza o no responde, el pedido pasa a *rechazado* y el stock vuelve (402 con el mensaje para el cliente). Si se aprueba, se guarda `payment_reference` y `paid_at`.
- **Probar en local sin cuenta**: `PAYMENTS_DRIVER=fake` (no se permite en producción). Cualquier token aprueba; uno con `declined` se rechaza y uno con `timeout` simula que la pasarela no responde.
- **Probar con la cuenta de prueba de Culqi**: `PAYMENTS_DRIVER=culqi` y las llaves `pk_test_`/`sk_test_` en la ficha. Tarjetas de prueba en la documentación de Culqi.
- **Pendiente**: el botón de Culqi Checkout en el carrito del storefront (script `CULQI_CHECKOUT_JS`), los webhooks (con confirmación consultando la API) y el cobro de la suscripción de Hyper (cuenta de Hyper, §4.A).
