import axios from 'axios';
import { ref, watch } from 'vue';
import ProductsController from '@/actions/App/Http/Controllers/ProductsController';

export type LookupProduct = {
    id: number;
    code: string;
    name: string;
    description: string;
    unit_price: number;
    promotion_discount: number;
    stock: number;
};

/**
 * Búsqueda de productos en el servidor para formularios: trae a lo sumo 20 coincidencias de la
 * sucursal del usuario, en lugar de recibir el catálogo completo en las props (Fase 2.4).
 */
export function useProductLookup(debounceMs = 250) {
    const query = ref('');
    const results = ref<LookupProduct[]>([]);
    const loading = ref(false);
    let timer: ReturnType<typeof setTimeout> | undefined;
    let lastRequest = 0;

    const fetchProducts = async (
        params: Record<string, unknown>,
    ): Promise<LookupProduct[]> => {
        const response = await axios.get(ProductsController.lookup.url(), {
            params,
            headers: { Accept: 'application/json' },
        });

        return response.data.data as LookupProduct[];
    };

    const search = async () => {
        const requestId = ++lastRequest;
        loading.value = true;
        try {
            const found = await fetchProducts({
                search: query.value.trim() || undefined,
            });
            // Una respuesta lenta de una búsqueda anterior no pisa a la última.
            if (requestId === lastRequest) {
                results.value = found;
            }
        } finally {
            if (requestId === lastRequest) {
                loading.value = false;
            }
        }
    };

    watch(query, () => {
        clearTimeout(timer);
        timer = setTimeout(search, debounceMs);
    });

    /** Resuelve productos ya elegidos (p. ej. al editar), sin depender de la búsqueda actual. */
    const findByIds = (ids: number[]): Promise<LookupProduct[]> =>
        ids.length === 0 ? Promise.resolve([]) : fetchProducts({ ids });

    return { query, results, loading, search, findByIds };
}
