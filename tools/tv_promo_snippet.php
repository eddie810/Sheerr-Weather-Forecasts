<?php
/* Promo lines for the Sheerr Weather 24 L-bar ticker (roads strip).
 * Public GET /wp-json/sw-tv/v1/promo ; admin POST {promos:[{tag,text,until?(unix)}]} replaces the list. */
add_action('rest_api_init', function () {
  register_rest_route('sw-tv/v1', '/promo', array(
    array('methods' => 'GET', 'permission_callback' => '__return_true', 'callback' => 'sw_tvpromo_get'),
    array('methods' => 'POST', 'permission_callback' => function () { return current_user_can('manage_options'); }, 'callback' => function ($r) {
      $out = array();
      foreach (array_slice((array) $r->get_param('promos'), 0, 5) as $p) {
        $p = (array) $p; $t = sanitize_text_field($p['text'] ?? '');
        if ($t !== '') $out[] = array('tag' => sanitize_text_field($p['tag'] ?? ''), 'text' => $t, 'until' => (int) ($p['until'] ?? 0));
      }
      update_option('sw_tv_promos', $out, false);
      return sw_tvpromo_get();
    }),
  ));
});
function sw_tvpromo_get() {
  do_action('litespeed_control_set_nocache', 'tv promo');
  $now = time();
  $l = array_values(array_filter((array) get_option('sw_tv_promos', array()), function ($p) use ($now) { return empty($p['until']) || $p['until'] > $now; }));
  $r = new WP_REST_Response(array('promos' => $l));
  $r->header('Cache-Control', 'no-store'); $r->header('Access-Control-Allow-Origin', '*');
  return $r;
}