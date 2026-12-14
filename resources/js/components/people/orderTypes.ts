/** Pedido del cliente tal como lo envía el servidor en Mi cuenta, Mis pedidos, comprobantes y envíos. */
export type CustomerOrderItem = {
    id: number;
    quantity: number | string;
    sub_total: number | string;
    product: {
        name: string;
        code?: string | null;
        image?: string | null;
    } | null;
};

export type CustomerOrder = {
    id: number;
    voucher_number: string | null;
    voucher?: string | null;
    total: number | string;
    status: string;
    delivery_type: 'store' | 'delivery' | string;
    payment_method?: string | null;
    payments?: { method: string; amount: number }[] | null;
    created_at: string;
    customer_address?: string | null;
    delivery_distance?: number | string | null;
    delivery_fee?: number | string | null;
    sale_details?: CustomerOrderItem[];
    user?: { name: string } | null;
    /** Pedidos online: enlace de seguimiento sin cuenta (/pedido/{token}). */
    tracking_token?: string | null;
};

/** Paginación del servidor (paginate de Laravel); los campos que no lleguen quedan en null. */
export type CustomerOrderPage = {
    data: CustomerOrder[];
    prev_page_url?: string | null;
    next_page_url?: string | null;
};
