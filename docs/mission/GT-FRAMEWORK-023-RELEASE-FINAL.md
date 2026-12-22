# GT-FRAMEWORK-023-RELEASE-FINAL — Introspection v0.1.0

**Retomada**
- Feito e provado: tag anotada e GitHub Release `v0.1.0`; o ZIP público coincide com `git archive` em 115 arquivos e foi instalado em consumidores isolados.
- Decisões fechadas: o código funcional permanece idêntico ao SHA aprovado `9473ad9580500ba85ced0c7bb5873ad0c5b55090`; release via workflow com `GITHUB_TOKEN`.
- Bloqueio atual: cadastro Packagist depende do proprietário; a consulta pública retorna 404.
- Próximo passo: o proprietário submete `https://github.com/gouveatech/introspection` em `https://packagist.org/packages/submit/`; depois, homologação Packagist em missão própria.

## Veredito

**APROVADO, PUBLICADO NO GITHUB E ZIP HOMOLOGADO.** O pacote está pronto para cadastro no Packagist. Não está indexado, e este relatório não afirma instalação por Packagist.

## Referências imutáveis

- SHA funcional aprovado na auditoria: `9473ad9580500ba85ced0c7bb5873ad0c5b55090`.
- Commit de preparo e alvo da tag: `b09d7d9bf40e9fbf9a20a98c86e1b5935e75ea87`.
- Tag anotada `v0.1.0`, objeto `661af86a9dc6cce7c6e18f1ec0a29c017dcc5e07` → commit `b09d7d9bf40e9fbf9a20a98c86e1b5935e75ea87`.
- Correção posterior do workflow, sem mudança no alvo da tag: `55ea09a0efab35510bcb165a2f0145df8b638100`.
- [GitHub Release v0.1.0](https://github.com/gouveatech/introspection/releases/tag/v0.1.0).
- O diff entre o SHA aprovado e o alvo da tag em `composer.json`, `src/`, `resources/` e `examples/` é vazio. Dependências e contratos funcionais permanecem os auditados.

## Distribuição pública

- ZIP baixado diretamente de [GitHub v0.1.0](https://github.com/gouveatech/introspection/archive/refs/tags/v0.1.0.zip).
- SHA-256: `2d397e8134beb2a530aec47d136f66779bcb7ae3897da6d770878a58bb6462e0` (145.867 bytes).
- Os 115 arquivos extraídos têm os mesmos caminhos e hashes que `git archive v0.1.0`. O `export-ignore` exclui testes, scripts internos, workflows e arquivos de missão; runtime, schemas, documentação, licença e exemplos permanecem.
- Composer espelhou os arquivos extraídos do ZIP, sem symlinks, em `vendor/gouveatech/introspection`; os 115 arquivos instalados conferem byte a byte com o ZIP.

## Homologação e qualidade

- Em PHP 8.5.13: Composer strict, audit online, lint de 134 arquivos PHP, PHPUnit (191 testes, 1.493 asserções) e PHPStan máximo passaram; sem advisories.
- Consumidor completo isolado: o pacote do ZIP foi instalado em `vendor`; os adaptadores opcionais usados vieram de versões estáveis do Packagist. `validate --strict` e `audit --locked` passaram. Os 12 comandos/exemplos distribuídos passaram com autoload padrão e classmap autoritativo (24 execuções), sem warnings, caminhos do consumidor ou marcadores sintéticos de segredo na saída.
- Consumidor mínimo instalou apenas Introspection, sem dependências GouveaTech opcionais. Strict, audit e autoload autoritativo passaram. Um smoke com collector sintético cobriu snapshot, redaction, JSON/Markdown/agent-context/array exporters, leitura, hash e diff. O exemplo que exige Core respondeu com a orientação documentada para instalar a integração opcional.
- Os consumidores da CI usaram PHP 8.1 e 8.5 em Ubuntu e Windows; a matriz incluiu MySQL 8.4 e PostgreSQL 17 descartáveis. `gtaudit scan --changed` e `git-meta origin/main..HEAD` ficaram sem achados; autoria Git oficial.

## CI e workflow de release

- CI funcional da auditoria: [51097939024](https://github.com/gouveatech/introspection/actions/runs/51097939024), 24/24 jobs verdes.
- CI de preparo: [51104307101](https://github.com/gouveatech/introspection/actions/runs/51104307101), sucesso.
- No primeiro push da tag, [51105124404](https://github.com/gouveatech/introspection/actions/runs/51105124404) aprovou os 24 jobs de código; o job de publicação falhou na comparação entre o SHA do evento e o commit desreferenciado da tag. A execução não criou a release e a tag permaneceu intacta.
- A guarda foi corrigida para comparar o checkout com o commit alvo da tag anotada. A CI final em `main`, [51107606484](https://github.com/gouveatech/introspection/actions/runs/51107606484), concluiu com sucesso: 24 jobs de código verdes e o job antigo de publicação ignorado em `main`.
- O workflow separado `Release` validou a tag imutável e o código aprovado e publicou a release com o `GITHUB_TOKEN`: [51107985529](https://github.com/gouveatech/introspection/actions/runs/51107985529), sucesso.

## Limitações e pendência

- A missão não registrou o pacote no Packagist; a consulta pública P2 retornou HTTP 404. Cadastro manual pelo proprietário permanece pendente; nenhuma credencial foi usada.
- O hash estrutural SHA-256 não é assinatura digital nem prova de autenticidade. Redaction é heurística; snapshots descrevem arquitetura interna e devem ser protegidos como código-fonte. Esses limites permanecem documentados.
- A falha histórica do job de publicação no primeiro evento da tag foi corrigida e validada no CI final e no workflow `Release`; nenhum defeito funcional conhecido permanece.
