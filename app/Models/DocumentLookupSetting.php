<?php

namespace App\Models;

use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/**
 * Cuenta de consultas de DNI del minimarket (json.pe o apisperu). El token va cifrado y nunca sale al
 * navegador; cada tienda paga su propio consumo (docs/11 §3).
 *
 * @property string $provider
 * @property string $token
 * @property bool $enabled
 */
class DocumentLookupSetting extends Model
{
    use BelongsToTenant;

    protected $fillable = ['provider', 'token', 'enabled'];

    protected $hidden = ['token'];

    protected function casts(): array
    {
        return ['token' => 'encrypted', 'enabled' => 'boolean'];
    }

    /** "abcd••••wxyz": para reconocer el token guardado sin mostrarlo. */
    public function tokenHint(): string
    {
        $token = (string) $this->token;

        return strlen($token) > 12 ? substr($token, 0, 4).'••••'.substr($token, -4) : '••••';
    }
}
