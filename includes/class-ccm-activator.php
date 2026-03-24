<?php

class CCM_Activator {

	public static function activate() {
		self::create_custom_tables();
		self::add_custom_roles();
        
        // Flush rewrite rules to ensure any custom endpoints or CPT URLs work immediately
        flush_rewrite_rules();
	}

	private static function create_custom_tables() {
		global $wpdb;
		$charset_collate = $wpdb->get_charset_collate();

		require_once( ABSPATH . 'wp-admin/includes/upgrade.php' );

		// 1. Attendance Table
		$table_name_attendance = $wpdb->prefix . 'ccm_attendance';
		$sql_attendance = "CREATE TABLE $table_name_attendance (
			id mediumint(9) NOT NULL AUTO_INCREMENT,
			batch_id mediumint(9) NOT NULL,
			student_id bigint(20) NOT NULL,
			date date NOT NULL,
			status varchar(20) NOT NULL,
			PRIMARY KEY  (id)
		) $charset_collate;";
		dbDelta( $sql_attendance );

		// 2. Topic Progress Table (The Two-Step Verification)
		$table_name_progress = $wpdb->prefix . 'ccm_topic_progress';
		$sql_progress = "CREATE TABLE $table_name_progress (
			id mediumint(9) NOT NULL AUTO_INCREMENT,
			batch_id mediumint(9) NOT NULL,
			course_id mediumint(9) NOT NULL,
			topic_id varchar(100) NOT NULL,
			faculty_marked_date datetime DEFAULT NULL,
			status varchar(50) DEFAULT 'pending' NOT NULL,
			PRIMARY KEY  (id)
		) $charset_collate;";
		dbDelta( $sql_progress );

		// 3. Student Verifications Table
		$table_name_verifications = $wpdb->prefix . 'ccm_student_topic_verifications';
		$sql_verifications = "CREATE TABLE $table_name_verifications (
			id mediumint(9) NOT NULL AUTO_INCREMENT,
			batch_id mediumint(9) NOT NULL,
			topic_id varchar(100) NOT NULL,
			student_id bigint(20) NOT NULL,
			verified_date datetime DEFAULT CURRENT_TIMESTAMP NOT NULL,
			PRIMARY KEY  (id)
		) $charset_collate;";
		dbDelta( $sql_verifications );
	}

	private static function add_custom_roles() {
		// Add Faculty Role
		add_role(
			'ccm_faculty',
			__( 'Faculty', 'ccm' ),
			array(
				'read'         => true,
				'edit_posts'   => false,
				'upload_files' => true,
			)
		);

		// Add Student Role
		add_role(
			'ccm_student',
			__( 'Student', 'ccm' ),
			array(
				'read' => true,
			)
		);
	}
}