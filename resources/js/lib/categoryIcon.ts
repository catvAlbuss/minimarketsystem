import {
    Apple,
    Baby,
    Beef,
    Beer,
    Cookie,
    Croissant,
    CupSoda,
    Egg,
    Fish,
    Milk,
    Package,
    PawPrint,
    ShoppingBasket,
    Snowflake,
    Sparkles,
    SprayCan,
    Wheat,
} from 'lucide-vue-next';
import type { Component } from 'vue';

/**
 * Icono de una categoría por palabras de su nombre: los productos sin foto (casi todos al empezar)
 * se ven como su categoría y no como un cuadro gris. Se usa en la caja y en la tienda online.
 */
const RULES: [RegExp, Component][] = [
    [/cervez|vino|pisco|licor|ron\b/, Beer],
    [/bebid|gaseos|jugo|agua|refresc|chicha/, CupSoda],
    [/l[aá]cte|leche|yogur|queso|mantequ/, Milk],
    [/snack|golosin|galleta|dulce|chocolat/, Cookie],
    [/andin|quinua|cereal|arroz|menestra|harina|fideo|abarrot/, Wheat],
    [/carne|pollo|embutid|chorizo/, Beef],
    [/pescad|marisc|at[uú]n/, Fish],
    [/fruta|verdur|hortaliz/, Apple],
    [/pan\b|panader|pasteler/, Croissant],
    [/huevo/, Egg],
    [/congelad|helad/, Snowflake],
    [/limpiez|detergent|lej[ií]a/, SprayCan],
    [/cuidado|higiene|belleza|personal/, Sparkles],
    [/beb[eé]|pañal/, Baby],
    [/mascota|perro|gato/, PawPrint],
    [/conserva|enlatad/, Package],
];

export function categoryIcon(categoryName?: string | null): Component {
    const name = (categoryName ?? '').toLowerCase();

    return RULES.find(([pattern]) => pattern.test(name))?.[1] ?? ShoppingBasket;
}
