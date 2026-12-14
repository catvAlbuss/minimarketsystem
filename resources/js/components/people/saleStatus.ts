/**
 * Estados de una venta o pedido en palabras del mostrador y del cliente. `tone` decide el color y
 * `stamp` marca los estados que se estampan (anulado, rechazado, expirado): no desaparecen.
 */
export type SaleTone = 'done' | 'now' | 'moving' | 'void';

export type SaleStatusInfo = { label: string; tone: SaleTone; stamp?: string };

const STATUSES: Record<string, SaleStatusInfo> = {
    completed: { label: 'Completada', tone: 'done' },
    delivered: { label: 'Entregada', tone: 'done' },
    pending_activation: { label: 'Falta validar el pago', tone: 'now' },
    pending: { label: 'Pendiente', tone: 'now' },
    processing: { label: 'En preparación', tone: 'moving' },
    shipped: { label: 'Enviada', tone: 'moving' },
    in_transit: { label: 'En camino', tone: 'moving' },
    out_for_delivery: { label: 'En reparto', tone: 'moving' },
    rejected: { label: 'Rechazada', tone: 'void', stamp: 'Rechazada' },
    expired: { label: 'Expirada', tone: 'void', stamp: 'Expirada' },
    cancelled: { label: 'Anulada', tone: 'void', stamp: 'Anulada' },
    voided: { label: 'Anulada', tone: 'void', stamp: 'Anulada' },
};

export const saleStatus = (status: string): SaleStatusInfo =>
    STATUSES[status] ?? { label: status, tone: 'moving' };

/** Opciones del filtro de estado del historial (las que el servidor guarda). */
export const SALE_STATUS_FILTERS: Record<string, string> = {
    completed: 'Completada',
    pending_activation: 'Falta validar el pago',
    processing: 'En preparación',
    shipped: 'Enviada',
    in_transit: 'En camino',
    delivered: 'Entregada',
    rejected: 'Rechazada',
    expired: 'Expirada',
};

export const PAYMENT_LABELS: Record<string, string> = {
    cash: 'Efectivo',
    card: 'Tarjeta',
    yape: 'Yape',
    plin: 'Plin',
};

export const paymentLabel = (method: string | null | undefined): string =>
    method ? (PAYMENT_LABELS[method] ?? method) : '—';

/** Pago de una venta; si fue dividido: "Yape S/ 10.00 + Efectivo S/ 8.50". */
export const salePaymentLabel = (sale: {
    payment_method?: string | null;
    payments?: { method: string; amount: number | string }[] | null;
}): string =>
    sale.payments?.length
        ? sale.payments
              .map(
                  (part) =>
                      `${paymentLabel(part.method)} S/ ${Number(part.amount).toFixed(2)}`,
              )
              .join(' + ')
        : paymentLabel(sale.payment_method);

export const voucherLabel = (voucher: string | null | undefined): string =>
    ({ ticket: 'Boleta', invoice: 'Factura', receipt: 'Recibo' })[
        voucher ?? ''
    ] ?? 'Comprobante';

/** "27 nov. 2026, 14:05" en hora de Lima del navegador. */
export const formatDateTime = (value: string | null | undefined): string =>
    value
        ? new Date(value).toLocaleString('es-PE', {
              day: 'numeric',
              month: 'short',
              year: 'numeric',
              hour: '2-digit',
              minute: '2-digit',
          })
        : '—';
