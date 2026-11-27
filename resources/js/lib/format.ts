// Formato peruano para montos, cantidades y fechas. PostgreSQL devuelve los agregados
// (SUM, COUNT) como texto: estas funciones aceptan número o texto.

const money = new Intl.NumberFormat('es-PE', {
    style: 'currency',
    currency: 'PEN',
    minimumFractionDigits: 2,
});

const integer = new Intl.NumberFormat('es-PE', { maximumFractionDigits: 0 });

export const toNumber = (value: number | string | null | undefined): number => {
    const parsed = typeof value === 'number' ? value : Number(value ?? 0);

    return Number.isFinite(parsed) ? parsed : 0;
};

export const formatMoney = (
    value: number | string | null | undefined,
): string => money.format(toNumber(value));

export const formatInteger = (
    value: number | string | null | undefined,
): string => integer.format(toNumber(value));

/** "2026-11-27" → "jue., 27 nov. 2026" (sin desfase de zona horaria). */
export const formatDay = (isoDate: string): string => {
    const [year, month, day] = isoDate.slice(0, 10).split('-').map(Number);

    return new Date(year, month - 1, day).toLocaleDateString('es-PE', {
        weekday: 'short',
        day: 'numeric',
        month: 'short',
        year: 'numeric',
    });
};
