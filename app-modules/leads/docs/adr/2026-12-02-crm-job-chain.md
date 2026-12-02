---
type: adr
title: "Envio ao CRM em três jobs encadeados, com falha definitiva por status e payload criptografado"
module: leads
status: accepted
date: 2026-12-02
author: RichardGL11
affects:
  - leads
  - integration-clint
---

# ADR: Cadeia de jobs do lead até o CRM

**Status:** aceita · **Data:** 2026-12-02 · **Decidido por:** Richard (tech)

## Decisões

**D1. Uma etapa por job.** `SyncLeadWithCrm` cria ou atualiza o contato e despacha
`CreateLeadDeal`, que abre o negócio e despacha `CreateLeadActivity` quando a pessoa escolheu um
horário. Uma falha repete só a etapa que falhou: o contato não é refeito porque o negócio caiu.

**D2. Sem CRM configurado, nada sai.** Sem token, o primeiro job só registra um aviso. Sem origem
e etapa do funil, o contato é criado e o negócio e a atividade são pulados com aviso.

**D3. Tentativas limitadas; erros de dado ou credencial falham de vez.** Cinco tentativas com
espera de 30 s, 2 min, 10 min e 30 min. Respostas 400, 401, 403, 404 e 422 chamam `fail()` em
vez de repetir, porque repetir não muda o resultado. O resto volta para a fila.

**D4. O payload na fila é criptografado.** Os jobs implementam `ShouldBeEncrypted`: nome,
e-mail e telefone não ficam legíveis em `jobs` nem em `failed_jobs`. O log de falha leva e-mail e
telefone mascarados.

**D5. Uma atividade por envio.** Cada envio com horário escolhido cria um pedido de contato no
negócio, mesmo que o negócio já exista. Quem pede contato de novo está pedindo de novo; o
vendedor vê os pedidos em sequência no mesmo negócio.

## Consequências

* Risco aceito: se o CRM grava e a resposta se perde por timeout, a nova tentativa pode duplicar
  o negócio ou a atividade. O contato não duplica (busca por e-mail e telefone antes de criar) e
  o negócio é procurado aberto antes de ser criado; a janela que sobra é estreita. O
  `connectTimeout` curto (3 s) faz a falha de conexão aparecer antes de qualquer gravação.
