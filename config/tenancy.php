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

    // Subdominios que nunca son un minimarket (plataforma, marketplace, servicios).
    'reserved_slugs' => [
        'www', 'admin', 'api', 'app', 'panel', 'negocios', 'mail', 'soporte', 'status',
        'cdn', 'static', 'assets', 'multifarma', 'hyper',
    ],

    // Segundos que se cachea la resolución host → tenant (se invalida al cambiar dominios).
    'domain_cache_seconds' => (int) env('TENANCY_DOMAIN_CACHE_SECONDS', 300),
];
