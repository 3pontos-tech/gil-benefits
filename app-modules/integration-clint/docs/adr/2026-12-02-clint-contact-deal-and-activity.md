---
type: adr
title: "Como o lead do site vira contato, negócio e pedido de contato no Clint"
module: integration-clint
status: accepted
date: 2026-12-02
author: RichardGL11
affects:
  - integration-clint
  - leads
related:
  adr:
    - leads/2026-12-02-lead-capture-and-crm-boundary
    - leads/2026-12-02-crm-job-chain
---

# ADR: Contato, negócio e atividade no Clint

**Status:** aceita · **Data:** 2026-12-02 · **Decidido por:** Richard (tech)

## Decisões

**D1. Configurado é ter o token.** `isConfigured()` exige só `CLINT_API_TOKEN`; origem e etapa
(`CLINT_ORIGIN_ID`, `CLINT_STAGE_ID`) decidem apenas se há funil para o negócio. Os ids da conta
ficam no `.env` de cada ambiente, nunca no `.env.example`.

**D2. Busca antes de criar; o e-mail prevalece.** O contato é procurado por e-mail e por
telefone. Se os dois apontam para contatos diferentes, vale o do e-mail e a divergência vai para
o log. Um contato achado pelo telefone não tem o e-mail trocado; só ganha e-mail se não tinha.
Qualquer 400 na criação faz uma nova busca pelo e-mail, e o contato achado é atualizado: o
texto do erro ("Contact email already exists") não é contrato. Se a busca ainda não o devolve
e a mensagem é a de e-mail repetido (envio concorrente), `ContactNotVisibleYet` devolve o job
para a fila; outro 400 sem contato achado falha de vez.

**D3. O negócio não leva `name`.** No Clint o nome do negócio é o do contato: mandar `name`
renomearia a pessoa.

**D4. Um negócio aberto por contato na origem do site.** Antes de criar, procura-se um negócio
`OPEN` do contato na origem; se existe, ele é reaproveitado.

**D5. O pedido de contato é uma atividade, não uma reunião.** Tipo vindo de `CLINT_ACTIVITY_TYPE`
(`TASK`, `SCHEDULE` ou `WHATSAPP`; vazio vira `TASK`), prazo no início da janela escolhida no
próximo dia útil em São Paulo, e texto dizendo que é preferência, não horário combinado. Conta
sem o recurso de atividades responde 403: o pedido é pulado com aviso, sem falhar o job.

**D6. Os campos do contato precisam existir na conta.** Os slugs dos campos ficam em
`config/clint.php`; `php artisan clint:check-fields` confere se a conta tem todos.

**D7. A resposta real vale mais que a documentação.** Conferido na conta real, com registros de
teste:

* contato, negócio, atividade e atualização de contato devolvem o id em `data.id`; a doc mostra
  `{id}` na raiz. O código aceita os dois e lança `MissingClintId` se nenhum vier, em vez de
  seguir com id vazio e criar negócio sem contato;
* a busca de contatos devolve `fields` como objeto slug → valor (`{}` quando vazio), às vezes com
  chaves que o próprio Clint acrescenta (`contactName`, `contactEmail`, `contactPhone`); a regra
  de primeiro toque olha só os oito parâmetros de campanha;
* `GET /v1/account/fields` devolve `data.fields.CONTACT` como objeto chaveado pelo slug (o
  `label` é outra coisa); a doc mostra `data` como array.

## Consequências

* Se o Clint corrigir a resposta para ficar igual à doc, contato e negócio continuam funcionando.
* O caso de campo faltando no `clint:check-fields` só foi exercitado no teste.
