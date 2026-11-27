<script setup lang="ts">
import { Form, Head, usePage } from '@inertiajs/vue3';
import { CircleCheck, Store } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import InputError from '@/components/InputError.vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { getInitials } from '@/composables/useInitials';
import { store } from '@/routes/login';
import { request } from '@/routes/password';

defineProps<{
    status?: string;
    canResetPassword: boolean;
    canRegister: boolean;
}>();

type TenantProps = {
    name: string;
    branding?: { logo_url?: string | null; tagline?: string | null } | null;
} | null;

/** La entrada lleva la marca del minimarket (logo y nombre); sin tienda, la de Hyper. */
const page = usePage();
const tenant = computed(() => page.props.tenant as TenantProps);
const storeName = computed(() => tenant.value?.name ?? 'Hyper MiniMarket');
const logoUrl = computed(() => tenant.value?.branding?.logo_url ?? null);
const tagline = computed(() => tenant.value?.branding?.tagline ?? null);
const logoFailed = ref(false);
const host = typeof window === 'undefined' ? '' : window.location.host;

const inputClass = 'h-11 bg-card px-3 text-base md:text-base dark:bg-card';
</script>

<template>
    <Head :title="`Entrar · ${storeName}`" />

    <div
        class="flex min-h-svh items-center justify-center bg-background px-4 py-10"
    >
        <main
            class="w-full max-w-md animate-rise overflow-hidden rounded-lg border border-border bg-card shadow-[0_24px_48px_-24px_color-mix(in_oklch,var(--rail)_35%,transparent)]"
        >
            <!-- Letrero de la tienda: franja de la marca, logo y nombre -->
            <header class="bg-rail px-6 pt-6 pb-5 text-rail-foreground">
                <div class="flex items-center gap-4">
                    <img
                        v-if="logoUrl && !logoFailed"
                        :src="logoUrl"
                        :alt="`Logo de ${storeName}`"
                        class="size-14 shrink-0 rounded-md bg-card object-contain p-1"
                        @error="logoFailed = true"
                    />
                    <span
                        v-else
                        aria-hidden="true"
                        class="plate-title grid size-14 shrink-0 place-items-center rounded-md bg-brand text-2xl text-brand-foreground"
                        >{{ getInitials(storeName) }}</span
                    >
                    <div class="min-w-0">
                        <p class="plate-title text-3xl break-words">
                            {{ storeName }}
                        </p>
                        <p v-if="tagline" class="mt-1 text-sm text-rail-muted">
                            {{ tagline }}
                        </p>
                    </div>
                </div>
                <span
                    aria-hidden="true"
                    class="mt-5 block h-1.5 w-16 rounded-full bg-brand"
                />
            </header>

            <div class="px-6 pt-6 pb-7">
                <h1 class="plate-title text-2xl text-foreground">
                    Entra a tu cuenta
                </h1>
                <p class="mt-1 text-sm text-muted-foreground">
                    Usa el correo y la contraseña que te dieron.
                </p>
                <!-- Cada minimarket tiene su dirección y su personal: decir dónde se está entrando evita
                     intentar con la cuenta de otra tienda. -->
                <p
                    class="mt-3 flex items-start gap-2 rounded-md bg-muted px-3 py-2 text-sm text-foreground"
                >
                    <Store class="mt-0.5 size-4 shrink-0 text-brand" />
                    <span>
                        Estás entrando a
                        <strong>{{ storeName }}</strong>
                        <span
                            class="block text-xs break-all text-muted-foreground"
                            >{{ host }}</span
                        >
                    </span>
                </p>

                <p
                    v-if="status"
                    role="status"
                    class="mt-4 flex items-start gap-2 rounded-md bg-success/12 px-3 py-2.5 text-sm font-medium text-foreground"
                >
                    <CircleCheck
                        class="mt-0.5 size-4 shrink-0 text-success"
                        aria-hidden="true"
                    />
                    {{ status }}
                </p>

                <Form
                    v-bind="store.form()"
                    :reset-on-success="['password']"
                    v-slot="{ errors, processing }"
                    class="mt-5 grid gap-5"
                >
                    <div class="grid gap-1.5">
                        <Label for="email" class="text-sm font-semibold"
                            >Correo</Label
                        >
                        <Input
                            id="email"
                            type="email"
                            name="email"
                            required
                            autofocus
                            :tabindex="1"
                            autocomplete="email"
                            placeholder="tu@correo.com"
                            :class="inputClass"
                            :aria-invalid="!!errors.email || undefined"
                        />
                        <InputError :message="errors.email" />
                    </div>

                    <div class="grid gap-1.5">
                        <div class="flex items-center justify-between gap-3">
                            <Label for="password" class="text-sm font-semibold"
                                >Contraseña</Label
                            >
                            <TextLink
                                v-if="canResetPassword"
                                :href="request()"
                                class="inline-flex min-h-11 items-center text-sm"
                                :tabindex="5"
                            >
                                ¿La olvidaste?
                            </TextLink>
                        </div>
                        <Input
                            id="password"
                            type="password"
                            name="password"
                            required
                            :tabindex="2"
                            autocomplete="current-password"
                            :class="inputClass"
                            :aria-invalid="!!errors.password || undefined"
                        />
                        <InputError :message="errors.password" />
                    </div>

                    <Label
                        for="remember"
                        class="flex min-h-11 cursor-pointer items-center gap-3 text-base font-normal"
                    >
                        <Checkbox
                            id="remember"
                            name="remember"
                            :tabindex="3"
                            class="size-5"
                        />
                        Recordarme en este equipo
                    </Label>

                    <Button
                        type="submit"
                        class="h-12 w-full bg-brand text-base font-semibold text-brand-foreground hover:bg-brand/90"
                        :tabindex="4"
                        :disabled="processing"
                        data-test="login-button"
                    >
                        <Spinner v-if="processing" class="size-5" />
                        {{ processing ? 'Entrando…' : 'Entrar' }}
                    </Button>
                </Form>
            </div>
        </main>
    </div>
</template>
