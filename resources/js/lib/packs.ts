/**
 * Cajas y paquetes de un producto (docs/04 §11): el stock siempre está en unidades; esto solo lo
 * muestra como lo cuenta el dueño en el almacén («7 Six pack + 4 u.»).
 */
export type PackSize = { name: string; units: number };

/**
 * Stock en cajas y paquetes, de la más grande a la más chica, y lo que sobra en unidades. Devuelve null
 * si no hay paquetes o si no alcanza ni para el más chico (ahí basta el número de unidades).
 */
export const stockBreakdown = (
    units: number,
    packs: PackSize[] | null | undefined,
): string | null => {
    const sizes = (packs ?? [])
        .filter((pack) => Number(pack.units) > 1)
        .sort((a, b) => Number(b.units) - Number(a.units));
    let rest = Math.max(0, Math.floor(Number(units) || 0));
    if (sizes.length === 0 || rest < Number(sizes[sizes.length - 1].units)) {
        return null;
    }

    const parts: string[] = [];
    for (const pack of sizes) {
        const count = Math.floor(rest / Number(pack.units));
        if (count > 0) {
            parts.push(`${count} ${pack.name}`);
            rest -= count * Number(pack.units);
        }
    }
    if (rest > 0) {
        parts.push(`${rest} u.`);
    }

    return parts.join(' + ');
};
