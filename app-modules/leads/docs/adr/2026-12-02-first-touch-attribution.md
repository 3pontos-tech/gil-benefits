---
type: adr
title: "Atribuição de primeiro toque na sessão; entrada direta não trava a campanha"
module: leads
status: accepted
date: 2026-12-02
author: RichardGL11
affects:
  - leads
  - integration-clint
---

# ADR: Atribuição de primeiro toque

**Status:** aceita · **Data:** 2026-12-02 · **Decidido por:** Richard (product/tech)

## Decisões

**D1. Primeiro toque, guardado na sessão.** O middleware `CaptureLeadAttribution` grava na sessão
os oito parâmetros da lista (`utm_*`, `gclid`, `gbraid`, `wbraid`) da primeira página com
campanha. Uma visita seguinte com outros parâmetros não sobrescreve. Valor que não é texto, vazio
ou com mais de 512 caracteres é descartado inteiro, nunca truncado.

**D2. O lead leva a campanha da sessão, nunca a do corpo da requisição.**

**D3. Entrada direta é registrada explicitamente.** Sem campanha na sessão, o lead vai com
`utm_source=direct` e `utm_medium=none`, para o CRM não confundir "sem campanha" com "campo não
preenchido".

**D4. Entrada direta não conta como campanha.** No CRM, um contato que já tem campanha a mantém
(primeiro toque). Mas `direct/none` não é campanha (`LeadAttribution::isCampaign`): um contato que
entrou direto e volta por um anúncio passa a ter a campanha do anúncio. Só se registra em log
quando uma campanha nova é descartada por já existir outra.

## Consequências

* A atribuição vale por sessão: outro navegador ou sessão expirada começa de novo.
