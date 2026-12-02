<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('customers')) {
            Schema::table('customers', function (Blueprint $table): void {
                if (! Schema::hasColumn('customers', 'telegram_chat_id')) {
                    $table->string('telegram_chat_id', 64)->nullable()->unique()->after('email_portal');
                }
                if (! Schema::hasColumn('customers', 'telegram_username')) {
                    $table->string('telegram_username', 80)->nullable()->after('telegram_chat_id');
                }
                if (! Schema::hasColumn('customers', 'telegram_vinculado_em')) {
                    $table->timestamp('telegram_vinculado_em')->nullable()->after('telegram_username');
                }
            });
        }

        if (! Schema::hasTable('telegram_sessoes')) {
            Schema::create('telegram_sessoes', function (Blueprint $table): void {
                $table->id();
                $table->string('chat_id', 64)->unique();
                $table->string('telegram_user_id', 64)->nullable()->index();
                $table->string('telegram_username', 80)->nullable();
                $table->string('telegram_nome', 120)->nullable();
                $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
                $table->string('fluxo', 40)->nullable();
                $table->string('passo', 40)->nullable();
                $table->json('dados_json')->nullable();
                $table->unsignedSmallInteger('tentativas')->default(0);
                $table->timestamp('expira_em')->nullable();
                $table->timestamp('ultimo_contato_em')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('telegram_comunidade_posts')) {
            Schema::create('telegram_comunidade_posts', function (Blueprint $table): void {
                $table->id();
                $table->string('tipo', 30)->default('novidade');
                $table->string('titulo', 160);
                $table->text('mensagem');
                $table->foreignId('product_id')->nullable()->constrained('products')->nullOnDelete();
                $table->boolean('incluir_botao_compra')->default(false);
                $table->string('imagem_url', 500)->nullable();
                $table->string('telegram_message_id', 64)->nullable();
                $table->string('chat_destino', 80)->nullable();
                $table->string('status', 20)->default('enviado');
                $table->string('erro', 255)->nullable();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('enviado_em')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('telegram_comunidade_posts');
        Schema::dropIfExists('telegram_sessoes');

        if (Schema::hasTable('customers')) {
            Schema::table('customers', function (Blueprint $table): void {
                foreach (['telegram_vinculado_em', 'telegram_username', 'telegram_chat_id'] as $col) {
                    if (Schema::hasColumn('customers', $col)) {
                        if ($col === 'telegram_chat_id') {
                            $table->dropUnique(['telegram_chat_id']);
                        }
                        $table->dropColumn($col);
                    }
                }
            });
        }
    }
};
