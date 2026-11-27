# 03 — Branding por tenant (portada, logo, colores)

> Estado: Borrador · Fecha: 2026-11-27

## 1. Qué puede personalizar cada minimarket

| Elemento | Dónde se ve | Formato |
|----------|-------------|---------|
| Nombre comercial | Storefront, panel, emails, tickets PDF | texto |
| Logo (claro / oscuro) | Header, login, ticket, emails | SVG/PNG/WebP, máx. 1 MB |
| Favicon | Pestaña del navegador | generado desde el logo (32/180/512 px) |
| Portada (hero) | Storefront: carrusel de 1–5 banners con título, subtítulo, CTA y enlace a categoría/promo | WebP 1920×640 + versión móvil 800×800 |
| Color primario | Botones, links, acentos | hex → convertido a OKLCH |
| Color secundario / acento | Badges de oferta, highlights | hex |
| Tipografía | Títulos del storefront | lista curada (3–5 Google Fonts self-hosted) |
| Radio de bordes | Estilo general | `none / sm / md / lg` |
| Textos | Mensaje de bienvenida, horario, redes sociales, WhatsApp | texto |

Se guarda en `tenant_settings.branding` (jsonb) y los archivos en `storage/tenants/{id}/branding/`.

## 2. Implementación del theming

El proyecto ya usa Tailwind v4 + tokens shadcn como variables CSS (`--primary`, `--primary-foreground`, `--accent`, `--radius`… en `resources/css/app.css`). Aprovechamos eso:

1. **Servidor**: `BrandingService::cssVariables(Tenant)` genera un bloque:
   ```html
   <style id="tenant-theme">
     :root { --primary: oklch(0.62 0.19 145); --primary-foreground: oklch(0.99 0 0); --radius: 0.75rem; }
     .dark { --primary: oklch(0.72 0.17 145); }
   </style>
   ```
   Se inyecta en `resources/views/app.blade.php` (antes del CSS de Vite) → sin parpadeo, funciona con SSR.
2. **Derivación automática**: a partir del color primario se calculan `foreground` (blanco/negro según contraste), variante hover y variante para modo oscuro. El dueño elige 1–2 colores, no 20 tokens.
3. **Validación de accesibilidad** al guardar: contraste WCAG AA (≥ 4.5:1 texto, ≥ 3:1 UI). Si no cumple, se ajusta la luminosidad y se avisa.
4. **Cache**: el CSS generado se cachea en Redis (`t{id}:branding:css`) y se invalida al guardar.
5. **Inertia**: `HandleInertiaRequests` comparte `tenant: { name, logo, favicon, branding }` para que los componentes Vue (header, login, storefront) lo usen.
6. **Fuera del navegador**: los mismos datos alimentan el layout de emails (logo + color) y el ticket PDF (`resources/views/pdf/sale_ticket.blade.php`).

## 3. Pantallas

- **Panel → Configuración → Apariencia**: formulario con vista previa en vivo (iframe del storefront con las variables aplicadas en tiempo real antes de guardar).
- **Panel → Configuración → Portada**: gestor de banners (subir, recortar, ordenar con drag & drop, programar fechas).
- **Onboarding** del tenant nuevo: paso "Tu marca" (logo + color) con 6 paletas sugeridas.

## 4. Diseño del storefront

Los patrones de experiencia (encabezado, tarjeta de producto, checkout) siguen a los referentes de retail definidos en [13](13-direccion-de-diseno.md).

El storefront actual (`Welcome.vue` + `components/storefront/*`) se convierte en un **tema base** parametrizable. Para diseñarlo bien usar las skills de diseño (ver [07](07-herramientas-ia-skills-agentes.md)):

1. `impeccable` → definir dirección visual y escribir `DESIGN.md` del tema base.
2. `design-system` → arquitectura de tokens primitivos → semánticos → componente, de modo que el tenant solo toque los primitivos.
3. `ui-ux-pro-max` → paletas sugeridas para retail/alimentos y pares tipográficos.
4. `impeccable` (modo critique/audit) → revisar con 2–3 brandings extremos (color muy claro, muy oscuro, saturado) para garantizar que el tema no se rompe.

## 5. Criterios de aceptación

- Dos minimarkets en `*.hyper.localhost:8020` muestran logos, portadas y colores distintos sin recompilar assets.
- Cambiar el color en el panel se refleja en el storefront en la siguiente carga (< 1 s, sin `npm run build`).
- Ninguna combinación guardada baja de contraste AA (test unitario del servicio de color).
- Email de confirmación de pedido y ticket PDF usan logo y color del tenant.
