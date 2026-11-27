<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { Bell, BellOff, CheckCheck } from 'lucide-vue-next';
import { computed } from 'vue';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';

/** Campana: avisos del personal (p. ej. pedidos online por confirmar). Abrir uno lo marca leído. */
type Notice = { id: string; message: string; read: boolean; at: string | null };

const page = usePage();
const data = computed(
    () =>
        page.props.notifications as {
            unread: number;
            latest: Notice[];
        } | null,
);

const ago = (iso: string | null) => {
    if (!iso) return '';
    const minutes = Math.round((Date.now() - new Date(iso).getTime()) / 60000);
    if (minutes < 1) return 'ahora';
    if (minutes < 60) return `hace ${minutes} min`;
    const hours = Math.round(minutes / 60);

    return hours < 24 ? `hace ${hours} h` : `hace ${Math.round(hours / 24)} d`;
};

const readAll = () =>
    router.post('/notifications/read-all', {}, { preserveScroll: true });
</script>

<template>
    <DropdownMenu v-if="data">
        <DropdownMenuTrigger
            class="relative grid size-11 place-items-center rounded-lg text-muted-foreground hover:bg-accent hover:text-foreground"
            :aria-label="
                data.unread > 0
                    ? `Notificaciones: ${data.unread} sin leer`
                    : 'Notificaciones'
            "
        >
            <Bell class="size-5" />
            <span
                v-if="data.unread > 0"
                class="absolute top-1.5 right-1.5 grid min-w-5 place-items-center rounded-full bg-now px-1 text-[0.7rem] font-bold text-now-foreground"
                >{{ data.unread > 9 ? '9+' : data.unread }}</span
            >
        </DropdownMenuTrigger>
        <DropdownMenuContent align="end" class="w-80 p-0">
            <div class="flex items-center justify-between border-b px-4 py-3">
                <p class="plate-title text-lg">Avisos</p>
                <button
                    v-if="data.unread > 0"
                    type="button"
                    class="inline-flex min-h-9 items-center gap-1 rounded-md px-2 text-sm font-semibold text-brand hover:bg-accent"
                    @click="readAll"
                >
                    <CheckCheck class="size-4" /> Marcar leídos
                </button>
            </div>
            <p
                v-if="data.latest.length === 0"
                class="flex flex-col items-center gap-2 px-4 py-8 text-center text-sm text-muted-foreground"
            >
                <BellOff class="size-6" />
                No tienes avisos por ahora.
            </p>
            <ul v-else class="max-h-96 divide-y overflow-y-auto">
                <li v-for="notice in data.latest" :key="notice.id">
                    <Link
                        :href="`/notifications/${notice.id}`"
                        class="flex gap-3 px-4 py-3 hover:bg-accent"
                    >
                        <span
                            aria-hidden="true"
                            class="mt-1.5 size-2 shrink-0 rounded-full"
                            :class="notice.read ? 'bg-transparent' : 'bg-now'"
                        />
                        <span class="min-w-0">
                            <span
                                class="block text-sm"
                                :class="
                                    notice.read
                                        ? 'text-muted-foreground'
                                        : 'font-semibold'
                                "
                                >{{ notice.message }}</span
                            >
                            <span class="text-xs text-muted-foreground">{{
                                ago(notice.at)
                            }}</span>
                        </span>
                    </Link>
                </li>
            </ul>
        </DropdownMenuContent>
    </DropdownMenu>
</template>
