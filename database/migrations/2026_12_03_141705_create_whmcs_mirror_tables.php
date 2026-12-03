<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('whmcs_gateways', function (Blueprint $table) {
            $table->id();
            $table->string('modulo', 80)->unique();
            $table->string('nome', 160);
            $table->string('tipo', 32)->default('gateway');
            $table->boolean('visivel')->default(true)->index();
            $table->unsignedInteger('ordem')->default(0);
            $table->json('configuracoes_publicas')->nullable();
            $table->timestamp('sincronizado_em')->nullable();
            $table->timestamps();
        });

        Schema::create('whmcs_servicos', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('whmcs_service_id')->unique();
            $table->unsignedInteger('whmcs_client_id')->index();
            $table->unsignedInteger('whmcs_order_id')->nullable()->index();
            $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->unsignedInteger('produto_id')->nullable();
            $table->string('produto_nome', 190)->default('Serviço de rastreamento');
            $table->string('grupo_nome', 120)->nullable();
            $table->string('dominio_placa', 190)->nullable()->index();
            $table->string('ip_dedicado', 100)->nullable();
            $table->string('ciclo', 40)->nullable();
            $table->string('status', 40)->default('Active')->index();
            $table->integer('valor_recorrente_cents')->default(0);
            $table->integer('valor_adesao_cents')->default(0);
            $table->date('proximo_vencimento_em')->nullable();
            $table->date('data_registro_em')->nullable();
            $table->string('gateway_modulo', 80)->nullable();
            $table->json('campos_personalizados')->nullable();
            $table->text('notas')->nullable();
            $table->timestamp('sincronizado_em')->nullable();
            $table->timestamps();
        });

        Schema::create('whmcs_faturas', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('whmcs_invoice_id')->unique();
            $table->unsignedInteger('whmcs_client_id')->index();
            $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->string('numero', 64)->nullable()->index();
            $table->string('status', 40)->default('Unpaid')->index();
            $table->date('emitida_em')->nullable();
            $table->date('vencimento_em')->nullable()->index();
            $table->timestamp('paga_em')->nullable();
            $table->integer('subtotal_cents')->default(0);
            $table->integer('imposto_cents')->default(0);
            $table->integer('credito_cents')->default(0);
            $table->integer('total_cents')->default(0);
            $table->integer('saldo_cents')->default(0);
            $table->string('gateway_modulo', 80)->nullable();
            $table->string('gateway_nome', 160)->nullable();
            $table->string('gateway_tipo', 32)->nullable();
            $table->text('pix_copia_cola')->nullable();
            $table->string('linha_digitavel', 120)->nullable();
            $table->string('codigo_barras', 120)->nullable();
            $table->string('nosso_numero', 80)->nullable();
            $table->string('checkout_url', 255)->nullable();
            $table->json('itens')->nullable();
            $table->json('transacoes')->nullable();
            $table->text('notas')->nullable();
            $table->timestamp('sincronizado_em')->nullable();
            $table->timestamps();
        });

        Schema::table('customers', function (Blueprint $table) {
            $table->json('contatos_json')->nullable()->after('usuario_plataforma');
            $table->timestamp('ultima_sincronizacao_whmcs_em')->nullable()->after('contatos_json');
        });
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->dropColumn(['contatos_json', 'ultima_sincronizacao_whmcs_em']);
        });

        Schema::dropIfExists('whmcs_faturas');
        Schema::dropIfExists('whmcs_servicos');
        Schema::dropIfExists('whmcs_gateways');
    }
};
