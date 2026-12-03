<?php

namespace App\Console\Commands;

use App\Models\Activity;
use App\Services\Whmcs\Cliente as Financeiro;
use Illuminate\Console\Command;

/**
 * Orquestra a sincronização completa (ou por escopo) do WHMCS 8.8+ para as tabelas locais:
 * gateways de pagamento, clientes/dados pessoais/contatos, serviços e faturas.
 */
class SincronizarTudoDoWhmcs extends Command
{
    protected $signature = 'whmcs:sincronizar-tudo
                            {--apenas=all : Escopo: all|gateways|clients|services|invoices}
                            {--limite=100 : Registros por página (1 a 200)}
                            {--paginas=20 : Máximo de páginas por entidade}';

    protected $description = 'Sincroniza gateways, clientes, serviços e faturas do WHMCS 8.8+ para o painel Golden';

    public function handle(Financeiro $financeiro): int
    {
        if (! $financeiro->configurado()) {
            $this->warn('WHMCS sem credenciais configuradas — nada a sincronizar.');

            return self::SUCCESS;
        }

        $escopo = strtolower(trim((string) $this->option('apenas')));
        $limite = min(200, max(1, (int) $this->option('limite')));
        $paginas = max(1, (int) $this->option('paginas'));

        if ($escopo === 'gateways') {
            $res = $financeiro->sincronizarGateways();
            $this->line($res['mensagem']);

            return $res['ok'] ? self::SUCCESS : self::FAILURE;
        }

        if ($escopo === 'clients') {
            $total = 0;
            $offset = 0;
            for ($p = 0; $p < $paginas; $p++) {
                $r = $financeiro->sincronizarClientesEmLote($limite, $offset);
                $total += $r['processados'];
                if (! $r['ok']) {
                    $this->error($r['mensagem']);

                    return self::FAILURE;
                }
                if ($r['proximo_offset'] === null) {
                    break;
                }
                $offset = (int) $r['proximo_offset'];
            }
            $this->info("Clientes sincronizados: {$total}.");

            return self::SUCCESS;
        }

        if ($escopo === 'services') {
            $total = 0;
            $offset = 0;
            for ($p = 0; $p < $paginas; $p++) {
                $r = $financeiro->sincronizarServicosEmLote($limite, $offset);
                $total += $r['processados'];
                if (! $r['ok']) {
                    $this->error($r['mensagem']);

                    return self::FAILURE;
                }
                if ($r['proximo_offset'] === null) {
                    break;
                }
                $offset = (int) $r['proximo_offset'];
            }
            $this->info("Serviços sincronizados: {$total}.");

            return self::SUCCESS;
        }

        if ($escopo === 'invoices') {
            $total = 0;
            $offset = 0;
            for ($p = 0; $p < $paginas; $p++) {
                $r = $financeiro->sincronizarFaturasEmLote($limite, $offset);
                $total += $r['processados'];
                if (! $r['ok']) {
                    $this->error($r['mensagem']);

                    return self::FAILURE;
                }
                if ($r['proximo_offset'] === null) {
                    break;
                }
                $offset = (int) $r['proximo_offset'];
            }
            $this->info("Faturas sincronizadas: {$total}.");

            return self::SUCCESS;
        }

        $res = $financeiro->sincronizarTudoEmLote($limite, $paginas);
        $this->info($res['mensagem']);

        if ($res['ok'] && ($res['gateways'] + $res['clientes'] + $res['servicos'] + $res['faturas']) > 0) {
            Activity::log('whmcs_sincronizacao_total', $res['mensagem']);
        }

        return $res['ok'] ? self::SUCCESS : self::FAILURE;
    }
}
