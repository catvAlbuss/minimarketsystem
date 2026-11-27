<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Índices para el volumen (Fase 2.4; revisión del agente dba-postgresql): por minimarket, 2 millones de
 * ventas, 10 millones de líneas de venta y de movimientos de kardex, 100 000 clientes.
 *
 * - Listados por fecha (historial, reportes, panel): (tenant_id | branch_id, created_at DESC, id DESC),
 *   con INCLUDE de lo que agregan los reportes para responder sin leer la tabla.
 * - Pedidos online pendientes: índices parciales, porque son una fracción mínima de las ventas.
 * - Kardex: el listado ordena por id dentro del minimarket o de la sucursal.
 * - Se quitan los índices que otros ya cubren: cada índice de más encarece cada venta en caja.
 *
 * En producción, con datos, estos CREATE INDEX deben correr CONCURRENTLY ($withinTransaction = false).
 */
return new class extends Migration
{
    /** @var array<string, string> nombre => definición */
    private const INDEXES = [
        'sales_tenant_created_idx' => 'sales (tenant_id, created_at DESC, id DESC)',
        'sales_branch_created_cov_idx' => 'sales (branch_id, created_at DESC, id DESC) INCLUDE (tenant_id, total, status, id_users)',
        'sales_customer_created_idx' => 'sales (id_customers, created_at DESC)',
        'sales_pending_idx' => "sales (tenant_id, id) WHERE status = 'pending_activation'",
        'sales_pending_ip_idx' => "sales (tenant_id, client_ip) WHERE status = 'pending_activation'",
        'sale_details_sale_cov_idx' => 'sale_details (id_sales) INCLUDE (tenant_id, id_products, quantity, sub_total, discount)',
        'stock_movements_branch_id_idx' => 'stock_movements (tenant_id, branch_id, id DESC)',
        'stock_movements_tenant_id_idx' => 'stock_movements (tenant_id, id DESC)',
        'buys_tenant_created_idx' => 'buys (tenant_id, created_at DESC, id DESC)',
    ];

    /** @var array<string, string> índice redundante => cómo se recrea en down() */
    private const REDUNDANT = [
        'products_tenant_id_index' => 'products (tenant_id)', // (tenant_id, code) y (tenant_id, name)
        'customers_tenant_id_index' => 'customers (tenant_id)', // (tenant_id, dni) y (tenant_id, email)
        'sales_tenant_id_index' => 'sales (tenant_id)', // sales_tenant_created_idx
        'sale_details_tenant_id_index' => 'sale_details (tenant_id)', // solo servía a recorridos completos
        'sales_status_created_at_index' => 'sales (status, created_at)', // índices parciales de pendientes
        'sales_client_ip_status_index' => 'sales (client_ip, status)', // sales_pending_ip_idx
        'sales_id_customers_index' => 'sales (id_customers)', // sales_customer_created_idx
        'sales_branch_id_created_at_index' => 'sales (branch_id, created_at)', // versión con INCLUDE
        'sale_details_id_sales_index' => 'sale_details (id_sales)', // sale_details_sale_cov_idx
        'stock_movements_tenant_id_branch_id_created_at_index' => 'stock_movements (tenant_id, branch_id, created_at)',
    ];

    public function up(): void
    {
        foreach (self::INDEXES as $name => $definition) {
            DB::statement("CREATE INDEX {$name} ON {$definition}");
        }

        foreach (array_keys(self::REDUNDANT) as $name) {
            DB::statement("DROP INDEX IF EXISTS {$name}");
        }
    }

    public function down(): void
    {
        foreach (self::REDUNDANT as $name => $definition) {
            DB::statement("CREATE INDEX IF NOT EXISTS {$name} ON {$definition}");
        }

        foreach (array_keys(self::INDEXES) as $name) {
            DB::statement("DROP INDEX IF EXISTS {$name}");
        }
    }
};
