<?php

declare(strict_types=1);

namespace App\Support\Leads;

/**
 * O que o site precisa de um CRM de leads. O Clint é a implementação de hoje
 * (app-modules/integration-clint), mas o site e a fila só conhecem este contrato:
 * trocar de CRM não exige mexer no modal, na rota nem no job.
 */
interface LeadCrm
{
    /**
     * Sem credencial, o lead não é enviado e o job só registra o aviso.
     */
    public function isConfigured(): bool;

    /**
     * Garante o contato do lead no CRM e devolve o id dele. Qualquer falha vira exceção,
     * para a fila decidir entre tentar de novo e desistir.
     */
    public function syncContact(LeadData $lead): string;
}
