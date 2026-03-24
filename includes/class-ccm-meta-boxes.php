<?php
/**
 * Handles custom meta boxes for our CPTs.
 */
class CCM_Meta_Boxes {

	public function __construct() {
		// Course Meta Boxes
		add_action( 'add_meta_boxes', array( $this, 'add_course_syllabus_meta_box' ) );
		add_action( 'save_post', array( $this, 'save_course_syllabus_meta_data' ) );

		// Batch Meta Boxes
		add_action( 'add_meta_boxes', array( $this, 'add_batch_details_meta_box' ) );
		add_action( 'save_post', array( $this, 'save_batch_meta_data' ) );
	}

	/* ==========================================================================
	   1. COURSE SYLLABUS META BOX (From previous step)
	   ========================================================================== */

	public function add_course_syllabus_meta_box() {
		add_meta_box( 'ccm_course_syllabus', __( 'Course Syllabus (Topics)', 'ccm' ), array( $this, 'render_syllabus_meta_box' ), 'ccm_course', 'normal', 'default' );
	}

	public function render_syllabus_meta_box( $post ) {
		wp_nonce_field( 'ccm_save_syllabus_data', 'ccm_syllabus_nonce' );
		$topics = get_post_meta( $post->ID, '_ccm_course_topics', true ) ?: array();

		echo '<div id="ccm-topics-container">';
		if ( ! empty( $topics ) ) {
			foreach ( $topics as $index => $topic ) {
				echo '<div class="ccm-topic-row" style="margin-bottom: 10px;">';
				echo '<input type="text" name="ccm_course_topics[]" value="' . esc_attr( $topic ) . '" style="width: 80%;" placeholder="e.g. Introduction to C" />';
				echo ' <button type="button" class="button ccm-remove-topic">Remove</button>';
				echo '</div>';
			}
		} else {
			echo '<div class="ccm-topic-row" style="margin-bottom: 10px;">';
			echo '<input type="text" name="ccm_course_topics[]" value="" style="width: 80%;" placeholder="e.g. Introduction to C" />';
			echo ' <button type="button" class="button ccm-remove-topic">Remove</button>';
			echo '</div>';
		}
		echo '</div>';
		echo '<button type="button" class="button button-primary" id="ccm-add-topic" style="margin-top:10px;">+ Add Topic</button>';

		?>
		<script>
			document.addEventListener('DOMContentLoaded', function() {
				const container = document.getElementById('ccm-topics-container');
				document.getElementById('ccm-add-topic').addEventListener('click', function() {
					const row = document.createElement('div');
					row.className = 'ccm-topic-row';
					row.style.marginBottom = '10px';
					row.innerHTML = '<input type="text" name="ccm_course_topics[]" value="" style="width: 80%;" placeholder="Enter topic name" /> <button type="button" class="button ccm-remove-topic">Remove</button>';
					container.appendChild(row);
				});
				container.addEventListener('click', function(e) {
					if (e.target.classList.contains('ccm-remove-topic')) { e.target.parentElement.remove(); }
				});
			});
		</script>
		<?php
	}

	public function save_course_syllabus_meta_data( $post_id ) {
		if ( ! isset( $_POST['ccm_syllabus_nonce'] ) || ! wp_verify_nonce( $_POST['ccm_syllabus_nonce'], 'ccm_save_syllabus_data' ) ) return;
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) return;
		if ( ! current_user_can( 'edit_post', $post_id ) ) return;

		if ( isset( $_POST['ccm_course_topics'] ) && is_array( $_POST['ccm_course_topics'] ) ) {
			$sanitized_topics = array_filter( array_map( 'sanitize_text_field', $_POST['ccm_course_topics'] ) );
			update_post_meta( $post_id, '_ccm_course_topics', $sanitized_topics );
		} else {
			delete_post_meta( $post_id, '_ccm_course_topics' );
		}
	}

	/* ==========================================================================
	   2. BATCH DETAILS META BOX (New Data)
	   ========================================================================== */

	public function add_batch_details_meta_box() {
		add_meta_box( 'ccm_batch_details', __( 'Batch Details & Assignments', 'ccm' ), array( $this, 'render_batch_meta_box' ), 'ccm_batch', 'normal', 'high' );
	}

	public function render_batch_meta_box( $post ) {
		wp_nonce_field( 'ccm_save_batch_data', 'ccm_batch_nonce' );

		// Retrieve existing data
		$current_course_id = get_post_meta( $post->ID, '_ccm_batch_course_id', true );
		$current_faculty_id = get_post_meta( $post->ID, '_ccm_batch_faculty_id', true );
		$current_students = get_post_meta( $post->ID, '_ccm_batch_students', true ) ?: array();
		$batch_timing = get_post_meta( $post->ID, '_ccm_batch_timing', true );

		// 1. Query Courses
		$courses = get_posts( array( 'post_type' => 'ccm_course', 'posts_per_page' => -1, 'post_status' => 'publish' ) );
		
		// 2. Query Faculty Users
		$faculties = get_users( array( 'role' => 'ccm_faculty' ) );

		// 3. Query Student Users
		$students = get_users( array( 'role' => 'ccm_student' ) );

		// Styling for admin panel
		echo '<style>.ccm-field-row { margin-bottom: 15px; } .ccm-field-row label { font-weight: bold; display: block; margin-bottom: 5px; } .ccm-student-list { max-height: 200px; overflow-y: auto; border: 1px solid #ccc; padding: 10px; background: #fff; }</style>';

		// --- Output Fields ---
		
		// Course Assignment
		echo '<div class="ccm-field-row">';
		echo '<label for="ccm_batch_course_id">' . __( 'Assign Course', 'ccm' ) . '</label>';
		echo '<select name="ccm_batch_course_id" id="ccm_batch_course_id" style="width: 100%; max-width: 400px;">';
		echo '<option value="">' . __( '-- Select a Course --', 'ccm' ) . '</option>';
		foreach ( $courses as $course ) {
			printf( '<option value="%s" %s>%s</option>', esc_attr( $course->ID ), selected( $current_course_id, $course->ID, false ), esc_html( $course->post_title ) );
		}
		echo '</select>';
		echo '</div>';

		// Faculty Assignment
		echo '<div class="ccm-field-row">';
		echo '<label for="ccm_batch_faculty_id">' . __( 'Assign Faculty', 'ccm' ) . '</label>';
		echo '<select name="ccm_batch_faculty_id" id="ccm_batch_faculty_id" style="width: 100%; max-width: 400px;">';
		echo '<option value="">' . __( '-- Select Faculty --', 'ccm' ) . '</option>';
		foreach ( $faculties as $faculty ) {
			printf( '<option value="%s" %s>%s</option>', esc_attr( $faculty->ID ), selected( $current_faculty_id, $faculty->ID, false ), esc_html( $faculty->display_name . ' (' . $faculty->user_email . ')' ) );
		}
		echo '</select>';
		echo '</div>';

		// Batch Timing
		echo '<div class="ccm-field-row">';
		echo '<label for="ccm_batch_timing">' . __( 'Batch Timing (e.g., Mon-Wed 10:00 AM)', 'ccm' ) . '</label>';
		echo '<input type="text" name="ccm_batch_timing" id="ccm_batch_timing" value="' . esc_attr( $batch_timing ) . '" style="width: 100%; max-width: 400px;" />';
		echo '</div>';

		// Student Assignments (Checkboxes inside a scrollable div)
		echo '<div class="ccm-field-row">';
		echo '<label>' . __( 'Assign Students', 'ccm' ) . '</label>';
		echo '<div class="ccm-student-list">';
		if ( empty( $students ) ) {
			echo '<p>' . __( 'No students found. Please create users with the Student role.', 'ccm' ) . '</p>';
		} else {
			foreach ( $students as $student ) {
				$checked = in_array( $student->ID, $current_students ) ? 'checked' : '';
				printf( 
					'<label style="font-weight:normal;"><input type="checkbox" name="ccm_batch_students[]" value="%s" %s> %s (%s)</label><br>', 
					esc_attr( $student->ID ), 
					$checked, 
					esc_html( $student->display_name ), 
					esc_html( $student->user_email ) 
				);
			}
		}
		echo '</div>';
		echo '</div>';
	}

	public function save_batch_meta_data( $post_id ) {
		if ( ! isset( $_POST['ccm_batch_nonce'] ) || ! wp_verify_nonce( $_POST['ccm_batch_nonce'], 'ccm_save_batch_data' ) ) return;
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) return;
		if ( ! current_user_can( 'edit_post', $post_id ) ) return;

		// 1. Save Course ID
		if ( isset( $_POST['ccm_batch_course_id'] ) ) {
			update_post_meta( $post_id, '_ccm_batch_course_id', sanitize_text_field( $_POST['ccm_batch_course_id'] ) );
		}

		// 2. Save Faculty ID
		if ( isset( $_POST['ccm_batch_faculty_id'] ) ) {
			update_post_meta( $post_id, '_ccm_batch_faculty_id', sanitize_text_field( $_POST['ccm_batch_faculty_id'] ) );
		}

		// 3. Save Timing
		if ( isset( $_POST['ccm_batch_timing'] ) ) {
			update_post_meta( $post_id, '_ccm_batch_timing', sanitize_text_field( $_POST['ccm_batch_timing'] ) );
		}

		// 4. Save Students Array
		if ( isset( $_POST['ccm_batch_students'] ) && is_array( $_POST['ccm_batch_students'] ) ) {
			$sanitized_students = array_map( 'absint', $_POST['ccm_batch_students'] );
			update_post_meta( $post_id, '_ccm_batch_students', $sanitized_students );
		} else {
			delete_post_meta( $post_id, '_ccm_batch_students' );
		}
	}
}

new CCM_Meta_Boxes();