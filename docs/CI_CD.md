# CI/CD

## Fluxo

```text
sandbox -> CI -> Pull Request automático para main -> deploy Hostinger
```

`.github/workflows/pipeline.yml` executa Composer, PHPUnit, Pint, Larastan, ESLint, Prettier, TypeScript, o teste do background e o build Vite. A promoção só ocorre em um evento `push` para `sandbox` quando `github.actor` e o proprietário do repositório são `CaiqueRechi`.

A promoção cria ou reutiliza um Pull Request de `sandbox` para `main` e realiza o merge sem aprovação manual depois que o job `ci` passa. A ruleset de `main` proíbe push direto, exclusão e reescrita de histórico, aceitando alterações apenas por Pull Request. Como merges feitos pelo `GITHUB_TOKEN` não iniciam outro workflow de `push`, a promoção emite um `repository_dispatch` explícito para `.github/workflows/deploy.yml`.

## Hostinger

O deploy gera os assets e o cache de rotas da revisão no runner, envia a aplicação compilada por FTP e usa o environment `production`. Publicar o cache junto com o código impede que uma tabela de rotas antiga permaneça ativa na hospedagem. Configure no environment:

- `FTP_SERVER`;
- `FTP_USERNAME`;
- `FTP_PASSWORD`;
- `FTP_SERVER_DIR`.
- `COMPOSER_AUTH`, contendo autenticação somente leitura para instalar o pacote privado `rechi/prospect`.

Use um fine-grained personal access token limitado ao repositório `algo-rechi`, com apenas `Contents: read`, e salve o JSON completo como secret:

```json
{"github-oauth":{"github.com":"TOKEN_FINE_GRAINED"}}
```

O valor nunca deve ser gravado no `.env`, em arquivos Composer ou nos logs. O workflow instala a dependência no runner para validar e compilar a aplicação, mas exclui `vendor` do sincronismo FTP rotineiro para não ultrapassar o limite de sessão da Hostinger.

Quando `composer.lock` mudar, execute o deploy manual com `upload_vendor` habilitado e extraia `vendor.zip` no diretório da aplicação pelo hPanel antes de liberar a nova versão. A hospedagem não precisa receber acesso ao repositório privado.

O pacote `vendor/rechi/prospect` é sincronizado separadamente em toda entrega. Ele possui poucos arquivos e pode ser atualizado sem repetir o upload completo de `vendor`; outras mudanças de dependências continuam usando o arquivo manual.

Proteja o environment e limite-o à branch `main`. Se a conta Hostinger estiver usando a integração Git do hPanel, a alternativa é cadastrar a `main` e o webhook de auto-deploy fornecido pela Hostinger; nesse caso, remova os passos FTP para não realizar dois deploys.

## Configuração do GitHub

1. crie `sandbox` a partir de `main` depois que os workflows estiverem presentes na branch padrão;
2. em **Settings → Actions → General**, permita ao `GITHUB_TOKEN` gravar conteúdo;
3. proteja `main` contra push direto, exclusão e force push, permitindo merge por Pull Request sem aprovação manual para a promoção automatizada;
4. proteja `sandbox` contra force push;
5. em **Settings → Actions → Policies**, limite a execução a atores confiáveis quando o recurso estiver disponível;
6. defina a retenção de logs para o menor período aceito pela operação.

## Uso de minutos e limpeza

O CI usa um único runner, não publica artifacts e cancela automaticamente execuções anteriores da mesma branch. Runners hospedados pelo GitHub são efêmeros e seu filesystem é descartado ao final. Excluir logs depois da execução não recupera minutos já cobrados; a retenção curta reduz armazenamento e exposição de logs, enquanto o job único e `cancel-in-progress` reduzem horas consumidas.

O deploy usa `concurrency` sem cancelamento para impedir dois envios simultâneos à produção.

## Operação

Trabalhe em branches curtas e integre-as em `sandbox`. Não faça force push em `sandbox` ou `main`. Se o Pull Request automático apresentar conflitos, atualize `sandbox` com `main`, resolva-os em uma branch de trabalho e rode o CI novamente.

Para um deploy manual, use **Actions → Deploy Hostinger → Run workflow**. Habilite `upload_vendor` somente quando `composer.lock` mudar; o arquivo único evita milhares de operações FTP e deve ser extraído pelo hPanel no diretório da aplicação.
