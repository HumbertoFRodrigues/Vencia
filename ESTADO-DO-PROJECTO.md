# Estado do projecto Vencia

Última actualização: 9 de Dezembro de 2026. Em pausa, a funcionar; em Dezembro ganhou o tipo de conta "Faturação".

> O repositório é público: caminhos, IPs, IDs e palavras-passe reais ficam em `C:\xampp\htdocs\vencia-deploy\NOTAS-PRIVADAS.md` (no PC) e no `.env` do servidor, nunca aqui.

## O que é
SaaS para pequenas empresas: cada conta tem a **Empresa** (clientes, serviços com renovação, lembretes automáticos por email, pagamentos com recibo PDF, finanças, equipa) e cada pessoa tem o seu painel **Pessoal** privado. O super-admin tem a área **Administração** (contas, utilizadores, planos Grátis/Pro, faturação manual, envio de email, anúncios, cópias de segurança).

Uma conta pode ser de dois tipos (`contas.tipo`, escolhido pelo super-admin em Administração → Contas → detalhe):
- **Assinaturas e renovações** (o normal): o descrito acima.
- **Faturação**: a área Empresa passa a ser clientes, catálogo de serviços, faturas, pro formas e recibos numerados, com PDF. Ver a secção "Faturação" abaixo.

Stack: Laravel 13, Livewire 4, MySQL/MariaDB, PHP 8.4+. Sem Node no servidor (CSS em `public/css`, copiado de `resources/css`).

## Onde está
| | |
|---|---|
| Produção | https://vencia.mundotutors.com |
| Pasta no servidor | ver `NOTAS-PRIVADAS.md` em `vencia-deploy` (fora do repositório, que é público) |
| Repositório | https://github.com/HumbertoFRodrigues/Vencia |
| Local (XAMPP) | http://localhost/vencia, pasta `C:\xampp\htdocs\Vencia` |
| Pacotes de publicação | `C:\xampp\htdocs\vencia-deploy\` |

## Como publicar uma actualização (sem terminal)
1. Gerar um ZIP só com os ficheiros alterados, com a data dos ficheiros = agora (senão o Laravel continua a mostrar páginas da cache):
   `git diff --name-only <commit-publicado> HEAD`, e no ZIP usar `ZipArchive::setMtimeName($f, time())`.
2. cPanel → File Manager → pasta da app → Upload → Extract (substituir) → apagar o ZIP.
3. Se houver migrações novas: Administração → Visão geral → Estado do sistema → **Actualizar a base de dados** (faz o que `php artisan migrate` faria; grava sozinho uma cópia completa em `storage/app/copias` antes, e não altera nada se a cópia falhar). Se a linha "Base de dados" disser que há mais alterações do que as esperadas, não clicar: a tabela `migrations` do servidor está incompleta e é preciso importar o SQL à mão no phpMyAdmin.
4. Pôr no ZIP um ficheiro `VERSAO` com o commit (ex.: `26f8841`): as páginas compiladas ficam em `storage/framework/views/<VERSAO>`, por isso cada versão começa com a cache limpa. Sem ele, apagar o conteúdo de `storage/framework/views/`.
5. Depois de mudar pacotes (`vendor/`) já não é preciso apagar nada à mão: quando o `VERSAO` muda, `bootstrap/versao.php` apaga as caches de pacotes e serviços no primeiro pedido.

Detalhe completo da instalação: `DEPLOY.md`.

**Regra desde 9 de Dezembro de 2026: o sistema tem dados reais.** Uma actualização só acrescenta (tabelas, colunas, linhas novas); nunca altera nem apaga o que os clientes já têm, nem muda o plano de uma conta. O ZIP leva só código: nunca `.env`, `storage/` nem `public/storage/`.

## Configuração em produção
- **Envio de email:** Administração → Plataforma → *Servidor do alojamento* (função `mail()`), de `no_replay@mundotutors.com`. O alojamento bloqueia SMTP para fora (Gmail dá "Connection refused"). A opção Brevo (API por HTTPS) está pronta se um dia o spam voltar a ser problema.
- **DNS de `mundotutors.com`** (email no Google Workspace): SPF com o IP do servidor + `include:_spf.google.com`, DKIM do cPanel (`default._domainkey`), DMARC `p=none` com relatórios, MX só `SMTP.GOOGLE.com`. cPanel → Email Routing = *Remote Mail Exchanger*.
- **Extensões PHP** `fileinfo` e `mbstring`: se faltarem, a Vencia usa substitutos (`bootstrap/extensoes.php`).
- **Tarefas diárias** (lembretes 07:00, planos 06:30, cópia 03:00): se não houver Cron Job, correm depois da primeira visita ao site a seguir à hora (`CorrerTarefasEmFalta`). Com cron correm à hora certa:
  ```
  0 3 * * *   cd <pasta-da-app> && /usr/local/bin/php artisan vencia:copia-seguranca
  30 6 * * *  cd <pasta-da-app> && /usr/local/bin/php artisan vencia:planos
  0 7 * * *   cd <pasta-da-app> && /usr/local/bin/php artisan vencia:verificar-vencimentos
  ```
- **Cópias de segurança:** o servidor guarda 14; o email diário só avisa (anexar é opcional, em Plataforma).
- **AdSense:** ID de editor em Plataforma → Anúncios; `/ads.txt` é gerado.
- **Sessão:** termina após 15 min sem actividade, com aviso 2 min antes (`SESSAO_INACTIVIDADE` no `.env`; 0 desliga).
- **Estado de tudo isto:** Administração → Visão geral → *Estado do sistema*.

## Faturação (contas do tipo "faturacao")
Feita em Dezembro de 2026 para uma empresa que ficou sem o programa de faturação. Tudo em tabelas novas (`fat_*`) e código próprio (`App\Livewire\Fat`, `App\Services\FatDocumentos`, `App\Services\FatPdf`); as contas de assinaturas não mudaram.

- **Documentos:** fatura (FA), pro forma (PF) e recibo (RC). Um rascunho edita-se à vontade e não tem número. Ao **emitir**, recebe o número seguinte do seu tipo nesse ano (`fat_series`, sob bloqueio) e fica congelado: só pode ser **anulado**, com motivo, e o número nunca volta a ser usado. As datas não podem andar para trás dentro da mesma série.
- **Moedas:** o documento tem moeda e câmbio para meticais; o PDF mostra o total nas duas. Um recibo pode ser noutra moeda: abate a fatura pelo equivalente em meticais ao câmbio da fatura, e pagar exactamente o que falta fecha a fatura ao cêntimo.
- **IVA:** por linha (16 % por omissão, 0 com motivo de isenção), somado por taxa no quadro de impostos.
- **PDF:** em português ou inglês (Configurações → Documentos), com logótipo, NUIT, morada, contactos e dados bancários da conta; vias original/duplicado; marca de água em rascunhos e anulados.
- **Borderô:** cada recibo pode guardar o talão ou comprovativo do banco (imagem ou PDF até 4 MB, no disco privado `storage/app/private/fat/<conta>/comprovativos`), ao registar o recebimento ou mais tarde. Só os membros da conta o abrem.
- **Conciliação:** faturas emitidas de um ano/mês/cliente com faturado, recebido (o dinheiro de cada recibo) e em falta, separadas em pagas, parciais, por receber e vencidas, com os recibos de cada uma, aviso de recibos sem borderô e exportação CSV.
- **Pré-visualização:** o documento vê-se no ecrã a partir do mesmo molde do PDF (`FatPdf::html`), também antes de emitir (o rascunho é guardado, sem número).
- **Envio por email:** um documento emitido segue em PDF para o email do cliente, com o nome da empresa e as respostas a irem para o email da empresa, no máximo 40 por hora por conta. Se o cliente tem email na ficha, a janela de envio abre logo a seguir a emitir. Sai pelo envio da plataforma, ou pelo **email da própria empresa** (Configurações → Envio por email, plano Pro): a sua conta de email por SMTP, ou a sua conta Brevo por API (HTTPS, funciona mesmo onde o alojamento bloqueia SMTP). A palavra-passe e a chave ficam cifradas (`configuracoes`, chave `email_proprio`).
- **Imprimir e descarregar:** em todo o lado onde há um documento ou uma listagem (página do documento, linhas das listas e do Painel, extrato do cliente, Conciliação, Por receber) há Imprimir, que manda o PDF directo para a impressora (no telemóvel abre o PDF), e Descarregar (`resources/views/livewire/fat/partials/imprimir-baixar.blade.php`). A Conciliação e o Por receber têm PDF próprio, em paisagem (`FatPdf::conciliacao`, `FatPdf::porReceber`). Logo a seguir a emitir, o PDF é descarregado sozinho, uma vez.
- **Painel:** faturado contra recebido mês a mês, por receber por antiguidade e os cinco clientes com mais faturado.
- **Planos de faturação** (`planos.tipo = faturacao`, criados pela migração de 10/12/2026): Faturação Grátis (10 faturas e pro formas por mês, 10 clientes, 1 utilizador, sem email), Plus (750/mês, 7.500/ano: sem limites, 3 utilizadores, envio por email) e Pro (1.500/mês, 15.000/ano: 10 utilizadores, email e domínio da empresa). Os limites só impedem acrescentar; recibos nunca são bloqueados. Uma conta de faturação que ainda esteja num plano geral (como o Pro antigo) mantém tudo sem limites até o admin a passar para um destes. Editam-se em Administração → Planos.
- **Domínio da empresa** (`contas.dominio`, plano Pro): a empresa entra pelo seu endereço e vê o seu nome e logótipo no ecrã de entrada (`App\Support\Dominio`, middleware `DominioDaConta`). Só funciona depois de o domínio apontar para o servidor e ser lá adicionado como alias com certificado (cPanel → Domains; num VPS, um `server_name` a mais). `/dominio-ok` responde com um código que só esta app produz, usado pelo botão Verificar.
- **Telemóvel:** as tabelas destas páginas viram cartões (`.tabela-cartoes` + `data-rotulo` em cada célula).
- **Criar uma conta pronta:** Administração → Contas → *Nova conta de faturação* cria o dono (palavra-passe mostrada uma vez, email já confirmado) e a conta em Pro sem data de fim. Com um *pacote de arranque* em JSON (`App\Services\FatArranque`), fica logo com dados da empresa, logótipo, clientes, serviços e numeração. Os pacotes reais ficam em `vencia-deploy`, nunca no repositório.
- **Numeração:** Configurações → Numeração permite continuar a sequência de outro programa (só para a frente).
- **Papéis:** todos os membros criam e emitem; só Dono e Gestor anulam e mexem nas Configurações.
- **Totais no ecrã:** calculados no browser enquanto se escreve (`window.venciaNumeros`); o servidor recalcula ao guardar e ao emitir, e é esse o valor que fica.
- **Por fazer:** nota de crédito, valor por extenso no recibo, incluir estes dados na exportação da conta, mostrar os planos de faturação na página pública.
- **Atenção legal:** quem usa confirma com o contabilista o que a Autoridade Tributária exige para faturação por computador (autorização, menções obrigatórias). A Vencia não é um programa certificado.

## Por fazer quando voltar
- Preencher **Dados de pagamento dos planos** (M-Pesa/e-Mola/banco) para vender o Pro.
- **M-Pesa automático:** colar as chaves da Vodacom em Plataforma (código pronto e testado contra uma API simulada; falta testar com a real).
- Revisão jurídica de `/termos` e `/privacidade`.
- Criar os 3 Cron Jobs acima (opcional, por causa da alternativa automática).
- Ideias não feitas: link copiável nos convites de equipa; editor de imagens do site em Administração (hoje trocam-se ficheiros em `public/assets/inicio/`); pagamento automático e-Mola.

## Testes
`php artisan test` (210 testes, inclui isolamento entre contas, segurança e as regras de faturação). `vendor/bin/pint` para o estilo. O CI no GitHub corre os dois em PHP 8.4 e 8.5.
