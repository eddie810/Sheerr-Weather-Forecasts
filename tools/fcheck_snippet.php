/* Forecast Check (Eddie, Dec 23, 2026): how TWC, HRDPS, RDPS and GDPS forecasts did against ECCC station readings.
   Data comes from tools/fcheck.py (scheduled job in the background session), never from visitors.
   Admin REST: POST /wp-json/sw-fcheck/v1/put {kind: fc|obs, date, places, sources|obs, meta?}
               GET  /wp-json/sw-fcheck/v1/data?from=YYYY-MM-DD&to=YYYY-MM-DD
               GET  /wp-json/sw-fcheck/v1/places   (forecast points = station positions)
   Storage: one option per month and kind, sw_fcheck_fc_YYYYMM / sw_fcheck_obs_YYYYMM (not autoloaded); places list +
   names in sw_fcheck_meta. Page: Sheerr Stats -> Forecast Check (scores worked out in the browser). */

function sw_fck_month_opt( $kind, $date ) { return 'sw_fcheck_' . ( $kind === 'obs' ? 'obs' : 'fc' ) . '_' . str_replace( '-', '', substr( $date, 0, 7 ) ); }

add_action( 'rest_api_init', function () {
	$admin = function () { return current_user_can( 'manage_options' ); };
	register_rest_route( 'sw-fcheck/v1', '/put', array( 'methods' => 'POST', 'permission_callback' => $admin, 'callback' => function ( $req ) {
		$b = $req->get_json_params();
		$kind = ( $b['kind'] ?? '' ) === 'obs' ? 'obs' : 'fc';
		$date = (string) ( $b['date'] ?? '' );
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) return new WP_Error( 'bad_date', 'date must be YYYY-MM-DD', array( 'status' => 400 ) );
		$places = array_values( array_map( 'sanitize_key', (array) ( $b['places'] ?? array() ) ) );
		$meta = get_option( 'sw_fcheck_meta', array() );
		if ( $places ) $meta['places'] = $places;
		if ( ! empty( $b['meta'] ) && is_array( $b['meta'] ) ) {
			foreach ( $b['meta'] as $k => $m ) $meta['names'][ sanitize_key( $k ) ] = array( 'name' => sanitize_text_field( $m['name'] ?? $k ), 'region' => sanitize_text_field( $m['region'] ?? '' ) );
		}
		$opt = sw_fck_month_opt( $kind, $date );
		$all = get_option( $opt, array() ); if ( ! is_array( $all ) ) $all = array();
		if ( $kind === 'obs' ) {
			$all[ $date ] = array( 'places' => $places, 'obs' => $b['obs'] ?? array(), 't' => time() );
			// forecast points: the reporting station's position
			foreach ( (array) ( $b['obs'] ?? array() ) as $k => $o ) if ( ! empty( $o['pos'] ) ) $meta['pos'][ sanitize_key( $k ) ] = array( (float) $o['pos'][0], (float) $o['pos'][1] );
		} else {
			$cur = $all[ $date ] ?? array( 'places' => $places, 'src' => array() );
			foreach ( (array) ( $b['sources'] ?? array() ) as $s => $v ) $cur['src'][ sanitize_key( $s ) ] = $v;   // one source at a time is fine
			$cur['places'] = $places ?: ( $cur['places'] ?? array() ); $cur['t'] = time();
			$all[ $date ] = $cur;
		}
		ksort( $all );
		update_option( $opt, $all, false );
		update_option( 'sw_fcheck_meta', $meta, false );
		return array( 'ok' => true, 'kind' => $kind, 'date' => $date, 'option' => $opt, 'days_in_month' => count( $all ) );
	} ) );
	register_rest_route( 'sw-fcheck/v1', '/places', array( 'methods' => 'GET', 'permission_callback' => $admin, 'callback' => function () {
		return get_option( 'sw_fcheck_meta', array() );
	} ) );
	register_rest_route( 'sw-fcheck/v1', '/data', array( 'methods' => 'GET', 'permission_callback' => $admin, 'callback' => function ( $req ) {
		$to = preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $req->get_param( 'to' ) ) ? $req->get_param( 'to' ) : wp_date( 'Y-m-d' );
		$from = preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $req->get_param( 'from' ) ) ? $req->get_param( 'from' ) : wp_date( 'Y-m-d', strtotime( $to . ' -30 days' ) );
		$out = array( 'meta' => get_option( 'sw_fcheck_meta', array() ), 'fc' => array(), 'obs' => array(), 'from' => $from, 'to' => $to );
		$m = new DateTime( substr( $from, 0, 7 ) . '-01' ); $end = new DateTime( substr( $to, 0, 7 ) . '-01' ); $end->modify( '+1 month' );   // forecasts issued up to 2 days before `from` still count
		$m->modify( '-1 month' );
		for ( ; $m < $end; $m->modify( '+1 month' ) ) {
			foreach ( array( 'fc', 'obs' ) as $k ) {
				foreach ( (array) get_option( 'sw_fcheck_' . $k . '_' . $m->format( 'Ym' ), array() ) as $d => $v ) {
					$lo = $k === 'fc' ? wp_date( 'Y-m-d', strtotime( $from . ' -2 days' ) ) : $from;
					if ( $d >= $lo && $d <= $to ) $out[ $k ][ $d ] = $v;
				}
			}
		}
		$r = rest_ensure_response( $out ); $r->header( 'Cache-Control', 'no-store' ); return $r;
	} ) );
} );

add_action( 'admin_menu', function () {
	add_submenu_page( 'sheerr-stats', 'Forecast Check', 'Forecast Check', 'manage_options', 'sw-forecast-check', 'sw_fck_page' );
}, 20 );

function sw_fck_page() {
	$nonce = wp_create_nonce( 'wp_rest' );
	?>
<div class="wrap" id="swfck">
<h1>Forecast Check</h1>
<p class="swf-lead">How each forecast source did against what Environment Canada's stations measured. <b>Average miss</b> = how far off it was on a typical day. <b>Leans</b> = whether it tends to run too high (+) or too low (−). Green = the best source for that column.</p>
<div class="swf-bar">
 <label>From <input type="date" id="swf-from"></label>
 <label>To <input type="date" id="swf-to"></label>
 <span class="swf-q"><button data-d="1">Yesterday</button><button data-d="7">7 days</button><button data-d="30" class="on">30 days</button><button data-d="90">90 days</button></span>
 <span class="swf-l">Forecast made: <button data-l="0" class="on">the evening before</button><button data-l="1">1 day earlier</button><button data-l="2">2 days earlier</button></span>
 <label>Area <select id="swf-reg"><option value="">All of NL</option></select></label>
</div>
<div id="swf-note" class="swf-note"></div>
<h2>Scoreboard</h2>
<div id="swf-score"></div>
<h2>By place <select id="swf-var"></select></h2>
<div id="swf-place"></div>
<h2>Day by day: actual vs forecast <select id="swf-day"></select> <select id="swf-dvar"></select></h2>
<div id="swf-days"></div>
<p class="swf-foot">Forecasts: TWC (fetched each morning), HRDPS 2.5 km (to 48 h, so only "the evening before"), RDPS 10 km and GDPS 15 km (the 00Z runs, 8:30 PM NST the evening before). Days are NL calendar days. Readings: ECCC SWOB hourly reports, airport gusts also from METARs. Snow is rough: it's the rise in each station's snow-depth sensor (settling, melting and drifting make it run low), compared with the model's snow at 10:1. Precipitation is scored only on days when something fell or was forecast (1 mm+); gust "windy days" are days with 70 km/h+ measured.</p>
</div>
<style>
#swfck .swf-lead{max-width:900px;font-size:14px}
#swfck .swf-bar{display:flex;flex-wrap:wrap;gap:10px 18px;align-items:center;background:#fff;border:1px solid #dcdcde;padding:10px 12px;border-radius:6px}
#swfck .swf-bar button{border:1px solid #c3c4c7;background:#f6f7f7;padding:3px 9px;cursor:pointer;margin-left:-1px}
#swfck .swf-bar button.on{background:#2271b1;color:#fff;border-color:#2271b1}
#swfck table{border-collapse:collapse;background:#fff;margin:6px 0 4px;font-size:13px}
#swfck th,#swfck td{border:1px solid #dcdcde;padding:5px 9px;text-align:center;white-space:nowrap}
#swfck th{background:#f6f7f7}
#swfck td.l,#swfck th.l{text-align:left}
#swfck td.best{background:#d7f5dd;font-weight:600}
#swfck .n{color:#8c8f94;font-size:11px;display:block}
#swfck .hot{color:#b32d2e}.swf-cold{color:#2271b1}
#swfck .swf-note{margin:8px 0;color:#646970}
#swfck .swf-foot{max-width:900px;color:#646970;font-size:12px;margin-top:20px}
#swfck h2 select{font-size:13px;margin-left:8px;vertical-align:middle}
</style>
<script>
(()=>{
const N='<?php echo esc_js( $nonce ); ?>',API='<?php echo esc_js( rest_url( 'sw-fcheck/v1/data' ) ); ?>';
const SRC=[['twc','TWC'],['hrdps','HRDPS 2.5 km'],['rdps','RDPS 10 km'],['gdps','GDPS 15 km']];
const VARS=[
 {k:'hi',n:'High',u:'°',o:'hi'},{k:'lo',n:'Low',u:'°',o:'lo'},
 {k:'pr',n:'Rain + melted snow',u:' mm',o:'pr',wet:1},
 {k:'sn',n:'Snow (rough)',u:' cm',o:'snd',snow:1},
 {k:'g',n:'Peak gust (max-gust field, runs high)',u:' km/h',o:'g'},
 {k:'gi',n:'Peak gust (regular gust field)',u:' km/h',o:'g'},
 {k:'gw',n:'Peak gust, windy days (regular field)',u:' km/h',o:'g',windy:1}];
let D=null,lead=0;
const $=s=>document.querySelector('#swfck '+s);
const iso=d=>d.toISOString().slice(0,10);
const addD=(s,n)=>{const d=new Date(s+'T12:00:00Z');d.setUTCDate(d.getUTCDate()+n);return iso(d)};
const nlToday=()=>new Date(Date.now()-3.5*3600e3).toISOString().slice(0,10);
function setRange(days){const t=addD(nlToday(),-1);$('#swf-to').value=t;$('#swf-from').value=addD(t,-(days-1));load()}
async function load(){
 $('#swf-note').textContent='Loading…';
 const r=await fetch(API+'?from='+$('#swf-from').value+'&to='+$('#swf-to').value,{headers:{'X-WP-Nonce':N},credentials:'same-origin'});
 D=await r.json();
 const reg=new Set(Object.values((D.meta||{}).names||{}).map(x=>x.region));const sel=$('#swf-reg'),cur=sel.value;
 sel.innerHTML='<option value="">All of NL</option>'+[...reg].map(x=>`<option${x===cur?' selected':''}>${x}</option>`).join('');
 draw();
}
// forecast value for (source, valid date, place) at the chosen lead
function fcv(src,day,pi,key,L){
 const issued=addD(day,-L),f=(D.fc[issued]||{}),s=(f.src||{})[src];if(!s)return null;
 const ix=(f.places||[]).indexOf(pi);if(ix<0)return null;
 const ld=(s.leads||{})[L];if(!ld)return null;
 let k=key==='gw'?'gi':key;
 if(src==='twc'){if(k==='gi')k='g';if(key==='sn'){const a=(ld.snc||[])[ix];return a==null?null:+a}}
 if(src==='twc'&&L===0&&(k==='g'))return null;   // TWC's "today" gust only covers part of the day
 const a=(ld[k]||[])[ix];if(a==null)return null;
 return key==='sn'?+a:+a;   // model snow: mm of water = cm at 10:1
}
function obv(day,pi,v){const o=((D.obs[day]||{}).obs||{})[pi];if(!o)return null;const x=o[v.o];return x==null?null:+x}
function pairs(v,src,filter){
 const out=[],names=(D.meta||{}).names||{},reg=$('#swf-reg').value;
 for(const day of Object.keys(D.obs).sort()){
  for(const pi of ((D.obs[day]||{}).places||[])){
   if(reg&&(names[pi]||{}).region!==reg)continue;if(filter&&filter!==pi)continue;
   const o=obv(day,pi,v),f=fcv(src,day,pi,v.k,lead);if(o==null||f==null)continue;
   if(v.wet&&o<1&&f<1)continue;if(v.snow&&o<1&&f<1)continue;if(v.windy&&o<70)continue;
   out.push([f,o,day,pi]);
  }}
 return out;
}
function stats(p,v){if(!p.length)return null;let ae=0,b=0,sf=0,so=0;for(const[f,o]of p){ae+=Math.abs(f-o);b+=f-o;sf+=f;so+=o}
 return{n:p.length,mae:ae/p.length,bias:b/p.length,sf,so,ratio:so>0?sf/so:null}}
const r1=x=>Math.abs(x)>=10?Math.round(x):Math.round(x*10)/10;
function cell(s,v,best){
 if(!s)return'<td>–</td>';
 let lean=(s.bias>=0?'+':'−')+r1(Math.abs(s.bias))+v.u;
 if((v.wet||v.snow)&&s.ratio!=null)lean=s.ratio>=1?`${Math.round((s.ratio-1)*100)}% too much`:`${Math.round((1-s.ratio)*100)}% too little`;
 return`<td class="${best?'best':''}">${r1(s.mae)}${v.u}<span class="n">leans ${lean} · ${s.n} readings</span></td>`;
}
function draw(){
 if(!D)return;
 const nObs=Object.keys(D.obs).length;
 $('#swf-note').textContent=nObs?`${nObs} days of readings (${Object.keys(D.obs).sort()[0]} to ${Object.keys(D.obs).sort().slice(-1)[0]}).`+(lead>0?' HRDPS only reaches 48 h, so it has no score here.':''):'No readings yet for these dates.';
 // scoreboard
 let h='<table><tr><th class="l">Source</th>'+VARS.map(v=>`<th>${v.n}</th>`).join('')+'</tr>';
 const S={};for(const[s]of SRC){S[s]={};for(const v of VARS)S[s][v.k]=stats(pairs(v,s),v)}
 const best={};for(const v of VARS){let b=null;for(const[s]of SRC){const x=S[s][v.k];if(x&&x.n>=3&&(b===null||x.mae<S[b][v.k].mae))b=s}best[v.k]=b}
 for(const[s,n]of SRC)h+=`<tr><td class="l"><b>${n}</b></td>`+VARS.map(v=>cell(S[s][v.k],v,best[v.k]===s)).join('')+'</tr>';
 $('#swf-score').innerHTML=h+'</table>';
 // by place
 const vs=$('#swf-var');if(!vs.options.length)vs.innerHTML=VARS.map(v=>`<option value="${v.k}">${v.n}</option>`).join('');
 const v=VARS.find(x=>x.k===vs.value)||VARS[0],names=(D.meta||{}).names||{},reg=$('#swf-reg').value;
 h='<table><tr><th class="l">Place</th><th class="l">Area</th><th>Actual<span class="n">average</span></th>'+SRC.map(s=>`<th>${s[1]}<span class="n">avg forecast · avg miss</span></th>`).join('')+'</tr>';
 for(const pi of ((D.meta||{}).places||[])){
  const nm=names[pi]||{name:pi,region:''};if(reg&&nm.region!==reg)continue;
  const row=SRC.map(([s])=>stats(pairs(v,s,pi),v));let b=-1;row.forEach((x,i)=>{if(x&&x.n>=2&&(b<0||x.mae<row[b].mae))b=i});
  let mo=null;{let t=0,c=0;for(const day of Object.keys(D.obs)){const o=obv(day,pi,v);if(o!=null&&!(v.windy&&o<70)){t+=o;c++}}if(c)mo=t/c}
  h+=`<tr><td class="l">${nm.name}</td><td class="l">${nm.region}</td><td><b>${mo==null?'–':r1(mo)+v.u}</b></td>`+row.map((x,i)=>x?`<td class="${i===b?'best':''}">${r1(x.sf/x.n)}${v.u}<span class="n">misses by ${r1(x.mae)}${v.u} · ${x.n} days</span></td>`:'<td>–</td>').join('')+'</tr>';
 }
 $('#swf-place').innerHTML=h+'</table>';
 // day by day
 const ds=$('#swf-day'),days=Object.keys(D.obs).sort().reverse(),cd=ds.value;
 ds.innerHTML=days.map(d=>`<option${d===cd?' selected':''}>${d}</option>`).join('');
 const day=ds.value||days[0];if(!day){$('#swf-days').innerHTML='';return}
 const dv=$('#swf-dvar');if(!dv.options.length)dv.innerHTML=VARS.filter(x=>!x.windy&&x.k!=='g').map(x=>`<option value="${x.k}">${x.n}</option>`).join('');
 const x=VARS.find(q=>q.k===dv.value)||VARS[0];
 h=`<table><tr><th class="l">Place</th><th>Actual</th>`+SRC.map(s=>`<th>${s[1]}<span class="n">forecast (miss)</span></th>`).join('')+'</tr>';
 for(const pi of (((D.obs[day]||{}).places)||[])){
  const nm=names[pi]||{name:pi};if(reg&&nm.region!==reg)continue;
  const o=obv(day,pi,x),fs=SRC.map(([s])=>fcv(s,day,pi,x.k,lead));
  let b=-1;if(o!=null)fs.forEach((f,i)=>{if(f!=null&&(b<0||Math.abs(f-o)<Math.abs(fs[b]-o)))b=i});
  h+=`<tr><td class="l">${nm.name}</td><td><b style="font-size:15px">${o==null?'–':r1(o)+x.u}</b></td>`+fs.map((f,i)=>{if(f==null)return'<td>–</td>';
   const d=o==null?null:f-o;return`<td class="${i===b?'best':''}">${r1(f)}${x.u}${d==null?'':`<span class="n">${d>=0?'+':'−'}${r1(Math.abs(d))}${x.u}</span>`}</td>`}).join('')+'</tr>';
 }
 $('#swf-days').innerHTML=h+'</table>';
}
document.querySelectorAll('#swfck .swf-q button').forEach(b=>b.onclick=()=>{document.querySelectorAll('#swfck .swf-q button').forEach(x=>x.classList.toggle('on',x===b));setRange(+b.dataset.d)});
document.querySelectorAll('#swfck .swf-l button').forEach(b=>b.onclick=()=>{document.querySelectorAll('#swfck .swf-l button').forEach(x=>x.classList.toggle('on',x===b));lead=+b.dataset.l;draw()});
$('#swf-from').onchange=$('#swf-to').onchange=load;$('#swf-reg').onchange=draw;$('#swf-var').onchange=draw;$('#swf-day').onchange=draw;$('#swf-dvar').onchange=draw;
setRange(30);
})();
</script>
	<?php
}
