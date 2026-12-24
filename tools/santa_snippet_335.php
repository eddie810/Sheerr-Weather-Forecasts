/**
 * Sheerr Santa Tracker (Dec 24, 2026, Eddie): https://sheerrweather.ca/tv/santa/ (1920x1080, never cached, noindex)
 * 3D (CSS perspective) night map of NL; Santa follows midnight: St. John's first (11:30 PM NST), 5 min a stop, Lab City last.
 * Flying weather per stop = TWC observations/current (10-min transient sw_santa_wx, last good sw_santa_wx_last).
 * GET /wp-json/sw-tv/v1/santa, GET santa-loop[?format=text]. Page ?t=YYYY-MM-DDTHH:MM (NST) &speed=N to preview.
 * Our own fun tracker (route and times made up), not NORAD.
 */
function sw_santa_stops() {
	return array(
		array( 'St. John’s', 47.56, -52.71 ), array( 'Ferryland', 47.02, -52.89 ), array( 'Carbonear', 47.74, -53.21 ), array( 'Placentia', 47.24, -53.96 ),
		array( 'Clarenville', 48.16, -53.97 ), array( 'Bonavista', 48.65, -53.11 ), array( 'Marystown', 47.17, -55.15 ), array( 'Harbour Breton', 47.48, -55.80 ),
		array( 'Gander', 48.95, -54.61 ), array( 'Twillingate', 49.65, -54.76 ), array( 'Grand Falls-Windsor', 48.93, -55.66 ), array( 'Baie Verte', 49.93, -56.19 ),
		array( 'St. Anthony', 51.37, -55.58 ), array( 'Port Saunders', 50.64, -57.30 ), array( 'Rocky Harbour', 49.65, -57.91 ), array( 'Deer Lake', 49.17, -57.43 ),
		array( 'Corner Brook', 48.95, -57.95 ), array( 'Stephenville', 48.55, -58.58 ), array( 'Burgeo', 47.60, -57.62 ), array( 'Port aux Basques', 47.57, -59.14 ),
		array( 'L’Anse-au-Loup', 51.52, -56.83 ), array( 'Mary’s Harbour', 52.31, -55.84 ), array( 'Cartwright', 53.71, -57.02 ), array( 'Rigolet', 54.18, -58.43 ),
		array( 'Happy Valley-Goose Bay', 53.30, -60.42 ), array( 'Makkovik', 55.08, -59.17 ), array( 'Hopedale', 55.46, -60.21 ), array( 'Nain', 56.54, -61.69 ),
		array( 'Churchill Falls', 53.53, -63.97 ), array( 'Labrador City', 52.94, -66.91 ),
	);
}

function sw_santa_wx( $force = false ) {
	$c = get_transient( 'sw_santa_wx' );
	if ( $c && ! $force ) {
		return $c;
	}
	$last = get_option( 'sw_santa_wx_last' );
	if ( get_transient( 'sw_santa_lock' ) && $last ) {
		return $last;
	}
	set_transient( 'sw_santa_lock', 1, 90 );
	$key = get_option( 'sw_twc_api_key' );
	$out = array();
	$ok  = 0;
	foreach ( sw_santa_stops() as $i => $s ) {
		$u = 'https://api.weather.com/v3/wx/observations/current?geocode=' . $s[1] . ',' . $s[2] . '&units=m&language=en-US&format=json&apiKey=' . rawurlencode( (string) $key );
		$r = wp_remote_get( $u, array( 'timeout' => 6 ) );
		$d = is_wp_error( $r ) ? null : json_decode( wp_remote_retrieve_body( $r ), true );
		if ( is_array( $d ) && isset( $d['temperature'] ) ) {
			$ok++;
			$out[ $i ] = array(
				't'  => $d['temperature'], 'fl' => $d['temperatureFeelsLike'] ?? null, 'ws' => $d['windSpeed'] ?? null, 'g' => $d['windGust'] ?? null,
				'wd' => $d['windDirectionCardinal'] ?? '', 'ph' => $d['wxPhraseLong'] ?? '', 'vis' => $d['visibility'] ?? null,
			);
		} elseif ( $last && isset( $last['wx'][ $i ] ) ) {
			$out[ $i ] = $last['wx'][ $i ];
		}
	}
	delete_transient( 'sw_santa_lock' );
	if ( ! $ok && $last ) {
		return $last;
	}
	$res = array( 'ok' => true, 'built' => time(), 'wx' => $out );
	set_transient( 'sw_santa_wx', $res, 10 * MINUTE_IN_SECONDS );
	update_option( 'sw_santa_wx_last', $res, false );
	return $res;
}

add_action( 'rest_api_init', function () {
	register_rest_route( 'sw-tv/v1', '/santa', array( 'methods' => 'GET', 'permission_callback' => '__return_true', 'callback' => function ( $q ) {
		do_action( 'litespeed_control_set_nocache' );
		$force = $q->get_param( 'refresh' ) && current_user_can( 'manage_options' );
		$w     = sw_santa_wx( $force );
		$st    = array();
		foreach ( sw_santa_stops() as $i => $s ) {
			$st[] = array( 'name' => $s[0], 'lat' => $s[1], 'lon' => $s[2], 'wx' => $w['wx'][ $i ] ?? null );
		}
		$r = rest_ensure_response( array( 'ok' => true, 'built' => $w['built'] ?? 0, 'stops' => $st ) );
		$r->header( 'Cache-Control', 'no-store' );
		$r->header( 'Access-Control-Allow-Origin', '*' );
		$r->header( 'X-LiteSpeed-Cache-Control', 'no-cache' );
		return $r;
	} ) );
	register_rest_route( 'sw-tv/v1', '/santa-loop', array( 'methods' => 'GET', 'permission_callback' => '__return_true', 'callback' => function ( $q ) {
		do_action( 'litespeed_control_set_nocache' );
		if ( 'text' === $q->get_param( 'format' ) ) {
			header( 'Content-Type: text/plain' );
			header( 'Cache-Control: no-store' );
			echo 60;
			exit;
		}
		$r = rest_ensure_response( array( 'loop_seconds' => 60 ) );
		$r->header( 'Cache-Control', 'no-store' );
		$r->header( 'Access-Control-Allow-Origin', '*' );
		return $r;
	} ) );
} );

add_action( 'template_redirect', function () {
	$path = trim( (string) wp_parse_url( $_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH ), '/' );
	if ( 'tv/santa' !== $path ) {
		return;
	}
	do_action( 'litespeed_control_set_nocache' );
	if ( ! defined( 'DONOTCACHEPAGE' ) ) {
		define( 'DONOTCACHEPAGE', true );
	}
	nocache_headers();
	header( 'X-LiteSpeed-Cache-Control: no-cache' );
	status_header( 200 );
	header( 'Content-Type: text/html; charset=utf-8' );
	header( 'X-Robots-Tag: noindex' );
	header( 'X-Loop-Seconds: 60' );
	$u = wp_upload_dir( null, false );
	$tok = trim( (string) get_option( 'sw_mapbox_key', '' ) );
	if ( 0 !== strpos( $tok, 'pk.' ) ) { $tok = ''; }
	$use3d = empty( $_GET['flat'] ) && '' !== $tok;
	echo str_replace(
		array( '%GEO%', '%DATA%', '%MBTOKEN%' ),
		array( esc_url( set_url_scheme( $u['baseurl'], 'https' ) . '/sw-cache/hms-geo.json?v=1' ), esc_url( rest_url( 'sw-tv/v1/santa' ) ), esc_js( $tok ) ),
		$use3d ? sw_santa_html3d() : sw_santa_html()
	); // phpcs:ignore
	exit;
}, 0 );

function sw_santa_html() {
	return <<<'SWSANTA'
<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,maximum-scale=1,viewport-fit=cover"><meta name="robots" content="noindex"><meta name="loop-seconds" content="60">
<title>Sheerr Santa Tracker</title>
<link href="https://fonts.googleapis.com/css2?family=Barlow+Condensed:wght@500;600;700;800&family=Source+Sans+3:wght@500;600;700&display=swap" rel="stylesheet">
<style>
*{margin:0;padding:0;box-sizing:border-box}
html,body{width:100%;height:100%;overflow:hidden;background:#02060f;}
#wrap{position:fixed;left:0;top:0;width:100vw;height:100vh;overflow:hidden;contain:strict}
#stage{position:absolute;left:0;top:0;width:1920px;height:1080px;overflow:hidden;transform-origin:0 0;background:#040b16;font-family:'Source Sans 3',sans-serif;color:#fff}
#sky{position:absolute;inset:0}
#cam{position:absolute;inset:0;perspective:1500px;perspective-origin:50% 30%;overflow:hidden}
#world{position:absolute;left:0;top:0;transform-origin:0 0;transform-style:preserve-3d;will-change:transform}
#world canvas{position:absolute;left:0;top:0;-webkit-mask-image:radial-gradient(ellipse 50% 50% at 50% 50%,#000 70%,transparent 100%);mask-image:radial-gradient(ellipse 50% 50% at 50% 50%,#000 70%,transparent 100%)}
.bb{position:absolute;width:0;height:0;transform-style:preserve-3d}
.bb>.up{position:absolute;left:0;bottom:0;transform-origin:50% 100%;transform:translateX(-50%) rotateZ(calc(-1*var(--r))) rotateX(calc(-1*var(--t)));white-space:nowrap;text-align:center}
.lab{font:800 var(--fs,30px)/1 'Barlow Condensed';letter-spacing:.03em;text-transform:uppercase;color:#fff;text-shadow:0 0 6px #000,0 2px 4px #000,0 0 14px rgba(0,0,0,.8);padding-bottom:16px}
.lab.done{color:#FFD86B}
.lab.cur{color:#FFE38A;font-size:calc(var(--fs,30px)*1.45)}
.lab .stem{display:block;width:3px;height:16px;margin:4px auto 0;background:linear-gradient(#fff,transparent)}
#ov{position:absolute;inset:0;pointer-events:none}
.anc{position:absolute;width:1px;height:1px}
#ov .lab{position:absolute;transform:translate(-50%,-100%);font-size:28px;white-space:nowrap}
#ov .lab.cur{font-size:44px;z-index:3;transform:translate(-50%,26px);padding:0}
#ov .lab.cur .stem{display:none}
#santa{position:absolute;left:0;top:0;width:0;height:0;z-index:5}
#santa .lift{position:absolute;left:-115px;top:-130px;transform-origin:50% 100%}
#shadow{position:absolute;width:120px;height:120px;margin:-60px 0 0 -60px;border-radius:50%;background:radial-gradient(rgba(255,226,140,.75),rgba(255,200,90,.25) 45%,transparent 70%)}
#fog{position:absolute;left:0;right:0;top:0;height:470px;background:linear-gradient(#040b16 0%,rgba(4,11,22,.85) 35%,rgba(4,11,22,0) 100%);pointer-events:none}
#snow{position:absolute;inset:0;pointer-events:none}
/* 2D overlays */
#top{position:absolute;left:44px;top:36px;display:flex;align-items:center;gap:22px}
#top img{height:64px}
#top .t{font:800 64px/1 'Barlow Condensed';letter-spacing:.02em;text-transform:uppercase;text-shadow:0 3px 12px rgba(0,0,0,.6)}
#top .t b{color:#E8443A}
#top .s{font:700 24px/1.1 'Barlow Condensed';letter-spacing:.12em;color:#FFD86B;text-transform:uppercase;margin-top:6px}
#panel{position:absolute;right:40px;top:40px;bottom:40px;width:540px;background:linear-gradient(180deg,rgba(13,30,50,.88),rgba(8,20,36,.92));border:2px solid rgba(255,216,107,.45);border-radius:22px;padding:30px 34px;box-shadow:0 20px 60px rgba(0,0,0,.5);display:flex;flex-direction:column}
.k{font:700 22px/1 'Barlow Condensed';letter-spacing:.14em;text-transform:uppercase;color:#9FC3DB}
#stat{font:800 30px/1 'Barlow Condensed';letter-spacing:.1em;text-transform:uppercase;color:#E8443A;margin-top:4px}
#where{font:800 64px/1 'Barlow Condensed';text-transform:uppercase;margin-top:10px;color:#fff}
#sub{font:600 26px/1.3 'Source Sans 3';color:#D7E6F0;margin-top:12px}
.card{margin-top:22px;background:rgba(255,255,255,.06);border:1px solid rgba(255,255,255,.12);border-radius:16px;padding:20px 22px}
.row{display:flex;align-items:baseline;gap:18px;margin-top:10px}
#wt{font:800 86px/1 'Barlow Condensed'}
#wfl{font:600 24px/1.2 'Source Sans 3';color:#C8DAE6}
#wwind{font:700 30px/1.2 'Barlow Condensed';letter-spacing:.02em;margin-top:8px}
#wph{font:600 24px/1.2 'Source Sans 3';color:#C8DAE6;margin-top:4px}
#rate{margin-top:14px;font:800 30px/1.15 'Barlow Condensed';letter-spacing:.02em;color:#FFD86B}
#prog{margin-top:22px;flex:1}
.bar{height:14px;border-radius:7px;background:rgba(255,255,255,.12);overflow:hidden;margin-top:10px}
.bar i{display:block;height:100%;width:0;background:linear-gradient(90deg,#E8443A,#FFD86B);border-radius:7px}
#cnt{font:800 34px/1 'Barlow Condensed';margin-top:10px}
#list{margin-top:14px;font:600 23px/1.55 'Source Sans 3';color:#C8DAE6}
#list b{color:#FFD86B;font-weight:700}
#clock{display:flex;justify-content:space-between;align-items:flex-end;font:700 24px/1 'Barlow Condensed';letter-spacing:.08em;color:#9FC3DB;text-transform:uppercase}
#clock span{font:800 46px/1 'Barlow Condensed';color:#fff;letter-spacing:.02em}
#foot{margin-top:14px;font:600 17px/1.3 'Source Sans 3';color:rgba(255,255,255,.5)}
</style></head><body><div id="wrap"><div id="stage">
<canvas id="sky" width="1920" height="1080"></canvas>
<div id="cam"><div id="world">
<canvas id="base"></canvas><canvas id="trail"></canvas>
<div id="pins"></div>
<div id="shadow"></div><div class="anc" id="sanc"></div>
</div><div id="fog"></div></div>
<div id="ov"><div id="santa"><div class="lift"><svg id="sleigh" width="230" height="130" viewBox="0 0 230 130">
<defs><radialGradient id="glow"><stop offset="0" stop-color="#fff6c8" stop-opacity=".9"/><stop offset="1" stop-color="#ffd86b" stop-opacity="0"/></radialGradient>
<radialGradient id="nose"><stop offset="0" stop-color="#ff6b5a"/><stop offset=".35" stop-color="#ff2a1a"/><stop offset="1" stop-color="#ff2a1a" stop-opacity="0"/></radialGradient></defs>
<ellipse cx="110" cy="70" rx="110" ry="60" fill="url(#glow)" opacity=".45"/>
<g fill="#5a3a22"><path d="M150 62c8-4 18-4 24 0l10 4-4 4-8-3-8 6-6-1 2-6-10 2z"/><path d="M168 70l-4 14M176 70l3 14" stroke="#5a3a22" stroke-width="4"/>
<path d="M181 58l6-12M186 58l10-9M181 58l-2-13" stroke="#8a6a4a" stroke-width="3" fill="none"/></g>
<circle cx="190" cy="66" r="14" fill="url(#nose)"/><circle cx="190" cy="66" r="4" fill="#ff3b2a"/>
<path d="M148 72L120 80" stroke="#c9a14a" stroke-width="2"/>
<path d="M30 60h80c10 0 16 8 14 18l-4 14H42c-10 0-16-8-14-16z" fill="#c8202a"/>
<path d="M30 60h80" stroke="#f4d27a" stroke-width="5"/>
<path d="M22 104h96c10 0 14-6 14-12" stroke="#f4d27a" stroke-width="5" fill="none" stroke-linecap="round"/>
<path d="M48 92v12M100 92v12" stroke="#f4d27a" stroke-width="4"/>
<circle cx="45" cy="44" r="18" fill="#7a4a24"/>
<circle cx="80" cy="44" r="16" fill="#c8202a"/><circle cx="82" cy="30" r="11" fill="#f2c9a0"/>
<path d="M72 30q10 18 20 0q-2 14-10 14q-8 0-10-14z" fill="#fff"/>
<path d="M71 25q11-14 22 0z" fill="#c8202a"/><circle cx="66" cy="22" r="4" fill="#fff"/><rect x="70" y="23" width="24" height="5" rx="2" fill="#fff"/>
</svg></div></div></div>
<canvas id="snow" width="1920" height="1080"></canvas>
<div id="top"><img src="https://sheerrweather.ca/wp-content/uploads/2026/09/sheerr-weather-logo-white.webp" alt=""><div><div class="t">Sheerr <b>Santa</b> Tracker</div><div class="s">Christmas Eve over Newfoundland &amp; Labrador</div></div></div>
<div id="panel">
 <div class="k">Santa’s status</div><div id="stat">Loading…</div><div id="where">&nbsp;</div><div id="sub">&nbsp;</div>
 <div class="card"><div class="k" id="wk">Flying weather</div>
  <div class="row"><div id="wt">--</div><div id="wfl"></div></div>
  <div id="wwind"></div><div id="wph"></div><div id="rate"></div></div>
 <div id="prog"><div class="k">Stops in NL</div><div id="cnt">0 of 30</div><div class="bar"><i id="barf"></i></div><div id="list"></div></div>
 <div id="foot">Just for fun: Santa’s route and times are Sheerr Weather’s best guess. Flying weather: live conditions, The Weather Company.</div>
 <div id="clock" style="margin-top:18px"><div>Newfoundland time</div><span id="ck"></span></div>
</div>
</div></div><script>
(function(){
var GEO_URL='%GEO%',DATA_URL='%DATA%',TZ='America/St_Johns',W=1920,H=1080,ZB=6.0,TILT=52;
var q=new URLSearchParams(location.search),stg=document.getElementById('stage'),SC=1,OX=0,OY=0;
function fit(){var wr=document.getElementById('wrap'),vw=wr.clientWidth,vh=wr.clientHeight;SC=Math.min(vw/1920,vh/1080);OX=(vw-1920*SC)/2;OY=(vh-1080*SC)/2;stg.style.transform='translate('+OX+'px,'+OY+'px) scale('+SC+')';}
fit();window.addEventListener('resize',fit);
var speed=+q.get('speed')||1,t0real=Date.now(),t0sim=q.get('t')?Date.parse(q.get('t')+':00-03:30'):Date.now();
function now(){return t0sim+(Date.now()-t0real)*speed;}
var STOPS=[["St. John’s",47.56,-52.71],["Ferryland",47.02,-52.89],["Carbonear",47.74,-53.21],["Placentia",47.24,-53.96],["Clarenville",48.16,-53.97],["Bonavista",48.65,-53.11],["Marystown",47.17,-55.15],["Harbour Breton",47.48,-55.8],["Gander",48.95,-54.61],["Twillingate",49.65,-54.76],["Grand Falls-Windsor",48.93,-55.66],["Baie Verte",49.93,-56.19],["St. Anthony",51.37,-55.58],["Port Saunders",50.64,-57.3],["Rocky Harbour",49.65,-57.91],["Deer Lake",49.17,-57.43],["Corner Brook",48.95,-57.95],["Stephenville",48.55,-58.58],["Burgeo",47.6,-57.62],["Port aux Basques",47.57,-59.14],["L’Anse-au-Loup",51.52,-56.83],["Mary’s Harbour",52.31,-55.84],["Cartwright",53.71,-57.02],["Rigolet",54.18,-58.43],["Happy Valley-Goose Bay",53.3,-60.42],["Makkovik",55.08,-59.17],["Hopedale",55.46,-60.21],["Nain",56.54,-61.69],["Churchill Falls",53.53,-63.97],["Labrador City",52.94,-66.91]];
var N=STOPS.length,STEP=5*60000,DWELL=0.32;
var WX={};
/* projection onto the flat map plane */
function wpx(lat,lon,z){var s=512*Math.pow(2,z);return[(lon+180)/360*s,(1-Math.log(Math.tan(Math.PI/4+lat*Math.PI/360))/Math.PI)/2*s];}
var NW=wpx(61.5,-72,ZB),SE=wpx(43.5,-42,ZB),MW=Math.round(SE[0]-NW[0]),MH=Math.round(SE[1]-NW[1]);
function P(lat,lon){var p=wpx(lat,lon,ZB);return[p[0]-NW[0],p[1]-NW[1]];}
var world=document.getElementById('world'),base=document.getElementById('base'),trail=document.getElementById('trail');
[base,trail].forEach(function(c){c.width=MW;c.height=MH;});
world.style.width=MW+'px';world.style.height=MH+'px';
STOPS.forEach(function(s){s.xy=P(s[1],s[2]);});
function T0(){var d=new Date(now()),y=d.getUTCFullYear();if(d.getUTCMonth()<6)y--;return Date.UTC(y,11,25,3,0,0);}
function isAST(s){return s[1]>51.6&&s[2]<-57.1;}
function tl(ts,ast){return new Intl.DateTimeFormat('en-US',{timeZone:ast?'America/Goose_Bay':TZ,hour:'numeric',minute:'2-digit'}).format(new Date(ts))+(ast?' AST':' NST');}
/* ---------- sky + snow ---------- */
(function(){var c=document.getElementById('sky').getContext('2d'),g=c.createLinearGradient(0,0,0,H);g.addColorStop(0,'#02060f');g.addColorStop(.45,'#071528');g.addColorStop(1,'#0b1f36');c.fillStyle=g;c.fillRect(0,0,W,H);
for(var i=0;i<420;i++){var x=Math.random()*W,y=Math.random()*H*.5,r=Math.random()*1.5+.2;c.globalAlpha=Math.random()*.8+.2;c.fillStyle='#fff';c.beginPath();c.arc(x,y,r,0,7);c.fill();}c.globalAlpha=1;})();
var sn=document.getElementById('snow').getContext('2d'),FL=[];for(var i=0;i<170;i++)FL.push([Math.random()*W,Math.random()*H,Math.random()*2.4+.6,Math.random()*.6+.3,Math.random()*6.28]);
function snow(dt){sn.clearRect(0,0,W,H);sn.fillStyle='rgba(255,255,255,.75)';FL.forEach(function(f){f[1]+=f[3]*dt*.06*(1+f[2]/2);f[4]+=dt*.001;f[0]+=Math.sin(f[4])*.4;if(f[1]>H){f[1]=-5;f[0]=Math.random()*W;}sn.beginPath();sn.arc(f[0],f[1],f[2],0,7);sn.fill();});}
/* ---------- base map ---------- */
function geoPath(ctx,g){var polys=g.type==='Polygon'?[g.coordinates]:g.coordinates;ctx.beginPath();polys.forEach(function(poly){poly.forEach(function(r){r.forEach(function(c,j){var p=P(c[1],c[0]);j?ctx.lineTo(p[0],p[1]):ctx.moveTo(p[0],p[1]);});ctx.closePath();});});}
function drawBase(G){var c=base.getContext('2d');var g=c.createRadialGradient(MW*.6,MH*.65,100,MW*.6,MH*.6,MW);g.addColorStop(0,'#0c2340');g.addColorStop(1,'#061427');c.fillStyle=g;c.fillRect(0,0,MW,MH);
 (G.near||[]).forEach(function(n){geoPath(c,n);c.fillStyle='#16283a';c.fill('evenodd');c.strokeStyle='rgba(160,200,230,.18)';c.lineWidth=2;c.stroke();});
 geoPath(c,G.land);c.save();c.shadowColor='rgba(120,190,255,.45)';c.shadowBlur=40;c.fillStyle='#24445e';c.fill('evenodd');c.restore();
 c.save();geoPath(c,G.land);c.clip('evenodd');var sg=c.createLinearGradient(0,0,0,MH);sg.addColorStop(0,'rgba(220,235,250,.28)');sg.addColorStop(1,'rgba(220,235,250,.08)');c.fillStyle=sg;c.fillRect(0,0,MW,MH);c.restore();
 geoPath(c,G.land);c.strokeStyle='rgba(200,230,255,.75)';c.lineWidth=2.4;c.stroke();
 if(G.roads){var ls=G.roads.type==='LineString'?[G.roads.coordinates]:G.roads.coordinates;c.beginPath();ls.forEach(function(l){l.forEach(function(p,j){var q=P(p[1],p[0]);j?c.lineTo(q[0],q[1]):c.moveTo(q[0],q[1]);});});c.strokeStyle='rgba(255,200,110,.35)';c.lineWidth=2;c.stroke();}
 STOPS.forEach(function(s){var r=c.createRadialGradient(s.xy[0],s.xy[1],0,s.xy[0],s.xy[1],34);r.addColorStop(0,'rgba(255,220,140,.9)');r.addColorStop(1,'rgba(255,200,110,0)');c.fillStyle=r;c.beginPath();c.arc(s.xy[0],s.xy[1],34,0,7);c.fill();});}
/* ---------- pins ---------- */
var pins=document.getElementById('pins'),PIN=[];
var ov=document.getElementById('ov'),ANC=[];
STOPS.forEach(function(s,i){var a=document.createElement('div');a.className='anc';a.style.left=s.xy[0]+'px';a.style.top=s.xy[1]+'px';pins.appendChild(a);ANC.push(a);
 var l=document.createElement('div');l.className='lab';l.innerHTML=s[0].replace('Happy Valley-Goose Bay','Goose Bay')+'<i class="stem"></i>';ov.appendChild(l);PIN.push(l);});
var SB=null;function placeLabels(S){var boxes=SB?[SB]:[],cur=S.ph==='stop'?S.i:(S.ph==='fly'?S.next:-1),d=S.done||0;
 var order=STOPS.map(function(_,j){var pr=j===cur?0:(j===d||j===d-1?1:(j<d?3:2));return[pr,j];}).sort(function(a,b){return a[0]-b[0]||a[1]-b[1];});
 var R=ANC.map(function(a){var b=a.getBoundingClientRect();return{left:(b.left-OX)/SC,top:(b.top-OY)/SC};});
 order.forEach(function(o){var j=o[1],r=R[j],x=r.left,y=r.top,l=PIN[j],w=(STOPS[j][0].length*(j===cur?22:14))+20,h=j===cur?66:48;
  var bx=j===cur?[x-w/2,y+20,x+w/2,y+20+h]:[x-w/2,y-h,x+w/2,y],hit=x<20||x>1310||y-h<150||y>1060||boxes.some(function(b){return bx[0]<b[2]&&bx[2]>b[0]&&bx[1]<b[3]&&bx[3]>b[1];});
  if(hit&&j!==cur){l.style.display='none';return;}l.style.display='block';l.style.left=x+'px';l.style.top=y+'px';boxes.push(bx);});}
/* ---------- route / state ---------- */
var START=[48.6,-46.8],END=[52.4,-72.5];
function lerp(a,b,f){return a+(b-a)*f;}
function ease(f){return f<.5?2*f*f:1-Math.pow(-2*f+2,2)/2;}
function state(){var t=now(),t0=T0(),k=(t-t0)/STEP;
 if(t<t0-60*60000)return{ph:'pre',t:t,t0:t0,done:0};
 if(t<t0){var f=1-(t0-t)/(60*60000),a=P(START[0],START[1]),b=STOPS[0].xy;return{ph:'app',t:t,t0:t0,done:0,xy:[lerp(a[0],b[0],ease(f)),lerp(a[1],b[1],ease(f))],next:0,f:f};}
 var i=Math.floor(k),f=k-i;
 if(i>=N-1&&(i>N-1||f>DWELL)){var g=Math.min(1,(k-(N-1)-DWELL)/1.6),a=STOPS[N-1].xy,b=P(END[0],END[1]);return{ph:'gone',t:t,t0:t0,done:N,xy:[lerp(a[0],b[0],g),lerp(a[1],b[1],g)],hide:g>=1};}
 if(f<DWELL)return{ph:'stop',t:t,t0:t0,i:i,done:i+1,xy:STOPS[i].xy.slice(),next:i+1};
 var g=ease((f-DWELL)/(1-DWELL)),a=STOPS[i].xy,b=STOPS[i+1].xy;return{ph:'fly',t:t,t0:t0,i:i,done:i+1,next:i+1,xy:[lerp(a[0],b[0],g),lerp(a[1],b[1],g)],g:g};}
function drawTrail(S){var c=trail.getContext('2d');c.clearRect(0,0,MW,MH);var pts=STOPS.map(function(s){return s.xy;});
 c.setLineDash([10,14]);c.strokeStyle='rgba(255,255,255,.35)';c.lineWidth=4;c.beginPath();pts.forEach(function(p,j){j?c.lineTo(p[0],p[1]):c.moveTo(p[0],p[1]);});c.stroke();c.setLineDash([]);
 if(S.ph==='pre')return;var path=[];if(S.ph==='app'){var a=P(START[0],START[1]);path=[a,S.xy];}else{path=[P(START[0],START[1])].concat(pts.slice(0,(S.done||0)));path.push(S.xy);}
 c.save();c.shadowColor='rgba(255,210,100,.9)';c.shadowBlur=18;c.strokeStyle='#FFD86B';c.lineWidth=7;c.lineJoin='round';c.beginPath();path.forEach(function(p,j){j?c.lineTo(p[0],p[1]):c.moveTo(p[0],p[1]);});c.stroke();c.restore();
 for(var j=0;j<(S.done||0)&&j<N;j++){var p=pts[j];c.fillStyle='#FFD86B';c.beginPath();c.arc(p[0],p[1],10,0,7);c.fill();c.strokeStyle='#7a1a14';c.lineWidth=3;c.stroke();}}
/* ---------- camera ---------- */
var cam=null,santa=document.getElementById('santa'),shadow=document.getElementById('shadow'),lift=santa.querySelector('.lift'),sanc=document.getElementById('sanc');
var OV=P(51.6,-58.8);
function camTarget(S){if(S.ph==='pre')return{x:OV[0],y:OV[1],z:.5};if(S.ph==='gone'&&S.hide)return{x:OV[0],y:OV[1],z:.5};
 if(S.ph==='app')return{x:lerp(OV[0],S.xy[0],.4+S.f*.6),y:lerp(OV[1],S.xy[1],.4+S.f*.6),z:lerp(.8,1.7,S.f)};
 var lab=STOPS[Math.min(S.next||N-1,N-1)][2]<-57.6&&STOPS[Math.min(S.next||N-1,N-1)][1]>51.2;return{x:S.xy[0],y:S.xy[1],z:S.ph==='gone'?1.0:(lab?1.3:1.9)};}
function setWorld(){var tr='translate('+(W*.36)+'px,'+(H*.64)+'px) rotateX('+TILT+'deg) rotateZ('+cam.r+'deg) scale('+cam.z+') translate('+(-cam.x)+'px,'+(-cam.y)+'px)';world.style.transform=tr;
 world.style.setProperty('--t',TILT+'deg');world.style.setProperty('--r',cam.r+'deg');world.style.setProperty('--fs',Math.round(30/Math.max(cam.z,.45))+'px');}
/* ---------- panel ---------- */
function $(id){return document.getElementById(id);}
function dur(ms){var m=Math.max(0,Math.round(ms/60000)),h=Math.floor(m/60);m%=60;return(h?h+' h ':'')+m+' min';}
function where(S){var d=S.t0-S.t,h=d/3600000;
 if(S.t<Date.UTC(new Date(S.t0).getUTCFullYear(),11,24,10))return['Getting ready','The North Pole','The sleigh is being packed and the reindeer are warming up.'];
 if(h>16)return['Delivering presents','Asia & Australia','Santa’s working his way west, one time zone at a time.'];
 if(h>9)return['Delivering presents','Asia & the Middle East','Still a long way out, but he’s right on schedule.'];
 if(h>4)return['Delivering presents','Europe & Africa','Getting closer! Newfoundland is next once he crosses the Atlantic.'];
 if(h>2.5)return['Delivering presents','UK, Ireland & Portugal','Next stop after Europe: across the Atlantic toward us!'];
 if(h>1)return['Crossing the Atlantic','Iceland & Greenland','The sleigh is lining up for its first stop in North America.'];
 return['On approach','The Atlantic','First stop in North America: St. John’s!'];}
function rate(w){if(!w)return'';var p=(w.ph||'').toLowerCase(),g=w.g||w.ws||0;
 if(/freezing|ice|sleet/.test(p))return'🧊 Icy reins tonight! Slow and steady, Rudolph.';
 if(g>=70)return'💨 Rough ride! Hang on to that hat, Santa.';
 if(/fog|mist|haze/.test(p)||(w.vis!=null&&w.vis<2))return'🔴 Foggy! Rudolph’s nose is on high beam.';
 if(/rain|drizzle|shower/.test(p))return'☔ Soggy sleigh! Wet chimneys tonight.';
 if(/snow|flurr/.test(p))return'❄️ Perfect sleigh weather!';
 if(g>=45)return'🌬️ A little bumpy up there.';
 return'✨ Smooth flying!';}
var lastTrail=-1;
function panel(S){var stat,wh,sub,wi=null;
 if(S.ph==='pre'){var a=where(S);stat=a[0];wh=a[1];sub=a[2]+' He reaches St. John’s in about '+dur(S.t0-S.t)+'.';wi=0;}
 else if(S.ph==='app'){stat='Almost here!';wh='Over the Atlantic';sub='Arriving in St. John’s in '+dur(S.t0-S.t)+'. First stop in North America!';wi=0;}
 else if(S.ph==='stop'){stat='Delivering presents in';wh=STOPS[S.i][0];sub=(S.i===0?'First stop in North America! ':'')+(S.i+1<N?'Next stop: '+STOPS[S.i+1][0]+', about '+tl(S.t0+(S.i+1)*STEP,isAST(STOPS[S.i+1])):'Last stop in Newfoundland and Labrador!');wi=S.i;}
 else if(S.ph==='fly'){stat='Flying to';wh=STOPS[S.next][0];sub='Arriving in about '+Math.max(1,Math.round((S.t0+S.next*STEP-S.t)/60000))+' min, '+tl(S.t0+S.next*STEP,isAST(STOPS[S.next]))+'. Just left '+STOPS[S.i][0]+'.';wi=S.next;}
 else{stat='Merry Christmas!';wh='Heading west';sub='Santa has visited every stop in Newfoundland and Labrador and is off across the rest of Canada. Sleep tight!';wi=N-1;}
 $('stat').textContent=stat;$('where').textContent=wh;$('where').style.fontSize=(wh.length>18?50:64)+'px';$('sub').textContent=sub;
 var s=STOPS[wi],w=WX[wi];$('wk').textContent='Flying weather · '+s[0];
 if(w){$('wt').textContent=Math.round(w.t)+'°';$('wfl').innerHTML=w.fl!=null&&Math.round(w.fl)!==Math.round(w.t)?'Feels like<br>'+Math.round(w.fl)+'°':'';
  $('wwind').textContent='Wind '+(w.wd?w.wd+' ':'')+Math.round(w.ws||0)+' km/h'+(w.g?', gusts '+Math.round(w.g):'');$('wph').textContent=w.ph||'';$('rate').textContent=rate(w);}
 var d=S.done||0;$('cnt').textContent=d+' of '+N;$('barf').style.width=(d/N*100)+'%';
 var L=[];for(var j=Math.max(0,d-4);j<d;j++)L.push('<b>✓</b> '+STOPS[j][0]+' <span style="opacity:.7">'+tl(S.t0+j*STEP,isAST(STOPS[j]))+'</span>');
 $('list').innerHTML=L.length?L.reverse().join('<br>'):'First stop: <b>St. John’s</b>, '+tl(S.t0,false);
 $('ck').textContent=new Intl.DateTimeFormat('en-US',{timeZone:TZ,hour:'numeric',minute:'2-digit'}).format(new Date(S.t));
 PIN.forEach(function(p,j){p.className='lab'+(j<d?' done':'')+((S.ph==='stop'&&j===S.i)||(S.ph==='fly'&&j===S.next)?' cur':'');});}
/* ---------- loop ---------- */
var prev=performance.now(),ready=false,tick=0;
function frame(ts){var dt=Math.min(100,ts-prev);prev=ts;snow(dt);
 if(ready){var S=state(),T=camTarget(S),k=Math.min(1,dt/900);if(!cam)cam={x:T.x,y:T.y,z:T.z,r:0};cam.x+=(T.x-cam.x)*k;cam.y+=(T.y-cam.y)*k;cam.z+=(T.z-cam.z)*k;cam.r=Math.sin(ts/9000)*5;setWorld();
  if(S.xy&&!S.hide){var bob=Math.sin(ts/420)*6,hgt=S.ph==='stop'?22:45;santa.style.display=shadow.style.display='block';sanc.style.left=S.xy[0]+'px';sanc.style.top=S.xy[1]+'px';shadow.style.left=S.xy[0]+'px';shadow.style.top=S.xy[1]+'px';
   var r0=sanc.getBoundingClientRect(),r={left:(r0.left-OX)/SC,top:(r0.top-OY)/SC},fl=S.ph==='fly'&&S.next!=null&&STOPS[S.next].xy[0]<S.xy[0]-2;santa.style.transform='translate('+r.left+'px,'+(r.top-hgt-bob)+'px)';SB=[r.left-120,r.top-hgt-140,r.left+120,r.top-hgt+5];lift.style.transform='scale('+(fl?-1:1)+',1)';}else{santa.style.display=shadow.style.display='none';SB=null;}
  if(tick%3===0)placeLabels(S);
  if(++tick%15===1){panel(S);var key=S.ph+(S.done||0)+(S.xy?Math.round(S.xy[0]/6)+','+Math.round(S.xy[1]/6):'');if(key!==lastTrail){drawTrail(S);lastTrail=key;}}}
 requestAnimationFrame(frame);}
function J(u){return fetch(u,{cache:'no-store'}).then(function(r){if(!r.ok)throw r;return r.json();});}
function loadGeo(){J(GEO_URL).then(function(G){drawBase(G);ready=true;}).catch(function(){setTimeout(loadGeo,3000);});}
function loadWx(){J(DATA_URL).then(function(d){(d.stops||[]).forEach(function(s,i){if(s.wx)WX[i]=s.wx;});setTimeout(loadWx,5*60000);}).catch(function(){setTimeout(loadWx,3000);});}
loadGeo();loadWx();requestAnimationFrame(frame);
setTimeout(function(){location.reload();},45*60000);
window.SW_LOOP_SECONDS=60;
})();
</script></body></html>

SWSANTA;
}

function sw_santa_html3d() {
	return <<<'SWSANTA3D'
<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,maximum-scale=1,viewport-fit=cover"><meta name="robots" content="noindex"><meta name="loop-seconds" content="60">
<title>Sheerr Santa Tracker</title>
<link href="https://fonts.googleapis.com/css2?family=Barlow+Condensed:wght@500;600;700;800&family=Source+Sans+3:wght@500;600;700&display=swap" rel="stylesheet">
<link href="https://api.mapbox.com/mapbox-gl-js/v3.9.4/mapbox-gl.css" rel="stylesheet">
<script src="https://api.mapbox.com/mapbox-gl-js/v3.9.4/mapbox-gl.js"></script>
<style>
*{margin:0;padding:0;box-sizing:border-box}
html,body{width:100%;height:100%;overflow:hidden;background:#02060f;}
#wrap{position:fixed;left:0;top:0;width:100vw;height:100vh;overflow:hidden;contain:strict}
#stage{position:absolute;left:0;top:0;width:1920px;height:1080px;overflow:hidden;transform-origin:0 0;background:#040b16;font-family:'Source Sans 3',sans-serif;color:#fff}
#sky{position:absolute;inset:0}
#cam{position:absolute;inset:0;perspective:1500px;perspective-origin:50% 30%;overflow:hidden}
#world{position:absolute;left:0;top:0;transform-origin:0 0;transform-style:preserve-3d;will-change:transform}
#world canvas{position:absolute;left:0;top:0;-webkit-mask-image:radial-gradient(ellipse 50% 50% at 50% 50%,#000 70%,transparent 100%);mask-image:radial-gradient(ellipse 50% 50% at 50% 50%,#000 70%,transparent 100%)}
.bb{position:absolute;width:0;height:0;transform-style:preserve-3d}
.bb>.up{position:absolute;left:0;bottom:0;transform-origin:50% 100%;transform:translateX(-50%) rotateZ(calc(-1*var(--r))) rotateX(calc(-1*var(--t)));white-space:nowrap;text-align:center}
.lab{font:800 var(--fs,30px)/1 'Barlow Condensed';letter-spacing:.03em;text-transform:uppercase;color:#fff;text-shadow:0 0 6px #000,0 2px 4px #000,0 0 14px rgba(0,0,0,.8);padding-bottom:16px}
.lab.done{color:#FFD86B}
.lab.cur{color:#FFE38A;font-size:calc(var(--fs,30px)*1.45)}
.lab .stem{display:block;width:3px;height:16px;margin:4px auto 0;background:linear-gradient(#fff,transparent)}
#ov{position:absolute;inset:0;pointer-events:none}
.anc{position:absolute;width:1px;height:1px}
#ov .lab{position:absolute;transform:translate(-50%,-100%);font-size:28px;white-space:nowrap}
#ov .lab.cur{font-size:44px;z-index:3;transform:translate(-50%,26px);padding:0}
#ov .lab.cur .stem{display:none}
#santa{position:absolute;left:0;top:0;width:0;height:0;z-index:5}
#santa .lift{position:absolute;left:-115px;top:-130px;transform-origin:50% 100%}
#shadow{position:absolute;width:120px;height:120px;margin:-60px 0 0 -60px;border-radius:50%;background:radial-gradient(rgba(255,226,140,.75),rgba(255,200,90,.25) 45%,transparent 70%)}
#fog{position:absolute;left:0;right:0;top:0;height:470px;background:linear-gradient(#040b16 0%,rgba(4,11,22,.85) 35%,rgba(4,11,22,0) 100%);pointer-events:none}
#snow{position:absolute;inset:0;pointer-events:none}
/* 2D overlays */
#top{position:absolute;left:44px;top:36px;display:flex;align-items:center;gap:22px}
#top img{height:64px}
#top .t{font:800 64px/1 'Barlow Condensed';letter-spacing:.02em;text-transform:uppercase;text-shadow:0 3px 12px rgba(0,0,0,.6)}
#top .t b{color:#E8443A}
#top .s{font:700 24px/1.1 'Barlow Condensed';letter-spacing:.12em;color:#FFD86B;text-transform:uppercase;margin-top:6px}
#panel{position:absolute;right:40px;top:40px;bottom:40px;width:540px;background:linear-gradient(180deg,rgba(13,30,50,.88),rgba(8,20,36,.92));border:2px solid rgba(255,216,107,.45);border-radius:22px;padding:30px 34px;box-shadow:0 20px 60px rgba(0,0,0,.5);display:flex;flex-direction:column}
.k{font:700 22px/1 'Barlow Condensed';letter-spacing:.14em;text-transform:uppercase;color:#9FC3DB}
#stat{font:800 30px/1 'Barlow Condensed';letter-spacing:.1em;text-transform:uppercase;color:#E8443A;margin-top:4px}
#where{font:800 64px/1 'Barlow Condensed';text-transform:uppercase;margin-top:10px;color:#fff}
#sub{font:600 26px/1.3 'Source Sans 3';color:#D7E6F0;margin-top:12px}
.card{margin-top:22px;background:rgba(255,255,255,.06);border:1px solid rgba(255,255,255,.12);border-radius:16px;padding:20px 22px}
.row{display:flex;align-items:baseline;gap:18px;margin-top:10px}
#wt{font:800 86px/1 'Barlow Condensed'}
#wfl{font:600 24px/1.2 'Source Sans 3';color:#C8DAE6}
#wwind{font:700 30px/1.2 'Barlow Condensed';letter-spacing:.02em;margin-top:8px}
#wph{font:600 24px/1.2 'Source Sans 3';color:#C8DAE6;margin-top:4px}
#rate{margin-top:14px;font:800 30px/1.15 'Barlow Condensed';letter-spacing:.02em;color:#FFD86B}
#prog{margin-top:22px;flex:1}
.bar{height:14px;border-radius:7px;background:rgba(255,255,255,.12);overflow:hidden;margin-top:10px}
.bar i{display:block;height:100%;width:0;background:linear-gradient(90deg,#E8443A,#FFD86B);border-radius:7px}
#cnt{font:800 34px/1 'Barlow Condensed';margin-top:10px}
#list{margin-top:14px;font:600 23px/1.55 'Source Sans 3';color:#C8DAE6}
#list b{color:#FFD86B;font-weight:700}
#clock{display:flex;justify-content:space-between;align-items:flex-end;font:700 24px/1 'Barlow Condensed';letter-spacing:.08em;color:#9FC3DB;text-transform:uppercase}
#clock span{font:800 46px/1 'Barlow Condensed';color:#fff;letter-spacing:.02em}
#foot{margin-top:14px;font:600 17px/1.3 'Source Sans 3';color:rgba(255,255,255,.5)}

#map{position:absolute;inset:0}
.mapboxgl-ctrl-logo{opacity:.6}.mapboxgl-ctrl-attrib{font-size:11px!important;opacity:.6}
#vig{position:absolute;inset:0;pointer-events:none;background:radial-gradient(ellipse at 40% 60%,transparent 55%,rgba(2,6,15,.55) 100%)}
.mk{font:800 26px/1 'Barlow Condensed';letter-spacing:.03em;text-transform:uppercase;color:#fff;text-shadow:0 0 6px #000,0 2px 4px #000,0 0 14px rgba(0,0,0,.9);white-space:nowrap;text-align:center;transform:translateY(-14px)}
.mk::after{content:'';display:block;width:14px;height:14px;margin:6px auto 0;border-radius:50%;background:#fff;box-shadow:0 0 10px 4px rgba(255,220,140,.8);border:2px solid #7a1a14}
.mk.done{color:#FFD86B}.mk.done::after{background:#FFD86B}
.mk.cur{color:#FFE38A;font-size:40px}
#santa{position:absolute;left:0;top:0;width:0;height:0;z-index:5;pointer-events:none}
#santa .lift{position:absolute;left:-115px;top:-130px;transform-origin:50% 100%;filter:drop-shadow(0 10px 18px rgba(0,0,0,.6))}
</style></head><body><div id="wrap"><div id="stage">
<div id="map"></div><div id="vig"></div><canvas id="snow" width="1920" height="1080"></canvas>
<div id="ov"><div id="santa"><div class="lift"><svg id="sleigh" width="230" height="130" viewBox="0 0 230 130">
<defs><radialGradient id="glow"><stop offset="0" stop-color="#fff6c8" stop-opacity=".9"/><stop offset="1" stop-color="#ffd86b" stop-opacity="0"/></radialGradient>
<radialGradient id="nose"><stop offset="0" stop-color="#ff6b5a"/><stop offset=".35" stop-color="#ff2a1a"/><stop offset="1" stop-color="#ff2a1a" stop-opacity="0"/></radialGradient></defs>
<ellipse cx="110" cy="70" rx="110" ry="60" fill="url(#glow)" opacity=".45"/>
<g fill="#5a3a22"><path d="M150 62c8-4 18-4 24 0l10 4-4 4-8-3-8 6-6-1 2-6-10 2z"/><path d="M168 70l-4 14M176 70l3 14" stroke="#5a3a22" stroke-width="4"/>
<path d="M181 58l6-12M186 58l10-9M181 58l-2-13" stroke="#8a6a4a" stroke-width="3" fill="none"/></g>
<circle cx="190" cy="66" r="14" fill="url(#nose)"/><circle cx="190" cy="66" r="4" fill="#ff3b2a"/>
<path d="M148 72L120 80" stroke="#c9a14a" stroke-width="2"/>
<path d="M30 60h80c10 0 16 8 14 18l-4 14H42c-10 0-16-8-14-16z" fill="#c8202a"/>
<path d="M30 60h80" stroke="#f4d27a" stroke-width="5"/>
<path d="M22 104h96c10 0 14-6 14-12" stroke="#f4d27a" stroke-width="5" fill="none" stroke-linecap="round"/>
<path d="M48 92v12M100 92v12" stroke="#f4d27a" stroke-width="4"/>
<circle cx="45" cy="44" r="18" fill="#7a4a24"/>
<circle cx="80" cy="44" r="16" fill="#c8202a"/><circle cx="82" cy="30" r="11" fill="#f2c9a0"/>
<path d="M72 30q10 18 20 0q-2 14-10 14q-8 0-10-14z" fill="#fff"/>
<path d="M71 25q11-14 22 0z" fill="#c8202a"/><circle cx="66" cy="22" r="4" fill="#fff"/><rect x="70" y="23" width="24" height="5" rx="2" fill="#fff"/>
</svg></div></div></div>
<div id="top"><img src="https://sheerrweather.ca/wp-content/uploads/2026/09/sheerr-weather-logo-white.webp" alt=""><div><div class="t">Sheerr <b>Santa</b> Tracker</div><div class="s">Christmas Eve over Newfoundland &amp; Labrador</div></div></div>
<div id="panel">
 <div class="k">Santa’s status</div><div id="stat">Loading…</div><div id="where">&nbsp;</div><div id="sub">&nbsp;</div>
 <div class="card"><div class="k" id="wk">Flying weather</div>
  <div class="row"><div id="wt">--</div><div id="wfl"></div></div>
  <div id="wwind"></div><div id="wph"></div><div id="rate"></div></div>
 <div id="prog"><div class="k">Stops in NL</div><div id="cnt">0 of 30</div><div class="bar"><i id="barf"></i></div><div id="list"></div></div>
 <div id="foot">Just for fun: Santa’s route and times are Sheerr Weather’s best guess. Flying weather: live conditions, The Weather Company.</div>
 <div id="clock" style="margin-top:18px"><div>Newfoundland time</div><span id="ck"></span></div>
</div>
</div></div><script>
(function(){
var DATA_URL='%DATA%',TOKEN='%MBTOKEN%',TZ='America/St_Johns',W=1920,H=1080;
var q=new URLSearchParams(location.search),stg=document.getElementById('stage'),SC=1,OX=0,OY=0;
function fit(){if(window.map&&window.PRset)return;var wr=document.getElementById('wrap'),vw=wr.clientWidth,vh=wr.clientHeight;SC=Math.min(vw/1920,vh/1080);OX=(vw-1920*SC)/2;OY=(vh-1080*SC)/2;stg.style.transform='translate('+OX+'px,'+OY+'px) scale('+SC+')';}
fit();window.addEventListener('resize',fit);
if(!window.mapboxgl||!mapboxgl.supported()){location.replace(location.pathname+'?flat=1'+(location.search?'&'+location.search.slice(1):''));return;}
if(!TOKEN||TOKEN.charAt(0)==='%'){location.replace(location.pathname+'?flat=1');return;}
var speed=+q.get('speed')||1,t0real=Date.now(),t0sim=q.get('t')?Date.parse(q.get('t')+':00-03:30'):Date.now();
function now(){return t0sim+(Date.now()-t0real)*speed;}
var STOPS=[["St. John’s",47.56,-52.71],["Ferryland",47.02,-52.89],["Carbonear",47.74,-53.21],["Placentia",47.24,-53.96],["Clarenville",48.16,-53.97],["Bonavista",48.65,-53.11],["Marystown",47.17,-55.15],["Harbour Breton",47.48,-55.8],["Gander",48.95,-54.61],["Twillingate",49.65,-54.76],["Grand Falls-Windsor",48.93,-55.66],["Baie Verte",49.93,-56.19],["St. Anthony",51.37,-55.58],["Port Saunders",50.64,-57.3],["Rocky Harbour",49.65,-57.91],["Deer Lake",49.17,-57.43],["Corner Brook",48.95,-57.95],["Stephenville",48.55,-58.58],["Burgeo",47.6,-57.62],["Port aux Basques",47.57,-59.14],["L’Anse-au-Loup",51.52,-56.83],["Mary’s Harbour",52.31,-55.84],["Cartwright",53.71,-57.02],["Rigolet",54.18,-58.43],["Happy Valley-Goose Bay",53.3,-60.42],["Makkovik",55.08,-59.17],["Hopedale",55.46,-60.21],["Nain",56.54,-61.69],["Churchill Falls",53.53,-63.97],["Labrador City",52.94,-66.91]];
var N=STOPS.length,STEP=5*60000,DWELL=0.32,WX={};
function T0(){var d=new Date(now()),y=d.getUTCFullYear();if(d.getUTCMonth()<6)y--;return Date.UTC(y,11,25,3,0,0);}
function isAST(s){return s[1]>51.6&&s[2]<-57.1;}
function tl(ts,ast){return new Intl.DateTimeFormat('en-US',{timeZone:ast?'America/Goose_Bay':TZ,hour:'numeric',minute:'2-digit'}).format(new Date(ts))+(ast?' AST':' NST');}

var sn=document.getElementById('snow').getContext('2d'),FL=[];for(var i=0;i<150;i++)FL.push([Math.random()*W,Math.random()*H,Math.random()*2.4+.6,Math.random()*.6+.3,Math.random()*6.28]);
function snow(dt){sn.clearRect(0,0,W,H);sn.fillStyle='rgba(255,255,255,.7)';FL.forEach(function(f){f[1]+=f[3]*dt*.06*(1+f[2]/2);f[4]+=dt*.001;f[0]+=Math.sin(f[4])*.4;if(f[1]>H){f[1]=-5;f[0]=Math.random()*W;}sn.beginPath();sn.arc(f[0],f[1],f[2],0,7);sn.fill();});}
var START=[-46.8,48.6],END=[-72.5,52.4],LL=STOPS.map(function(s){return[s[2],s[1]];});
function lerp(a,b,f){return a+(b-a)*f;}
function ease(f){return f<.5?2*f*f:1-Math.pow(-2*f+2,2)/2;}
function mix(a,b,f){return[lerp(a[0],b[0],f),lerp(a[1],b[1],f)];}
function km(a,b){var R=6371,x=(b[0]-a[0])*Math.PI/180*Math.cos((a[1]+b[1])*Math.PI/360),y=(b[1]-a[1])*Math.PI/180;return R*Math.sqrt(x*x+y*y);}
function brg(a,b){var x=(b[0]-a[0])*Math.cos((a[1]+b[1])*Math.PI/360),y=b[1]-a[1];return Math.atan2(x,y)*180/Math.PI;}
function state(){var t=now(),t0=T0(),k=(t-t0)/STEP;
 if(t<t0-60*60000)return{ph:'pre',t:t,t0:t0,done:0};
 if(t<t0){var f=1-(t0-t)/(60*60000);return{ph:'app',t:t,t0:t0,done:0,ll:mix(START,LL[0],ease(f)),from:START,to:LL[0],g:ease(f),f:f,next:0};}
 var i=Math.floor(k),f=k-i;
 if(i>=N-1&&(i>N-1||f>DWELL)){var g=Math.min(1,(k-(N-1)-DWELL)/1.6);return{ph:'gone',t:t,t0:t0,done:N,ll:mix(LL[N-1],END,g),from:LL[N-1],to:END,g:g,hide:g>=1};}
 if(f<DWELL)return{ph:'stop',t:t,t0:t0,i:i,done:i+1,ll:LL[i].slice(),next:i+1,from:LL[i],to:LL[Math.min(i+1,N-1)],g:0};
 var g=ease((f-DWELL)/(1-DWELL));return{ph:'fly',t:t,t0:t0,i:i,done:i+1,next:i+1,ll:mix(LL[i],LL[i+1],g),from:LL[i],to:LL[i+1],g:g};}
function $(id){return document.getElementById(id);}
function dur(ms){var m=Math.max(0,Math.round(ms/60000)),h=Math.floor(m/60);m%=60;return(h?h+' h ':'')+m+' min';}
function where(S){var d=S.t0-S.t,h=d/3600000;
 if(S.t<Date.UTC(new Date(S.t0).getUTCFullYear(),11,24,10))return['Getting ready','The North Pole','The sleigh is being packed and the reindeer are warming up.'];
 if(h>16)return['Delivering presents','Asia & Australia','Santa’s working his way west, one time zone at a time.'];
 if(h>9)return['Delivering presents','Asia & the Middle East','Still a long way out, but he’s right on schedule.'];
 if(h>4)return['Delivering presents','Europe & Africa','Getting closer! Newfoundland is next once he crosses the Atlantic.'];
 if(h>2.5)return['Delivering presents','UK, Ireland & Portugal','Next stop after Europe: across the Atlantic toward us!'];
 if(h>1)return['Crossing the Atlantic','Iceland & Greenland','The sleigh is lining up for its first stop in North America.'];
 return['On approach','The Atlantic','First stop in North America: St. John’s!'];}
function rate(w){if(!w)return'';var p=(w.ph||'').toLowerCase(),g=w.g||w.ws||0;
 if(/freezing|ice|sleet/.test(p))return'🧊 Icy reins tonight! Slow and steady, Rudolph.';
 if(g>=70)return'💨 Rough ride! Hang on to that hat, Santa.';
 if(/fog|mist|haze/.test(p)||(w.vis!=null&&w.vis<2))return'🔴 Foggy! Rudolph’s nose is on high beam.';
 if(/rain|drizzle|shower/.test(p))return'☔ Soggy sleigh! Wet chimneys tonight.';
 if(/snow|flurr/.test(p))return'❄️ Perfect sleigh weather!';
 if(g>=45)return'🌬️ A little bumpy up there.';
 return'✨ Smooth flying!';}
function panel(S){var stat,wh,sub,wi=null;
 if(S.ph==='pre'){var a=where(S);stat=a[0];wh=a[1];sub=a[2]+' He reaches St. John’s in about '+dur(S.t0-S.t)+'.';wi=0;}
 else if(S.ph==='app'){stat='Almost here!';wh='Over the Atlantic';sub='Arriving in St. John’s in '+dur(S.t0-S.t)+'. First stop in North America!';wi=0;}
 else if(S.ph==='stop'){stat='Delivering presents in';wh=STOPS[S.i][0];sub=(S.i===0?'First stop in North America! ':'')+(S.i+1<N?'Next stop: '+STOPS[S.i+1][0]+', about '+tl(S.t0+(S.i+1)*STEP,isAST(STOPS[S.i+1])):'Last stop in Newfoundland and Labrador!');wi=S.i;}
 else if(S.ph==='fly'){stat='Flying to';wh=STOPS[S.next][0];sub='Arriving in about '+Math.max(1,Math.round((S.t0+S.next*STEP-S.t)/60000))+' min, '+tl(S.t0+S.next*STEP,isAST(STOPS[S.next]))+'. Just left '+STOPS[S.i][0]+'.';wi=S.next;}
 else{stat='Merry Christmas!';wh='Heading west';sub='Santa has visited every stop in Newfoundland and Labrador and is off across the rest of Canada. Sleep tight!';wi=N-1;}
 $('stat').textContent=stat;$('where').textContent=wh;$('where').style.fontSize=(wh.length>18?50:64)+'px';$('sub').textContent=sub;
 var s=STOPS[wi],w=WX[wi];$('wk').textContent='Flying weather · '+s[0];
 if(w){$('wt').textContent=Math.round(w.t)+'°';$('wfl').innerHTML=w.fl!=null&&Math.round(w.fl)!==Math.round(w.t)?'Feels like<br>'+Math.round(w.fl)+'°':'';
  $('wwind').textContent='Wind '+(w.wd?w.wd+' ':'')+Math.round(w.ws||0)+' km/h'+(w.g?', gusts '+Math.round(w.g):'');$('wph').textContent=w.ph||'';$('rate').textContent=rate(w);}
 var d=S.done||0;$('cnt').textContent=d+' of '+N;$('barf').style.width=(d/N*100)+'%';
 var L=[];for(var j=Math.max(0,d-4);j<d;j++)L.push('<b>✓</b> '+STOPS[j][0]+' <span style="opacity:.7">'+tl(S.t0+j*STEP,isAST(STOPS[j]))+'</span>');
 $('list').innerHTML=L.length?L.reverse().join('<br>'):'First stop: <b>St. John’s</b>, '+tl(S.t0,false);
 $('ck').textContent=new Intl.DateTimeFormat('en-US',{timeZone:TZ,hour:'numeric',minute:'2-digit'}).format(new Date(S.t));
 MK.forEach(function(m,j){m.className='mk'+(j<d?' done':'')+((S.ph==='stop'&&j===S.i)||(S.ph==='fly'&&j===S.next)?' cur':'');});}

mapboxgl.accessToken=TOKEN;
var PR=Math.max(0.5,Math.min(1.5,(window.devicePixelRatio||1)*SC));
try{Object.defineProperty(window,'devicePixelRatio',{configurable:true,get:function(){return PR;}});}catch(e){}
function goFlat(){if(!/flat=1/.test(location.search))location.replace(location.pathname+'?flat=1'+(location.search?'&'+location.search.slice(1):''));}
var map=new mapboxgl.Map({pixelRatio:PR,maxTileCacheSize:60,container:'map',style:'mapbox://styles/mapbox/standard-satellite',config:{basemap:{lightPreset:'night',showPlaceLabels:false,showPointOfInterestLabels:false,showRoadLabels:false,showTransitLabels:false}},
 center:[-58.5,51.2],zoom:5.2,pitch:50,bearing:0,interactive:false,attributionControl:true,fadeDuration:0,antialias:true,preserveDrawingBuffer:false});
var MK=[],ready=false;
map.getCanvas().addEventListener('webglcontextlost',goFlat);setTimeout(function(){if(!ready)goFlat();},25000);
map.on('style.load',function(){
 if(!map.getSource('mapbox-dem')){map.addSource('mapbox-dem',{type:'raster-dem',url:'mapbox://mapbox.mapbox-terrain-dem-v1',tileSize:512,maxzoom:14});map.setTerrain({source:'mapbox-dem',exaggeration:1.6});}
 map.setFog({range:[0.8,9],color:'#0b1b33','high-color':'#122a52','horizon-blend':0.12,'space-color':'#02060f','star-intensity':0.7});
 map.addSource('route',{type:'geojson',data:{type:'Feature',geometry:{type:'LineString',coordinates:[START].concat(LL)}}});
 map.addSource('done',{type:'geojson',data:{type:'Feature',geometry:{type:'LineString',coordinates:[START,START]}}});
 map.addLayer({id:'route',type:'line',source:'route',paint:{'line-color':'#ffffff','line-opacity':.45,'line-width':3,'line-dasharray':[2,3],'line-emissive-strength':1}});
 map.addLayer({id:'doneglow',type:'line',source:'done',paint:{'line-color':'#FFD86B','line-width':16,'line-blur':10,'line-opacity':.6,'line-emissive-strength':1}});
 map.addLayer({id:'doneline',type:'line',source:'done',paint:{'line-color':'#FFE38A','line-width':5,'line-emissive-strength':1}});
 STOPS.forEach(function(s,i){var el=document.createElement('div');el.className='mk';el.textContent=s[0].replace('Happy Valley-Goose Bay','Goose Bay');new mapboxgl.Marker({element:el,anchor:'bottom'}).setLngLat(LL[i]).addTo(map);MK.push(el);});
 ready=true;});
var santa=document.getElementById('santa'),lift=santa.querySelector('.lift'),cam=null,lastDone=-1,tick=0,prev=performance.now();
function camTarget(S){
 if(S.ph==='pre')return{c:LL[0],z:9.2,p:62,b:(S.t/1000*3)%360};
 if(S.ph==='gone'&&S.hide)return{c:[-59.2,51.0],z:5.15,p:45,b:Math.sin(S.t/60000)*20};
 var d=km(S.from,S.to),arc=Math.max(0,Math.min(3.2,Math.log2(Math.max(1,d)/25))),z=9.6-arc*Math.sin(Math.PI*S.g);
 if(S.ph==='app')z=lerp(6.4,9.6,S.f);
 var b=d>1?brg(S.from,S.to):(cam?cam.b:0);
 return{c:S.ll,z:z,p:S.ph==='app'?62:68,b:b};}
function angd(a,b){var x=((b-a+540)%360)-180;return x;}
function frame(ts){var dt=Math.min(100,ts-prev);prev=ts;snow(dt);
 if(ready){var S=state(),T=camTarget(S),k=1-Math.exp(-dt/650);
  if(!cam)cam={c:T.c.slice(),z:T.z,p:T.p,b:T.b};
  cam.c[0]+=(T.c[0]-cam.c[0])*Math.min(1,k*2.5);cam.c[1]+=(T.c[1]-cam.c[1])*Math.min(1,k*2.5);cam.z+=(T.z-cam.z)*k;cam.p+=(T.p-cam.p)*k;cam.b+=angd(cam.b,T.b)*k*.6;
  map.jumpTo({center:cam.c,zoom:cam.z,pitch:cam.p,bearing:cam.b,padding:{left:0,right:560,top:300,bottom:0}});
  if(S.ll&&!S.hide){var p=map.project(S.ll),bob=Math.sin(ts/420)*6,hgt=S.ph==='stop'?30:70;santa.style.display='block';
   var dx=S.to&&S.from?(map.project(S.to).x-map.project(S.from).x):1;santa.style.transform='translate('+p.x+'px,'+(p.y-hgt-bob)+'px)';lift.style.transform='scale('+(dx<-2?-1:1)+',1)';}
  else santa.style.display='none';
  if(++tick%15===1){panel(S);if(S.done!==lastDone||S.ph==='fly'||S.ph==='app'||S.ph==='gone'){var pts=S.ph==='pre'?[START,START]:[START].concat(LL.slice(0,S.done||0));if(S.ll)pts.push(S.ll);map.getSource('done').setData({type:'Feature',geometry:{type:'LineString',coordinates:pts}});lastDone=S.done;}}}
 requestAnimationFrame(frame);}
function J(u){return fetch(u,{cache:'no-store'}).then(function(r){if(!r.ok)throw r;return r.json();});}
function loadWx(){J(DATA_URL).then(function(d){(d.stops||[]).forEach(function(s,i){if(s.wx)WX[i]=s.wx;});setTimeout(loadWx,5*60000);}).catch(function(){setTimeout(loadWx,3000);});}
loadWx();requestAnimationFrame(frame);
map.on('error',function(e){console.log('maperr',e&&e.error&&e.error.message);});
setTimeout(function(){location.reload();},45*60000);window.SW_LOOP_SECONDS=60;
})();
</script></body></html>
SWSANTA3D;
}
