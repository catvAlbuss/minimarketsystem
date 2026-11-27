/**
 * Clases de los campos nativos del panel (input, select, textarea) con los tokens del letrero de
 * ruta: 44 px de alto, foco visible con la marca y error en rojo. Un solo lugar para todas las
 * pantallas de mercadería y compras.
 */
export const fieldClass =
    'h-11 w-full min-w-0 rounded-md border border-input bg-card px-3 text-base text-foreground shadow-xs transition-[border-color,box-shadow] placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/30 focus-visible:outline-none disabled:cursor-not-allowed disabled:bg-muted disabled:text-muted-foreground aria-invalid:border-destructive aria-invalid:ring-destructive/20 sm:text-sm';

/** Etiqueta de campo: corta, en negrita y siempre visible (nunca solo placeholder). */
export const labelClass = 'text-sm font-semibold text-foreground';

/** Ayuda breve debajo del campo. */
export const hintClass = 'text-sm text-muted-foreground';

/** Botón táctil de 44 px (los de shadcn llegan a 40 px). */
export const touchButton = 'h-11 px-4 text-base sm:text-sm';

export const PAYMENT_METHODS: Record<string, string> = {
    cash: 'Efectivo',
    card: 'Tarjeta',
    yape: 'Yape',
    plin: 'Plin',
};

/**
 * Espera a que el panel lateral termine de cerrarse: mientras está abierto atrapa el foco y bloquea
 * los clics fuera, y la alerta de confirmación no se podría usar.
 */
export const afterSheetClose = (): Promise<void> =>
    new Promise((resolve) => setTimeout(resolve, 320));
