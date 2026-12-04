# Lux ERP

## Configuração

O PHP lê as credenciais do banco destas variáveis de ambiente:

- `DB_HOST`
- `DB_NAME`
- `DB_USER`
- `DB_PASS`

Elas precisam estar definidas no processo PHP (PHP-FPM/Apache), não apenas no terminal usado para implantação. Como alternativa para hospedagens sem variáveis de ambiente para PHP, crie `lux-erp-config.php` um nível acima da pasta do projeto/publicação, fora da raiz pública, retornando um array associativo com as chaves `DB_HOST`, `DB_NAME`, `DB_USER` e `DB_PASS`. Restrinja as permissões de leitura desse arquivo à conta do site. Também é possível apontar `LUX_CONFIG_FILE` para um caminho privado diferente. Variáveis de ambiente têm precedência. Sem uma configuração completa, páginas que acessam o banco retornam erro interno e registram o motivo no log do servidor.

Como credenciais já estiveram armazenadas no código do projeto, troque a senha do usuário do banco e atualize o ambiente de produção. Remover o valor do arquivo atual não o remove do histórico do Git.

O arquivo `u121600320_lux.sql` é um dump MariaDB 11.8 e contém dados de exemplo. Importe-o somente em um banco novo ou após backup e conferência do destino; não o execute sobre uma base com dados que devam ser preservados. O dump inclui tabelas legadas em inglês e as tabelas portuguesas usadas pelo fluxo atual. Não remova essas tabelas sem confirmar dependências e dados existentes.

Para gerar um hash de senha master, execute `php gerar-hash.php` em um terminal e informe a senha pela entrada padrão. O script não funciona via web.

## Implantação

- Use HTTPS e configure as variáveis de banco no ambiente do PHP.
- Restrinja permissões do usuário do banco ao schema necessário e mantenha backups testados.
- Use uma versão de PHP suportada pela hospedagem e habilite PDO MySQL.
- O dump usa collation `utf8mb4_uca1400_ai_ci`; confirme compatibilidade da versão MariaDB de produção antes de importá-lo.
- As telas PHP autenticadas ainda carregam Tailwind via CDN; elas dependem de acesso externo ou de uma versão local do CSS. A página inicial usa a folha local.
- Mantenha TLS ativo. No Apache, o `.htaccess` bloqueia a execução de extensões de script em `uploads`; em Nginx ou outro servidor, configure uma regra equivalente.
- O `.htaccess` bloqueia downloads do dump SQL, arquivos de ambiente/documentação e execução de scripts em `uploads`; ele só protege implantações Apache. Em Nginx, configure regras equivalentes e prefira apontar a raiz pública para uma pasta dedicada sem o dump, os arquivos de migração e demais arquivos de desenvolvimento.

Para desenvolvimento local, configure o banco e aplique a migração primeiro; depois inicie o servidor PHP apenas na máquina local com `php -S 127.0.0.1:8000 -t .`. O servidor embutido do PHP não deve ser usado como servidor de produção.

## Funcionalidades recentes e migração

As telas ampliadas de agenda, configurações, equipe, comandas e gestão de planos dependem do schema aditivo em `database/migrations/2026-12-01-saas-features.sql`. Faça backup e confirme o banco de destino antes de executar a migração; ela foi escrita para MariaDB e deve ser aplicada uma única vez. Não foi aplicada automaticamente e não altera/remover registros existentes, mas cria tabelas e colunas necessárias às novas telas.

Para sincronizar novos recebimentos de comandas com o caixa, aplique também `database/migrations/2026-12-02-comanda-cash-sync.sql` após a migração anterior e antes de publicar o código atualizado. Ela adiciona uma referência opcional e única entre um pagamento de comanda e seu lançamento de entrada, sem apagar ou reescrever pagamentos existentes. O histórico anterior permanece sem vínculo e não é importado automaticamente para evitar duplicidades; a tela Financeiro informa os pagamentos históricos ainda não associados ao caixa.

Para habilitar o cancelamento de agendamentos com motivo e permitir clientes sem data de nascimento, aplique `database/migrations/2026-12-03-agendamento-cancelamento-e-cliente.sql` depois das migrações anteriores e antes de publicar o código atualizado. Ela adiciona as observações aos agendamentos e torna a data de nascimento do cliente anulável, preservando os dados existentes.

A exclusão de um agendamento pede confirmação. Se houver itens de comanda associados, eles são preservados e desvinculados do agendamento; os pagamentos continuam ligados às comandas.

O painel Master permite cadastrar planos mensais, vincular empresas e alterar o status manualmente. Os status `ativa`, `atrasada`, `suspensa` e `cancelada` controlam o acesso da empresa; qualquer estado diferente de `ativa` bloqueia o sistema imediatamente, sem período de carência. Novas empresas cadastradas pelo fluxo público ficam suspensas até a liberação manual pelo Master. O limite de profissionais do plano é aplicado a novos cadastros e reativações. Não há cobrança automática, checkout, webhook, processamento de pagamento ou gateway configurado. A integração de pagamentos deve ser escolhida e implementada antes de anunciar cobrança recorrente ou vender acesso de forma autônoma.

Na tela Master **Empresas**, a seção **Backup por empresa** gera e baixa um arquivo JSON dos registros associados à empresa escolhida, incluindo tabelas legadas, dependências vinculadas por relacionamento e fotos locais da empresa/equipe em Base64. A geração exige sessão Master e token CSRF, é transmitida sem salvar o arquivo em diretório público e não inclui usuários Master nem dados de outras empresas. Imagens externas permanecem como referências. O arquivo pode conter dados pessoais, informações financeiras e hashes de senha; proteja-o como dado confidencial. O sistema ainda não oferece uma rotina de restauração/importação desse JSON.

O teste de integração de geração e isolamento está em `tests/company_backup_isolation.php`. Ele só executa quando `RUN_COMPANY_BACKUP_TESTS=1` e `DB_NAME` contém `test` como componente separado; use exclusivamente um banco MariaDB descartável com as migrações aplicadas.
