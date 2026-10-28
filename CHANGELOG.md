# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Fixed
- Bypass de proxy no cURL do TestCase para execução estável em CI (#6).
- Compatibilização do workflow de CI/CD com o baquara-runner (`ubuntu-latest`) e container PHP (#5).

### Added
- Edição contínua no ciclo ativo, FC opcional (ignora 0) e janelas de 90d e 180d (#9).
- Aba de análise com gráficos vetoriais SVG nativos e correlações neuroafetivas (#8).
- Métricas relacionais do Eixo Lisi (`lisi_sintonia`, `lisi_atrito`, `lisi_ruptura`) e Dicionário de Variáveis (#7).
- Bloqueio de telemetria duplicada no ciclo diário das 06h às 06h com HTTP 409 e reflexo visual (#4).
- Conformidade PWA completa com manifesto, ícone SVG e service worker offline-first (#3).
- Dockerfile com FrankenPHP, Caddyfile e esteira de CI/CD soberana em Forgejo (#2).
- Inicialização do repositório em conformidade com o padrão GOST Lilya (#1).
