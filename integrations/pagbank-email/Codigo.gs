/**
 * CredX — envia ao sistema as notificações do PagBank recebidas neste Gmail.
 * Cole este arquivo em script.google.com usando a conta Gmail EXCLUSIVA das notificações.
 *
 * Em Configurações do projeto > Propriedades do script, crie:
 *   CREDX_SECRET  o mesmo valor de webhook_secret em config/env.php
 *
 * MODO BOTÃO (PC com XAMPP ou hospedagem que bloqueia conexões externas): publique como app da Web.
 *   O administrador clica em "Buscar e-mails agora" no CredX.
 * MODO AUTOMÁTICO (hospedagem que aceita conexões externas): crie também CREDX_URL
 *   (https://seudominio.com/api/pagbank/email-notifications) e execute testarConexao e instalarAcionador.
 */
// Somente mensagens com este remetente E este assunto são abertas e enviadas.
var REMETENTE = 'informe@mkt.pagbank.com.br';
var ASSUNTO = 'Notificação de pagamento aprovado com Pix';
var DIAS_DE_BUSCA = 7;
var MENSAGENS_POR_ENVIO = 10;
var MAX_CARACTERES = 120000;
var MAX_ENVIO = 700000;
var PREFIXO = 'msg_';
var INTERVALO_PADRAO = 5; // minutos; para mudar, crie a propriedade INTERVALO_MINUTOS (1, 5, 10, 15 ou 30)

/**
 * Mostra no registro de execução os remetentes do PagBank e se o Gmail os autenticou.
 * Não envia nada ao CredX. Execute uma vez para conferir remetente, assunto e autenticação.
 */
function diagnostico() {
  GmailApp.search('from:pagbank.com.br newer_than:60d', 0, 10).forEach(function (conversa) {
    var m = conversa.getMessages()[0];
    console.log(m.getFrom() + ' | ' + m.getSubject() + ' | será lido: ' + (ehNotificacao_(m) ? 'sim' : 'não') +
      ' | ' + (autenticacao_(m.getRawContent()).match(/(spf|dkim|dmarc)=\w+/g) || ['sem autenticação']).join(', '));
  });
}

/**
 * Modo botão: o navegador do administrador abre este endereço com um pedido assinado pelo CredX
 * e recebe um lote também assinado. Sem a assinatura correta, nada é entregue.
 */
function doGet(e) {
  var saida;
  try {
    saida = responderPedido_((e && e.parameter) || {});
  } catch (erro) {
    console.error(erro);
    saida = { error: 'Falha ao ler o Gmail. Veja as execuções no Apps Script.' };
  }
  return ContentService.createTextOutput(JSON.stringify(saida)).setMimeType(ContentService.MimeType.JSON);
}

function responderPedido_(p) {
  var propriedades = PropertiesService.getScriptProperties();
  var segredo = segredo_(propriedades);
  var ack = String(p.ack || '');
  var esperado = hmac_('fetch\n' + p.ts + '\n' + p.nonce + '\n' + ack, segredo);
  if (!/^\d{10}$/.test(p.ts) || !/^[a-f0-9]{32}$/.test(p.nonce) || !iguais_(esperado, String(p.sig || '')) ||
      Math.abs(Date.now() / 1000 - Number(p.ts)) > 300) {
    return { error: 'Pedido não autorizado. Confira o segredo e tente de novo.' };
  }
  var trava = LockService.getScriptLock();
  if (!trava.tryLock(10000)) return { error: 'Outra leitura está em andamento. Tente em instantes.' };
  try {
    var cache = CacheService.getScriptCache();
    if (cache.get(p.nonce)) return { error: 'Pedido repetido.' };
    cache.put(p.nonce, '1', 900);
    ack.split(',').forEach(function (id) {
      if (id) propriedades.setProperty(PREFIXO + id, String(Date.now()));
    });
    var novas = buscarMensagens_(limparAntigos_(propriedades)).slice(0, MENSAGENS_POR_ENVIO);
    var a = assinar_(montarLotes_(novas)[0] || [], segredo);
    return { payload: a.corpo, timestamp: a.momento, nonce: a.nonce, signature: a.assinatura };
  } finally {
    trava.releaseLock();
  }
}

/** Executada pelo acionador. */
function lerEmailsPagBank() {
  var trava = LockService.getScriptLock();
  if (!trava.tryLock(1000)) return;
  try {
    var propriedades = PropertiesService.getScriptProperties();
    var enviados = limparAntigos_(propriedades);
    var novas = buscarMensagens_(enviados);
    var lotes = montarLotes_(novas);
    // Sem novidades, envia um lote vazio: o painel sabe que o leitor está ativo.
    if (!lotes.length) lotes.push([]);

    for (var i = 0; i < lotes.length; i++) {
      var resposta = enviar_(lotes[i]);
      (resposta.results || []).forEach(function (r) {
        // Só marca quando a ANÁLISE terminou (ok), não apenas porque o CredX recebeu. O resto é reenviado.
        if (r.ok && r.message_id) propriedades.setProperty(PREFIXO + r.message_id, String(Date.now()));
      });
    }
  } finally {
    trava.releaseLock();
  }
}

/** Confirma URL, segredo e se a hospedagem aceita a conexão. Não envia e-mails. */
function testarConexao() {
  enviar_([]);
  console.log('Conexão com o CredX funcionando.');
}

/** Cria o acionador (remove o anterior, se existir). Execute de novo se mudar INTERVALO_MINUTOS. */
function instalarAcionador() {
  var minutos = Number(PropertiesService.getScriptProperties().getProperty('INTERVALO_MINUTOS')) || INTERVALO_PADRAO;
  if ([1, 5, 10, 15, 30].indexOf(minutos) < 0) throw new Error('INTERVALO_MINUTOS deve ser 1, 5, 10, 15 ou 30.');
  ScriptApp.getProjectTriggers().forEach(function (t) {
    if (t.getHandlerFunction() === 'lerEmailsPagBank') ScriptApp.deleteTrigger(t);
  });
  ScriptApp.newTrigger('lerEmailsPagBank').timeBased().everyMinutes(minutos).create();
  console.log('Acionador criado: a cada ' + minutos + ' minuto(s).');
}

function buscarMensagens_(enviados) {
  var consulta = 'from:' + REMETENTE + ' subject:"' + ASSUNTO + '" newer_than:' + DIAS_DE_BUSCA + 'd';
  var mensagens = [];
  var inicio = 0;
  var conversas;
  do {
    conversas = GmailApp.search(consulta, inicio, 50);
    conversas.forEach(function (conversa) {
      conversa.getMessages().forEach(function (m) {
        if (!enviados[PREFIXO + m.getId()] && !m.isDraft() && ehNotificacao_(m)) mensagens.push(m);
      });
    });
    inicio += 50;
  } while (conversas.length === 50 && inicio < 500);
  // Da mais antiga para a mais nova; o restante segue na próxima execução.
  mensagens.sort(function (a, b) { return a.getDate() - b.getDate(); });
  return mensagens.slice(0, 50);
}

/** A busca do Gmail é aproximada: aqui o endereço e o assunto precisam ser exatos. */
function ehNotificacao_(m) {
  var de = String(m.getFrom()).match(/<?([^<>\s]+@[^<>\s]+)>?\s*$/);
  return !!de && de[1].toLowerCase() === REMETENTE && normalizar_(m.getSubject()) === normalizar_(ASSUNTO);
}

function normalizar_(texto) {
  return String(texto).normalize('NFC').replace(/\s+/g, ' ').trim().toLowerCase().replace(/[.!]+$/, '');
}

function montarLotes_(mensagens) {
  var lotes = [], atual = [], tamanho = 0;
  mensagens.forEach(function (m) {
    var dados = {
      message_id: m.getId(),
      rfc_message_id: m.getHeader('Message-ID') || '',
      from: m.getFrom(),
      subject: m.getSubject(),
      received_at: m.getDate().toISOString(),
      auth_results: autenticacao_(m.getRawContent()),
      html: semBlocos_(m.getBody()).slice(0, MAX_CARACTERES),
      text: m.getPlainBody().slice(0, MAX_CARACTERES)
    };
    var bytes = JSON.stringify(dados).length;
    if (atual.length && (atual.length >= MENSAGENS_POR_ENVIO || tamanho + bytes > MAX_ENVIO)) {
      lotes.push(atual); atual = []; tamanho = 0;
    }
    atual.push(dados); tamanho += bytes;
  });
  if (atual.length) lotes.push(atual);
  return lotes;
}

/** Retira estilos e comentários, que ocupam espaço e não trazem dados. */
function semBlocos_(html) {
  return String(html).replace(/<(style|script|head)\b[\s\S]*?<\/\1\s*>/gi, ' ').replace(/<!--[\s\S]*?-->/g, ' ');
}

/**
 * Resultado da verificação feita pelo Gmail. Vale apenas o PRIMEIRO cabeçalho Authentication-Results:
 * é o acrescentado pelo Google; outros abaixo podem ter sido escritos pelo remetente.
 */
function autenticacao_(bruto) {
  var cabecalhos = String(bruto).split(/\r?\n\r?\n/)[0].replace(/\r?\n[ \t]+/g, ' ').split(/\r?\n/);
  for (var i = 0; i < cabecalhos.length; i++) {
    var m = cabecalhos[i].match(/^Authentication-Results:\s*(.*)$/i);
    if (m) return m[1].slice(0, 4000);
  }
  return '';
}

function segredo_(propriedades) {
  var segredo = propriedades.getProperty('CREDX_SECRET') || '';
  if (segredo.length < 32) throw new Error('CREDX_SECRET precisa ter pelo menos 32 caracteres.');
  return segredo;
}

function hmac_(texto, segredo) {
  return Utilities.computeHmacSha256Signature(texto, segredo, Utilities.Charset.UTF_8)
    .map(function (b) { return ('0' + (b & 255).toString(16)).slice(-2); }).join('');
}

function iguais_(a, b) {
  if (a.length !== b.length) return false;
  var diferenca = 0;
  for (var i = 0; i < a.length; i++) diferenca |= a.charCodeAt(i) ^ b.charCodeAt(i);
  return diferenca === 0;
}

function assinar_(mensagens, segredo) {
  var corpo = JSON.stringify({ mailbox: Session.getEffectiveUser().getEmail(), messages: mensagens });
  var momento = String(Math.floor(Date.now() / 1000));
  var nonce = Utilities.getUuid();
  return { corpo: corpo, momento: momento, nonce: nonce, assinatura: hmac_(momento + '\n' + nonce + '\n' + corpo, segredo) };
}

function enviar_(mensagens) {
  var propriedades = PropertiesService.getScriptProperties();
  var url = propriedades.getProperty('CREDX_URL') || '';
  var segredo = segredo_(propriedades);
  if (!/^https:\/\//i.test(url)) throw new Error('CREDX_URL precisa começar com https://');
  var a = assinar_(mensagens, segredo);

  var resposta = UrlFetchApp.fetch(url, {
    method: 'post',
    contentType: 'application/json; charset=utf-8',
    payload: a.corpo,
    headers: { 'X-CredX-Timestamp': a.momento, 'X-CredX-Nonce': a.nonce, 'X-CredX-Signature': a.assinatura },
    followRedirects: false,
    muteHttpExceptions: true
  });
  var codigo = resposta.getResponseCode();
  var texto = resposta.getContentText();
  var dados = null;
  try { dados = JSON.parse(texto); } catch (e) { /* resposta que não é do CredX */ }
  if (codigo !== 200 || !dados || !dados.ok) {
    throw new Error('O CredX recusou o envio (código ' + codigo + '): ' + (dados && dados.error ? dados.error : 'a resposta não veio do CredX. Confira CREDX_URL; se estiver certa, a hospedagem bloqueia conexões automáticas: use o modo botão'));
  }
  return dados;
}

/** Devolve os IDs já enviados e apaga os que saíram da janela de busca. */
function limparAntigos_(propriedades) {
  var todos = propriedades.getProperties();
  var limite = Date.now() - (DIAS_DE_BUSCA + 8) * 86400000;
  Object.keys(todos).forEach(function (chave) {
    if (chave.indexOf(PREFIXO) === 0 && Number(todos[chave]) < limite) {
      propriedades.deleteProperty(chave);
      delete todos[chave];
    }
  });
  return todos;
}
