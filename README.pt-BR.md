# Service Order — Ordem de Serviço de campo para GLPI 11 e 12

[English](README.md) · **Português**

Plugin de **ordem de serviço (OS) para atendimento em campo** no GLPI: para a equipe de TI que se desloca
até o usuário, a filial ou o cliente. A OS nasce do chamado (ou direto), as visitas são agendadas, o técnico
faz check-in e check-out pelo celular, registra o deslocamento e o que foi feito, colhe a assinatura de quem
recebeu o atendimento, e o relatório de visita em PDF vai anexado à OS e ao chamado.

- Chave do plugin: `serviceorder` · Versão: **1.0.0-rc.2** · Licença: GPLv3+ · Desenvolvedor: NivusTec
- Compatível com **GLPI 11.x e 12.x** (PHP 8.2 a 8.5, extensão GD)
- Interface em português do Brasil e inglês

> Histórico de versões: [CHANGELOG.md](CHANGELOG.md)

| OS | Agenda e visita no celular |
|---|---|
| ![OS no computador](screenshots/pt-BR/service-order.png) | <img src="screenshots/pt-BR/agenda-phone.png" alt="Agenda no celular" width="200"> <img src="screenshots/pt-BR/visit-phone.png" alt="Visita no celular" width="200"> |
| **Plano preventivo** | **Reembolso dos técnicos** |
| ![Plano preventivo](screenshots/pt-BR/preventive-plan.png) | ![Reembolso](screenshots/pt-BR/refund.png) |

---

## Sumário

1. [O que o plugin faz](#o-que-o-plugin-faz)
2. [Requisitos](#requisitos)
3. [Instalação](#instalação)
4. [Primeiros ajustes](#primeiros-ajustes)
5. [Uso no dia a dia](#uso-no-dia-a-dia)
6. [Página do cliente](#página-do-cliente)
7. [Avisos automáticos (notificações)](#avisos-automáticos-notificações)
8. [Lembretes automáticos](#lembretes-automáticos)
9. [Relatórios](#relatórios) e [Reembolso dos técnicos](#reembolso-dos-técnicos)
10. [Permissões](#permissões)
11. [Atualização](#atualização)
12. [Desinstalação](#desinstalação)
13. [Onde os dados ficam](#onde-os-dados-ficam)
14. [Solução de problemas](#solução-de-problemas)
15. [Desenvolvimento e traduções](#desenvolvimento-e-traduções)

---

## O que o plugin faz

| Recurso | Descrição |
|---|---|
| OS ligada ao GLPI | Número próprio (`OS-000001`), entidade, técnico, grupo, chamado de origem, localização e ativo do inventário (opcional) |
| Endereço do atendimento | Digitado na OS ou o da localização do GLPI, com botão para abrir no mapa |
| Visitas | Uma OS pode ter várias visitas, cada uma com data, hora, duração prevista e técnico |
| Agenda | Visitas do dia por técnico, com mapa, ligar, WhatsApp e check-in num toque; visitas atrasadas de dias anteriores |
| Planejamento do GLPI | Visitas no planejamento do técnico (junto com tarefas e lembretes), arrastar para remarcar e aviso de técnico ocupado |
| Check-in e check-out | Pelo celular, com hora e localização GPS (opcional); tempo no local calculado |
| Deslocamento | Km rodados e tempo de viagem por visita |
| Despesas com comprovante | Pedágio, estacionamento, combustível, alimentação... com foto ou PDF do recibo, tirada no celular |
| Reembolso dos técnicos | Por técnico e mês: km × valor do km + despesas, com os comprovantes; PDF para o financeiro e registro do pagamento |
| Relatório de visita (PDF) | OS, horários, deslocamento, serviço realizado, peças, fotos da visita e assinatura; anexado à OS e ao chamado |
| Assinatura | Quem recebeu o atendimento assina na tela do celular (dedo ou caneta), com o nome |
| Etapas | Aberta → Agendada → Em atendimento → Aguardando → Concluída (ou Cancelada) |
| Peças e serviços | Lista do que foi usado, com catálogo próprio. Com **valores** ligados: preço, desconto, total e orçamento |
| Aprovação do cliente (opcional) | Com valores ligados: o cliente aprova ou recusa o orçamento por um link, com nome e assinatura |
| Página do cliente | Link público com status, próxima visita, visitas realizadas e peças; o cliente digita um código enviado ao e-mail |
| Fotos | Câmera do celular ou galeria; antes, durante e depois do serviço; visível ao cliente ou interna |
| Impressão | OS em A4 e cupom térmico 80 mm, com QR code para a página do cliente |
| Avisos automáticos | E-mail ao cliente e ao técnico quando a OS abre, a visita é agendada, o técnico sai a caminho e a OS é concluída |
| Técnico a caminho | Botão na agenda e na visita: avisa o cliente por e-mail (e WhatsApp) com a previsão de chegada |
| Rota do dia | Abre no Google Maps todas as visitas do dia do técnico, em ordem, saindo de onde ele está |
| Checklist por tipo de atendimento | Itens que o técnico marca na visita (feito / não se aplica), com obrigatórios que seguram o check-out; sai no PDF e na tarefa do chamado |
| Visita preventiva recorrente | Planos que criam sozinhos a OS e a visita de rotina (todo mês na filial, a cada 3 meses no nobreak), com técnico, checklist e local |
| Histórico no equipamento | Aba **Visitas em campo** no computador, impressora etc., com todas as OS e visitas e aviso de problema recorrente |
| Lembrete | OS atrasada (previsão vencida), ao técnico e ao grupo |
| Relatórios | Visitas, horas no local, km, despesas, OS concluídas, por técnico, peças mais usadas, próximas visitas e atrasadas; CSV |
| WhatsApp | Botão que abre a conversa com o cliente já com a mensagem de status e o link |
| Chamado | A OS é opcional: botão **Ordem de serviço** ao lado de **Responder** cria a OS já preenchida; a aba **Ordens de serviço** só aparece no chamado que tem OS |
| Personalização | Logo, cor, dados da empresa, termos da OS e rodapé do cupom |

**Dois modos de uso** (Configurações do plugin → *Usar valores*):

- **Sem valores (TI interna):** a OS registra só as peças e serviços usados, as horas e os km. Não há preço,
  orçamento, aprovação nem faturamento em nenhuma tela.
- **Com valores (atendimento a cliente externo):** preços, orçamento aprovado pelo cliente pelo link e
  faturamento nos relatórios.

O plugin **não** faz financeiro, estoque nem emissão de nota fiscal.

---

## Requisitos

- GLPI **11.x ou 12.x** (a partir da 11.0.0). O mesmo pacote serve aos dois. Não funciona no GLPI 10.
- PHP **8.2+** com a extensão **gd** (já presente na maioria das instalações do GLPI). A extensão **exif** é
  recomendada: corrige a rotação de fotos tiradas com o celular deitado. Testado com GLPI 11.0.14 nos PHP
  **8.2, 8.3, 8.4 e 8.5** (as versões que o GLPI 11 aceita) e com GLPI 12.0.3 no PHP 8.3 (o GLPI 12 pede
  PHP 8.3 ou superior).
- **URL da aplicação** configurada no GLPI (veja [Primeiros ajustes](#primeiros-ajustes)): é usada no link
  e no QR code enviados ao cliente.
- **HTTPS** para registrar a localização (GPS) no check-in e check-out: os navegadores só informam a localização
  em páginas seguras. Sem HTTPS o check-in funciona e registra "sem GPS".
- **Envio de e-mail do GLPI configurado** (Configurar → Notificações → Configuração de notificações por e-mail):
  usado nos avisos e no código de acesso do cliente. Sem e-mail, desligue o código nas configurações do plugin
  (veja [Página do cliente](#página-do-cliente)).
- Para o técnico usar a agenda e o check-in na rua, e o cliente abrir o link, o GLPI precisa estar acessível
  de fora da rede (internet ou VPN).

---

## Instalação

### 1. Copiar os arquivos

A pasta do plugin **precisa** se chamar `serviceorder` e ficar dentro da pasta `plugins` do GLPI.

**Pelo pacote (.tar.bz2 ou .zip):** baixe o arquivo da versão na página *Releases* do repositório no GitHub.
Ao lado de cada pacote fica o `.sha256` para conferir o download (`sha256sum -c serviceorder-<versão>.sha256`).

```bash
cd /var/www/glpi/plugins            # ajuste para o caminho do seu GLPI
tar -xjf /caminho/serviceorder-1.0.0-rc.2.tar.bz2     # ou: unzip /caminho/serviceorder-1.0.0-rc.2.zip
# a pasta resultante deve ser /var/www/glpi/plugins/serviceorder
```

**A partir do código-fonte:** copie o conteúdo do repositório para `plugins/serviceorder`. As pastas `tools/` e
`screenshots/` não são necessárias em produção.

Ajuste o dono dos arquivos para o usuário do servidor web:

```bash
chown -R www-data:www-data /var/www/glpi/plugins/serviceorder     # Debian/Ubuntu
# chown -R apache:apache /var/www/glpi/plugins/serviceorder       # RHEL/Rocky/Alma
```

**GLPI em Docker:** copie a pasta para o volume de plugins do contêiner (ou use `docker cp`) e ajuste o dono
para o usuário que roda o PHP dentro do contêiner.

### 2. Instalar e ativar

**Pela interface:** **Configurar → Plug-ins**, localize **Service Order**, clique em **Instalar** e depois em
**Ativar**.

**Pelo console** (na pasta do GLPI, com o usuário do servidor web):

```bash
php bin/console plugin:install serviceorder -u glpi
php bin/console plugin:activate serviceorder
php bin/console cache:clear
```

(`-u` é o login de um administrador do GLPI.)

A instalação cria as tabelas, dá as permissões padrão aos perfis (veja [Permissões](#permissões)) e adiciona
o menu **Assistência → Ordens de serviço**.

### 3. Entrar de novo

As permissões são lidas no login. **Saia e entre de novo** no GLPI para o menu aparecer. Se o seu usuário
abre no perfil **Self-Service**, troque para um perfil técnico ou administrativo no menu do avatar.

---

## Primeiros ajustes

### URL da aplicação

**Configurar → Geral → Configuração geral → URL da aplicação**: informe o endereço pelo qual técnicos e
clientes vão acessar o GLPI, por exemplo `https://suporte.suaempresa.com.br`. É esse endereço que vai no link
do cliente, no QR code e na mensagem de WhatsApp.

### Configurações do plugin

**Configurar → Plug-ins → Service Order → Configurar**, ou o atalho **Configurações** na tela de
Ordens de serviço. Disponível para quem pode alterar a configuração do GLPI.

| Campo | Efeito |
|---|---|
| Nome da empresa, CNPJ/CPF, endereço, telefone, WhatsApp, e-mail, site | Cabeçalho da OS A4, do cupom, do relatório de visita e da página do cliente |
| Observação do cabeçalho | Linha curta sob os dados da empresa (ex.: horário de atendimento) |
| Logo | OS A4, cupom (em tons de cinza), relatório de visita e página do cliente. PNG, JPG, WEBP ou GIF até 2 MB; reduzida para até 800 × 300 px |
| Cor principal | Títulos da OS A4 e topo da página do cliente |
| **Usar valores** | Ligado: preços, orçamento, aprovação e faturamento. Desligado (TI interna): só peças, horas e km |
| **Registrar a localização (GPS)** | Pede a localização ao navegador no check-in e no check-out. Exige HTTPS |
| **Anexar o relatório de visita** | No check-out, o PDF da visita vira documento da OS e do chamado |
| **Criar tarefa no chamado no check-out** | Ligado (padrão): tarefa concluída no chamado da OS, com o tempo no local (veja [Tarefa no chamado](#tarefa-no-chamado)) |
| **Duração padrão da visita** | Sugerida ao agendar (padrão 60 minutos) |
| **Valor do km rodado** | Custo de cada km (veículo da empresa ou reembolso ao técnico). Vazio ou 0: os relatórios mostram só km e despesas. Veja [Relatórios](#relatórios) |
| Termos na OS A4 | Rodapé da OS A4 (opcional). Ex.: responsabilidade pelo backup dos dados |
| Rodapé do cupom 80 mm | Final do cupom térmico |
| Página do cliente: pedir código por e-mail | Ligado (padrão): o cliente só vê a OS depois do código enviado ao e-mail da OS |
| Avisar quando uma OS passar do prazo | Lembrete ao técnico e ao grupo (veja [Lembretes automáticos](#lembretes-automáticos)) |

Campos da empresa deixados em branco usam os dados da **entidade** da OS (Administração → Entidades).
Os botões **Ver A4** e **Ver cupom 80 mm** abrem a última OS para conferir o resultado.

> **Localização é dado pessoal (LGPD).** Se ligar o GPS, informe a equipe técnica de que a posição é gravada
> no check-in e no check-out de cada visita e para que ela é usada. O navegador sempre pede permissão ao técnico.

### Catálogo de serviços e peças

**Assistência → Ordens de serviço → Catálogo de serviços e peças** (também em
**Configurar → Listas suspensas**). Para cada item: nome, tipo (serviço ou peça), unidade, preço (só com valores
ligados) e se está ativo. Itens inativos não aparecem para escolha na OS.

### Endereços

O endereço do atendimento pode ser digitado em cada OS ou vir da **localização** do GLPI
(**Configurar → Listas suspensas → Localizações**: endereço, cidade, CEP e, se quiser, latitude e longitude).
Com latitude e longitude cadastradas, o botão do mapa leva direto ao ponto.

---

## Uso no dia a dia

### 1. Abrir a OS

- **A partir de um chamado:** botão **Ordem de serviço** no rodapé do chamado, ao lado de **Responder**
  (no celular, só o ícone de prancheta). Nem todo chamado vira OS: o plugin nunca cria OS sozinho, e a aba
  **Ordens de serviço** só aparece nos chamados que já têm OS (lá também há o botão para criar outra).
  O botão não aparece em chamado fechado nem na interface simplificada (Self-Service).
  A OS já vem com entidade, localização, problema (descrição do chamado), cliente (primeiro requerente),
  técnico atribuído e o primeiro item ligado ao chamado.
- **Direto:** **Assistência → Ordens de serviço → Adicionar**.

Preencha:

- **Cliente e local:** um usuário do GLPI (nome, telefone e e-mail são copiados) ou nome, telefone com DDD
  (usado nos botões de ligar e WhatsApp), e-mail, localização e/ou **endereço do atendimento**.
- **Serviço:** **problema relatado**, depois o **laudo técnico** (resumo para o cliente e a impressão) e
  **notas internas** (nunca aparecem para o cliente).
- **Equipamento (opcional):** um ativo do GLPI ou uma descrição livre e o número de série.
- **Previsão de entrega**, técnico e grupo encarregado.

Ao salvar, a OS ganha o número `OS-000001`, `OS-000002`...

### 2. Agendar a visita

Aba **Visitas** da OS (ou o botão **Visitas** no topo): escolha **data e hora**, **duração** e **técnico** e
clique em **Agendar visita**. A OS passa para **Agendada** e o cliente e o técnico recebem um e-mail com a data.
Uma OS pode ter várias visitas (por exemplo, voltar para terminar o serviço).

Para mudar a data ou o técnico, abra a visita, altere e salve (o aviso sai de novo), ou arraste a visita no
[Planejamento](#planejamento-do-glpi). Uma visita pode ser cancelada e reagendada; visitas canceladas não contam
nos relatórios. Ao concluir ou cancelar a OS, as visitas ainda agendadas dela são canceladas (fica no histórico).

Se o técnico já tiver tarefa, lembrete ou outra visita no mesmo horário, o GLPI mostra
*"O usuário … está ocupado no período selecionado"* com o que está no caminho. É só um aviso: a visita é salva.

### 3. Agenda do técnico

**Ordens de serviço → Agenda**: as visitas do dia, por técnico (ou a equipe toda), com as setas para o dia
anterior e o próximo. Cada cartão mostra hora, OS, cliente, endereço, problema e os botões **Mapa**, **Ligar**,
**WhatsApp**, **Abrir visita** e **Check-in**. Visitas de dias anteriores ainda não finalizadas aparecem
numa lista separada. O botão **Planejamento** abre o planejamento do GLPI.

### Rota do dia

Na agenda de **um técnico**, o botão **Rota do dia** abre o Google Maps com as visitas do dia que ainda
faltam (agendadas e em atendimento), na ordem dos horários. A rota sai de onde o celular está, porque o
Google Maps usa a localização do aparelho como ponto de partida.

- **Quais endereços:** o endereço digitado na OS. Sem endereço digitado, a latitude e a longitude da
  localização do GLPI; sem elas, o endereço da localização. Duas visitas seguidas no mesmo lugar viram
  uma parada só.
- **Visitas sem endereço** ficam fora da rota e aparecem listadas embaixo do botão.
- **Mais de 10 visitas:** o Google Maps aceita até 10 paradas por link, então a rota vira partes
  (**Rota do dia (paradas 1 a 10)**, **(paradas 11 a 20)**…). Cada parte começa na última parada da anterior.
- **Navegador do celular:** sem o app Google Maps instalado, o navegador do celular mostra só as 4 primeiras
  paradas. Com o app, ou no computador, aparecem todas.
- Com **todos os técnicos** escolhidos, a agenda pede para escolher um, para não misturar rotas.

Nada é enviado ao Google pelo GLPI: o link só abre quando o técnico toca no botão.

### Planejamento do GLPI

As visitas aparecem em **Assistência → Planejamento** (e em *Seu planejamento*, na página inicial), no
planejamento do técnico de cada visita, junto com as tarefas de chamado, lembretes e eventos.

- **Filtro "Visita"** na coluna da esquerda: liga e desliga as visitas e escolhe a cor da borda.
- **Bloco da visita**: `OS-000002 · Cliente`, com nº da visita, status e endereço. Passe o mouse para ver
  horário, técnico, telefone, equipamento e problema. Clique para abrir a visita.
- **Visita agendada**: arraste para outro dia ou horário, estique a borda de baixo para mudar a duração, ou
  arraste para outro técnico na *Linha do tempo semanal*. A visita é remarcada e o cliente e o técnico recebem o
  aviso de visita agendada de novo.
- **Em atendimento e realizada**: não podem ser movidas. Mostram o horário real, do check-in ao check-out
  (no mínimo 15 minutos, para o bloco ficar visível). Realizadas seguem o filtro *Elementos concluídos*.
- Visitas canceladas não aparecem.
- Quem vê: o planejamento segue as regras do GLPI (direito *Planejamento*: meu, do grupo ou de todos) e as
  entidades do usuário; a visita também exige o direito *Ordens de serviço*.
- As exportações do planejamento (**iCal/WebCal** e **CSV**) incluem as visitas.

> O GLPI só carrega tipos novos do planejamento quando a página é aberta: depois de instalar ou atualizar,
> abra o Planejamento uma vez (ou saia e entre de novo) para o filtro **Visita** aparecer.

### Técnico a caminho

Na agenda ou na página da visita **agendada**, ao sair para o atendimento:

1. Escolha a previsão (**chego em 10, 15, 20, 30, 45, 60, 90 ou 120 min**).
2. Toque em **A caminho**: o cliente recebe o e-mail *Técnico a caminho* com o nome do técnico, a chegada
   prevista e o endereço; o histórico da OS registra a saída.
3. Ou toque em **A caminho + WhatsApp** (aparece quando a OS tem telefone): faz o mesmo e abre o WhatsApp em
   outra aba com a mensagem pronta (*"Olá, …! Aqui é …, técnico da ordem de serviço OS-… Estou a caminho,
   chegada prevista por volta das …"* e o link da OS). É só tocar em enviar.

O cartão passa a mostrar **"A caminho desde 14:05 · chegada por volta das 14:35"**, e a página do cliente
mostra *"Técnico a caminho. Chegada prevista por volta das …"*. Atrasou? Escolha outra previsão e toque em
**Atualizar chegada** (o cliente é avisado de novo). Remarcar a visita (outra data ou técnico) apaga o
"a caminho"; o check-in encerra.

### 4. No local: check-in, registro e check-out

1. **Check-in** (na agenda ou na página da visita): grava a hora e, com GPS ligado e HTTPS, a posição do aparelho.
   A OS passa para **Em atendimento**.
2. Durante o atendimento, na página da visita: **km rodados**, **tempo de deslocamento**, **despesas** e a
   descrição, **serviço realizado** (aparece para o cliente e no relatório) e **notas internas**.
   Fotos vão na aba **Fotos** da OS; peças e serviços usados, na aba **Peças e serviços** (ou **Orçamento**).
3. **Assinatura:** quem recebeu o atendimento assina na tela e digita o nome.
4. **Salvar e sair (check-out):** grava tudo, a hora de saída e a posição. Marque **O serviço terminou:
   concluir a OS** para concluir a OS junto; deixe desmarcado se vai haver outra visita.

Check-in e check-out ficam no **histórico** da OS, com o técnico, a hora e a posição (ou o motivo de não
haver posição: GPS desligado, página sem HTTPS, permissão negada, sem sinal a tempo). Se o aparelho não
responder, o check-in segue sem posição depois de uns 12 segundos.

### 5. Relatório de visita

Na página da visita, **Relatório de visita (PDF)** abre o PDF com empresa, OS, cliente, endereço, horários,
tempo no local, deslocamento, problema, serviço realizado, peças, fotos tiradas durante a visita (só as
visíveis ao cliente) e a assinatura. Com **Anexar o relatório** ligado, ele é gerado no check-out e anexado
à OS e ao chamado de origem (aba **Documentos**); o botão **Anexar à OS e ao chamado** refaz o anexo.

### Tarefa no chamado

Com **Criar tarefa no chamado no check-out** ligado (padrão), o check-out de uma visita de OS ligada a um
chamado cria uma **tarefa concluída** nesse chamado:

- **Duração** = tempo no local (check-in → check-out). Entra na duração do chamado, nos custos e nas
  estatísticas do GLPI, sem digitar de novo.
- **Técnico** = técnico da visita. A tarefa é privada se o GLPI estiver configurado para criar tarefas privadas
  por padrão (preferência do usuário).
- **Texto:** nº da visita e da OS (com link), horários no local, endereço, deslocamento (km, tempo, despesas),
  serviço realizado e quem recebeu o atendimento.
- Corrigir depois o serviço realizado, os km, o tempo de viagem, as despesas ou o nome de quem recebeu
  **atualiza a mesma tarefa** (não cria outra).
- OS sem chamado não gera tarefa. Chamado **fechado** também não: aparece um aviso.
- O tempo de deslocamento fica no texto, não na duração da tarefa.
- A tarefa não entra no Planejamento (a visita já aparece lá), para não aparecer duas vezes.

### 6. Valores, orçamento e aprovação (opcional)

Só com **Usar valores** ligado:

1. Aba **Orçamento**: escolha um item do catálogo ou digite uma descrição; informe quantidade, preço e desconto.
2. Mude o status para **Aguardando aprovação** e envie o link: botão **WhatsApp** ou **Copiar link do cliente**.
3. O cliente confere, informa o nome, pode assinar e clica em **Aprovar** ou **Recusar**.
4. A OS muda sozinha: aprovado → **Agendada** (se já houver visita) ou **Aberta**; recusado → **Aguardando**.

### 7. Conclusão

A OS fica **Concluída** pelo check-out com *concluir a OS* marcado ou mudando o status. A data de conclusão é
gravada e o cliente recebe o aviso. Uma OS concluída ou cancelada não aceita mais visitas nem peças; mude o
status para reabrir.

### Checklist por tipo de atendimento

Para padronizar o serviço, cadastre um checklist para cada tipo de atendimento em
**Ordens de serviço → Checklists** (o mesmo cadastro aparece em **Configurar → Listas suspensas**).
Quem pode cadastrar é quem tem o direito do catálogo de serviços e peças.

- **Itens:** um por linha. A linha que começa com `*` é **obrigatória**. Exemplo:

  ```text
  * Backup dos dados do usuário
  * Antivírus instalado e atualizado
  Impressora padrão configurada
  * Máquina cadastrada no inventário do GLPI
  E-mail configurado
  ```

- **Na OS:** escolha o checklist no campo **Checklist (tipo de atendimento)**. Toda visita nova dessa OS
  já vem com os itens. Visitas que já existiam não mudam.
- **Na visita:** o cartão **Checklist** aparece no topo. Cada item é marcado como **Feito**, **Não se aplica**
  ou **Pendente**, com observação opcional, e é salvo junto com a visita (botão **Salvar** ou check-out).
  Enquanto nenhum item foi respondido, dá para escolher outro checklist ou removê-lo.
- **Check-out:** só sai quando todos os itens obrigatórios estão feitos ou marcados como não se aplica.
  Os itens opcionais podem ficar pendentes.
- **Saídas:** o checklist aparece no relatório de visita (PDF) e na tarefa criada no chamado. Corrigir as
  respostas depois do check-out atualiza a tarefa.
- Os itens são copiados para a visita quando o checklist é aplicado: mudar o cadastro depois não altera
  visitas que já têm checklist.

### Visita preventiva recorrente

Para a rotina que se repete: revisar a filial todo mês, testar o nobreak a cada 3 meses, trocar o toner toda
semana. Cadastre o plano em **Ordens de serviço → Planos preventivos → Adicionar**:

| Campo | Para que serve |
|---|---|
| **Nome** | Vira o problema relatado da OS: *Visita preventiva: Visita mensal - Filial 2* |
| **A cada** / **Unidade** | Frequência: dias, semanas ou meses (ex.: a cada 3 meses) |
| **Primeira visita** e **Horário da visita** | As próximas datas seguem desta: todo mês no dia 10, toda terça... Começando no dia 31, os meses mais curtos usam o último dia |
| **Sábado e domingo passam para segunda** | Ligado (padrão): data que cai no fim de semana vai para a segunda-feira. Feriados não são considerados |
| **Criar a OS com quantos dias de antecedência** | Padrão 7: a OS e a visita aparecem na agenda e no Planejamento esses dias antes, e o cliente recebe o e-mail de visita agendada |
| **Data final** | Opcional: contrato ou período que termina; nenhuma OS depois dela |
| **Técnico**, **Grupo**, **Checklist**, **O que fazer** | Copiados para cada OS. O checklist já vem na visita |
| **Localização**, **Endereço**, **Cliente**, **Ativo do GLPI** | Local e equipamento de cada OS |

Como funciona:

- A **ação automática `serviceorderpreventive`** (Configurar → Ações automáticas) roda a cada hora e cria a OS
  de cada data quando ela entra na antecedência: uma OS por data, já com a visita agendada.
- O topo do plano mostra a **próxima visita**, o **dia em que a OS será criada**, as **próximas datas** e a
  última visita gerada. A aba **Ordens de serviço** do plano lista as OS que ele criou.
- **Gerar a próxima agora:** salva o plano e cria na hora a OS da próxima data, sem esperar a antecedência.
- **Pausar:** mude **Ativo** para *Não*. Ao reativar, o plano continua da próxima data que ainda vai acontecer:
  as datas perdidas não viram OS atrasadas.
- Mudar a frequência, a data ou o horário recalcula as próximas datas, sem repetir a data já gerada.
- A OS criada mostra **Plano preventivo: nome** no topo, com link para o plano, e o histórico registra de qual
  plano ela veio. Na lista de OS, a coluna **Plano preventivo** filtra as preventivas.
- Excluir o plano mantém as OS já criadas.

Para testar sem esperar a hora: `php front/cron.php --force serviceorderpreventive` (como o usuário do
servidor web, na pasta do GLPI).

### Histórico no equipamento

Nos ativos que podem ser ligados a chamados (computador, impressora, monitor, telefone...), a aba
**Visitas em campo** reúne tudo o que já foi feito naquele equipamento. A aba só aparece quando o ativo
já teve alguma OS.

- **Resumo:** total de OS, visitas realizadas, tempo no local somado e data da última visita.
- **Cada OS:** número, status, data de abertura, técnico, chamado, problema relatado, laudo e as visitas
  (data, status, técnico, tempo no local, serviço realizado e o botão **Relatório** em PDF).
- **Pelo número de série:** uma OS em que o equipamento foi só digitado, sem escolher o ativo do GLPI,
  também entra quando o número de série é igual ao do ativo.
- **Problema recorrente?** aparece quando o equipamento teve 2 ou mais OS nos últimos 90 dias.
- **Nova OS para este equipamento** abre uma OS já com o ativo, o número de série, a entidade, a localização
  e o usuário do ativo como cliente.

Só entram as OS das entidades que o usuário pode ver.

### Impressões

| Botão | Formato | Conteúdo |
|---|---|---|
| Imprimir A4 | Folha A4 | Empresa e logo, dados da OS, endereço, problema, laudo, visitas com serviço realizado e totais, peças (com valores, se ligados), fotos visíveis ao cliente, assinaturas das últimas visitas, QR code e termos |
| Cupom 80 mm | Impressora térmica de 80 mm | Empresa, OS, cliente, endereço, problema, visitas, peças, QR code, linha de assinatura e rodapé |
| Relatório de visita | PDF A4 | Uma visita (veja acima) |

A página de impressão abre numa nova aba; use **Imprimir** e escolha a impressora. Para o cupom, selecione o
papel de 80 mm e margens **nenhuma** no diálogo de impressão do navegador.

### Fotos

- Até **60 fotos por OS**, separadas por etapa (Antes do serviço, Durante o serviço, Depois do serviço).
- As fotos são **reduzidas no navegador** antes do envio (até 1600 px), o que economiza dados móveis, e
  **regravadas no servidor**, sem localização GPS nem outros dados da câmera.
- **Cliente vê** desmarcado = foto **interna**: aparece só na aba Fotos, com a etiqueta *Interna*, e não vai
  para a impressão, o relatório de visita nem a página do cliente.
- Em cada foto dá para mudar legenda, etapa e visibilidade, ou remover. Clicar na miniatura abre o original.

---

## Página do cliente

Endereço: `<URL da aplicação>/plugins/serviceorder/front/public.php?t=<código>`

- Não exige conta no GLPI. O link leva o **código aleatório de 48 caracteres** da OS; um link errado mostra
  "OS não encontrada".
- **Código por e-mail (ligado por padrão):** com o link, o cliente vê só a empresa, o número e o status da OS.
  Para ver o restante, clica em **Enviar código por e-mail**, recebe um código de 6 dígitos no e-mail cadastrado
  na OS (mostrado mascarado, ex.: `ma***@ex***.com`) e o digita.
  - O código vale **10 minutos** e só o último enviado funciona; **5 tentativas** erradas invalidam o código.
  - No máximo **1 envio por minuto** e **5 por hora** por OS. O código é guardado cifrado (HMAC), nunca em texto.
  - Depois do código certo, aquele navegador vê a OS por **12 horas**.
  - Envio e uso do código ficam no **histórico** da OS, com o e-mail mascarado e o IP.
  - **OS sem e-mail:** o cliente vê só número e status e a orientação de falar com a empresa.
  - Para desligar (o link volta a bastar): Configurações do plugin → **Página do cliente**.
- Mostra: status e etapas, cliente, endereço, equipamento, técnico, **próxima visita**, problema, laudo,
  **visitas realizadas** (horário, serviço feito e quem assinou), peças (e o orçamento, com valores ligados) e
  as fotos marcadas como **Cliente vê**. Não mostra notas internas, fotos internas, km, despesas, posição GPS,
  o chamado de origem nem o histórico da OS.
- Com valores ligados, o cliente só consegue responder ao orçamento enquanto a OS está **Aguardando aprovação**,
  e só uma vez.
- A página não é indexada por buscadores e não envia o endereço para outros sites.

Com o código desligado, trate o link como uma senha: quem tiver o link vê a OS.

---

## Avisos automáticos (notificações)

O plugin usa as **notificações do GLPI**: os modelos ficam em **Configurar → Notificações** e podem ser
editados como os de chamado. A instalação cria estas notificações (nome começando com *Service Order*):

| Evento | Quando dispara | Quem recebe |
|---|---|---|
| Nova ordem de serviço | A OS é criada | Cliente |
| Visita agendada | Uma visita é agendada, ou muda de data ou de técnico | Cliente e técnico da visita |
| Técnico a caminho | O técnico toca em **A caminho** (ou **Atualizar chegada**) | Cliente |
| Orçamento aguardando aprovação | Status muda para *Aguardando aprovação* (com valores) | Cliente |
| Orçamento aprovado pelo cliente | O cliente aprova pela página | Técnico e grupo encarregado |
| Orçamento recusado pelo cliente | O cliente recusa pela página | Técnico e grupo encarregado |
| OS concluída | Status muda para *Concluída* | Cliente |
| Lembrete: OS atrasada | Veja [Lembretes automáticos](#lembretes-automáticos) | Técnico e grupo encarregado |

- **Cliente** é o e-mail preenchido na OS. Ele recebe mesmo sem conta no GLPI. Sem e-mail na OS, o aviso não sai.
- Os avisos ao cliente levam o link da página do cliente (que continua pedindo o código, se ligado).
- Para não avisar algum evento, desative a notificação dele. Para avisar outras pessoas, inclua destinatários
  na aba **Destinatários** da notificação.
- Ao atualizar de uma versão anterior à 0.6.0, as notificações de balcão (pronta, entregue, retirada e garantia)
  são removidas.

**Para os e-mails saírem**, no GLPI:

1. **Configurar → Notificações**: ligue *Habilitar notificações* e *Habilitar notificações por e-mail*.
2. **Configurar → Notificações → Configuração de notificações por e-mail**: configure o servidor SMTP e
   use o botão de envio de e-mail de teste.
3. A **ação automática `queuednotification`** (Configurar → Ações automáticas) precisa rodar. O ideal é o cron
   do sistema chamando `php bin/console cron` a cada minuto. Os avisos ficam na fila
   (**Administração → Fila de notificação**) até essa ação rodar.

O e-mail com o **código de acesso** não passa pela fila: sai na hora, pelo mesmo SMTP.

**Tags disponíveis nos modelos** (use com `##` dos dois lados, ex.: `##serviceorder.number##`):

| Tag | Conteúdo |
|---|---|
| `serviceorder.number`, `serviceorder.status` | Número e status |
| `serviceorder.customer` | Nome do cliente |
| `serviceorder.address`, `serviceorder.mapurl` | Endereço do atendimento e link do mapa |
| `serviceorder.equipment`, `serviceorder.serial` | Equipamento e número de série |
| `serviceorder.defect`, `serviceorder.diagnosis` | Problema relatado e laudo |
| `serviceorder.technician` | Técnico da OS |
| `serviceorder.dateopen`, `serviceorder.datedue`, `serviceorder.datedone` | Abertura, previsão e conclusão |
| `serviceorder.visitdate`, `serviceorder.visittech`, `serviceorder.visitduration` | Data, técnico e duração da visita (aviso de visita agendada) |
| `serviceorder.eta` | Hora prevista de chegada (aviso de técnico a caminho) |
| `serviceorder.visitsdone`, `serviceorder.timeonsite`, `serviceorder.workdone` | Visitas realizadas, tempo total no local e serviço realizado |
| `serviceorder.quote`, `serviceorder.total` | Peças e serviços (e valores, se ligados) e total |
| `serviceorder.approvalname`, `serviceorder.approvalcomment` | Quem aprovou/recusou e o comentário |
| `serviceorder.customerurl` | Link da página do cliente |
| `serviceorder.url` | Link da OS dentro do GLPI (para a equipe) |
| `serviceorder.company`, `serviceorder.companyphone`, `serviceorder.companywhatsapp`, `serviceorder.companyemail`, `serviceorder.companyaddress` | Dados da empresa (Configurações do plugin ou entidade) |
| `serviceorder.daysoverdue` | Dias de atraso em relação à previsão |
| `serviceorder.action` | Nome do evento |

---

## Lembretes automáticos

Um lembrete, enviado pela **ação automática `serviceorderreminders`** (Configurar → Ações automáticas), que
roda a cada hora entre 8h e 20h:

| Lembrete | Quando | Quem recebe |
|---|---|---|
| OS atrasada | Previsão de entrega vencida e OS ainda não concluída nem cancelada; uma vez por previsão | Técnico e grupo encarregado |

- Ligue ou desligue em **Configurações do plugin → Lembretes automáticos**.
- Mudar a **previsão de entrega** libera um novo aviso de atraso.
- Cada lembrete enviado fica no **histórico** da OS.
- Os lembretes usam o mesmo caminho dos avisos: precisam do e-mail configurado e da ação `queuednotification`
  rodando (veja [Avisos automáticos](#avisos-automáticos-notificações)).

Para testar sem esperar o horário: `php front/cron.php --force serviceorderreminders` (como o usuário do
servidor web, na pasta do GLPI).

A **ação automática `serviceorderpreventive`** cria as OS dos planos preventivos (veja
[Visita preventiva recorrente](#visita-preventiva-recorrente)).

---

## Relatórios

Menu **Assistência → Ordens de serviço → Relatórios** (direito de leitura de OS; só as entidades do usuário).

- **Período:** datas *De* e *Até*, ou os atalhos *Este mês*, *Mês passado*, *Últimos 30 dias* e *Este ano*.
- **Números do período:** OS abertas, OS concluídas, tempo médio para concluir (abertura → conclusão, em dias),
  visitas realizadas, tempo no local (check-in → check-out), km e tempo de deslocamento e despesas.
  Com valores ligados, também faturamento das concluídas e taxa de aprovação dos orçamentos.
- **OS em aberto agora:** quantas há em cada etapa (independe do período).
- **Por técnico:** OS abertas e concluídas, visitas, tempo no local, km e despesas (e faturamento, com valores).
  Com o valor do km definido, também **custo do km** e **custo de deslocamento**.
- **Peças e serviços mais usados:** os 10 itens mais usados nas OS concluídas no período (por valor, com valores
  ligados; por quantidade, sem valores).
- **Próximas visitas (7 dias)** e **Atrasadas** (previsão vencida), com link para a visita e a OS.
- **Exportar CSV:** as OS abertas ou concluídas no período, com endereço, visitas, minutos no local, km, custo
  do km, despesas e custo de deslocamento (e aprovação e total, com valores), separadas por `;` em UTF-8 (abre
  direto no Excel).

Visitas contam no período pela data do **check-out**; uma visita finalizada conta no mínimo 1 minuto no local.

### Custo do km

Defina o **Valor do km rodado** nas configurações do plugin (ex.: `1,50`). Os relatórios passam a mostrar:

- **Custo do km** = km rodados × valor do km;
- **Custo de deslocamento** = custo do km + despesas (pedágio, estacionamento etc.).

O cartão *Despesas de deslocamento* vira *Custo de deslocamento*, com a divisão entre km e despesas e o valor
atual do km. A tabela por técnico e o CSV ganham as colunas *Custo do km* e *Custo de deslocamento*.

**Cada visita guarda o valor do km no check-out.** Se o valor mudar depois, o custo das visitas já
finalizadas não muda. Visitas finalizadas antes de existir um valor (ou com a versão anterior à 0.9.0)
usam o valor atual.

Exemplo: valor R$ 1,50; uma visita de 10 km é finalizada (custo 15,00); o valor muda para R$ 2,00. Essa visita
continua custando 15,00, e as próximas custam 2,00 por km.

### Despesas e comprovantes

Na página da visita, o cartão **Despesas e comprovantes** recebe cada gasto do deslocamento:

- **Tipo** (pedágio, estacionamento, combustível, alimentação, transporte, hospedagem, outra), **valor**, **data**
  e **descrição**.
- **Comprovante:** foto (no celular, a câmera abre na hora) ou PDF (nota fiscal eletrônica). A foto é reduzida e
  gravada sem os dados de localização (EXIF), como as fotos da OS. Limite: 20 MB por foto e 10 MB por PDF.
- O comprovante pode ser anexado depois (**Anexar comprovante**) ou trocado. Despesa sem comprovante aparece com
  o selo **sem comprovante** na visita, no reembolso e no PDF.
- Dá para lançar despesas depois do check-out e com a OS concluída (o recibo costuma chegar depois). Não dá em
  visita cancelada.
- O campo **Despesas** do registro da visita mostra a soma; o relatório de visita, a tarefa do chamado e os
  relatórios usam essa soma.
- Ao atualizar para a 0.16.0, o valor e a observação de despesa de cada visita viram uma despesa do tipo
  *Outra*, sem comprovante.

### Reembolso dos técnicos

**Ordens de serviço → Reembolsos** mostra, por técnico e por mês, as visitas finalizadas no mês (data do
check-out):

| Coluna | Cálculo |
|---|---|
| **Km** e **Valor do km** | Km rodados × valor do km guardado no check-out da visita (veja [Custo do km](#custo-do-km)) |
| **Despesas** | Cada despesa da visita, com link para o comprovante |
| **Total do mês** | Valor do km + despesas, separado em **pago** e **pendente** |

- **PDF para o financeiro:** tabela do mês, totais, despesas sem comprovante, linhas de assinatura (técnico e
  aprovação) e, nas páginas seguintes, as fotos dos comprovantes. Comprovantes em PDF ficam listados e são
  abertos no GLPI.
- **Marcar como pago:** registra o reembolso do que está pendente (com observação, ex.: *PIX em 05/01*). A partir
  daí o km das visitas e as despesas pagas **não podem mais ser alterados nem removidos**. Cada pagamento tem o
  próprio PDF, só com o que ele pagou.
- **Despesa lançada depois** numa visita já paga fica pendente e entra num novo pagamento.
- **Desfazer** um pagamento devolve as visitas e despesas dele para pendente.
- Quem vê: com o direito **Reembolso dos técnicos → Ver todos os técnicos**, todos os técnicos; sem ele, cada
  técnico vê só o próprio reembolso. **Marcar como pago** e **Desfazer** pedem o direito *Marcar como pago*.

---

## Permissões

Em **Administração → Perfis → (perfil) → aba Ordens de serviço** (só em perfis da interface padrão; o Self-Service não tem acesso à OS):

| Direito | Controla |
|---|---|
| **Ordens de serviço** (`plugin_serviceorder`) | Ver, criar, alterar, excluir e eliminar OS, visitas (agendar, check-in, check-out), peças e serviços, fotos e planos preventivos |
| **Catálogo de serviços e peças** (`plugin_serviceorder_catalog`) | Ver e manter o catálogo |
| **Reembolso dos técnicos** (`plugin_serviceorder_refund`) | *Ver todos os técnicos* na página de reembolso e *Marcar como pago* (e desfazer). Sem ele, o técnico vê só o próprio reembolso. Na instalação, vem ligado nos perfis que alteram a configuração |

Permissões dadas na **primeira instalação** (depois disso, o plugin não altera o que você ajustou):

| Perfis | Ordens de serviço | Catálogo |
|---|---|---|
| Que podem alterar a configuração do GLPI (ex.: Super-Admin) | Todos | Todos |
| Que podem alterar chamados (ex.: Admin, Technician, Hotliner, Supervisor) | Ler, criar, alterar | Ler |
| Demais (Self-Service, Observer, Read-Only) | Nenhum | Nenhum |

A tela **Configurações** do plugin exige o direito de alterar a configuração do GLPI.

---

## Atualização

1. **Faça backup** do banco do GLPI e da pasta `files/_plugins/serviceorder` (logo, fotos e comprovantes).
2. Substitua a pasta `plugins/serviceorder` pela versão nova (mantenha o nome da pasta).
   Se o PHP usa **OPcache sem revalidar arquivos** (`opcache.validate_timestamps=0`, comum em PHP-FPM de
   produção e em imagens Docker do GLPI), **recarregue o PHP** depois de copiar (`systemctl reload php-fpm` ou
   reinicie o contêiner). Sem isso o GLPI continua lendo a versão antiga, desativa o plugin e as páginas dele dão
   *404* até o PHP ser recarregado.
3. Em **Configurar → Plug-ins**, clique em **Atualizar** no Service Order e depois em **Ativar**. Pelo console:

   ```bash
   php bin/console plugin:install serviceorder -u glpi --force
   php bin/console plugin:activate serviceorder
   php bin/console cache:clear
   ```

A atualização cria apenas o que falta (tabelas e direitos novos). OS, catálogo, fotos, configurações e
permissões existentes são mantidos.

**De uma versão anterior à 0.6.0 (balcão → campo):**

- Status: *Orçamento* vira **Aberta**; *Pronta* e *Entregue* viram **Concluída** (a data de entrega vira a data
  de conclusão quando não havia uma).
- **Usar valores** vem ligado se alguma linha de orçamento tinha preço; senão, desligado.
- Somem das telas: tipo de atendimento, acessórios, estado na entrada, assinaturas de entrada e retirada,
  etiqueta, garantia, lembretes de retirada e de garantia e as notificações de pronta, entregue, retirada e
  garantia. **Os dados continuam no banco**, só deixam de aparecer.
- Notificações novas: *Visita agendada* e *OS concluída*.

**0.7.0 e 0.8.0:** não mudam o banco.

**1.0.0-rc.1 e 1.0.0-rc.2:** não mudam o banco.

**0.16.5:** não muda o banco.

**0.16.4:** não muda o banco.

**0.16.3:** não muda o banco.

**0.16.2:** não muda o banco.

**0.16.1:** não muda o banco; cancela as visitas que ficaram agendadas em OS já concluídas ou canceladas.

**0.16.0:** cria as tabelas `glpi_plugin_serviceorder_expenses` e `glpi_plugin_serviceorder_refunds`, a coluna
`plugin_serviceorder_refunds_id` nas visitas e o direito *Reembolso dos técnicos*, e copia a despesa digitada em
cada visita para uma despesa sem comprovante.

**0.15.0:** cria a tabela `glpi_plugin_serviceorder_preventives`, a coluna `plugin_serviceorder_preventives_id`
nas OS e a ação automática `serviceorderpreventive`.

**0.11.0:** cria as colunas `date_onroute` e `date_eta` nas visitas e a notificação *Técnico a caminho*.

**0.10.0:** cria a coluna `tickettasks_id` em `glpi_plugin_serviceorder_visits` (tarefa do chamado criada
pela visita). Visitas finalizadas antes da 0.10.0 não ganham tarefa.

**0.9.0:** cria a coluna `km_rate` em `glpi_plugin_serviceorder_visits` (valor do km de cada visita). Visitas
antigas ficam com 0 e usam o valor atual do km nos relatórios. As visitas passam a aparecer no Planejamento do GLPI.

---

## Desinstalação

**Configurar → Plug-ins → Service Order → Desinstalar.**

> ⚠️ A desinstalação **apaga definitivamente** todas as ordens de serviço, visitas, peças e serviços, o catálogo,
> as fotos, a logo, as configurações do plugin, o histórico das OS e as permissões dos perfis. Faça backup
> antes. Para apenas desligar o plugin sem perder dados, use **Desativar**.

Também saem as ações automáticas, as notificações e seus modelos, as colunas das listas e as buscas salvas do
plugin. **Ficam** os relatórios de visita já gerados: são documentos do GLPI e podem estar anexados a chamados
(**Gerência → Documentos**).

---

## Onde os dados ficam

| Dado | Local |
|---|---|
| Ordens de serviço | Tabela `glpi_plugin_serviceorder_serviceorders` |
| Visitas (agenda, check-in/out, GPS, deslocamento, assinatura) | Tabela `glpi_plugin_serviceorder_visits` |
| Planos preventivos | Tabela `glpi_plugin_serviceorder_preventives`; a OS guarda o plano em `plugin_serviceorder_preventives_id` |
| Checklists e respostas das visitas | Tabelas `glpi_plugin_serviceorder_checklists` e `glpi_plugin_serviceorder_visitchecks` |
| Peças e serviços / linhas do orçamento | Tabela `glpi_plugin_serviceorder_serviceorderitems` |
| Relatórios de visita (PDF) | Documentos do GLPI (`files/data-documents/PDF/`), ligados à OS e ao chamado |
| Catálogo | Tabela `glpi_plugin_serviceorder_catalogitems` |
| Fotos (registro) | Tabela `glpi_plugin_serviceorder_photos` |
| Fotos (arquivos JPEG) | `files/_plugins/serviceorder/photos/<id da OS>/` |
| Despesas e reembolsos | Tabelas `glpi_plugin_serviceorder_expenses` e `glpi_plugin_serviceorder_refunds` |
| Comprovantes (JPEG ou PDF) | `files/_plugins/serviceorder/receipts/<id da visita>/` |
| Logo | `files/_plugins/serviceorder/logo.png` |
| Configurações | Tabela `glpi_configs`, contexto `plugin:serviceorder` |
| Códigos de acesso | Tabela `glpi_plugin_serviceorder_accesscodes` (só o HMAC do código, validade, tentativas e IP) |
| Assinaturas | Na visita (e, com valores, na aprovação da OS): imagem PNG validada; fora do histórico |
| Histórico | Histórico padrão do GLPI (aba Histórico da OS) |

A pasta `files/` é a pasta de dados do GLPI (`GLPI_VAR_DIR`, por padrão `/var/lib/glpi/files` nos pacotes e
imagens Docker). Fotos e logo ficam **fora** da pasta pública do servidor web e só são entregues pelo
próprio plugin, com checagem de permissão (equipe) ou do código da OS (cliente, só fotos visíveis).
Inclua essa pasta no backup.

---

## Solução de problemas

| Sintoma | Causa provável e solução |
|---|---|
| O menu **Ordens de serviço** não aparece | Permissões são lidas no login: saia e entre de novo. Confira se o perfil ativo tem o direito *Ordens de serviço* e se não está no perfil Self-Service |
| No celular, o item não aparece no menu **Assistência** | Role a lista do menu. Temas personalizados que limitam a altura do menu podem esconder o último item |
| Cliente não recebe os avisos (OS aberta, visita agendada, concluída) | Veja a linha abaixo |
| Link do cliente ou QR code com endereço errado | Ajuste **URL da aplicação** em Configurar → Geral |
| O cliente não consegue abrir o link | O GLPI não está acessível de fora da rede da empresa. Publique o GLPI (com HTTPS) ou use VPN |
| Avisos não chegam | Confira se as notificações e o e-mail estão ligados, se a OS tem e-mail do cliente e se a ação automática `queuednotification` está rodando (veja [Avisos automáticos](#avisos-automáticos-notificações)). A fila fica em Administração → Fila de notificação |
| Lembrete de atraso não sai | Confira se a ação automática `serviceorderreminders` está *Agendada* e rodando (Configurar → Ações automáticas → aba Logs), se o lembrete está ligado nas configurações do plugin e se a OS tem técnico ou grupo com e-mail |
| Check-in registra "sem GPS: o navegador só informa a localização em HTTPS" | O GLPI está em `http://`. Publique com HTTPS (certificado) ou desligue o GPS nas configurações |
| Check-in registra "localização negada" | O técnico negou a permissão. No celular: configurações do navegador → Permissões do site → Localização → Permitir |
| A tarefa não apareceu no chamado | Confira se *Criar tarefa no chamado no check-out* está ligado, se a OS tem chamado e se o chamado não está fechado. Se o perfil não vê tarefas privadas, a tarefa pode estar privada (preferência do usuário) |
| Relatório de visita não foi anexado | Confira se *Anexar o relatório de visita* está ligado e se o usuário pode criar documentos. Use **Anexar à OS e ao chamado** na página da visita; erros ficam em `files/_log/php-errors.log` |
| Não consigo agendar nem fazer check-in | A OS está **Concluída** ou **Cancelada**: mude o status para reabrir |
| Chamado ou equipamento não vinculado à OS ("você não tem acesso a ele") | O usuário não vê aquele chamado ou ativo (outra entidade). Vincule um que ele veja, ou peça a quem tem acesso |
| Visitas não aparecem no Planejamento | Confira o filtro **Visita** (marcado), se o planejamento do técnico da visita está na lista *Planejamentos* e se o perfil tem os direitos *Planejamento* e *Ordens de serviço*. Depois de atualizar, saia e entre de novo |
| Não consigo arrastar a visita no Planejamento | Só visitas **agendadas** se movem; em atendimento, realizadas e visitas de OS concluída ou cancelada ficam travadas |
| Aviso "está ocupado no período selecionado" | O técnico tem outra tarefa, lembrete ou visita no horário. É só aviso: confira o Planejamento e ajuste se precisar |
| Não aparecem preços, orçamento nem aprovação | *Usar valores* está desligado (modo TI interna). Ligue nas configurações do plugin |
| A lista de OS mostra só a coluna Número | Instalação anterior à 0.4.0: reinstale/atualize o plugin ou escolha as colunas no ícone de colunas da lista |
| Cliente não recebe o código | Confira o envio de e-mail do GLPI (Configurar → Notificações → botão de teste) e a pasta de spam do cliente. Erros de envio ficam em `files/_log/mail-error.log` |
| "Esta OS não tem e-mail cadastrado" | Preencha o e-mail do cliente na OS (ou escolha o usuário do GLPI, que traz o e-mail) |
| Botão **WhatsApp** não aparece | Informe o telefone do cliente com DDD na OS |
| Fotos de celular aparecem deitadas | Ative a extensão PHP **exif** no servidor |
| Depois de atualizar, o plugin fica desativado e as páginas dão 404 | O OPcache ainda tem os arquivos antigos. Recarregue o PHP (`systemctl reload php-fpm` ou reinicie o contêiner), depois **Atualizar** e **Ativar** de novo |
| Erro ao enviar fotos grandes sem JavaScript | Aumente `upload_max_filesize` e `post_max_size` do PHP (o navegador normalmente já reduz as fotos antes do envio) |
| Peças e serviços não podem ser alterados | A OS está **Concluída** ou **Cancelada**: as linhas ficam bloqueadas |
| Visita fora da **Rota do dia** | A OS não tem endereço nem localização com endereço ou coordenadas. Preencha o endereço da OS |
| Rota do dia mostra só 4 paradas no celular | É limite do Google Maps no navegador do celular. Instale o app Google Maps, ou abra pelo computador |
| "Check-out não feito: há itens obrigatórios do checklist pendentes" | Marque os itens listados como **Feito** ou **Não se aplica** no cartão Checklist da visita |
| Plano preventivo não criou a OS | Confira se o plano está **Ativo**, se a próxima data já entrou na antecedência e se a ação `serviceorderpreventive` roda (Configurar → Ações automáticas). O topo do plano mostra o dia em que a OS será criada |
| Comprovante recusado | Envie foto JPG, PNG ou WEBP (até 20 MB) ou PDF (até 10 MB). A despesa fica salva; anexe o comprovante depois |
| Não consigo alterar o km ou remover uma despesa | Já foram reembolsados ao técnico. Quem tem *Marcar como pago* pode **Desfazer** o pagamento em Reembolsos |
| Técnico vê só o próprio reembolso | É o padrão. Para ver todos, dê o direito *Reembolso dos técnicos → Ver todos os técnicos* no perfil |
| Plano preventivo **Encerrado** | A próxima data passou da **Data final**. Apague ou mude a data final |
| Não aparece a opção de escolher checklist na visita | A visita já tem um checklist com item respondido, ou já foi finalizada, ou não há checklist ativo na entidade |
| O plugin aparece em outro idioma | O idioma do usuário não é português nem inglês: o GLPI usa então a tradução do idioma padrão do GLPI. Depois de atualizar, limpe o cache: `php bin/console cache:clear` |

Erros do PHP ficam em `files/_log/php-errors.log` do GLPI.

---

## Desenvolvimento e traduções

Estrutura:

```
serviceorder/
├── setup.php            # registro, versão, requisitos e ganchos
├── hook.php             # instalação, atualização e desinstalação
├── src/                 # classes (GlpiPlugin\Serviceorder\...)
├── front/               # páginas (formulários, visitas, agenda, relatórios, impressão, página do cliente, fotos, configurações)
├── templates/           # telas em Twig
├── public/              # CSS e JavaScript
├── locales/             # traduções (.pot, .po, .mo)
├── screenshots/         # capturas usadas nos READMEs (fora do pacote)
├── pics/                # logo do plugin (fora do pacote)
├── serviceorder.xml     # descrição para o catálogo de plugins do GLPI (fora do pacote)
└── tools/
    ├── i18n.py          # gera os arquivos de tradução
    ├── check-version.sh # confere a versão no README e no CHANGELOG
    ├── build-release.sh # gera o pacote de distribuição a partir da tag da versão
    └── deploy-lab.sh    # publica no GLPI de testes (roda o check-version antes)
```

**Traduções:** os textos do código estão em inglês com o domínio `serviceorder`. As traduções em português
ficam no dicionário de `tools/i18n.py`. Depois de criar ou alterar textos:

```bash
python tools/i18n.py      # gera locales/serviceorder.pot, pt_BR.po, pt_BR.mo, en_GB.mo e en_US.mo (não precisa de gettext)
```

`en_GB.mo` e `en_US.mo` não têm traduções (o texto do código já é inglês), mas precisam existir: sem eles, o
GLPI mostra ao usuário em inglês a tradução do idioma padrão do GLPI (português, por exemplo).

O script avisa quais frases ficaram sem tradução. Para outro idioma, use `locales/serviceorder.pot` num
editor de traduções (Poedit, por exemplo) e salve como `locales/<idioma>.po` e `.mo`.

**Versão:** a constante `PLUGIN_SERVICEORDER_VERSION` em `setup.php`. Suba a versão a cada mudança
publicada (o GLPI só relê nome, autor e versão quando ela muda) e registre no [CHANGELOG.md](CHANGELOG.md).
Regra: só correções → último número (0.3.0 → 0.3.1); funcionalidade nova → número do meio, zerando o último
(0.3.1 → 0.4.0); quebra de compatibilidade → primeiro número, a partir da 1.0.0.

A cada versão nova, atualize também o **cabeçalho** dos dois READMEs (*Versão: …* e *Version: …*), o
**comando de instalação** (`serviceorder-<versão>.tar.bz2`), a primeira entrada do CHANGELOG e uma nova `<version>`
no `serviceorder.xml` (número, compatibilidade com o GLPI e link do pacote do Release). Mudança no texto
de um README vai também para o outro ([README.md](README.md) em inglês). `sh tools/check-version.sh` confere os três
e o `deploy-lab.sh` não publica enquanto algum estiver desatualizado.

**GLPI 11 e 12:** um só pacote serve aos dois, e as diferenças ficam em `src/Compat.php`.
- **Propriedades com tipo.** O GLPI 12 dá tipo às propriedades herdadas (`$rightname`, `$itemtype`,
  `$items_id`, `$dohistory`, `$history_blacklist`), e o GLPI 11 proíbe esses tipos. Por isso elas não ficam
  declaradas na classe: cada classe estende uma `<Classe>Base` pequena, declarada no topo do próprio arquivo,
  na forma que o GLPI em execução espera.
- **Token de CSRF.** O formulário o coloca com `{{ include('@serviceorder/csrf.html.twig') }}`. O token só vai
  para o GLPI 11, porque o GLPI 12 confere os cabeçalhos do navegador.
- **Testes.** Teste toda mudança nas duas versões.

**Pacote de release:** depois do commit e da tag da versão (`git tag -a X.Y.Z -m "Service Order X.Y.Z"`):

```bash
sh tools/build-release.sh                                   # gera dist/serviceorder-X.Y.Z.tar.bz2, .zip, .sha256 e notas-X.Y.Z.md
PKG=dist/serviceorder-X.Y.Z.tar.bz2 HOST=... CT=... DB=... sh tools/deploy-lab.sh  # instala o próprio pacote num GLPI de teste (Docker por SSH)
gh release create X.Y.Z dist/serviceorder-X.Y.Z.* --title "Service Order X.Y.Z" --notes-file dist/notas-X.Y.Z.md
```

O pacote sai só do que está na tag (nada que não foi commitado entra), dentro da pasta `serviceorder/`, sem
`tools/`, sem `screenshots/` e sem os arquivos do git (marcados com `export-ignore` no `.gitattributes`). O script confere a versão
da tag, os arquivos obrigatórios e que nada de desenvolvimento entrou. Enquanto a versão for 0.x ou *-rc*,
publique o Release como pré-lançamento (`--prerelease`).

---

## Licença

GPLv3 ou posterior. Copyright (C) 2026 NivusTec.
