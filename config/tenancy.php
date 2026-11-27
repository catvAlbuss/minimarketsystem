<?php

/*
 * Multi-tenant por dominio (docs/01-arquitectura-multitenant.md, ADR-001 a ADR-003).
 *
 * Cada petición resuelve su minimarket (tenant) por el host: {slug}.{base_domain} o un dominio
 * registrado en tenant_domains. PostgreSQL aplica el aislamiento con Row Level Security.
 */
return [

    // Dominio base de la plataforma: los minimarkets viven en {slug}.{base_domain}.
    'base_domain' => env('APP_BASE_DOMAIN', 'hyper.localhost'),

    // Panel de la plataforma Hyper: solo rutas platform.*, sin minimarket ni RLS de tenant.
    'platform_host' => env('PLATFORM_HOST', 'admin.'.env('APP_BASE_DOMAIN', 'hyper.localhost')),

    // 2FA obligatorio para administradores de plataforma (por defecto, solo en producción).
    'platform_require_2fa' => (bool) env('PLATFORM_REQUIRE_2FA', env('APP_ENV') === 'production'),

    // Registro self-service de minimarkets (Fase 3.2): solo rutas signup.*.
    'signup_host' => env('SIGNUP_HOST', 'negocios.'.env('APP_BASE_DOMAIN', 'hyper.localhost')),

    // Plan y días de prueba de un minimarket nuevo.
    'trial_plan' => env('TENANCY_TRIAL_PLAN', 'negocio-mensual'),
    'trial_days' => (int) env('TENANCY_TRIAL_DAYS', 14),

    // Días de gracia tras vencer el periodo sin pago; después la tienda queda en solo lectura.
    'grace_days' => (int) env('TENANCY_GRACE_DAYS', 7),

    // Subdominios que nunca son un minimarket (plataforma, marketplace, servicios).
    'reserved_slugs' => [
        'www', 'admin', 'api', 'app', 'panel', 'negocios', 'mail', 'soporte', 'status',
        'cdn', 'static', 'assets', 'multifarma', 'hyper',
    ],

    // Segundos que se cachea la resolución host → tenant (se invalida al cambiar dominios).
    'domain_cache_seconds' => (int) env('TENANCY_DOMAIN_CACHE_SECONDS', 300),

    /*
     * Proxies de confianza (el proxy de borde del VPS): sin esto, detrás de Caddy todas las peticiones
     * parecen venir de la misma IP y los límites por IP pasan a ser un único cupo para todos los clientes.
     * Lista separada por comas de IPs o CIDR; vacío = no se confía en ningún proxy.
     */
    'trusted_proxies' => array_values(array_filter(array_map('trim', explode(',', (string) env('TRUSTED_PROXIES', ''))))),
];
