<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class RolesTableSeeder extends Seeder
{
    /**
     * Roles list using stable machine-friendly names.
     */
    public const ROLES = [
        'root',
        'managment',
        'administrator_general',
        'logistic_general',
        'administrator',
        'logistic',
        'cashier',
        'asistente',
        'cliente',
    ];

    /**
     * All permissions to create.
     */
    public const PERMISSIONS = [
        // Products
        'view products', 'create products', 'edit products', 'delete products',
        // Categories
        'view categories', 'create categories', 'edit categories', 'delete categories',
        // Sales
        'view sales', 'create sales', 'edit sales', 'delete sales', 'confirm sales',
        // Buys/Orders
        'view buys', 'create buys', 'edit buys', 'delete buys',
        // Providers
        'view providers', 'create providers', 'edit providers', 'delete providers',
        // Customers
        'view customers', 'create customers', 'edit customers', 'delete customers',
        // Promotions
        'view promotions', 'create promotions', 'edit promotions', 'delete promotions',
        // Branches
        'view branches', 'create branches', 'edit branches', 'delete branches',
        // Users/Staff
        'view users', 'create users', 'edit users', 'delete users',
        // Reports/Analytics
        'view reports', 'view analytics', 'view staff performance',
        // Storefront/Customer specific
        'view own orders', 'view own invoices', 'view purchase history',
        // Payment approval
        'approve payments', 'manage payments',
        // Inventory
        'manage inventory', 'view inventory',
    ];

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // Create permissions
        foreach (self::PERMISSIONS as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        // Assign permissions per role
        $allPermissions = Permission::pluck('name')->toArray();

        // Create roles
        foreach (self::ROLES as $roleName) {
            Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
        }

        $allPermissions = Permission::pluck('name')->toArray();

        // ==================== ROOT (Super Admin) ====================
        $root = Role::where('name', 'root')->first();
        if ($root) {
            $root->syncPermissions($allPermissions);
        }

        // ==================== MANAGEMENT (Gerencia) ====================
        $managment = Role::where('name', 'managment')->first();
        if ($managment) {
            $managment->syncPermissions($allPermissions);
        }

        // ==================== ADMINISTRATOR GENERAL ====================
        $ag = Role::where('name', 'administrator_general')->first();
        if ($ag) {
            $ag->syncPermissions([
                'view products', 'create products', 'edit products', 'delete products',
                'view categories', 'create categories', 'edit categories', 'delete categories',
                'view sales', 'create sales', 'edit sales', 'delete sales', 'confirm sales',
                'view buys', 'create buys', 'edit buys', 'delete buys',
                'view providers', 'create providers', 'edit providers', 'delete providers',
                'view customers', 'create customers', 'edit customers', 'delete customers',
                'view promotions', 'create promotions', 'edit promotions', 'delete promotions',
                'view branches', 'create branches', 'edit branches', 'delete branches',
                'view users', 'create users', 'edit users', 'delete users',
                'view reports', 'view analytics', 'view staff performance',
                'manage inventory', 'view inventory',
                'approve payments', 'manage payments',
            ]);
        }

        // ==================== LOGISTIC GENERAL (Zonal Admin) ====================
        $lg = Role::where('name', 'logistic_general')->first();
        if ($lg) {
            $lg->syncPermissions([
                'view products', 'view categories',
                'view sales', 'view buys',
                'view providers', 'create providers', 'edit providers',
                'view customers',
                'view promotions',
                'view branches',
                'view users',
                'view reports', 'view analytics', 'view staff performance',
                // Logística mueve mercadería entre sucursales (transferencias, ADR-010).
                'view inventory', 'manage inventory',
            ]);
        }

        // ==================== ADMINISTRATOR (Branch Admin) ====================
        $admin = Role::where('name', 'administrator')->first();
        if ($admin) {
            $admin->syncPermissions([
                'view products', 'create products', 'edit products', 'delete products',
                'view categories', 'create categories', 'edit categories', 'delete categories',
                'view sales', 'create sales', 'edit sales', 'confirm sales',
                'view buys', 'create buys', 'edit buys',
                'view providers', 'create providers', 'edit providers',
                'view customers', 'create customers', 'edit customers',
                'view promotions', 'create promotions', 'edit promotions', 'delete promotions',
                'view users',
                'view reports', 'view analytics', 'view staff performance',
                'manage inventory', 'view inventory',
            ]);
        }

        // ==================== LOGISTIC (Branch Logistics) ====================
        $log = Role::where('name', 'logistic')->first();
        if ($log) {
            $log->syncPermissions([
                'view products', 'view categories',
                'view providers',
                'view inventory', 'manage inventory',
            ]);
        }

        // ==================== CASHIER (Cajero) ====================
        $cashier = Role::where('name', 'cashier')->first();
        if ($cashier) {
            $cashier->syncPermissions([
                'view products',
                'view sales', 'create sales', 'confirm sales',
                'view buys', 'create buys',
                'view providers',
                'view promotions', 'create promotions', 'edit promotions',
                'view customers', 'create customers',
                'approve payments',
            ]);
        }

        // ==================== ASISTENTE (Assistant) ====================
        $asistente = Role::where('name', 'asistente')->first();
        if ($asistente) {
            $asistente->syncPermissions([
                'view products',
                'view sales',
                'view buys', 'create buys',
                'view providers',
                'view promotions', 'create promotions', 'edit promotions',
                'approve payments',
            ]);
        }

        // ==================== CLIENTE (Customer) ====================
        $cliente = Role::where('name', 'cliente')->first();
        if ($cliente) {
            // El cliente compra por el storefront: no usa el POS ni el catálogo del panel (S-H1).
            $cliente->syncPermissions([
                'view own orders', 'view own invoices', 'view purchase history',
            ]);
        }
    }
}
