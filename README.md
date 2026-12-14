# UPLY

## Configuração

O PHP lê as credenciais do banco destas variáveis de ambiente:

- `DB_HOST`
- `DB_NAME`
- `DB_USER`
- `DB_PASS`

Elas precisam estar definidas no processo PHP (PHP-FPM/Apache), não apenas no terminal usado para implantação. Como alternativa para hospedagens sem variáveis de ambiente para PHP, crie `lux-erp-config.php` um nível acima da pasta do projeto/publicação, fora da raiz pública, retornando um array associativo com as chaves `DB_HOST`, `DB_NAME`, `DB_USER` e `DB_PASS`. Restrinja as permissões de leitura desse arquivo à conta do site. Também é possível apontar `LUX_CONFIG_FILE` para um caminho privado diferente. Variáveis de ambiente têm precedência. Sem uma configuração completa, páginas que acessam o banco retornam erro interno e registram o motivo no log do servidor.

Como credenciais já estiveram armazenadas no código do projeto, troque a senha do usuário do banco e atualize o ambiente de produção. Remover o valor do arquivo atual não o remove do histórico do Git.

O arquivo `database/u121600320_uply.sql` é um dump MariaDB 11.8, gerado em 04/12/2026, e contém dados de exemplo. Ele representa o schema-base atual e deve ser importado somente em um banco novo e vazio; para testes, use um banco descartável. Não o execute sobre uma base existente ou com dados que devam ser preservados. O dump inclui tabelas legadas em inglês e as tabelas portuguesas usadas pelo fluxo atual. Não remova essas tabelas sem confirmar dependências e dados existentes.

Para gerar um hash de senha master, execute `php gerar-hash.php` em um terminal e informe a senha pela entrada padrão. O script não funciona via web.

## Implantação

- Use HTTPS e configure as variáveis de banco no ambiente do PHP.
- Restrinja permissões do usuário do banco ao schema necessário e mantenha backups testados.
- Use uma versão de PHP suportada pela hospedagem e habilite PDO MySQL.
- O dump usa collation `utf8mb4_uca1400_ai_ci`; confirme compatibilidade da versão MariaDB de produção antes de importá-lo.
- As telas PHP autenticadas ainda carregam Tailwind via CDN; elas dependem de acesso externo ou de uma versão local do CSS. A página inicial usa a folha local.
- Mantenha TLS ativo. No Apache, o `.htaccess` bloqueia a execução de extensões de script em `uploads`; em Nginx ou outro servidor, configure uma regra equivalente.
- O `.htaccess` bloqueia downloads do dump SQL, arquivos de ambiente/documentação e execução de scripts em `uploads`; ele só protege implantações Apache. Em Nginx, configure regras equivalentes e prefira apontar a raiz pública para uma pasta dedicada sem o dump, os arquivos de migração e demais arquivos de desenvolvimento.

Para desenvolvimento local, crie um banco MariaDB descartável, importe nele `database/u121600320_uply.sql` e configure as credenciais do PHP. Depois, inicie o servidor PHP apenas na máquina local com `php -S 127.0.0.1:8000 -t .`. O servidor embutido do PHP não deve ser usado como servidor de produção.

## Atualizações e cache

- As páginas PHP usam `urlRecursoVersionado()` para gerar URLs de arquivos locais em `assets` com `?v=` e o SHA-256 do conteúdo. CSS, JavaScript, logo e favicon recebem uma nova URL quando seus arquivos mudam; arquivos iguais mantêm a mesma URL. Use o mesmo helper para novos recursos locais, inclusive fontes. Ele não versiona dependências externas nem URLs escritas dentro de CSS ou JavaScript: ao adicioná-las, providencie seu versionamento ou sua revalidação.
- A página inicial agora é `index.php`: ela retorna `Cache-Control: no-cache`, permitindo armazenamento com revalidação. As páginas e respostas da aplicação que usam sessão, incluindo a API da agenda, retornam `private, no-store`. Não configure o servidor ou a CDN para armazenar essas respostas privadas. Imagens enviadas por usuários têm nomes aleatórios por upload; o Apache as serve com `private, no-cache`.
- Em Apache, habilite `mod_headers`, `mod_rewrite`, `AllowOverride` e PHP para que o `.htaccess` funcione. Os arquivos de `assets` usam `public, no-cache`: podem ser mantidos em cache, mas devem ser revalidados antes do uso; quando não mudam, Apache pode responder `304`. URLs antigas de `/index.html` redirecionam para `/index.php`. A revalidação é necessária mesmo com o hash: o servidor não conserva cópias antigas dos arquivos e uma URL com hash antigo pode servir o arquivo atual. Não substitua essa política por cache longo `immutable`.
- Em Nginx ou outro servidor, configure as mesmas políticas para `/assets/` e `/uploads/`, mantenha o PHP como índice da raiz, redirecione `/index.html` para `/index.php` e respeite os cabeçalhos gerados pelo PHP. O servidor PHP de desenvolvimento não lê `.htaccess`; ele não valida essas regras de produção.
- Na CDN ou proxy, não ignore o parâmetro `v` na chave de cache, respeite `no-cache`/`no-store`, revalide com a origem e não aplique regras de cache forçado a HTML, API ou uploads privados. Dependências de terceiros, como o Tailwind carregado pela CDN, seguem o versionamento e as políticas do fornecedor. Não há service worker ou manifesto instalável no projeto; se forem adicionados, seu ciclo de atualização e seus caches precisam seguir a mesma estratégia.
- Publique arquivos e código de uma mesma versão de forma coordenada em todos os servidores. Se o OPcache estiver configurado para não verificar alterações, reinicie/recarregue o PHP conforme a configuração da hospedagem. A mudança é percebida na próxima navegação ou recarga da página, não automaticamente em uma aba que permanece aberta. Um cache configurado anteriormente para manter HTML ou arquivos sem revalidação pode exigir uma invalidação inicial na CDN; as novas políticas não modificam respostas já armazenadas.

Para validar após publicar, execute `php tests/assets_versioning.php` e, no navegador, abra a página, anote o `?v=` de um CSS ou JS e recarregue. Uma alteração nesse arquivo deve produzir outro hash; um arquivo inalterado deve manter o mesmo. Na aba de rede, confira `Cache-Control` e a revalidação `304` de um recurso inalterado, além de `private, no-store` nas respostas autenticadas. Faça essa conferência pela URL pública, pois CDN, proxy e configuração de produção podem alterar os cabeçalhos.

## Schema e alterações de banco

O dump-base inclui estruturas usadas por funcionalidades atuais, entre elas configurações da empresa, planos e assinaturas, campos de observação dos agendamentos, data de nascimento opcional dos clientes e vínculo entre pagamentos de comanda e lançamentos de caixa. Esses elementos no dump não constituem uma migração para bancos existentes.

Toda alteração futura de schema deve incluir uma migração incremental compatível com instalações existentes, além da atualização do dump-base para bancos novos. A migração precisa documentar pré-requisitos, ordem de aplicação e validação em banco descartável; não deve ser aplicada automaticamente pela aplicação.

Os registros de clientes usam códigos numéricos únicos de seis dígitos; os demais tipos cadastráveis usam cinco dígitos. Os zeros à esquerda fazem parte do código. Esses códigos são referências de exibição e busca: as chaves primárias e estrangeiras continuam sendo os IDs internos. Para banco existente, faça backup e aplique as migrações em ordem antes de publicar o código. Elas podem ser executadas individualmente conforme as instruções abaixo ou, se nenhuma delas tiver sido aplicada, em um único passo por meio de `database/migrations/2026-12-11-migracoes-consolidadas.sql`. O arquivo consolidado reúne as nove migrações em ordem de dependência; não o execute junto com os arquivos individuais nem em uma base que já tenha recebido qualquer uma delas. Valide o arquivo completo em uma cópia descartável da base; a migração de códigos interrompe a execução se algum tipo exceder seu limite. Bancos novos devem ser importados pelo dump-base atualizado, sem executar as migrações nem o arquivo consolidado.

O dashboard registra na empresa quando os primeiros passos de configuração forem concluídos, para não exibir novamente o tutorial. A primeira seção após a saudação resume os atendimentos do dia, em ordem cronológica.

O catálogo de serviços permite cadastrar e editar categorias e serviços por empresa. As listagens permitem pesquisa, ordenação por coluna, exportação CSV e paginação local. A migração de catálogo converte os textos de categoria antigos em registros vinculados, mantendo também o campo legado de texto para compatibilidade. Fotos do catálogo são incluídas no backup por empresa. O pagamento antecipado via PIX permanece indisponível até existir configuração de recebimento, e adicionais ainda não são cadastráveis.

Ao concluir um agendamento, o recebimento é lançado na comanda vinculada ou em uma nova comanda e sincronizado ao caixa; a taxa de comissão é registrada por serviço para preservar o histórico. O relatório separa comissões apuradas de pagamentos efetivamente lançados no caixa.

A agenda aceita um ou mais serviços por atendimento; duração e valor são somados para sugerir horários. As opções e a gravação respeitam o expediente empresarial configurado, recusando horários fora dele ou que ultrapassem o fechamento. Horários de início e término usam HH:MM em 24 horas.

Para verificar a formatação dos horários durante a digitação, abra `tests/agenda_horarios_input.html` em um navegador.

A lista “Horários bloqueados” permite consultar os bloqueios do período, editá-los ou excluí-los mediante confirmação. Profissionais sem permissão para gerenciar a agenda geral podem alterar apenas seus próprios bloqueios.

A integração de bloqueios pode ser verificada com `php tests/agenda_bloqueios.php` em um servidor local com banco descartável, definindo `AGENDA_TESTE_DESCARTAVEL=1`, `AGENDA_TESTE_URL`, `AGENDA_TESTE_EMAIL`, `AGENDA_TESTE_SENHA` e `AGENDA_TESTE_PROFISSIONAL` (ID de um profissional ativo). O teste cria e exclui um bloqueio; nunca o execute com dados reais.

A exclusão de um agendamento pede confirmação. Se houver itens de comanda associados, eles são preservados e desvinculados do agendamento; os pagamentos continuam ligados às comandas.

O painel Master permite configurar os preços mensais e anuais dos planos fixos, vincular empresas e alterar o status manualmente. O valor por ciclo é registrado na atribuição; preços posteriores não alteram assinaturas existentes. O valor mensal legado de planos anuais é o equivalente anual dividido por 12, arredondado. Datas de vencimento de planos pagos são informativas e não renovam automaticamente. Os status `ativa`, `atrasada`, `suspensa` e `cancelada` controlam o acesso da empresa; qualquer estado diferente de `ativa` bloqueia o sistema imediatamente, sem período de carência. Novas empresas cadastradas pelo fluxo público ficam suspensas até a liberação manual pelo Master. O limite de profissionais do plano é aplicado a novos cadastros e reativações. Não há cobrança automática, checkout, webhook, processamento de pagamento ou gateway configurado. Mercado Pago é o provedor previsto, mas ainda requer implementação e configuração segura antes de anunciar cobrança recorrente.

Para disponibilizar os planos Solo, Equipe e Completo em banco existente, aplique `database/migrations/2026-12-07-planos-vitrine.sql` após a migração de códigos, com backup e validação em banco descartável. Ela usa uma procedure temporária e requer permissões para criá-la, executá-la e removê-la. A migração cria ou atualiza e ativa os três planos no Master; seus limites passam a valer para assinaturas ativas vinculadas. Não altera assinaturas nem mensalidades anteriormente registradas nas empresas, que devem ser conferidas antes da aplicação. Bancos novos já recebem os planos no dump-base. A vitrine lê preços e limites do Master, e a seleção é apenas visual: não é persistida, não altera acesso e não inicia pagamento. O Mercado Pago será integrado posteriormente; recursos indisponíveis são apresentados separadamente como Fase 2.

Após essa migração, `database/migrations/2026-12-07-planos-trial-migracao.sql` cria o plano Teste Gratis (R$ 0, limite de 1 profissional e duração de 15 dias), migra para ele as empresas sem um dos planos protegidos Solo, Equipe ou Completo, valida os vínculos e então remove os demais planos. Empresas sem linha de assinatura recebem uma nova associação, preservando o status de acesso existente. Para associações ativas, o prazo começa na execução da migração; atribuições futuras iniciam os 15 dias quando o Master ativa o Teste Gratis. A aplicação calcula o bloqueio pela data da próxima cobrança, sem gateway de pagamento. A migração exige backup, avaliação prévia da lista de empresas e validação em banco descartável; não foi aplicada automaticamente.

Em instalações existentes, após as migrações de vitrine e trial, faça backup e valide `database/migrations/2026-12-09-master-ciclos.sql` em uma cópia descartável antes de aplicá-la uma vez e publicar o código. O banco novo já inclui as colunas no dump-base. A migração mantém assinaturas anteriores como mensais, sem preço anual configurado e sem criar cobranças; o valor histórico mensal continua disponível em `companies.valor_mensalidade`. O financeiro exibe apenas vencimentos informativos e eventos administrativos, nunca transações simuladas.

Na tela Master **Empresas**, a seção **Backup por empresa** gera e baixa um arquivo JSON dos registros associados à empresa escolhida, incluindo tabelas legadas, dependências vinculadas por relacionamento e fotos locais da empresa/equipe em Base64. A geração exige sessão Master e token CSRF, é transmitida sem salvar o arquivo em diretório público e não inclui usuários Master nem dados de outras empresas. Imagens externas permanecem como referências. O arquivo pode conter dados pessoais, informações financeiras e hashes de senha; proteja-o como dado confidencial. O sistema ainda não oferece uma rotina de restauração/importação desse JSON.

O teste de integração de geração e isolamento está em `tests/company_backup_isolation.php`. Ele só executa quando `RUN_COMPANY_BACKUP_TESTS=1` e `DB_NAME` contém `test` como componente separado; use exclusivamente um banco MariaDB descartável com o schema atual, por exemplo, preparado a partir do dump-base.
