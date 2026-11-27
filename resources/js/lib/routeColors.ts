/**
 * Tintas de ruta (letrero de ruta): cada sede toma una por su posición, siempre la misma en chips,
 * series de gráficos y transferencias. El amarillo "ahora" nunca se asigna a una sede.
 */
export const ROUTE_INKS = [
    'var(--route-blue)',
    'var(--route-red)',
    'var(--route-green)',
    'var(--route-orange)',
    'var(--route-purple)',
    'var(--route-teal)',
] as const;

/** Color fijo de una sede: se ordena por id para que no cambie entre pantallas. */
export function routeInk(branchId: number, allBranchIds: number[]): string {
    const index = [...allBranchIds].sort((a, b) => a - b).indexOf(branchId);

    return ROUTE_INKS[(index < 0 ? branchId : index) % ROUTE_INKS.length];
}
