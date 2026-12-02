<?php
/** Purpose: Shared Sherpa Tools dashboard. Author: Sherpa Digital. Date: 22 October 2026. */
defined( 'ABSPATH' ) || exit;

if ( ! \SherpaDigital\Dashboard\V141\Hub::allowed() ) {
	wp_die( esc_html__( 'Access denied.', 'sherpa-form-log' ) );
}

global $submenu;
$registered = apply_filters( 'sherpa_plugins_dashboard_cards', array() );
$cards      = array();
foreach ( isset( $submenu['sherpa-plugins'] ) ? $submenu['sherpa-plugins'] : array() as $entry ) {
	if ( 'sherpa-plugins' === $entry[2] || ! current_user_can( $entry[1] ) || ! isset( $registered[ $entry[2] ] ) ) {
		continue;
	}
	$cards[ $entry[2] ] = $registered[ $entry[2] ];
}
?>
<div class="wrap sherpa-hub">
<h1 class="screen-reader-text">Sherpa Tools Dashboard</h1>
<header class="sh-header">
  <div class="sh-brand-row"><img class="sh-logo" src="<?php echo esc_url( $sherpa_dashboard_logo_url ); ?>" width="58" height="58" alt="Sherpa Digital"><span class="sh-brand">SHERPA DIGITAL <span>/ WORDPRESS TOOLS</span></span></div>
  <h2>Sherpa Tools</h2>
  <p>Your tools, together.<br>Review your website and open the tools you need.</p>
  <span class="sh-installed"><?php echo esc_html( count( $cards ) ); ?> available <?php echo 1 === count( $cards ) ? 'plugin' : 'plugins'; ?></span>
</header>
<div class="sh-heading"><h2>Your plugins</h2><span>Live data · refreshed <?php echo esc_html( wp_date( 'j M Y, g:i a T' ) ); ?></span></div>
<div class="sh-grid">
<?php
foreach ( $cards as $slug => $card ) :
	$stats = array();
	if ( isset( $card['stats_callback'] ) && is_callable( $card['stats_callback'] ) ) {
		try {
			$stats = call_user_func( $card['stats_callback'] );
			if ( ! is_array( $stats ) ) { throw new \UnexpectedValueException( 'Invalid dashboard statistics' ); }
		} catch ( Throwable $e ) {
			$stats = array( 'status' => 'Checks unavailable', 'warning' => true, 'note' => 'Open the plugin to review its current data.' );
		}
	}
	?>
<article class="sh-card">
 <div class="sh-card-top"><span class="sh-icon dashicons <?php echo esc_attr( isset( $card['icon'] ) ? $card['icon'] : 'dashicons-admin-plugins' ); ?>" aria-hidden="true"></span><span class="sh-status <?php echo ! empty( $stats['warning'] ) ? 'sh-review' : ''; ?>"><?php echo esc_html( isset( $stats['status'] ) ? $stats['status'] : 'Available' ); ?></span></div>
 <h3><?php echo esc_html( $card['title'] ); ?></h3>
 <p class="sh-description"><?php echo esc_html( $card['description'] ); ?></p>
 <?php if ( ! empty( $stats['metrics'] ) ) : ?><dl class="sh-metrics">
 <?php foreach ( $stats['metrics'] as $label => $value ) : ?><div><dt><?php echo esc_html( $label ); ?></dt><dd><?php echo esc_html( $value ); ?></dd></div><?php endforeach; ?>
 </dl><?php endif; ?>
 <?php if ( ! empty( $stats['note'] ) ) : ?><p class="sh-note"><?php echo esc_html( $stats['note'] ); ?></p><?php endif; ?>
 <div class="sh-card-footer"><a class="button button-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=' . $slug ) ); ?>">Open <?php echo esc_html( $card['title'] ); ?> <span aria-hidden="true">&rarr;</span></a><?php if ( ! empty( $card['version'] ) ) : ?><span>Version <?php echo esc_html( $card['version'] ); ?></span><?php endif; ?></div>
</article>
<?php endforeach; ?>
<?php if ( ! $cards ) : ?><p>No plugin tools are currently available to this account.</p><?php endif; ?>
</div>
<footer class="sh-footer"><span>Built by Sherpa Digital</span><span>Dashboard version <?php echo esc_html( $GLOBALS['sherpa_plugins_dashboard_implementation']['version'] ?? '1.4.1' ); ?></span><a href="https://sherpadigital.com.au/plugins/" target="_blank" rel="noopener noreferrer">Explore Sherpa plugins <span class="screen-reader-text">(opens in a new tab)</span></a><a href="https://sherpadigital.com.au/contact/" target="_blank" rel="noopener noreferrer">Get support <span class="screen-reader-text">(opens in a new tab)</span></a></footer>
</div>
