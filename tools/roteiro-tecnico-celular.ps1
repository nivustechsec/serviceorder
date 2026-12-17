# Rodada completa do técnico no celular (Edge headless + CDP), por HTTPS e com GPS simulado, num GLPI de teste.
# -Url: endereço HTTPS do GLPI. -EnvFile: arquivo com GLPI_TECNICO_TESTE_USER e GLPI_TECNICO_TESTE_PASSWORD
# (fora do repositório). -Visita: visita agendada do técnico; -Data: dia dela.
# Textos com acento vão como \u00xx no JavaScript: o PowerShell 5.1 lê este arquivo como ANSI.
param([Parameter(Mandatory)][string]$Url, [Parameter(Mandatory)][string]$EnvFile, [int]$Visita = 10, [string]$Data = '2027-02-01', [string]$Saida = "$env:TEMP\so-roteiro-tecnico")
$ErrorActionPreference = 'Stop'
$envf = $EnvFile
function Get-EnvValue($k) { ((Select-String -Path $envf -Pattern "^$k=").Line -split '=', 2)[1] }
$Usuario = Get-EnvValue 'GLPI_TECNICO_TESTE_USER'; $Senha = Get-EnvValue 'GLPI_TECNICO_TESTE_PASSWORD'
$L = 412; $A = 915
New-Item -ItemType Directory -Force $Saida | Out-Null
$edge = @("${env:ProgramFiles(x86)}\Microsoft\Edge\Application\msedge.exe", "$env:ProgramFiles\Microsoft\Edge\Application\msedge.exe") | Where-Object { Test-Path $_ } | Select-Object -First 1
$prof = Join-Path $env:TEMP ("edge-glpi-" + [guid]::NewGuid().ToString('N').Substring(0, 8))
$porta = Get-Random -Minimum 9400 -Maximum 9499
$p = Start-Process $edge -ArgumentList "--headless=new", "--disable-gpu", "--ignore-certificate-errors", "--remote-debugging-port=$porta", "--user-data-dir=$prof", "--window-size=$L,$A", "about:blank" -PassThru
try {
  Start-Sleep 3
  $t = (Invoke-RestMethod "http://127.0.0.1:$porta/json") | Where-Object { $_.type -eq 'page' } | Select-Object -First 1
  $ws = New-Object System.Net.WebSockets.ClientWebSocket
  $ws.ConnectAsync([Uri]$t.webSocketDebuggerUrl, [Threading.CancellationToken]::None).Wait()
  $script:id = 0
  function Send-Cdp($method, $params) {
    $script:id++; $msg = @{ id = $script:id; method = $method; params = $params } | ConvertTo-Json -Depth 10 -Compress
    $b = [Text.Encoding]::UTF8.GetBytes($msg)
    $ws.SendAsync([ArraySegment[byte]]$b, 'Text', $true, [Threading.CancellationToken]::None).Wait()
    while ($true) {
      $ms = New-Object IO.MemoryStream
      do { $buf = New-Object byte[] 1048576; $r = $ws.ReceiveAsync([ArraySegment[byte]]$buf, [Threading.CancellationToken]::None).Result; $ms.Write($buf, 0, $r.Count) } while (-not $r.EndOfMessage)
      $o = [Text.Encoding]::UTF8.GetString($ms.ToArray()) | ConvertFrom-Json
      if ($o.id -eq $script:id) { return $o }
    }
  }
  function Invoke-Js($js) { $o = Send-Cdp 'Runtime.evaluate' @{ expression = $js; returnByValue = $true; awaitPromise = $true }; if ($o.result.exceptionDetails) { 'ERRO JS: ' + $o.result.exceptionDetails.exception.description } else { $o.result.result.value } }
  $script:geo = $null
  function Set-Geo([double]$lat, [double]$lng, [double]$acc) { $script:geo = @{ latitude = $lat; longitude = $lng; accuracy = $acc }; $o = Send-Cdp 'Emulation.setGeolocationOverride' $script:geo; if ($o.error) { Write-Host ('ERRO geo: ' + $o.error.message) } }
  $script:n = 0
  function Save-Shot($nome, [switch]$Inteira) {
    $script:n++
    $cresceu = $false
    if ($Inteira) {
      $alt = [math]::Ceiling((Invoke-Js 'Math.max(document.documentElement.scrollHeight, document.body.scrollHeight)'))
      if ($alt -gt $A) { Send-Cdp 'Emulation.setDeviceMetricsOverride' @{ width = $L; height = $alt; deviceScaleFactor = 2; mobile = $true } | Out-Null; Start-Sleep 2; $cresceu = $true }
    }
    $img = (Send-Cdp 'Page.captureScreenshot' @{ format = 'png' }).result.data
    if ($cresceu) { Send-Cdp 'Emulation.setDeviceMetricsOverride' @{ width = $L; height = $A; deviceScaleFactor = 2; mobile = $true } | Out-Null }
    $f = ('{0:00}-{1}.png' -f $script:n, $nome)
    [IO.File]::WriteAllBytes((Join-Path $Saida $f), [Convert]::FromBase64String($img))
    Write-Host "  foto: $f"
  }
  # a posição simulada só vale depois que a página abre: reaplicada a cada navegação
  function Go($path) { Send-Cdp 'Page.navigate' @{ url = "$Url$path" } | Out-Null; Start-Sleep 5; if ($script:geo) { Send-Cdp 'Emulation.setGeolocationOverride' $script:geo | Out-Null } }
  # espera a página recarregar depois de um envio (até 25 s)
  function Wait-Reload { for ($k = 0; $k -lt 25; $k++) { Start-Sleep 1; $st = Invoke-Js "document.readyState + '|' + (window.__marca ? 'velha' : 'nova')"; if ($st -eq 'complete|nova') { Start-Sleep 1; return "recarregou em $($k+1)s" } }; 'NAO recarregou em 25s' }
  function Set-Mark { Invoke-Js "window.__marca=1; 'ok'" | Out-Null }
  function Show-Page { Invoke-Js "location.pathname + location.search + ' | ' + [].map.call(document.querySelectorAll('.toast-body,.alert'),function(e){return e.innerText.replace(/\s+/g,' ').trim()}).join(' / ').slice(0,600)" }

  Send-Cdp 'Page.enable' @{} | Out-Null
  Send-Cdp 'Emulation.setDeviceMetricsOverride' @{ width = $L; height = $A; deviceScaleFactor = 2; mobile = $true } | Out-Null
  Send-Cdp 'Emulation.setTouchEmulationEnabled' @{ enabled = $true; maxTouchPoints = 5 } | Out-Null
  Send-Cdp 'Emulation.setUserAgentOverride' @{ userAgent = 'Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Mobile Safari/537.36' } | Out-Null
  $g = Send-Cdp 'Browser.grantPermissions' @{ origin = $Url; permissions = @('geolocation') }
  Write-Host ('permissao GPS: ' + $(if ($g.error) { $g.error.message } else { 'concedida' }))
  # Portaria da "Filial 2" (coordenadas fictícias em Belo Horizonte)
  Set-Geo -19.9245 -43.9352 12

  Go '/'
  $u = $Usuario | ConvertTo-Json; $s = $Senha | ConvertTo-Json
  Invoke-Js "document.getElementById('login_name').value=$u; document.getElementById('login_password').value=$s; var f=document.querySelector('form[action*=login]'); var b=f.querySelector('button[type=submit],[name=submit]'); if(b){b.click()}else{f.requestSubmit()}; 'ok'" | Out-Null
  Start-Sleep 6
  Write-Host ('login: ' + (Invoke-Js "location.protocol + ' ' + location.pathname + ' | seguro=' + window.isSecureContext + ' | ' + document.title"))

  Write-Host "1. agenda do dia $Data"
  Go "/plugins/serviceorder/front/agenda.php?date=$Data"
  Write-Host ('   ' + (Invoke-Js "document.querySelector('main, .page-body').innerText.replace(/\s+/g,' ').slice(0,300)"))
  Save-Shot 'agenda' -Inteira

  Write-Host "2. visita $Visita e aviso a caminho"
  Go "/plugins/serviceorder/front/visit.form.php?id=$Visita"
  Set-Mark
  Invoke-Js "var e=document.querySelector('[name=eta_minutes]'); if(e){e.value=20}; document.querySelector('button[name=onroute][value=mail]').click(); 'ok'" | Out-Null
  Write-Host ('   ' + (Wait-Reload))
  Write-Host ('   ' + (Show-Page))
  Save-Shot 'a-caminho'

  Write-Host '3. check-in com GPS'
  Set-Geo $script:geo.latitude $script:geo.longitude $script:geo.accuracy
  Set-Mark
  Invoke-Js "document.querySelector('button[name=checkin]').click(); 'ok'" | Out-Null
  Write-Host ('   ' + (Wait-Reload))
  Write-Host ('   ' + (Show-Page))
  Save-Shot 'check-in'

  Write-Host '4. checklist, km, servico e assinatura'
  $js = @'
(function(){
 var ok=0; document.querySelectorAll('input.btn-check[value="1"]').forEach(function(r){r.checked=true;ok++});
 var n=document.querySelector('[name$="[note]"]'); if(n){n.value='Nobreak com 92% de bateria';}
 document.getElementById('so_v_km').value='18.5'; document.getElementById('so_v_travel').value='25';
 document.getElementById('so_v_work').value='Revis\u00e3o mensal da filial: rack organizado, nobreak testado, backup do switch conferido.';
 var c=document.querySelector('[data-serviceorder-signature] canvas'); var r=c.getBoundingClientRect();
 function ev(t,x,y){c.dispatchEvent(new PointerEvent(t,{bubbles:true,pointerId:1,pointerType:'touch',clientX:r.left+x*r.width,clientY:r.top+y*r.height}));}
 ev('pointerdown',0.08,0.6); for(var i=1;i<=40;i++){var x=0.08+i*0.02; ev('pointermove',x,0.55+0.25*Math.sin(i/3));} ev('pointerup',0.88,0.6);
 document.querySelector('[name=signature_name]').value='Ana Recep\u00e7\u00e3o';
 return 'itens marcados: '+ok+' | assinatura: '+(document.querySelector('[name=_signature]').value.length)+' bytes';
})()
'@
  Write-Host ('   ' + (Invoke-Js $js))
  Set-Mark
  Invoke-Js "document.querySelector('#so-visit-form button[name=update]').click(); 'ok'" | Out-Null
  Write-Host ('   ' + (Wait-Reload))
  Write-Host ('   ' + (Show-Page))

  Write-Host '5. despesa com foto do recibo'
  $js = @'
(function(){
 var c=document.createElement('canvas');c.width=600;c.height=800;var g=c.getContext('2d');g.fillStyle='#fffdf5';g.fillRect(0,0,600,800);g.fillStyle='#222';g.font='bold 30px monospace';
 ['ESTACIONAMENTO CENTRO','RUA DOS TUPIS, 100','21/12/2026 08:52','ENTRADA 08:52','SAIDA   11:20','PERMANENCIA 2H28','VALOR: R$ 18,00','CUPOM NAO FISCAL'].forEach(function(l,i){g.fillText(l,30,70+i*60)});
 return new Promise(function(res){setTimeout(function(){res('ERRO: tempo esgotado')},8000);c.toBlob(function(b){try{
  var f=new File([b],'recibo-estacionamento.jpg',{type:'image/jpeg'});var dt=new DataTransfer();dt.items.add(f);
  document.getElementById('so_e_receipt').files=dt.files;
  document.getElementById('so_e_type').value='parking'; document.getElementById('so_e_amount').value='18.00';
  var d=document.querySelector('#so-expenses [name=note]'); if(d){d.value='Estacionamento perto da filial';}
  window.__marca=1;document.querySelector('#so-expenses button[name=add]').click(); res('enviada: '+f.size+' bytes');}catch(e){res('ERRO: '+e.message)}},'image/jpeg',0.9);});
})()
'@
  Write-Host ('   ' + (Invoke-Js $js))
  Write-Host ('   ' + (Wait-Reload))
  Write-Host ('   ' + (Show-Page))
  Invoke-Js "document.getElementById('so-expenses').scrollIntoView(); 'ok'" | Out-Null
  Start-Sleep 1
  Save-Shot 'despesa'

  Write-Host '6. check-out com GPS (saindo da filial)'
  Set-Geo -19.9251 -43.9360 25
  Go "/plugins/serviceorder/front/visit.form.php?id=$Visita"
  Set-Mark
  Invoke-Js "document.querySelector('[name=complete_order]').checked=true; document.querySelector('#so-visit-form button[name=checkout]').click(); 'ok'" | Out-Null
  Write-Host ('   ' + (Wait-Reload))
  Write-Host ('   ' + (Show-Page))
  Save-Shot 'check-out' -Inteira

  $Periodo = $Data.Substring(0, 7)
  Write-Host "7. reembolso do tecnico ($Periodo)"
  Go "/plugins/serviceorder/front/refund.php?period=$Periodo"
  Write-Host ('   ' + (Invoke-Js "document.querySelector('main, .page-body').innerText.replace(/\s+/g,' ').slice(0,700)"))
  Write-Host ('   botao pagar: ' + (Invoke-Js "!!document.querySelector('[name=pay]')") + ' | escolha de tecnico: ' + (Invoke-Js "!!document.querySelector('select[name=users_id]')"))
  Save-Shot 'reembolso' -Inteira

  Write-Host '8. tentar ver o reembolso de outro tecnico (users_id=2)'
  Go "/plugins/serviceorder/front/refund.php?period=$Periodo&users_id=2"
  Write-Host ('   ' + (Invoke-Js "document.querySelector('main, .page-body').innerText.replace(/\s+/g,' ').slice(0,300)"))

  Write-Host '9. tentar marcar como pago (POST direto)'
  $js = @'
(function(){var t=document.querySelector('meta[property="glpi:csrf_token"]').content;var f=new FormData();f.append('_glpi_csrf_token',t);f.append('pay','1');f.append('users_id','7');f.append('period','__PERIODO__');
var x=new XMLHttpRequest();x.open('POST','/plugins/serviceorder/front/refund.php',false);x.send(f);return x.status+' '+x.responseURL.replace(location.origin,'');})()
'@
  Write-Host ('   ' + (Invoke-Js $js.Replace('__PERIODO__', $Periodo)))
} finally {
  Stop-Process -Id $p.Id -Force -ErrorAction SilentlyContinue
  Start-Sleep 1; Remove-Item -Recurse -Force $prof -ErrorAction SilentlyContinue
}
