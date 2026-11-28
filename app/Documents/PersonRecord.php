<?php

namespace App\Documents;

/**
 * Datos de una persona por su DNI (RENIEC a través del proveedor de consultas). Solo lo necesario para
 * registrar al cliente: nombres y apellidos.
 */
final readonly class PersonRecord
{
    public function __construct(
        public string $dni,
        public string $names,
        public string $lastNames,
    ) {}

    /** @return array{dni: string, names: string, last_names: string} */
    public function toArray(): array
    {
        return ['dni' => $this->dni, 'names' => $this->names, 'last_names' => $this->lastNames];
    }

    /** @param  array{dni: string, names: string, last_names: string}  $data */
    public static function fromArray(array $data): self
    {
        return new self($data['dni'], $data['names'], $data['last_names']);
    }
}
