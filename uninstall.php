<?php
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}
foreach ( array( 'mentionbot_key', 'mentionbot_connected', 'mentionbot_pending' ) as $mentionbot_opt ) {
	delete_option( $mentionbot_opt );
}
