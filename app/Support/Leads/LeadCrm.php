<?php

declare(strict_types=1);

namespace App\Support\Leads;

/**
 * O que o site precisa de um CRM de leads. O Clint é a implementação de hoje
 * (app-modules/integration-clint), mas o site e a fila só conhecem este contrato:
 * trocar de CRM não exige mexer no modal, na rota nem nos jobs.
 */
interface LeadCrm
{
    /**
     * Credencial presente. Sem ela, o lead não é enviado e o job só registra o aviso.
     */
    public function isConfigured(): bool;

    /**
     * Origem (funil) e estágio de entrada configurados. Sem eles o contato continua sendo
     * criado, mas o deal e a atividade são pulados.
     */
    public function hasFunnel(): bool;

    /**
     * Garante o contato do lead no CRM e devolve o id dele. Qualquer falha vira exceção,
     * para a fila decidir entre tentar de novo e desistir.
     */
    public function syncContact(LeadData $lead): string;

    /**
     * Coloca o contato no funil de vendas, no estágio de entrada, e devolve o id do deal.
     * Se o contato já tem deal aberto no funil do site, devolve esse em vez de criar outro.
     */
    public function openDeal(LeadData $lead, string $contactId): string;

    /**
     * Registra no deal o pedido de contato na janela que a pessoa escolheu. A conta pode não
     * ter o recurso de atividades: nesse caso a etapa é pulada, sem erro.
     */
    public function requestContact(LeadData $lead, string $dealId): void;
}
