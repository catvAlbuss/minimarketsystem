<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->decimal('customer_lat', 10, 8)->nullable()->after('status');
            $table->decimal('customer_lng', 11, 8)->nullable()->after('customer_lat');
            $table->string('customer_address')->nullable()->after('customer_lng');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->dropColumn(['customer_lat', 'customer_lng', 'customer_address']);
        });
    }
};
