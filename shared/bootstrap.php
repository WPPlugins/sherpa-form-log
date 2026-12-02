<?php
/** Purpose: Portable shared dashboard registry and menu. Author: Sherpa Digital. Date: 22 October 2026. */
namespace SherpaDigital\Dashboard\V141;
defined( 'ABSPATH' ) || exit;

// This file must be included (not require_once) by each participating plugin.
// Register this physical copy even when another copy supplied the class first.
if ( ! class_exists( __NAMESPACE__ . '\\Hub', false ) ) {
 final class Hub {
  public static function allowed() {
   foreach ( (array) ($GLOBALS['sherpa_dashboard_providers'] ?? array()) as $provider ) {
    if ( current_user_can( $provider['capability'] ) ) { return true; }
   }
   // Legacy plugins do not register providers: honour their actual visible submenus.
   foreach ( (array) ($GLOBALS['submenu']['sherpa-plugins'] ?? array()) as $entry ) {
    if ( isset($entry[2], $entry[1]) && 'sherpa-plugins' !== $entry[2] && current_user_can($entry[1]) ) { return true; }
   }
   return false;
  }
  public static function selected() {
   return ($GLOBALS['sherpa_plugins_dashboard_implementation']['version'] ?? '') === '1.4.1';
  }
  public static function capability($previous) {
   if ( ! self::selected() ) { return $previous; }
   return self::allowed() ? 'read' : 'do_not_allow';
  }
  public static function menu() {
   if ( ! self::selected() ) { return; }
   global $menu, $submenu;
   $cap = self::capability('do_not_allow');
   $found = false;
   foreach ((array) $menu as $entry) { if (isset($entry[2]) && 'sherpa-plugins' === $entry[2]) { $found = true; break; } }
   if (!$found) { add_menu_page('Sherpa Tools','Sherpa Tools',$cap,'sherpa-plugins',array(__CLASS__,'render'),'dashicons-admin-plugins',58); }
   $dashboard = false;
   foreach ((array) ($submenu['sherpa-plugins'] ?? array()) as $entry) { if ('sherpa-plugins' === $entry[2]) { $dashboard = true; break; } }
   if (!$dashboard) { add_submenu_page('sherpa-plugins','Sherpa Tools','Dashboard',$cap,'sherpa-plugins',array(__CLASS__,'render')); }
  }
  public static function reconcile() {
   if (!self::selected()) { return; }
   global $menu, $submenu;
   $cap = self::capability('do_not_allow');
   $parent = null;
   foreach ((array) $menu as $key => $entry) {
    if (isset($entry[2]) && 'sherpa-plugins' === $entry[2]) { if (null === $parent) {$parent = $entry;} unset($menu[$key]); }
   }
   if (null !== $parent) {
    $parent[0] = 'Sherpa Tools';
    $parent[3] = 'Sherpa Tools';
    $parent[1] = $cap;
    $position = 58;
    while (isset($menu[(string)$position])) { $position += 0.001; }
    $menu[(string)$position] = $parent;
   }
   $rows = array(); $seen = array();
   foreach ((array) ($submenu['sherpa-plugins'] ?? array()) as $entry) {
    if (isset($seen[$entry[2]])) {continue;} $seen[$entry[2]] = true;
    if ('sherpa-plugins' === $entry[2]) {$entry[0]='Dashboard'; $entry[1]=$cap; $entry[3]='Sherpa Tools'; array_unshift($rows,$entry);} else {$rows[]=$entry;}
   }
   $submenu['sherpa-plugins'] = $rows;
   // Legacy bootstraps replace the same dedicated page hook at priority 999.
   // Reconcile only this dashboard page, leaving plugin screen hooks untouched.
   $hook = get_plugin_page_hookname('sherpa-plugins','');
   remove_all_actions($hook);
   add_action($hook,array(__CLASS__,'render'));
  }
  public static function render() {
   if (!self::allowed()) {wp_die(esc_html__('Access denied.','sherpa-form-log'));}
   $implementation = $GLOBALS['sherpa_plugins_dashboard_implementation'] ?? array();
   $assets = $GLOBALS['sherpa_dashboard_assets_141'][$implementation['asset_key'] ?? ''] ?? null;
   if (!$assets) {wp_die(esc_html__('Dashboard files unavailable.','sherpa-form-log'));}
   nocache_headers();
   $sherpa_dashboard_logo_url = $assets['logo_url'];
   include $assets['renderer'];
  }
 }
 add_filter('sherpa_plugins_parent_capability',array(Hub::class,'capability'),PHP_INT_MAX);
 add_action('admin_menu',array(Hub::class,'menu'),9);
 add_action('admin_menu',array(Hub::class,'reconcile'),10000);
}
// Each copy contributes local paths; the selected implementation owns its assets.
$sherpa_dashboard_key = __DIR__;
$GLOBALS['sherpa_dashboard_assets_141'][$sherpa_dashboard_key] = array('renderer'=>__DIR__.'/dashboard.php','logo_url'=>plugins_url('assets/sherpa-digital-logo.png',__FILE__));
$current = $GLOBALS['sherpa_plugins_dashboard_implementation'] ?? array();
if (empty($current['version']) || version_compare('1.4.1',$current['version'],'>')) {
 $GLOBALS['sherpa_plugins_dashboard_implementation'] = array('version'=>'1.4.1','callback'=>array(Hub::class,'render'),'asset_key'=>$sherpa_dashboard_key);
}
unset($sherpa_dashboard_key,$current);

// Only the renderer selected from this copy needs its stylesheet.
add_action('admin_enqueue_scripts', static function ($screen) {
    $implementation = $GLOBALS['sherpa_plugins_dashboard_implementation'] ?? array();
    if (($implementation['asset_key'] ?? '') === __DIR__ && $screen === get_plugin_page_hookname('sherpa-plugins', '')) {
        wp_enqueue_style('sherpa-tools-dashboard', plugins_url('assets/dashboard.css', __FILE__), array(), '1.4.1');
    }
});
