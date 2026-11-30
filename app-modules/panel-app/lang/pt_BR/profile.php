<?php

declare(strict_types=1);

return [
    'heading' => 'Seja bem-vindo, :name.',
    'subheading' => 'Gerencie suas informações pessoais, segurança e preferências.',

    'avatar' => [
        'heading' => 'Foto de perfil',
        'description' => 'Essa foto será exibida em toda plataforma',
        'hint' => 'Arraste e solte os arquivos aqui ou :action para selecionar',
        'hint_action' => 'clique',
        'helper' => 'PNG, JPG ou WEBP até 5MB. Recomendado: imagem quadrada.',
    ],

    'tabs' => [
        'account' => 'Informações pessoais',
        'financial' => 'Informações financeiras',
    ],

    'personal' => [
        'heading' => 'Informações pessoais',
        'description' => 'Mantenha seus dados atualizados para uma melhor experiência.',
    ],

    'security' => [
        'heading' => 'Segurança',
        'description' => 'Altere sua senha periodicamente para manter sua conta segura.',
    ],

    'financial' => [
        'heading' => 'Informações financeiras',
        'description' => 'Consulte e mantenha suas informações financeiras sempre atualizadas.',
    ],

    'summary' => [
        'heading' => 'Sua conta',
        'description' => 'Resumo rápido do seu perfil',
        'rows' => [
            'information' => 'Informações',
            'email' => 'E-mail',
            'phone' => 'Telefone',
            'last_updated' => 'Última atualização',
        ],
        'status' => [
            'complete' => 'Atualizadas',
            'incomplete' => 'Incompletas',
            'verified' => 'Verificado',
            'unverified' => 'Não verificado',
            'filled' => 'Preenchido',
            'empty' => 'Não informado',
        ],
    ],

    'support' => [
        'heading' => 'Precisa de ajuda?',
        'description' => 'Nossa equipe está pronta para te atender.',
        'action' => 'Falar com suporte',
    ],

    'fields' => [
        'last_updated' => 'Última atualização',
        'never_updated' => 'Nunca atualizado',
    ],

    'actions' => [
        'save' => 'Salvar alterações',
        'cancel' => 'Voltar',
    ],

    'notifications' => [
        'saved' => 'Perfil atualizado com sucesso!',
    ],

    'update_prompt' => [
        'title' => 'Seu perfil precisa de uma',
        'title_highlight' => 'atualização.',
        'description' => 'Com seus dados em dia, a orientação acompanha o seu momento e os avisos das sessões chegam certinho para você.',
        'privacy' => 'Seus dados ficam entre você e a Flamma. A sua empresa não tem acesso.',
        'later' => 'Agora não',
        'update' => 'Atualizar agora',
        'close' => 'Fechar',
    ],
];
