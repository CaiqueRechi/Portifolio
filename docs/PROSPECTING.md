# Prospecção, Redis e Telescope

## Limite entre os repositórios

O Portifolio instala `rechi/prospect` como dependência Composer. Modelos, migrations, jobs, serviços, provedores e contratos da API de prospecção pertencem ao repositório `algo-rechi`. Alterações nessas regras devem ser testadas, versionadas e lançadas naquele repositório; este projeto recebe a atualização por uma nova versão no `composer.lock`.

O host fornece:

- `App\Models\User` e a tabela `users`;
- autenticação web, usuário ativo e e-mail verificado;
- permissões `prospecting.view` e `prospecting.manage`;
- banco de dados, Redis, workers e scheduler;
- credenciais externas, sem exposição no frontend.

As tabelas do pacote usam o prefixo `prospecting_`. Isso mantém `prospecting_leads` separado da tabela comercial `leads` do Portifolio.

## API e autorização

A API fica em `/api/prospecting/v1`. Requisições de leitura exigem `prospecting.view`; alterações exigem `prospecting.manage`. As duas permissões são críticas, negadas por padrão e podem ser concedidas pelo proprietário no controle de acessos.

O pacote registra o agendamento diário de descoberta. A aplicação precisa executar o scheduler e manter um worker Redis ativo:

```bash
php artisan schedule:run
php artisan queue:work redis --queue=default
```

## Painel administrativo

Usuários com `prospecting.view` recebem o item **Prospecção** na navegação principal. A lista visual fica em `/admin/prospecting` e apresenta métricas, busca por empresa, domínio, cidade ou segmento, filtros por status e score mínimo e paginação.

Cada resultado abre uma análise detalhada com dados públicos da empresa, score, sinais, auditoria técnica e a análise por IA quando disponível. As páginas do painel apenas apresentam dados do pacote; descoberta, auditoria, pontuação e transições continuam pertencendo ao `algo-rechi`.

Quando nenhum resultado estiver disponível, confirme que existe uma busca habilitada, que o scheduler está executando e que a fila possui um consumidor ativo.

Usuários com `prospecting.manage` podem cadastrar rotinas diretamente no painel, informando segmento, cidade, UF, até cinco termos e um limite diário de no máximo 20 empresas. Novas rotinas usam exclusivamente `openstreetmap`; o botão **Executar agora** enfileira a descoberta e possui uma janela de cinco minutos contra cliques duplicados.

O provider gratuito consulta Nominatim e Overpass, armazena a delimitação da cidade por 30 dias e respeita os limites do serviço público. `manual_seed` fica desabilitado em produção para impedir registros sintéticos. A cobertura de site e telefone depende do que estiver publicado no OpenStreetMap, e toda apresentação mantém a atribuição aos contribuidores.

Em produção, configure o cron do Laravel para `schedule:run` a cada minuto e use um supervisor para reiniciar o worker em falhas ou deploys.

## Redis

Os padrões do `.env.example` usam Redis para cache, sessão e fila:

```dotenv
CACHE_STORE=redis
SESSION_DRIVER=redis
SESSION_CONNECTION=default
QUEUE_CONNECTION=redis
REDIS_CLIENT=phpredis
REDIS_HOST=127.0.0.1
REDIS_PORT=6379
REDIS_DB=0
REDIS_CACHE_DB=1
REDIS_QUEUE=default
```

O ambiente precisa da extensão `phpredis` ou de outro cliente explicitamente configurado. Os testes mantêm cache e sessão em memória e filas síncronas, sem depender de um servidor Redis.

## Telescope

Telescope registra requisições, exceções, queries, jobs, cache, Redis e tarefas agendadas. Fora do ambiente local, somente usuários com `telescope.view` podem abrir `/telescope`. Senhas, tokens, cookies e headers de autorização são ocultados.

Use `TELESCOPE_ENABLED=false` quando a coleta não for necessária. O scheduler remove diariamente entradas mais antigas que `TELESCOPE_PRUNE_HOURS`, cujo padrão é 48 horas.

## Atualização do algoritmo

1. implemente e valide a alteração no `algo-rechi` com `composer test`;
2. publique uma versão semântica no repositório do pacote;
3. atualize somente a dependência com `composer update rechi/prospect`;
4. revise o `composer.lock` e execute migrations em homologação;
5. rode Pint, Larastan e toda a suíte PHPUnit do Portifolio;
6. reinicie workers após o deploy.

## Deploy e rollback

Antes do deploy, faça backup do banco e confirme Redis, worker, scheduler, `APP_OWNER_USER_ID` e credenciais de provedores. Execute:

```bash
composer install --no-dev --optimize-autoloader
php artisan migrate --force
php artisan config:cache
php artisan route:cache
php artisan queue:restart
```

Para rollback de aplicação, restaure a revisão anterior e seu `composer.lock`. Reverta migrations somente depois de confirmar que não há dados de prospecção que precisem ser preservados; todas as migrations do pacote possuem `down()`. A remoção do pacote não deve remover automaticamente suas tabelas.
