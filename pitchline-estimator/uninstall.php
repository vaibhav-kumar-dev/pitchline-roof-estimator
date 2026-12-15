<?php
/**
 * Removes Pitchline settings. Leads are kept on purpose: they are your
 * customers' requests. Delete them from Pitchline > Leads if you want them gone.
 *
 * @package Pitchline
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'pitchline_rates' );
delete_option( 'pitchline_settings' );
