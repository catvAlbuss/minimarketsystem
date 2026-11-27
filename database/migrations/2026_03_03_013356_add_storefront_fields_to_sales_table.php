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
            $table->enum('delivery_type', ['store', 'delivery'])->default('store')->after('document');
            $table->decimal('delivery_distance', 5, 2)->nullable()->after('delivery_type');
            $table->decimal('delivery_fee', 8, 2)->default(0.00)->after('delivery_distance');
            $table->string('payment_capture')->nullable()->after('delivery_fee');
            $table->string('operation_number')->nullable()->after('payment_capture');
            $table->string('status')->default('completed')->after('operation_number');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->dropColumn([
                'delivery_type',
                'delivery_distance',
                'delivery_fee',
                'payment_capture',
                'operation_number',
                'status',
            ]);
        });
    }
};
