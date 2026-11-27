import { onBeforeUnmount, onMounted } from 'vue';

/**
 * Lector de código de barras USB/Bluetooth (docs/04 §2). Las pistolas se comportan como un teclado:
 * "escriben" el código muy rápido y terminan con Enter. Se reconoce una ráfaga (≥ 4 caracteres con menos
 * de 50 ms entre teclas) aunque el foco no esté en el buscador; lo que escribe una persona no se toma
 * como escaneo. Si el foco está en otro campo (cliente, cantidad), la ráfaga no se escribe en él.
 */
export function useBarcodeScanner(
    onScan: (code: string) => void,
    options: { minLength?: number; maxGapMs?: number } = {},
) {
    const minLength = options.minLength ?? 4;
    const maxGapMs = options.maxGapMs ?? 50;
    let buffer = '';
    let lastKeyAt = 0;

    const isTypingField = (target: EventTarget | null) =>
        target instanceof HTMLElement &&
        (target.tagName === 'TEXTAREA' ||
            target.isContentEditable ||
            (target.tagName === 'INPUT' &&
                !target.hasAttribute('data-scan-target')));

    const onKeydown = (event: KeyboardEvent) => {
        const now = performance.now();
        const fast = now - lastKeyAt < maxGapMs;
        lastKeyAt = now;

        if (event.key === 'Enter') {
            if (buffer.length >= minLength && fast) {
                const code = buffer;
                buffer = '';
                // El campo con data-scan-target (el buscador de la caja) maneja su propio Enter.
                if (
                    !(event.target instanceof HTMLElement) ||
                    !event.target.hasAttribute('data-scan-target')
                ) {
                    event.preventDefault();
                    onScan(code);
                }

                return;
            }
            buffer = '';

            return;
        }

        if (event.key.length !== 1 || event.ctrlKey || event.metaKey) {
            return;
        }

        buffer = fast || buffer === '' ? buffer + event.key : event.key;

        // Ráfaga de escáner sobre otro campo: no se escribe ahí.
        if (fast && buffer.length >= 2 && isTypingField(event.target)) {
            event.preventDefault();
        }
    };

    onMounted(() => window.addEventListener('keydown', onKeydown, true));
    onBeforeUnmount(() =>
        window.removeEventListener('keydown', onKeydown, true),
    );
}
