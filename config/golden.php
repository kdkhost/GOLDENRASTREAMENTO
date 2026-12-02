<?php

return [
    'versao' => '2.69.0',

    'marca' => [
        'nome' => 'Golden Rastreamento',
        'slogan' => 'Rastreamento e monitoramento veicular, sua segurança nossa prioridade',
        'cidade' => 'Três Pontas · Minas Gerais',
    ],

    /*
    |--------------------------------------------------------------------------
    | Crédito de desenvolvimento
    |--------------------------------------------------------------------------
    | Quem construiu o sistema e para quem, assinado no rodapé. É daqui que a view
    | puxa o nome e os endereços: nada de URL escrita dentro do Blade. O desenvolvedor
    | é o mesmo creditado em composer.json (autores), que um teste compara com a tela;
    | a agência é a cliente dona do produto.
    */
    'credito' => [
        'desenvolvedor' => 'Marcelo',
        'site' => 'https://kdkhost.com.br',
        'agencia' => 'Eth! Estratégias',
        'agencia_site' => 'https://ethestrategias.com.br',
        'email' => 'contato@kdkhost.com.br',
    ],

    /*
    |--------------------------------------------------------------------------
    | Fuso horário
    |--------------------------------------------------------------------------
    | A lista fechada que a tela de Configurações oferece, e nada fora dela. O relógio
    | do sistema inteiro (a hora ao lado de cada fala da Ana, as datas do painel, do
    | portal e dos e-mails) é o fuso daqui, não o do servidor: a hospedagem acorda em
    | UTC e, sem esta escolha, Brasília veria o chat três horas adiantado.
    |
    | O padrão é o primeiro da lista. O `.env` (`APP_TIMEZONE`) escreve por cima dele,
    | e o painel escreve por cima dos dois, gravado no banco — `App\Support\Fuso`.
    | Desde 2019 o Brasil não tem horário de verão, então cada fuso abaixo é fixo.
    */
    'fusos' => [
        'America/Sao_Paulo' => 'Horário de Brasília (UTC−3) — SP, RJ, MG, ES, BA, SE, AL, PE, PB, RN, CE, PI, MA, PA, AP, DF, GO, TO, PR, SC, RS',
        'America/Manaus' => 'Horário do Amazonas (UTC−4) — AM e RR (Manaus, Boa Vista)',
        'America/Cuiaba' => 'Horário de Mato Grosso (UTC−4) — MT e MS (Cuiabá, Campo Grande)',
        'America/Rio_Branco' => 'Horário do Acre (UTC−5) — AC e sudoeste do AM (Rio Branco, Cruzeiro do Sul)',
        'UTC' => 'UTC — só para quem precisa conferir registro no fuso do servidor',
    ],

    /*
    |--------------------------------------------------------------------------
    | Imagens do site (CMS)
    |--------------------------------------------------------------------------
    | Cada fotografia exposta no site é um "slot" daqui, organizado por página.
    | 'padrao' é o arquivo empacotado no repositório; quando o painel envia uma
    | imagem nova (Admin → Conteúdo → Imagens do site), ela passa a valer e o
    | arquivo do pacote vira apenas o fallback. As views nunca citam caminho de
    | imagem: chamam site_img('slot'), que decide entre o enviado e o padrão.
    |
    | largura/altura alimentam os atributos do <img> (evitam o pulo de layout);
    | dimensao/proporcao são a orientação que o campo de envio repete; alt é a
    | descrição alternativa que vai no <img>, também editável no painel.
    | 'padrao' null é a foto que ainda não existe: a seção só aparece no ar
    | depois que o painel envia um arquivo (é o caso dos cartazes de página).
    */
    'imagens' => [
        'marca_logo' => [
            'pagina' => 'Todo o site', 'titulo' => 'Logo', 'padrao' => 'img/logo-golden.png',
            'alt' => 'Golden Rastreamento',
            'largura' => 512, 'altura' => 512, 'dimensao' => '512 × 512 px', 'proporcao' => '1:1',
            'dica' => 'Aparece no topo, no rodapé, no menu do painel e no compartilhamento.',
        ],
        'favicon' => [
            'pagina' => 'Todo o site', 'titulo' => 'Favicon', 'padrao' => 'img/favicon.png',
            'alt' => 'Símbolo da Golden Rastreamento',
            'largura' => 64, 'altura' => 64, 'dimensao' => '64 × 64 px', 'proporcao' => '1:1',
            'dica' => 'A mesma nos dois lugares: site público, painel e tela de acesso.',
        ],
        'site_compartilhar' => [
            'pagina' => 'Todo o site', 'titulo' => 'Cartão de compartilhamento', 'padrao' => 'img/logo-golden.png',
            'alt' => 'Golden Rastreamento',
            'largura' => 1200, 'altura' => 630, 'dimensao' => '1200 × 630 px', 'proporcao' => '1,91:1',
            'dica' => 'A imagem que o WhatsApp e as redes mostram ao compartilhar um link.',
        ],

        'home_hero' => [
            'pagina' => 'Página inicial', 'titulo' => 'Foto de fundo do herói', 'padrao' => 'img/home/hero-monitoramento.jpg',
            'alt' => 'Analista da Golden acompanhando os veículos no mapa em dois monitores',
            'largura' => 1600, 'altura' => 914, 'dimensao' => '1600 × 914 px', 'proporcao' => '16:9',
            'dica' => 'Abre o site: a central de monitoramento. Escurecida por cima, use foto clara no centro.',
        ],
        'home_plataforma' => [
            'pagina' => 'Página inicial · Aplicativo e plataforma', 'titulo' => 'Foto de fundo da plataforma', 'padrao' => 'img/home/plataforma-monitor.jpg',
            'alt' => 'Plataforma Golden de monitoramento aberta em um computador sobre uma mesa de madeira',
            'largura' => 1600, 'altura' => 914, 'dimensao' => '1600 × 914 px', 'proporcao' => '16:9',
            'dica' => 'Faixa em largura total: o computador fica à direita e o texto, sobre o lado esquerdo escuro.',
        ],
        'home_equipamento' => [
            'pagina' => 'Página inicial · Rastreador J16', 'titulo' => 'Foto de fundo do rastreador', 'padrao' => 'img/home/rastreador-j16.jpg',
            'alt' => 'Rastreador veicular J16 4G/2G com chicote de instalação sobre uma mesa de madeira',
            'largura' => 1600, 'altura' => 914, 'dimensao' => '1600 × 914 px', 'proporcao' => '16:9',
            'dica' => 'Faixa em largura total: o equipamento fica à esquerda e o texto, sobre o lado direito escuro.',
        ],
        'home_cta' => [
            'pagina' => 'Página inicial', 'titulo' => 'Foto da chamada final', 'padrao' => 'img/home/estrada-por-do-sol.jpg',
            'alt' => 'Caminhão em estrada ao pôr do sol',
            'largura' => 1600, 'altura' => 914, 'dimensao' => '1600 × 914 px', 'proporcao' => '16:9',
            'dica' => 'Última faixa do site, sob o texto de contato.',
        ],

        'segmento_motorista' => [
            'pagina' => 'Página inicial · Para quem é', 'titulo' => 'Motoristas de aplicativo', 'padrao' => 'img/home/segmento-motorista.jpg',
            'alt' => 'Motorista de aplicativo no carro com o celular no suporte',
            'largura' => 720, 'altura' => 540, 'dimensao' => '720 × 540 px', 'proporcao' => '4:3',
        ],
        'segmento_particular' => [
            'pagina' => 'Página inicial · Para quem é', 'titulo' => 'Veículos particulares', 'padrao' => 'img/home/segmento-particular.jpg',
            'alt' => 'Carro particular estacionado em frente a uma casa',
            'largura' => 720, 'altura' => 540, 'dimensao' => '720 × 540 px', 'proporcao' => '4:3',
        ],
        'segmento_frota' => [
            'pagina' => 'Página inicial · Para quem é', 'titulo' => 'Frotas empresariais', 'padrao' => 'img/home/segmento-frota.jpg',
            'alt' => 'Frota de veículos utilitários da empresa em pátio',
            'largura' => 720, 'altura' => 540, 'dimensao' => '720 × 540 px', 'proporcao' => '4:3',
        ],
        'segmento_locadora' => [
            'pagina' => 'Página inicial · Para quem é', 'titulo' => 'Locadoras de veículos', 'padrao' => 'img/home/segmento-locadora.jpg',
            'alt' => 'Fileira de carros de locadora prontos para retirada',
            'largura' => 720, 'altura' => 540, 'dimensao' => '720 × 540 px', 'proporcao' => '4:3',
        ],
        'segmento_rural' => [
            'pagina' => 'Página inicial · Para quem é', 'titulo' => 'Operações rurais', 'padrao' => 'img/home/segmento-rural.jpg',
            'alt' => 'Trator e caminhão em lavoura na zona rural',
            'largura' => 720, 'altura' => 540, 'dimensao' => '720 × 540 px', 'proporcao' => '4:3',
        ],

        // Cartaz de cada página fixa: não existe arquivo no pacote, então o fundo
        // fotográfico só entra no site quando o painel envia a foto da página.
        'hero_solucoes' => [
            'pagina' => 'Soluções', 'titulo' => 'Cartaz do topo da página', 'padrao' => null,
            'alt' => 'Veículo monitorado pela plataforma Golden',
            'largura' => 1600, 'altura' => 720, 'dimensao' => '1600 × 720 px', 'proporcao' => '20:9',
        ],
        'hero_segmentos' => [
            'pagina' => 'Para quem é', 'titulo' => 'Cartaz do topo da página', 'padrao' => null,
            'alt' => 'Motoristas e gestores de frota em seus veículos',
            'largura' => 1600, 'altura' => 720, 'dimensao' => '1600 × 720 px', 'proporcao' => '20:9',
        ],
        'hero_planos' => [
            'pagina' => 'Planos e kits', 'titulo' => 'Cartaz do topo da página', 'padrao' => null,
            'alt' => 'Kits de rastreadores J16 prontos para envio',
            'largura' => 1600, 'altura' => 720, 'dimensao' => '1600 × 720 px', 'proporcao' => '20:9',
        ],
        'hero_como_funciona' => [
            'pagina' => 'Como funciona', 'titulo' => 'Cartaz do topo da página', 'padrao' => null,
            'alt' => 'Instalador posicionando o rastreador sob o painel do veículo',
            'largura' => 1600, 'altura' => 720, 'dimensao' => '1600 × 720 px', 'proporcao' => '20:9',
        ],
        'hero_contato' => [
            'pagina' => 'Contato', 'titulo' => 'Cartaz do topo da página', 'padrao' => null,
            'alt' => 'Equipe comercial da Golden atendendo pelo WhatsApp',
            'largura' => 1600, 'altura' => 720, 'dimensao' => '1600 × 720 px', 'proporcao' => '20:9',
        ],
        'hero_faq' => [
            'pagina' => 'Dúvidas frequentes', 'titulo' => 'Cartaz do topo da página', 'padrao' => null,
            'alt' => 'Atendente da Golden respondendo dúvidas de clientes',
            'largura' => 1600, 'altura' => 720, 'dimensao' => '1600 × 720 px', 'proporcao' => '20:9',
        ],
        'hero_videos' => [
            'pagina' => 'Vídeos tutoriais', 'titulo' => 'Cartaz do topo da página', 'padrao' => null,
            'alt' => 'Cliente assistindo a um tutorial do aplicativo Golden no celular',
            'largura' => 1600, 'altura' => 720, 'dimensao' => '1600 × 720 px', 'proporcao' => '20:9',
        ],
        'hero_privacidade' => [
            'pagina' => 'Política de Privacidade', 'titulo' => 'Cartaz do topo da página', 'padrao' => null,
            'alt' => 'Escudo de proteção sobre dados do veículo',
            'largura' => 1600, 'altura' => 720, 'dimensao' => '1600 × 720 px', 'proporcao' => '20:9',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Páginas fixas do site
    |--------------------------------------------------------------------------
    | A abertura (cartaz) de cada página do site, editável em
    | Admin → Conteúdo → Textos das páginas: o padrão mora aqui e a edição do
    | painel entra por cima, na chave paginas_site.<chave>.<campo>. Deixar um
    | campo em branco no painel é o mesmo que apagar a chave — volta o padrão.
    | A home fica fora: a copy dela é composta no layout aprovado (com <em> e
    | quebras), e o que se gerencia dela são as fotos.
    */
    'paginas_site' => [
        'solucoes' => [
            'rota' => 'site.solucoes', 'nome' => 'Soluções', 'rotulo' => 'Soluções',
            'eyebrow' => 'Funcionalidades',
            'titulo' => 'Tudo o que a sua operação precisa',
            'subtitulo' => 'Autorrastreamento e gestão em um só lugar. Você acompanha os veículos e utiliza as ferramentas disponível na plataforma.',
        ],
        'segmentos' => [
            'rota' => 'site.segmentos', 'nome' => 'Para quem é', 'rotulo' => 'Para quem é',
            'eyebrow' => null,
            'titulo' => 'Soluções para quem faz o negócio acontecer',
            'subtitulo' => 'Atendemos desde motoristas que utilizam o próprio veículo até empresas com grandes frotas, sempre com soluções adequadas a cada tipo de operação.',
        ],
        'planos' => [
            'rota' => 'site.planos', 'nome' => 'Planos e kits', 'rotulo' => 'Planos',
            'eyebrow' => null,
            'titulo' => 'Escolha o tamanho da sua frota',
            'subtitulo' => 'Equipamentos e mensalidade informados separadamente na proposta comercial. A instalação é por conta do cliente.',
        ],
        'como_funciona' => [
            'rota' => 'site.como-funciona', 'nome' => 'Como funciona', 'rotulo' => 'Como funciona',
            'eyebrow' => null,
            'titulo' => 'Da aquisição ao controle, de forma simples',
            'subtitulo' => 'Quatro passos para colocar sua frota ou veículo na plataforma Golden.',
        ],
        'faq' => [
            'rota' => 'site.faq', 'nome' => 'Dúvidas frequentes', 'rotulo' => 'Dúvidas',
            'eyebrow' => null,
            'titulo' => 'Perguntas que mais recebemos',
            'subtitulo' => 'Tire suas dúvidas sobre funcionamento, instalação, planos e muito mais.',
        ],
        'videos' => [
            'rota' => 'site.videos', 'nome' => 'Vídeos tutoriais', 'rotulo' => 'Vídeos',
            'eyebrow' => null,
            'titulo' => 'Aprenda a usar a Golden em vídeo',
            'subtitulo' => 'Tutoriais curtos do aplicativo, da plataforma, das cercas virtuais e das faturas.',
        ],
        'contato' => [
            'rota' => 'site.contato', 'nome' => 'Contato', 'rotulo' => 'Contato',
            'eyebrow' => null,
            'titulo' => 'Vamos encontrar a solução para seus veículos?',
            'subtitulo' => 'Solicite uma proposta para sua frota ou fale com nossa equipe. Retornamos rapidamente.',
        ],
        'privacidade' => [
            'rota' => 'site.privacidade', 'nome' => 'Política de Privacidade', 'rotulo' => 'Privacidade',
            'eyebrow' => null,
            'titulo' => 'Política de Privacidade',
            'subtitulo' => 'Compromisso com a proteção dos seus dados pessoais, conforme a LGPD (Lei nº 13.709/2018).',
        ],
    ],

    'contato' => [
        'endereco' => 'R. Pref. Olinto Réis Campos, 104 - Centro',
        'cidade_uf' => 'Três Pontas - MG',
        'cep' => '37185-016',
        'telefones' => ['(19) 99710-1483', '(19) 97139-5129'],
    ],

    'whatsapp' => env('GOLDEN_WHATSAPP', '5519997101483'),
    'email' => env('GOLDEN_EMAIL', 'comercial@goldenrastreamento.com.br'),

    // As portas de entrada de quem já é cliente: o financeiro antigo, no submenu da conta, e
    // os dois servidores de rastreamento, no botão do topo. O portal da plataforma é rota
    // interna (muda de porta sozinho com a sessão) e por isso não aparece aqui. Cada endereço
    // pode ser trocado em Configurações no painel — o banco vence este arquivo, e o arquivo
    // só conduz enquanto ninguém gravou nada.
    'acessos' => [
        'financeiro' => env('GOLDEN_FINANCEIRO_URL', 'https://financeiro.goldenrastreamento.com.br/login'),
        'servidor_1' => env('GOLDEN_SERVIDOR_1_URL', 'https://app1.goldenrastreamento.com.br'),
        'servidor_2' => env('GOLDEN_SERVIDOR_2_URL', 'http://134.209.82.248:8082/'),

        // Os textos de todo o caminho: botão dourado, ícone de conta, submenu, modal e ajuda.
        // A tela de Configurações troca cada um e grava no banco; estes são os padrões de quem
        // nunca abriu a tela. O portal do cliente não tem endereço aqui — é rota interna.
        'textos' => [
            'botao' => 'Rastreamento',
            'conta' => 'Acessar minha conta',
            'area' => 'Área do cliente',
            'portal_titulo' => 'Painel do cliente',
            'portal_desc' => 'Pedidos, chamados e contratos',
            'financeiro_titulo' => 'Financeiro antigo',
            'financeiro_desc' => 'Abrir o sistema financeiro',
            'modal_titulo' => 'Acessar a plataforma',
            'modal_desc' => 'Cada servidor é uma plataforma diferente. Escolha o da sua instalação.',
            'servidor_1_titulo' => 'Servidor 1',
            'servidor_2_titulo' => 'Servidor 2',
            'servidor_1_icone' => 'fa-satellite-dish',
            'servidor_2_icone' => 'fa-tower-broadcast',
            'ajuda' => 'Não sabe qual é o seu?',
            'ajuda_link' => 'Fale com um especialista',
        ],

        // Os ícones que a tela oferece para cada servidor. Fonte única do select e da validação.
        'icones' => [
            'fa-satellite-dish' => 'Antena de satélite',
            'fa-tower-broadcast' => 'Torre de transmissão',
            'fa-server' => 'Servidor',
            'fa-globe' => 'Navegador / site',
            'fa-location-dot' => 'Localização',
            'fa-map-location-dot' => 'Mapa com rota',
        ],
    ],

    // Página de listagem do painel: quantos registros cabem em uma página. As 12 listagens
    // paginam por aqui; nenhuma tela escolhe número próprio.
    'itens_por_pagina' => 20,

    // Galeria pública de vídeos tutoriais. É menor que a do painel porque cada cartão carrega
    // uma miniatura de fora: menos cartões acima da dobra, menos requisição no primeiro
    // carregamento. É a única régua da galeria — a tela não escolhe número próprio.
    'videos_por_pagina' => 12,

    // Cor de cada status do painel, agrupada por domínio. Os tons são os utilitários .tone-*
    // do tema, que já têm par no claro e no escuro. Nenhuma view decide cor: ela pergunta
    // o tom pela função tom_por_status(), que lê esta lista.
    'tons_status' => [
        'funil' => [
            'novo' => 'blue', 'contatado' => 'amber', 'proposta' => 'violet',
            'vendido' => 'green', 'perdido' => 'red',
        ],
        'cliente' => ['prospecto' => 'violet', 'ativo' => 'green', 'inativo' => 'red'],
        'pedido' => [
            'pendente' => 'amber', 'aguardando_pagamento' => 'gold', 'pago' => 'blue',
            'separando' => 'teal', 'enviado' => 'violet', 'entregue' => 'green', 'cancelado' => 'red',
        ],
        'usuario' => ['ativo' => 'green', 'inativo' => 'red'],
        // Chamado do portal (Ticket::STATUS): o painel e o cliente usam o mesmo selo.
        'chamado' => [
            'aberto' => 'amber', 'em_analise' => 'blue', 'aguardando_cliente' => 'gold',
            'resolvido' => 'green', 'fechado' => 'neutral',
        ],
        // Prioridade do chamado: urgente vermelha, baixa neutra (mesma régua dos dois lados).
        'prioridade' => ['baixa' => 'neutral', 'normal' => 'blue', 'alta' => 'gold', 'urgente' => 'red'],
        // Contrato do cliente (Contract::STATUS): rascunho ainda não é documento.
        'contrato' => ['rascunho' => 'neutral', 'assinado' => 'blue', 'vigente' => 'green', 'encerrado' => 'red'],
        // Estado do estoque, calculado por Product::estadoEstoque() — o painel e a vitrine
        // usam a mesma régua: sem controle, zerado, abaixo do mínimo ou abastecido.
        'estoque' => ['livre' => 'neutral', 'zerado' => 'red', 'baixo' => 'gold', 'ok' => 'green'],
        // Movimentação do estoque (StockMovement::TIPOS): o saldo subiu, desceu ou foi conferido.
        'movimento' => ['entrada' => 'green', 'saida' => 'red', 'ajuste' => 'gold'],
        // Selo de cada fotografia do site (SiteContentController::imagens): qual arquivo está no ar.
        'slot_imagem' => ['enviada' => 'gold', 'pacote' => 'neutral', 'ausente' => 'amber'],
        // Categoria da galeria de vídeos (config 'video_categorias'): o mesmo tom veste o selo
        // do painel e o ponto de cor do cartão no site.
        'video' => [
            'aplicativo' => 'blue', 'plataforma' => 'teal', 'frotas' => 'violet',
            'bloqueio' => 'amber', 'financeiro' => 'green',
        ],
        // Página de funil (config 'funil_statuses'): o selo da listagem e o do relatório.
        // O grupo não se chama 'funil' porque essa chave já veste o status do lead.
        'pagina_funil' => ['rascunho' => 'neutral', 'publicada' => 'green', 'pausada' => 'amber'],
        // Conexão de Google Ads (GoogleAdsAccount::STATUS): o selo da tela e o aviso do e-mail.
        'conexao_ads' => ['ativo' => 'green', 'desconectado' => 'red'],
        // Plano escrito pelo copiloto (GoogleAdsPlano::STATUS): rascunho e descartado são
        // neutros; aprovado pede um ato humano; aplicado é verde; falhou, vermelho.
        'plano_ads' => [
            'rascunho' => 'neutral', 'aprovado' => 'blue', 'aplicado' => 'green',
            'falhou' => 'red', 'descartado' => 'neutral',
        ],
        // Estimativa local de força do anúncio (config 'google_ads.copiloto.forca').
        'forca_anuncio' => ['forte' => 'green', 'boa' => 'blue', 'regular' => 'amber', 'fraca' => 'red'],
        // Impacto esperado de uma recomendação do relatório.
        'impacto_ads' => ['alto' => 'green', 'medio' => 'gold', 'baixo' => 'neutral'],
        // Resposta da sonda do WHMCS (App\Services\Whmcs\Cliente::sonda): verde só quando o
        // financeiro confirmou a conta. Dourado é "a porta abre, a ficha não" — meio-termo que
        // merece cor própria, porque a credencial está certa.
        'sonda_whmcs' => [
            'ok' => 'green', 'sem_conta' => 'gold', 'sem_credencial' => 'neutral',
            'sem_resposta' => 'red', 'http_erro' => 'red', 'recusada' => 'red',
        ],
        // Resposta da prova de disparo (App\Services\Mail\Sonda::sonda). Dourado é o painel
        // usando um transporte que não sai da máquina (log, array): nada falhou, mas nada saiu —
        // estado que merece cor própria porque é decisão, não erro.
        'sonda_email' => [
            'ok' => 'green', 'sem_disparo' => 'gold', 'sem_resposta' => 'red',
            'recusada' => 'red', 'falhou' => 'red',
        ],
        // Campanha de Google Ads, pelo enum que o serviço devolve em `status` — o rótulo em
        // português já vem de config('google_ads.status_campanha'); o tom é por cima dele, e
        // status que não está aqui cai no neutro em vez de inventar cor.
        'campanha_ads' => [
            'ENABLED' => 'green', 'PAUSED' => 'amber', 'REMOVED' => 'red',
            'PENDING' => 'gold', 'PENDING_REVIEW' => 'gold', 'UNREVIEWED' => 'gold', 'DRAFT' => 'neutral',
        ],
        // Revisão do anúncio pelo Google (policy_summary.approval_status). O rótulo vem de
        // config('google_ads.aprovacao_anuncio'); em revisão é dourado porque ainda não há veredito.
        'aprovacao_anuncio' => [
            'APPROVED' => 'green', 'APPROVED_LIMITED' => 'amber', 'AREA_OF_INTEREST_ONLY' => 'amber',
            'DISAPPROVED' => 'red', 'UNSPECIFIED' => 'gold', 'UNKNOWN' => 'gold',
        ],
        // Conversa de atendimento do site/funil (Conversa::statuses(), que lê
        // config('assistente.status_conversa')): o mesmo selo veste a caixa de entrada e a
        // ficha da conversa. Aguardar a equipe é âmbar porque é o que chama gente.
        'conversa' => [
            'aberta' => 'blue', 'aguardando_equipe' => 'amber',
            'resolvida' => 'green', 'fechada' => 'neutral',
        ],
        // Tarefa agendada (CronTarefa::STATUS): o mesmo selo veste a listagem, a ficha da tarefa
        // e o histórico de execuções. Rodando agora é azul porque ainda não há resultado a dar.
        'cron' => ['nunca' => 'neutral', 'sucesso' => 'green', 'falha' => 'red', 'executando' => 'blue'],
        // Origem da visita/lead, resolvida por Atribuidor::classificar() a partir das chaves
        // de 'canais' logo abaixo. O tom é o mesmo no cartão de atribuição e na ficha do lead.
        'canal' => [
            'anuncio' => 'red', 'rede_social' => 'blue', 'busca_organica' => 'green', 'busca_ia' => 'gold',
            'indicacao' => 'violet', 'email' => 'teal', 'parceiro' => 'teal',
            'direto' => 'neutral', 'indexador' => 'neutral', 'desconhecido' => 'neutral',
        ],
        // De onde vem o valor de uma chave de integração (ChavesDeIntegracao::origem): o que o
        // painel gravou é o que manda, o ambiente é plano de fundo, ausente é o aviso.
        'origem_chave' => ['banco' => 'green', 'ambiente' => 'gold', 'ausente' => 'neutral'],
        'fallback' => 'neutral',
    ],

    /*
    |--------------------------------------------------------------------------
    | Atribuição de tráfego (de onde veio cada clique, view e cadastro)
    |--------------------------------------------------------------------------
    | Uma régua só para o classificador (App\Services\Atribuidor), o painel
    | /admin/atribuicao e os selos do lead. Nada de rede social ou buscador fica
    | escrito dentro de um controller: entra por aqui.
    */

    // Os canais que o sistema sabe identificar. 'pago' separa tráfego comprado de
    // tráfego gratuito na hora de somar; 'convencional' é o que entra nos KPIs de
    // crescimento — robô de indexador visita o site, mas não é um cliente.
    'canais' => [
        'anuncio' => ['rotulo' => 'Anúncio pago', 'icone' => 'fa-bullhorn', 'pago' => true, 'valido' => true],
        'rede_social' => ['rotulo' => 'Rede social', 'icone' => 'fa-share-nodes', 'pago' => false, 'valido' => true],
        'busca_organica' => ['rotulo' => 'Busca orgânica', 'icone' => 'fa-magnifying-glass', 'pago' => false, 'valido' => true],
        'busca_ia' => ['rotulo' => 'Busca por IA', 'icone' => 'fa-robot', 'pago' => false, 'valido' => true],
        'indicacao' => ['rotulo' => 'Indicação', 'icone' => 'fa-handshake-angle', 'pago' => false, 'valido' => true],
        'email' => ['rotulo' => 'E-mail', 'icone' => 'fa-envelope', 'pago' => false, 'valido' => true],
        'parceiro' => ['rotulo' => 'Site parceiro', 'icone' => 'fa-link', 'pago' => false, 'valido' => true],
        'direto' => ['rotulo' => 'Direto', 'icone' => 'fa-location-crosshairs', 'pago' => false, 'valido' => true],
        'indexador' => ['rotulo' => 'Robô indexador', 'icone' => 'fa-robot', 'pago' => false, 'valido' => false],
        'desconhecido' => ['rotulo' => 'Não identificado', 'icone' => 'fa-circle-question', 'pago' => false, 'valido' => true],
    ],

    // utm_medium que provam tráfego comprado (e a rede quando o utm_source não diz).
    'meios_pagos' => [
        'cpc' => 'google', 'ppc' => 'google', 'paid' => null, 'paidsearch' => null, 'paid-search' => null,
        'paidsocial' => null, 'paid_social' => null, 'paid-social' => null, 'paidmedia' => null,
        'display' => null, 'banner' => null, 'ads' => null, 'ad' => null, 'video_ads' => null,
        'shopping' => 'google', 'mlm' => null, 'paid_video' => null, 'paidorganic' => null,
    ],

    // utm_medium de rede social não paga. O que tiver 'paid' no meio vira anúncio da mesma rede.
    'meios_sociais' => [
        'social' => null, 'organic-social' => null, 'organic_social' => null, 'social-network' => null,
        'socialnet' => null, 'reels' => 'instagram', 'shorts' => 'youtube', 'stories' => 'instagram',
        'post' => null, 'status' => 'whatsapp', 'whatsapp-status' => 'whatsapp', 'pin' => 'pinterest',
        'tweet' => 'x', 'newsletter_social' => null, 'groups' => 'facebook',
    ],

    // utm_medium de busca gratuita e de indicação.
    'meios_busca' => ['organic', 'organic-search', 'organic_search', 'seo', 'search', 'natural', 'web-search'],
    'meios_ia' => ['ai-search', 'ai_search', 'ai', 'llm', 'chatbot', 'answer-engine', 'answer_engine', 'geo', 'gen-ai', 'genai'],
    'meios_email' => ['email', 'e-mail', 'newsletter', 'ml', 'mailing-list', 'mailing_list', 'crm'],
    'meios_indicacao' => ['referral', 'refer', 'referencia', 'indicacao', 'indicated', 'word-of-mouth', 'wom', 'influencer', 'creator', 'ambassador'],

    // Identificadores de clique que as plataformas de anúncio colocam na URL. Ter um
    // destes na landing é a prova mais forte de que o clique veio de um anúncio pago.
    'ids_clique' => [
        'gclid' => 'google', 'gbraid' => 'google', 'wbraid' => 'google', 'dclid' => 'google', 'gaplid' => 'google',
        'msclkid' => 'bing', 'ttclid' => 'tiktok', 'twclid' => 'x', 'yclid' => 'yahoo',
        'li_fat_id' => 'linkedin', 'igsh' => 'instagram', 'igshid' => 'instagram', 'fbclid' => 'facebook',
        'epik' => 'pinterest', 'sccid' => 'snapchat', 'arc_cid' => null, 'oemcid' => 'google',
    ],

    // Redes sociais por trecho de host do referer / do utm_source.
    'redes_sociais' => [
        'facebook' => 'facebook', 'fb.com' => 'facebook', 'fb.me' => 'facebook', 'messenger' => 'messenger',
        'instagram' => 'instagram', 'tiktok' => 'tiktok', 'linkedin' => 'linkedin',
        'twitter' => 'x', 'x.com' => 'x', 't.co' => 'x', 'threads' => 'threads',
        'youtube' => 'youtube', 'youtu.be' => 'youtube', 'pinterest' => 'pinterest',
        'whatsapp' => 'whatsapp', 'wa.me' => 'whatsapp', 'telegram' => 'telegram', 't.me' => 'telegram',
        'reddit' => 'reddit', 'snapchat' => 'snapchat', 'discord' => 'discord', 'kwai' => 'kwai',
        'snap' => 'snapchat', 'vk.com' => 'vk',
    ],

    // Buscadores clássicos — orgânicos enquanto não houver utm_medium pago.
    'buscadores' => [
        'google' => 'google', 'bing' => 'bing', 'duckduckgo' => 'duckduckgo', 'ecosia' => 'ecosia',
        'brave' => 'brave', 'yandex' => 'yandex', 'sogou' => 'sogou', 'baidu' => 'baidu',
        'startpage' => 'startpage', 'searx' => 'searx', 'mojeek' => 'mojeek', 'qwant' => 'qwant',
        'ask' => 'ask', 'aol' => 'aol', 'naver' => 'naver', 'seznam' => 'seznam',
    ],

    // Assistentes de IA de onde o usuário pode ter clicado num link (tráfego humano,
    // hoje um canal que anúncios nenhum cobre).
    'ia_humanos' => [
        'chatgpt' => 'chatgpt', 'chat.openai' => 'chatgpt', 'openai.com' => 'chatgpt',
        'perplexity' => 'perplexity', 'pplx' => 'perplexity',
        'gemini' => 'gemini', 'bard' => 'gemini', 'ai.google' => 'gemini',
        'copilot' => 'copilot',
        'claude' => 'claude', 'anthropic' => 'claude',
        'meta.ai' => 'meta_ai', 'llama' => 'meta_ai',
        'grok' => 'grok', 'deepseek' => 'deepseek', 'lechat' => 'mistral', 'mistral' => 'mistral',
        'poe.com' => 'poe', 'huggingface' => 'huggingchat', 'cohere' => 'cohere',
        'you.com' => 'you', 'andisearch' => 'andi', 'kagi.com' => 'kagi', 'character.ai' => 'character',
        'genspark' => 'genspark', 'manus.im' => 'manus', 'devin.ai' => 'devin',
    ],

    // Robôs que leem o site. Separados em dois grupos porque o comportamento é diferente:
    // 'ia_usuarios' é a IA acessando um link que um humano pediu (conta como busca por IA);
    // 'indexadores' varrem a web sozinhos (não são gente, ficam fora dos KPIs).
    'ia_usuarios' => ['ChatGPT-User', 'Claude-User', 'Claude-Web', 'Perplexity-User'],
    'indexadores' => [
        'GPTBot', 'OAIBot', 'OAI-SearchBot', 'ChatGPT-Bot', 'ClaudeBot', 'anthropic-ai', 'PerplexityBot',
        'Googlebot', 'Google-Other', 'Google-Extended', 'Bingbot', 'adidxbot', 'DuckAssistBot',
        'Baiduspider', 'YandexBot', 'Sogou', 'Exabot', 'facebot', 'facebookexternalhit', 'Twitterbot', 'LinkedInBot', 'Slackbot',
        'Discordbot', 'WhatsApp', 'TelegramBot', 'Applebot', 'Pinterestbot', 'Snapbot', 'Amazonbot',
        'Bytespider', 'PetalBot', 'AhrefsBot', 'SemrushBot', 'MJ12bot', 'DotBot', 'DataForSeoBot',
        'ImagesBot', 'BLEXBot', 'serpstatbot', 'CCBot', 'YouBot', 'Mojilebot', 'AwarioBot',
        // 'WhatsApp' aparece aqui e mesmo assim o clique dentro do app conta: o Atribuidor
        // reconhece o navegador embutido (Mozilla + WhatsApp) como gente antes de olhar esta lista.
        'Scrapy', 'curl', 'wget', 'python-requests', 'python-urllib', 'Go-http-client', 'java/', 'okhttp',
        'node-fetch', 'axios', 'PostmanRuntime', 'HTTPie', 'headless', 'PhantomJS', 'Zabbix', 'UptimeRobot',
        'PRTG', 'Pingdom', 'StatusCake', 'Hyperuptime', 'site24x7',
    ],

    // Janela de sessão, retenção e limites do registro de tráfego + os eventos que a
    // gente sabe medir. O beacon do site e o painel lêem esta mesma lista.
    'rastreio' => [
        'sessao_minutos' => 30,      // sem atividade por esse tempo = visita nova
        'dias_retencao' => 365,      // podado por php artisan rastreio:podar
        'max_eventos' => 200,        // teto por visita; um pageview infinito não incha a tabela
        'cookie' => 'golden_visitor',
        'eventos' => [
            'view' => ['rotulo' => 'Viu a página', 'icone' => 'fa-eye'],
            'cta' => ['rotulo' => 'Clicou em uma chamada', 'icone' => 'fa-hand-pointer'],
            'telefone' => ['rotulo' => 'Ligou', 'icone' => 'fa-phone'],
            'whatsapp' => ['rotulo' => 'Abriu o WhatsApp', 'icone' => 'fa-brands fa-whatsapp'],
            'email' => ['rotulo' => 'Escreveu para', 'icone' => 'fa-envelope'],
            'link_externo' => ['rotulo' => 'Saiu para um link externo', 'icone' => 'fa-arrow-up-right-from-square'],
            'form_inicio' => ['rotulo' => 'Começou o formulário', 'icone' => 'fa-keyboard'],
            'lead' => ['rotulo' => 'Cadastro enviado', 'icone' => 'fa-user-plus'],
            'kit' => ['rotulo' => 'Escolheu um kit', 'icone' => 'fa-boxes-stacked'],
            'video' => ['rotulo' => 'Abriu um tutorial em vídeo', 'icone' => 'fa-play'],
            'sacola' => ['rotulo' => 'Adicionou à sacola', 'icone' => 'fa-basket-shopping'],
            'checkout' => ['rotulo' => 'Foi ao checkout', 'icone' => 'fa-credit-card'],
            'pedido' => ['rotulo' => 'Pedido criado', 'icone' => 'fa-circle-check'],
        ],
    ],

    // Como cada rede identificada aparece na tela. O slug vem do Atribuidor; sem esta
    // linha o painel mostraria "meta_ai" para o cliente.
    'redes_rotulos' => [
        'google' => 'Google', 'google-ads' => 'Google Ads', 'bing' => 'Bing / Microsoft',
        'duckduckgo' => 'DuckDuckGo', 'ecosia' => 'Ecosia', 'brave' => 'Brave', 'yandex' => 'Yandex',
        'sogou' => 'Sogou', 'baidu' => 'Baidu', 'startpage' => 'Startpage', 'searx' => 'Searx',
        'mojeek' => 'Mojeek', 'qwant' => 'Qwant', 'ask' => 'Ask', 'aol' => 'AOL', 'naver' => 'Naver',
        'seznam' => 'Seznam', 'yahoo' => 'Yahoo',
        'chatgpt' => 'ChatGPT', 'gemini' => 'Gemini', 'perplexity' => 'Perplexity',
        'copilot' => 'Copilot', 'claude' => 'Claude', 'meta_ai' => 'Meta AI', 'grok' => 'Grok',
        'deepseek' => 'DeepSeek', 'mistral' => 'Le Chat (Mistral)', 'poe' => 'Poe',
        'huggingchat' => 'HuggingChat', 'cohere' => 'Cohere', 'you' => 'You.com',
        'andi' => 'Andi Search', 'kagi' => 'Kagi', 'character' => 'Character.AI',
        'genspark' => 'Genspark', 'manus' => 'Manus', 'devin' => 'Devin',
        'facebook' => 'Facebook', 'instagram' => 'Instagram', 'whatsapp' => 'WhatsApp',
        'messenger' => 'Messenger', 'tiktok' => 'TikTok', 'linkedin' => 'LinkedIn', 'x' => 'X (Twitter)',
        'threads' => 'Threads', 'youtube' => 'YouTube', 'pinterest' => 'Pinterest',
        'telegram' => 'Telegram', 'reddit' => 'Reddit', 'snapchat' => 'Snapchat',
        'discord' => 'Discord', 'kwai' => 'Kwai', 'vk' => 'VK', 'meta' => 'Meta (Facebook + Instagram)',
        'msn' => 'MSN', 'apple' => 'Apple', 'tiktok-ads' => 'TikTok Ads',
    ],

    // Dispositivo (Visit::dispositivo) — rótulo e ícone para o painel.
    'dispositivos' => [
        'celular' => ['rotulo' => 'Celular', 'icone' => 'fa-mobile-screen'],
        'tablet' => ['rotulo' => 'Tablet', 'icone' => 'fa-tablet-screen-button'],
        'computador' => ['rotulo' => 'Computador', 'icone' => 'fa-desktop'],
        'robô' => ['rotulo' => 'Robô', 'icone' => 'fa-robot'],
        'desconhecido' => ['rotulo' => 'Não informado', 'icone' => 'fa-circle-question'],
    ],

    'parceiros_m2m' => ['Vivo', 'Claro', 'Algar', 'TIM'],
    'pagamentos' => ['Cartão', 'Boleto bancário'],
    'equipamento' => 'Rastreador J16 4G/2G',

    // Caixa multicanal de WhatsApp do site (botão flutuante). Cada canal abre o
    // wa.me já com a mensagem pronta; 'numero' vazio usa o número principal do
    // painel. Cada texto desta caixa — do selo "online" ao rodapé e ao ícone de
    // cada canal — é sobrescrito em Admin → Configurações → Botão do WhatsApp;
    // aqui fica o padrão de quem ainda não escreveu nada. 'icones' é a lista
    // fechada que o select do painel oferece e que a validação aceita.
    'whatsapp_box' => [
        'titulo' => 'Central de Atendimento Golden',
        'subtitulo' => 'Atendimento humano e virtual · escolha o canal',
        'online' => 'Online agora',
        'flutuante' => 'Falar no WhatsApp',
        'rodape' => 'Outro assunto com a Golden →',
        'abertura' => 'Olá, Golden! Vim pelo site e preciso de atendimento.',
        'icones' => [
            'fa-shield-halved' => 'Escudo · emergência',
            'fa-tags' => 'Etiquetas · comercial',
            'fa-headset' => 'Fone · suporte',
            'fa-file-invoice-dollar' => 'Fatura · cobrança',
            'fa-user-tie' => 'Consultor',
            'fa-location-dot' => 'Localização',
            'fa-screwdriver-wrench' => 'Manutenção',
            'fa-circle-question' => 'Dúvidas',
        ],
        'canais' => [
            [
                'id' => 'emergencia',
                'icone' => 'fa-shield-halved',
                'nome' => 'Emergência & Central 24h',
                'desc' => 'Roubo, furto, sinistro ou bloqueio imediato',
                'msg' => 'Olá, Golden! É uma EMERGÊNCIA com meu veículo e preciso da Central 24h.',
            ],
            [
                'id' => 'comercial',
                'icone' => 'fa-tags',
                'nome' => 'Comercial & Novos Planos',
                'desc' => 'Cotação de kit e mensalidade para carro, moto ou frota',
                'msg' => 'Olá, Golden! Quero uma cotação de rastreamento para meu veículo.',
            ],
            [
                'id' => 'suporte',
                'icone' => 'fa-headset',
                'nome' => 'Suporte Técnico & Aplicativo',
                'desc' => 'Dúvidas no app, instalação, sinal GPS ou bloqueio remoto',
                'msg' => 'Olá, Golden! Preciso de suporte técnico do rastreador ou do aplicativo.',
            ],
            [
                'id' => 'financeiro',
                'icone' => 'fa-file-invoice-dollar',
                'nome' => 'Faturamento & Mensalidade',
                'desc' => 'Boleto, segunda via e atualização cadastral',
                'msg' => 'Olá, Golden! Preciso de auxílio com minha mensalidade ou fatura.',
            ],
        ],
    ],

    'beneficios' => [
        ['icone' => 'fa-location-crosshairs', 'titulo' => 'Localização em tempo real', 'texto' => 'Veja onde seu veículo está a qualquer momento.'],
        ['icone' => 'fa-route', 'titulo' => 'Histórico de trajetos', 'texto' => 'Consulte percursos, paradas e quilometragem.'],
        ['icone' => 'fa-lock', 'titulo' => 'Bloqueio remoto', 'texto' => 'Comando pelo aplicativo quando compatível e instalado.'],
        ['icone' => 'fa-draw-polygon', 'titulo' => 'Cercas virtuais', 'texto' => 'Receba alertas de entrada e saída de áreas.'],
        ['icone' => 'fa-chart-column', 'titulo' => 'Relatórios completos', 'texto' => 'Velocidade, uso, rotas e mais para a sua gestão.'],
        ['icone' => 'fa-screwdriver-wrench', 'titulo' => 'Gestão de manutenções', 'texto' => 'Controle preventivo por data ou quilometragem.'],
    ],

    'segmentos' => [
        [
            'slug' => 'motoristas-de-aplicativo',
            'icone' => 'fa-taxi',
            'titulo' => 'Motoristas de aplicativo',
            'texto' => 'Mais segurança e controle no dia a dia.',
            'slot' => 'segmento_motorista',
            'eyebrow' => 'Uber, 99 e motoristas autônomos',
            'subtitulo' => 'Mais segurança, autonomia e proteção em cada corrida.',
            'lead' => 'Trabalhe com a tranquilidade de ter o seu veículo monitorado 24 horas por dia, com acompanhamento em tempo real no smartphone e bloqueio de emergência.',
            'descricao' => 'Quem passa o dia inteiro ao volante em trânsito intenso e áreas de risco precisa de respostas ágeis. A Golden Rastreamento oferece tecnologia de alta precisão para motoristas de aplicativo: visualize o trajeto das suas corridas, compartilhe sua localização com pessoas de confiança e conte com recursos essenciais de proteção patrimonial com excelente custo-benefício.',
            'diferenciais' => [
                ['icone' => 'fa-mobile-screen-button', 'titulo' => 'App leve e em tempo real', 'texto' => 'Localize seu veículo a qualquer segundo direto pelo celular Android ou iOS.'],
                ['icone' => 'fa-lock', 'titulo' => 'Bloqueio remoto de emergência', 'texto' => 'Comando prático para interromper o funcionamento em caso de furto ou emergência.'],
                ['icone' => 'fa-route', 'titulo' => 'Histórico de trajetos', 'texto' => 'Consulte rotas percorridas, paradas e horários para conferir suas corridas diárias.'],
                ['icone' => 'fa-sim-card', 'titulo' => 'Chip M2M multioperadora', 'texto' => 'Conexão estável pelas principais operadoras móveis com cobertura em todo o Brasil.'],
                ['icone' => 'fa-bell', 'titulo' => 'Alertas de ignição', 'texto' => 'Receba notificações instantâneas no celular sempre que o carro for ligado.'],
                ['icone' => 'fa-wallet', 'titulo' => 'Custo acessível sem surpresas', 'texto' => 'Planos justos e sem taxas ocultas, pensados para quem vive do volante.'],
            ],
            'whatsapp_msg' => 'Olá! Sou motorista de aplicativo e gostaria de uma proposta de rastreamento veicular.',
        ],
        [
            'slug' => 'veiculos-particulares',
            'icone' => 'fa-car',
            'titulo' => 'Veículos particulares',
            'texto' => 'Mais proteção para você e sua família.',
            'slot' => 'segmento_particular',
            'eyebrow' => 'Carros, motos e utilitários da família',
            'subtitulo' => 'Proteção completa para o seu patrimônio e quem você mais ama.',
            'lead' => 'Acompanhe onde seu carro ou moto está a qualquer instante, configure cercas virtuais de segurança e viaje com muito mais tranquilidade.',
            'descricao' => 'Ter um veículo particular monitorado pela Golden traz a tranquilidade que todo motorista e família buscam. Seja para saber se os familiares chegaram bem ao destino, checar se o carro permanece estacionado com segurança ou receber alertas de velocidade e saída de rota, nossa plataforma reúne os recursos de grandes centrais com a simplicidade que você precisa no dia a dia.',
            'diferenciais' => [
                ['icone' => 'fa-shield-halved', 'titulo' => 'Proteção 24 horas por dia', 'texto' => 'Seu automóvel sempre sob vigilância digital, mesmo estacionado na rua.'],
                ['icone' => 'fa-draw-polygon', 'titulo' => 'Cercas virtuais inteligentes', 'texto' => 'Crie perímetros ao redor de casa, da escola ou do trabalho e receba avisos imediatos.'],
                ['icone' => 'fa-gauge-high', 'titulo' => 'Controle de velocidade', 'texto' => 'Defina limites máximos e receba alerta caso o veículo ultrapasse o padrão configurado.'],
                ['icone' => 'fa-car-burst', 'titulo' => 'Alerta de reboque ou movimento', 'texto' => 'Se o carro for guinchado ou deslocado com a ignição desligada, você é notificado.'],
                ['icone' => 'fa-lock', 'titulo' => 'Corte de ignição remoto', 'texto' => 'Comando prático para interromper o funcionamento em caso de furto confirmado.'],
                ['icone' => 'fa-circle-check', 'titulo' => 'Instalação simplificada', 'texto' => 'Rastreador J16 compacto e discreto, facilmente instalado pelo autoelétrico de confiança.'],
            ],
            'whatsapp_msg' => 'Olá! Gostaria de receber uma proposta de rastreamento para meu veículo particular.',
        ],
        [
            'slug' => 'frotas-empresariais',
            'icone' => 'fa-van-shuttle',
            'titulo' => 'Frotas empresariais',
            'texto' => 'Gestão completa e mais produtividade.',
            'slot' => 'segmento_frota',
            'eyebrow' => 'Empresas, distribuidoras e prestadores de serviço',
            'subtitulo' => 'Redução de custos operacionais e controle total da sua frota.',
            'lead' => 'Aumente a pontualidade nas entregas, elimine desvios de rota e controle o uso dos veículos da sua empresa com telemetria inteligente.',
            'descricao' => 'Gerenciar uma frota sem rastreamento preciso gera custos invisíveis com combustível desperdiçado, manutenções imprevistas e horas improdutivas. A solução corporativa da Golden entrega um painel gerencial robusto: monitore dezenas de veículos simultaneamente no mapa, analise relatórios de velocidade e tempo de motor ocioso, e proteja a carga e a equipe com tecnologia homologada pela Anatel.',
            'diferenciais' => [
                ['icone' => 'fa-users-gear', 'titulo' => 'Visão unificada da frota', 'texto' => 'Acompanhe todos os carros, utilitários e caminhões da empresa na mesma tela em tempo real.'],
                ['icone' => 'fa-gas-pump', 'titulo' => 'Economia de combustível', 'texto' => 'Identifique desvios de trajeto, paradas não autorizadas e excessos de velocidade.'],
                ['icone' => 'fa-clock-rotate-left', 'titulo' => 'Relatórios gerenciais completos', 'texto' => 'Exporte dados consolidados de viagens, quilometragem diária e tempos de parada.'],
                ['icone' => 'fa-screwdriver-wrench', 'titulo' => 'Gestão preventiva de manutenções', 'texto' => 'Agende lembretes preventivos de troca de óleo, pneus e revisões periódicas.'],
                ['icone' => 'fa-layer-group', 'titulo' => 'Kits escaláveis para frotas', 'texto' => 'Opções vantajosas para 5, 10 ou mais veículos com condições especiais no atacado.'],
                ['icone' => 'fa-headset', 'titulo' => 'Suporte dedicado à empresa', 'texto' => 'Atendimento ágil para garantir que a sua operação logística nunca fique desamparada.'],
            ],
            'whatsapp_msg' => 'Olá! Tenho interesse em rastreamento para a frota da minha empresa e gostaria de uma cotação.',
        ],
        [
            'slug' => 'locadoras-de-veiculos',
            'icone' => 'fa-key',
            'titulo' => 'Locadoras de veículos',
            'texto' => 'Controle, eficiência e redução de custos.',
            'slot' => 'segmento_locadora',
            'eyebrow' => 'Locadoras, frotas terceirizadas e revendas',
            'subtitulo' => 'Segurança patrimonial e monitoramento contínuo dos seus contratos.',
            'lead' => 'Proteja seus ativos contra apropriação indébita, acompanhe saídas de perímetro contratual e tenha o controle na palma da sua mão.',
            'descricao' => 'Para locadoras de veículos e empresas de mobilidade, cada carro alugado é um investimento valioso que precisa de acompanhamento rigoroso. Com a Golden, você estabelece cercas geográficas por cidades ou estados, recebe alertas imediatos se houver tentativa de desconexão de bateria e tem o poder de enviar o bloqueio remoto seguro sempre que houver quebra de contrato ou risco iminente ao patrimônio.',
            'diferenciais' => [
                ['icone' => 'fa-battery-quarter', 'titulo' => 'Alerta de desconexão de bateria', 'texto' => 'Aviso instantâneo caso a alimentação principal do rastreador ou bateria seja desconectada.'],
                ['icone' => 'fa-map-location-dot', 'titulo' => 'Cercas de fronteira e município', 'texto' => 'Configure limites autorizados de circulação e seja alertado no ato se o carro cruzar a divisa.'],
                ['icone' => 'fa-lock', 'titulo' => 'Bloqueio remoto seguro', 'texto' => 'Acione a imobilização do veículo diretamente pelo painel administrativo ou app.'],
                ['icone' => 'fa-gauge-simple-high', 'titulo' => 'Hodômetro e quilometragem', 'texto' => 'Controle preciso da quilometragem rodada para cobrança de km excedente e revisões.'],
                ['icone' => 'fa-microchip', 'titulo' => 'Rastreador J16 homologado', 'texto' => 'Hardware certificado pela Anatel, com bateria interna de backup e alta sensibilidade.'],
                ['icone' => 'fa-boxes-stacked', 'titulo' => 'Pronto para alto volume', 'texto' => 'Gerencie dezenas ou centenas de locações com facilidade e rapidez de resposta.'],
            ],
            'whatsapp_msg' => 'Olá! Represento uma locadora de veículos e quero conhecer as condições para monitorar meus carros.',
        ],
        [
            'slug' => 'operacoes-rurais',
            'icone' => 'fa-tractor',
            'titulo' => 'Operações rurais',
            'texto' => 'Acompanhamento incluso em áreas remotas.',
            'slot' => 'segmento_rural',
            'eyebrow' => 'Agronegócio, fazendas e maquinário agrícola',
            'subtitulo' => 'Tecnologia robusta para proteger máquinas e veículos no campo.',
            'lead' => 'Monitore tratores, caminhonetes, pulverizadores e caminhões mesmo em regiões afastadas com chips M2M de sinal ampliado.',
            'descricao' => 'As operações rurais enfrentam desafios singulares: estradas de terra, pontos com sinal instável e equipamentos de alto valor no campo. A Golden Rastreamento oferece conectividade híbrida 4G e 2G com chips multioperadora capazes de registrar trajetos mesmo em áreas remotas. Monitore o horímetro de trabalho das máquinas, evite desvios de maquinário para áreas não autorizadas e proteja o patrimônio do seu agronegócio contra furtos noturnos.',
            'diferenciais' => [
                ['icone' => 'fa-tower-cell', 'titulo' => 'Conectividade no campo', 'texto' => 'Tecnologia 4G/2G com chip multioperadora que se conecta automaticamente à melhor rede disponível.'],
                ['icone' => 'fa-stopwatch', 'titulo' => 'Controle de horas trabalhadas', 'texto' => 'Acompanhe o tempo de operação ativa de tratores e colheitadeiras para planejar manutenções.'],
                ['icone' => 'fa-draw-polygon', 'titulo' => 'Delimitação de talhões e fazenda', 'texto' => 'Desenhe cercas virtuais sobre os talhões e saiba se o maquinário saiu da propriedade.'],
                ['icone' => 'fa-truck-pickup', 'titulo' => 'Caminhonetes e caminhões', 'texto' => 'Monitore o transporte de insumos, colheita e cargas pelas estradas rurais e rodovias.'],
                ['icone' => 'fa-shield-halved', 'titulo' => 'Proteção contra furto de máquinas', 'texto' => 'Alertas de ignição em horários noturnos e possibilidade de bloqueio preventivo.'],
                ['icone' => 'fa-plug-circle-bolt', 'titulo' => 'Equipamento de alta resistência', 'texto' => 'Rastreador projetado para suportar vibrações severas e condições do campo.'],
            ],
            'whatsapp_msg' => 'Olá! Tenho maquinário / operação rural e quero saber mais sobre o rastreamento em áreas remotas.',
        ],
    ],

    // Bloco do equipamento J16: usado na home e em /solucoes a partir de uma única fonte.
    'equipamento_info' => [
        'eyebrow' => 'Rastreador J16 4G/2G',
        'titulo' => 'Equipamento confiável e homologado pela Anatel.',
        'destaque' => 'Anatel',
        'texto' => 'O J16 é uma solução completa para o seu veículo, com conectividade 4G e 2G, chip M2M e recursos avançados de segurança e gestão. Compatível com ampla variedade de modelos.',
        'slot' => 'home_equipamento',
        'checks' => [
            'Homologação Anatel',
            'Conectividade 4G/2G (multioperadora)',
            'Kit com rastreador, chip, relé e chicote',
            'Compatível com ampla variedade de modelos',
        ],
    ],

    'kits' => [
        [
            'id' => 'kit-5',
            'eyebrow' => 'Frota Essencial',
            'numero' => '5',
            'titulo' => '5 veículos',
            'destaque' => false,
            'itens' => ['Kit com 5 rastreadores J16 4G/2G', 'Chips M2M inclusos', 'Acesso à plataforma web e app'],
            'botao' => 'Quero essa solução',
        ],
        [
            'id' => 'kit-10',
            'eyebrow' => 'Frota Profissional',
            'numero' => '10',
            'titulo' => '10 veículos',
            'destaque' => true,
            'rotulo' => 'Mais escolhido',
            'itens' => ['Kit com 10 rastreadores J16 4G/2G', 'Chips M2M inclusos', 'Acesso à plataforma web e app'],
            'botao' => 'Quero essa solução',
        ],
        [
            'id' => 'kit-10-plus',
            'eyebrow' => 'Frota Personalizada',
            'numero' => '10+',
            'titulo' => '10+ veículos',
            'destaque' => false,
            'itens' => ['Quantidade sob consulta', 'Condições especiais', 'Proposta individualizada'],
            'botao' => 'Falar com especialista',
        ],
    ],

    'passos' => [
        ['icone' => 'fa-cart-shopping', 'titulo' => 'Escolha seu kit', 'texto' => 'Selecione a quantidade de veículos.'],
        ['icone' => 'fa-box-open', 'titulo' => 'Receba o equipamento', 'texto' => 'Rastreadores com chips M2M.'],
        ['icone' => 'fa-wrench', 'titulo' => 'Faça a instalação', 'texto' => 'Com profissional de sua confiança, por sua conta.'],
        ['icone' => 'fa-chart-line', 'titulo' => 'Comece a usar', 'texto' => 'Ative e acompanhe tudo pela plataforma.'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Categorias da galeria de vídeos
    |--------------------------------------------------------------------------
    | Uma régua só para o filtro da página pública, o seletor do painel e o rótulo
    | que aparece no cartão. A chave é o valor gravado em videos.categoria: trocar o
    | 'rotulo' é seguro, trocar a chave deixa órfãos os vídeos já cadastrados.
    */
    'video_categorias' => [
        'aplicativo' => ['rotulo' => 'Aplicativo no celular', 'icone' => 'fa-mobile-screen-button'],
        'plataforma' => ['rotulo' => 'Plataforma no computador', 'icone' => 'fa-laptop'],
        'frotas' => ['rotulo' => 'Frotas e carros de aluguel', 'icone' => 'fa-truck'],
        'bloqueio' => ['rotulo' => 'Bloqueio e âncora', 'icone' => 'fa-lock'],
        'financeiro' => ['rotulo' => 'Financeiro e faturas', 'icone' => 'fa-file-invoice-dollar'],
    ],

    // Situação da página de funil na listagem do painel. Só 'publicada' serve no site.
    'funil_statuses' => [
        'rascunho' => 'Rascunho',
        'publicada' => 'No ar',
        'pausada' => 'Pausada',
    ],

    /*
    |--------------------------------------------------------------------------
    | Páginas de funil (divulgação por link)
    |--------------------------------------------------------------------------
    | Página de campanha que não entra no menu, no rodapé nem na busca: só vê quem
    | recebeu o link. O conteúdo é composto por blocos e esta lista é a única fonte
    | dos tipos — o painel oferece apenas os campos que o tipo declara, o parser
    | separa os itens pelas colunas daqui e a página pública ignora tipo desconhecido.
    |
    | Itens são digitados um por linha, com as colunas separadas por |. Quem lê a linha
    | é FunnelBlock::itens(); em 'colunas' a chave é o nome que a view usa para ler o
    | item e o valor é o rótulo que o painel mostra na dica — uma régua só dos dois lados.
    */
    'funil_visibilidade' => [
        'noindex' => 'Invisível na busca — só entra por link (recomendado)',
        'index' => 'Aparece nos buscadores',
        'noindex_nofollow' => 'Invisível e sem seguir os links da página',
    ],

    // Pele da página: uma classe no <body>, definida em golden-funil.css com a mesma
    // paleta do site. Não é escolha de cor solta — são três layouts aprovados.
    'funil_peles' => [
        'ouro' => 'Ouro sobre escuro (padrão da Golden)',
        'noite' => 'Noite azulada',
        'claro' => 'Claro (papel)',
    ],

    // Rótulo e controle de cada campo, na régua do x-admin.field. O tipo do bloco decide
    // quais aparecem; 'rotulos' troca o nome do campo naquele tipo só.
    'funil_campos' => [
        'titulo' => ['label' => 'Título', 'type' => 'text', 'maxlength' => 190],
        'texto' => ['label' => 'Texto', 'type' => 'textarea', 'rows' => 3],
        'corpo' => ['label' => 'Corpo (HTML simples)', 'type' => 'textarea', 'rows' => 12],
        'itens' => ['label' => 'Itens — um por linha', 'type' => 'textarea', 'rows' => 8],
        'imagem' => ['label' => 'Imagem', 'type' => 'imagem'],
        'imagem_alt' => ['label' => 'Descrição da imagem', 'type' => 'text', 'maxlength' => 190],
        'cta_texto' => ['label' => 'Texto do botão', 'type' => 'text', 'maxlength' => 120],
        'cta_destino' => ['label' => 'Destino do botão', 'type' => 'text', 'maxlength' => 255],
        'cta2_texto' => ['label' => 'Texto do segundo botão', 'type' => 'text', 'maxlength' => 120],
        'cta2_destino' => ['label' => 'Destino do segundo botão', 'type' => 'text', 'maxlength' => 255],
        'limite_em' => ['label' => 'Termina em', 'type' => 'datetime-local'],
    ],

    'funil_blocos' => [
        'hero' => [
            'rotulo' => 'Abertura', 'icone' => 'fa-bolt',
            'descricao' => 'A primeira dobra: a promessa, os selos de confiança e a chamada principal.',
            'campos' => ['titulo', 'texto', 'imagem', 'imagem_alt', 'itens', 'cta_texto', 'cta_destino', 'cta2_texto', 'cta2_destino'],
            'colunas' => ['icone' => 'Ícone (fa-…)', 'texto' => 'Selo de confiança'],
            'rotulos' => ['texto' => 'Subtítulo', 'itens' => 'Selos — um por linha'],
            'dica' => 'A foto fica atrás do texto, escurecida: use paisagem (1600 × 900 px). Para pular ao formulário, escreva #formulario no destino.',
        ],
        'beneficios' => [
            'rotulo' => 'Benefícios', 'icone' => 'fa-list-check',
            'descricao' => 'Cartões curtos do que a oferta resolve.',
            'campos' => ['titulo', 'texto', 'itens'],
            'colunas' => ['icone' => 'Ícone (fa-…)', 'titulo' => 'Título', 'texto' => 'Descrição'],
        ],
        'oferta' => [
            'rotulo' => 'Oferta e preço', 'icone' => 'fa-tags',
            'descricao' => 'Os kits com preço, o que inclui e o botão de cada card.',
            'campos' => ['titulo', 'texto', 'itens', 'cta_texto', 'cta_destino'],
            'colunas' => [
                'kit' => 'Nome do kit',
                'avista' => 'Preço à vista (R$)',
                'mensal' => 'Mensalidade (R$)',
                'inclui' => 'O que inclui (separe com ;)',
                'selo' => 'Selo (ex.: mais escolhido)',
            ],
            // Colunas que viram lista quando o bloco é lido: o traço separa os itens do
            // card, este ponto e vírgula separa os benefícios dentro de uma delas.
            'listas' => ['inclui'],
            'rotulos' => ['cta_texto' => 'Texto do botão de cada card'],
            'dica' => 'O preço do primeiro card é o que o Google recebe como preço da oferta.',
        ],
        'prova' => [
            'rotulo' => 'Prova social', 'icone' => 'fa-quote-left',
            'descricao' => 'Depoimentos de quem já usa.',
            'campos' => ['titulo', 'texto', 'itens'],
            'colunas' => [
                'nome' => 'Nome',
                'papel' => 'Cidade ou papel',
                'texto' => 'Depoimento',
                'nota' => 'Nota de 1 a 5',
                'avatar' => 'Foto (URL ou caminho)',
            ],
            'dica' => 'Os depoimentos aprovados no painel entram na faixa automaticamente, com foto e selo quando têm; o que você digitar aqui soma, sem repetir quem já veio de lá.',
        ],
        'video' => [
            'rotulo' => 'Vídeo de vendas', 'icone' => 'fa-play',
            'descricao' => 'Uma apresentação do canal, aberta sem sair da página.',
            'campos' => ['titulo', 'texto', 'cta_texto', 'cta_destino'],
            'rotulos' => ['titulo' => 'Legenda', 'cta_texto' => 'Texto do botão de assistir', 'cta_destino' => 'Link do vídeo no YouTube'],
        ],
        'urgencia' => [
            'rotulo' => 'Urgência', 'icone' => 'fa-stopwatch',
            'descricao' => 'Contagem regressiva até o fim da condição.',
            'campos' => ['titulo', 'texto', 'limite_em', 'cta_texto', 'cta_destino'],
        ],
        'formulario' => [
            'rotulo' => 'Formulário de captura', 'icone' => 'fa-user-plus',
            'descricao' => 'O cadastro do lead, com o nome dele já no WhatsApp de retorno.',
            'campos' => ['titulo', 'texto', 'cta_texto'],
            'rotulos' => ['texto' => 'Linha de confiança abaixo do botão', 'cta_texto' => 'Texto do botão de envio'],
        ],
        'faq' => [
            'rotulo' => 'Dúvidas frequentes', 'icone' => 'fa-circle-question',
            'descricao' => 'As objeções que sobram antes do cadastro.',
            'campos' => ['titulo', 'texto', 'itens'],
            'colunas' => ['pergunta' => 'Pergunta', 'resposta' => 'Resposta'],
        ],
        'conteudo' => [
            'rotulo' => 'Texto sobre a foto', 'icone' => 'fa-align-left',
            'descricao' => 'Um trecho de argumentação com foto e botão no meio do funil.',
            'campos' => ['titulo', 'corpo', 'imagem', 'imagem_alt', 'cta_texto', 'cta_destino'],
            'rotulos' => ['imagem' => 'Foto de fundo'],
            'dica' => 'A foto ocupa a faixa inteira como plano de fundo e escurece por baixo do texto: use paisagem (1600 × 900 px).',
        ],
    ],

    // Menu do site (header + gaveta mobile). Itens com 'grupo' recebem filhos
    // montados pelo AppServiceProvider: 'loja' usa as categorias do catálogo e
    // 'institucional' usa as páginas publicadas no CMS. 'conta' não tem rota fixa:
    // quem já entrou no portal vai para o início, quem não vai, para o login.
    'nav' => [
        ['titulo' => 'Soluções', 'rota' => 'site.solucoes', 'grupo' => 'solucoes', 'filhos' => [
            ['titulo' => 'Funcionalidades da plataforma', 'rota' => 'site.solucoes'],
            ['titulo' => 'Para quem é', 'rota' => 'site.segmentos'],
            ['titulo' => 'Como funciona', 'rota' => 'site.como-funciona'],
        ]],
        ['titulo' => 'Planos e kits', 'rota' => 'site.planos'],
        ['titulo' => 'Loja', 'rota' => 'site.loja.index', 'grupo' => 'loja'],
        ['titulo' => 'Institucional', 'grupo' => 'institucional'],
        ['titulo' => 'Contato', 'rota' => 'site.contato'],
        ['titulo' => 'Área do cliente', 'grupo' => 'conta'],
    ],

    // Menu do painel (sidebar). Item com 'filhos' vira grupo de treeview: o clique abre
    // e fecha o grupo, e o accordion do AdminLTE mantém um só aberto por vez.
    // 'prefixo' acende o item em qualquer rota do recurso (show, edit, estoque...),
    // 'admin' esconde de quem não é administrador, 'bolha' é a chave de
    // AppServiceProvider::pendenciasDoPainel(), 'tom' usa os utilitários .tone-* e
    // 'desligada' é a bandeira que, quando falsa, mostra o aviso e esmaece o item.
    'menu_painel' => [
        ['titulo' => 'Dashboard', 'rota' => 'admin.dashboard', 'prefixo' => 'admin.dashboard', 'icone' => 'fa-gauge-high'],

        // O sino tem bolha própria e a página é de cada pessoa: por isso fica solta, logo
        // depois do Dashboard, e não dentro de um grupo (que no menu é área, não caixa de entrada).
        ['titulo' => 'Notificações', 'rota' => 'admin.notificacoes.index', 'prefixo' => 'admin.notificacoes.', 'icone' => 'fa-bell', 'bolha' => 'notificacoes_novas', 'tom' => 'gold'],

        ['titulo' => 'Comercial', 'icone' => 'fa-chart-simple', 'filhos' => [
            ['titulo' => 'Leads', 'rota' => 'admin.leads.index', 'prefixo' => 'admin.leads.', 'icone' => 'fa-user-plus', 'bolha' => 'leads_novos', 'tom' => 'gold'],
            ['titulo' => 'Clientes', 'rota' => 'admin.clientes.index', 'prefixo' => 'admin.clientes.', 'icone' => 'fa-users'],
            ['titulo' => 'Campanhas', 'rota' => 'admin.campanhas.index', 'prefixo' => 'admin.campanhas.', 'icone' => 'fa-bullhorn'],
            ['titulo' => 'Google Ads', 'rota' => 'admin.google-ads.index', 'prefixo' => 'admin.google-ads.index', 'icone' => 'fa-google'],
            ['titulo' => 'Copiloto do Ads', 'rota' => 'admin.google-ads.copiloto.index', 'prefixo' => 'admin.google-ads.copiloto.', 'icone' => 'fa-robot'],
            ['titulo' => 'Relatório do Ads', 'rota' => 'admin.google-ads.relatorio.index', 'prefixo' => 'admin.google-ads.relatorio.', 'icone' => 'fa-file-lines'],
            ['titulo' => 'Criativo do anúncio', 'rota' => 'admin.google-ads.criativo', 'prefixo' => 'admin.google-ads.criativo', 'icone' => 'fa-wand-magic-sparkles'],
            ['titulo' => 'Marketing (funil)', 'rota' => 'admin.funil.index', 'prefixo' => 'admin.funil.', 'icone' => 'fa-bullseye', 'admin' => true],
            ['titulo' => 'Atribuição de tráfego', 'rota' => 'admin.atribuicao.index', 'prefixo' => 'admin.atribuicao.', 'icone' => 'fa-diagram-project'],
        ]],

        ['titulo' => 'Vendas', 'icone' => 'fa-cart-shopping', 'filhos' => [
            ['titulo' => 'Pedidos', 'rota' => 'admin.pedidos.index', 'prefixo' => 'admin.pedidos.', 'icone' => 'fa-receipt', 'bolha' => 'pedidos_abertos', 'tom' => 'blue'],
            ['titulo' => 'Produtos e estoque', 'rota' => 'admin.catalogo.produtos.index', 'prefixo' => 'admin.catalogo.produtos.', 'icone' => 'fa-boxes-stacked', 'admin' => true],
            ['titulo' => 'Categorias', 'rota' => 'admin.catalogo.categorias.index', 'prefixo' => 'admin.catalogo.categorias.', 'icone' => 'fa-tags', 'admin' => true],
            ['titulo' => 'Cupons de desconto', 'rota' => 'admin.catalogo.cupons.index', 'prefixo' => 'admin.catalogo.cupons.', 'icone' => 'fa-ticket', 'admin' => true],
            ['titulo' => 'Fornecedores', 'rota' => 'admin.catalogo.fornecedores.index', 'prefixo' => 'admin.catalogo.fornecedores.', 'icone' => 'fa-truck', 'admin' => true],
            ['titulo' => 'Loja no site', 'rota' => 'site.loja.index', 'prefixo' => 'site.loja.', 'icone' => 'fa-store', 'externo' => true, 'desligada' => 'loja_ativa'],
        ]],

        ['titulo' => 'Atendimento', 'icone' => 'fa-headset', 'filhos' => [
            ['titulo' => 'Chamados', 'rota' => 'admin.chamados.index', 'prefixo' => 'admin.chamados.', 'icone' => 'fa-life-ring', 'bolha' => 'chamados_abertos', 'tom' => 'amber'],
            ['titulo' => 'Conversas do site', 'rota' => 'admin.assistente.conversas.index', 'prefixo' => 'admin.assistente.conversas.', 'icone' => 'fa-comments', 'bolha' => 'conversas_aguardando', 'tom' => 'amber'],
            ['titulo' => 'Assistente virtual', 'rota' => 'admin.assistente.persona', 'prefixo' => 'admin.assistente.persona', 'icone' => 'fa-robot', 'admin' => true],
            ['titulo' => 'O que o assistente sabe', 'rota' => 'admin.assistente.conhecimento.index', 'prefixo' => 'admin.assistente.conhecimento.', 'icone' => 'fa-book-open', 'admin' => true],
            ['titulo' => 'Telegram & Comunidade', 'rota' => 'admin.telegram.index', 'prefixo' => 'admin.telegram.', 'icone' => 'fa-paper-plane', 'admin' => true],
            ['titulo' => 'Contratos', 'rota' => 'admin.contratos.index', 'prefixo' => 'admin.contratos.', 'icone' => 'fa-file-signature'],
        ]],

        ['titulo' => 'Conteúdo do site', 'icone' => 'fa-file-lines', 'admin' => true, 'filhos' => [
            ['titulo' => 'Páginas', 'rota' => 'admin.conteudo.paginas.index', 'prefixo' => 'admin.conteudo.paginas.', 'icone' => 'fa-newspaper'],
            ['titulo' => 'Imagens do site', 'rota' => 'admin.conteudo.imagens.index', 'prefixo' => 'admin.conteudo.imagens.', 'icone' => 'fa-image'],
            ['titulo' => 'Textos das páginas', 'rota' => 'admin.conteudo.textos.index', 'prefixo' => 'admin.conteudo.textos.', 'icone' => 'fa-heading'],
            ['titulo' => 'Depoimentos', 'rota' => 'admin.conteudo.depoimentos.index', 'prefixo' => 'admin.conteudo.depoimentos.', 'icone' => 'fa-quote-left'],
            ['titulo' => 'Vídeos tutoriais', 'rota' => 'admin.conteudo.videos.index', 'prefixo' => 'admin.conteudo.videos.', 'icone' => 'fa-play'],
            ['titulo' => 'FAQs', 'rota' => 'admin.conteudo.faqs.index', 'prefixo' => 'admin.conteudo.faqs.', 'icone' => 'fa-circle-question'],
        ]],

        ['titulo' => 'Sistema', 'icone' => 'fa-gear', 'admin' => true, 'filhos' => [
            ['titulo' => 'Configurações', 'rota' => 'admin.settings.index', 'prefixo' => 'admin.settings.', 'icone' => 'fa-sliders'],
            ['titulo' => 'Templates de e-mail', 'rota' => 'admin.templates-email.index', 'prefixo' => 'admin.templates-email.', 'icone' => 'fa-envelope-open-text'],
            ['titulo' => 'Faturas PDF (A4)', 'rota' => 'admin.faturas-modelo.index', 'prefixo' => 'admin.faturas-modelo.', 'icone' => 'fa-file-invoice-dollar'],
            ['titulo' => 'Páginas de erro', 'rota' => 'admin.erros.index', 'prefixo' => 'admin.erros.', 'icone' => 'fa-triangle-exclamation'],
            ['titulo' => 'Modo de manutenção', 'rota' => 'admin.manutencao.index', 'prefixo' => 'admin.manutencao.', 'icone' => 'fa-screwdriver-wrench'],
            ['titulo' => 'Segurança Militar', 'rota' => 'admin.seguranca-militar.index', 'prefixo' => 'admin.seguranca-militar.', 'icone' => 'fa-shield-halved'],
            ['titulo' => 'Segurança do acesso', 'rota' => 'admin.seguranca.index', 'prefixo' => 'admin.seguranca.', 'icone' => 'fa-user-lock'],
            ['titulo' => 'Crons', 'rota' => 'admin.crons.index', 'prefixo' => 'admin.crons.', 'icone' => 'fa-clock', 'bolha' => 'crons_com_falha', 'tom' => 'red'],
            ['titulo' => 'Usuários', 'rota' => 'admin.usuarios.index', 'prefixo' => 'admin.usuarios.', 'icone' => 'fa-user-shield'],
            ['titulo' => 'Permissões e Perfis', 'rota' => 'admin.permissoes.index', 'prefixo' => 'admin.permissoes.', 'icone' => 'fa-key'],
            ['titulo' => 'Auditoria', 'rota' => 'admin.activities.index', 'prefixo' => 'admin.activities.', 'icone' => 'fa-list-check'],
        ]],

        // O guia fica solto, fora de grupo e depois de tudo: é consulta, não área do sistema, e
        // quem é vendedor lê o mesmo texto do administrador. Abre em outra aba porque é o tipo de
        // página que fica aberta ao lado do sistema — consultar não pode custar a tela que se
        // estava usando.
        ['titulo' => 'Guia de uso', 'rota' => 'admin.guia.index', 'prefixo' => 'admin.guia.', 'icone' => 'fa-circle-question', 'externo' => true],
    ],

    // Menu do portal do cliente. Mesma árvore, mesmo renderizador (MenuPainel + a sidebar do
    // AdminLTE) e mesma organização do painel: o cliente vê a área dele com a cara do painel,
    // só que com as rotas dele. As bolhas vêm de AppServiceProvider::pendenciasDoPortal(),
    // que conta o que está no nome do cliente, não o total da empresa.
    //
    // `desligada` nomeia a bandeira que esmaece o item: a loja virtual e as duas telas que a
    // veiculação do WHMCS pode fechar. O item esmaecido continua levando à tela, que explica o
    // fechamento em vez de fingir lista vazia.
    'menu_portal' => [
        ['titulo' => 'Início', 'rota' => 'portal.inicio', 'prefixo' => 'portal.inicio', 'icone' => 'fa-house'],

        ['titulo' => 'Pedidos', 'rota' => 'portal.pedidos', 'prefixo' => 'portal.pedidos', 'icone' => 'fa-box-open', 'bolha' => 'pedidos_abertos', 'tom' => 'blue'],

        ['titulo' => 'Atendimento', 'icone' => 'fa-headset', 'filhos' => [
            ['titulo' => 'Meus chamados', 'rota' => 'portal.chamados', 'prefixo' => 'portal.chamados', 'icone' => 'fa-life-ring', 'bolha' => 'chamados_abertos', 'tom' => 'amber'],
            ['titulo' => 'Abrir chamado', 'rota' => 'portal.chamados.criar', 'icone' => 'fa-plus'],
        ]],

        ['titulo' => 'Contratos', 'rota' => 'portal.contratos', 'prefixo' => 'portal.contratos', 'icone' => 'fa-file-signature'],

        ['titulo' => 'Financeiro', 'icone' => 'fa-file-invoice-dollar', 'filhos' => [
            ['titulo' => 'Minhas faturas', 'rota' => 'portal.faturas', 'prefixo' => 'portal.faturas', 'icone' => 'fa-receipt', 'desligada' => 'whmcs_faturas'],
            ['titulo' => 'Meus serviços', 'rota' => 'portal.servicos', 'prefixo' => 'portal.servicos', 'icone' => 'fa-satellite-dish', 'desligada' => 'whmcs_servicos'],
        ]],

        ['titulo' => 'Deixar um depoimento', 'rota' => 'portal.depoimento', 'prefixo' => 'portal.depoimento', 'icone' => 'fa-quote-left'],

        ['titulo' => 'Minha conta', 'icone' => 'fa-user-gear', 'filhos' => [
            ['titulo' => 'Meus dados', 'rota' => 'portal.dados', 'prefixo' => 'portal.dados', 'icone' => 'fa-id-card'],
        ]],

        ['titulo' => 'Loja', 'rota' => 'site.loja.index', 'prefixo' => 'site.loja.', 'icone' => 'fa-store', 'externo' => true, 'desligada' => 'loja_ativa'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Depoimentos do Google Business Profile
    |--------------------------------------------------------------------------
    | As três peças são gravadas em Sistema → Configurações → Chaves de integração,
    | no grupo "Avaliações do Google" — o `.env` abaixo é só o plano de fundo de
    | quem ainda não preencheu a tela, e o banco passa na frente dele a cada
    | requisição (ChavesDeIntegracao::aplicar()). ACCOUNT é `accounts/<id>` (ou o
    | resource completo), LOCATION é `locations/<id>` e TOKEN é o Bearer de uma
    | conta que administra o perfil (Business Profile API v4, escopo
    | mybusiness.businessinformation). Sem as três o painel mostra "não
    | configurado" e a importação não roda; os depoimentos digitados no painel e
    | enviados pelo portal seguem funcionando, e o carrossel mescla as fontes que
    | existirem.
    */
    'google_business' => [
        'account' => env('GOOGLE_BUSINESS_ACCOUNT', ''),
        'location' => env('GOOGLE_BUSINESS_LOCATION', ''),
        'token' => env('GOOGLE_BUSINESS_TOKEN', ''),
        'limite' => (int) env('GOOGLE_BUSINESS_LIMITE', 50),
        'nota_minima' => (int) env('GOOGLE_BUSINESS_NOTA_MINIMA', 4),
    ],

    'google_places' => [
        'place_id' => env('GOOGLE_PLACES_PLACE_ID', ''),
        'api_key' => env('GOOGLE_PLACES_API_KEY', ''),
    ],

    'faq' => [
        ['q' => 'O rastreador funciona em qualquer veículo?', 'a' => 'O J16 4G/2G é compatível com a maioria dos veículos leves, motos e linha pesada. Confirme a compatibilidade no atendimento.'],
        ['q' => 'A instalação é feita pela Golden?', 'a' => 'Não. A instalação é contratada e paga pelo cliente diretamente ao profissional de sua confiança.'],
        ['q' => 'Preciso pagar mensalidade?', 'a' => 'Sim. A conectividade M2M e o acesso à plataforma têm cobrança recorrente. Os valores vigentes são informados na proposta.'],
        ['q' => 'Como funciona o bloqueio remoto?', 'a' => 'O bloqueio é um recurso compatível quando o rastreador é instalado com o chicote/relé adequado.'],
        ['q' => 'Qual a cobertura do chip M2M?', 'a' => 'Cobertura das operadoras nacionais com rede 4G/2G, conforme a região de uso.'],
        ['q' => 'Consigo acessar pelo celular?', 'a' => 'Sim. A plataforma tem acesso web e aplicativo para acompanhar seus veículos.'],
    ],

    'perfis' => [
        'motorista' => 'Motorista profissional / app',
        'empresa' => 'Empresa / frota',
        'locadora' => 'Locadora / prestador',
        'rural' => 'Operação rural',
        'outro' => 'Outro',
    ],

    'preloader' => [
        'cor_padrao' => '#d4a017',
        'cor_secundaria_padrao' => '#f59e0b',
        'fundo_preview' => '#0b0d12',
        'paletas' => [
            ['rotulo' => 'Golden', 'cor' => '#d4a017', 'texto' => '#000000'],
            ['rotulo' => 'Âmbar', 'cor' => '#f59e0b', 'texto' => '#000000'],
            ['rotulo' => 'Ciano', 'cor' => '#06b6d4', 'texto' => '#000000'],
            ['rotulo' => 'Esmeralda', 'cor' => '#10b981', 'texto' => '#000000'],
            ['rotulo' => 'Rubi', 'cor' => '#ef4444', 'texto' => '#ffffff'],
        ],
    ],
];
