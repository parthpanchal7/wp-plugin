<?php
/**
 * Handles all custom database interactions for the plugin.
 */
class CCM_DB_Helper {

	/**
	 * Records or updates attendance for a single student.
	 */
	public static function record_attendance( $batch_id, $student_id, $date, $status ) {
		global $wpdb;
		$table_name = $wpdb->prefix . 'ccm_attendance';

		// Check if a record already exists for this student on this date for this batch
		$existing_record = $wpdb->get_var( $wpdb->prepare(
			"SELECT id FROM $table_name WHERE batch_id = %d AND student_id = %d AND date = %s",
			$batch_id, $student_id, $date
		) );

		if ( $existing_record ) {
			// Update existing record
			return $wpdb->update(
				$table_name,
				array( 'status' => $status ),
				array( 'id' => $existing_record ),
				array( '%s' ),
				array( '%d' )
			);
		} else {
			// Insert new record
			return $wpdb->insert(
				$table_name,
				array(
					'batch_id'   => $batch_id,
					'student_id' => $student_id,
					'date'       => $date,
					'status'     => $status
				),
				array( '%d', '%d', '%s', '%s' )
			);
		}
	}

	/**
	 * STEP 1: Faculty marks a topic as done.
	 */
	public static function mark_topic_faculty_done( $batch_id, $course_id, $topic_id ) {
		global $wpdb;
		$table_name = $wpdb->prefix . 'ccm_topic_progress';

		$existing_record = $wpdb->get_var( $wpdb->prepare(
			"SELECT id FROM $table_name WHERE batch_id = %d AND topic_id = %s",
			$batch_id, $topic_id
		) );

		$current_time = current_time( 'mysql' );

		if ( $existing_record ) {
			return $wpdb->update(
				$table_name,
				array( 'status' => 'faculty_done', 'faculty_marked_date' => $current_time ),
				array( 'id' => $existing_record ),
				array( '%s', '%s' ),
				array( '%d' )
			);
		} else {
			return $wpdb->insert(
				$table_name,
				array(
					'batch_id'            => $batch_id,
					'course_id'           => $course_id,
					'topic_id'            => $topic_id,
					'faculty_marked_date' => $current_time,
					'status'              => 'faculty_done'
				),
				array( '%d', '%d', '%s', '%s', '%s' )
			);
		}
	}

	/**
	 * STEP 2: Student verifies a topic.
	 */
	public static function verify_topic_student( $batch_id, $topic_id, $student_id ) {
		global $wpdb;
		$table_name = $wpdb->prefix . 'ccm_student_topic_verifications';

		// Check if student already verified this topic
		$already_verified = $wpdb->get_var( $wpdb->prepare(
			"SELECT id FROM $table_name WHERE batch_id = %d AND topic_id = %s AND student_id = %d",
			$batch_id, $topic_id, $student_id
		) );

		if ( $already_verified ) {
			return false; // Already verified
		}

		$inserted = $wpdb->insert(
			$table_name,
			array(
				'batch_id'      => $batch_id,
				'topic_id'      => $topic_id,
				'student_id'    => $student_id,
				'verified_date' => current_time( 'mysql' )
			),
			array( '%d', '%s', '%d', '%s' )
		);

		if ( $inserted ) {
			// Trigger the check to see if all students have verified
			self::check_and_complete_topic( $batch_id, $topic_id );
		}

		return $inserted;
	}

	/**
	 * Core Logic: Checks if total verifications match total students in the batch.
	 * If yes, marks the topic fully 'completed'.
	 */
	private static function check_and_complete_topic( $batch_id, $topic_id ) {
		global $wpdb;
		$verifications_table = $wpdb->prefix . 'ccm_student_topic_verifications';
		$progress_table      = $wpdb->prefix . 'ccm_topic_progress';

		// 1. Get total assigned students for this batch from post meta
		$assigned_students = get_post_meta( $batch_id, '_ccm_batch_students', true );
		if ( ! is_array( $assigned_students ) || empty( $assigned_students ) ) {
			return false; 
		}
		$total_students = count( $assigned_students );

		// 2. Count total verifications for this topic in this batch
		$total_verifications = $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(id) FROM $verifications_table WHERE batch_id = %d AND topic_id = %s",
			$batch_id, $topic_id
		) );

		// 3. If verifications match or exceed total students, mark it globally completed
		if ( $total_verifications >= $total_students ) {
			$wpdb->update(
				$progress_table,
				array( 'status' => 'completed' ),
				array( 'batch_id' => $batch_id, 'topic_id' => $topic_id ),
				array( '%s' ),
				array( '%d', '%s' )
			);
			return true;
		}

		return false;
	}
}