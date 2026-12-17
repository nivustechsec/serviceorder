# Changelog — Service Order (serviceorder)

Formato: versão — data — mudanças. Versionamento semântico (MAIOR.MENOR.CORREÇÃO), 0.x enquanto o plugin
estiver em desenvolvimento:

- **Só correção de bug** → sobe o último número: 0.3.0 → 0.3.1 → 0.3.2.
- **Funcionalidade nova** (com ou sem correções junto) → sobe o do meio e zera o último: 0.3.2 → 0.4.0.
- **Mudança que quebra compatibilidade** → a partir da 1.0.0, sobe o primeiro: 1.4.2 → 2.0.0
  (em 0.x, sobe o do meio).

## 1.0.0-rc.2 — 2026-12-17
Funciona também no **GLPI 12**. É a única função nova depois da rc.1, uma exceção pedida para a 1.0.0 sair já
compatível. O mesmo pacote serve ao GLPI 11 e ao 12, e o período de uso no lab recomeça.

### Novo
- **GLPI 12.x** (até 12.99.99) além do 11.x.

### Alterado
- **Propriedades com tipo.** O GLPI 12 dá tipo às propriedades `$rightname`, `$itemtype`, `$items_id`,
  `$dohistory` e `$history_blacklist`, e o GLPI 11 proíbe esses tipos. Sem mudança, o plugin não carregava no
  GLPI 12 (*Fatal error: Type of …::$rightname must be string*). Agora as 10 classes que redeclaram essas
  propriedades estendem uma base pequena, declarada na forma que o GLPI em execução espera (`src/Compat.php`).
- **CSRF.** O GLPI 12 confere os cabeçalhos `Sec-Fetch-Site`/`Origin` e descontinuou o token dos formulários.
  O token só vai para o GLPI 11 (`templates/csrf.html.twig`, `Compat::csrfToken()`).
- **Linhas alteradas no banco.** No GLPI 12, `DBmysql::affectedRows()` foi descontinuado, e o plugin passa a usar
  `getAffectedRows()`. Isso vale para o limite de tentativas do código de acesso e para a geração da visita
  preventiva.
- **Acesso negado no reembolso.** `front/refund.php` usava `Html::displayRightError()` e
  `Html::displayNotFoundError()`, que o GLPI 12 removeu. Agora lança `AccessDeniedHttpException` e
  `NotFoundHttpException`, que existem nas duas versões.

### Testado
- **GLPI 12.0.3 limpo** (PHP 8.3, modo de desenvolvimento):
  - instalação e o fluxo completo: plano preventivo, OS, foto, visita, a caminho, check-in e check-out com GPS,
    despesas com foto e PDF, assinatura, relatório, reembolso (pagar e desfazer), logo e relatórios;
  - página do cliente com código por e-mail: 4 erros seguidos do código certo liberam a página, e depois de 5
    erros nem o certo passa;
  - POST de outro site recusado (403);
  - ações automáticas, desinstalação sem sobras e reinstalação.

  Nenhum erro nem aviso de descontinuação do plugin no log. Fica só um aviso do próprio GLPI 12:
  `iconv(): Wrong encoding … macintosh` ao gerar PDF com subconjunto de fonte. Ele vem da biblioteca de PDF
  nova com o `iconv` da imagem, atinge também os PDFs do GLPI, e o PDF sai normal.
- **GLPI 11.0.14 limpo:** o mesmo fluxo completo. No GLPI 11 do lab, os formulários levam o token e salvam
  normalmente.

## 1.0.0-rc.1 — 2026-12-17
Candidata à 1.0.0. Mesmo código da 0.16.5: daqui até a 1.0.0 só entram correções de defeito encontradas no uso
real (cada uma vira 1.0.0-rc.2, rc.3…), sem funcionalidade nova.

Situação da candidata:
- Funções da 1.0.0 concluídas: OS de campo, visitas com check-in/check-out e GPS, agenda, rota do dia,
  planejamento do GLPI, técnico a caminho, checklist, visita preventiva recorrente, despesas com comprovante e
  reembolso dos técnicos, relatório de visita, página do cliente com código, notificações e relatórios.
- Testada nos PHP 8.2 a 8.5, em instalação do zero num GLPI 11 limpo (com desinstalação e reinstalação), com
  revisão de segurança (0.16.4) e instalada a partir do pacote de release.

## 0.16.5 — 2026-12-17
### Corrigido
- **Plugin em português para usuário em inglês**: sem tradução para o idioma do usuário, o GLPI usa a do idioma
  padrão do GLPI antes do inglês. Num GLPI em português, quem usa o GLPI em inglês via o plugin em português.
  Agora o plugin traz `en_GB.mo` e `en_US.mo` (sem traduções, o texto do código já é inglês).

### Documentação
- **README em inglês** (`README.md`); o português passou para `README.pt-BR.md`, com link entre os dois.
- **Capturas de tela** da 0.16.5 nos dois idiomas em `screenshots/` (OS, agenda e visita no celular, plano
  preventivo, reembolso), mostradas no início dos READMEs. Ficam fora do pacote.
- `check-version.sh` confere a versão nos dois READMEs; o pacote exige os dois READMEs e os `.mo` em inglês.
- **Pacote de release** (`tools/build-release.sh`), feito depois da 0.16.4: gera `serviceorder-<versão>.tar.bz2`
  e `.zip`, com `.sha256` e as notas do CHANGELOG, a partir da tag da versão, sem `tools/` nem arquivos do git.

## 0.16.4 — 2026-12-17
### Segurança
Revisão de segurança do plugin (página pública, uploads, arquivos servidos, direitos por perfil e entidade, CSRF,
templates e SQL). Corrigido:
- **OS ligada a chamado de outra entidade** (alta): ao editar a OS, um técnico podia digitar o número de um
  chamado que não enxerga; o check-out criava então tarefa e anexava o relatório nesse chamado. Agora a OS só
  aceita chamado e equipamento que o usuário consegue ver, na criação e na edição; os vínculos que não mudam
  ficam como estão.
- **Despesa marcada como paga pelo formulário** (média): um campo oculto permitia gravar o pagamento, o
  comprovante e o tamanho do arquivo sem o direito de pagar reembolso. Esses campos agora só são gravados pelo
  próprio plugin.
- **Desfazer pagamento e PDF de pagamento** (média): passam a conferir a entidade do pagamento.
- **Tarefa do chamado da visita** (baixa): o número da tarefa não é mais aceito do formulário (podia
  sobrescrever outra tarefa do mesmo chamado no check-out).
- **Código de acesso da página pública** (reforço): a tentativa é contada numa única instrução antes da
  comparação, para requisições em paralelo não passarem do limite de 5.

Conferido sem problema: token da página pública (48 caracteres aleatórios) e código comparado em tempo
constante; fotos e comprovantes só com direito na OS e na entidade, servidos com `nosniff` e sandbox; imagens
regravadas pelo GD; nomes de arquivo aleatórios e validados; CSRF do GLPI em todos os formulários; HTML
escapado nos templates; consultas pelo construtor do GLPI.

## 0.16.3 — 2026-12-17
### Corrigido
- **Mensagem do relatório de visita**: dizia "anexado à OS e ao chamado" também em OS sem chamado. Agora só cita o
  chamado quando a OS tem um (no check-out e no botão *Anexar à OS*).

### Testado
- **Instalação do zero** num GLPI 11.0.14 novo (banco vazio): 11 tabelas, direitos nos 8 perfis, 2 ações
  automáticas, 8 notificações e colunas padrão das listas. Estrutura das tabelas igual à de um GLPI atualizado
  versão a versão desde a 0.1.0 (mesmas colunas, tipos, padrões e índices). Uso completo partindo do zero
  (checklist, plano preventivo, OS, visita, despesas, reembolso, logo), sem erro no log.
- **Desinstalação**: remove tabelas, direitos, ações automáticas, notificações (modelos, traduções e destinos),
  colunas das listas, buscas salvas, configurações e a pasta `files/_plugins/serviceorder`. Ficam os relatórios
  de visita (documentos do GLPI, podem estar em chamados). **Reinstalar** depois funciona.

### Documentação
- Atualização: recarregar o PHP quando o OPcache não revalida arquivos (senão o GLPI lê a versão antiga,
  desativa o plugin e as páginas dão 404). Desinstalação: o que sai e o que fica.

## 0.16.2 — 2026-12-17
### Corrigido
- **PHP 8.5**: `imagedestroy()` foi descontinuada e gerava aviso a cada foto, comprovante, QR code e logo
  processados. Trocada por `unset()` (desde o PHP 8.0 a imagem é liberada sozinha).

### Testado
- Sintaxe e PHPCompatibility (8.2 a 8.5) sem erros.
- GLPI 11.0.14 rodando em PHP 8.2.36, 8.3.37, 8.4.28 e 8.5.13 (modo de desenvolvimento, que registra até os
  avisos de descontinuação): atualização do plugin, todas as páginas, OS, foto, visita, a caminho, check-in e
  check-out com GPS, despesas com foto e PDF, assinatura, relatório de visita, impressão A4 e térmica, reembolso
  (PDF, pagar e desfazer), preventiva, logo, página pública e as duas ações automáticas, sem erro do plugin no log.

## 0.16.1 — 2026-12-17
### Corrigido
- **OS concluída ou cancelada com visita agendada**: a visita ficava presa (não dava mais para alterar) e seguia na
  agenda, no Planejamento e no iCal. Agora, ao concluir ou cancelar a OS, as visitas ainda agendadas são canceladas,
  com registro no histórico e aviso na tela. Na atualização, as visitas nessa situação são canceladas.
- **Mensagens do GLPI no check-out**: ao anexar o relatório de visita apareciam "Criar uma pasta PDF/…" e
  "Documento copiado com sucesso". Só os erros do GLPI continuam aparecendo.
- **Reembolso no celular**: a tabela cortava as colunas; em tela pequena cada visita vira um cartão com o nome de
  cada valor.
- **README**: o comando de instalação ainda citava o pacote da 0.6.0. Agora usa a versão atual, e
  `tools/check-version.sh` (rodado pelo `deploy-lab.sh`) impede publicar com README ou CHANGELOG desatualizado.

### Testado (rumo à 1.0.0)
- Exportação iCal do Planejamento com as visitas; GPS no check-in e no check-out por HTTPS; check-in sem posição
  quando o GPS não responde (envia depois de 12 s); remarcar apaga o "a caminho"; visita concluída com o chamado
  fechado não cria tarefa (a tarefa já existente é atualizada); técnico sem o direito de reembolso vê só o próprio
  e não consegue marcar como pago; rodada completa no celular (agenda → a caminho → check-in → checklist →
  despesa com foto → assinatura → check-out → reembolso).

## 0.16.0 — 2026-12-17
### Adicionado
- **Despesas com comprovante**: cartão *Despesas e comprovantes* na visita, com tipo (pedágio, estacionamento,
  combustível, alimentação, transporte, hospedagem, outra), valor, data, descrição e comprovante em foto (reduzida
  e sem EXIF) ou PDF. O comprovante pode ser anexado ou trocado depois, também com a OS concluída.
- **Reembolso dos técnicos** (Ordens de serviço → Reembolsos): por técnico e mês, km × valor do km guardado no
  check-out mais as despesas das visitas finalizadas no mês, com pago e pendente e selo de despesa sem comprovante.
- **PDF para o financeiro**: tabela do mês, totais, linhas de assinatura e as fotos dos comprovantes; cada
  pagamento tem o próprio PDF.
- **Marcar como pago** (com observação) e **Desfazer**. O km e as despesas pagos ficam travados; despesa lançada
  depois numa visita paga fica pendente para um novo pagamento.
- Direito novo **Reembolso dos técnicos** (`plugin_serviceorder_refund`): *Ver todos os técnicos* e *Marcar como
  pago*. Sem ele, o técnico vê só o próprio reembolso.
- Tabelas `glpi_plugin_serviceorder_expenses` e `glpi_plugin_serviceorder_refunds`; coluna
  `plugin_serviceorder_refunds_id` nas visitas.

### Alterado
- O valor e a observação de despesa da visita deixaram de ser digitados: são a soma e a descrição das despesas.
  Na atualização, a despesa de cada visita vira uma despesa do tipo *Outra*, sem comprovante.

## 0.15.0 — 2026-12-17
### Adicionado
- **Visita preventiva recorrente**: cadastro em **Ordens de serviço → Planos preventivos**, com frequência
  (a cada N dias, semanas ou meses), primeira visita, horário, duração, data final opcional, técnico, grupo,
  checklist, o que fazer, localização, endereço, cliente e ativo do GLPI.
- Ação automática **`serviceorderpreventive`** (a cada hora): cria a OS e a visita de cada data com a
  antecedência escolhida no plano (padrão 7 dias). A visita já vem com o checklist, e o cliente recebe o e-mail
  de visita agendada.
- Sábado e domingo passam para segunda (opcional). Plano mensal começando no dia 31 usa o último dia dos meses
  mais curtos.
- No plano: próxima visita, dia em que a OS será criada, próximas 6 datas, última visita gerada, botão **Gerar a
  próxima agora** e aba **Ordens de serviço** com as OS criadas.
- Pausar e reativar o plano continua da próxima data ainda por vir, sem criar OS de datas perdidas. Mudar a
  frequência ou o horário não repete a data já gerada, e a data é reservada antes da criação para duas execuções
  ao mesmo tempo não criarem a mesma OS.
- Na OS: **Plano preventivo: nome** no topo, com link, registro no histórico e coluna de pesquisa **Plano
  preventivo**.
- Tabela `glpi_plugin_serviceorder_preventives` e coluna `plugin_serviceorder_preventives_id` nas OS.

## 0.14.0 — 2026-12-17
### Adicionado
- **Checklist por tipo de atendimento**: cadastro em **Ordens de serviço → Checklists** (também em Configurar →
  Listas suspensas), com os itens um por linha; a linha que começa com `*` é obrigatória.
- Campo **Checklist (tipo de atendimento)** na OS: cada visita nova da OS já vem com os itens. Na página da
  visita também dá para escolher um checklist, ou remover, enquanto nenhum item foi respondido.
- Na visita, cada item é marcado como **Feito**, **Não se aplica** ou **Pendente**, com observação opcional.
  O check-out não sai enquanto houver item obrigatório pendente (a mensagem lista os itens).
- O checklist sai no **relatório de visita (PDF)** e na **tarefa do chamado**; corrigir as respostas de uma
  visita realizada atualiza a tarefa.
- Tabelas `glpi_plugin_serviceorder_checklists` e `glpi_plugin_serviceorder_visitchecks`; coluna
  `plugin_serviceorder_checklists_id` na OS.

## 0.13.0 — 2026-12-17
### Adicionado
- **Histórico de visitas no equipamento**: aba **Visitas em campo** nos ativos que podem ser ligados a chamados
  (computador, impressora, monitor...). Mostra o total de OS, as visitas realizadas, o tempo no local e a última
  visita, e cada OS com o problema relatado, o laudo e as visitas (data, técnico, tempo no local, serviço
  realizado e link do relatório). Aparece só quando o ativo já teve OS.
- OS sem ativo vinculado, mas com o mesmo número de série do ativo, também entram no histórico (selo *Pelo número
  de série*).
- Aviso **Problema recorrente?** quando o equipamento teve 2 ou mais OS nos últimos 90 dias.
- Botão **Nova OS para este equipamento**: abre a OS já com o ativo, a série, a entidade, a localização e o
  usuário do ativo como cliente.

## 0.12.0 — 2026-12-17
### Adicionado
- **Rota do dia no Google Maps**: na agenda de um técnico, o botão *Rota do dia* abre o Google Maps com as
  visitas agendadas e em atendimento do dia, na ordem dos horários, saindo de onde o técnico está. Até 10 paradas
  por link; com mais visitas, a rota é dividida em partes (*paradas 1 a 10*, *11 a 20*…), cada parte começando na
  última parada da anterior. Visitas sem endereço ficam de fora e são listadas. Com a agenda da equipe toda, a
  agenda pede para escolher um técnico.
- O botão **Mapa** e a rota usam a latitude e a longitude da localização do GLPI quando a OS não tem endereço
  digitado.

## 0.11.0 — 2026-12-17
### Adicionado
- **Técnico a caminho**: na agenda e na visita agendada, o técnico escolhe a previsão de chegada e toca em
  *A caminho*. O cliente recebe o e-mail (notificação nova *Técnico a caminho*, tag `serviceorder.eta`), a OS
  registra no histórico e a página do cliente mostra a chegada prevista. *A caminho + WhatsApp* abre o WhatsApp
  com a mensagem pronta. *Atualizar chegada* avisa de novo; remarcar a visita limpa o aviso.
- Colunas `date_onroute` e `date_eta` nas visitas.

## 0.10.0 — 2026-12-17
### Adicionado
- **Tarefa no chamado no check-out**: tarefa concluída no chamado da OS, com duração = tempo no local e texto com
  a visita, os horários, o endereço, o deslocamento, o serviço realizado e quem recebeu. Corrigir a visita depois
  atualiza a mesma tarefa. Configuração *Criar tarefa no chamado no check-out* (ligada por padrão).
- Coluna `tickettasks_id` nas visitas.

## 0.9.0 — 2026-12-17
### Adicionado
- **Custo do km rodado** nos relatórios: configuração *Valor do km rodado*. O cartão vira *Custo de
  deslocamento* (km × valor + despesas, com a divisão e o valor atual), e a tabela por técnico e o CSV ganham
  *Custo do km* e *Custo de deslocamento*.
- Cada visita guarda o valor do km no check-out (coluna `km_rate`): mudar o valor não altera o custo de visitas
  já finalizadas. Visitas sem valor guardado usam o valor atual.

## 0.8.0 — 2026-12-17
### Alterado
- Nem todo chamado vira OS: a aba **Ordens de serviço** só aparece no chamado que já tem OS. Para abrir uma,
  há o botão **Ordem de serviço** no rodapé do chamado, ao lado de **Responder** (só o ícone no celular).
  O botão não aparece em chamado fechado nem no Self-Service.

## 0.7.0 — 2026-12-17
### Adicionado
- **Visitas no Planejamento do GLPI** (Assistência → Planejamento, "Seu planejamento" na página inicial e
  exportações iCal e CSV do planejamento): cada visita aparece no planejamento do técnico, com o filtro **Visita**
  e cor própria. O bloco mostra OS, cliente, nº da visita, status e endereço; o balão traz horário, técnico,
  telefone, equipamento e problema. Clicar abre a visita.
- Visita **agendada** pode ser **arrastada** para outro horário, **esticada** (muda a duração) ou movida para
  outro técnico na visão por técnico. O cliente e o técnico recebem o aviso da nova data. Visitas em atendimento
  e realizadas ficam bloqueadas (mostram o horário real de check-in a check-out).
- **Técnico ocupado**: ao agendar ou remarcar uma visita, o GLPI avisa (sem bloquear) se o técnico já tem tarefa,
  lembrete, evento ou outra visita no horário. Tarefas de chamado agendadas por cima de uma visita também avisam.
- Botão **Planejamento** na agenda do plugin.

## 0.6.0 — 2026-12-17
Foco: TI que se desloca para atender o usuário ou o cliente. As funções de balcão (assistência técnica) saíram.
### Adicionado
- **Visitas** (aba Visitas da OS): agendamento com data, hora, duração prevista e técnico; uma OS pode ter várias.
  Agendar muda a OS para "Agendada" e avisa o cliente e o técnico por e-mail.
- **Check-in e check-out** no celular, com hora e localização GPS opcional (exige HTTPS; sem HTTPS registra o motivo).
  O check-in põe a OS "Em atendimento"; no check-out dá para concluir a OS. Tempo no local calculado.
- **Deslocamento** por visita: km rodados, tempo de viagem, despesas e descrição (pedágio, estacionamento).
- **Relatório de visita (PDF)**: OS, horários, deslocamento, serviço realizado, peças, fotos tiradas durante a visita
  e assinatura de quem recebeu o atendimento. Anexado automaticamente à OS e ao chamado no check-out (configurável).
- **Agenda** (menu Ordens de serviço → Agenda): visitas do dia por técnico, com botões de mapa, ligar, WhatsApp
  e check-in, e lista das visitas atrasadas de dias anteriores.
- **Endereço do atendimento** na OS (ou o da localização do GLPI) com link para o mapa.
- Configuração **"Usar valores"**: desligada, a OS registra só peças e serviços usados, horas e km, sem preços,
  orçamento, aprovação ou faturamento. Configurações de GPS, anexo do relatório e duração padrão da visita.
- Relatórios com visitas realizadas, tempo no local, km, tempo de deslocamento e despesas (total e por técnico)
  e próximas visitas dos 7 dias. Faturamento e taxa de aprovação só com valores ligados.
- Página do cliente com a próxima visita e as visitas realizadas (serviço feito e quem assinou).
- Notificações novas "Visita agendada" e "OS concluída"; tags de visita (`visitdate`, `visittech`, `workdone`,
  `timeonsite`, `address`, `mapurl` e outras).
### Removido
- Funções de balcão: tipo de atendimento, acessórios, estado na entrada, assinaturas de entrada e de retirada,
  etiqueta, garantia (na OS e no catálogo), aviso de garantia em nova OS, status "Orçamento", "Pronta" e "Entregue",
  lembretes de retirada e de garantia e as notificações correspondentes.
  As colunas continuam no banco (sem perda de dados), só deixam de aparecer.
### Alterado
- Status: Aberta, Agendada, Aguardando aprovação (só com valores), Em atendimento, Aguardando, Concluída, Cancelada.
  Na atualização, "Orçamento" vira "Aberta" e "Entregue" vira "Concluída" (com a data de entrega como conclusão).
- "Usar valores" já vem ligado na atualização se alguma linha de orçamento tinha preço; senão, desligado.
- Assinaturas e o token da página do cliente não vão mais para o histórico.

## 0.5.0 — 2026-12-17
### Adicionado
- Relatórios (menu Ordens de serviço → Relatórios): período com atalhos (este mês, mês passado, 30 dias, ano);
  abertas e entregues no período, faturamento, ticket médio, tempo médio de atendimento, taxa de aprovação
  de orçamentos; OS em aberto por status; resultado por técnico; serviços e peças mais usados;
  listas de OS prontas aguardando retirada e de OS atrasadas. Respeita as entidades do usuário.
- Exportação CSV das OS abertas ou entregues no período (separador `;`, UTF-8, abre direto no Excel).
- Lembretes automáticos (ação automática `serviceorderreminders`, a cada hora das 8h às 20h):
  equipamento pronto e não retirado (ao cliente, a cada X dias, até N vezes), garantia terminando
  (ao cliente, uma vez por entrega) e OS atrasada (ao técnico e ao grupo, uma vez por previsão).
  Cada lembrete fica no histórico da OS. Configuração em Configurações do plugin → Lembretes automáticos.
- Três notificações novas (editáveis) e as tags `dateready`, `daysready` e `daysoverdue`.
### Alterado
- "Pronta desde" passa a ser a última vez que a OS ficou pronta (também após um retrabalho).

## 0.4.0 — 2026-12-17
### Adicionado
- Avisos automáticos pelas notificações do GLPI, com modelos editáveis em pt_BR e inglês:
  OS aberta, orçamento aguardando aprovação, OS pronta para retirada e OS entregue (para o cliente);
  orçamento aprovado e recusado pelo cliente (para o técnico e o grupo encarregado).
  O cliente recebe no e-mail da OS mesmo sem conta no GLPI. Os avisos ao cliente levam o link da OS.
  Mais de 25 tags `##serviceorder.*##` para os modelos.
- Colunas padrão nas listas de OS (status, cliente, equipamento, técnico, abertura, previsão, aprovação, total)
  e do catálogo (tipo, preço, unidade). Só criadas se ninguém tiver ajustado as colunas antes.
### Corrigido
- Mudar o status para "Aguardando aprovação" pelo formulário não deixava a aprovação como pendente,
  e o cliente não via os botões de aprovar/recusar.
- Envio do código de acesso não trava mais a página do cliente (o e-mail sai depois da resposta).
- Página do cliente: contagem regressiva ao vivo para pedir um novo código; o botão aparece quando ela termina.
- Botões "Copiar link do cliente" e "Página do cliente" com contraste legível.
- Botões Salvar e Remover das fotos com texto, não só ícone.

## 0.3.0 — 2026-12-17
### Adicionado
- Código de acesso por e-mail na página do cliente: o link sozinho mostra só empresa, número e status;
  os dados da OS (cliente, equipamento, orçamento, fotos, aprovação) aparecem depois do código de 6 dígitos
  enviado ao e-mail da OS. Código guardado como HMAC, vale 10 minutos, só o último funciona,
  5 tentativas por código, 1 envio por minuto e 5 por hora por OS. Sessão liberada por 12 horas.
  Envio e uso do código ficam no histórico da OS (e-mail mascarado e IP).
- Opção nas configurações para ligar/desligar a exigência do código (ligada por padrão).
- Aviso na OS quando o código está ligado e a OS não tem e-mail do cliente.

## 0.2.0 — 2026-12-17
### Adicionado
- Configurações do plugin (Configurar → Plug-ins → Service Order, ou atalho no menu de Ordens de serviço):
  dados da empresa (nome, CNPJ/CPF, endereço, telefone, WhatsApp, e-mail, site, observação),
  logo, cor principal, termos da OS A4, rodapé do cupom 80 mm e garantia padrão. Campos vazios usam a entidade.
- Logo e cor na OS A4, no cupom 80 mm e na página do cliente.
- Aba Fotos na OS: tirar foto pela câmera do celular ou escolher várias; etapa (entrada, durante o serviço,
  entrega), legenda e visibilidade (cliente vê / interna). Redução no navegador e regravação no servidor
  (máx. 1600 px, sem EXIF/GPS). Fotos visíveis ao cliente aparecem na OS A4 e na página do cliente.
### Corrigido
- Reinstalar/atualizar o plugin não falha mais quando os direitos dos perfis já existem (e não altera os já ajustados).
- Página do cliente: número da OS em linha própria em telas pequenas.
### Alterado
- Autor/desenvolvedor: NivusTec.

## 0.1.0 — 2026-12-16
- Primeira versão: OS ligada a chamado e ativo, etapas, orçamento com catálogo próprio de serviços e peças,
  aprovação do cliente por link público, assinaturas de entrada e entrega, impressão A4/80 mm/etiqueta com QR,
  garantia com alerta de retorno, WhatsApp, aba no chamado e direitos por perfil.
