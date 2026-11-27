import { onMounted, onUnmounted, ref } from 'vue';

/**
 * Carrusel con CSS scroll-snap: el dedo desliza y en la PC las flechas avanzan una "página".
 * Expone si hay algo antes o después para deshabilitar las flechas en los extremos.
 */
export function useScrollTrack() {
    const track = ref<HTMLElement | null>(null);
    const canPrev = ref(false);
    const canNext = ref(false);
    let observer: ResizeObserver | null = null;

    const update = () => {
        const el = track.value;
        if (!el) return;
        canPrev.value = el.scrollLeft > 4;
        canNext.value = el.scrollLeft + el.clientWidth < el.scrollWidth - 4;
    };

    const scrollPage = (direction: 1 | -1) => {
        const el = track.value;
        if (!el) return;
        const reduce = window.matchMedia(
            '(prefers-reduced-motion: reduce)',
        ).matches;
        el.scrollBy({
            left: direction * el.clientWidth * 0.9,
            behavior: reduce ? 'auto' : 'smooth',
        });
    };

    onMounted(() => {
        track.value?.addEventListener('scroll', update, { passive: true });
        observer = new ResizeObserver(update);
        if (track.value) observer.observe(track.value);
        update();
    });
    onUnmounted(() => {
        track.value?.removeEventListener('scroll', update);
        observer?.disconnect();
    });

    return { track, canPrev, canNext, scrollPage, update };
}
