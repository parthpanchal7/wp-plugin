<?php
/**
 * Plugin Name:       Computer Class Management
 * Description:       A full-stack management system for computer classes, handling batches, attendance, and dynamic syllabus tracking.
 * Version:           1.0.0
 * Author:            Parth Panchal
 * Text Domain:       ccm
 */

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

// Define plugin constants for easy reference
define( 'CCM_VERSION', '1.0.0' );
define( 'CCM_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );

/**
 * The code that runs during plugin activation.
 */
function activate_computer_class_management() {
	require_once CCM_PLUGIN_DIR . 'includes/class-ccm-activator.php';
	CCM_Activator::activate();
}
register_activation_hook( __FILE__, 'activate_computer_class_management' );

/**
 * The code that runs during plugin deactivation.
 */
function deactivate_computer_class_management() {
	require_once CCM_PLUGIN_DIR . 'includes/class-ccm-deactivator.php';
	CCM_Deactivator::deactivate();
}
register_deactivation_hook( __FILE__, 'deactivate_computer_class_management' );

/**
 * Initialize the core plugin class (We will build this next)
 */
function run_computer_class_management() {
    require_once CCM_PLUGIN_DIR . 'includes/class-ccm-post-types.php';
    require_once CCM_PLUGIN_DIR . 'includes/class-ccm-meta-boxes.php';
    require_once CCM_PLUGIN_DIR . 'includes/class-ccm-db-helper.php';
    require_once CCM_PLUGIN_DIR . 'includes/class-ccm-frontend.php';

    new CCM_Frontend();
}

run_computer_class_management();