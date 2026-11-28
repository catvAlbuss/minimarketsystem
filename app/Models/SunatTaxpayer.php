<?php

namespace App\Models;

use App\Documents\CompanyRecord;
use Illuminate\Database\Eloquent\Model;

/**
 * Fila del padrón reducido del RUC de SUNAT. Tabla de plataforma (sin tenant, sin RLS): son datos
 * públicos y la carga nocturna la mantiene; la aplicación solo la lee.
 *
 * @property string $ruc
 * @property string $name
 * @property string $status
 * @property string $domicile_condition
 * @property string|null $ubigeo
 * @property string|null $address
 */
class SunatTaxpayer extends Model
{
    protected $primaryKey = 'ruc';

    protected $keyType = 'string';

    public $incrementing = false;

    public $timestamps = false;

    protected $guarded = [];

    public function toRecord(): CompanyRecord
    {
        return new CompanyRecord($this->ruc, $this->name, $this->status, $this->domicile_condition, $this->address, $this->ubigeo);
    }
}
