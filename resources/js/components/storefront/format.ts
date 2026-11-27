/** Formato de la tienda online: soles con dos decimales y separador peruano. */
const solesFormatter = new Intl.NumberFormat('es-PE', {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
});

export const soles = (amount: number): string =>
    `S/ ${solesFormatter.format(Number(amount) || 0)}`;

/** Solo el número, para componer el precio de cartel (S/ pequeño + cifra grande). */
export const amount = (value: number): string =>
    solesFormatter.format(Number(value) || 0);

/** Enlace de WhatsApp con prefijo de Perú; null si el número no es válido. */
export const whatsappLink = (
    phone: string | null | undefined,
    message?: string,
): string | null => {
    if (!phone || !/^9\d{8}$/.test(phone)) return null;
    const text = message ? `?text=${encodeURIComponent(message)}` : '';

    return `https://wa.me/51${phone}${text}`;
};
