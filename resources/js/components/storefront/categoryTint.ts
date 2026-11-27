/**
 * Tinta estable por categoría para los fondos de los productos sin foto y los accesos de la
 * portada. Sale de las tintas de ruta del sistema (nunca de un hex suelto) y se mezcla con la
 * tarjeta, así funciona en claro y oscuro y con cualquier color de marca.
 */
const TINTS = [
    'var(--route-teal)',
    'var(--route-orange)',
    'var(--route-green)',
    'var(--route-purple)',
    'var(--route-blue)',
    'var(--route-red)',
] as const;

export const categoryTint = (categoryId?: number | null): string =>
    TINTS[Math.abs(categoryId ?? 0) % TINTS.length];

/** Variables CSS para pintar un bloque con la tinta de su categoría (ver `.tinted` en los componentes). */
export const tintStyle = (categoryId?: number | null) => ({
    '--tint': categoryTint(categoryId),
});
