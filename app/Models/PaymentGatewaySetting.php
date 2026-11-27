<?php

namespace App\Models;

use App\Tenancy\BelongsToTenant;
use App\Tenancy\FlushesTenantCache;
use Illuminate\Database\Eloquent\Model;

/**
 * Credenciales de la pasarela de un minimarket. La llave secreta va cifrada y nunca sale al navegador;
 * el modo (prueba o producción) se deduce del prefijo de la llave (pk_test_/sk_test_ en Culqi).
 */
class PaymentGatewaySetting extends Model
{
    use BelongsToTenant;

    // El catálogo público (sucursales) informa si la tienda cobra en línea: cambiar la pasarela lo invalida.
    use FlushesTenantCache;

    /** @var list<string> */
    public const TENANT_CACHE_AREAS = ['branches'];

    protected $fillable = ['provider', 'public_key', 'secret_key', 'enabled'];

    protected $hidden = ['secret_key'];

    protected function casts(): array
    {
        return ['secret_key' => 'encrypted', 'enabled' => 'boolean'];
    }

    public function isTestMode(): bool
    {
        return str_starts_with((string) $this->secret_key, 'sk_test_') || str_starts_with((string) $this->public_key, 'pk_test_');
    }

    public function isUsable(): bool
    {
        return $this->enabled && filled($this->public_key) && filled($this->secret_key);
    }
}
