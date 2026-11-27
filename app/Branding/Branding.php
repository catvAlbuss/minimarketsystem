<?php

namespace App\Branding;

use App\Models\Tenant;
use Illuminate\Support\Facades\Storage;

/**
 * Marca de un minimarket (docs/03): color principal (hex), logo, portada, lema, WhatsApp y horario.
 * El color de texto sobre la marca se elige por contraste WCAG (blanco o casi negro); un color que no
 * llega a 3:1 contra el fondo blanco se oscurece hasta llegar, para que botones y enlaces se lean.
 */
final class Branding
{
    public const DEFAULT_COLOR = '#1f5fbf';

    /** @param  array<string, mixed>  $data */
    private function __construct(private readonly array $data) {}

    public static function of(?Tenant $tenant): self
    {
        return new self(is_array($tenant?->branding) ? $tenant->branding : []);
    }

    public function color(): string
    {
        $color = (string) ($this->data['primary_color'] ?? '');

        return preg_match('/^#[0-9a-fA-F]{6}$/', $color) === 1 ? strtolower($color) : self::DEFAULT_COLOR;
    }

    /** Color de la marca ajustado para que llegue a 3:1 sobre blanco (botones, enlaces, franjas). */
    public function accessibleColor(): string
    {
        [$r, $g, $b] = self::rgb($this->color());
        for ($i = 0; $i < 20 && self::contrast([$r, $g, $b], [255, 255, 255]) < 3.0; $i++) {
            [$r, $g, $b] = [(int) ($r * 0.9), (int) ($g * 0.9), (int) ($b * 0.9)];
        }

        return sprintf('#%02x%02x%02x', $r, $g, $b);
    }

    /** Texto sobre la marca: el que más contraste tenga. */
    public function foreground(): string
    {
        $brand = self::rgb($this->accessibleColor());

        return self::contrast($brand, [255, 255, 255]) >= self::contrast($brand, [24, 28, 38]) ? '#ffffff' : '#181c26';
    }

    /** Bloque CSS que se inyecta en el <head> antes de los estilos de la app. */
    public function css(): string
    {
        return sprintf(':root{--brand:%s;--brand-foreground:%s}', $this->accessibleColor(), $this->foreground());
    }

    /** @return array<string, string|null> lo que ven el panel y la tienda online */
    public function toArray(): array
    {
        return [
            'primary_color' => $this->color(),
            'logo_url' => $this->url('logo_path'),
            'cover_url' => $this->url('cover_path'),
            'tagline' => $this->text('tagline'),
            'whatsapp' => $this->text('whatsapp'),
            'opening_hours' => $this->text('opening_hours'),
        ];
    }

    private function url(string $key): ?string
    {
        $path = $this->data[$key] ?? null;

        return is_string($path) && $path !== '' ? Storage::disk('public')->url($path) : null;
    }

    private function text(string $key): ?string
    {
        $value = $this->data[$key] ?? null;

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    /** @return array{int, int, int} */
    private static function rgb(string $hex): array
    {
        return [hexdec(substr($hex, 1, 2)), hexdec(substr($hex, 3, 2)), hexdec(substr($hex, 5, 2))];
    }

    /** @param  array{int, int, int}  $a  @param  array{int, int, int}  $b */
    private static function contrast(array $a, array $b): float
    {
        $l1 = self::luminance($a);
        $l2 = self::luminance($b);

        return (max($l1, $l2) + 0.05) / (min($l1, $l2) + 0.05);
    }

    /** @param  array{int, int, int}  $rgb */
    private static function luminance(array $rgb): float
    {
        $channel = function (int $value): float {
            $c = $value / 255;

            return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        };

        return 0.2126 * $channel($rgb[0]) + 0.7152 * $channel($rgb[1]) + 0.0722 * $channel($rgb[2]);
    }
}
