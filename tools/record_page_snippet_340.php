// Sheerr Weather record page: https://sheerrweather.ca/record/ (admins only). Teleprompter + phone camera, sends the clip in pieces
// to a private folder outside the public website. Scripts: option sw_rec_scripts (admin POST sw-rec/v1/scripts).
if (!defined('SW_REC_MAX')) define('SW_REC_MAX', 1500 * 1048576);

if (!function_exists('sw_rec_dir')) {
function sw_rec_dir() {                       // private: one level above the website folder, else a denied folder in uploads
  static $d = null; if ($d) return $d;
  $a = dirname(rtrim(ABSPATH, '/')) . '/sw-recordings';
  if (is_dir($a) || @mkdir($a, 0700)) { if (is_writable($a)) return $d = $a; }
  $b = WP_CONTENT_DIR . '/sw-recordings';
  if (!is_dir($b)) wp_mkdir_p($b);
  if (!file_exists("$b/.htaccess")) file_put_contents("$b/.htaccess", "Require all denied\nDeny from all\n");
  return $d = $b;
}
function sw_rec_meta($id) {
  if (!is_string($id) || !preg_match('/^[a-f0-9]{24}$/', $id)) return null;
  $m = @json_decode((string) @file_get_contents(sw_rec_dir() . "/$id.json"), true);
  return is_array($m) ? $m : null;
}
function sw_rec_path($m) { return sw_rec_dir() . '/' . $m['id'] . '.' . $m['ext']; }
function sw_rec_save($m) { return file_put_contents(sw_rec_dir() . '/' . $m['id'] . '.json', wp_json_encode($m), LOCK_EX); }
function sw_rec_err($s, $c = 400) { return new WP_Error('sw_rec', $s, array('status' => $c)); }
}

add_action('rest_api_init', function () {
  $adm = function () { return current_user_can('manage_options'); };
  $r = function ($path, $method, $cb) use ($adm) { register_rest_route('sw-rec/v1', $path, array('methods' => $method, 'permission_callback' => $adm, 'callback' => $cb)); };
  $r('/scripts', 'GET', function () { return array('scripts' => get_option('sw_rec_scripts', array())); });
  $r('/scripts', 'POST', function ($q) {
    $o = array();
    foreach ((array) $q->get_param('scripts') as $s) {
      $l = array();
      foreach ((array) ($s['lines'] ?? array()) as $x) $l[] = array('label' => sanitize_text_field($x['label'] ?? ''), 'sec' => max(1, min(120, (float) ($x['sec'] ?? 6))), 'text' => sanitize_textarea_field($x['text'] ?? ''));
      if ($l) $o[] = array('id' => sanitize_key($s['id'] ?? uniqid()), 'title' => sanitize_text_field($s['title'] ?? 'Script'), 'lines' => $l);
    }
    update_option('sw_rec_scripts', $o, false); return array('ok' => true, 'count' => count($o));
  });
  $r('/status', 'GET', function () {
    $d = sw_rec_dir();
    return array('private' => strpos($d, rtrim(ABSPATH, '/') . '/') !== 0, 'writable' => is_writable($d), 'post_max' => ini_get('post_max_size'), 'memory' => ini_get('memory_limit'), 'user' => get_current_user_id());
  });
  $r('/start', 'POST', function ($q) {
    $ext = $q->get_param('ext'); $size = (int) $q->get_param('size');
    if (!in_array($ext, array('mp4', 'webm', 'mov'), true)) return sw_rec_err('Unknown video type');
    if ($size < 0 || $size > SW_REC_MAX) return sw_rec_err('That clip is too big (1.5 GB is the limit).', 413);
    $m = array('id' => bin2hex(random_bytes(12)), 'ext' => $ext, 'size' => $size, 'mime' => sanitize_text_field((string) $q->get_param('mime')), 'script' => sanitize_text_field((string) $q->get_param('script')),
      'info' => json_decode(wp_json_encode($q->get_param('info')), true), 'created' => time(), 'done' => false);
    if (strlen((string) wp_json_encode($m)) > 60000) return sw_rec_err('Too much information');
    if (!sw_rec_save($m) || !touch(sw_rec_path($m))) return sw_rec_err('Could not save on the website', 500);
    return array('id' => $m['id']);
  });
  $r('/chunk', 'POST', function ($q) {
    $m = sw_rec_meta($q->get_param('id')); if (!$m || $m['done']) return sw_rec_err('Recording not found', 404);
    $b = $q->get_body(); $o = (int) $q->get_param('offset'); $f = sw_rec_path($m); clearstatcache(); $have = (int) filesize($f);
    if ($o < 0 || $o > $have) return new WP_REST_Response(array('have' => $have), 409);
    if ($b === '' || strlen($b) !== (int) $q->get_param('len') || $o + strlen($b) > ($m['size'] ?: SW_REC_MAX)) return sw_rec_err('Bad piece');
    $h = fopen($f, 'c+b'); if (!$h) return sw_rec_err('Could not save', 500);
    flock($h, LOCK_EX); fseek($h, $o); $w = fwrite($h, $b); fflush($h); flock($h, LOCK_UN); fclose($h); clearstatcache();
    if ($w !== strlen($b)) return sw_rec_err('Could not save (is the website disk full?)', 507);
    return array('have' => (int) filesize($f));
  });
  $r('/finish', 'POST', function ($q) {
    $m = sw_rec_meta($q->get_param('id')); if (!$m) return sw_rec_err('Recording not found', 404);
    clearstatcache(); $n = (int) filesize(sw_rec_path($m));
    if ($m['size'] === 0) $m['size'] = (int) $q->get_param('size');   // sent while recording: size is known only now
    $i = $q->get_param('info'); if (is_array($i) && strlen((string) wp_json_encode($i)) < 60000) $m['info'] = $i;
    if ($n !== $m['size']) return new WP_REST_Response(array('have' => $n), 409);
    $m['done'] = true; $m['finished'] = time(); sw_rec_save($m); return array('ok' => true, 'size' => $n);
  });
  $r('/info', 'POST', function ($q) {   // keep the line marks safe while recording
    $m = sw_rec_meta($q->get_param('id')); $i = $q->get_param('info');
    if (!$m || $m['done'] || !is_array($i) || strlen((string) wp_json_encode($i)) > 60000) return sw_rec_err('Recording not found', 404);
    $m['info'] = $i; sw_rec_save($m); return array('ok' => true);
  });
  $r('/list', 'GET', function () {
    $o = array(); foreach ((array) glob(sw_rec_dir() . '/*.json') as $f) { $m = json_decode((string) file_get_contents($f), true); if ($m) { $m['have'] = (int) @filesize(sw_rec_path($m)); $o[] = $m; } }
    usort($o, function ($a, $b) { return $b['created'] <=> $a['created']; }); return $o;
  });
  $r('/file', 'GET', function ($q) {
    $m = sw_rec_meta($q->get_param('id')); if (!$m) return sw_rec_err('Recording not found', 404);
    $f = sw_rec_path($m); $o = max(0, (int) $q->get_param('offset')); $n = min(16 * 1048576, max(1, (int) ($q->get_param('len') ?: 8388608)));
    while (ob_get_level()) ob_end_clean();
    do_action('litespeed_control_set_nocache', 'sw-rec'); nocache_headers(); header('Content-Type: application/octet-stream'); header('X-Content-Type-Options: nosniff');
    echo (string) file_get_contents($f, false, null, $o, $n); exit;
  });
  $r('/delete', 'POST', function ($q) {
    $m = sw_rec_meta($q->get_param('id')); if (!$m) return sw_rec_err('Recording not found', 404);
    @unlink(sw_rec_path($m)); return array('ok' => @unlink(sw_rec_dir() . '/' . $m['id'] . '.json'));
  });
  $r('/page', 'GET', function () { return array('html' => sw_rec_html()); });
});
add_filter('rest_post_dispatch', function ($res, $srv, $q) {
  if (strpos($q->get_route(), '/sw-rec/') === 0) { do_action('litespeed_control_set_nocache', 'sw-rec'); if ($res instanceof WP_REST_Response) $res->header('Cache-Control', 'no-store'); }
  return $res;
}, 10, 3);

add_action('template_redirect', function () {
  if (trim((string) parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH), '/') !== 'record') return;
  if (!defined('DONOTCACHEPAGE')) define('DONOTCACHEPAGE', true);
  do_action('litespeed_control_set_nocache', 'sw-rec'); nocache_headers(); header('X-LiteSpeed-Cache-Control: no-cache'); header('X-Robots-Tag: noindex, nofollow');
  if (!current_user_can('manage_options')) { wp_safe_redirect(wp_login_url(home_url('/record/'))); exit; }
  status_header(200); header('Content-Type: text/html; charset=utf-8'); header('X-Frame-Options: DENY');
  echo sw_rec_html(); exit;
}, 1);

if (!function_exists('sw_rec_html')) { function sw_rec_html() {
  $cfg = wp_json_encode(array('api' => esc_url_raw(rest_url('sw-rec/v1/')), 'nonce' => wp_create_nonce('wp_rest'), 'scripts' => array_values((array) get_option('sw_rec_scripts', array()))), JSON_HEX_TAG | JSON_HEX_AMP);
  return str_replace('/*CFG*/null', $cfg, <<<'HTML'
<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover"><meta name="robots" content="noindex,nofollow"><title>Record · Sheerr Weather</title>
<style>
*{box-sizing:border-box}html,body{margin:0;height:100%;background:#07141f;color:#fff;font:17px/1.45 -apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif}
button,select{font:inherit}[hidden]{display:none!important}
.b{display:block;width:100%;padding:16px;border:0;border-radius:14px;background:#1c8cc4;color:#fff;font-weight:700;font-size:18px;margin:12px 0;text-align:center}
.b.red{background:#d62f2f}.b.alt{background:#1d3444}.b:disabled{opacity:.5}
#setup,#review{max-width:560px;margin:0 auto;padding:24px 18px calc(30px + env(safe-area-inset-bottom))}
h1{font-size:26px;margin:0 0 6px}.m{color:#a9bccb;margin:0 0 14px}select{width:100%;padding:12px;border-radius:10px;background:#12283a;color:#fff;border:1px solid #2d4a5e}
.ln{background:#0f2434;border-radius:12px;padding:10px 14px;margin:8px 0}.ln small{color:#fac83c;font-weight:700;letter-spacing:.04em}.ln div{outline:none;margin-top:2px}.ln div:focus{background:#17344a}
.seg{display:flex;gap:8px;margin:12px 0}.seg button{flex:1;padding:12px 6px;border-radius:12px;border:2px solid #2d4a5e;background:none;color:#fff;font-weight:600}.seg .on{border-color:#1c8cc4;background:#123a52}
#cam{position:fixed;inset:0;background:#000;overflow:hidden}#v{position:absolute;inset:0;width:100%;height:100%;object-fit:cover;transform:scaleX(-1)}
#top{position:absolute;left:0;right:0;top:0;padding:calc(10px + env(safe-area-inset-top)) 18px 46px;background:linear-gradient(rgba(0,0,0,.86) 75%,transparent);text-align:center}
#lab{color:#fac83c;font-weight:800;font-size:14px;letter-spacing:.05em}#bar{height:5px;border-radius:3px;background:#ffffff40;margin:8px 0 10px}#bar i{display:block;height:100%;width:0;border-radius:3px;background:#fac83c}
#txt{font-weight:700;font-size:clamp(24px,7.2vw,40px);line-height:1.22}#nx{color:#b7c4cf;font-size:15px;margin-top:10px}
#cd{position:absolute;inset:0;display:grid;place-items:center;font-size:44vw;font-weight:800;text-shadow:0 4px 30px #000}
#bot{position:absolute;left:0;right:0;bottom:0;padding:40px 16px calc(18px + env(safe-area-inset-bottom));background:linear-gradient(transparent,rgba(0,0,0,.75) 45%);display:flex;gap:10px}
#bot button{flex:1;margin:0;padding:17px 6px;font-size:17px}#clk{position:absolute;left:0;right:0;bottom:calc(98px + env(safe-area-inset-bottom));text-align:center;font-weight:700;text-shadow:0 1px 4px #000}#clk.r::before{content:"● ";color:#ff4b4b}
#pv{width:100%;max-height:60vh;background:#000;border-radius:14px}#pg{height:12px;border-radius:6px;background:#1d3444;overflow:hidden;margin:14px 0}#pg i{display:block;height:100%;width:0;background:#35c26b}
#msg{min-height:26px;font-weight:600}.err{color:#ff9c8f}.ok{color:#6fe39a}
@media(orientation:landscape){#txt{font-size:26px}}
</style></head><body>
<div id="setup"><h1>Record your part</h1><p class="m">Your script shows at the top, right by the camera. Hold the phone upright. Your clip sends by itself while you record.</p>
<select id="sel" aria-label="Script" hidden></select><div class="seg" role="group" aria-label="How the script moves"><button id="mT" class="on">Script moves by itself</button><button id="mP">I tap for each line</button></div>
<button class="b red" id="go">Open the camera</button><button class="b" id="resc" hidden></button><div id="lines"></div><p class="m">Tap any line to change the words.</p>
<button class="b alt" id="pick">Send a video already on my phone</button><input type="file" id="file" accept="video/*" hidden><div id="m0" class="err" role="alert"></div></div>
<div id="cam" hidden><video id="v" autoplay muted playsinline></video><div id="top"><div id="lab"></div><div id="bar"><i></i></div><div id="txt"></div><div id="nx"></div></div><div id="cd" hidden></div><div id="clk"></div>
<div id="bot"><button class="b alt" id="back">Back</button><button class="b red" id="rec">Record</button><button class="b alt" id="redo" hidden>Redo this line</button><button class="b" id="next" hidden>Next line</button><button class="b red" id="stop" hidden>Stop</button></div></div>
<div id="review" hidden><h1 id="rh">How does it look?</h1><video id="pv" controls playsinline></video><p class="m" id="rm"></p><button class="b" id="send" hidden>Send it to Claude</button><div id="pg" hidden><i></i></div><div id="msg" role="status"></div><button class="b alt" id="keep">Save a copy on this phone</button><button class="b alt" id="again">Record again</button></div>
<script>
(function(){
var job=null,C=/*CFG*/null,$=function(i){return document.getElementById(i)},S=C.scripts,cur=0,timed=true,stream=null,mr=null,parts=[],marks=[],line=0,t0=0,l0=0,raf=0,blob=null,url=null,name='',sent=false,busy=false,wake=null,info={},cdT=0;
var show=function(a){['setup','cam','review'].forEach(function(x){$(x).hidden=x!==a})};
function L(){return S[cur]?S[cur].lines:[]}
function draw(){var b=$('lines');b.textContent='';L().forEach(function(l){var d=document.createElement('div');d.className='ln';var s=document.createElement('small');s.textContent=l.label+' · '+l.sec+' s';var t=document.createElement('div');t.contentEditable='true';t.spellcheck=true;t.setAttribute('role','textbox');t.setAttribute('aria-label',l.label);t.textContent=l.text;t.oninput=function(){l.text=t.textContent};d.append(s,t);b.append(d)})}
if(S.length>1){S.forEach(function(s,i){var o=document.createElement('option');o.value=i;o.textContent=s.title;$('sel').append(o)});$('sel').hidden=false;$('sel').onchange=function(){cur=+this.value;draw()}}
draw();
$('mT').onclick=function(){timed=true;$('mT').className='on';$('mP').className=''};$('mP').onclick=function(){timed=false;$('mP').className='on';$('mT').className=''};
function put(i){line=i;var a=L(),l=a[i];$('lab').textContent=l?l.label:'';$('txt').textContent=l?l.text:'Say your piece, then tap Stop.';$('nx').textContent=a[i+1]?'Next: '+a[i+1].text:(l?'Last line':'');$('bar').firstChild.style.width='0'}
function stopCam(){if(stream)stream.getTracks().forEach(function(t){t.stop()});stream=null;$('v').srcObject=null}
async function open(){
 $('m0').textContent='';
 if(!navigator.mediaDevices||!window.MediaRecorder){$('m0').textContent='This browser can’t record here. Film with your camera app, then use “Send a video already on my phone”.';return}
 $('go').disabled=true;
 try{stream=await navigator.mediaDevices.getUserMedia({video:{facingMode:'user',width:{ideal:1920},height:{ideal:1080},frameRate:{ideal:60}},audio:{echoCancellation:false,noiseSuppression:false,autoGainControl:true}})}
 catch(e){$('m0').textContent=e.name==='NotAllowedError'?'The camera or microphone is blocked. Allow both for sheerrweather.ca in your browser settings, then try again.':'The camera didn’t open ('+e.name+'). Close other apps using it and try again.';$('go').disabled=false;return}
 var tk=stream.getVideoTracks()[0],g=tk.getSettings(),big=function(z){return Math.max(z.width||0,z.height||0)};
 if((g.frameRate||0)<50){var b0=big(g);try{await tk.applyConstraints({width:{ideal:1920},height:{ideal:1080},frameRate:{min:50,ideal:60}});if(big(tk.getSettings())<b0)await tk.applyConstraints({width:{ideal:1920},height:{ideal:1080},frameRate:{ideal:30}})}catch(e){}g=tk.getSettings()}
 $('go').disabled=false;$('v').srcObject=stream;put(0);ui(false);$('clk').textContent=Math.min(g.width||0,g.height||0)+'p · '+Math.round(g.frameRate||0)+' frames a second';show('cam')}
function ui(r){$('back').hidden=r;$('rec').hidden=r;$('stop').hidden=!r;$('redo').hidden=!r||!L().length;$('next').hidden=!r||timed||!L().length;$('clk').className=r?'r':'';if(!r)$('clk').textContent=''}
var now=function(){return (performance.now()-t0)/1000};
function mark(k){marks.push({line:line,t:+now().toFixed(2),what:k});if(job&&job.id)post('info',{id:job.id,info:full()}).catch(function(){})}
function tick(){var s=now(),a=L(),l=a[line];$('clk').textContent=Math.floor(s/60)+':'+('0'+Math.floor(s%60)).slice(-2);
 if(l){var u=(performance.now()-l0)/1000;$('bar').firstChild.style.width=(timed?Math.min(100,u/l.sec*100):line/a.length*100)+'%';if(timed&&u>=l.sec){if(line<a.length-1)go(line+1);else if(u>l.sec+1.5){stop();return}}}
 raf=requestAnimationFrame(tick)}
function go(i){put(i);l0=performance.now();mark('line')}
function start(){
 var n=3;$('rec').disabled=true;$('back').hidden=true;$('cd').hidden=false;$('cd').textContent=n;
 try{if(navigator.wakeLock)navigator.wakeLock.request('screen').then(function(w){wake=w},function(){})}catch(e){}
 cdT=setInterval(function(){n--;if(n){$('cd').textContent=n;return}clearInterval(cdT);$('cd').hidden=true;$('rec').disabled=false;begin()},1000)}
function begin(){
 var ts=['video/mp4;codecs=avc1.640028,mp4a.40.2','video/mp4;codecs=avc1,mp4a.40.2','video/mp4','video/webm;codecs=vp9,opus','video/webm'],mt=ts.find(function(t){return MediaRecorder.isTypeSupported(t)})||'';
 marks=[];
 try{mr=new MediaRecorder(stream,Object.assign({videoBitsPerSecond:(stream.getVideoTracks()[0].getSettings().frameRate||30)>45?20e6:14e6,audioBitsPerSecond:192e3},mt?{mimeType:mt}:{}))}catch(e){mr=new MediaRecorder(stream)}
 var ty0=(mr.mimeType||mt||'video/mp4').split(';')[0],j=job=mkJob(/webm/.test(ty0)?'webm':'mp4',ty0);mr.ondataavailable=function(e){if(e.data&&e.data.size)add(j,e.data)};mr.onstop=done;mr.onerror=function(){stop()};
 var st=stream.getVideoTracks()[0].getSettings();info={camera:[st.width,st.height,st.frameRate],mode:timed?'timed':'tap'};
 t0=performance.now();mr.start(1000);pump(j);ui(true);if(L().length)go(0);tick()}
function stop(){cancelAnimationFrame(raf);if(mr&&mr.state!=='inactive')mr.stop();}
function done(){info.seconds=+now().toFixed(1);stopCam();if(!job||!job.parts.length){show('setup');$('m0').textContent='Nothing was recorded. Please try again.';return}job.info=full();job.fin=true;keepMeta(job);review(new Blob(job.parts,{type:job.mime}),job.ext);$('send').hidden=true;ui2(job)}
function review(b,ext){blob=b;name='record-'+new Date().toISOString().slice(0,16).replace(/[:T]/g,'-')+'.'+ext;if(url)URL.revokeObjectURL(url);url=URL.createObjectURL(b);$('pv').src=url;$('rh').textContent='How does it look?';$('rm').textContent=(b.size/1048576).toFixed(0)+' MB'+(info.seconds?' · '+Math.round(info.seconds)+' seconds':'');$('msg').textContent='';$('msg').className='';$('pg').hidden=true;$('send').disabled=false;$('send').textContent='Send it to Claude';show('review')}
$('go').onclick=open;$('rec').onclick=start;$('stop').onclick=stop;$('back').onclick=function(){stopCam();show('setup')};
$('redo').onclick=function(){mark('redo');go(line)};$('next').onclick=function(){if(line<L().length-1)go(line+1);else stop()};
$('again').onclick=function(){$('pv').pause();$('pv').removeAttribute('src');blob=null;job=null;show('setup');open()};
$('keep').onclick=async function(){var f=new File([blob],name,{type:blob.type});if(navigator.canShare&&navigator.canShare({files:[f]})){try{await navigator.share({files:[f]});return}catch(e){if(e.name==='AbortError')return}}var a=document.createElement('a');a.href=url;a.download=name;document.body.append(a);a.click();a.remove()};
$('pick').onclick=function(){$('file').click()};$('file').onchange=function(){var f=this.files[0];this.value='';if(!f)return;info={mode:'file',name:f.name};marks=[];job=null;var e=(f.name.split('.').pop()||'').toLowerCase();review(f,e==='mov'||f.type==='video/quicktime'?'mov':e==='webm'?'webm':'mp4');$('send').hidden=false};
var zz=function(ms){return new Promise(function(r){setTimeout(r,ms)})};
// ---- sending: starts while recording, never gives up on a bad connection, survives a closed page
var post=async function(p,body,raw){var ac=new AbortController(),to=setTimeout(function(){ac.abort()},raw?60000:20000);
 try{return await fetch(C.api+p,{method:'POST',credentials:'same-origin',cache:'no-store',signal:ac.signal,headers:{'X-WP-Nonce':C.nonce,'Content-Type':raw?'application/octet-stream':'application/json'},body:raw?body:JSON.stringify(body||{})})}finally{clearTimeout(to)}};
async function call(p,body,raw,j){
 for(var k=0;;k++){var r=null;
  try{r=await post(p,body,raw)}catch(e){}
  if(r&&(r.ok||r.status===409)){j.slow=false;return {s:r.status,d:await r.json()}}
  if(r&&(r.status===401||r.status===403))throw new Error('You’ve been logged out. Your clip is safe on this phone: open this page again, log in, and tap “Finish sending your last clip”.');
  if(r&&r.status!==429&&r.status<500){var q={};try{q=await r.json()}catch(e){}throw new Error(q.message||'The website refused the clip ('+r.status+').')}
  j.slow=true;ui2(j);var w=r&&r.status===429?20000:Math.min(8000,1500*(k+1));await Promise.race([zz(w),new Promise(function(z){wakeUp=z})])}}
var wakeUp=function(){};['online','focus'].forEach(function(n){window.addEventListener(n,function(){wakeUp()})});
function full(){return Object.assign({marks:marks.slice(),lines:L(),script:S[cur]?S[cur].id:'',ua:navigator.userAgent.slice(0,200)},info)}
function mkJob(ext,mime){return {key:'c'+Date.now(),ext:ext,mime:mime,parts:[],total:0,o:0,id:null,fin:false,ok:false,info:full(),n:0}}
function add(j,b){j.parts.push(b);j.total+=b.size;keepPart(j,j.n++,b)}
async function pump(j){
 if(j.run)return;j.run=true;j.err='';hold();
 try{
  if(!j.id){var r=await call('start',{ext:j.ext,size:0,mime:j.mime,script:j.info.script||'',info:j.info},false,j);j.id=r.d.id;keepMeta(j)}
  for(;;){
   var av=j.total-j.o;
   if(av>=2097152||j.fin&&av>0){var e=Math.min(j.total,j.o+4194304),q=await call('chunk?id='+j.id+'&offset='+j.o+'&len='+(e-j.o),new Blob(j.parts).slice(j.o,e),true,j);j.o=q.s===409?q.d.have:e;ui2(j)}
   else if(j.fin){var f=await call('finish',{id:j.id,size:j.total,info:j.info},false,j);if(f.s===409){if(f.d.have>j.total)throw new Error('The clip didn’t arrive properly. Save a copy on this phone and send that.');j.o=f.d.have;continue}break}
   else await zz(400)}
  j.ok=true;forget(j.key)}
 catch(x){j.err=x.message}
 j.run=false;ui2(j);if(j.ok||j.err)drop()}
function ui2(j){
 if(j!==job||$('review').hidden)return;
 var p=j.total?Math.min(100,Math.floor(j.o/j.total*100)):0;$('pg').hidden=false;$('pg').firstChild.style.width=p+'%';$('msg').className=j.ok?'ok':j.err?'err':'';
 $('send').hidden=!j.err;$('send').disabled=false;if(j.err)$('send').textContent='Try sending again';
 if(j.ok){$('rh').textContent='Sent';$('msg').textContent='Got it! Now tell Claude “I sent my clip” in the chat.'}
 else $('msg').textContent=j.err||(j.slow?'Weak connection, still trying… '+p+'%. Your clip is safe on this phone.':'Sending by itself… '+p+'%. Please stay on this page.')}
async function hold(){try{if(navigator.wakeLock&&!wake){wake=await navigator.wakeLock.request('screen');wake.addEventListener('release',function(){wake=null})}}catch(e){}}
function drop(){if(wake&&!(mr&&mr.state==='recording')){wake.release().catch(function(){});wake=null}}
document.addEventListener('visibilitychange',function(){if(!document.hidden&&job&&job.run){wakeUp();hold()}});
$('send').onclick=function(){if(!job){var j=job=mkJob(name.split('.').pop(),blob.type||'video/mp4');j.parts=[blob];j.total=blob.size;j.fin=true}job.info=job.info||full();pump(job);ui2(job)};
window.addEventListener('beforeunload',function(e){if(job&&!job.ok){e.preventDefault();e.returnValue=''}});
document.addEventListener('visibilitychange',function(){if(document.hidden&&mr&&mr.state==='recording')stop()});
// safety copy on the phone (IndexedDB)
var dbp=new Promise(function(ok){try{var q=indexedDB.open('sw-rec',1);q.onupgradeneeded=function(){q.result.createObjectStore('p');q.result.createObjectStore('m')};q.onsuccess=function(){ok(q.result)};q.onerror=function(){ok(null)}}catch(e){ok(null)}});
async function tx(st,md,fn){var d=await dbp;if(!d)return null;return new Promise(function(ok){try{var t=d.transaction(st,md),q=fn(t.objectStore(st));t.oncomplete=function(){ok(q&&q.result)};t.onerror=t.onabort=function(){ok(null)}}catch(e){ok(null)}})}
var pad=function(n){return ('00000'+n).slice(-6)};
async function keepPart(j,n,b){var a=await b.arrayBuffer();if(!j.ok)await tx('p','readwrite',function(s){return s.put(a,j.key+'/'+pad(n))});if(n%5===0)keepMeta(j);if(j.ok)forget(j.key)}
function keepMeta(j){if(!j.ok)tx('m','readwrite',function(s){return s.put({key:j.key,ext:j.ext,mime:j.mime,id:j.id,info:marks.length&&j===job?full():j.info,at:Date.now()},j.key)})}
function forget(k){tx('p','readwrite',function(s){return s.delete(IDBKeyRange.bound(k+'/',k+'/~'))});tx('m','readwrite',function(s){return s.delete(k)})}
(async function(){var ms=await tx('m','readonly',function(s){return s.getAll()});if(!ms||!ms.length)return;
 ms.sort(function(a,b){return a.at-b.at});ms.forEach(function(m){if(Date.now()-m.at>5*864e5)forget(m.key)});var m=ms.pop();if(Date.now()-m.at>5*864e5)return;
 var ps=await tx('p','readonly',function(s){return s.getAll(IDBKeyRange.bound(m.key+'/',m.key+'/~'))});if(!ps||!ps.length)return;
 var b=new Blob(ps,{type:m.mime});$('resc').textContent='Finish sending your last clip ('+(b.size/1048576).toFixed(0)+' MB)';$('resc').hidden=false;
 $('resc').onclick=async function(){info=m.info||{};var j=job={key:m.key,ext:m.ext,mime:m.mime,parts:[b],total:b.size,o:0,id:m.id,fin:true,ok:false,info:m.info||{},n:0};review(b,m.ext);
  $('resc').hidden=true;if(j.id){try{var r=await call('chunk?id='+j.id+'&offset=99999999999&len=0',new Blob([]),true,j);if(r.s===409&&r.d.have<=j.total)j.o=r.d.have;else j.id=null}catch(e){j.id=null}}pump(j);ui2(j)}})();
})();
</script></body></html>
HTML
  );
} }
