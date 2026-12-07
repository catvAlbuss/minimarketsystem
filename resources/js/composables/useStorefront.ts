import { usePage } from '@inertiajs/vue3';
import type { Ref } from 'vue';
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import StorefrontController from '@/actions/App/Http/Controllers/StorefrontController';
import type { StoreUser } from '@/components/storefront/account';
import { isCustomer } from '@/components/storefront/account';

// ────────────────── Types ──────────────────
export type Branch = {
    id: number;
    name: string;
    address: string;
    opening_time: string;
    closing_time: string;
    lat: number | null;
    lng: number | null;
};

/** Tarifa de delivery vigente (config/storefront.php), enviada por /api/storefront/branches. */
/** Pago en línea del minimarket (GET /api/storefront/branches → meta.payments). */
export type OnlinePayments = {
    online: boolean;
    public_key: string | null;
    test_mode: boolean;
    simulated: boolean;
    checkout_js: string;
};

export type DeliveryConfig = {
    base_fee: number;
    fee_per_km: number;
    min_km: number;
    max_km: number;
    road_factor: number;
};

/** Haversine en km: misma fórmula que App\Support\Geo en el servidor (solo para estimar en pantalla). */
const straightLineKm = (
    lat1: number,
    lng1: number,
    lat2: number,
    lng2: number,
): number => {
    const rad = (deg: number) => (deg * Math.PI) / 180;
    const a =
        Math.sin(rad(lat2 - lat1) / 2) ** 2 +
        Math.cos(rad(lat1)) *
            Math.cos(rad(lat2)) *
            Math.sin(rad(lng2 - lng1) / 2) ** 2;

    return 6371 * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
};

export type Category = {
    id: number;
    name: string;
    description: string;
    branch: { id: number; name: string } | null;
};

export type Product = {
    id: number;
    code: string;
    name: string;
    description: string;
    unit_price: number;
    promotion_discount: number;
    final_price: number;
    // Sin stock exacto (la API pública ya no lo expone): disponibilidad y máximo por pedido.
    availability: 'in_stock' | 'low' | 'out';
    max_quantity: number;
    image: string | null;
    category: { id: number; name: string } | null;
    branch: { id: number; name: string } | null;
    /** Six pack, paquete x20… con su precio del servidor (docs/04 §11). */
    presentations?: StorePack[];
    /** Bebida alcohólica: el checkout pide confirmar la mayoría de edad. */
    is_alcoholic?: boolean;
};

/** Paquete de un producto: «Six pack» trae 6 unidades y cuesta S/ 20. */
export type StorePack = {
    id: number;
    name: string;
    units: number;
    price: number;
};

export type ProductsMeta = {
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
};

export type PromotionItem = {
    id: number;
    name: string;
    image: string | null;
};

export type Promotion = {
    name_promotion: string;
    price: number;
    image: string | null;
    items_count: number;
    items: PromotionItem[];
};

export type CartEntry = {
    /** Producto y presentación: «12:0» es la unidad, «12:5» el paquete 5. */
    key: string;
    product: Product;
    /** null = por unidad. */
    presentation: StorePack | null;
    /** Unidades sueltas o paquetes, según la presentación. */
    quantity: number;
};

/** Clave del carrito: la unidad y cada paquete de un producto van en líneas distintas. */
export const cartKey = (
    productId: number,
    presentationId: number | null = null,
): string => `${productId}:${presentationId ?? 0}`;

/** Precio de una línea del carrito por cada unidad o paquete. */
export const entryPrice = (row: CartEntry): number =>
    Number(row.presentation?.price ?? row.product.final_price);

/** Pedido recién registrado (201 de /api/storefront/checkout): lo que necesita la pantalla de gracias. */
export type PlacedOrder = {
    code: string;
    trackingUrl: string;
    emailed: boolean;
    total: number;
    deliveryType: 'store' | 'delivery';
    branchName: string | null;
    phone: string;
};

/**
 * Errores del servidor por campo, con las claves que devuelve Laravel (customer.phone, branch_id…).
 * `stock` agrupa el 409 de stock insuficiente y `payment` el 402 de la pasarela.
 */
export type CheckoutErrors = Record<string, string>;

/** Datos de contacto que se recuerdan en este equipo para la próxima compra (nunca el DNI/RUC). */
type RememberedContact = {
    name?: string;
    lastName?: string;
    phone?: string;
    email?: string;
    address?: string;
};

/** Celular peruano: 9 dígitos que empiezan con 9 (mismo criterio que CheckoutRequest). */
export const PHONE_PATTERN = /^9\d{8}$/;
export const DNI_PATTERN = /^\d{8}$/;
export const RUC_PATTERN = /^(10|15|17|20)\d{9}$/;
export const EMAIL_PATTERN = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

/** Deja solo los 9 dígitos del celular aunque peguen "+51 987 654 321". */
export const normalizePhone = (raw: string): string => {
    const digits = raw.replace(/\D/g, '');

    return (
        digits.length > 9 && digits.startsWith('51') ? digits.slice(2) : digits
    ).slice(0, 9);
};

// ────────────────── Helper Functions ──────────────────
const buildUrl = (
    path: string,
    params?: Record<string, string | number | boolean>,
): string => {
    const url = new URL(path, window.location.origin);
    if (params) {
        Object.entries(params).forEach(([key, value]) => {
            if (value !== undefined && value !== null && value !== '') {
                url.searchParams.append(key, String(value));
            }
        });
    }
    return url.toString();
};

// ────────────────── Composable ──────────────────
export function useStorefront() {
    const page = usePage();
    const branches = ref<Branch[]>([]);
    const categories = ref<Category[]>([]);
    const products = ref<Product[]>([]);
    const offers = ref<Product[]>([]);
    /** Cuántos productos en oferta hay en total (la banda muestra solo los primeros). */
    const offersTotal = ref(0);
    const promotions = ref<Promotion[]>([]);

    const selectedBranchId = ref<number | null>(null);
    const selectedCategoryId = ref<number | null>(null);
    const search = ref('');
    const currentPage = ref(1);
    const productsMeta = ref<ProductsMeta>({
        current_page: 1,
        last_page: 1,
        per_page: 18,
        total: 0,
    });

    const loadingBranches = ref(false);
    const loadingCatalog = ref(false);
    const loadingPromotions = ref(false);
    const loadingOffers = ref(false);
    /** Falló la carga del catálogo (red o servidor): la portada ofrece reintentar. */
    const catalogError = ref(false);
    const checkoutLoading = ref(false);
    /** Pedido registrado: el carrito muestra el código y el enlace de seguimiento. */
    const placedOrder = ref<PlacedOrder | null>(null);
    /** Error general (sin campo al que pegarlo): conexión, sesión vencida, sistema. */
    const checkoutError = ref('');
    const checkoutErrors = ref<CheckoutErrors>({});

    const cart = ref<Record<string, CartEntry>>({});
    /** Con bebidas alcohólicas en el carrito, el cliente confirma que es mayor de edad. */
    const adultConfirmed = ref(false);
    // 'online' = pagar ahora con tarjeta o Yape a través de Culqi (docs/14).
    const paymentMethod = ref<'cash' | 'card' | 'yape' | 'plin' | 'online'>(
        'cash',
    );
    const onlinePayments = ref<OnlinePayments>({
        online: false,
        public_key: null,
        test_mode: false,
        simulated: false,
        checkout_js: '',
    });
    const voucher = ref<'ticket' | 'invoice'>('ticket');

    const customerDni = ref('');
    const customerName = ref('');
    const customerLastName = ref('');
    const customerEmail = ref('');
    const customerAddress = ref('');
    const customerPhone = ref('');
    /** Recordar nombre, celular, correo y dirección en este equipo (localStorage). */
    const rememberContact = ref(true);
    /** Sede del pedido: se elige en el carrito (paso de entrega); arranca con la de la cabecera. */
    const checkoutBranchId = ref<number | null>(null);

    const deliveryType = ref<'store' | 'delivery'>('store');
    const deliveryDistance = ref<number | ''>('');
    const deliveryConfig = ref<DeliveryConfig>({
        base_fee: 0,
        fee_per_km: 0.5,
        min_km: 1,
        max_km: 15,
        road_factor: 1.3,
    });
    const customerLat = ref<number | null>(null);
    const customerLng = ref<number | null>(null);
    const locatingCustomer = ref(false);
    // CAPTCHA: cada token sirve una vez; tras cada intento se reinicia el widget.
    const captchaToken = ref<string | null>(null);
    const captchaResetKey = ref(0);
    const locationError = ref('');
    const operationNumber = ref('');
    const paymentCapture = ref<File | null>(null);

    // Debounce timer
    let searchTimer: ReturnType<typeof setTimeout> | null = null;

    // Derived
    // El servidor ya filtra las categorías con productos disponibles en la sucursal elegida (ADR-010).
    const filteredCategories = computed(() => categories.value);

    const cartItems = computed(() => Object.values(cart.value));
    const cartHasAlcohol = computed(() =>
        cartItems.value.some((row) => Boolean(row.product.is_alcoholic)),
    );

    const selectedBranch = computed(
        () =>
            branches.value.find((b) => b.id === selectedBranchId.value) ?? null,
    );
    const checkoutBranch = computed(
        () =>
            branches.value.find((b) => b.id === checkoutBranchId.value) ?? null,
    );
    /** La tienda registra su ubicación: el servidor calculará la distancia con la del cliente. */
    const canLocate = computed(
        () =>
            checkoutBranch.value?.lat != null &&
            checkoutBranch.value?.lng != null,
    );
    const customerLocated = computed(
        () => customerLat.value !== null && customerLng.value !== null,
    );

    /** Distancia estimada en km: por ubicación si la hay, si no la indicada por el cliente. */
    const estimatedDistance = computed<number | null>(() => {
        const branch = checkoutBranch.value;
        if (
            customerLocated.value &&
            branch?.lat != null &&
            branch?.lng != null
        ) {
            const km =
                straightLineKm(
                    branch.lat,
                    branch.lng,
                    customerLat.value!,
                    customerLng.value!,
                ) * deliveryConfig.value.road_factor;

            return Math.max(
                Math.round(km * 100) / 100,
                deliveryConfig.value.min_km,
            );
        }

        return typeof deliveryDistance.value === 'number'
            ? deliveryDistance.value
            : null;
    });
    const outOfDeliveryZone = computed(
        () =>
            estimatedDistance.value !== null &&
            estimatedDistance.value > deliveryConfig.value.max_km,
    );
    const deliveryFee = computed(() => {
        if (
            deliveryType.value !== 'delivery' ||
            estimatedDistance.value === null
        )
            return 0;

        return (
            deliveryConfig.value.base_fee +
            estimatedDistance.value * deliveryConfig.value.fee_per_km
        );
    });

    const cartTotal = computed(
        () =>
            cartItems.value.reduce(
                (s, row) => s + row.quantity * entryPrice(row),
                0,
            ) + deliveryFee.value,
    );

    const locateCustomer = () => {
        locationError.value = '';
        if (!('geolocation' in navigator)) {
            locationError.value =
                'Tu navegador no permite compartir la ubicación. Indica la distancia.';
            return;
        }
        locatingCustomer.value = true;
        navigator.geolocation.getCurrentPosition(
            (position) => {
                customerLat.value = Number(position.coords.latitude.toFixed(7));
                customerLng.value = Number(
                    position.coords.longitude.toFixed(7),
                );
                locatingCustomer.value = false;
            },
            () => {
                locationError.value =
                    'No pudimos obtener tu ubicación. Indica la distancia aproximada.';
                locatingCustomer.value = false;
            },
            { enableHighAccuracy: true, timeout: 10000 },
        );
    };
    const cartCount = computed(() =>
        cartItems.value.reduce((sum, row) => sum + row.quantity, 0),
    );

    // ── CSRF helper ──
    const getCsrfToken = (): string =>
        window.document
            .querySelector('meta[name="csrf-token"]')
            ?.getAttribute('content') ?? '';

    // ── Fetchers ──
    const fetchBranches = async () => {
        loadingBranches.value = true;
        try {
            const res = await fetch('/api/storefront/branches', {
                headers: { Accept: 'application/json' },
            });
            const payload = res.ok ? await res.json() : {};
            branches.value = payload.data ?? [];
            if (payload.meta?.delivery)
                deliveryConfig.value = payload.meta.delivery;
            if (payload.meta?.payments)
                onlinePayments.value = payload.meta.payments;
        } catch {
            branches.value = [];
        } finally {
            loadingBranches.value = false;
        }
    };

    const fetchCategories = async () => {
        const params: Record<string, string | number | boolean> = {};
        if (selectedBranchId.value !== null)
            params.branch_id = selectedBranchId.value;
        const res = await fetch(
            buildUrl('/api/storefront/categories', params),
            {
                headers: { Accept: 'application/json' },
            },
        );
        const payload = res.ok ? await res.json() : null;
        categories.value = payload?.data ?? [];
    };

    const fetchProducts = async () => {
        loadingCatalog.value = true;
        catalogError.value = false;
        try {
            const params: Record<string, string | number | boolean> = {
                per_page: 24,
                page: currentPage.value,
            };
            if (selectedBranchId.value !== null)
                params.branch_id = selectedBranchId.value;
            if (selectedCategoryId.value !== null)
                params.category_id = selectedCategoryId.value;
            if (search.value.trim()) params.search = search.value.trim();
            const res = await fetch(
                buildUrl('/api/storefront/products', params),
                {
                    headers: { Accept: 'application/json' },
                },
            );
            if (!res.ok) throw new Error(`HTTP ${res.status}`);
            const payload = await res.json();
            products.value = payload.data ?? [];
            productsMeta.value = payload.meta ?? {
                current_page: 1,
                last_page: 1,
                per_page: 24,
                total: 0,
            };
        } catch {
            catalogError.value = true;
        } finally {
            loadingCatalog.value = false;
        }
    };

    const fetchOffers = async () => {
        loadingOffers.value = true;
        const params: Record<string, string | number | boolean> = {
            per_page: 8,
            // La regla `boolean` de Laravel no acepta el texto "true": se envía 1.
            only_offers: 1,
        };
        if (selectedBranchId.value !== null)
            params.branch_id = selectedBranchId.value;
        if (selectedCategoryId.value !== null)
            params.category_id = selectedCategoryId.value;
        if (search.value.trim()) params.search = search.value.trim();
        try {
            const res = await fetch(
                buildUrl('/api/storefront/products', params),
                { headers: { Accept: 'application/json' } },
            );
            const payload = res.ok ? await res.json() : null;
            offers.value = payload?.data ?? [];
            offersTotal.value = payload?.meta?.total ?? offers.value.length;
        } catch {
            offers.value = [];
            offersTotal.value = 0;
        } finally {
            loadingOffers.value = false;
        }
    };

    const fetchPromotions = async () => {
        loadingPromotions.value = true;
        try {
            const params: Record<string, string | number | boolean> = {};
            if (selectedBranchId.value !== null)
                params.branch_id = selectedBranchId.value;
            const res = await fetch(
                buildUrl('/api/storefront/promotions', params),
                {
                    headers: { Accept: 'application/json' },
                },
            );
            const payload = res.ok ? await res.json() : null;
            promotions.value = payload?.data ?? [];
        } catch {
            promotions.value = [];
        } finally {
            loadingPromotions.value = false;
        }
    };

    const refreshStorefrontData = () => {
        checkoutError.value = '';
        return Promise.all([
            fetchCategories().catch(() => {
                categories.value = [];
            }),
            fetchProducts(),
            fetchOffers(),
            fetchPromotions(),
        ]);
    };

    // ── Cart ──
    /** Artículos de un producto en el carrito: un six pack cuenta como uno (así lo topa el servidor). */
    const articlesOf = (productId: number): number =>
        cartItems.value
            .filter((row) => row.product.id === productId)
            .reduce((sum, row) => sum + row.quantity, 0);

    const addToCart = (
        product: Product,
        presentation: StorePack | null = null,
    ) => {
        placedOrder.value = null;
        // Máximo por pedido online (lo informa el servidor; él vuelve a validarlo).
        if (articlesOf(product.id) >= product.max_quantity) return;
        const key = cartKey(product.id, presentation?.id);
        const existing = cart.value[key];
        if (existing) {
            existing.quantity += 1;
        } else {
            cart.value[key] = { key, product, presentation, quantity: 1 };
        }
    };

    /** Acepta la clave de la línea o el id del producto (su línea por unidad). */
    const lineKey = (target: number | string): string =>
        typeof target === 'number' ? cartKey(target) : target;

    const decreaseFromCart = (target: number | string) => {
        const key = lineKey(target);
        const existing = cart.value[key];
        if (!existing) return;
        if (existing.quantity <= 1) {
            delete cart.value[key];
        } else {
            existing.quantity -= 1;
        }
    };

    const removeFromCart = (target: number | string) => {
        delete cart.value[lineKey(target)];
    };

    /** Unidades sueltas de un producto en el carrito (0 si no está). */
    const quantityOf = (productId: number): number =>
        cart.value[cartKey(productId)]?.quantity ?? 0;

    /** Paquetes de un producto en el carrito. */
    const packQuantityOf = (
        productId: number,
        presentationId: number,
    ): number => cart.value[cartKey(productId, presentationId)]?.quantity ?? 0;

    // ── Pago en línea (Culqi Checkout) ──
    const loadScript = (src: string) =>
        new Promise<void>((resolve, reject) => {
            if (window.document.querySelector(`script[src="${src}"]`)) {
                resolve();
                return;
            }
            const script = window.document.createElement('script');
            script.src = src;
            script.async = true;
            script.onload = () => resolve();
            script.onerror = () =>
                reject(new Error('No se pudo cargar la pasarela de pago.'));
            window.document.head.appendChild(script);
        });

    /**
     * Pide a Culqi el token del pago (tarjeta o Yape). El monto lo cobra el servidor con el total que
     * él calcula; aquí solo se muestra. En local sin cuenta (simulated) el token es de prueba.
     */
    const requestPaymentToken = async (amount: number): Promise<string> => {
        const config = onlinePayments.value;
        if (config.simulated) {
            return 'tkn_test_simulado';
        }
        await loadScript(config.checkout_js);
        const CulqiCheckout = (window as unknown as { CulqiCheckout?: any })
            .CulqiCheckout;
        if (!CulqiCheckout || !config.public_key) {
            throw new Error('La pasarela de pago no está disponible ahora.');
        }

        return new Promise<string>((resolve, reject) => {
            const culqi = new CulqiCheckout(config.public_key, {
                settings: {
                    title:
                        (page.props.tenant as { name?: string } | null)?.name ??
                        'Tienda',
                    currency: 'PEN',
                    amount: Math.round(amount * 100),
                },
                client: { email: customerEmail.value },
                options: {
                    lang: 'auto',
                    installments: false,
                    paymentMethods: { tarjeta: true, yape: true },
                },
            });
            culqi.culqi = () => {
                culqi.close();
                if (culqi.token?.id) {
                    resolve(culqi.token.id as string);
                } else {
                    reject(
                        new Error(
                            culqi.error?.user_message ??
                                'No se completó el pago.',
                        ),
                    );
                }
            };
            culqi.open();
        });
    };

    // ── Datos de contacto: los de la cuenta del cliente y los recordados en este equipo ──
    const tenantSlug =
        (page.props.tenant as { slug?: string } | null)?.slug ?? 'tienda';
    const contactKey = `hyper:contacto:${tenantSlug}`;

    const readRememberedContact = (): RememberedContact => {
        try {
            const raw = window.localStorage.getItem(contactKey);
            const parsed: unknown = raw ? JSON.parse(raw) : null;

            return parsed && typeof parsed === 'object'
                ? (parsed as RememberedContact)
                : {};
        } catch {
            return {};
        }
    };

    const saveContact = () => {
        try {
            if (!rememberContact.value) {
                window.localStorage.removeItem(contactKey);
                return;
            }
            const contact: RememberedContact = {
                name: customerName.value.trim(),
                lastName: customerLastName.value.trim(),
                phone: customerPhone.value,
                email: customerEmail.value.trim(),
                address: customerAddress.value.trim(),
            };
            window.localStorage.setItem(contactKey, JSON.stringify(contact));
        } catch {
            // Modo privado o almacenamiento lleno: la compra no depende de esto.
        }
    };

    /** Rellena solo lo que está vacío: primero la cuenta del cliente, luego lo recordado. */
    const prefillContact = () => {
        const user = page.props.auth?.user as StoreUser | null | undefined;
        const customer = isCustomer(user);
        const remembered = readRememberedContact();
        const fill = (
            target: Ref<string>,
            ...values: (string | undefined | null)[]
        ) => {
            if (target.value.trim() !== '') return;
            target.value =
                values.find((v) => v && v.trim() !== '')?.trim() ?? '';
        };

        fill(customerName, customer ? user?.name : null, remembered.name);
        fill(
            customerLastName,
            customer ? user?.lastname : null,
            remembered.lastName,
        );
        fill(customerEmail, customer ? user?.email : null, remembered.email);
        fill(customerPhone, remembered.phone);
        fill(customerAddress, remembered.address);
    };

    // ── Errores por campo: se borran en cuanto la persona corrige ese dato ──
    const clearErrors = (...keys: string[]) => {
        if (!keys.some((key) => key in checkoutErrors.value)) return;
        const next = { ...checkoutErrors.value };
        keys.forEach((key) => delete next[key]);
        checkoutErrors.value = next;
    };
    const clearOnChange = (source: Ref<unknown>, ...keys: string[]) =>
        watch(source, () => clearErrors(...keys));

    clearOnChange(customerName, 'customer.name', 'customer');
    clearOnChange(customerLastName, 'customer.last_name', 'customer');
    clearOnChange(customerPhone, 'customer.phone', 'customer');
    clearOnChange(customerEmail, 'customer.email', 'payer_email');
    clearOnChange(customerAddress, 'customer.address');
    clearOnChange(customerDni, 'customer.dni', 'document');
    clearOnChange(voucher, 'customer.dni', 'document', 'voucher');
    clearOnChange(checkoutBranchId, 'branch_id', 'stock');
    clearOnChange(
        deliveryType,
        'delivery_type',
        'delivery_distance',
        'customer.address',
    );
    clearOnChange(deliveryDistance, 'delivery_distance');
    clearOnChange(
        customerLat,
        'delivery_distance',
        'customer_lat',
        'customer_lng',
    );
    clearOnChange(operationNumber, 'operation_number');
    clearOnChange(paymentCapture, 'payment_capture');
    clearOnChange(paymentMethod, 'payment', 'payer_email');
    watch(cart, () => clearErrors('items', 'stock', 'branch_id'), {
        deep: true,
    });

    // Sede del pedido: la de la cabecera si la eligieron; si la tienda tiene una sola, esa.
    watch(selectedBranchId, (id) => {
        if (id !== null) checkoutBranchId.value = id;
    });
    watch(branches, (list) => {
        if (list.length === 1) {
            checkoutBranchId.value = list[0].id;
        } else if (
            checkoutBranchId.value !== null &&
            !list.some((b) => b.id === checkoutBranchId.value)
        ) {
            checkoutBranchId.value = selectedBranchId.value;
        }
    });

    /** Primer mensaje de cada campo en un 422 de Laravel. */
    const firstMessages = (errors: unknown): CheckoutErrors => {
        if (!errors || typeof errors !== 'object') return {};

        return Object.fromEntries(
            Object.entries(errors as Record<string, unknown>)
                .map(([key, messages]) => [
                    key,
                    Array.isArray(messages)
                        ? String(messages[0] ?? '')
                        : String(messages ?? ''),
                ])
                .filter(([, message]) => message !== ''),
        );
    };

    // ── Checkout ──
    const checkout = async () => {
        checkoutError.value = '';
        checkoutErrors.value = {};

        if (cartItems.value.length === 0) {
            checkoutError.value = 'Tu carrito está vacío.';
            return;
        }

        checkoutLoading.value = true;
        try {
            const formData = new FormData();
            if (checkoutBranchId.value !== null)
                formData.append('branch_id', String(checkoutBranchId.value));
            formData.append(
                'items',
                JSON.stringify(
                    cartItems.value.map((row) => ({
                        product_id: row.product.id,
                        quantity: row.quantity,
                        ...(row.presentation
                            ? { presentation_id: row.presentation.id }
                            : {}),
                    })),
                ),
            );
            if (paymentMethod.value === 'online') {
                if (!customerEmail.value.trim()) {
                    checkoutErrors.value = {
                        payer_email:
                            'Para pagar en línea escribe tu correo: ahí te llega la constancia del pago.',
                    };
                    return;
                }
                try {
                    // cartTotal ya incluye el delivery; el servidor cobra su propio total.
                    const token = await requestPaymentToken(cartTotal.value);
                    formData.append('payment_method', 'card');
                    formData.append('payment_token', token);
                    formData.append('payer_email', customerEmail.value.trim());
                } catch (error) {
                    checkoutErrors.value = {
                        payment: (error as Error).message,
                    };
                    return;
                }
            } else {
                formData.append('payment_method', paymentMethod.value);
            }
            if (captchaToken.value)
                formData.append('captcha_token', captchaToken.value);
            formData.append('voucher', voucher.value);
            if (cartHasAlcohol.value) {
                formData.append(
                    'adult_confirmed',
                    adultConfirmed.value ? '1' : '0',
                );
            }
            // DNI (boleta, opcional) o RUC (factura): va al comprobante y al contacto del pedido.
            if (customerDni.value)
                formData.append('document', customerDni.value);

            formData.append('delivery_type', deliveryType.value);
            if (deliveryType.value === 'delivery' && customerLocated.value) {
                // El servidor calcula la distancia con esta ubicación y la de la tienda.
                formData.append('customer_lat', String(customerLat.value));
                formData.append('customer_lng', String(customerLng.value));
            } else if (
                deliveryType.value === 'delivery' &&
                deliveryDistance.value !== ''
            ) {
                formData.append(
                    'delivery_distance',
                    String(deliveryDistance.value),
                );
            }

            if (['yape', 'plin'].includes(paymentMethod.value)) {
                if (operationNumber.value)
                    formData.append('operation_number', operationNumber.value);
                if (paymentCapture.value)
                    formData.append('payment_capture', paymentCapture.value);
            }

            formData.append(
                'customer',
                JSON.stringify({
                    name: customerName.value.trim(),
                    last_name: customerLastName.value.trim(),
                    phone: customerPhone.value,
                    ...(customerDni.value ? { dni: customerDni.value } : {}),
                    ...(customerEmail.value.trim()
                        ? { email: customerEmail.value.trim() }
                        : {}),
                    ...(deliveryType.value === 'delivery'
                        ? { address: customerAddress.value.trim() }
                        : {}),
                }),
            );

            const response = await fetch(StorefrontController.checkout.url(), {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': getCsrfToken(),
                    'X-Requested-With': 'XMLHttpRequest',
                },
                credentials: 'same-origin',
                body: formData,
            });

            const contentType = response.headers.get('content-type') ?? '';
            const result = contentType.includes('application/json')
                ? await response.json()
                : null;

            if (!response.ok) {
                const message: string =
                    result?.message ?? 'No pudimos registrar tu pedido.';
                if (response.status === 419) {
                    checkoutError.value =
                        'La página estuvo abierta mucho tiempo. Recárgala e inténtalo otra vez: tu carrito se mantiene si no cierras la pestaña.';
                } else if (response.status === 422) {
                    checkoutErrors.value = firstMessages(result?.errors);
                    if (Object.keys(checkoutErrors.value).length === 0)
                        checkoutError.value = message;
                } else if (response.status === 409) {
                    // Stock insuficiente en la sede elegida: se muestra junto a la sede.
                    checkoutErrors.value = { stock: message };
                } else if (response.status === 402) {
                    checkoutErrors.value = { payment: message };
                } else if (response.status === 429) {
                    checkoutError.value =
                        'Hiciste muchos intentos seguidos. Espera un minuto y vuelve a intentarlo.';
                } else {
                    checkoutError.value = message;
                }
                return;
            }

            const data = result?.data ?? {};
            placedOrder.value = {
                code: String(data.voucher_number ?? `#${data.sale_id ?? ''}`),
                trackingUrl: String(data.tracking_url ?? ''),
                emailed: data.emailed === true,
                total: Number(data.total ?? 0),
                deliveryType: deliveryType.value,
                branchName: checkoutBranch.value?.name ?? null,
                phone: customerPhone.value,
            };
            saveContact();
            cart.value = {};
            adultConfirmed.value = false;
            operationNumber.value = '';
            paymentCapture.value = null;
            await refreshStorefrontData();
        } catch {
            checkoutError.value =
                'No hay conexión. Revisa tu internet e inténtalo otra vez.';
        } finally {
            checkoutLoading.value = false;
            captchaToken.value = null;
            captchaResetKey.value++;
        }
    };

    /** Cierra la pantalla de "pedido recibido" (al seguir comprando o agregar algo nuevo). */
    const clearPlacedOrder = () => {
        placedOrder.value = null;
    };

    // ── Filters ──
    const setBranch = (id: number | null) => {
        selectedBranchId.value = id;
        selectedCategoryId.value = null;
        currentPage.value = 1;
    };

    const setCategory = (id: number | null) => {
        selectedCategoryId.value = id;
        currentPage.value = 1;
    };

    const setSearch = (q: string) => {
        search.value = q;
    };

    const setPage = (page: number) => {
        currentPage.value = page;
    };

    // ── Watchers ──
    watch([selectedBranchId, selectedCategoryId], async () => {
        if (
            selectedCategoryId.value !== null &&
            !filteredCategories.value.some(
                (c) => c.id === selectedCategoryId.value,
            )
        ) {
            selectedCategoryId.value = null;
        }
        await refreshStorefrontData();
    });

    // Debounced search watcher
    watch(search, () => {
        if (searchTimer) clearTimeout(searchTimer);
        searchTimer = setTimeout(async () => {
            currentPage.value = 1;
            await Promise.all([fetchProducts(), fetchOffers()]);
        }, 400);
    });

    // Page watcher
    watch(currentPage, async () => {
        await fetchProducts();
    });

    onMounted(async () => {
        prefillContact();
        await fetchBranches();
        await refreshStorefrontData();
    });

    return {
        branches,
        categories,
        filteredCategories,
        products,
        offers,
        offersTotal,
        promotions,
        productsMeta,
        selectedBranchId,
        selectedCategoryId,
        search,
        currentPage,
        selectedBranch,
        loadingBranches,
        loadingCatalog,
        loadingPromotions,
        loadingOffers,
        catalogError,
        reloadStorefront: refreshStorefrontData,
        quantityOf,
        packQuantityOf,
        articlesOf,
        adultConfirmed,
        cartHasAlcohol,
        checkoutLoading,
        placedOrder,
        clearPlacedOrder,
        checkoutError,
        checkoutErrors,
        checkoutBranchId,
        checkoutBranch,
        rememberContact,
        cart,
        cartItems,
        cartTotal,
        cartCount,
        paymentMethod,
        onlinePayments,
        voucher,
        customerDni,
        customerName,
        customerLastName,
        customerEmail,
        customerAddress,
        customerPhone,
        deliveryType,
        deliveryDistance,
        operationNumber,
        paymentCapture,
        setBranch,
        setCategory,
        setSearch,
        setPage,
        addToCart,
        decreaseFromCart,
        removeFromCart,
        checkout,
        captchaToken,
        captchaResetKey,
        canLocate,
        customerLocated,
        locatingCustomer,
        locationError,
        locateCustomer,
        estimatedDistance,
        outOfDeliveryZone,
        deliveryFee,
        deliveryConfig,
    };
}

// ────────────────── Horario de la sede ──────────────────
export type StoreClock =
    | { state: 'unknown' }
    | { state: 'open'; remainingMs: number; closesAt: string }
    | { state: 'closed'; opensAt: string; tomorrow: boolean };

const minutesOf = (time: string | null | undefined): number | null => {
    const match = /^(\d{1,2}):(\d{2})/.exec(time ?? '');
    return match ? Number(match[1]) * 60 + Number(match[2]) : null;
};

/**
 * Estado de la sede ahora mismo según su horario (opening_time/closing_time del servidor):
 * abierta con el tiempo que falta para cerrar, o cerrada con la hora a la que abre.
 * Soporta horarios que pasan la medianoche (08:00 a 02:00). Sin horario no inventa nada.
 */
export function useClosingCountdown(branch: Ref<Branch | null>) {
    const now = ref(Date.now());
    let timer: ReturnType<typeof setInterval> | null = null;

    onMounted(() => {
        timer = setInterval(() => {
            now.value = Date.now();
        }, 1000);
    });
    onUnmounted(() => {
        if (timer) clearInterval(timer);
    });

    return computed<StoreClock>(() => {
        const current = branch.value;
        const open = minutesOf(current?.opening_time);
        const close = minutesOf(current?.closing_time);
        if (!current || open === null || close === null || open === close) {
            return { state: 'unknown' };
        }

        // Hora de Lima (UTC−5, sin horario de verano): la sede cierra a su hora, no a la del navegador.
        const DAY = 24 * 60;
        const minuteNow = (((now.value / 60000 - 5 * 60) % DAY) + DAY) % DAY;
        const crossesMidnight = close < open;
        const isOpen = crossesMidnight
            ? minuteNow >= open || minuteNow < close
            : minuteNow >= open && minuteNow < close;
        const hhmm = (minutes: number) =>
            `${String(Math.floor(minutes / 60)).padStart(2, '0')}:${String(minutes % 60).padStart(2, '0')}`;

        if (isOpen) {
            const remainingMinutes = (((close - minuteNow) % DAY) + DAY) % DAY;

            return {
                state: 'open',
                remainingMs: remainingMinutes * 60000,
                closesAt: hhmm(close),
            };
        }

        return {
            state: 'closed',
            opensAt: hhmm(open),
            tomorrow: minuteNow >= open,
        };
    });
}
