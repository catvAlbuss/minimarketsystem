/**
 * Clases de los controles de formulario del panel (input, select, textarea): 44 px de alto, tokens
 * del letrero de ruta y foco siempre visible. Un solo lugar para que todos los formularios se vean igual.
 */
export const controlClass =
    'h-11 w-full min-w-0 rounded-md border border-input bg-card px-3 text-base text-foreground shadow-xs transition-[border-color,box-shadow] placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/35 focus-visible:outline-none disabled:cursor-not-allowed disabled:bg-muted disabled:text-muted-foreground aria-invalid:border-destructive';

export const textareaClass =
    'min-h-24 w-full min-w-0 rounded-md border border-input bg-card px-3 py-2.5 text-base text-foreground shadow-xs transition-[border-color,box-shadow] placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/35 focus-visible:outline-none disabled:cursor-not-allowed disabled:bg-muted';

/** Botón principal del área (crear, guardar): la acción evidente de cada pantalla. */
export const primaryButtonClass =
    'inline-flex h-11 items-center justify-center gap-2 rounded-md bg-brand px-4 text-base font-semibold text-brand-foreground shadow-xs transition-[background-color,transform] hover:bg-brand/90 active:translate-y-px disabled:pointer-events-none disabled:opacity-60';

export const secondaryButtonClass =
    'inline-flex h-11 items-center justify-center gap-2 rounded-md border border-input bg-card px-4 text-base font-medium text-foreground transition-colors hover:bg-accent disabled:pointer-events-none disabled:opacity-60';

/** Acción de fila (Editar, Ver, Eliminar): icono con texto, 44 px. */
export const rowActionClass =
    'inline-flex h-11 min-w-11 items-center justify-center gap-1.5 rounded-md px-3 text-sm font-medium text-foreground transition-colors hover:bg-accent disabled:pointer-events-none disabled:opacity-50';

export const dangerRowActionClass =
    'inline-flex h-11 min-w-11 items-center justify-center gap-1.5 rounded-md px-3 text-sm font-medium text-destructive transition-colors hover:bg-destructive/10 disabled:pointer-events-none disabled:opacity-50';
