---
type: adr
title: "Captura de lead no site: módulo leads, contrato LeadCrm e envio sem esperar o CRM"
module: leads
status: accepted
date: 2026-12-02
author: RichardGL11
affects:
  - leads
  - integration-clint
related:
  adr:
    - leads/2026-12-02-first-touch-attribution
    - leads/2026-12-02-crm-job-chain
    - integration-clint/2026-12-02-clint-contact-deal-and-activity
---

# ADR: Captura de lead no site e a fronteira com o CRM

**Status:** aceita · **Data:** 2026-12-02 · **Decidido por:** Richard (tech)

## Contexto

O modal de captura do site (perguntas, nome, e-mail e telefone) nasceu em `app/` (controller,
request, middleware e jobs em `app/Support/Leads`), chamando o Clint por uma interface do próprio
`app/`. Na revisão da stack ficou claro que isso é um domínio, não infraestrutura do site, e que o
`app/` não deve conhecer a integração.

## Decisões

**D1. Módulo de domínio `leads`.** Controller, request, middleware de atribuição, DTO, enums do
questionário e jobs vivem em `app-modules/leads` (`TresPontosTech\Leads`). O `app/` só aplica o
middleware nas rotas do site e renderiza o modal.

**D2. O CRM entra pelo contrato `LeadCrm`.** O módulo `leads` declara `LeadCrm` e não importa
`integration-clint`; o `integration-clint` implementa o contrato e o registra no container. Trocar
de CRM é trocar o binding. Com um CRM só, não há Manager.

**D3. O envio responde 202 sem esperar o CRM.** O controller valida, descarta reenvio do mesmo
`submission_id` (`Cache::add`) e põe o lead na fila. Bot que preenche o honeypot `website` recebe
o mesmo 202 e nada vai para a fila. O honeypot fica em `website` porque o Chrome não tem
autocompletar para campo de URL.

**D4. CSRF mantido; o front renova o token e reenvia.** A rota fica no grupo `web`. Num 419 o
modal busca um token novo em `GET /leads/token` (sem cache) e reenvia o mesmo `submission_id`,
uma vez. Em 429, 5xx ou falha de rede ele tenta de novo depois de 2 s, 5 s e 15 s. Como o
`submission_id` é o mesmo, a deduplicação do servidor segura o reenvio.

**D5. Limite nomeado `leads`.** Dez envios por minuto por IP, registrado no service provider do
módulo, como `api` e `appointments` já fazem.

## Consequências

* O `app/` não pode usar `TresPontosTech\IntegrationClint` (teste de arquitetura).
* Um envio que esgota as tentativas do front se perde sem aviso para o visitante; o modal já
  mostrou o sucesso antes do envio terminar.
