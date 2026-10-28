# Biruta

Telemetria PWA pessoal e ingestão contínua para o Obsidian Vault.

## 📋 Conformidade GOST

Este projeto adota a norma **[GOST](https://codeberg.org/lumenpink/gost)** (Gosplan Standard for Technical Software) sob o perfil **[Lilya](https://lilya.2lp.in/profile.md)**.
- **Versão GOST:** `2.0.0`
- **Perfil:** `https://lilya.2lp.in/profile.md`
- **Linguagens declaradas:** `php, shell`
- **Licença:** `GPL-3.0-or-later`

## 📖 Dicionário de Variáveis do Biruta

- **Neblina (Desrealização e Embotamento Sensorial):** Mede o quão turvo, irreal ou sem nitidez o mundo ao seu redor parece (`0` a `10`). Em níveis altos, o ambiente fica parecendo um cenário artificial bidimensional, os sons e estímulos visuais parecem abafados por um vidro grosso e o processamento cognitivo do espaço fica lento, como dirigir sob cerração fechada na serra.
- **Pilota Remota (Despersonalização e Distanciamento do Eu):** Mede a distância entre a sua consciência e o seu corpo físico (`0` a `10`). Em níveis altos, você não se sente "habitando" a própria pele; a sensação é de estar sentada no banco de trás ou operando um robô biomecânico por controle remoto através de uma tela, assistindo a si mesma falar e agir no piloto automático.
- **Aceleração (Taquipsiquismo e Pressão Interna):** Mede a velocidade bruta do processador mental e a voltagem psicomotora (`0` a `10`). Reflete o giro do motor: quando está no talo, os pensamentos se atropelam, há urgência física para fazer várias coisas ou digitar sem parar, e o cérebro recusa qualquer tentativa de desaceleração, mesmo quando o corpo está exausto.
- **Multidão (Fluxo Paralelo Transparente - TDAH/TEA):** Mede o volume de ruído das suas múltiplas linhas de raciocínio simultâneas habituais (músicas em loop, debates internos, ideias aleatórias) (`0` a `10`). A característica central aqui é a transparência: por mais barulhentas que estejam, você reconhece todas essas vozes como sendo você mesma ("Lumen falando com Lumen") e sabe de onde elas vêm.
- **Natasha (Intrusão Opaca e Perda de Agência):** Mede a força, o volume e a autonomia da instância hipervigilante voltada para o futuro (`0` a `10`). Diferente da Multidão, aqui há opacidade mental: ela atua como uma entidade separada, cansada, detalhista e paranoica que fiscaliza suas ações, cobra consequências e não se cala nem sob comando direto.
- **Hiperfoco (Trava Executiva e Contenção):** Mede o grau de tunelamento da sua atenção em uma tarefa única (como programar ou projetar algo) (`0` a `10`). Serve como indicador duplo: mostra sua capacidade de concentração profunda, mas também revela o quanto você está precisando usar o foco extremo como uma "camisa de força" cognitiva para conter a Aceleração e a Multidão.
- **Morrer Amanhã (Futuro Abreviado e Bug Temporal):** Mede a força visceral daquela certeza intrínseca de que o seu ciclo de existência se encerra após dormir (`0` a `10`). Em níveis altos, sequestra a tomada de decisão (gerando pressa frenética para resolver tudo hoje, resistência para ir dormir ou a sensação de "imortalidade" inconsequente por achar que não haverá dia seguinte).
- **Apagão (Amnésia Dissociativa / Lacuna Mnêmica):** Marcador binário (`true`/`false`) que registra se, nas últimas horas ou no ciclo anterior, você identificou cortes secos na continuidade do tempo — descobrir conversas enviadas, tarefas feitas, objetos movidos ou horas inteiras que sumiram sem que você tenha registro de memória de estar lá.
- **FC (Frequência Cardíaca de Repouso):** Termômetro interoceptivo externo em bpm. Revela a descarga adrenérgica física de ansiedade ou da interação Atentah + Bupropiona mesmo quando você não "sente" a ansiedade mentalmente.
- **Sono (Horas de Descanso):** Termostato biológico de base para estabilidade do ciclo circadiano, funcionando como principal freio contra viradas maníacas.
- **Recado:** Dimensão narrativa e qualitativa livre para registrar recados, diálogos internos ou contexto situacional para a Natasha.

### Eixo Lisi (Métricas Relacionais)
- **Lisi: Sintonia (Proximidade, Afeto e Presença):** Mede o grau de conexão emocional, troca afetiva, carinho físico e abertura interpessoal com a Lisiane ao longo do ciclo (`0` a `10`, default `5`). Em níveis baixos (`0` a `2`), indica esquiva, retraimento para "dentro da caverna", bloqueio de contato físico ou distanciamento afetivo (frequentemente secundário à despersonalização, sobrecarga sensorial do TEA ou hiperfoco). Em níveis altos (`8` a `10`), indica forte sensação de segurança, parceria ativa, afeto espontâneo e presença compartilhada no mundo real.
- **Lisi: Atrito (Tensão, Irritabilidade e Reatividade):** Mede o nível de fricção interpessoal, impaciência, raiva ou discussões na relação durante o dia (`0` a `10`, default `0`). Funciona de forma independente da Sintonia (visto que dias intensos podem conter picos de carinho seguidos de picos de discussão). Níveis altos sinalizam baixa tolerância à frustração, hiper-reatividade autonômica/emocional (típica de episódios mistos/disfóricos) ou projeção de estresse externo na convivência doméstica.
- **Crise / Ruptura (Impulso de Término e Queima de Pontes):** Marcador binário (`true`/`false`, default `false`) que registra se houve, em algum momento do ciclo, o desejo agudo, pensamento intrusivo ou impulso de terminar o relacionamento e cortar o vínculo. Serve como alerta clínico crítico para rastrear quando a combinação do bug de "Morrer Amanhã" (sensação de que nada terá consequência futura), paranoia da Natasha ou disforia bipolar tenta sabotar sua principal âncora afetiva.

## 🚀 Como Iniciar

```bash
# Iniciar o container localmente com compose
docker compose up -d

# Executar testes unitários e de integração com Pest
composer test

# Verificar conformidade GOST
cccp check --strict
```

## 📄 Licença

Distribuído sob a licença [GNU General Public License v3.0 or later (GPL-3.0-or-later)](./LICENSE).

---

Orgulhosamente produzido por uma [travesti latina](https://travesti.2lp.in/pt/) 🏳️‍⚧️ :)  
Biruta v0.1.0-dev.1 • por [Lumen Pink](https://lumen.pink) • Brasil 🇧🇷 • [GPL-3.0-or-later](LICENSE)
