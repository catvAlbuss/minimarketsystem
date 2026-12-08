/** Tipos compartidos de la caja (punto de venta). Los precios y el stock los decide el servidor. */
export type PosProduct = {
    id: number;
    code: string;
    name: string;
    description: string;
    image?: string | null;
    unit_price: number;
    /** Precio al público: IGV incluido y promoción aplicada (lo calcula el servidor). */
    final_price: number;
    promotion_discount: number;
    stock: number;
    /** Desde cuántas unidades se avisa que queda poco (lo define cada producto). */
    low_stock_at?: number;
    category?: { id: number; name: string };
    /** Paquetes (six pack, caja) con el precio que cobra el servidor (docs/04 §11). */
    sale_presentations?: PosPresentation[];
};

export type PosPresentation = {
    id: number;
    name: string;
    units: number;
    price: number;
};

export type PosCartItem = PosProduct & {
    /** Producto + presentación: la unidad y el six pack del mismo producto son líneas distintas. */
    line_key: string;
    presentation: PosPresentation | null;
    /** Precio de una unidad suelta: hace falta para pasar la línea de six pack a unidad. */
    unit_final_price: number;
    /** Cuántas se pueden llevar en esta línea con el stock que dejan las demás del mismo producto. */
    max_quantity: number;
    cart_quantity: number;
    cart_total: number;
};

export const lineKey = (
    productId: number,
    presentation: PosPresentation | null,
): string => `${productId}:${presentation?.id ?? 0}`;

export type PosCustomer = {
    id: number;
    dni: string;
    name: string;
    last_name: string;
};

export type PaymentMethod = 'cash' | 'card' | 'yape' | 'plin';

/** Pocas unidades: se avisa con color y texto antes de que se agote. */
export const LOW_STOCK = 5;

const money = new Intl.NumberFormat('es-PE', {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
});

/** "S/ 12.50": el símbolo separado de la cifra para que la cifra se lea grande. */
export const amount = (value: number | string): string =>
    money.format(Number(value) || 0);

/**
 * Texto en tono de estado con contraste AA en claro y en oscuro: el tono se mezcla con el color del
 * texto (más oscuro de día, más claro de noche) en lugar de usarse puro sobre el fondo.
 */
export const toneText = {
    success: 'text-[color-mix(in_oklch,var(--success)_72%,var(--foreground))]',
    warning: 'text-[color-mix(in_oklch,var(--warning)_62%,var(--foreground))]',
    destructive:
        'text-[color-mix(in_oklch,var(--destructive)_78%,var(--foreground))]',
} as const;
