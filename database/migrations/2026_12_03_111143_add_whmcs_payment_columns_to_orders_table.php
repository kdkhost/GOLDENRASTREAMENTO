<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->unsignedInteger('whmcs_order_id')->nullable()->index()->after('customer_id');
            $table->unsignedInteger('whmcs_invoice_id')->nullable()->index()->after('whmcs_order_id');
            $table->string('whmcs_gateway', 80)->nullable()->after('whmcs_invoice_id');
            $table->text('whmcs_pix_copia_cola')->nullable()->after('whmcs_gateway');
            $table->string('whmcs_linha_digitavel', 120)->nullable()->after('whmcs_pix_copia_cola');
            $table->string('whmcs_checkout_url', 255)->nullable()->after('whmcs_linha_digitavel');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex(['whmcs_order_id']);
            $table->dropIndex(['whmcs_invoice_id']);
            $table->dropColumn([
                'whmcs_order_id',
                'whmcs_invoice_id',
                'whmcs_gateway',
                'whmcs_pix_copia_cola',
                'whmcs_linha_digitavel',
                'whmcs_checkout_url',
            ]);
        });
    }
};
