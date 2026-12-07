// Shared TypeScript definitions for purchases and related entities

export interface Provider {
    id: number;
    id_products: number;
    ruc: string;
    company_name: string;
    contact_person: string;
    phone: number;
    address: string;
    email: string;
    category: string;
    description_products: string;
    status: string;
}

// Personal que registra compras (no confundir con User de autenticación en ./auth).
export interface StaffMember {
    id: number;
    name: string;
    lastname: string;
    dni: number;
    phone: number;
    address: string;
    email: string;
    children: number;
    affiliate: string;
    insured: string;
    work_modality: string;
    entry_date: string;
    retention: string;
    entry_to_payroll: string;
    role: string;
    state: string;
}

export type PaymentMethod = 'cash' | 'card' | 'yape' | 'plin';
export type PaymentStatus = 'cancelled' | 'pending' | 'delivered';

export interface Buy {
    id: number;
    id_provider: number;
    id_users: number;
    voucher_number: string;
    total: number;
    payment_method: PaymentMethod;
    payment_status: PaymentStatus;
    date_time: string;
    created_at?: string;
    buy_details_count?: number;
    provider?: Pick<Provider, 'id' | 'company_name'>;
    user?: Pick<StaffMember, 'id' | 'name' | 'lastname'>;
}

export interface BuyDetail {
    id: number;
    id_buys: number;
    id_products: number;
    quantity: number;
    unit_price: number;
    sub_total: number;
    /** Pedido por caja: quantity sigue en unidades (3 cajas x24 = 72). */
    presentation_name?: string | null;
    presentation_units?: number | null;
    buy?: Buy;
    product?: Pick<Product, 'id' | 'code' | 'name'>;
}

export interface Product {
    id: number;
    id_categories: number | null;
    code: string;
    name: string;
    description: string;
    unit_price: number;
    higher_price: number | null;
    stock: number;
    expiration_date: string;
    promotion_discount: number;
    state: 'active' | 'inactive';
    /** Cajas y paquetes en los que se puede pedir (lista de reposición). */
    presentations?: PurchasePack[];
}

/** Caja o paquete de un producto (docs/04 §11): «Caja x24» trae 24 unidades. */
export interface PurchasePack {
    id: number;
    name: string;
    units: number;
}
