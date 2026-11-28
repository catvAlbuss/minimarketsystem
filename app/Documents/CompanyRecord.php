<?php

namespace App\Documents;

/**
 * Contribuyente por su RUC, tal como lo publica SUNAT: razón social, estado (ACTIVO, BAJA…), condición
 * del domicilio (HABIDO, NO HABIDO…) y domicilio fiscal.
 */
final readonly class CompanyRecord
{
    public function __construct(
        public string $ruc,
        public string $name,
        public string $status,
        public string $domicileCondition,
        public ?string $address,
        public ?string $ubigeo,
    ) {}

    /** Se le puede emitir factura sin sorpresas: activo y con domicilio habido. */
    public function canBeInvoiced(): bool
    {
        return $this->status === 'ACTIVO' && $this->domicileCondition === 'HABIDO';
    }

    /** Aviso en palabras simples cuando el RUC no está en regla; null si está bien. */
    public function warning(): ?string
    {
        return match (true) {
            $this->status !== 'ACTIVO' => "Este RUC figura en SUNAT como «{$this->status}»: no se le debería emitir factura.",
            $this->domicileCondition !== 'HABIDO' => "Este RUC figura en SUNAT con domicilio «{$this->domicileCondition}». Confirma los datos antes de facturar.",
            default => null,
        };
    }

    /**
     * @return array{ruc: string, name: string, status: string, domicile_condition: string, address: ?string, can_be_invoiced: bool, warning: ?string}
     */
    public function toArray(): array
    {
        return [
            'ruc' => $this->ruc,
            'name' => $this->name,
            'status' => $this->status,
            'domicile_condition' => $this->domicileCondition,
            'address' => $this->address,
            'can_be_invoiced' => $this->canBeInvoiced(),
            'warning' => $this->warning(),
        ];
    }
}
