/**
 * Storm Centre "Worst weather on camera" (Dec 21, 2026, Eddie).
 * Every ~30 min during Storm Mode a Claude job (background session) looks at every highway / road camera,
 * rates the weather on each, and sends the worst ones here with a snapshot of the picture it rated.
 * Admin: POST /wp-json/sw-camwatch/v1/set {t, summary, rated, picks:[{name, reg, score 1-5, label, why, img (base64 jpg)}]}
 *        (empty picks = clear). GET /wp-json/sw-camwatch/v1/state (public).
 * Writes the static file uploads/sw-cache/camwatch.json + images uploads/sw-cache/camwatch/, which the
 * Storm Centre page reads by JS (cached pages pick it up; hidden when older than 100 min). Kill switch SW_CAMWATCH.
 */
if ( ! defined( 'SW_CAMWATCH' ) ) define( 'SW_CAMWATCH', true );

function sw_cw_dir() {
	$up = wp_upload_dir();
	return array( trailingslashit( $up['basedir'] ) . 'sw-cache/', trailingslashit( $up['baseurl'] ) . 'sw-cache/' );
}

add_action( 'rest_api_init', function () {
	register_rest_route( 'sw-camwatch/v1', '/state', array(
		'methods' => 'GET', 'permission_callback' => '__return_true',
		'callback' => function () {
			$r = new WP_REST_Response( get_option( 'sw_camwatch', array( 'picks' => array() ) ) );
			$r->header( 'Cache-Control', 'no-store' );
			do_action( 'litespeed_control_set_nocache' );
			return $r;
		},
	) );
	register_rest_route( 'sw-camwatch/v1', '/set', array(
		'methods' => 'POST',
		'permission_callback' => function () { return current_user_can( 'manage_options' ); },
		'callback' => function ( WP_REST_Request $req ) {
			$b = $req->get_json_params();
			if ( ! is_array( $b ) ) return new WP_Error( 'bad', 'JSON body needed', array( 'status' => 400 ) );
			list( $dir, $url ) = sw_cw_dir();
			$idir = $dir . 'camwatch/';
			wp_mkdir_p( $idir );
			$t     = isset( $b['t'] ) ? (int) $b['t'] : time();
			$picks = array();
			foreach ( array_slice( (array) ( $b['picks'] ?? array() ), 0, 8 ) as $i => $p ) {
				$img = '';
				if ( ! empty( $p['img'] ) ) {
					$bin = base64_decode( (string) $p['img'], true );
					if ( $bin && strlen( $bin ) < 600000 && substr( $bin, 0, 2 ) === "\xFF\xD8" ) {
						$fn = 'cw-' . $t . '-' . $i . '.jpg';
						file_put_contents( $idir . $fn, $bin );
						$img = $url . 'camwatch/' . $fn;
					}
				}
				$picks[] = array(
					'name'  => sanitize_text_field( $p['name'] ?? '' ),
					'reg'   => sanitize_key( $p['reg'] ?? '' ),
					'score' => max( 1, min( 5, (int) ( $p['score'] ?? 1 ) ) ),
					'label' => sanitize_text_field( $p['label'] ?? '' ),
					'why'   => sanitize_text_field( $p['why'] ?? '' ),
					'img'   => $img,
				);
			}
			// remove older snapshots
			foreach ( (array) glob( $idir . 'cw-*.jpg' ) as $f ) {
				if ( strpos( basename( $f ), 'cw-' . $t . '-' ) !== 0 ) @unlink( $f );
			}
			$state = array(
				't'       => $t,
				'summary' => sanitize_text_field( $b['summary'] ?? '' ),
				'rated'   => (int) ( $b['rated'] ?? 0 ),
				'picks'   => $picks,
			);
			update_option( 'sw_camwatch', $state, false );
			file_put_contents( $dir . 'camwatch.json', wp_json_encode( $state ) );
			if ( function_exists( 'do_action' ) ) do_action( 'litespeed_purge_url', $url . 'camwatch.json' );
			return array( 'ok' => true, 'picks' => count( $picks ), 'state' => $state );
		},
	) );
} );

add_action( 'wp_footer', function () {
	if ( ! SW_CAMWATCH || is_admin() ) return;
	$path = wp_parse_url( $_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH );
	if ( strpos( (string) $path, '/storm-centre' ) !== 0 ) return;
	list( , $url ) = sw_cw_dir();
	?>
<style>
#st-camwatch[hidden]{display:none!important}
.st-cw-sum{margin:0 0 14px;color:#cfd8dc;font-size:15px;line-height:1.45}
.st-cw-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(260px,1fr));gap:14px}
.st-cw-card{background:#0d2630;border-radius:12px;overflow:hidden;border:1px solid rgba(255,255,255,.08);display:flex;flex-direction:column}
.st-cw-img{position:relative;aspect-ratio:16/9;background:#06161c}
.st-cw-img img{width:100%;height:100%;object-fit:cover;display:block}
.st-cw-rank{position:absolute;left:8px;bottom:8px;background:rgba(0,0,0,.65);color:#fff;font:800 13px Montserrat,system-ui,sans-serif;padding:3px 9px;border-radius:999px}
.st-cw-tag{position:absolute;right:8px;bottom:8px;font:800 11px Montserrat,system-ui,sans-serif;letter-spacing:.06em;text-transform:uppercase;padding:4px 9px;border-radius:999px;color:#1b1300}
.st-cw-s5{background:#E0463A;color:#fff}.st-cw-s4{background:#F08A2E}.st-cw-s3{background:#F2C230}.st-cw-s2{background:#9fd3ea}.st-cw-s1{background:#cfe8c4}
.st-cw-body{padding:10px 12px 12px}
.st-cw-name{font:800 15px Montserrat,system-ui,sans-serif;color:#fff;margin:0 0 3px}
.st-cw-label{color:#D5A021;font-weight:700;font-size:14px;margin:0 0 4px}
.st-cw-why{color:#cfd8dc;font-size:14px;line-height:1.4;margin:0}
.st-cw-foot{margin:12px 0 0;color:#8fa4ad;font-size:13px}
.st-cw-foot a{color:#D5A021}
</style>
<section class="st-sec" id="st-camwatch" hidden>
	<h2>Worst Weather on Camera Right Now</h2>
	<p class="st-cw-sum" id="st-cw-sum"></p>
	<div class="st-cw-grid" id="st-cw-grid"></div>
	<p class="st-cw-foot"><span id="st-cw-time"></span> Pictures are the ones rated, from the 511NL / Sheerr Weather highway cameras. <a href="<?php echo esc_url( home_url( '/road-cams/' ) ); ?>">See every highway camera →</a></p>
</section>
<script>
(function(){
 var sec=document.getElementById('st-camwatch'); if(!sec) return;
 var anchor=document.querySelector('.st-sec.st-watch')||document.getElementById('st-alerts');
 if(anchor){ if(anchor.classList.contains('st-watch')) anchor.parentNode.insertBefore(sec,anchor.nextSibling); else anchor.parentNode.insertBefore(sec,anchor); }
 var TAG={5:'Severe',4:'Rough',3:'Poor',2:'Fair',1:'Calm'};
 function esc(s){return String(s||'').replace(/[&<>"]/g,function(c){return{'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c];});}
 function ago(t){var m=Math.round((Date.now()/1000-t)/60);return m<2?'just now':m+' min ago';}
 function draw(d){
  if(!d||!d.t||!d.picks||!d.picks.length||Date.now()/1000-d.t>100*60){sec.hidden=true;return;}
  document.getElementById('st-cw-sum').textContent=d.summary||'';
  var h='';
  d.picks.forEach(function(p,i){
   h+='<div class="st-cw-card"><div class="st-cw-img">'+(p.img?'<img src="'+esc(p.img)+'" alt="'+esc(p.name)+' camera" loading="lazy">':'')+
   '<span class="st-cw-rank">#'+(i+1)+'</span><span class="st-cw-tag st-cw-s'+p.score+'">'+TAG[p.score]+'</span></div>'+
   '<div class="st-cw-body"><p class="st-cw-name">'+esc(p.name)+'</p><p class="st-cw-label">'+esc(p.label)+'</p><p class="st-cw-why">'+esc(p.why)+'</p></div></div>';
  });
  document.getElementById('st-cw-grid').innerHTML=h;
  var dt=new Date(d.t*1000).toLocaleTimeString('en-US',{hour:'numeric',minute:'2-digit',timeZone:'America/St_Johns'});
  document.getElementById('st-cw-time').textContent='Checked '+(d.rated?d.rated+' cameras ':'')+'at '+dt+' ('+ago(d.t)+').';
  sec.hidden=false;
 }
 function load(){fetch('<?php echo esc_url( $url ); ?>camwatch.json?v='+Math.floor(Date.now()/120000),{cache:'no-store'}).then(function(r){return r.ok?r.json():null;}).then(draw).catch(function(){});}
 load(); setInterval(load,5*60*1000);
})();
</script>
	<?php
}, 30 );
