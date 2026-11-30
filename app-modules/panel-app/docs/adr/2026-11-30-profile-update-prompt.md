---
type: adr
title: "Pop-up de perfil incompleto na home do cliente, dispensado até o próximo login"
module: panel-app
status: accepted
date: 2026-11-30
author: RichardGL11
affects:
  - panel-app
  - user
---

# ADR: Pop-up "Seu perfil precisa de uma atualização"

**Status:** aceita · **Data:** 2026-11-30 · **Decidido por:** PO (D1 a D5), Richard (tech)

Épico FLM-118, stories 675 a 679. A 680 é a validação do PO em aparelho real.

## Contexto

Parte dos colaboradores chega à home do painel do cliente (`/app`) sem telefone. Sem ele, o
planejador não consegue chamar a pessoa e os avisos das sessões não chegam. A única pista era o card
"Sua conta" dentro de Meu perfil, que só aparece para quem vai até lá.

## Decisões

**D1. Mesma regra do card "Sua conta".** Perfil incompleto é telefone (`user_details.phone_number`),
nome ou e-mail em branco. A regra vive numa action só, `CheckProfileCompletenessAction`, no
módulo `user`, que é dono de `users` e `user_details`. O card e o pop-up usam a mesma action, para
os dois nunca discordarem.

**D2. Sem registro em `user_details`, sem pop-up.** O telefone não tem onde ser guardado sem o CPF,
que é obrigatório nessa tabela. Criar o registro pedindo o CPF no perfil ficou fora do épico.

**D3. Só na home do painel do cliente.** O componente é registrado no `AppPanelProvider` pelo render
hook `PAGE_END`, com escopo `UserDashboard`. Nenhum outro painel e nenhuma outra página do `/app`
renderizam o pop-up.

**D4. Não olha a assinatura.** Quem consegue chegar à home vê o pop-up, inclusive com assinatura
inativa. Quem decide quem chega à home continuam sendo os middlewares do painel.

**D5. Depois da anamnese.** O `RedirectIfAnamneseNotCompleted` já tira da home o assinante com
anamnese incompleta, então o pop-up só aparece quando ele volta à home depois de concluí-la.

**D6. Dispensar vale até o próximo login, guardado na sessão.** "Agora não", o X, a tecla Esc e
"Atualizar agora" gravam um marcador na sessão e nada no perfil. O logout invalida a sessão, então
o pop-up volta no próximo login enquanto o perfil estiver incompleto.

**D7. "Atualizar agora" abre Meu perfil com o telefone em foco.** O link leva `?focus=phone`. A
página tira o `autofocus` que o Filament põe no nome e foca o telefone na aba "Informações
pessoais", que já é a primeira. O foco é dado depois que o campo de telefone termina de montar,
porque a biblioteca do campo move o input para dentro de um wrapper e ele perderia o foco.

**D8. Medição no PostHog pelo servidor, sem dado pessoal.** Três eventos com o helper do projeto,
pelo id do usuário no Flamma e nunca para a equipe interna (`isInternalTeam()`), como já faz o
script do navegador: `profile_update_popup_viewed` (uma vez por login),
`profile_update_popup_dismissed` (com `method`: `close` para o X ou Esc, `later` para "Agora não")
e `profile_update_popup_cta_clicked`. Cada login gera no máximo um evento de dispensa ou de clique,
mesmo com o pop-up aberto em várias abas. Sem chave configurada, nada sai e o pop-up funciona igual.

## Consequências

- Contas sem `user_details` nunca recebem o aviso e continuam sem telefone. Vale acompanhar quantas
  são na medição externa do épico.
- O pop-up segue as cores do Figma (degradê vermelho para laranja, superfície clara) e não muda no
  tema escuro.
- A Space Grotesk passa a ser declarada no tema do painel do cliente para o pop-up; o resto do
  painel continua com a fonte padrão do Filament.
