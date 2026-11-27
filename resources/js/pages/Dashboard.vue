<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { computed } from 'vue';
import CashierView from '@/components/dashboard/CashierView.vue';
import type { CashierData } from '@/components/dashboard/CashierView.vue';
import ExecutiveView from '@/components/dashboard/ExecutiveView.vue';
import type { ExecutiveData } from '@/components/dashboard/ExecutiveView.vue';
import LogisticsView from '@/components/dashboard/LogisticsView.vue';
import type { LogisticsData } from '@/components/dashboard/LogisticsView.vue';
import AppLayout from '@/layouts/AppLayout.vue';

/**
 * Inicio según el rol (lo decide el servidor): gerencia y administración ven si el negocio es
 * rentable; caja, su turno y el botón de vender; logística, lo que falta y lo que viene.
 */
const props = defineProps<{
    view: 'executive' | 'cashier' | 'logistics';
    executive: ExecutiveData | null;
    cashier: CashierData | null;
    logistics: LogisticsData | null;
    branches: { id: number; name: string; state: string }[];
    roleLabel: string;
    userName: string;
}>();

const branchIds = computed(() => props.branches.map((branch) => branch.id));
</script>

<template>
    <Head title="Inicio" />

    <AppLayout
        :breadcrumbs="[{ title: `Inicio · ${roleLabel}`, href: '/dashboard' }]"
    >
        <div class="animate-rise">
            <ExecutiveView
                v-if="view === 'executive' && executive"
                :data="executive"
                :branch-ids="branchIds"
                :user-name="userName"
            />
            <CashierView
                v-else-if="view === 'cashier' && cashier"
                :data="cashier"
                :user-name="userName"
            />
            <LogisticsView
                v-else-if="view === 'logistics' && logistics"
                :data="logistics"
                :branches="branches"
                :user-name="userName"
            />
        </div>
    </AppLayout>
</template>
