<?php

use App\Tenancy\RowLevelSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Multi-tenant (Fase 2.1, docs/01-arquitectura-multitenant.md ADR-001).
 *
 * - tenants / tenant_domains: tablas de plataforma (sin RLS).
 * - Cada tabla de negocio recibe tenant_id NOT NULL con DEFAULT app_current_tenant_id(): los inserts que no
 *   pasan por Eloquent (notificaciones, tokens de contraseña) también caen en el tenant de la sesión, y sin
 *   tenant fijado el insert falla (falla cerrado).
 * - Las unicidades pasan a ser por tenant (mismo DNI o email en dos minimarkets distintos).
 * - Row Level Security FORZADO en todas: ni el dueño de las tablas ve filas de otro tenant.
 *
 * Datos existentes (solo desarrollo): se asignan a un tenant "demo".
 */
return new class extends Migration
{
    /** Tablas de negocio de un minimarket. */
    private const TENANT_TABLES = [
        'branches', 'users', 'categories', 'products', 'customers', 'providers', 'promotions',
        'sales', 'sale_details', 'buys', 'buy_details', 'notifications', 'password_reset_tokens',
    ];

    /** Unicidades globales que pasan a ser por tenant: tabla => [columnas]. */
    private const UNIQUES = [
        'users' => [['email']],
        'products' => [['code']],
        'customers' => [['dni'], ['email']],
        'sales' => [['voucher_number']],
        'buys' => [['voucher_number']],
    ];

    public function up(): void
    {
        $setting = RowLevelSecurity::SETTING;
        DB::statement(<<<SQL
            CREATE OR REPLACE FUNCTION app_current_tenant_id() RETURNS bigint
                LANGUAGE sql STABLE
                AS \$\$ SELECT NULLIF(current_setting('{$setting}', true), '')::bigint \$\$
        SQL);

        Schema::create('tenants', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 63)->unique();
            $table->string('name');
            $table->string('status', 20)->default('active');
            $table->timestamps();
        });

        Schema::create('tenant_domains', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('domain')->unique();
            $table->boolean('is_primary')->default(false);
            $table->timestamps();
        });

        $hasData = collect(self::TENANT_TABLES)->contains(fn (string $table) => DB::table($table)->exists());
        $defaultTenantId = $hasData
            ? DB::table('tenants')->insertGetId(['slug' => 'demo', 'name' => 'Minimarket demo', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()])
            : null;

        foreach (self::TENANT_TABLES as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->foreignId('tenant_id')->nullable()->after('id')->constrained('tenants')->restrictOnDelete();
            });

            if ($defaultTenantId !== null) {
                DB::table($table)->update(['tenant_id' => $defaultTenantId]);
            }

            Schema::table($table, function (Blueprint $t) {
                $t->unsignedBigInteger('tenant_id')->nullable(false)->default(RowLevelSecurity::currentTenantDefault())->change();
                $t->index('tenant_id');
            });
        }

        foreach (self::UNIQUES as $table => $uniques) {
            Schema::table($table, function (Blueprint $t) use ($table, $uniques) {
                foreach ($uniques as $columns) {
                    $t->dropUnique($table.'_'.implode('_', $columns).'_unique');
                    $t->unique(['tenant_id', ...$columns]);
                }
            });
        }

        // Tokens de contraseña: el mismo email puede existir en dos minimarkets.
        Schema::table('password_reset_tokens', function (Blueprint $t) {
            $t->dropPrimary();
            $t->primary(['tenant_id', 'email']);
        });

        foreach (self::TENANT_TABLES as $table) {
            RowLevelSecurity::enable($table);
        }
    }

    public function down(): void
    {
        foreach (self::TENANT_TABLES as $table) {
            RowLevelSecurity::disable($table);
        }

        Schema::table('password_reset_tokens', function (Blueprint $t) {
            $t->dropPrimary();
            $t->primary('email');
        });

        foreach (self::UNIQUES as $table => $uniques) {
            Schema::table($table, function (Blueprint $t) use ($uniques) {
                foreach ($uniques as $columns) {
                    $t->dropUnique(['tenant_id', ...$columns]);
                    $t->unique($columns);
                }
            });
        }

        foreach (self::TENANT_TABLES as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->dropConstrainedForeignId('tenant_id'));
        }

        Schema::dropIfExists('tenant_domains');
        Schema::dropIfExists('tenants');
        DB::statement('DROP FUNCTION IF EXISTS app_current_tenant_id()');
    }
};
