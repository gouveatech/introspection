# GT-FRAMEWORK-023-PACKAGIST-FINAL — Introspection v0.1.0

**Retomada**
- Feito e provado: Packagist resolveu v0.1.0 por dist e source em consumidores independentes; os dois apontam para b09d7d9bf40e9fbf9a20a98c86e1b5935e75ea87.
- Decisões fechadas: as tags existentes foram preservadas; consumidores full/minimal não configuram fontes alternativas e as dependências resolvidas são estáveis.
- Bloqueio atual: nenhum defeito funcional ou de distribuição foi reproduzido.
- Próximo passo: validar autoria, publicar este relatório e confirmar a CI documental.

## Veredito

**APROVADO, PUBLICADO E HOMOLOGADO PELO PACKAGIST.**

## Referências públicas

- Pacote: [gouveatech/introspection no Packagist](https://packagist.org/packages/gouveatech/introspection), v0.1.0 estável.
- [GitHub Release v0.1.0](https://github.com/gouveatech/introspection/releases/tag/v0.1.0).
- SHA funcional aprovado: 9473ad9580500ba85ced0c7bb5873ad0c5b55090.
- Commit de release e alvo da tag: b09d7d9bf40e9fbf9a20a98c86e1b5935e75ea87.
- Tag anotada v0.1.0: objeto 661af86a9dc6cce7c6e18f1ec0a29c017dcc5e07 → commit b09d7d9bf40e9fbf9a20a98c86e1b5935e75ea87.
- Os locks públicos registram source https://github.com/gouveatech/introspection.git e dist ZIP do GitHub API. Source e dist referenciam o mesmo commit integral acima.

## Instalação pública e integridade

Foram usados consumidores Composer limpos, fora dos checkouts e sem configuração repositories:

- introspection-minimal-dist instalou com composer require gouveatech/introspection:0.1.0 e sem pacotes GouveaTech opcionais.
- introspection-source-full instalou por source com adaptadores e integrações opcionais públicas estáveis.
- introspection-dist-full instalou pelo ZIP dist público com as mesmas dependências estáveis.

Os locks confirmam versão v0.1.0, source.reference e dist.reference iguais ao alvo da tag, sem aliases, versões dev ou fontes alternativas. O clone source está no SHA esperado e limpo. Os arquivos extraídos em vendor no consumidor dist correspondem, caminho a caminho e por SHA-256, aos 115 arquivos do git archive da tag.

## Homologação funcional

A execução foi feita com PHP 8.1.33 e PHP 8.5.13, usando autoload padrão e classmap autoritativo.

- Consumidores full source e dist: os 12 exemplos distribuídos passaram em cada combinação. Foram verificados snapshots, JSON, contexto para agentes, diff, isolamento de dois tenants, redaction, comandos de rotas/container/schema, resultados de erro esperados e ausência de warnings, segredos sintéticos ou caminho absoluto do consumidor. As oito combinações passaram.
- Consumidor mínimo dist: classes centrais carregaram e a instalação permaneceu sem dependências opcionais GouveaTech; o smoke passou nos dois PHP e nos dois modos de autoload.
- Os seis consumidores executaram composer validate --strict e composer audit --locked; a auditoria online do Packagist não encontrou advisories.

## CI e qualidade

- CI em main no commit d51800ceb7ac94b2f529a35d52a5c7f3ae511be0: [run 51112291111](https://github.com/gouveatech/introspection/actions/runs/51112291111), 24/24 jobs de código verdes.
- Workflow da release pública: [run 51107985529](https://github.com/gouveatech/introspection/actions/runs/51107985529), sucesso.
- A missão não alterou src, exemplos, schemas, dependências nem tags; limitou-se à prova de instalação pública e ao registro da homologação.

## Limitações

Não foram encontrados defeitos novos. SHA-256 dos snapshots continua sendo hash estrutural e não assinatura digital; a homologação não atribui autenticidade criptográfica aos arquivos externos.

## Bloco Retomada

- Feito e provado: source e dist públicos v0.1.0, refs alinhadas, 115 arquivos íntegros, 12 exemplos e PHP 8.1/8.5 nos dois modos de autoload.
- Decisões fechadas: nenhum código funcional foi alterado e a tag não foi movida.
- Bloqueio atual: nenhum; commit e CI deste relatório são os passos finais.
- Próximo passo: publicar o relatório e liberar a reserva.
