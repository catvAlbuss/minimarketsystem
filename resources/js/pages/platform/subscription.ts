// Etiquetas compartidas de las páginas de plataforma.
export const subscriptionLabels: Record<
    string,
    { label: string; tone: string }
> = {
    trialing: {
        label: 'Prueba',
        tone: 'bg-sky-100 text-sky-800 dark:bg-sky-950 dark:text-sky-200',
    },
    active: {
        label: 'Vigente',
        tone: 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-200',
    },
    past_due: {
        label: 'En gracia',
        tone: 'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-200',
    },
    suspended: {
        label: 'Solo lectura',
        tone: 'bg-red-100 text-red-800 dark:bg-red-950 dark:text-red-200',
    },
    cancelled: {
        label: 'Cancelada',
        tone: 'bg-slate-200 text-slate-700 dark:bg-slate-800 dark:text-slate-300',
    },
};

export const formatDate = (value: string | null | undefined): string =>
    value
        ? new Date(value).toLocaleDateString('es-PE', {
              day: '2-digit',
              month: 'short',
              year: 'numeric',
          })
        : '—';
