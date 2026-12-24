<?php
/* Santa Tracker QR code for OBS: /tv/santa-qr/ (640x280 card) and ?slide (1920x1080). Dec 24, 2026 only; blank once Santa is done. */
add_action('template_redirect', function () {
  $p = trim((string) parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH), '/');
  if ($p !== 'tv/santa-qr') return;
  if (!defined('DONOTCACHEPAGE')) define('DONOTCACHEPAGE', true);
  do_action('litespeed_control_set_nocache', 'santa qr');
  status_header(200);
  header('Content-Type: text/html; charset=utf-8');
  header('Cache-Control: no-store, max-age=0');
  header('X-LiteSpeed-Cache-Control: no-cache');
  header('X-Robots-Tag: noindex');
  header('X-Loop-Seconds: 15');
  ?><!doctype html><html><head><meta charset="utf-8"><meta name="robots" content="noindex"><meta name="loop-seconds" content="15"><title>Santa QR</title>
<style>html,body{margin:0;height:100%;background:transparent;overflow:hidden}img{position:absolute;inset:0;width:100%;height:100%;object-fit:contain;display:none}img.on{display:block}</style></head><body>
<img id="before" alt=""><img id="after" alt="">
<script>
var U={"before-card": "https://sheerrweather.ca/wp-content/uploads/2026/12/before-santa-qr-card-large-1280x560-v2.png", "before-slide": "https://sheerrweather.ca/wp-content/uploads/2026/12/before-santa-qr-slide-1920x1080-v2.png", "after-card": "https://sheerrweather.ca/wp-content/uploads/2026/12/after-santa-qr-card-large-1280x560-v2.png", "after-slide": "https://sheerrweather.ca/wp-content/uploads/2026/12/after-santa-qr-slide-1920x1080-v2.png"},q=new URLSearchParams(location.search),k=q.has('slide')?'slide':'card';
var ON=Date.UTC(2026,11,25,2,30),END=Date.UTC(2026,11,25,5,0),off=q.get('t')?Date.parse(q.get('t')+':00-03:30')-Date.now():0;
['before','after'].forEach(function(i){var e=document.getElementById(i),n=0;e.onerror=function(){setTimeout(function(){e.src=U[i+'-'+k]+'?r='+(++n)},3000)};e.src=U[i+'-'+k]});
function T(){var n=Date.now()+off;document.getElementById('before').className=n<ON?'on':'';document.getElementById('after').className=(n>=ON&&n<END)?'on':''}
T();setInterval(T,1000);
</script></body></html><?php
  exit;
}, 1);