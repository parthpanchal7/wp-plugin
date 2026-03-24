<?php
/**
 * Handles all front-end interfaces and shortcodes.
 */
class CCM_Frontend {

	public function __construct() {
		// 1. Main Shortcode & Setup
		add_shortcode( 'ccm_dashboard', array( $this, 'render_main_dashboard' ) );
		add_action( 'after_setup_theme', array( $this, 'hide_admin_bar_for_users' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_frontend_scripts' ) );

		// 2. Faculty AJAX Handlers
		add_action( 'wp_ajax_ccm_get_batch_students', array( $this, 'ajax_get_batch_students' ) );
		add_action( 'wp_ajax_ccm_submit_attendance', array( $this, 'ajax_submit_attendance' ) );
		add_action( 'wp_ajax_ccm_get_batch_syllabus', array( $this, 'ajax_get_batch_syllabus' ) );
		add_action( 'wp_ajax_ccm_faculty_mark_topic', array( $this, 'ajax_faculty_mark_topic' ) );
		add_action( 'wp_ajax_ccm_get_batch_report', array( $this, 'ajax_get_batch_report' ) );

		// 3. Student AJAX Handlers
		add_action( 'wp_ajax_ccm_student_verify_topic', array( $this, 'ajax_student_verify_topic' ) );

        add_action( 'wp_ajax_ccm_admin_get_overview', array( $this, 'ajax_admin_get_overview' ) );
        // Add these inside __construct() under your Admin AJAX Handlers
		add_action( 'wp_ajax_ccm_admin_manage_courses', array( $this, 'ajax_admin_manage_courses' ) );
		add_action( 'wp_ajax_ccm_admin_manage_batches', array( $this, 'ajax_admin_manage_batches' ) );
		add_action( 'wp_ajax_ccm_admin_manage_users', array( $this, 'ajax_admin_manage_users' ) );
        // Add this inside __construct()
		add_action( 'wp_ajax_ccm_admin_create_course', array( $this, 'ajax_admin_create_course' ) );
        add_action( 'wp_ajax_ccm_admin_create_batch', array( $this, 'ajax_admin_create_batch' ) );

        add_action( 'wp_ajax_ccm_admin_create_user', array( $this, 'ajax_admin_create_user' ) );
	}

    public function enqueue_frontend_scripts() {
		// Only load this script if we are on a page using our shortcode (optimization)
		global $post;
		if ( is_a( $post, 'WP_Post' ) && has_shortcode( $post->post_content, 'ccm_dashboard' ) ) {
            wp_enqueue_style( 'ccm-frontend-css', plugin_dir_url( dirname( __FILE__ ) ) . 'assets/css/ccm-frontend.css', array(), CCM_VERSION );
			wp_enqueue_script( 'ccm-frontend-js', plugin_dir_url( dirname( __FILE__ ) ) . 'assets/js/ccm-frontend.js', array(), CCM_VERSION, true );
			
			// Pass the admin-ajax.url and a security nonce to our JavaScript
			wp_localize_script( 'ccm-frontend-js', 'ccm_ajax', array(
				'ajax_url' => admin_url( 'admin-ajax.php' ),
				'nonce'    => wp_create_nonce( 'ccm_frontend_nonce' )
			) );
		}
	}

    public function ajax_get_batch_students() {
		check_ajax_referer( 'ccm_frontend_nonce', 'security' );

		$batch_id = isset( $_POST['batch_id'] ) ? absint( $_POST['batch_id'] ) : 0;
		if ( ! $batch_id ) {
			wp_send_json_error( 'Invalid batch ID' );
		}

		// Ensure the user is the faculty assigned to this batch
		$current_faculty = get_current_user_id();
		$assigned_faculty = get_post_meta( $batch_id, '_ccm_batch_faculty_id', true );
		if ( $current_faculty != $assigned_faculty && ! current_user_can( 'administrator' ) ) {
			wp_send_json_error( 'Unauthorized' );
		}

		$student_ids = get_post_meta( $batch_id, '_ccm_batch_students', true );
		if ( empty( $student_ids ) ) {
			wp_send_json_success( array( 'html' => '<div class="alert alert-info">No students assigned to this batch.</div>' ) );
		}

		// Build the HTML form to return to JS
		ob_start();
		echo '<div class="mt-3 p-3 border rounded bg-light">';
		echo '<h6>Record Attendance for Today (' . date('M d, Y') . ')</h6>';
		echo '<form class="ccm-attendance-form">';
		
		foreach ( $student_ids as $student_id ) {
			$student = get_userdata( $student_id );
			if ( $student ) {
				echo '<div class="d-flex justify-content-between align-items-center mb-2 pb-2 border-bottom">';
				echo '<span>' . esc_html( $student->display_name ) . '</span>';
				echo '<div>';
				echo '<label class="me-3"><input type="radio" name="attendance[' . $student_id . ']" value="present" checked> Present</label>';
				echo '<label><input type="radio" name="attendance[' . $student_id . ']" value="absent"> Absent</label>';
				echo '</div>';
				echo '</div>';
			}
		}
		
		echo '<button type="submit" class="btn btn-primary mt-2 w-100">Save Attendance</button>';
		echo '</form></div>';

		$html = ob_get_clean();
		wp_send_json_success( array( 'html' => $html ) );
	}

    public function ajax_submit_attendance() {
		check_ajax_referer( 'ccm_frontend_nonce', 'security' );

		$batch_id = isset( $_POST['batch_id'] ) ? absint( $_POST['batch_id'] ) : 0;
		$date     = isset( $_POST['date'] ) ? sanitize_text_field( $_POST['date'] ) : '';
		$records  = isset( $_POST['attendance'] ) ? $_POST['attendance'] : array();

		if ( ! $batch_id || empty( $records ) || empty( $date ) ) {
			wp_send_json_error( 'Missing data' );
		}

		// Loop through submitted data and insert/update database
		foreach ( $records as $student_id => $status ) {
			$clean_status = sanitize_text_field( $status );
			// Call our DB helper!
			CCM_DB_Helper::record_attendance( $batch_id, absint( $student_id ), $date, $clean_status );
		}

		wp_send_json_success( 'Attendance saved' );
	}

	/**
	 * Forcefully hide the top WP admin bar for Faculty and Students.
	 */
	public function hide_admin_bar_for_users() {
		if ( ! current_user_can( 'administrator' ) && ! is_admin() ) {
			show_admin_bar( false );
		}
	}

	/**
	 * The main routing method for [ccm_dashboard]
	 */
	public function render_main_dashboard() {
		// 1. If not logged in, show standard WP login form
		if ( ! is_user_logged_in() ) {
			ob_start();
			echo '<div class="ccm-login-wrapper container mt-5" style="max-width: 400px;">';
			echo '<div class="card shadow-sm"><div class="card-body">';
			echo '<h3 class="card-title text-center mb-4">Portal Login</h3>';
			wp_login_form( array( 'redirect' => get_permalink() ) );
			echo '</div></div></div>';
			return ob_get_clean();
		}

		$current_user = wp_get_current_user();
		$roles = (array) $current_user->roles;

		ob_start();
		
		echo '<div class="ccm-dashboard-container container mt-4">';
		echo '<div class="d-flex justify-content-between align-items-center mb-4">';
		echo '<h2>Welcome, ' . esc_html( $current_user->display_name ) . '</h2>';
		echo '<a href="' . wp_logout_url( get_permalink() ) . '" class="btn btn-outline-danger btn-sm">Log Out</a>';
		echo '</div>';

		// 2. Route based on role
		if ( in_array( 'administrator', $roles ) ) {
			$this->render_admin_dashboard();
		} elseif ( in_array( 'ccm_faculty', $roles ) ) {
			$this->render_faculty_dashboard( $current_user->ID );
		} elseif ( in_array( 'ccm_student', $roles ) ) {
			$this->render_student_dashboard( $current_user->ID );
		} else {
			echo '<div class="alert alert-warning">Your account does not have an assigned portal role.</div>';
		}

		echo '</div>'; // close container

		return ob_get_clean();
	}

	/**
	 * Renders the Admin Front-End UI (Placeholder for next step)
	 */
	/**
	 * Renders the Admin Dashboard (Frontend)
	 */
	private function render_admin_dashboard() {
		echo '<div class="ccm-app-layout">';
		
		// --- LEFT SIDEBAR (Admin Navigation) ---
		echo '<aside class="ccm-sidebar">';
		echo '<h4 class="ccm-sidebar-title">System Admin</h4>';
		
		echo '<div class="ccm-batch-group">';
		echo '<nav class="ccm-batch-nav">';
		// The active class is on the Overview by default
		echo '<button class="ccm-tab-btn active" data-action="ccm_admin_get_overview">Global Overview</button>';
		echo '<button class="ccm-tab-btn" data-action="ccm_admin_manage_courses">Manage Courses</button>';
		echo '<button class="ccm-tab-btn" data-action="ccm_admin_manage_batches">Manage Batches</button>';
		echo '<button class="ccm-tab-btn" data-action="ccm_admin_manage_users">Manage Users</button>';
		echo '</nav>';
		echo '</div>';
		
		echo '</aside>';

		// --- RIGHT MAIN CONTENT ---
		echo '<main class="ccm-main-content">';
		echo '<div id="ccm-dynamic-pane" class="ccm-content-card">';
		
		// We will trigger the Overview AJAX immediately via a tiny inline script below
		echo '<div class="ccm-loading-state"><div class="ccm-spinner"></div><p>Loading overview...</p></div>';

		echo '</div>'; // close dynamic-pane
		echo '</main>';
		echo '</div>'; // close app-layout

		// Auto-click the first tab to load the Overview immediately on page load
		echo '<script>
			document.addEventListener("DOMContentLoaded", function() {
				const firstTab = document.querySelector(".ccm-tab-btn[data-action=\'ccm_admin_get_overview\']");
				if(firstTab) firstTab.click();
			});
		</script>';
	}

	/**
	 * Renders the Student Front-End UI (Placeholder for later)
	 */
	/**
	 * Renders the Student Dashboard
	 */
	private function render_student_dashboard( $student_id ) {
		// 1. Find the batch this student belongs to. 
		// Since students are stored in a serialized array, we use a LIKE query.
		$batches = get_posts( array(
			'post_type'  => 'ccm_batch',
			'meta_query' => array(
				array(
					'key'     => '_ccm_batch_students',
					'value'   => 'i:' . $student_id . ';', // Looks for the exact serialized integer
					'compare' => 'LIKE'
				)
			),
			'posts_per_page' => 1
		) );

		if ( empty( $batches ) ) {
			echo '<div class="alert alert-warning">You are not currently enrolled in any active batches.</div>';
			return;
		}

		$batch = $batches[0];
		$batch_id = $batch->ID;
		$course_id = get_post_meta( $batch_id, '_ccm_batch_course_id', true );
		$timing = get_post_meta( $batch_id, '_ccm_batch_timing', true );
		
		// 2. Get Attendance Stats
		global $wpdb;
		$attendance_table = $wpdb->prefix . 'ccm_attendance';
		$total_classes = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(id) FROM $attendance_table WHERE batch_id = %d AND student_id = %d", $batch_id, $student_id ) );
		$present_classes = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(id) FROM $attendance_table WHERE batch_id = %d AND student_id = %d AND status = 'present'", $batch_id, $student_id ) );
		
		$attendance_percentage = $total_classes > 0 ? round( ($present_classes / $total_classes) * 100 ) : 0;

		// 3. Render the UI
		echo '<div class="row">';
		
		// --- Column 1: Batch Info & Attendance ---
		echo '<div class="col-md-4 mb-4">';
		echo '<div class="card shadow-sm h-100">';
		echo '<div class="card-header bg-success text-white"><h5 class="mb-0">My Enrollment</h5></div>';
		echo '<div class="card-body">';
		echo '<p><strong>Batch:</strong> ' . esc_html( $batch->post_title ) . '</p>';
		echo '<p><strong>Course:</strong> ' . esc_html( get_the_title( $course_id ) ) . '</p>';
		echo '<p><strong>Timing:</strong> ' . esc_html( $timing ) . '</p>';
		echo '<hr>';
		echo '<h3 class="text-center">' . esc_html( $attendance_percentage ) . '%</h3>';
		echo '<p class="text-center text-muted mb-0">Attendance (' . $present_classes . '/' . $total_classes . ')</p>';
		echo '</div></div></div>';

		// --- Column 2: Syllabus & Verification ---
		echo '<div class="col-md-8 mb-4">';
		echo '<div class="card shadow-sm h-100">';
		echo '<div class="card-header bg-dark text-white"><h5 class="mb-0">Course Syllabus & Progress</h5></div>';
		echo '<div class="card-body">';
		
		$topics = get_post_meta( $course_id, '_ccm_course_topics', true );
		
		if ( empty( $topics ) ) {
			echo '<p>No syllabus topics have been added to this course yet.</p>';
		} else {
			echo '<ul class="list-group">';
			$progress_table = $wpdb->prefix . 'ccm_topic_progress';
			$verifications_table = $wpdb->prefix . 'ccm_student_topic_verifications';

			foreach ( $topics as $topic ) {
				// Check global topic status
				$topic_status = $wpdb->get_var( $wpdb->prepare( "SELECT status FROM $progress_table WHERE batch_id = %d AND topic_id = %s", $batch_id, $topic ) );
				
				// Check if THIS student has verified it
				$student_verified = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $verifications_table WHERE batch_id = %d AND topic_id = %s AND student_id = %d", $batch_id, $topic, $student_id ) );

				echo '<li class="list-group-item d-flex justify-content-between align-items-center">';
				echo '<span>' . esc_html( $topic ) . '</span>';
				
				if ( $topic_status === 'completed' ) {
					echo '<span class="badge bg-success rounded-pill">Completed</span>';
				} elseif ( $topic_status === 'faculty_done' ) {
					if ( $student_verified ) {
						echo '<span class="badge bg-info rounded-pill">Verified (Waiting on others)</span>';
					} else {
						// Action Required! Faculty marked it done, this student needs to verify.
						echo '<button class="btn btn-sm btn-warning ccm-verify-topic" data-batch="' . esc_attr( $batch_id ) . '" data-topic="' . esc_attr( $topic ) . '">Confirm Completion</button>';
					}
				} else {
					echo '<span class="badge bg-secondary rounded-pill">Pending</span>';
				}
				echo '</li>';
			}
			echo '</ul>';
		}
		
		echo '</div></div></div>'; // Close Col & Card
		echo '</div>'; // Close Row
	}

	// === Add this inside your __construct() method at the top of the file ===
	// add_action( 'wp_ajax_ccm_student_verify_topic', array( $this, 'ajax_student_verify_topic' ) );

	/**
	 * AJAX Handler for Student Topic Verification
	 */
	public function ajax_student_verify_topic() {
		check_ajax_referer( 'ccm_frontend_nonce', 'security' );

		$batch_id = isset( $_POST['batch_id'] ) ? absint( $_POST['batch_id'] ) : 0;
		$topic_id = isset( $_POST['topic_id'] ) ? sanitize_text_field( wp_unslash( $_POST['topic_id'] ) ) : '';
		$student_id = get_current_user_id();

		if ( ! $batch_id || empty( $topic_id ) || ! $student_id ) {
			wp_send_json_error( 'Invalid data' );
		}

		// Call our Database Helper
		$verified = CCM_DB_Helper::verify_topic_student( $batch_id, $topic_id, $student_id );

		if ( $verified ) {
			wp_send_json_success( 'Topic verified successfully.' );
		} else {
			wp_send_json_error( 'Could not verify topic. You may have already verified it.' );
		}
	}

	/**
	 * Renders the Faculty Dashboard
	 */
	/**
	 * Renders the Faculty Dashboard (Modern App Layout)
	 */
	private function render_faculty_dashboard( $faculty_id ) {
		$batches = get_posts( array(
			'post_type'  => 'ccm_batch',
			'meta_key'   => '_ccm_batch_faculty_id',
			'meta_value' => $faculty_id,
			'posts_per_page' => -1,
		) );

		if ( empty( $batches ) ) {
			echo '<div class="ccm-alert ccm-alert-warning">You are not currently assigned to any batches.</div>';
			return;
		}

		echo '<div class="ccm-app-layout">';
		
		// --- LEFT SIDEBAR (Navigation Tabs) ---
		echo '<aside class="ccm-sidebar">';
		echo '<h4 class="ccm-sidebar-title">Assigned Batches</h4>';
		
		foreach ( $batches as $batch ) {
			$course_id = get_post_meta( $batch->ID, '_ccm_batch_course_id', true );
			$course_title = $course_id ? get_the_title( $course_id ) : 'No Course Assigned';

			echo '<div class="ccm-batch-group">';
			echo '<div class="ccm-batch-header">';
			echo '<h5>' . esc_html( $batch->post_title ) . '</h5>';
			echo '<span class="ccm-batch-meta">' . esc_html( $course_title ) . '</span>';
			echo '</div>';

			// The "Tabs"
			echo '<nav class="ccm-batch-nav">';
			echo '<button class="ccm-tab-btn" data-action="ccm_get_batch_students" data-batch-id="' . esc_attr( $batch->ID ) . '">Take Attendance</button>';
			echo '<button class="ccm-tab-btn" data-action="ccm_get_batch_syllabus" data-batch-id="' . esc_attr( $batch->ID ) . '">Manage Syllabus</button>';
			echo '<button class="ccm-tab-btn" data-action="ccm_get_batch_report" data-batch-id="' . esc_attr( $batch->ID ) . '">View Report</button>';
			echo '</nav>';
			echo '</div>';
		}
		echo '</aside>';

		// --- RIGHT MAIN CONTENT (The Display Pane) ---
		echo '<main class="ccm-main-content">';
		echo '<div id="ccm-dynamic-pane" class="ccm-content-card">';
		
		// Initial Empty State
		echo '<div class="ccm-empty-state">';
		echo '<svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" class="ccm-icon-muted"><rect x="3" y="3" width="18" height="18" rx="2" ry="2"></rect><line x1="9" y1="3" x2="9" y2="21"></line></svg>';
		echo '<h3>Select a module</h3>';
		echo '<p>Choose an action from the sidebar to view details.</p>';
		echo '</div>';

		echo '</div>'; // close dynamic-pane
		echo '</main>';
		
		echo '</div>'; // close app-layout
	}

    /**
	 * AJAX: Fetch Syllabus for Faculty to Manage
	 */
	public function ajax_get_batch_syllabus() {
		check_ajax_referer( 'ccm_frontend_nonce', 'security' );

		$batch_id = isset( $_POST['batch_id'] ) ? absint( $_POST['batch_id'] ) : 0;
		if ( ! $batch_id ) wp_send_json_error( 'Invalid batch ID' );

		$course_id = get_post_meta( $batch_id, '_ccm_batch_course_id', true );
		$topics = get_post_meta( $course_id, '_ccm_course_topics', true );

		if ( empty( $topics ) ) {
			wp_send_json_success( array( 'html' => '<div class="alert alert-info">No syllabus topics found for this course.</div>' ) );
		}

		global $wpdb;
		$progress_table = $wpdb->prefix . 'ccm_topic_progress';

		ob_start();
		echo '<div class="mt-3 p-3 border rounded bg-light ccm-syllabus-panel-inner">';
		echo '<h6>Manage Course Syllabus</h6>';
		echo '<ul class="list-group">';

		foreach ( $topics as $topic ) {
			$status = $wpdb->get_var( $wpdb->prepare( "SELECT status FROM $progress_table WHERE batch_id = %d AND topic_id = %s", $batch_id, $topic ) );
			
			echo '<li class="list-group-item d-flex justify-content-between align-items-center">';
			echo '<span>' . esc_html( $topic ) . '</span>';
			
			if ( $status === 'completed' ) {
				echo '<span class="badge bg-success rounded-pill">Fully Completed</span>';
			} elseif ( $status === 'faculty_done' ) {
				echo '<span class="badge bg-info rounded-pill">Awaiting Student Verification</span>';
			} else {
				// Pending - Show the button
				echo '<button class="btn btn-sm btn-primary ccm-mark-topic-done" data-batch="' . esc_attr( $batch_id ) . '" data-course="' . esc_attr( $course_id ) . '" data-topic="' . esc_attr( $topic ) . '">Mark Done</button>';
			}
			echo '</li>';
		}

		echo '</ul></div>';

		wp_send_json_success( array( 'html' => ob_get_clean() ) );
	}

	/**
	 * AJAX: Save Faculty Topic Completion
	 */
	public function ajax_faculty_mark_topic() {
		check_ajax_referer( 'ccm_frontend_nonce', 'security' );

		$batch_id = isset( $_POST['batch_id'] ) ? absint( $_POST['batch_id'] ) : 0;
		$course_id = isset( $_POST['course_id'] ) ? absint( $_POST['course_id'] ) : 0;
		$topic_id = isset( $_POST['topic_id'] ) ? sanitize_text_field( wp_unslash( $_POST['topic_id'] ) ) : '';

		if ( ! $batch_id || ! $course_id || empty( $topic_id ) ) {
			wp_send_json_error( 'Missing data' );
		}

		// Call our DB Helper to save the progress!
		$result = CCM_DB_Helper::mark_topic_faculty_done( $batch_id, $course_id, $topic_id );

		if ( $result !== false ) {
			wp_send_json_success( 'Topic marked as done.' );
		} else {
			wp_send_json_error( 'Database error.' );
		}
	}

    /**
	 * AJAX: Generate the Batch Report for Faculty/Admin
	 */
	public function ajax_get_batch_report() {
		check_ajax_referer( 'ccm_frontend_nonce', 'security' );

		$batch_id = isset( $_POST['batch_id'] ) ? absint( $_POST['batch_id'] ) : 0;
		if ( ! $batch_id ) wp_send_json_error( 'Invalid batch ID' );

		global $wpdb;
		$attendance_table = $wpdb->prefix . 'ccm_attendance';
		$progress_table   = $wpdb->prefix . 'ccm_topic_progress';

		// --- 1. Gather Syllabus Stats ---
		$course_id = get_post_meta( $batch_id, '_ccm_batch_course_id', true );
		$topics = get_post_meta( $course_id, '_ccm_course_topics', true ) ?: array();
		$total_topics = count( $topics );
		$completed_topics = 0;

		if ( $total_topics > 0 ) {
			$completed_topics = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(id) FROM $progress_table WHERE batch_id = %d AND status = 'completed'", $batch_id ) );
		}
		
		$syllabus_percentage = $total_topics > 0 ? round( ($completed_topics / $total_topics) * 100 ) : 0;

		// --- 2. Gather Attendance Stats ---
		$students = get_post_meta( $batch_id, '_ccm_batch_students', true ) ?: array();
		
		// Find how many unique dates attendance was taken for this batch
		$total_classes_held = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT date) FROM $attendance_table WHERE batch_id = %d", $batch_id ) );

		ob_start();
		echo '<div class="mt-4 p-4 border rounded bg-white shadow-sm ccm-report-panel-inner">';
		echo '<h5 class="border-bottom pb-2 mb-3">Batch Performance Report</h5>';

		// Syllabus Progress Bar
		echo '<div class="mb-4">';
		echo '<strong>Syllabus Progress: ' . esc_html( $syllabus_percentage ) . '%</strong> (' . $completed_topics . '/' . $total_topics . ' Topics)';
		echo '<div class="progress mt-2" style="height: 20px;">';
		echo '<div class="progress-bar bg-success" role="progressbar" style="width: ' . esc_attr( $syllabus_percentage ) . '%;" aria-valuenow="' . esc_attr( $syllabus_percentage ) . '" aria-valuemin="0" aria-valuemax="100"></div>';
		echo '</div></div>';

		// Student Attendance Table
		echo '<div>';
		echo '<strong>Student Attendance Overview</strong> (Total Classes: ' . $total_classes_held . ')';
		
		if ( empty( $students ) ) {
			echo '<p class="text-muted mt-2">No students assigned to this batch.</p>';
		} else {
			echo '<div class="table-responsive mt-2"><table class="table table-sm table-bordered">';
			echo '<thead class="table-light"><tr><th>Student</th><th>Present</th><th>Absent</th><th>Percentage</th></tr></thead><tbody>';
			
			foreach ( $students as $student_id ) {
				$student = get_userdata( $student_id );
				if ( ! $student ) continue;

				$present = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(id) FROM $attendance_table WHERE batch_id = %d AND student_id = %d AND status = 'present'", $batch_id, $student_id ) );
				$absent = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(id) FROM $attendance_table WHERE batch_id = %d AND student_id = %d AND status = 'absent'", $batch_id, $student_id ) );
				
				$student_total = $present + $absent; // Might be less than total_classes_held if they enrolled late
				$percentage = $student_total > 0 ? round( ($present / $student_total) * 100 ) : 0;

				// Highlight low attendance in red
				$text_class = $percentage < 75 && $student_total > 0 ? 'text-danger fw-bold' : 'text-success';

				echo '<tr>';
				echo '<td>' . esc_html( $student->display_name ) . '</td>';
				echo '<td>' . $present . '</td>';
				echo '<td>' . $absent . '</td>';
				echo '<td class="' . $text_class . '">' . $percentage . '%</td>';
				echo '</tr>';
			}
			echo '</tbody></table></div>';
		}
		echo '</div>'; // End Attendance Section

		echo '<button class="btn btn-sm btn-outline-secondary mt-3 ccm-close-report">Close Report</button>';
		echo '</div>';

		wp_send_json_success( array( 'html' => ob_get_clean() ) );
	}

    /**
	 * AJAX: Admin Global Overview Stats
	 */
	public function ajax_admin_get_overview() {
		check_ajax_referer( 'ccm_frontend_nonce', 'security' );
		if ( ! current_user_can( 'administrator' ) ) wp_send_json_error( 'Unauthorized' );

		// Gather counts
		$course_count = wp_count_posts( 'ccm_course' )->publish ?? 0;
		$batch_count  = wp_count_posts( 'ccm_batch' )->publish ?? 0;
		
		$faculty_query = new WP_User_Query( array( 'role' => 'ccm_faculty', 'fields' => 'ID' ) );
		$student_query = new WP_User_Query( array( 'role' => 'ccm_student', 'fields' => 'ID' ) );
		
		$total_faculty = $faculty_query->get_total();
		$total_students = $student_query->get_total();

		ob_start();
		echo '<h6>System Overview</h6>';
		
		// We can reuse the grid CSS for "Stat Cards"
		echo '<div class="row mt-4">';
		
		// Students Card
		echo '<div class="col-md-6 mb-4"><div class="card" style="padding: 1.5rem; border-left: 4px solid var(--ccm-primary);">';
		echo '<h3 style="margin:0; font-size:2rem;">' . esc_html( $total_students ) . '</h3>';
		echo '<span class="text-muted">Total Enrolled Students</span>';
		echo '</div></div>';

		// Faculty Card
		echo '<div class="col-md-6 mb-4"><div class="card" style="padding: 1.5rem; border-left: 4px solid var(--ccm-info);">';
		echo '<h3 style="margin:0; font-size:2rem;">' . esc_html( $total_faculty ) . '</h3>';
		echo '<span class="text-muted">Active Faculties</span>';
		echo '</div></div>';

		// Courses Card
		echo '<div class="col-md-6 mb-4"><div class="card" style="padding: 1.5rem; border-left: 4px solid var(--ccm-success);">';
		echo '<h3 style="margin:0; font-size:2rem;">' . esc_html( $course_count ) . '</h3>';
		echo '<span class="text-muted">Published Courses</span>';
		echo '</div></div>';

		// Batches Card
		echo '<div class="col-md-6 mb-4"><div class="card" style="padding: 1.5rem; border-left: 4px solid var(--ccm-warning);">';
		echo '<h3 style="margin:0; font-size:2rem;">' . esc_html( $batch_count ) . '</h3>';
		echo '<span class="text-muted">Active Batches</span>';
		echo '</div></div>';

		echo '</div>'; // close row

		// Quick Action Hint
		echo '<div class="mt-4 p-4" style="background: var(--ccm-bg-sidebar); border-radius: var(--ccm-radius-md);">';
		echo '<strong>Welcome to the Admin Portal.</strong> Use the sidebar on the left to create new courses, manage class batches, or onboard new students and faculty members without ever needing to access the WordPress backend.';
		echo '</div>';

		wp_send_json_success( array( 'html' => ob_get_clean() ) );
	}

    /**
	 * AJAX: Admin Manage Courses View
	 */
	public function ajax_admin_manage_courses() {
		check_ajax_referer( 'ccm_frontend_nonce', 'security' );
		if ( ! current_user_can( 'administrator' ) ) wp_send_json_error( 'Unauthorized' );

		$courses = get_posts( array(
			'post_type'      => 'ccm_course',
			'posts_per_page' => -1,
			'post_status'    => 'publish'
		) );

		ob_start();
		echo '<div class="ccm-admin-header" style="display:flex; justify-content:space-between; align-items:center; margin-bottom: 2rem; border-bottom: 1px solid var(--ccm-border); padding-bottom: 1rem;">';
		echo '<h6 style="margin:0;">Manage Courses</h6>';
		echo '<button class="btn btn-primary btn-sm" id="ccm-toggle-course-form">+ Add New Course</button>';
		echo '</div>';

		// --- Hidden Form to Create a Course ---
		echo '<div id="ccm-add-course-form-container" style="display:none; background: var(--ccm-bg-sidebar); padding: 1.5rem; border-radius: var(--ccm-radius-md); margin-bottom: 2rem;">';
		echo '<h5 style="margin-top:0;">Create New Course</h5>';
		echo '<form id="ccm-admin-create-course-form">';
		echo '<div style="margin-bottom: 1rem;">';
		echo '<label style="display:block; font-weight:600; margin-bottom:0.5rem;">Course Title</label>';
		echo '<input type="text" name="course_title" required style="width:100%; padding:0.5rem; border:1px solid var(--ccm-border-strong); border-radius:var(--ccm-radius-sm);">';
		echo '</div>';
		
		echo '<div style="margin-bottom: 1rem;">';
		echo '<label style="display:block; font-weight:600; margin-bottom:0.5rem;">Syllabus Topics (One per line)</label>';
		echo '<textarea name="course_topics" rows="5" placeholder="Introduction to C\nVariables and Data Types\nFunctions..." style="width:100%; padding:0.5rem; border:1px solid var(--ccm-border-strong); border-radius:var(--ccm-radius-sm); font-family:inherit;"></textarea>';
		echo '<small class="text-muted">Type each topic on a new line. We will convert these into trackable syllabus items.</small>';
		echo '</div>';

		echo '<div style="display:flex; gap:1rem;">';
		echo '<button type="submit" class="btn btn-primary">Save Course</button>';
		echo '<button type="button" class="btn btn-outline-secondary" id="ccm-cancel-course-form">Cancel</button>';
		echo '</div>';
		echo '</form>';
		echo '</div>';

		// --- List Existing Courses ---
		if ( empty( $courses ) ) {
			echo '<div class="ccm-empty-state"><p>No courses found. Create one above!</p></div>';
		} else {
			echo '<div class="table-responsive"><table class="table">';
			echo '<thead><tr><th>Course Name</th><th>Total Topics</th><th>Actions</th></tr></thead><tbody>';
			
			foreach ( $courses as $course ) {
				$topics = get_post_meta( $course->ID, '_ccm_course_topics', true ) ?: array();
				echo '<tr>';
				echo '<td class="fw-bold">' . esc_html( $course->post_title ) . '</td>';
				echo '<td><span class="badge bg-info">' . count( $topics ) . ' Topics</span></td>';
				echo '<td><button class="btn btn-sm btn-outline-secondary" disabled>Edit (Coming Soon)</button></td>';
				echo '</tr>';
			}
			echo '</tbody></table></div>';
		}

		// A tiny bit of inline JS to make the form slide open/closed
		echo '<script>
			document.getElementById("ccm-toggle-course-form")?.addEventListener("click", function() {
				document.getElementById("ccm-add-course-form-container").style.display = "block";
				this.style.display = "none";
			});
			document.getElementById("ccm-cancel-course-form")?.addEventListener("click", function() {
				document.getElementById("ccm-add-course-form-container").style.display = "none";
				document.getElementById("ccm-toggle-course-form").style.display = "block";
			});
		</script>';

		wp_send_json_success( array( 'html' => ob_get_clean() ) );
	}

	/**
	 * AJAX: Admin Manage Batches View (Placeholder)
	 */
/**
	 * AJAX: Admin Manage Batches View
	 */
	public function ajax_admin_manage_batches() {
		check_ajax_referer( 'ccm_frontend_nonce', 'security' );
		if ( ! current_user_can( 'administrator' ) ) wp_send_json_error( 'Unauthorized' );

		// 1. Fetch Relational Data for the Form
		$courses = get_posts( array( 'post_type' => 'ccm_course', 'posts_per_page' => -1 ) );
		$faculties = get_users( array( 'role' => 'ccm_faculty' ) );
		$students = get_users( array( 'role' => 'ccm_student' ) );
		
		// 2. Fetch Existing Batches for the Data Table
		$batches = get_posts( array( 'post_type' => 'ccm_batch', 'posts_per_page' => -1 ) );

		ob_start();
		
		// --- Header ---
		echo '<div class="ccm-admin-header" style="display:flex; justify-content:space-between; align-items:center; margin-bottom: 2rem; border-bottom: 1px solid var(--ccm-border); padding-bottom: 1rem;">';
		echo '<h6 style="margin:0;">Manage Batches</h6>';
		echo '<button class="btn btn-primary btn-sm" id="ccm-toggle-batch-form">+ Create New Batch</button>';
		echo '</div>';

		// --- Hidden Form to Create a Batch ---
		echo '<div id="ccm-add-batch-form-container" style="display:none; background: var(--ccm-bg-sidebar); padding: 1.5rem; border-radius: var(--ccm-radius-md); margin-bottom: 2rem;">';
		echo '<h5 style="margin-top:0; margin-bottom: 1.5rem;">Create New Batch</h5>';
		echo '<form id="ccm-admin-create-batch-form">';
		
		echo '<div class="row">';
		
		// Batch Identifier
		echo '<div class="col-md-6" style="margin-bottom: 1rem;">';
		echo '<label style="display:block; font-weight:600; margin-bottom:0.5rem;">Batch Identifier (Name)</label>';
		echo '<input type="text" name="batch_name" required placeholder="e.g. Fall 2026 Morning" style="width:100%; padding:0.5rem; border:1px solid var(--ccm-border-strong); border-radius:var(--ccm-radius-sm);">';
		echo '</div>';

		// Timing
		echo '<div class="col-md-6" style="margin-bottom: 1rem;">';
		echo '<label style="display:block; font-weight:600; margin-bottom:0.5rem;">Schedule / Timing</label>';
		echo '<input type="text" name="batch_timing" required placeholder="e.g. Mon-Wed 10:00 AM" style="width:100%; padding:0.5rem; border:1px solid var(--ccm-border-strong); border-radius:var(--ccm-radius-sm);">';
		echo '</div>';

		// Course Dropdown
		echo '<div class="col-md-6" style="margin-bottom: 1rem;">';
		echo '<label style="display:block; font-weight:600; margin-bottom:0.5rem;">Assign Course</label>';
		echo '<select name="course_id" required style="width:100%; padding:0.5rem; border:1px solid var(--ccm-border-strong); border-radius:var(--ccm-radius-sm);">';
		echo '<option value="">-- Select a Course --</option>';
		foreach ( $courses as $course ) { echo '<option value="' . esc_attr( $course->ID ) . '">' . esc_html( $course->post_title ) . '</option>'; }
		echo '</select></div>';

		// Faculty Dropdown
		echo '<div class="col-md-6" style="margin-bottom: 1rem;">';
		echo '<label style="display:block; font-weight:600; margin-bottom:0.5rem;">Assign Faculty</label>';
		echo '<select name="faculty_id" required style="width:100%; padding:0.5rem; border:1px solid var(--ccm-border-strong); border-radius:var(--ccm-radius-sm);">';
		echo '<option value="">-- Select Faculty --</option>';
		foreach ( $faculties as $faculty ) { echo '<option value="' . esc_attr( $faculty->ID ) . '">' . esc_html( $faculty->display_name ) . '</option>'; }
		echo '</select></div>';

		echo '</div>'; // close row

		// Student Checkboxes (Scrollable Container)
		echo '<div style="margin-bottom: 1.5rem;">';
		echo '<label style="display:block; font-weight:600; margin-bottom:0.5rem;">Assign Students</label>';
		echo '<div style="max-height: 150px; overflow-y: auto; background: #fff; border: 1px solid var(--ccm-border-strong); padding: 1rem; border-radius: var(--ccm-radius-sm);">';
		if ( empty( $students ) ) {
			echo '<span class="text-muted">No students found. Add users first.</span>';
		} else {
			foreach ( $students as $student ) {
				echo '<label style="display:block; margin-bottom:0.25rem; font-weight:400; cursor:pointer;">';
				echo '<input type="checkbox" name="student_ids[]" value="' . esc_attr( $student->ID ) . '" style="margin-right:0.5rem;"> ';
				echo esc_html( $student->display_name ) . ' <span class="text-muted" style="font-size:0.8rem;">(' . esc_html( $student->user_email ) . ')</span>';
				echo '</label>';
			}
		}
		echo '</div></div>';

		// Buttons
		echo '<div style="display:flex; gap:1rem;">';
		echo '<button type="submit" class="btn btn-primary">Save Batch</button>';
		echo '<button type="button" class="btn btn-outline-secondary" id="ccm-cancel-batch-form">Cancel</button>';
		echo '</div>';
		echo '</form></div>';

		// --- List Existing Batches ---
		if ( empty( $batches ) ) {
			echo '<div class="ccm-empty-state"><p>No batches exist yet. Create one above.</p></div>';
		} else {
			echo '<div class="table-responsive"><table class="table">';
			echo '<thead><tr><th>Batch Name</th><th>Course</th><th>Faculty</th><th>Students</th></tr></thead><tbody>';
			
			foreach ( $batches as $batch ) {
				$c_id  = get_post_meta( $batch->ID, '_ccm_batch_course_id', true );
				$f_id  = get_post_meta( $batch->ID, '_ccm_batch_faculty_id', true );
				$s_ids = get_post_meta( $batch->ID, '_ccm_batch_students', true ) ?: array();
				
				$c_title = $c_id ? get_the_title( $c_id ) : 'Unassigned';
				$f_name  = $f_id ? get_userdata( $f_id )->display_name : 'Unassigned';

				echo '<tr>';
				echo '<td class="fw-bold">' . esc_html( $batch->post_title ) . '<br><span class="text-muted" style="font-size:0.75rem;">' . esc_html( get_post_meta( $batch->ID, '_ccm_batch_timing', true ) ) . '</span></td>';
				echo '<td>' . esc_html( $c_title ) . '</td>';
				echo '<td>' . esc_html( $f_name ) . '</td>';
				echo '<td><span class="badge bg-secondary">' . count( $s_ids ) . '</span></td>';
				echo '</tr>';
			}
			echo '</tbody></table></div>';
		}

		echo '<script>
			document.getElementById("ccm-toggle-batch-form")?.addEventListener("click", function() {
				document.getElementById("ccm-add-batch-form-container").style.display = "block";
				this.style.display = "none";
			});
			document.getElementById("ccm-cancel-batch-form")?.addEventListener("click", function() {
				document.getElementById("ccm-add-batch-form-container").style.display = "none";
				document.getElementById("ccm-toggle-batch-form").style.display = "block";
			});
		</script>';

		wp_send_json_success( array( 'html' => ob_get_clean() ) );
	}

	/**
	 * AJAX: Save the newly created Batch from the Frontend Admin
	 */
	public function ajax_admin_create_batch() {
		check_ajax_referer( 'ccm_frontend_nonce', 'security' );
		if ( ! current_user_can( 'administrator' ) ) wp_send_json_error( 'Unauthorized' );

		// Sanitize standard fields
		$name   = isset( $_POST['batch_name'] ) ? sanitize_text_field( wp_unslash( $_POST['batch_name'] ) ) : '';
		$timing = isset( $_POST['batch_timing'] ) ? sanitize_text_field( wp_unslash( $_POST['batch_timing'] ) ) : '';
		$c_id   = isset( $_POST['course_id'] ) ? absint( $_POST['course_id'] ) : 0;
		$f_id   = isset( $_POST['faculty_id'] ) ? absint( $_POST['faculty_id'] ) : 0;
		
		// Sanitize array of student IDs
		$s_ids  = isset( $_POST['student_ids'] ) && is_array( $_POST['student_ids'] ) ? array_map( 'absint', $_POST['student_ids'] ) : array();

		if ( empty( $name ) || ! $c_id || ! $f_id ) {
			wp_send_json_error( 'Name, Course, and Faculty are required.' );
		}

		// 1. Create the Batch Post
		$post_id = wp_insert_post( array(
			'post_title'  => $name,
			'post_type'   => 'ccm_batch',
			'post_status' => 'publish',
		) );

		if ( is_wp_error( $post_id ) || $post_id === 0 ) wp_send_json_error( 'Database error creating batch.' );

		// 2. Save Relational Post Meta
		update_post_meta( $post_id, '_ccm_batch_timing', $timing );
		update_post_meta( $post_id, '_ccm_batch_course_id', $c_id );
		update_post_meta( $post_id, '_ccm_batch_faculty_id', $f_id );
		update_post_meta( $post_id, '_ccm_batch_students', $s_ids );

		wp_send_json_success( 'Batch created successfully!' );
	}

	/**
	 * AJAX: Admin Manage Users View
	 */
	public function ajax_admin_manage_users() {
		check_ajax_referer( 'ccm_frontend_nonce', 'security' );
		if ( ! current_user_can( 'administrator' ) ) wp_send_json_error( 'Unauthorized' );

		// Fetch our custom users
		$faculties = get_users( array( 'role' => 'ccm_faculty' ) );
		$students  = get_users( array( 'role' => 'ccm_student' ) );
		$all_users = array_merge( $faculties, $students );

		ob_start();
		
		// --- Header ---
		echo '<div class="ccm-admin-header" style="display:flex; justify-content:space-between; align-items:center; margin-bottom: 2rem; border-bottom: 1px solid var(--ccm-border); padding-bottom: 1rem;">';
		echo '<h6 style="margin:0;">Manage Users</h6>';
		echo '<button class="btn btn-primary btn-sm" id="ccm-toggle-user-form">+ Create New User</button>';
		echo '</div>';

		// --- Hidden Form to Create a User ---
		echo '<div id="ccm-add-user-form-container" style="display:none; background: var(--ccm-bg-sidebar); padding: 1.5rem; border-radius: var(--ccm-radius-md); margin-bottom: 2rem;">';
		echo '<h5 style="margin-top:0; margin-bottom: 1.5rem;">Register Faculty or Student</h5>';
		echo '<form id="ccm-admin-create-user-form">';
		
		echo '<div class="row">';
		
		// First & Last Name
		echo '<div class="col-md-6" style="margin-bottom: 1rem;">';
		echo '<label style="display:block; font-weight:600; margin-bottom:0.5rem;">First Name</label>';
		echo '<input type="text" name="first_name" required style="width:100%; padding:0.5rem; border:1px solid var(--ccm-border-strong); border-radius:var(--ccm-radius-sm);">';
		echo '</div>';
		echo '<div class="col-md-6" style="margin-bottom: 1rem;">';
		echo '<label style="display:block; font-weight:600; margin-bottom:0.5rem;">Last Name</label>';
		echo '<input type="text" name="last_name" required style="width:100%; padding:0.5rem; border:1px solid var(--ccm-border-strong); border-radius:var(--ccm-radius-sm);">';
		echo '</div>';

		// Email (Acts as Username)
		echo '<div class="col-md-6" style="margin-bottom: 1rem;">';
		echo '<label style="display:block; font-weight:600; margin-bottom:0.5rem;">Email Address</label>';
		echo '<input type="email" name="user_email" required style="width:100%; padding:0.5rem; border:1px solid var(--ccm-border-strong); border-radius:var(--ccm-radius-sm);">';
		echo '</div>';

		// Role Selection
		echo '<div class="col-md-6" style="margin-bottom: 1rem;">';
		echo '<label style="display:block; font-weight:600; margin-bottom:0.5rem;">Assign Role</label>';
		echo '<select name="user_role" required style="width:100%; padding:0.5rem; border:1px solid var(--ccm-border-strong); border-radius:var(--ccm-radius-sm);">';
		echo '<option value="">-- Select Role --</option>';
		echo '<option value="ccm_student">Student</option>';
		echo '<option value="ccm_faculty">Faculty</option>';
		echo '</select></div>';

		echo '</div>'; // close row

		echo '<div style="margin-bottom: 1.5rem; padding: 1rem; background: #fff; border: 1px dashed var(--ccm-border-strong); border-radius: var(--ccm-radius-sm);">';
		echo '<small class="text-muted"><strong>Note:</strong> A secure password will be automatically generated and emailed to the user.</small>';
		echo '</div>';

		// Buttons
		echo '<div style="display:flex; gap:1rem;">';
		echo '<button type="submit" class="btn btn-primary">Register User</button>';
		echo '<button type="button" class="btn btn-outline-secondary" id="ccm-cancel-user-form">Cancel</button>';
		echo '</div>';
		echo '</form></div>';

		// --- List Existing Users ---
		if ( empty( $all_users ) ) {
			echo '<div class="ccm-empty-state"><p>No portal users exist yet.</p></div>';
		} else {
			echo '<div class="table-responsive"><table class="table">';
			echo '<thead><tr><th>Name</th><th>Email</th><th>Role</th></tr></thead><tbody>';
			
			foreach ( $all_users as $user ) {
				$role_display = in_array( 'ccm_faculty', (array) $user->roles ) ? '<span class="badge bg-info">Faculty</span>' : '<span class="badge bg-secondary">Student</span>';
				
				echo '<tr>';
				echo '<td class="fw-bold">' . esc_html( $user->first_name . ' ' . $user->last_name ) . '</td>';
				echo '<td><a href="mailto:' . esc_attr( $user->user_email ) . '" style="color: var(--ccm-text-secondary);">' . esc_html( $user->user_email ) . '</a></td>';
				echo '<td>' . $role_display . '</td>';
				echo '</tr>';
			}
			echo '</tbody></table></div>';
		}

		// Toggle Scripts
		echo '<script>
			document.getElementById("ccm-toggle-user-form")?.addEventListener("click", function() {
				document.getElementById("ccm-add-user-form-container").style.display = "block";
				this.style.display = "none";
			});
			document.getElementById("ccm-cancel-user-form")?.addEventListener("click", function() {
				document.getElementById("ccm-add-user-form-container").style.display = "none";
				document.getElementById("ccm-toggle-user-form").style.display = "block";
			});
		</script>';

		wp_send_json_success( array( 'html' => ob_get_clean() ) );
	}

	/**
	 * AJAX: Save the newly created User
	 */
	public function ajax_admin_create_user() {
		check_ajax_referer( 'ccm_frontend_nonce', 'security' );
		if ( ! current_user_can( 'administrator' ) ) wp_send_json_error( 'Unauthorized' );

		$first_name = isset( $_POST['first_name'] ) ? sanitize_text_field( wp_unslash( $_POST['first_name'] ) ) : '';
		$last_name  = isset( $_POST['last_name'] ) ? sanitize_text_field( wp_unslash( $_POST['last_name'] ) ) : '';
		$email      = isset( $_POST['user_email'] ) ? sanitize_email( wp_unslash( $_POST['user_email'] ) ) : '';
		$role       = isset( $_POST['user_role'] ) ? sanitize_text_field( wp_unslash( $_POST['user_role'] ) ) : '';

		if ( empty( $first_name ) || empty( $email ) || empty( $role ) ) {
			wp_send_json_error( 'Missing required fields.' );
		}

		if ( email_exists( $email ) || username_exists( $email ) ) {
			wp_send_json_error( 'A user with this email already exists.' );
		}

		// Generate a strong password
		$password = wp_generate_password( 12, true, false );

		// Create the user (using email as username)
		$user_id = wp_insert_user( array(
			'user_login' => $email,
			'user_pass'  => $password,
			'user_email' => $email,
			'first_name' => $first_name,
			'last_name'  => $last_name,
			'role'       => $role
		) );

		if ( is_wp_error( $user_id ) ) {
			wp_send_json_error( $user_id->get_error_message() );
		}

		// Send WordPress default new user notification email
		wp_new_user_notification( $user_id, null, 'both' );

		wp_send_json_success( 'User created! An email with their password has been sent.' );
	}

    /**
	 * AJAX: Save the newly created Course from the Frontend Admin
	 */
	public function ajax_admin_create_course() {
		check_ajax_referer( 'ccm_frontend_nonce', 'security' );
		if ( ! current_user_can( 'administrator' ) ) wp_send_json_error( 'Unauthorized' );

		$title = isset( $_POST['course_title'] ) ? sanitize_text_field( wp_unslash( $_POST['course_title'] ) ) : '';
		$topics_raw = isset( $_POST['course_topics'] ) ? sanitize_textarea_field( wp_unslash( $_POST['course_topics'] ) ) : '';

		if ( empty( $title ) ) {
			wp_send_json_error( 'Course title is required.' );
		}

		// 1. Create the Course Post
		$post_id = wp_insert_post( array(
			'post_title'  => $title,
			'post_type'   => 'ccm_course',
			'post_status' => 'publish',
		) );

		if ( is_wp_error( $post_id ) || $post_id === 0 ) {
			wp_send_json_error( 'Failed to create course. Database error.' );
		}

		// 2. Process the Syllabus Topics (Split by new line)
		$topics_array = array();
		if ( ! empty( $topics_raw ) ) {
			// Normalize line endings and split
			$lines = explode( "\n", str_replace( "\r", "", $topics_raw ) );
			foreach ( $lines as $line ) {
				$clean_line = sanitize_text_field( trim( $line ) );
				if ( ! empty( $clean_line ) ) {
					$topics_array[] = $clean_line;
				}
			}
			// Save to meta
			update_post_meta( $post_id, '_ccm_course_topics', $topics_array );
		}

		wp_send_json_success( 'Course created successfully!' );
	}
    
}