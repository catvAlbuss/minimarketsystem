/** Usuario de la sesión tal como llega en auth.user (solo lo que usa la tienda). */
export type StoreUser = {
    name?: string;
    lastname?: string | null;
    email?: string;
    role?: string;
    roles?: string[];
};

/** Cuenta de cliente (no personal): compra en la tienda y ve "Mis pedidos" con su estilo. */
export const isCustomer = (user: StoreUser | null | undefined): boolean =>
    !!user && (user.role === 'cliente' || !!user.roles?.includes('cliente'));
