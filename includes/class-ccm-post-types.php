<?php
/**
 * Handles the registration of Custom Post Types.
 */
class CCM_Post_Types {

	public function __construct() {
		add_action( 'init', array( $this, 'register_courses_cpt' ) );
		add_action( 'init', array( $this, 'register_batches_cpt' ) );
	}

	public function register_courses_cpt() {
		$labels = array(
			'name'               => _x( 'Courses', 'post type general name', 'ccm' ),
			'singular_name'      => _x( 'Course', 'post type singular name', 'ccm' ),
			'menu_name'          => _x( 'Courses', 'admin menu', 'ccm' ),
			'name_admin_bar'     => _x( 'Course', 'add new on admin bar', 'ccm' ),
			'add_new'            => _x( 'Add New', 'course', 'ccm' ),
			'add_new_item'       => __( 'Add New Course', 'ccm' ),
			'new_item'           => __( 'New Course', 'ccm' ),
			'edit_item'          => __( 'Edit Course', 'ccm' ),
			'view_item'          => __( 'View Course', 'ccm' ),
			'all_items'          => __( 'All Courses', 'ccm' ),
			'search_items'       => __( 'Search Courses', 'ccm' ),
			'not_found'          => __( 'No courses found.', 'ccm' ),
			'not_found_in_trash' => __( 'No courses found in Trash.', 'ccm' )
		);

		$args = array(
			'labels'             => $labels,
			'public'             => true,
			'publicly_queryable' => true,
			'show_ui'            => true,
			'show_in_menu'       => true,
			'query_var'          => true,
			'rewrite'            => array( 'slug' => 'course' ),
			'capability_type'    => 'post',
			'has_archive'        => true,
			'hierarchical'       => false,
			'menu_position'      => 20,
			'menu_icon'          => 'dashicons-book', // Book icon
			'supports'           => array( 'title', 'editor', 'thumbnail' )
		);

		register_post_type( 'ccm_course', $args );
	}

	public function register_batches_cpt() {
		$labels = array(
			'name'               => _x( 'Batches', 'post type general name', 'ccm' ),
			'singular_name'      => _x( 'Batch', 'post type singular name', 'ccm' ),
			'menu_name'          => _x( 'Batches', 'admin menu', 'ccm' ),
			'add_new_item'       => __( 'Add New Batch', 'ccm' ),
			'all_items'          => __( 'All Batches', 'ccm' ),
		);

		$args = array(
			'labels'             => $labels,
			'public'             => false, // Batches don't need frontend single pages typically
			'show_ui'            => true,
			'show_in_menu'       => 'edit.php?post_type=ccm_course', // Put Batches under Courses menu
			'capability_type'    => 'post',
			'hierarchical'       => false,
			'supports'           => array( 'title' ) // Only title, the rest is custom meta
		);

		register_post_type( 'ccm_batch', $args );
	}
}

new CCM_Post_Types();