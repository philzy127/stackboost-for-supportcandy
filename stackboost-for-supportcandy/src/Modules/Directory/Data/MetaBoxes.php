<?php
/**
 * StackBoost Meta Boxes for Company Directory.
 *
 * This file handles the creation and saving of custom meta boxes
 * for the Staff, Location, and Department CPTs within the Company
 * Directory module. It's a migration of the meta box logic from the
 * standalone plugin, adapted for the StackBoost framework.
 *
 * @package StackBoost
 * @subpackage Modules\Directory\Data
 */

namespace StackBoost\ForSupportCandy\Modules\Directory\Data;

use StackBoost\ForSupportCandy\Core\Request;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * MetaBoxes Class
 *
 * Handles the creation and saving of custom meta boxes.
 */
class MetaBoxes {

	/**
	 * The custom post type slug for staff entries.
	 *
	 * @var string
	 */
	private $post_type;

	/**
	 * The custom post type slug for locations.
	 *
	 * @var string
	 */
	private $location_post_type;

	/**
	 * The custom post type slug for departments.
	 *
	 * @var string
	 */
	private $department_post_type;

	/**
	 * Constructor.
	 *
	 * @param CustomPostTypes $cpts An instance of the CustomPostTypes class.
	 */
	public function __construct( CustomPostTypes $cpts ) {
		$this->post_type            = $cpts->post_type;
		$this->location_post_type   = $cpts->location_post_type;
		$this->department_post_type = $cpts->department_post_type;

		// Add meta boxes for staff directory.
		add_action( 'add_meta_boxes', array( $this, 'add_directory_meta_box' ) );
		add_action( 'save_post', array( $this, 'save_directory_meta_box_data' ) );

		// Add meta boxes for locations.
		add_action( 'add_meta_boxes', array( $this, 'add_location_details_meta_box' ) );
		add_action( 'save_post', array( $this, 'save_location_details_meta_box_data' ) );
	}

	/**
	 * Add the custom meta box for Staff Directory.
	 */
	public function add_directory_meta_box() {
		add_meta_box(
			'sb_staff_dir_details',
			__( 'Staff Details', 'stackboost-for-supportcandy' ),
			array( $this, 'render_directory_meta_box' ),
			$this->post_type,
			'normal',
			'high'
		);
	}

	/**
	 * Render the custom meta box content for Staff Directory.
	 *
	 * @param \WP_Post $post The current post object.
	 */
	public function render_directory_meta_box( $post ) {
		wp_nonce_field( 'sb_staff_dir_meta_box', 'sb_staff_dir_meta_box_nonce' );

		$current_screen    = get_current_screen();
		$is_add_new_screen = ( $current_screen && 'add' === $current_screen->action );

		$fields = array(
			'office_phone'        => 'Office Phone',
			'extension'           => 'Extension',
			'mobile_phone'        => 'Mobile Phone',
			'location'            => 'Location',
			'room_number'         => 'Room #',
			'department_program'  => 'Department / Program',
			'stackboost_staff_job_title' => 'Title',
			'email_address'       => 'Email Address',
			'supervisor_name'     => 'Supervisor Name',
			'supervisor_email'    => 'Supervisor Email',
			'active'              => 'Active',
			'private'             => 'Private',
			'active_as_of_date'   => 'Active as of:',
			'planned_exit_date'   => 'Inactive as of:',
		);

		if ( ! $is_add_new_screen ) {
			$fields['unique_id']       = 'Unique ID';
			$fields['last_updated_by'] = 'Last Updated By';
			$fields['last_updated_on'] = 'Last Updated On';
		}

		echo '<table class="form-table">';
		foreach ( $fields as $key => $label ) {
			if ( 'active' === $key && $is_add_new_screen ) {
				continue;
			}

			$value = get_post_meta( $post->ID, '_' . $key, true );
			echo '<tr>';
			echo '<th scope="row"><label for="' . esc_attr( $key ) . '">' . esc_html( $label ) . '</label></th>';
			echo '<td>';
			if ( 'location' === $key ) {
				$locations           = get_posts(
					array(
						'post_type'      => $this->location_post_type,
						'posts_per_page' => -1,
						'orderby'        => 'title',
						'order'          => 'ASC',
						'post_status'    => 'publish',
					)
				);
				$current_location_id = get_post_meta( $post->ID, '_location_id', true );
				echo '<select name="' . esc_attr( $key ) . '" id="' . esc_attr( $key ) . '" class="postbox-select-location">';
				echo '<option value="">' . esc_html__( 'Select a Location', 'stackboost-for-supportcandy' ) . '</option>';
				foreach ( $locations as $location_post ) {
					echo '<option value="' . esc_attr( $location_post->ID ) . '" ' . selected( $current_location_id, $location_post->ID, false ) . '>' . esc_html( $location_post->post_title ) . '</option>';
				}
				echo '</select>';
				echo '<input type="hidden" id="sb_staff_dir_location_name_hidden" name="sb_staff_dir_location_name_hidden" value="' . esc_attr( get_post_meta( $post->ID, '_location', true ) ) . '">';
				echo '<p class="description">' . esc_html__( 'Select a physical location for this staff member.', 'stackboost-for-supportcandy' ) . '</p>';
			} elseif ( 'department_program' === $key ) {
				$departments = get_posts(
					array(
						'post_type'      => $this->department_post_type,
						'posts_per_page' => -1,
						'orderby'        => 'title',
						'order'          => 'ASC',
						'post_status'    => 'publish',
					)
				);
				echo '<select name="' . esc_attr( $key ) . '" id="' . esc_attr( $key ) . '" class="postbox-select-department">';
				echo '<option value="">' . esc_html__( 'Select a Department/Program', 'stackboost-for-supportcandy' ) . '</option>';
				foreach ( $departments as $department_post ) {
					echo '<option value="' . esc_attr( $department_post->post_title ) . '" ' . selected( $value, $department_post->post_title, false ) . '>' . esc_html( $department_post->post_title ) . '</option>';
				}
				echo '</select>';
				echo '<p class="description">' . esc_html__( 'Select the department or program for this staff member.', 'stackboost-for-supportcandy' ) . '</p>';
			} elseif ( 'supervisor_name' === $key ) {
				$staff_entries = get_posts(
					array(
						'post_type'      => $this->post_type,
						'posts_per_page' => -1,
						'orderby'        => 'title',
						'order'          => 'ASC',
						'post_status'    => 'publish',
						'exclude'        => array( $post->ID ),
						// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Required to filter supervisor dropdown to active staff only.
						'meta_query'     => array(
							array(
								'key'     => '_active',
								'value'   => 'Yes',
								'compare' => '=',
							),
						),
					)
				);
				$matched_in_directory = false;
				echo '<select name="' . esc_attr( $key ) . '" id="' . esc_attr( $key ) . '" class="regular-text stackboost-supervisor-select">';
				echo '<option value=""></option>';
				foreach ( $staff_entries as $staff_entry ) {
					$entry_name  = $staff_entry->post_title;
					$entry_email = get_post_meta( $staff_entry->ID, '_email_address', true );
					$is_selected = ( '' !== $value && $value === $entry_name );
					if ( $is_selected ) {
						$matched_in_directory = true;
					}
					echo '<option value="' . esc_attr( $entry_name ) . '" data-email="' . esc_attr( $entry_email ) . '" ' . selected( $is_selected, true, false ) . '>' . esc_html( $entry_name ) . '</option>';
				}
				if ( '' !== $value && ! $matched_in_directory ) {
					echo '<option value="' . esc_attr( $value ) . '" selected="selected">' . esc_html( $value ) . '</option>';
				}
				echo '</select>';
				echo '<p class="description">' . esc_html__( 'Search and select a staff member from the directory, or type a custom supervisor name.', 'stackboost-for-supportcandy' ) . '</p>';
			} elseif ( 'supervisor_email' === $key ) {
				echo '<input type="email" id="' . esc_attr( $key ) . '" name="' . esc_attr( $key ) . '" value="' . esc_attr( $value ) . '" class="regular-text" />';
				echo '<p class="description">' . esc_html__( 'Auto-filled when a directory member is selected above; editable for custom or external supervisors.', 'stackboost-for-supportcandy' ) . '</p>';
			} elseif ( 'active' === $key ) {
				$checked = ( 'Yes' === $value || '1' === $value ) ? 'checked' : '';
				echo '<input type="hidden" name="sb_staff_dir_active_field_present" value="1" />';
				echo '<input type="checkbox" id="' . esc_attr( $key ) . '" name="' . esc_attr( $key ) . '" value="Yes" ' . esc_attr( $checked ) . ' />';
				echo '<p class="description">' . esc_html__( 'Check if this entry is active; uncheck if deprecated.', 'stackboost-for-supportcandy' ) . '</p>';
			} elseif ( 'private' === $key ) {
				$checked = ( 'Yes' === $value || '1' === $value ) ? 'checked' : '';
				echo '<input type="checkbox" id="' . esc_attr( $key ) . '" name="' . esc_attr( $key ) . '" value="Yes" ' . esc_attr( $checked ) . ' />';
				echo '<p class="description">' . esc_html__( 'Private listings are only visible in the backend.', 'stackboost-for-supportcandy' ) . '</p>';
			} elseif ( 'active_as_of_date' === $key ) {
				$date_value = $value ? $value : ( $is_add_new_screen ? current_time( 'Y-m-d' ) : '' );
				echo '<input type="text" id="' . esc_attr( $key ) . '" name="' . esc_attr( $key ) . '" value="' . esc_attr( $date_value ) . '" class="regular-text stackboost-datepicker" />';
				echo '<p class="description">' . esc_html__( 'Date from which this entry is considered active.', 'stackboost-for-supportcandy' ) . '</p>';
			} elseif ( 'planned_exit_date' === $key ) {
				$date_value = $value ? $value : '';
				echo '<input type="text" id="' . esc_attr( $key ) . '" name="' . esc_attr( $key ) . '" value="' . esc_attr( $date_value ) . '" class="regular-text stackboost-datepicker" />';
				echo '<p class="description">' . esc_html__( 'Optional: Date when this entry is planned to become inactive.', 'stackboost-for-supportcandy' ) . '</p>';
			} elseif ( in_array( $key, array( 'unique_id', 'last_updated_by', 'last_updated_on' ), true ) ) {
				echo '<p id="' . esc_attr( $key ) . '">' . esc_html( $value ) . '</p>';
			} else {
				echo '<input type="text" id="' . esc_attr( $key ) . '" name="' . esc_attr( $key ) . '" value="' . esc_attr( $value ) . '" class="regular-text" />';
			}
			echo '</td>';
			echo '</tr>';
		}
		echo '</table>';

		echo '<script type="text/javascript">';
		echo 'jQuery(document).ready(function($) {';
		echo '$(".stackboost-datepicker").datepicker({ dateFormat: "yy-mm-dd" });';
		echo 'var $supervisorSelect = $("#supervisor_name");';
		echo 'var $supervisorEmail = $("#supervisor_email");';
		echo 'var select2Func = $.fn.selectWoo || $.fn.select2;';
		echo 'if ($supervisorSelect.length && select2Func) {';
		echo 'select2Func.call($supervisorSelect, {';
		echo 'tags: true,';
		echo 'allowClear: true,';
		echo 'width: "25em",';
		echo 'placeholder: "' . esc_js( __( 'Select or type a supervisor name...', 'stackboost-for-supportcandy' ) ) . '"';
		echo '});';
		echo '$supervisorSelect.on("select2:select change", function() {';
		echo 'var $selectedOption = $(this).find("option:selected");';
		echo 'var directoryEmail = $selectedOption.attr("data-email");';
		echo 'if (typeof directoryEmail !== "undefined" && directoryEmail !== "") {';
		echo '$supervisorEmail.val(directoryEmail);';
		echo '}';
		echo '});';
		echo '}';
		echo '});';
		echo '</script>';
	}

	/**
	 * Add the custom meta box for Location Details.
	 */
	public function add_location_details_meta_box() {
		add_meta_box(
			'sb_location_details',
			__( 'Location Details', 'stackboost-for-supportcandy' ),
			array( $this, 'render_location_details_meta_box' ),
			$this->location_post_type,
			'normal',
			'high'
		);
	}

	/**
	 * Render the custom meta box content for Location Details.
	 *
	 * @param \WP_Post $post The current post object.
	 */
	public function render_location_details_meta_box( $post ) {
		wp_nonce_field( 'sb_location_details_meta_box', 'sb_location_details_meta_box_nonce' );

		$address_line1               = get_post_meta( $post->ID, '_address_line1', true );
		$city                        = get_post_meta( $post->ID, '_city', true );
		$state                       = get_post_meta( $post->ID, '_state', true );
		$zip                         = get_post_meta( $post->ID, '_zip', true );
		$location_phone_number       = get_post_meta( $post->ID, '_location_phone_number', true );
		$location_department_program = get_post_meta( $post->ID, '_location_department_program', true );

		$is_complete              = ! empty( $address_line1 ) && ! empty( $city ) && ! empty( $state ) && ! empty( $zip );
		$needs_completion_display = $is_complete ? '<span style="color: green; font-weight: bold;">' . esc_html__( 'No', 'stackboost-for-supportcandy' ) . '</span>' : '<span style="color: red; font-weight: bold;">' . esc_html__( 'Yes', 'stackboost-for-supportcandy' ) . '</span>';

		echo '<table class="form-table">';

		echo '<tr>';
		echo '<th scope="row"><label for="address_line1">' . esc_html__( 'Address Line 1', 'stackboost-for-supportcandy' ) . '</label></th>';
		echo '<td><input type="text" id="address_line1" name="address_line1" value="' . esc_attr( $address_line1 ) . '" class="regular-text" /></td>';
		echo '</tr>';

		echo '<tr>';
		echo '<th scope="row"><label for="city">' . esc_html__( 'City', 'stackboost-for-supportcandy' ) . '</label></th>';
		echo '<td><input type="text" id="city" name="city" value="' . esc_attr( $city ) . '" class="regular-text" /></td>';
		echo '</tr>';

		echo '<tr>';
		echo '<th scope="row"><label for="state">' . esc_html__( 'State', 'stackboost-for-supportcandy' ) . '</label></th>';
		echo '<td><input type="text" id="state" name="state" value="' . esc_attr( $state ) . '" class="regular-text" /></td>';
		echo '</tr>';

		echo '<tr>';
		echo '<th scope="row"><label for="zip">' . esc_html__( 'Zip', 'stackboost-for-supportcandy' ) . '</label></th>';
		echo '<td><input type="text" id="zip" name="zip" value="' . esc_attr( $zip ) . '" class="regular-text" /></td>';
		echo '</tr>';

		echo '<tr>';
		echo '<th scope="row"><label for="location_phone_number">' . esc_html__( 'Phone Number', 'stackboost-for-supportcandy' ) . '</label></th>';
		echo '<td><input type="text" id="location_phone_number" name="location_phone_number" value="' . esc_attr( $location_phone_number ) . '" class="regular-text" /></td>';
		echo '</tr>';

		echo '<tr>';
		echo '<th scope="row"><label for="location_department_program">' . esc_html__( 'Department / Program (Optional)', 'stackboost-for-supportcandy' ) . '</label></th>';
		echo '<td><input type="text" id="location_department_program" name="location_department_program" value="' . esc_attr( $location_department_program ) . '" class="regular-text" /></td>';
		echo '</tr>';

		echo '<tr>';
		echo '<th scope="row">' . esc_html__( 'Needs Completion', 'stackboost-for-supportcandy' ) . '</th>';
		echo '<td>' . wp_kses_post( $needs_completion_display ) . '<p class="description">' . esc_html__( 'This status is automatically determined by the completeness of the address fields.', 'stackboost-for-supportcandy' ) . '</p></td>';
		echo '</tr>';

		echo '</table>';
	}

	/**
	 * Save custom meta box data when the Staff Directory post is saved.
	 *
	 * @param int $post_id The ID of the post being saved.
	 */
	public function save_directory_meta_box_data( $post_id ) {
		$nonce = Request::get_post( 'sb_staff_dir_meta_box_nonce' );
		if ( ! $nonce ) {
			return;
		}

		if ( ! wp_verify_nonce( $nonce, 'sb_staff_dir_meta_box' ) ) {
			return;
		}

		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}

		if ( $this->post_type !== get_post_type( $post_id ) ) {
			return;
		}

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$is_new_post = empty( get_post_meta( $post_id, '_unique_id', true ) );

		$unique_id = get_post_meta( $post_id, '_unique_id', true );
		if ( empty( $unique_id ) ) {
			// Use Repository if available, otherwise fallback (though this dependency should exist)
			if ( class_exists( 'StackBoost\ForSupportCandy\Integration\SupportCandyRepository' ) ) {
				$repo = new \StackBoost\ForSupportCandy\Integration\SupportCandyRepository();
				$new_unique_id = $repo->get_next_directory_unique_id();
			} else {
				// Fallback if repository missing (should not happen in standard build)
				global $wpdb;
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Fallback legacy query.
				$max_id        = $wpdb->get_var( "SELECT MAX(CAST(meta_value AS UNSIGNED)) FROM {$wpdb->postmeta} WHERE meta_key = '_unique_id'" );
				$new_unique_id = ( $max_id ) ? $max_id + 1 : 1;
			}
			update_post_meta( $post_id, '_unique_id', $new_unique_id );
		}

		$fields_to_save = array(
			'office_phone',
			'extension',
			'mobile_phone',
			'room_number',
			'department_program',
			'stackboost_staff_job_title',
			'email_address',
			'supervisor_name',
			'supervisor_email',
			'active_as_of_date',
			'planned_exit_date',
		);

		foreach ( $fields_to_save as $field ) {
			if ( Request::has_post( $field ) ) {
				$value = Request::get_post( $field );
				// Sanitize phone numbers based on format.
				if ( 'office_phone' === $field || 'mobile_phone' === $field ) {
					// Check digit-only version first
					$digits = preg_replace( '/\D/', '', $value );

					if ( 10 === strlen( $digits ) ) {
						// Standard US 10-digit number: Store raw digits for auto-formatting.
						$value = $digits;
					} elseif ( 11 === strlen( $digits ) && '1' === substr( $digits, 0, 1 ) ) {
						// US 11-digit number starting with 1: Strip 1 and store 10 digits.
						$value = substr( $digits, 1 );
					} else {
						// International or non-standard: Store raw input (sanitized) to preserve formatting.
						$value = sanitize_text_field( $value );
					}
				} elseif ( 'email_address' === $field || 'supervisor_email' === $field ) {
					$value = sanitize_email( $value );
				} else {
					$value = sanitize_text_field( $value );
				}
				update_post_meta( $post_id, '_' . $field, $value );
			}
		}

		if ( Request::has_post( 'location' ) ) {
			$location_id = Request::get_post( 'location' );
			update_post_meta( $post_id, '_location_id', $location_id );

			if ( Request::has_post( 'sb_staff_dir_location_name_hidden' ) ) {
				$location_name = Request::get_post( 'sb_staff_dir_location_name_hidden' );
				update_post_meta( $post_id, '_location', $location_name );
			}
		}

		$active_status = 'No';

		if ( Request::has_post( 'sb_staff_dir_active_field_present' ) ) {
			// The Active checkbox was rendered on the edit screen; strictly honor its checked/unchecked state.
			if ( Request::has_post( 'active' ) && 'Yes' === Request::get_post( 'active' ) ) {
				$active_status = 'Yes';
			}
		} elseif ( $is_new_post ) {
			// New staff entry created from the Add New screen where the Active checkbox is hidden.
			$active_status = 'Yes';
		} elseif ( Request::has_post( 'active' ) && 'Yes' === Request::get_post( 'active' ) ) {
			$active_status = 'Yes';
		}

		$private_status = 'No';
		if ( Request::has_post( 'private' ) && 'Yes' === Request::get_post( 'private' ) ) {
			$private_status = 'Yes';
		}
		update_post_meta( $post_id, '_private', $private_status );

		$active_as_of_date_str = Request::get_post( 'active_as_of_date' );
		$planned_exit_date_str = Request::get_post( 'planned_exit_date' );

		$current_timestamp = current_time( 'timestamp' );

		if ( ! empty( $active_as_of_date_str ) ) {
			$active_as_of_timestamp = strtotime( $active_as_of_date_str );
			if ( $active_as_of_timestamp && $active_as_of_timestamp > $current_timestamp ) {
				$active_status = 'No';
			}
		}

		if ( ! empty( $planned_exit_date_str ) ) {
			$planned_exit_timestamp = strtotime( $planned_exit_date_str );
			if ( $planned_exit_timestamp && $planned_exit_timestamp < $current_timestamp ) {
				$active_status = 'No';
			}
		}

		update_post_meta( $post_id, '_active', $active_status );

		$current_user = wp_get_current_user();
		$actor        = ( $current_user && $current_user->display_name )
			? sanitize_text_field( $current_user->display_name )
			: __( 'System', 'stackboost-for-supportcandy' );

		update_post_meta( $post_id, '_last_updated_by', $actor );
		update_post_meta( $post_id, '_last_updated_on', date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) );

		$directory_service = \StackBoost\ForSupportCandy\Services\DirectoryService::get_instance();
		$employee          = $directory_service->retrieve_employee_data( (int) $post_id );
		if ( $employee ) {
			$hook_name = $is_new_post ? 'stackboost_directory_staff_created' : 'stackboost_directory_staff_updated';
			/**
			 * Fires after a staff directory entry is created or updated via WP Admin.
			 *
			 * @param int       $post_id  The staff post ID.
			 * @param \stdClass $employee The structured employee data object.
			 * @param array     $data     Empty array for admin meta box saves.
			 * @param string    $actor    The actor display name.
			 */
			do_action( $hook_name, (int) $post_id, $employee, array(), $actor );
		}
	}

	/**
	 * Save custom meta box data when the Location post is saved.
	 *
	 * @param int $post_id The ID of the post being saved.
	 */
	public function save_location_details_meta_box_data( $post_id ) {
		$nonce = Request::get_post( 'sb_location_details_meta_box_nonce' );
		if ( ! $nonce ) {
			return;
		}

		if ( ! wp_verify_nonce( $nonce, 'sb_location_details_meta_box' ) ) {
			return;
		}

		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}

		if ( $this->location_post_type !== get_post_type( $post_id ) ) {
			return;
		}

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$address_line1 = Request::get_post( 'address_line1' );
		$city          = Request::get_post( 'city' );
		$state         = Request::get_post( 'state' );
		$zip           = Request::get_post( 'zip' );

		update_post_meta( $post_id, '_address_line1', $address_line1 );
		update_post_meta( $post_id, '_city', $city );
		update_post_meta( $post_id, '_state', $state );
		update_post_meta( $post_id, '_zip', $zip );

		if ( Request::has_post( 'location_phone_number' ) ) {
			update_post_meta( $post_id, '_location_phone_number', Request::get_post( 'location_phone_number' ) );
		}
		if ( Request::has_post( 'location_department_program' ) ) {
			update_post_meta( $post_id, '_location_department_program', Request::get_post( 'location_department_program' ) );
		}

		$is_complete             = ! empty( $address_line1 ) && ! empty( $city ) && ! empty( $state ) && ! empty( $zip );
		$needs_completion_status = $is_complete ? 'no' : 'yes';
		update_post_meta( $post_id, '_needs_completion', $needs_completion_status );

		$directory_service = \StackBoost\ForSupportCandy\Services\DirectoryService::get_instance();
		$location          = $directory_service->get_location( (int) $post_id );
		if ( $location ) {
			$current_user = wp_get_current_user();
			$actor        = ( $current_user && $current_user->display_name )
				? sanitize_text_field( $current_user->display_name )
				: __( 'System', 'stackboost-for-supportcandy' );

			/**
			 * Fires after a directory location is updated via WP Admin.
			 *
			 * @param int       $post_id  The location post ID.
			 * @param \stdClass $location The structured location object.
			 * @param array     $data     Empty array for admin meta box saves.
			 * @param string    $actor    The actor display name.
			 */
			do_action( 'stackboost_directory_location_updated', (int) $post_id, $location, array(), $actor );
		}
	}
}