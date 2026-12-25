<?php
/**
 * Santa Tracker (Dec 24, 2026, Eddie): https://sheerrweather.ca/tv/santa/ (1920x1080, never cached, noindex)
 * 3D (CSS perspective) night map of NL; Santa follows midnight: St. John's first (11:00 PM NST), 5 min a stop, Lab City last.
 * Flying weather per stop = TWC observations/current (10-min transient sw_santa_wx, last good sw_santa_wx_last).
 * GET /wp-json/sw-tv/v1/santa, GET santa-loop[?format=text]. Page ?t=YYYY-MM-DDTHH:MM (NST) &speed=N to preview.
 * Since Dec 24, 2026 (Eddie: more like the NORAD tracker, for NL): sw_santa_html_globe() = Mapbox satellite globe + three.js sleigh and nine reindeer,
 * world run from 5:30 AM NST, NL run from 11:00 PM NST to 1:25 AM (Eddie, Dec 24: not 7 PM, later), carols media 5141, list of ~1,600 NL places (uploads/sw-cache/santa-places.json, admin POST santa-places). ?old=1 = the first 3D page, ?flat=1 = no WebGL.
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
		$r = rest_ensure_response( array( 'ok' => true, 'v' => 4, 'built' => $w['built'] ?? 0, 'stops' => $st ) );
		$r->header( 'Cache-Control', 'no-store' );
		$r->header( 'Access-Control-Allow-Origin', '*' );
		$r->header( 'X-LiteSpeed-Cache-Control', 'no-cache' );
		return $r;
	} ) );
	register_rest_route( 'sw-tv/v1', '/santa-places', array( 'methods' => 'POST', 'permission_callback' => function () { return current_user_can( 'manage_options' ); }, 'callback' => function ( $q ) {
		$p = json_decode( $q->get_body(), true );
		if ( ! is_array( $p ) || count( $p ) < 100 ) { return new WP_Error( 'bad', 'Need a list of [name, lat, lon].', array( 'status' => 400 ) ); }
		$u = wp_upload_dir( null, false );
		return array( 'ok' => false !== file_put_contents( $u['basedir'] . '/sw-cache/santa-places.json', wp_json_encode( $p, JSON_UNESCAPED_UNICODE ) ), 'n' => count( $p ) );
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
		array( '%GEO%', '%DATA%', '%MBTOKEN%', '%UP%' ),
		array( esc_url( set_url_scheme( $u['baseurl'], 'https' ) . '/sw-cache/hms-geo.json?v=1' ), esc_url( rest_url( 'sw-tv/v1/santa' ) ), esc_js( $tok ), esc_url( set_url_scheme( $u['baseurl'], 'https' ) . '/sw-cache/' ) ),
		$use3d ? ( empty( $_GET['old'] ) ? sw_santa_html_globe() : sw_santa_html3d() ) : sw_santa_html()
	); // phpcs:ignore
	exit;
}, 0 );

function sw_santa_html() {
	return <<<'SWSANTA'
<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,maximum-scale=1,viewport-fit=cover"><meta name="robots" content="noindex"><meta name="loop-seconds" content="60">
<title>Santa Tracker</title>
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
<div id="top"><img src="https://sheerrweather.ca/wp-content/uploads/2026/09/sheerr-weather-logo-white.webp" alt=""><div><div class="t"><b>Santa</b> Tracker</div><div class="s">Christmas Eve over Newfoundland &amp; Labrador</div></div></div>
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
function T0(){var d=new Date(now()),y=d.getUTCFullYear();if(d.getUTCMonth()<6)y--;return Date.UTC(y,11,24,27,5,0);}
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
<title>Santa Tracker</title>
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
<div id="top"><img src="https://sheerrweather.ca/wp-content/uploads/2026/09/sheerr-weather-logo-white.webp" alt=""><div><div class="t"><b>Santa</b> Tracker</div><div class="s">Christmas Eve over Newfoundland &amp; Labrador</div></div></div>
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
function T0(){var d=new Date(now()),y=d.getUTCFullYear();if(d.getUTCMonth()<6)y--;return Date.UTC(y,11,24,27,5,0);}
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

function sw_santa_html_globe() {
	return <<<'SWSANTAGLOBE'
<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><meta name="loop-seconds" content="60">
<title>Santa Tracker</title>
<link href="https://fonts.googleapis.com/css2?family=Barlow+Condensed:wght@600;700;800&family=Source+Sans+3:wght@600;700&display=swap" rel="stylesheet">
<link href="https://api.mapbox.com/mapbox-gl-js/v3.9.4/mapbox-gl.css" rel="stylesheet">
<script src="https://api.mapbox.com/mapbox-gl-js/v3.9.4/mapbox-gl.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/three.js/r128/three.min.js"></script>
<style>
*{margin:0;padding:0;box-sizing:border-box}
html,body{width:100%;height:100%;overflow:hidden;background:#030817}
#wrap{position:fixed;inset:0;overflow:hidden}
#stage{position:absolute;left:0;top:0;width:1920px;height:1080px;overflow:hidden;transform-origin:0 0;background:#030817;font-family:'Source Sans 3',sans-serif;color:#fff}
#map{position:absolute;inset:0}
.mapboxgl-ctrl-bottom-left,.mapboxgl-ctrl-bottom-right{bottom:0!important}.mapboxgl-ctrl-attrib{font-size:11px!important;opacity:.75}
#s3{position:absolute;left:0;top:0;width:1040px;height:740px;pointer-events:none}
#snow{position:absolute;inset:0;pointer-events:none}
#shade{position:absolute;inset:0;pointer-events:none;background:linear-gradient(180deg,rgba(3,8,23,.62) 0,rgba(3,8,23,0) 17%,rgba(3,8,23,0) 74%,rgba(3,8,23,.6) 100%)}
#top{position:absolute;left:44px;top:34px;display:flex;align-items:center;gap:24px}
#top img{height:78px}
#top .t{font:800 72px/1 'Barlow Condensed';letter-spacing:.01em;text-transform:uppercase;text-shadow:0 3px 14px rgba(0,0,0,.7)}
#top .t b{color:#FF5046}
#top .s{font:700 27px/1.1 'Barlow Condensed';letter-spacing:.1em;color:#FFDF85;text-transform:uppercase;margin-top:6px;text-shadow:0 2px 8px #000}
.k{font:700 25px/1 'Barlow Condensed';letter-spacing:.09em;text-transform:uppercase;color:#FFDF85}
#wx{position:absolute;right:40px;top:34px;width:372px;border-radius:18px;background:rgba(8,24,48,.88);border:2px solid rgba(255,255,255,.22);padding:18px 22px 14px;height:250px}
#wx.sw .p,#wx.sw .r,#wx.sw #rate{animation:wxin .5s ease-out}@keyframes wxin{from{opacity:0;transform:translateY(8px)}to{opacity:1;transform:none}}
#wx .p{font:800 36px/36px 'Barlow Condensed';text-transform:uppercase;margin-top:7px;white-space:nowrap}
#wx .r{display:flex;align-items:center;gap:18px;margin-top:6px}
#wt{font:800 78px/1 'Barlow Condensed'}
#wd{font:600 24px/1.25 'Source Sans 3';color:#DCE9F4}
#rate{font:700 25px/1.2 'Source Sans 3';margin-top:6px}
#hud{position:absolute;left:40px;right:40px;bottom:30px;height:200px;display:flex;border-radius:20px;overflow:hidden;border:2px solid rgba(255,255,255,.3);box-shadow:0 14px 44px rgba(0,0,0,.55)}
#hud>div{padding:22px 28px 0;background:rgba(8,24,48,.92);border-right:2px solid rgba(255,255,255,.14);overflow:hidden;white-space:nowrap}
#hud>div:last-child{border:0}
#hud #hn{background:linear-gradient(180deg,#D62B25,#A81718)}#hn .k{color:#FFE9B0}
.v{font:800 58px/1 'Barlow Condensed';margin-top:12px;font-variant-numeric:tabular-nums;transform-origin:0 60%;display:inline-block}
.d{font:600 26px/1.2 'Source Sans 3';color:#DCE9F4;margin-top:9px;font-variant-numeric:tabular-nums}#hn .d{color:#fff}
.bar{height:16px;border-radius:8px;background:rgba(255,255,255,.18);overflow:hidden;margin-top:9px}.bar i{display:block;height:100%;width:0;background:linear-gradient(90deg,#FF5046,#FFDF85)}
#deer{position:absolute;left:40px;top:176px;width:236px;border-radius:18px;background:rgba(8,24,48,.8);border:2px solid rgba(255,255,255,.22);padding:18px 22px 12px}
#deer div.n{font:800 33px/1 'Barlow Condensed';letter-spacing:.02em;padding:8px 0 8px 32px;position:relative;text-transform:uppercase}
#deer div.n::before{content:'';position:absolute;left:4px;top:16px;width:15px;height:15px;border-radius:50%;background:#C98A4E}
#deer div.n.on{color:#FFDF85}#deer div.n:last-child::before{background:#FF2418;box-shadow:0 0 12px 5px rgba(255,50,30,.75)}
#list{position:absolute;right:40px;top:300px;bottom:252px;width:372px;border-radius:18px;background:rgba(8,24,48,.88);border:2px solid rgba(255,255,255,.22);overflow:hidden}
#lh{padding:16px 22px 12px;border-bottom:2px solid rgba(255,255,255,.18)}#lh .c{font:600 21px/1.2 'Source Sans 3';color:#DCE9F4;margin-top:6px}
#lv{position:absolute;left:0;right:0;top:80px;bottom:0;overflow:hidden}#lr{position:absolute;left:0;right:0;top:0;will-change:transform}
.row{position:absolute;left:0;right:0;height:40px;padding:0 20px;display:flex;align-items:center;gap:10px;font:700 26px/1 'Barlow Condensed';letter-spacing:.01em}
.row span{flex:1;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}.row i{font:600 20px/1 'Source Sans 3';color:#BFD2E2;white-space:nowrap}
.row small{font-size:.74em;font-weight:600;opacity:.85}.row.v0{color:#FFDF85}.row.v0 i{color:#FFDF85}.row.nw{background:linear-gradient(90deg,#D62B25,#A81718);color:#fff}.row.nw i{color:#fff}
#foot{position:absolute;left:130px;bottom:5px;font:600 15px/1.2 'Source Sans 3';color:rgba(255,255,255,.75);text-shadow:0 1px 3px #000}
</style></head><body><div id="wrap"><div id="stage">
<div id="map"></div><canvas id="arc" width="1920" height="1000" style="position:absolute;left:0;top:0;pointer-events:none;opacity:0"></canvas><div id="shade"></div><canvas id="s3" width="1040" height="740"></canvas><canvas id="snow" width="1920" height="1080"></canvas>
<div id="top"><img src="https://sheerrweather.ca/wp-content/uploads/2026/09/sheerr-weather-logo-white.webp" alt=""><div><div class="t"><b>Santa</b> Tracker</div><div class="s" id="ts">Newfoundland &amp; Labrador</div></div></div>
<div id="deer"><div class="k">The team</div></div>
<div id="list"><div id="lh"><div class="k">Santa’s N.L. list</div><div class="c" id="lc">Loading…</div></div><div id="lv"><div id="lr"></div></div></div>
<div id="wx"><div class="k">Santa’s flying weather</div><div class="p" id="wp">St. John’s</div><div class="r"><div id="wt">--</div><div id="wd"></div></div><div id="rate"></div></div>
<div id="dly" style="display:none;position:absolute;left:316px;width:1152px;top:176px;padding:15px 24px 17px;border-radius:16px;background:linear-gradient(180deg,#FFD84F,#F2B92B);color:#2A2100;text-align:center;box-shadow:0 10px 30px rgba(0,0,0,.45)"><div style="font:800 42px/1 'Barlow Condensed';text-transform:uppercase" id="dl1"></div><div style="font:700 25px/1.2 'Source Sans 3';margin-top:7px" id="dl2"></div></div>
<div id="hud">
<div style="width:410px"><div class="k">Santa last seen</div><div class="v" id="v1"></div><div class="d" id="d1"></div></div>
<div style="width:520px" id="hn"><div class="k" id="k2">Heading to</div><div class="v" id="v2"></div><div class="d" id="d2"></div></div>
<div style="width:460px"><div class="k" id="k3">Gifts delivered</div><div class="v" id="v3"></div><div class="d" id="d3"></div></div>
<div style="flex:1"><div class="k" id="k4"></div><div class="v" id="v4"></div><div class="d" id="d4"></div><div class="bar" id="b4"><i></i></div></div>
</div>
<div id="foot">Just for fun: Santa’s route, times and gift counts are Sheerr Weather’s best guess. Weather: The Weather Company.</div>
</div></div><script>
(function(){
var DATA_URL='%DATA%',UP='%UP%',TOKEN='%MBTOKEN%',TZ='America/St_Johns',W=1920,H=1080;
var q=new URLSearchParams(location.search),$=function(i){return document.getElementById(i);},stg=$('stage'),SC=1;
function goOld(x){q.delete('old');q.delete('flat');q.set(x,'1');location.replace(location.pathname+'?'+q);}
function fit(){var vw=innerWidth,vh=innerHeight;SC=Math.min(vw/W,vh/H);stg.style.transform='translate('+(vw-W*SC)/2+'px,'+(vh-H*SC)/2+'px) scale('+SC+')';}
fit();addEventListener('resize',fit);
if(!window.mapboxgl||!mapboxgl.supported()||!window.THREE||TOKEN.slice(0,3)!=='pk.'){goOld('flat');return;}
var speed=+q.get('speed')||1,t0r=Date.now(),t0s=q.get('t')?Date.parse(q.get('t')+':00-03:30'):Date.now();
function now(){return t0s+(Date.now()-t0r)*speed;}
var HR=3600000,MIN=60000,NLD=[["St. John’s",47.56,-52.71],["Ferryland",47.02,-52.89],["Carbonear",47.74,-53.21],["Placentia",47.24,-53.96],["Clarenville",48.16,-53.97],["Bonavista",48.65,-53.11],["Marystown",47.17,-55.15],["Harbour Breton",47.48,-55.8],["Gander",48.95,-54.61],["Twillingate",49.65,-54.76],["Grand Falls-Windsor",48.93,-55.66],["Baie Verte",49.93,-56.19],["St. Anthony",51.37,-55.58],["Port Saunders",50.64,-57.3],["Rocky Harbour",49.65,-57.91],["Deer Lake",49.17,-57.43],["Corner Brook",48.95,-57.95],["Stephenville",48.55,-58.58],["Burgeo",47.6,-57.62],["Port aux Basques",47.57,-59.14],["L’Anse-au-Loup",51.52,-56.83],["Mary’s Harbour",52.31,-55.84],["Cartwright",53.71,-57.02],["Rigolet",54.18,-58.43],["Happy Valley-Goose Bay",53.3,-60.42],["Makkovik",55.08,-59.17],["Hopedale",55.46,-60.21],["Nain",56.54,-61.69],["Churchill Falls",53.53,-63.97],["Labrador City",52.94,-66.91]];
/* world lead-in: hours UTC on Dec 24, near local midnight */
var WLD=[["The North Pole",84,-60,9],["Kiritimati",1.87,-157.4,10],["Samoa",-13.83,-171.77,10.6],["Tonga",-21.14,-175.2,11],["Auckland",-36.85,174.76,11.3],["Christchurch",-43.53,172.64,11.6],["Fiji",-18.14,178.44,12],["Marshall Islands",7.1,171.38,12.4],["Solomon Islands",-9.43,159.95,12.8],["Sydney",-33.87,151.21,13.1],["Melbourne",-37.81,144.96,13.35],["Adelaide",-34.93,138.6,13.6],["Brisbane",-27.47,153.03,14],["Papua New Guinea",-9.44,147.18,14.35],["Guam",13.44,144.79,14.7],["Tokyo",35.68,139.69,15.05],["Seoul",37.57,126.98,15.35],["Manila",14.6,120.98,15.8],["Perth",-31.95,115.86,16.2],["Singapore",1.35,103.82,16.5],["Hong Kong",22.32,114.17,16.75],["Ulaanbaatar",47.9,106.9,17],["Hanoi",21.03,105.85,17.3],["Bangkok",13.76,100.5,17.55],["Dhaka",23.81,90.41,18],["Kathmandu",27.72,85.32,18.25],["New Delhi",28.61,77.21,18.5],["Sri Lanka",6.93,79.86,18.8],["Mumbai",19.08,72.88,19.05],["Tashkent",41.3,69.24,19.4],["Dubai",25.2,55.27,20],["Tbilisi",41.72,44.83,20.3],["Nairobi",-1.29,36.82,20.8],["Madagascar",-18.88,47.5,21.1],["Istanbul",41.01,28.98,21.5],["Bethlehem",31.7,35.2,21.8],["Cairo",30.04,31.24,22],["Athens",37.98,23.73,22.2],["Helsinki",60.17,24.94,22.4],["Cape Town",-33.92,18.42,22.75],["Lagos",6.52,3.38,23.05],["Rome",41.9,12.5,23.25],["Berlin",52.52,13.4,23.4],["Paris",48.86,2.35,23.55],["Madrid",40.42,-3.7,23.7],["London",51.51,-.13,24],["Dublin",53.35,-6.26,24.2],["Lisbon",38.72,-9.14,24.4],["Reykjavik",64.15,-21.94,24.8],["The Azores",37.74,-25.67,25.2],["Greenland",64.18,-51.7,26]];
var yr=(function(){var d=new Date(now());return d.getUTCMonth()<6?d.getUTCFullYear()-1:d.getUTCFullYear();})(),D0=Date.UTC(yr,11,24),T0=D0+(27+5/60)*HR,TOLD=D0+26.5*HR,STEP=5*MIN;/* same pace as before until 15.638 UTC, then slower so he lands at 11 PM NST */function wh(h){return h<=17.956?9+(h-9)*12.6/17:15.638+(h-17.956)*(25.6-15.638)/(26-17.956);}
var E=WLD.map(function(w){return{n:w[0],ll:[w[2],w[1]],t:D0+wh(w[3])*HR,nl:-1};}).concat(NLD.map(function(s,i){return{n:s[0],ll:[s[2],s[1]],t:T0+i*STEP,nl:i};}));
/* after Labrador City he keeps going across the rest of Canada (Eddie, Dec 24, 2026), Vancouver last at 3:30 AM NST = midnight there */
var CAN=[["Charlottetown",46.24,-63.13],["Halifax",44.65,-63.58],["Fredericton",45.96,-66.64],["Quebec City",46.81,-71.21],["Montreal",45.51,-73.57],["Ottawa",45.42,-75.7],["Toronto",43.65,-79.38],["Iqaluit",63.75,-68.52],["Winnipeg",49.9,-97.14],["Regina",50.45,-104.62],["Saskatoon",52.13,-106.67],["Edmonton",53.55,-113.49],["Calgary",51.05,-114.07],["Yellowknife",62.45,-114.37],["Whitehorse",60.72,-135.06],["Victoria",48.43,-123.37],["Vancouver",49.28,-123.12]],NLE=E.length-1,TC=E[NLE].t+2*STEP;
E=E.concat(CAN.map(function(s,i){return{n:s[0],ll:[s[2],s[1]],t:TC+i*STEP,nl:-1,ca:1};}));
var NW0=WLD.length,NE=E.length,TEND=E[NE-1].t+2*MIN,OUT=[-123,84];
/* unwrap longitudes so the path never jumps across the date line */
for(var i=1;i<NE;i++){while(E[i].ll[0]-E[i-1].ll[0]>180)E[i].ll[0]-=360;while(E[i].ll[0]-E[i-1].ll[0]<-180)E[i].ll[0]+=360;}
var R=Math.PI/180;
/* weather delay (Eddie, Dec 24, 2026): too clear, so he flies an airplane holding pattern (right turns) off the Avalon from TH to TX, then lands at T0 */
var TH=D0+26.43*HR,TX=T0-5*MIN,HL=230,HR_=62,HC=[E[NW0].ll[0]+3.75,47.95],HP=2*HL+2*Math.PI*HR_,HX=2*HL+Math.PI*HR_,HN=Math.round((TX-TH)/130000);
function hxy(x,y){return[HC[0]+x/(111.2*Math.cos(HC[1]*Math.PI/180)),HC[1]+y/111.2];}
function hat_(s){s=((s%HP)+HP)%HP;var a,A=Math.PI*HR_;if(s<HL)return hxy(-HL/2+s,HR_);s-=HL;if(s<A){a=s/HR_;return hxy(HL/2+Math.sin(a)*HR_,Math.cos(a)*HR_);}s-=A;if(s<HL)return hxy(HL/2-s,-HR_);a=(s-HL)/HR_;return hxy(-HL/2-Math.sin(a)*HR_,-Math.cos(a)*HR_);}
function hs(t){return(HN*HP+HX)*(t-TH)/(TX-TH);}
function hturn(s){s=((s%HP)+HP)%HP;return(s>HL&&s<HL+Math.PI*HR_)||s>HX?1:0;}
var HIN=hat_(0),HOUT=hat_(HX);
function gc(a,b,f){var la=a[1]*R,lo=a[0]*R,lb=b[1]*R,l2=b[0]*R,A=[Math.cos(la)*Math.cos(lo),Math.cos(la)*Math.sin(lo),Math.sin(la)],B=[Math.cos(lb)*Math.cos(l2),Math.cos(lb)*Math.sin(l2),Math.sin(lb)],w=Math.acos(Math.min(1,A[0]*B[0]+A[1]*B[1]+A[2]*B[2]));
 if(w<1e-6)return a.slice();var s=Math.sin(w),p=Math.sin((1-f)*w)/s,r=Math.sin(f*w)/s,x=p*A[0]+r*B[0],y=p*A[1]+r*B[1],z=p*A[2]+r*B[2],lon=Math.atan2(y,x)/R,ref=a[0]+(b[0]-a[0])*f;while(lon-ref>180)lon-=360;while(lon-ref<-180)lon+=360;return[lon,Math.atan2(z,Math.hypot(x,y))/R];}
function km(a,b){var c=Math.sin(a[1]*R)*Math.sin(b[1]*R)+Math.cos(a[1]*R)*Math.cos(b[1]*R)*Math.cos((b[0]-a[0])*R);return 6371*Math.acos(Math.max(-1,Math.min(1,c)));}
function brg(a,b){var d=(b[0]-a[0])*R,y=Math.sin(d)*Math.cos(b[1]*R),x=Math.cos(a[1]*R)*Math.sin(b[1]*R)-Math.sin(a[1]*R)*Math.cos(b[1]*R)*Math.cos(d);return Math.atan2(y,x)/R;}
function ease(f){return f<.5?2*f*f:1-Math.pow(-2*f+2,2)/2;}function lerp(a,b,f){return a+(b-a)*f;}
/* state: i = last stop reached (-1 before 5:30 AM), leg to i+1 */
function state(){var t=now();if(t<E[0].t)return{ph:'pre',t:t,i:-1,g:0,ll:E[0].ll,a:E[0].ll,b:E[1].ll};
 if(t>=TEND){var g=Math.min(1,(t-TEND)/(8*MIN));return{ph:g<1?'out':'done',t:t,i:NE-1,g:g,ll:gc(E[NE-1].ll,OUT,g),a:E[NE-1].ll,b:OUT};}
 if(t>=E[NW0-1].t&&t<T0){var gl=E[NW0-1],sj=E[NW0];if(t<TH){var g0=(t-gl.t)/(TH-gl.t);if(g0>=.12){g0=(g0-.12)/.88;return{ph:'fly',dl:1,t:t,i:NW0-1,g:g0,ll:gc(gl.ll,HIN,g0),a:gl.ll,b:HIN};}}
  else if(t<TX){var z=hs(t),p=hat_(z);return{ph:'hold',dl:1,t:t,i:NW0-1,g:.5,s:z,ll:p,a:gl.ll,b:HIN,h:brg(p,hat_(z+3)),tn:hturn(z)};}
  else{var g1=ease((t-TX)/(T0-TX));return{ph:'fly',dl:2,t:t,i:NW0-1,g:g1,ll:gc(HOUT,sj.ll,g1),a:HOUT,b:sj.ll};}}
 var i=0;while(i<NE-1&&E[i+1].t<=t)i++;var A=E[i],B=E[i+1];if(!B)return{ph:'stop',t:t,i:i,g:0,ll:A.ll,a:A.ll,b:OUT};
 var CZ=A.nl>=0||A.ca,dw=CZ?.3:.12,f=(t-A.t)/(B.t-A.t);if(f<dw)return{ph:'stop',t:t,i:i,g:0,f:f/dw,ll:A.ll,a:A.ll,b:B.ll};
 var g=CZ?ease((f-dw)/(1-dw)):(f-dw)/(1-dw);return{ph:'fly',t:t,i:i,g:g,ll:gc(A.ll,B.ll,g),a:A.ll,b:B.ll};}
function isAST(l){return l[1]>51.6&&l[0]<-57.1;}
function tl(ts,ast){return new Intl.DateTimeFormat('en-US',{timeZone:ast?'America/Goose_Bay':TZ,hour:'numeric',minute:'2-digit'}).format(ts)+(ast?' AST':' NST');}
function cd(ms){var s=Math.max(0,Math.round(ms/1000)),h=Math.floor(s/3600),m=Math.floor(s/60)%60;s%=60;return(h?h+':'+('0'+m).slice(-2):m)+':'+('0'+s).slice(-2);}
function set(id,x){var e=$(id);if(e.textContent!==x){e.textContent=x;if(e.className==='v'){e.style.transform='';var mx=e.parentNode.clientWidth-56,w=e.offsetWidth;if(w>mx)e.style.transform='scale('+mx/w+')';}}}
/* gifts: made up; world total climbs through the night, NL's own count during the NL run */
function gifts(S){var TF=D0+26.3*HR;if(S.t>TF)S={t:TF};var kt=D0+15.638*HR,p=S.t<kt?0.46218*(S.t-E[1].t)/(kt-E[1].t):0.46218+0.53782*(S.t-kt)/(TOLD-kt);return Math.max(0,Math.min(1,p))*5231477806;}
var WX={},PL=[],PLN=0;
function rate(w){var p=(w.ph||'').toLowerCase(),g=w.g||w.ws||0;
 if(/freezing|ice|sleet/.test(p))return'🧊 Icy reins! Slow and steady, Rudolph.';if(g>=70)return'💨 Rough ride! Hang on to that hat.';
 if(/fog|mist|haze/.test(p)||(w.vis!=null&&w.vis<2))return'🔴 Foggy! Rudolph’s nose is on high.';if(/rain|drizzle|shower/.test(p))return'☔ Soggy sleigh tonight!';
 if(/snow|flurr/.test(p))return'❄️ Perfect sleigh weather!';if(g>=45)return'🌬️ A little bumpy up there.';return'✨ Smooth flying!';}
var WN={N:'north',S:'south',E:'east',W:'west',NE:'northeast',NW:'northwest',SE:'southeast',SW:'southwest',NNE:'north',ENE:'east',ESE:'east',SSE:'south',SSW:'south',WSW:'west',WNW:'west',NNW:'north'};
var WXI=-1;
function panel(S){var L=E[S.i],nx=E[S.i+1],inNL=S.t>=T0,ca=S.i>NLE&&S.ph!=='done',cn=S.i-NLE,n=inNL?(S.i>NLE?30:Math.min(30,(L.nl<0?0:L.nl+1))):0,wi;
 if(S.ph==='pre'){set('v1','The North Pole');set('d1','Packing the sleigh');set('k2','Takes off in');set('v2',cd(E[0].t-S.t));set('d2','The reindeer are warming up');}
 else{set('v1',L.n);set('d1',(S.i?'Visited at ':'Took off at ')+tl(L.t,L.nl>=0&&isAST(L.ll)));
  if(S.ph==='hold'){set('v1','Off Newfoundland');set('d1','Circling east of St. John’s');set('k2','Holding pattern');set('v2','Cleared for 11:30');set('d2','Starts his approach in '+cd(TX-S.t));}
  else if(S.dl===2){set('v1','Off Newfoundland');set('d1','Cleared by Elf ATC');set('k2','On approach to');set('v2','St. John’s');set('d2','Arriving in '+cd(T0-S.t));}
  else if(S.dl===1&&S.ph==='fly'){set('k2','Weather delay: too clear!');set('v2','Rerouted offshore');set('d2','Entering a holding pattern');}
  else if(S.ph==='stop'&&S.i>0){set('k2','Delivering gifts in');set('v2',L.n);set('d2',nx?'Next stop: '+nx.n:'Last stop of the night!');}
  else if(nx&&S.ph==='fly'){set('k2','Heading to');set('v2',nx.n);set('d2','Arriving in '+cd(nx.t-S.t));}
  else if(nx){set('k2','Heading to');set('v2',nx.n);set('d2','Arriving in '+cd(nx.t-S.t));}
  else{set('k2','Merry Christmas!');set('v2','Heading home');set('d2','Back to the North Pole. Sleep tight!');}}
 set('v3',Math.floor(gifts(S)+(inNL?PLN*617+n*2203+Math.round(36800000*Math.max(0,Math.min(1,(S.t-TC)/(E[NE-1].t+2*MIN-TC)))):0)).toLocaleString('en-US'));set('d3',inNL?PLN.toLocaleString('en-US')+' N.L. places visited':(S.dl?'On hold until 11:35 PM':'And counting!'));$('dly').style.display=S.dl?'':'none';var gr=S.dl===2;$('dly').style.background=gr?'linear-gradient(180deg,#23B35B,#0F7F3C)':'linear-gradient(180deg,#FFD84F,#F2B92B)';$('dly').style.color=gr?'#fff':'#2A2100';$('hn').style.background=gr?'linear-gradient(180deg,#23B35B,#0F7F3C)':'';if(S.dl){set('dl1',S.dl===2?'Elf ATC has released Santa!':'Elf ATC has cleared Santa for 11:30 PM!');set('dl2',S.dl===2?'He’s on his approach to Newfoundland. First gifts in St. John’s at 11:35 PM.':'The delay is clearing up! He starts his approach at 11:30 and lands in St. John’s at 11:35 PM.');}
 if(!inNL){set('k4','Lands in Newfoundland');set('v4',cd(T0-S.t));set('d4',(S.dl?'New time: ':'First stop: ')+'St. John’s, '+tl(T0));$('b4').style.display='none';}
 else if(ca){set('k4','Across Canada');set('v4',cn+' of '+CAN.length);set('d4',cn<CAN.length?'Last stop: Vancouver':'All done!');$('b4').style.display='';$('b4').firstChild.style.width=cn/CAN.length*100+'%';}
 else{set('k4','N.L. stops');set('v4',n+' of 30');set('d4',n<30?'Last stop: Labrador City':'All done!');$('b4').style.display='';$('b4').firstChild.style.width=n/30*100+'%';}
 if(!inNL||S.i>NLE||(S.i===NLE&&S.ph==='fly')){wi=Math.floor(Date.now()/8000)%NLD.length;for(var z=0;z<NLD.length&&!WX[wi];z++)wi=(wi+1)%NLD.length;}/* before he lands: every stop's weather in turn, 8 s each */
 else wi=Math.max(0,S.ph==='fly'?nx.nl:L.nl);
 if(wi!==WXI){WXI=wi;var we=$('wx');we.classList.remove('sw');void we.offsetWidth;we.classList.add('sw');$('wp').style.fontSize=NLD[wi][0].length>19?'31px':'';}
 set('wp',NLD[wi][0]);var w=WX[wi];
 if(w){set('wt',Math.round(w.t)+'°');$('wd').innerHTML=(w.ph||'')+'<br>Wind '+(w.ws?(WN[w.wd]||'')+' '+Math.round(w.ws)+'&nbsp;km/h':'calm');set('rate',S.dl===1&&/clear|fair|sunny/i.test(w.ph||'')?'👀 Too clear! He’d be spotted.':rate(w));}
 set('ts','Newfoundland & Labrador · '+tl(S.t));}
/* ---------- snow ---------- */
var sn=$('snow').getContext('2d'),FL=[];for(i=0;i<110;i++)FL.push([Math.random()*W,Math.random()*H,Math.random()*2.2+.8,Math.random()*.6+.3,Math.random()*6.28]);
function snow(dt){sn.clearRect(0,0,W,H);sn.fillStyle='rgba(255,255,255,.8)';sn.beginPath();FL.forEach(function(f){f[1]+=f[3]*dt*.06*(1+f[2]/2);f[4]+=dt*.001;f[0]+=Math.sin(f[4])*.4;if(f[1]>H){f[1]=-5;f[0]=Math.random()*W;}sn.moveTo(f[0]+f[2],f[1]);sn.arc(f[0],f[1],f[2],0,7);});sn.fill();}
/* ---------- 3D sleigh ---------- */
var T3=THREE,s3=$('s3'),rn=new T3.WebGLRenderer({canvas:s3,alpha:true,antialias:true});rn.setPixelRatio(1);rn.setSize(1040,740,false);rn.outputEncoding=T3.sRGBEncoding;
var sc=new T3.Scene(),cm=new T3.PerspectiveCamera(24,1040/740,1,200),team=new T3.Group();sc.add(team);
sc.add(new T3.HemisphereLight(0xffffff,0x93a4c8,1.15));var sun=new T3.DirectionalLight(0xfff2d8,1.5);sun.position.set(-6,14,9);sc.add(sun);
function M(c,o){return new T3.MeshStandardMaterial(Object.assign({color:new T3.Color(c).convertSRGBToLinear(),roughness:.65,metalness:0},o||{}));}
var mB=M(0x9a6236),mD=M(0x6d4122),mA=M(0xe0c391),mG=M(0xffc845,{metalness:.35,roughness:.35}),mR=M(0xd8201f,{roughness:.4}),mW=M(0xffffff),mS=M(0xf3c09a),mK=M(0x23262b),mT=M(0x8a5a2b);
function mesh(g,m,x,y,z,sx,sy,sz){var o=new T3.Mesh(g,m);o.position.set(x||0,y||0,z||0);if(sx)o.scale.set(sx,sy,sz);return o;}
var sph=new T3.SphereGeometry(1,18,14);
function rod(a,b,r,m,r2){var A=new T3.Vector3().fromArray(a),B=new T3.Vector3().fromArray(b),d=B.clone().sub(A),o=new T3.Mesh(new T3.CylinderGeometry(r2||r,r,d.length(),9),m);o.position.copy(A).add(B).multiplyScalar(.5);o.quaternion.setFromUnitVectors(new T3.Vector3(0,1,0),d.normalize());return o;}
var LEGS=[];
function deer(x,z,ru,ph){var g=new T3.Group();g.position.set(x,0,z);
 g.add(mesh(sph,mB,0,1.25,0,.72,.36,.31),mesh(sph,mD,-.72,1.42,0,.16,.12,.1),rod([.5,1.35,0],[.92,1.98,0],.2,mB,.14),mesh(sph,mB,1.05,2.08,0,.27,.19,.17),mesh(sph,mD,1.27,2.0,0,.15,.11,.11));
 g.add(mesh(sph,ru?new T3.MeshBasicMaterial({color:0xff2418}):mK,1.42,2.03,0,ru?.12:.055,ru?.12:.055,ru?.12:.055));
 [-1,1].forEach(function(s){g.add(rod([.95,2.2,s*.08],[.72,2.75,s*.34],.035,mA),rod([.72,2.75,s*.34],[.95,3.1,s*.42],.028,mA),rod([.82,2.5,s*.22],[1.08,2.72,s*.3],.026,mA),mesh(sph,mB,.88,2.2,s*.2,.05,.06,.12),mesh(sph,mK,1.17,2.13,s*.13,.03,.03,.03));
  [[.45,0],[-.48,Math.PI]].forEach(function(l){var L=new T3.Group();L.position.set(l[0],1.1,s*.17);L.add(rod([0,0,0],[.05,-.52,0],.09,mB,.06),rod([.05,-.5,0],[-.05,-1,0],.055,mD,.045),mesh(sph,mK,-.03,-1.02,0,.08,.05,.06));L.userData=[l[1]+(s>0?.5:0)+ph,l[0]>0?1:-1];LEGS.push(L);g.add(L);});});
 g.add(mesh(new T3.TorusGeometry(.34,.045,8,20),mG,.42,1.28,0),mesh(new T3.TorusGeometry(.35,.04,8,20),mR,.0,1.25,0));g.children.slice(-2).forEach(function(o){o.rotation.y=Math.PI/2;});
 if(ru){var c=document.createElement('canvas');c.width=c.height=64;var x2=c.getContext('2d'),gr=x2.createRadialGradient(32,32,0,32,32,32);gr.addColorStop(0,'rgba(255,90,70,1)');gr.addColorStop(.3,'rgba(255,40,25,.65)');gr.addColorStop(1,'rgba(255,30,20,0)');x2.fillStyle=gr;x2.fillRect(0,0,64,64);var s=new T3.Sprite(new T3.SpriteMaterial({map:new T3.CanvasTexture(c),transparent:true,depthWrite:false}));s.position.set(1.5,2.03,0);s.scale.set(1.3,1.3,1);g.add(s);RUD=s;}
 return g;}
var RUD=null,DE=[];[0,1,2,3].forEach(function(r){[-1,1].forEach(function(s){var d=deer(-.3+r*2.75,s*1.0+(r%2?.1:0),false,r*.7+s*.3);DE.push(d);team.add(d);});});var ru=deer(10.7,0,true,1);DE.push(ru);team.add(ru);
[-1,1].forEach(function(s){team.add(rod([-3.0,1.25,s*.55],[8.2,1.35,s*.55],.035,mG),rod([8.2,1.35,s*.55],[10.7,1.35,s*.3],.035,mG));});
/* sleigh */
var SL=new T3.Group();team.add(SL);var sh=new T3.Shape();sh.moveTo(-6.6,2.55);sh.bezierCurveTo(-6.9,1.6,-6.5,.75,-5.7,.7);sh.lineTo(-3.7,.7);sh.bezierCurveTo(-2.9,.75,-2.6,1.3,-2.75,1.95);sh.bezierCurveTo(-3.0,2.1,-3.3,1.55,-3.8,1.5);sh.lineTo(-4.9,1.5);sh.bezierCurveTo(-5.5,1.6,-5.7,2.3,-6.6,2.55);
var bd=new T3.Mesh(new T3.ExtrudeGeometry(sh,{depth:1.7,bevelEnabled:true,bevelSize:.07,bevelThickness:.07,bevelSegments:3,curveSegments:18}),mR);bd.position.z=-.85;SL.add(bd);
var top3=[[-6.65,2.58],[-6.2,2.35],[-5.75,1.95],[-5.3,1.6],[-4.8,1.52],[-3.9,1.52],[-3.35,1.72],[-2.75,2.02]];
[-1,1].forEach(function(s){SL.add(new T3.Mesh(new T3.TubeGeometry(new T3.CatmullRomCurve3(top3.map(function(p){return new T3.Vector3(p[0],p[1]+.03,s*.93);})),40,.06,8),mG));
 SL.add(new T3.Mesh(new T3.TubeGeometry(new T3.CatmullRomCurve3([[-7,.12],[-6.5,.02],[-4.5,0],[-2.9,.02],[-2.1,.25],[-1.75,.75],[-2.05,1.1],[-2.3,.9]].map(function(p){return new T3.Vector3(p[0],p[1],s*.78);})),50,.065,8),mG));
 [-5.9,-3.6].forEach(function(x){SL.add(rod([x,.72,s*.75],[x,.02,s*.78],.05,mG));});});
SL.add(mesh(sph,mT,-5.55,2.35,0,.95,1.0,.82),mesh(sph,mT,-5.6,3.25,0,.28,.3,.28),mesh(new T3.TorusGeometry(.26,.06,8,18),mG,-5.6,3.12,0));SL.children[SL.children.length-1].rotation.x=Math.PI/2;
function gift(c,rb,s){var g=new T3.Group();g.add(new T3.Mesh(new T3.BoxGeometry(1,1,1),M(c,{roughness:.45})),new T3.Mesh(new T3.BoxGeometry(1.03,1.03,.2),M(rb)),new T3.Mesh(new T3.BoxGeometry(.2,1.03,1.03),M(rb)),mesh(sph,M(rb),-.16,.6,0,.2,.13,.1),mesh(sph,M(rb),.16,.6,0,.2,.13,.1));g.scale.setScalar(s);return g;}
[[0x1f8f4a,0xffffff,.55,-6.1,2.95,.5],[0x2f7fe0,0xffdf85,.5,-6.05,2.9,-.5],[0xf0a020,0xd8201f,.45,-5.05,2.95,-.5]].forEach(function(a){var g=gift(a[0],a[1],a[2]);g.position.set(a[3],a[4],a[5]);g.rotation.set(.2,a[5]*2,.15);SL.add(g);});
/* Santa */
SL.add(mesh(sph,mR,-4.05,2.1,0,.55,.68,.55),mesh(new T3.TorusGeometry(.55,.075,8,22),mK,-4.05,1.95,0),mesh(sph,mS,-3.98,2.98,0,.33,.35,.32),mesh(sph,mW,-3.84,2.74,0,.3,.36,.3),mesh(sph,mS,-3.62,2.98,0,.07,.06,.06),mesh(sph,mW,-3.68,2.86,0,.08,.05,.2),mesh(new T3.TorusGeometry(.31,.085,8,22),mW,-4.0,3.17,0));
SL.children[SL.children.length-6].rotation.x=Math.PI/2;SL.children[SL.children.length-1].rotation.x=Math.PI/2;
var hat=mesh(new T3.ConeGeometry(.32,.75,16),mR,-4.12,3.5,0);hat.rotation.z=.3;SL.add(hat,mesh(sph,mW,-4.27,3.88,0,.12,.12,.12));
var ARM=[];[-1,1].forEach(function(s){SL.add(mesh(sph,mK,-3.65,3.05,s*.13,.035,.04,.035));var a=new T3.Group();a.position.set(-4.0,2.5,s*.45);a.add(rod([0,0,0],[.65,-.15,s*.08],.17,mR,.14),mesh(sph,mW,.66,-.15,s*.08,.16,.16,.16),mesh(sph,mK,.82,-.16,s*.08,.13,.13,.13));SL.add(a);ARM.push(a);});
[-1,1].forEach(function(s){team.add(rod([-3.1,2.34,s*.5],[8.3,1.6,s*.6],.022,mK));});
/* soft shadow on the ground, so he looks low */
(function(){var c=document.createElement('canvas');c.width=c.height=64;var x=c.getContext('2d'),g=x.createRadialGradient(32,32,0,32,32,32);g.addColorStop(0,'rgba(0,6,18,.75)');g.addColorStop(.55,'rgba(0,6,18,.42)');g.addColorStop(1,'rgba(0,6,18,0)');x.fillStyle=g;x.fillRect(0,0,64,64);
 var m=new T3.MeshBasicMaterial({map:new T3.CanvasTexture(c),transparent:true,depthWrite:false});[[-4.6,5.4,3.2],[3.4,11.5,3.4]].forEach(function(a){var o=new T3.Mesh(new T3.PlaneGeometry(1,1),m);o.rotation.x=-Math.PI/2;o.position.set(a[0],-1,0);o.scale.set(a[1],a[2],1);o.renderOrder=-1;team.add(o);});})();
/* magic dust + falling gifts */
var DN=260,dg=new T3.BufferGeometry(),dp=new Float32Array(DN*3),dl=[];for(i=0;i<DN;i++){dl.push(Math.random());dp[i*3+1]=-999;}dg.setAttribute('position',new T3.BufferAttribute(dp,3));
var dust=new T3.Points(dg,new T3.PointsMaterial({color:0xffe9a0,size:.16,transparent:true,opacity:.95,depthWrite:false}));dust.frustumCulled=false;team.add(dust);
for(i=0;i<DN;i++){dl[i]={a:i/DN,y:Math.random()*2.4,z:(Math.random()-.5)*2,w:Math.random()*6};}
var DROP=[],GC=[[0xd8201f,0xffffff],[0x1f8f4a,0xffdf85],[0x2f7fe0,0xffffff],[0xffc845,0xd8201f]];for(i=0;i<5;i++){var gg=gift(GC[i%4][0],GC[i%4][1],.6);gg.visible=false;gg.userData=i/5;team.add(gg);DROP.push(gg);}
var BK=0;function draw3(ts,yaw,pitch,S){var e=Math.max(17,Math.min(48,90-pitch))*R,d=56;cm.position.set(0,Math.sin(e)*d+1,Math.cos(e)*d);cm.lookAt(0,.6,0);
 BK+=((S.tn?.42:0)-BK)*.04;team.rotation.order='YXZ';team.rotation.x=BK;team.rotation.y=(90-yaw)*R;team.position.set(-1.6*Math.cos(team.rotation.y),0,1.6*Math.sin(team.rotation.y));var t=ts/1000,go=S.ph==='stop'?.55:1;
 LEGS.forEach(function(l){l.rotation.z=Math.sin(t*8*go+l.userData[0])*.62*l.userData[1];});
 DE.forEach(function(x,j){x.position.y=Math.sin(t*4*go+j*.8)*.13+(j/9)*.35;});SL.position.y=Math.sin(t*2)*.09;ARM[0].rotation.z=.9+Math.sin(t*7)*.35*(S.ph==='stop'?1:.25);
 var b=.85+Math.sin(t*5)*.3;RUD.scale.set(b*1.5,b*1.5,1);
 for(var i=0;i<DN;i++){var p=dl[i],a=(p.a+t*.28)%1;dp[i*3]=-6.8-a*7;dp[i*3+1]=.4+p.y*(1-a*.4)-a*1.2+Math.sin(p.w+t*3)*.15;dp[i*3+2]=p.z*(1+a);}dg.attributes.position.needsUpdate=true;
 DROP.forEach(function(g){var a=(t*.3+g.userData)%1;g.visible=S.ph==='stop'&&S.i>0;g.position.set(-5.5+Math.sin(g.userData*40)*1.2,.2-a*7,1.2-g.userData*2.4);g.rotation.set(t*1.3+g.userData*5,t+g.userData*9,0);g.scale.setScalar(.75*(1-a*.65));});
 rn.render(sc,cm);}
/* ---------- globe ---------- */
mapboxgl.accessToken=TOKEN;var PR=Math.max(.5,Math.min(1.5,(window.devicePixelRatio||1)*SC));
var map=new mapboxgl.Map({pixelRatio:PR,maxTileCacheSize:80,container:'map',projection:'globe',interactive:false,fadeDuration:200,antialias:true,center:[-58,51],zoom:3,pitch:40,
 style:{version:8,glyphs:'mapbox://fonts/mapbox/{fontstack}/{range}.pbf',sources:{sat:{type:'raster',url:'mapbox://mapbox.satellite',tileSize:512}},layers:[{id:'bg',type:'background',paint:{'background-color':'#0a2446'}},{id:'sat',type:'raster',source:'sat',paint:{'raster-saturation':.12,'raster-contrast':-.02,'raster-brightness-min':.07,'raster-fade-duration':200}},{id:'tint',type:'background',paint:{'background-color':'#1f7be6','background-opacity':.17}}]}});
var ready=false;setTimeout(function(){if(!ready)goOld('flat');},30000);map.getCanvas().addEventListener('webglcontextlost',function(){goOld('flat');});
function giftImg(c,r){var k=document.createElement('canvas');k.width=k.height=64;var x=k.getContext('2d');x.shadowColor='rgba(0,0,0,.6)';x.shadowBlur=5;x.fillStyle=c;x.fillRect(10,24,44,34);x.shadowBlur=0;x.fillStyle='rgba(255,255,255,.18)';x.fillRect(10,24,44,9);x.fillStyle=r;x.fillRect(27,24,10,34);x.strokeStyle=r;x.lineWidth=6;x.beginPath();x.ellipse(22,16,9,7,.5,0,7);x.stroke();x.beginPath();x.ellipse(42,16,9,7,-.5,0,7);x.stroke();return x.getImageData(0,0,64,64);}
function dotImg(){var k=document.createElement('canvas');k.width=k.height=32;var x=k.getContext('2d');x.fillStyle='#fff';x.strokeStyle='#C8201E';x.lineWidth=5;x.beginPath();x.arc(16,16,10,0,7);x.fill();x.stroke();return x.getImageData(0,0,32,32);}
function FC(a){return{type:'FeatureCollection',features:a};}function PT(ll,p){return{type:'Feature',properties:p,geometry:{type:'Point',coordinates:ll}};}
function LN(c){return{type:'Feature',properties:{},geometry:{type:'LineString',coordinates:c}};}
function leg(a,b,f){var n=Math.max(2,Math.ceil(km(a,b)/250)),o=[];for(var j=0;j<=n;j++)o.push(gc(a,b,f*j/n));return o;}
var FULL=[];for(i=0;i<NE-1;i++){if(i===NW0-1){FULL=FULL.concat(leg(E[i].ll,HIN,1));for(var u=0;u<=HP+HX;u+=8)FULL.push(hat_(u));FULL.push(E[i+1].ll);}else FULL=FULL.concat(leg(E[i].ll,E[i+1].ll,1));}
map.on('load',function(){
 map.addSource('dem',{type:'raster-dem',url:'mapbox://mapbox.mapbox-terrain-dem-v1',tileSize:512,maxzoom:12});map.setTerrain({source:'dem',exaggeration:['interpolate',['linear'],['zoom'],5,0,7,1.8]});
 map.setFog({range:[1.5,14],color:'#bfe0ff','high-color':'#3c8ff0','horizon-blend':.035,'space-color':'#030817','star-intensity':.9});
 GC.forEach(function(g,j){map.addImage('g'+j,giftImg('#'+('00000'+g[0].toString(16)).slice(-6),'#'+('00000'+g[1].toString(16)).slice(-6)),{pixelRatio:2});});map.addImage('dot',dotImg(),{pixelRatio:2});
 ['nl','full','done','pl','st'].forEach(function(s){map.addSource(s,{type:'geojson',data:s==='full'?LN(FULL):FC([])});});
 map.addLayer({id:'nlg',type:'line',source:'nl',paint:{'line-color':'#FF3B30','line-width':['interpolate',['linear'],['zoom'],2,5,8,9],'line-blur':6,'line-opacity':.75}});
 map.addLayer({id:'nll',type:'line',source:'nl',paint:{'line-color':'#fff','line-width':['interpolate',['linear'],['zoom'],2,1,8,2.4],'line-opacity':.95}});
 map.addLayer({id:'full',type:'line',source:'full',paint:{'line-color':'#fff','line-opacity':.55,'line-width':2.5,'line-dasharray':[2,3]}});
 map.addLayer({id:'dg',type:'line',source:'done',layout:{'line-join':'round'},paint:{'line-color':'#FFD86B','line-width':14,'line-blur':10,'line-opacity':.65}});
 map.addLayer({id:'dl',type:'line',source:'done',layout:{'line-join':'round','line-cap':'round'},paint:{'line-color':'#FFE99A','line-width':4.5}});
 map.addLayer({id:'pl',type:'symbol',source:'pl',layout:{'icon-image':['concat','g',['get','c']],'icon-size':['interpolate',['linear'],['zoom'],4,.32,7,.6,9,.95],'icon-allow-overlap':true,'icon-anchor':'bottom'}});
 map.addLayer({id:'st',type:'symbol',source:'st',layout:{'icon-image':['get','ic'],'icon-size':['get','sz'],'icon-allow-overlap':true,'text-field':['get','n'],'text-font':['DIN Pro Bold','Arial Unicode MS Bold'],'text-size':['get','ts'],'text-anchor':'top','text-offset':[0,1.1],'text-optional':true,'symbol-sort-key':['get','k']},paint:{'text-color':['get','col'],'text-halo-color':'rgba(3,10,25,.92)','text-halo-width':2.4}});
 J(UP+'hms-geo.json?v=1').then(function(g){map.getSource('nl').setData({type:'Feature',properties:{},geometry:g.land});}).catch(function(){});
 J(UP+'santa-places.json?v=1').then(function(p){PL=p.map(function(x,j){var b=0,bd=1e9;NLD.forEach(function(s,m){var d=km([x[2],x[1]],[s[2],s[1]]);if(d<bd){bd=d;b=m;}});return{n:x[0],ll:[x[2],x[1]],s:b,d:bd,c:j%4};});
  /* each place gets its gift between its stop's arrival and the next stop, nearest first */
  NLD.forEach(function(_,m){var a=PL.filter(function(o){return o.s===m;}).sort(function(x,y){return x.d-y.d;});a.forEach(function(o,j){o.t=T0+m*STEP+(j+1)/(a.length+1)*STEP*.8;});});dirty='';ALL=PL;AZ=PL.slice();BYT=PL.slice().sort(function(a,b){return a.t-b.t;});BYT.forEach(function(o,j){o.j=j;});var ct={};ALL.forEach(function(o){ct[o.n]=(ct[o.n]||0)+1;});ALL.forEach(function(o){if(ct[o.n]>1&&NLD[o.s][0]!==o.n)o.x=' near '+NLD[o.s][0].replace('Happy Valley-','');});var sn={};BYT=BYT.filter(function(o){var k=o.n+(o.x||'');if(sn[k])return false;sn[k]=1;return true;});BYT.forEach(function(o,j){o.j=j;});ALL=PL.filter(function(o){return BYT.indexOf(o)>=0;});AZ=ALL.slice();var kp=[];PL=PL.filter(function(o){if(kp.some(function(k){return km(k.ll,o.ll)<5;}))return false;kp.push(o);return true;});}).catch(function(){});
 ready=true;});
function J(u){return fetch(u,{cache:u.indexOf('/santa')>0?'no-store':'default'}).then(function(r){if(!r.ok)throw r;return r.json();});}
(function wx(){J(DATA_URL).then(function(d){if(d.v&&d.v>4&&!q.has('t')){location.reload();return;}(d.stops||[]).forEach(function(s,i){if(s.wx)WX[i]=s.wx;});setTimeout(wx,MIN);}).catch(function(){setTimeout(wx,3000);});})();
var ALL=[],AZ=[],BYT=[],RH=40,POOL=[],lpos=null;
['Dasher','Dancer','Prancer','Vixen','Comet','Cupid','Donner','Blitzen','Rudolph'].forEach(function(n){var e=document.createElement('div');e.className='n';e.textContent=n;$('deer').appendChild(e);});
for(i=0;i<14;i++){var rw=document.createElement('div');rw.className='row';rw.innerHTML='<span></span><i></i>';$('lr').appendChild(rw);POOL.push(rw);}
/* world phase: A to Z, position from the clock so each TV turn carries on; NL phase: visiting order, current place in the middle */
function list(S,ts,dt){if(!ALL.length)return;var nl=S.t>=T0&&S.i<=NLE,A=nl?BYT:AZ,n=A.length,off,h=$('lv').clientHeight||420,cur=-1;
 if(nl){for(cur=Math.max(0,PLN-1);cur+1<n&&A[cur+1].t<=S.t;)cur++;while(cur>0&&A[cur].t>S.t)cur--;var w=cur*RH-h/2+RH/2;if(lpos==null||Math.abs(w-lpos)>900)lpos=w;lpos+=(w-lpos)*(1-Math.exp(-dt/500));off=lpos;}
 else off=(Date.now()/1000*20)%(n*RH);
 var f=Math.floor(off/RH);$('lr').style.transform='translateY('+(-(off-f*RH))+'px)';
 POOL.forEach(function(r,k){var j=f+k;if(!nl)j=((j%n)+n)%n;var o=A[j],key=o?j+'|'+(o.t<=S.t)+(j===cur)+nl:'x';if(r._k===key&&r._p===k)return;r._k=key;r._p=k;r.style.top=k*RH+'px';if(!o){r.style.visibility='hidden';return;}r.style.visibility='';
  var v=o.t<=S.t;r.className='row'+(j===cur?' nw':(v?' v0':''));var sp=r.firstChild;sp.style.fontSize='';sp.textContent=(v?'✓ ':'')+o.n;if(o.x){var em=document.createElement('small');em.textContent=o.x;sp.appendChild(em);}r.lastChild.textContent=tl(o.t,isAST(o.ll)).replace(/ (NST|AST)$/,'');if(sp.scrollWidth>sp.clientWidth)sp.style.fontSize=Math.max(18,Math.floor(26*sp.clientWidth/sp.scrollWidth))+'px';});
 set('lc',nl?PLN.toLocaleString('en-US')+' of '+n.toLocaleString('en-US')+' places visited':(S.i>NLE?'All '+n.toLocaleString('en-US')+' places visited!':n.toLocaleString('en-US')+' places, times for tonight'));}
var cam=null,prev=performance.now(),dirty='',lp=0,lt=0,hd=null;
function sources(S){var key=S.i+S.ph+Math.floor(S.t/8000)+PL.length;var done=[];
 if(performance.now()-lt>120){lt=performance.now();var c=[];if(S.i>=0){for(var j=Math.max(0,S.i-9);j<S.i;j++)c=c.concat(leg(E[j].ll,E[j+1].ll,1));if(S.ph==='hold'||S.dl===2){c=c.concat(leg(E[NW0-1].ll,HIN,1));if(S.ph==='hold')for(var u=0;u<=Math.min(HP,S.s);u+=8)c.push(hat_(u));else for(u=0;u<=HX;u+=8)c.push(hat_(u));}if(S.ph==='hold'){c.push(S.s<HP?S.ll:HIN);}else if(S.ph!=='done')c=c.concat(leg(S.a,S.b,Math.max(.001,S.g)));}map.getSource('done').setData(c.length>1?LN(c):FC([]));}
 if(key===dirty)return;dirty=key;var nl=S.t>=T0-1.6*HR,cur=S.ph==='stop'?S.i:S.i+1;
 map.getSource('st').setData(FC(E.map(function(e,j){var v=j<=S.i&&j>0,now_=j===cur,near=j===S.i||j===cur||j===cur+1;return PT([((e.ll[0]+540)%360+360)%360-180,e.ll[1]],{n:(v||near||(nl&&e.nl>=0))?e.n:'',ic:v?'g'+(j%4):'dot',sz:v?(e.nl>=0?1.05:.95):(e.nl>=0&&!nl?0.01:.75),ts:now_?30:22,col:now_?'#FFE38A':'#ffffff',k:now_?0:(near?1:10+Math.abs(j-cur))});}).filter(function(f){return f.properties.sz>.1;})));
 var a=PL.filter(function(o){return o.t<=S.t;});PLN=ALL.filter(function(o){return o.t<=S.t;}).length;map.getSource('pl').setData(FC(a.map(function(o){return PT(o.ll,{c:o.c});})));}
/* the close-up map is flat, so a gently curved horizon (sky, stars, blue glow) is laid over its far edge */
var arc=$('arc'),AY=760,AR=5600;(function(){var x=arc.getContext('2d'),cy=AY+AR,g;
 g=x.createRadialGradient(960,cy,AR-70,960,cy,AR+230);g.addColorStop(0,'rgba(150,200,250,0)');g.addColorStop(.17,'rgba(160,208,252,.45)');g.addColorStop(.233,'rgba(205,232,255,1)');g.addColorStop(.27,'#8cc4fb');g.addColorStop(.36,'#3c80d8');g.addColorStop(.55,'#123a78');g.addColorStop(.8,'#071737');g.addColorStop(1,'#030817');
 x.fillStyle=g;x.fillRect(0,0,1920,1000);x.fillStyle='#fff';for(var i=0;i<420;i++){var a=Math.random()*1920,b=Math.random()*700;x.globalAlpha=(.25+Math.random()*.7)*Math.max(0,Math.min(1,(AY-90-b+(a-960)*(a-960)/2/AR)/160));x.beginPath();x.arc(a,b,.5+Math.random()*1.1,0,7);x.fill();}})();
function curve(){var o=Math.max(0,Math.min(1,(cam.z-5.6)/.4));arc.style.opacity=o;if(o)arc.style.transform='translateY('+(600-1620*Math.tan((90-cam.p)*R)+22-AY).toFixed(1)+'px)';}
function angd(a,b){return((b-a+540)%360+360)%360-180;}
function target(S,ts){var d=km(S.a,S.b),nl=S.i>=NW0||(S.i===NW0-1&&S.g>.8),h=brg(S.ll,S.g>=.999?S.b:S.b),z,p;
 if(S.g>=.995||km(S.ll,S.b)<.5)h=hd==null?0:hd;
 if(S.ph==='done')return{c:[-59.5,51.2],z:4.9,p:35,b:Math.sin(ts/25000)*8,h:0};
 if(S.ph==='hold')return{c:[HC[0]-.75,HC[1]-.1],z:6.75,p:48,b:Math.sin(ts/26000)*5,h:S.h};
 if(S.dl===1)return{c:S.ll,z:6.5,p:62,b:Math.sin(ts/21000)*6,h:h};
 if(S.dl===2)return{c:S.ll,z:6.75+2.55*S.g,p:48+27*S.g,b:Math.sin(ts/21000)*7,h:h};
 if(S.i>NLE)return{c:S.ll,z:7.9-1.4*Math.sin(Math.PI*S.g),p:75,b:Math.sin(ts/21000)*7,h:h};
 if(nl){z=9.3-Math.max(0,Math.min(1.5,Math.log2(Math.max(1,d)/60)))*Math.sin(Math.PI*S.g);p=75;}
 else{z=S.ph==='stop'?6.7:6.5-Math.min(.25,d/9000)*Math.sin(Math.PI*S.g);p=75;z+=Math.sin(ts/16000)*.1;}
 return{c:S.ll,z:z,p:p,b:Math.sin(ts/21000)*9,h:h};}
function frame(ts){requestAnimationFrame(frame);var dt=Math.min(120,ts-prev);prev=ts;snow(dt);if(!ready)return;
 var S=state();list(S,ts,dt);var T=target(S,ts),k=1-Math.exp(-dt/900);
 if(!cam){cam={c:T.c.slice(),z:T.z,p:T.p,b:T.b};hd=T.h;}
 var kc=1-Math.exp(-dt/260),dl_=angd(cam.c[0],T.c[0]);cam.c[0]+=dl_*kc;cam.c[1]+=(T.c[1]-cam.c[1])*kc;cam.z+=(T.z-cam.z)*k;cam.p+=(T.p-cam.p)*k;cam.b+=angd(cam.b,T.b)*k*.7;hd+=angd(hd,T.h)*k;
 var c=[((cam.c[0]+540)%360+360)%360-180,Math.max(-80,Math.min(80,cam.c[1]))];
 map.jumpTo({center:c,zoom:cam.z,pitch:cam.p,bearing:cam.b,padding:{left:0,right:160,top:330,bottom:210}});curve();
 if(S.ph==='done')s3.style.display='none';else{s3.style.display='';var ll=[((S.ll[0]+540)%360+360)%360-180,S.ll[1]],pt=map.project(ll),sz=S.i>=NW0?1.06:1;s3.style.transform='translate('+(pt.x-520)+'px,'+(pt.y-370-(S.i>=NW0?34:28)+Math.sin(ts/900)*4)+'px) scale('+sz+')';draw3(ts,((hd-cam.b)%360+360)%360,cam.p,S);}
 sources(S);if(ts-lp>200){lp=ts;panel(S);}}
requestAnimationFrame(frame);map.on('error',function(e){console.log('maperr',e&&e.error&&e.error.message);});
/* carols: our own recordings of public-domain tunes; position comes from the clock so each TV turn carries on. ?mute, ?vol=0-100 */
(function(){if(q.has('mute'))return;var a=new Audio('https://sheerrweather.ca/wp-content/uploads/2026/12/sheerr-santa-carols-2026.mp3'),v=q.has('vol')?Math.max(0,Math.min(1,+q.get('vol')/100)):.7,b=null;a.loop=true;a.preload='auto';a.volume=v;window.SWM=a;
 function go(){return a.play().then(function(){if(a.duration)a.currentTime=(Date.now()/1000)%a.duration;if(b){b.remove();b=null;}});}
 function tap(){go().catch(function(){});}
 a.addEventListener('loadedmetadata',function(){go().catch(function(){['pointerdown','keydown'].forEach(function(e){addEventListener(e,tap,{once:true});});
  addEventListener('mousemove',function(){if(b||!a.paused)return;b=document.createElement('div');b.textContent='🔊 Click for music';b.style.cssText="position:absolute;left:50%;top:170px;transform:translateX(-50%);padding:16px 30px;border-radius:40px;background:#D62B25;font:800 32px/1 'Barlow Condensed';cursor:pointer;z-index:9";stg.appendChild(b);setTimeout(function(){if(b){b.remove();b=null;}},6000);});});});
 a.addEventListener('error',function(){setTimeout(function(){a.load();},15000);});})();
setTimeout(function(){location.reload();},45*MIN);window.SW_LOOP_SECONDS=60;
})();
</script></body></html>
SWSANTAGLOBE;
}