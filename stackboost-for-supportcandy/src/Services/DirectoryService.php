<?php
/**
 * Directory Service
 *
 * This service provides a centralized API for interacting with the
 * Company Directory data. It abstracts the underlying data source
 * (whether it's CPTs, a separate table, or an external API) and
 * provides a stable, consistent interface for other modules.
 *
 * @package StackBoost
 * @subpackage Services
 */

namespace StackBoost\ForSupportCandy\Services;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * DirectoryService Class
 */
class DirectoryService {

	/**
	 * The single instance of the class.
	 *
	 * @var DirectoryService|null
	 */
	private static $instance = null;

	/**
	 * The post type for staff members.
	 *
	 * @var string
	 */
	private $staff_post_type = 'sb_staff_dir';

	/**
	 * The post type for locations.
	 *
	 * @var string
	 */
	private $location_post_type = 'sb_location';

	/**
	 * The post type for departments.
	 *
	 * @var string
	 */
	private $department_post_type = 'sb_department';

	/**
	 * Get the single instance of the class.
	 *
	 * @return DirectoryService
	 */
	public static function get_instance(): DirectoryService {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Private constructor to prevent direct instantiation.
	 */
	private function __construct() {
		// This is a singleton.
	}

	/**
	 * Find an employee profile by WordPress User ID or email address.
	 *
	 * This method searches the directory for a staff member linked to the
	 * given WP_User ID or who has a matching email address.
	 *
	 * @param int|string $user_id_or_email The WP_User ID or email address.
	 *
	 * @return int|null The staff profile post ID if found, otherwise null.
	 */
	public function find_employee_profile( $user_id_or_email ): ?int {
		$query_args = array(
			'post_type'      => $this->staff_post_type,
			'posts_per_page' => 1,
			'post_status'    => 'publish',
			'no_found_rows'  => true,
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			'meta_query'     => array(
				'relation' => 'OR',
			),
		);

		if ( is_numeric( $user_id_or_email ) ) {
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Inherently necessary for custom field filtering.
			$query_args['meta_query'][] = array(
				'key'     => '_user_id',
				'value'   => (int) $user_id_or_email,
				'compare' => '=',
			);
		} elseif ( is_email( $user_id_or_email ) ) {
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Inherently necessary for custom field filtering.
			$query_args['meta_query'][] = array(
				'key'     => '_email_address',
				'value'   => sanitize_email( $user_id_or_email ),
				'compare' => '=',
			);
		} else {
			return null; // Invalid input.
		}

		$employee_query = new \WP_Query( $query_args );

		if ( $employee_query->have_posts() ) {
			return $employee_query->posts[0]->ID;
		}

		return null;
	}

	/**
	 * Retrieve a structured object of key employee details.
	 *
	 * @param int $profile_id The unique identifier for the directory profile (post ID).
	 *
	 * @return \stdClass|null A structured object with employee data or null if not found.
	 */
	public function retrieve_employee_data( int $profile_id ): ?\stdClass {
		$post = get_post( $profile_id );

		if ( ! $post || $post->post_type !== $this->staff_post_type ) {
			return null;
		}

		$employee_data                      = new \stdClass();
		$employee_data->id                  = $profile_id;
		$employee_data->unique_id           = get_post_meta( $profile_id, '_unique_id', true );
		$employee_data->user_id             = get_post_meta( $profile_id, '_user_id', true );
		$employee_data->name                = get_the_title( $profile_id );
		$employee_data->permalink           = get_permalink( $profile_id );
		$employee_data->edit_post_link      = get_edit_post_link( $profile_id );
		$employee_data->thumbnail_url       = get_the_post_thumbnail_url( $profile_id, 'medium' );
		if ( ! $employee_data->thumbnail_url ) {
			// Fallback to full size if medium is missing (common with imported images lacking generated sizes)
			$employee_data->thumbnail_url = get_the_post_thumbnail_url( $profile_id, 'full' );
		}
		$employee_data->full_photo_url      = get_the_post_thumbnail_url( $profile_id, 'full' );
		$employee_data->email               = get_post_meta( $profile_id, '_email_address', true );

		// Store raw custom photo URLs for granular control in Shortcode/Block
		$employee_data->custom_photo_url = $employee_data->thumbnail_url;
		$employee_data->custom_full_photo_url = $employee_data->full_photo_url;

		// Always compute Gravatar URL if email exists
		$employee_data->gravatar_url = '';
		if ( ! empty( $employee_data->email ) ) {
			$employee_data->gravatar_url = get_avatar_url( $employee_data->email, [ 'size' => 150 ] );
		}

        // Placeholder URL
        $employee_data->placeholder_url = \STACKBOOST_PLUGIN_URL . 'assets/images/avatar-placeholder.svg';

		// Default Photo Fallback Logic (Legacy behavior: Custom -> Gravatar -> Placeholder)
        // This ensures existing consumers (like Widget, Modal) still work without modification.
		if ( empty( $employee_data->thumbnail_url ) ) {
			if ( ! empty( $employee_data->gravatar_url ) ) {
				$employee_data->thumbnail_url = $employee_data->gravatar_url;
                $employee_data->full_photo_url = get_avatar_url( $employee_data->email, [ 'size' => 300 ] );
			} else {
                $employee_data->thumbnail_url = $employee_data->placeholder_url;
                $employee_data->full_photo_url = $employee_data->placeholder_url;
            }
		}

		$employee_data->job_title           = get_post_meta( $profile_id, '_stackboost_staff_job_title', true );
		$employee_data->department_program  = get_post_meta( $profile_id, '_department_program', true );
		$employee_data->office_phone        = get_post_meta( $profile_id, '_office_phone', true );
		$employee_data->extension           = get_post_meta( $profile_id, '_extension', true );
		$employee_data->mobile_phone        = get_post_meta( $profile_id, '_mobile_phone', true );
		$employee_data->supervisor_name     = get_post_meta( $profile_id, '_supervisor_name', true );
		$employee_data->supervisor_email    = get_post_meta( $profile_id, '_supervisor_email', true );
		$employee_data->location_id         = get_post_meta( $profile_id, '_location_id', true );
		$employee_data->location_name       = ! empty( $employee_data->location_id ) ? get_the_title( $employee_data->location_id ) : '';
		$employee_data->room_number         = get_post_meta( $profile_id, '_room_number', true );
		$employee_data->active_status       = get_post_meta( $profile_id, '_active', true );
		$employee_data->private_status      = get_post_meta( $profile_id, '_private', true );
		$employee_data->active_as_of_date   = get_post_meta( $profile_id, '_active_as_of_date', true );
		$employee_data->planned_exit_date   = get_post_meta( $profile_id, '_planned_exit_date', true );
		$employee_data->last_updated_by     = get_post_meta( $profile_id, '_last_updated_by', true );
		$employee_data->last_updated_on     = get_post_meta( $profile_id, '_last_updated_on', true );

		$employee_data->location_details = array();
		if ( ! empty( $employee_data->location_id ) ) {
			$location_post = get_post( $employee_data->location_id );
			if ( $location_post ) {
				$employee_data->location_details['address_line1'] = get_post_meta( $employee_data->location_id, '_address_line1', true );
				$employee_data->location_details['city'] = get_post_meta( $employee_data->location_id, '_city', true );
				$employee_data->location_details['state'] = get_post_meta( $employee_data->location_id, '_state', true );
				$employee_data->location_details['zip'] = get_post_meta( $employee_data->location_id, '_zip', true );
				$employee_data->location_details['phone_number'] = get_post_meta( $employee_data->location_id, '_location_phone_number', true );
			}
		}

		return $employee_data;
	}

	/**
	 * Get all active employees with all necessary data for the directory shortcode.
	 *
	 * This method is optimized to retrieve all data required for the shortcode
	 * in a single, efficient query, avoiding N+1 problems.
	 *
	 * @return array An array of \stdClass objects, each representing an employee.
	 */
	public function get_all_active_employees_for_shortcode(): array {
		$employees = array();

		// phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_query
		$query_args = array(
			'post_type'      => $this->staff_post_type,
			'posts_per_page' => -1,
			'post_status'    => 'publish',
			'meta_query'     => array(
				'relation' => 'AND',
				array(
					'key'     => '_active',
					'value'   => 'Yes',
					'compare' => '=',
				),
				array(
					'relation' => 'OR',
					array(
						'key'     => '_private',
						'compare' => 'NOT EXISTS',
					),
					array(
						'key'     => '_private',
						'value'   => 'Yes',
						'compare' => '!=',
					),
				),
			),
			'orderby'        => 'title',
			'order'          => 'ASC',
		);

		$query = new \WP_Query( $query_args );
		// phpcs:enable WordPress.DB.SlowDBQuery.slow_db_query_meta_query

		if ( $query->have_posts() ) {
			while ( $query->have_posts() ) {
				$query->the_post();
				$post_id     = get_the_ID();
				$employees[] = $this->retrieve_employee_data( $post_id );
			}
		}
		wp_reset_postdata();

		return $employees;
	}

	/**
	 * Get a staff member's complete data by their email address.
	 *
	 * This is a convenience method that combines finding and retrieving.
	 *
	 * @param string $email The email address to search for.
	 *
	 * @return \stdClass|null A structured object with employee data or null if not found.
	 */
	public function get_staff_by_email( string $email ): ?\stdClass {
		$profile_id = $this->find_employee_profile( $email );

		if ( ! $profile_id ) {
			return null;
		}

		return $this->retrieve_employee_data( $profile_id );
	}

	/**
	 * Get a formatted HTML string of the employee's phone numbers.
	 *
	 * @param \stdClass $employee The employee data object from retrieve_employee_data.
	 * @return string The formatted HTML string.
	 */
	public function get_formatted_phone_numbers_html( \stdClass $employee ): string {
		$html_lines = [];

		// Copy icon SVG definition
		$copy_icon_svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor" width="16px" height="16px" style="vertical-align: middle; margin-left: 5px; cursor: pointer;"><path d="M16 1H4c-1.1 0-2 .9-2 2v14h2V3h12V1zm3 4H8c-1.1 0-2 .9-2 2v14c0 1.1.9 2 2 2h11c1.1 0 2-.9 2-2V7c0-1.1-.9-2-2-2zm0 16H8V7h11v14z"/></svg>';

		// Office Phone
		if ( ! empty( $employee->office_phone ) ) {
			$formatted_office_phone = $this->format_phone_number_string( $employee->office_phone );
			$office_tel_uri         = $this->_generate_tel_uri( $employee->office_phone, $employee->extension );

			// Visible part wrapped in a link
			$office_link = '<a href="' . esc_url( $office_tel_uri ) . '">' . $formatted_office_phone . '</a>';

			$office_line = '<span class="dashicons dashicons-building" style="font-size: 16px; width: 16px; height: 16px; vertical-align: middle; margin-right: 5px; color: #555;" title="' . esc_attr__( 'Office', 'stackboost-for-supportcandy' ) . '"></span>' . $office_link;
			if ( ! empty( $employee->extension ) ) {
				$office_line .= ' <span style="color: #777; font-size: 0.9em;">' . esc_html__( 'ext.', 'stackboost-for-supportcandy' ) . ' ' . esc_html( $employee->extension ) . '</span>';
			}

			// Add copy button
			// Construct copy text to match display: (xxx) xxx-xxxx ext. yyy
			$office_copy_text = $formatted_office_phone;
			if ( ! empty( $employee->extension ) ) {
				$office_copy_text .= ' ' . esc_html__( 'ext.', 'stackboost-for-supportcandy' ) . ' ' . $employee->extension;
			}

			$office_line .= sprintf(
				' <span class="stackboost-copy-phone-icon" data-phone="%s" data-extension="%s" data-copy-text="%s" title="%s">%s</span>',
				esc_attr( $employee->office_phone ),
				esc_attr( $employee->extension ),
				esc_attr( $office_copy_text ),
				esc_attr__( 'Click to copy phone', 'stackboost-for-supportcandy' ),
				$copy_icon_svg
			);

			$html_lines[] = $office_line;
		}

		// Mobile Phone
		if ( ! empty( $employee->mobile_phone ) ) {
			$formatted_mobile_phone = $this->format_phone_number_string( $employee->mobile_phone );
			$mobile_tel_uri         = $this->_generate_tel_uri( $employee->mobile_phone, '' );

			// Visible part wrapped in a link
			$mobile_link = '<a href="' . esc_url( $mobile_tel_uri ) . '">' . $formatted_mobile_phone . '</a>';

			$mobile_line = '<span class="dashicons dashicons-smartphone" style="font-size: 16px; width: 16px; height: 16px; vertical-align: middle; margin-right: 5px; color: #555;" title="' . esc_attr__( 'Mobile', 'stackboost-for-supportcandy' ) . '"></span>' . $mobile_link;

			// Add copy button (mobile usually has no extension)
			$mobile_copy_text = $formatted_mobile_phone;
			$mobile_line .= sprintf(
				' <span class="stackboost-copy-phone-icon" data-phone="%s" data-extension="" data-copy-text="%s" title="%s">%s</span>',
				esc_attr( $employee->mobile_phone ),
				esc_attr( $mobile_copy_text ),
				esc_attr__( 'Click to copy phone', 'stackboost-for-supportcandy' ),
				$copy_icon_svg
			);

			$html_lines[] = $mobile_line;
		}

		return implode( '<br>', $html_lines );
	}

	/**
	 * Generates a tel: URI complying with RFC 3966.
	 *
	 * @param string $number    The phone number.
	 * @param string $extension Optional extension.
	 * @return string The tel: URI.
	 */
	private function _generate_tel_uri( string $number, string $extension = '' ): string {
		// Clean the number. Keep digits and the + sign.
		$clean_number = preg_replace( '/[^0-9+]/', '', $number );

		// Build URI
		$uri = 'tel:' . $clean_number;

		if ( ! empty( $extension ) ) {
			// RFC 3966 specifies ;ext= for extensions.
			$clean_extension = preg_replace( '/[^0-9]/', '', $extension );
			$uri            .= ';ext=' . $clean_extension;
		}

		return $uri;
	}

	/**
	 * Formats a raw phone number string into (xxx) xxx-xxxx.
	 *
	 * @param string $number Raw phone number.
	 * @return string Formatted phone number.
	 */
	public function format_phone_number_string( string $number ): string {
		// Strip all non-numeric characters to get the raw digits.
		$clean_number = preg_replace( '/\D/', '', $number );

		// Only auto-format if it's a standard US 10-digit raw number.
		if ( 10 === strlen( $clean_number ) ) {
			return '(' . substr( $clean_number, 0, 3 ) . ') ' . substr( $clean_number, 3, 3 ) . '-' . substr( $clean_number, 6 );
		}

		// Otherwise, return the user's input as-is (e.g. international formats).
		return trim( $number );
	}

	/*
	 * =========================================================================
	 * STAFF CRUD API
	 * =========================================================================
	 */

	/**
	 * Retrieve a staff member by post ID (alias for retrieve_employee_data).
	 *
	 * @param int $profile_id The staff post ID.
	 * @return \stdClass|null Structured employee object or null if not found.
	 */
	public function get_staff( int $profile_id ): ?\stdClass {
		return $this->retrieve_employee_data( $profile_id );
	}

	/**
	 * Find a staff member post ID by their directory _unique_id meta.
	 *
	 * @param int|string $unique_id The directory unique ID.
	 * @return int|null The staff post ID if found, otherwise null.
	 */
	public function find_staff_by_unique_id( $unique_id ): ?int {
		$unique_id_clean = sanitize_text_field( (string) $unique_id );
		if ( '' === $unique_id_clean ) {
			return null;
		}

		$query = new \WP_Query(
			array(
				'post_type'      => $this->staff_post_type,
				'posts_per_page' => 1,
				'post_status'    => 'publish',
				'fields'         => 'ids',
				'no_found_rows'  => true,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Inherently necessary for unique ID lookup.
				'meta_query'     => array(
					array(
						'key'     => '_unique_id',
						'value'   => $unique_id_clean,
						'compare' => '=',
					),
				),
			)
		);

		return ! empty( $query->posts ) ? (int) $query->posts[0] : null;
	}

	/**
	 * List staff members with optional filtering and pagination.
	 *
	 * Supported $args keys:
	 * - active      (bool|string|null) Filter by active status ('Yes'/'No'/bool).
	 * - private     (bool|string|null) Filter by private status ('Yes'/'No'/bool).
	 * - location_id (int)              Filter by location post ID.
	 * - department  (string)           Filter by exact department/program name.
	 * - search      (string)           Search staff name/title.
	 * - post_status (string|array)     Post status(es), default 'publish'.
	 * - orderby     (string)           Orderby parameter, default 'title'.
	 * - order       (string)           'ASC' or 'DESC', default 'ASC'.
	 * - per_page    (int)              Items per page (-1 for all), default -1.
	 * - page        (int)              Page number when per_page > 0, default 1.
	 *
	 * @param array $args Optional filter and pagination arguments.
	 * @return array Array of \stdClass staff objects.
	 */
	public function list_staff( array $args = array() ): array {
		$query_args = array(
			'post_type'      => $this->staff_post_type,
			'post_status'    => $args['post_status'] ?? 'publish',
			'posts_per_page' => isset( $args['per_page'] ) ? (int) $args['per_page'] : -1,
			'paged'          => isset( $args['page'] ) ? max( 1, (int) $args['page'] ) : 1,
			'orderby'        => isset( $args['orderby'] ) ? sanitize_key( $args['orderby'] ) : 'title',
			'order'          => ( isset( $args['order'] ) && 'DESC' === strtoupper( (string) $args['order'] ) ) ? 'DESC' : 'ASC',
			'fields'         => 'ids',
		);

		if ( ! empty( $args['search'] ) ) {
			$query_args['s'] = sanitize_text_field( (string) $args['search'] );
		}

		$meta_query = array();

		if ( array_key_exists( 'active', $args ) && null !== $args['active'] && '' !== $args['active'] ) {
			$meta_query[] = array(
				'key'     => '_active',
				'value'   => $this->normalize_yes_no( $args['active'] ),
				'compare' => '=',
			);
		}

		if ( array_key_exists( 'private', $args ) && null !== $args['private'] && '' !== $args['private'] ) {
			$private_val = $this->normalize_yes_no( $args['private'] );
			if ( 'Yes' === $private_val ) {
				$meta_query[] = array(
					'key'     => '_private',
					'value'   => 'Yes',
					'compare' => '=',
				);
			} else {
				$meta_query[] = array(
					'relation' => 'OR',
					array(
						'key'     => '_private',
						'compare' => 'NOT EXISTS',
					),
					array(
						'key'     => '_private',
						'value'   => 'Yes',
						'compare' => '!=',
					),
				);
			}
		}

		if ( ! empty( $args['location_id'] ) ) {
			$meta_query[] = array(
				'key'     => '_location_id',
				'value'   => absint( $args['location_id'] ),
				'compare' => '=',
			);
		}

		if ( ! empty( $args['department'] ) ) {
			$meta_query[] = array(
				'key'     => '_department_program',
				'value'   => sanitize_text_field( (string) $args['department'] ),
				'compare' => '=',
			);
		}

		if ( ! empty( $meta_query ) ) {
			if ( count( $meta_query ) > 1 ) {
				$meta_query['relation'] = 'AND';
			}
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Inherently necessary for directory filtering.
			$query_args['meta_query'] = $meta_query;
		}

		$query     = new \WP_Query( $query_args );
		$employees = array();

		foreach ( $query->posts as $post_id ) {
			$employee = $this->retrieve_employee_data( (int) $post_id );
			if ( $employee ) {
				$employees[] = $employee;
			}
		}

		return $employees;
	}

	/**
	 * Create a new staff directory entry.
	 *
	 * @param array  $data  Staff fields (requires 'name').
	 * @param string $actor Optional label for _last_updated_by (e.g. 'Power Automate').
	 * @return \stdClass|\WP_Error Created staff object on success, WP_Error on failure.
	 */
	public function create_staff( array $data, string $actor = '' ) {
		$name = isset( $data['name'] ) ? sanitize_text_field( (string) $data['name'] ) : '';
		if ( '' === $name ) {
			return new \WP_Error(
				'stackboost_directory_missing_name',
				__( 'Staff name is required.', 'stackboost-for-supportcandy' )
			);
		}

		$email = $this->extract_email_from_data( $data );
		if ( is_wp_error( $email ) ) {
			return $email;
		}

		$supervisor_email = $this->extract_supervisor_email_from_data( $data );
		if ( is_wp_error( $supervisor_email ) ) {
			return $supervisor_email;
		}

		$post_status = ! empty( $data['post_status'] ) ? sanitize_key( (string) $data['post_status'] ) : 'publish';

		$post_id = wp_insert_post(
			array(
				'post_type'   => $this->staff_post_type,
				'post_title'  => $name,
				'post_status' => $post_status,
			),
			true
		);

		if ( is_wp_error( $post_id ) ) {
			return $post_id;
		}

		// Assign next sequential _unique_id.
		update_post_meta( $post_id, '_unique_id', $this->get_next_unique_id() );

		// Apply defaults for new entries when omitted.
		if ( ! array_key_exists( 'active', $data ) && ! array_key_exists( 'active_status', $data ) ) {
			$data['active'] = 'Yes';
		}
		if ( ! array_key_exists( 'private', $data ) && ! array_key_exists( 'private_status', $data ) ) {
			$data['private'] = 'No';
		}
		if ( ! array_key_exists( 'active_as_of_date', $data ) ) {
			$data['active_as_of_date'] = current_time( 'Y-m-d' );
		}

		$this->save_staff_meta( $post_id, $data, $actor, true );

		$employee = $this->retrieve_employee_data( $post_id );

		if ( function_exists( 'stackboost_log' ) ) {
			stackboost_log(
				sprintf( 'Created staff entry #%d (%s) via DirectoryService.', $post_id, $name ),
				'directory'
			);
		}

		/**
		 * Fires after a staff directory entry is created.
		 *
		 * @param int       $post_id  The created staff post ID.
		 * @param \stdClass $employee The structured employee data object.
		 * @param array     $data     The input data array.
		 * @param string    $actor    The actor identifier.
		 */
		do_action( 'stackboost_directory_staff_created', $post_id, $employee, $data, $actor );

		return $employee;
	}

	/**
	 * Update an existing staff directory entry (partial update).
	 *
	 * Only keys present in $data are modified; omitted fields remain unchanged.
	 *
	 * @param int    $profile_id The staff post ID.
	 * @param array  $data       Fields to update.
	 * @param string $actor      Optional label for _last_updated_by.
	 * @return \stdClass|\WP_Error Updated staff object on success, WP_Error on failure.
	 */
	public function update_staff( int $profile_id, array $data, string $actor = '' ) {
		$post = get_post( $profile_id );
		if ( ! $post || $post->post_type !== $this->staff_post_type ) {
			return new \WP_Error(
				'stackboost_directory_staff_not_found',
				__( 'Staff entry not found.', 'stackboost-for-supportcandy' )
			);
		}

		$email = $this->extract_email_from_data( $data );
		if ( is_wp_error( $email ) ) {
			return $email;
		}

		$supervisor_email = $this->extract_supervisor_email_from_data( $data );
		if ( is_wp_error( $supervisor_email ) ) {
			return $supervisor_email;
		}

		$post_update = array( 'ID' => $profile_id );
		$needs_post_update = false;

		if ( array_key_exists( 'name', $data ) ) {
			$name = sanitize_text_field( (string) $data['name'] );
			if ( '' === $name ) {
				return new \WP_Error(
					'stackboost_directory_missing_name',
					__( 'Staff name cannot be empty.', 'stackboost-for-supportcandy' )
				);
			}
			$post_update['post_title'] = $name;
			$needs_post_update         = true;
		}

		if ( array_key_exists( 'post_status', $data ) && ! empty( $data['post_status'] ) ) {
			$post_update['post_status'] = sanitize_key( (string) $data['post_status'] );
			$needs_post_update          = true;
		}

		if ( $needs_post_update ) {
			$updated = wp_update_post( $post_update, true );
			if ( is_wp_error( $updated ) ) {
				return $updated;
			}
		}

		// Ensure _unique_id exists on legacy records.
		if ( empty( get_post_meta( $profile_id, '_unique_id', true ) ) ) {
			update_post_meta( $profile_id, '_unique_id', $this->get_next_unique_id() );
		}

		$this->save_staff_meta( $profile_id, $data, $actor, false );

		$employee = $this->retrieve_employee_data( $profile_id );

		if ( function_exists( 'stackboost_log' ) ) {
			stackboost_log(
				sprintf( 'Updated staff entry #%d (%s) via DirectoryService.', $profile_id, $employee ? $employee->name : '' ),
				'directory'
			);
		}

		/**
		 * Fires after a staff directory entry is updated.
		 *
		 * @param int       $profile_id The updated staff post ID.
		 * @param \stdClass $employee   The structured employee data object.
		 * @param array     $data       The input data array.
		 * @param string    $actor      The actor identifier.
		 */
		do_action( 'stackboost_directory_staff_updated', $profile_id, $employee, $data, $actor );

		return $employee;
	}

	/**
	 * Create or update a staff directory entry matched by email address.
	 *
	 * Ideal for automated HR / Entra ID / Power Automate sync flows.
	 *
	 * @param string $email The staff member's email address.
	 * @param array  $data  Staff fields ('name' required when creating a new record).
	 * @param string $actor Optional label for _last_updated_by.
	 * @return \stdClass|\WP_Error Staff object on success, WP_Error on failure.
	 */
	public function upsert_staff_by_email( string $email, array $data, string $actor = '' ) {
		$clean_email = sanitize_email( $email );
		if ( '' === $clean_email || ! is_email( $clean_email ) ) {
			return new \WP_Error(
				'stackboost_directory_invalid_email',
				__( 'A valid email address is required for upsert.', 'stackboost-for-supportcandy' )
			);
		}

		$data['email'] = $clean_email;
		$existing_id   = $this->find_employee_profile( $clean_email );

		if ( $existing_id ) {
			return $this->update_staff( $existing_id, $data, $actor );
		}

		return $this->create_staff( $data, $actor );
	}

	/**
	 * Deactivate a staff member (convenience method for offboarding flows).
	 *
	 * @param int    $profile_id The staff post ID.
	 * @param string $exit_date  Optional YYYY-MM-DD exit date (defaults to today).
	 * @param string $actor      Optional label for _last_updated_by.
	 * @return \stdClass|\WP_Error Updated staff object on success, WP_Error on failure.
	 */
	public function deactivate_staff( int $profile_id, string $exit_date = '', string $actor = '' ) {
		$data = array(
			'active'            => 'No',
			'planned_exit_date' => '' !== $exit_date ? sanitize_text_field( $exit_date ) : current_time( 'Y-m-d' ),
		);

		return $this->update_staff( $profile_id, $data, $actor );
	}

	/**
	 * Delete (trash or permanently remove) a staff directory entry.
	 *
	 * @param int    $profile_id   The staff post ID.
	 * @param bool   $force_delete True to permanently delete, false to move to Trash.
	 * @param string $actor        Optional actor label for logging/hooks.
	 * @return bool|\WP_Error True on success, WP_Error on failure.
	 */
	public function delete_staff( int $profile_id, bool $force_delete = false, string $actor = '' ) {
		$previous = $this->retrieve_employee_data( $profile_id );
		if ( ! $previous ) {
			return new \WP_Error(
				'stackboost_directory_staff_not_found',
				__( 'Staff entry not found.', 'stackboost-for-supportcandy' )
			);
		}

		$result = $force_delete ? wp_delete_post( $profile_id, true ) : wp_trash_post( $profile_id );
		if ( ! $result ) {
			return new \WP_Error(
				'stackboost_directory_delete_failed',
				__( 'Failed to delete staff entry.', 'stackboost-for-supportcandy' )
			);
		}

		if ( function_exists( 'stackboost_log' ) ) {
			stackboost_log(
				sprintf(
					'%s staff entry #%d (%s) via DirectoryService.',
					$force_delete ? 'Permanently deleted' : 'Trashed',
					$profile_id,
					$previous->name
				),
				'directory'
			);
		}

		/**
		 * Fires after a staff directory entry is trashed or deleted.
		 *
		 * @param int       $profile_id   The deleted staff post ID.
		 * @param \stdClass $previous     Snapshot of the employee data prior to deletion.
		 * @param bool      $force_delete Whether it was permanently deleted.
		 * @param string    $actor        The actor identifier.
		 */
		do_action( 'stackboost_directory_staff_deleted', $profile_id, $previous, $force_delete, $actor );

		return true;
	}

	/*
	 * =========================================================================
	 * LOCATION CRUD API
	 * =========================================================================
	 */

	/**
	 * Retrieve a structured location object by post ID.
	 *
	 * @param int $location_id The location post ID.
	 * @return \stdClass|null Structured location object or null if not found.
	 */
	public function get_location( int $location_id ): ?\stdClass {
		$post = get_post( $location_id );
		if ( ! $post || $post->post_type !== $this->location_post_type ) {
			return null;
		}

		$location                     = new \stdClass();
		$location->id                 = $location_id;
		$location->name               = get_the_title( $location_id );
		$location->address_line1      = get_post_meta( $location_id, '_address_line1', true );
		$location->city               = get_post_meta( $location_id, '_city', true );
		$location->state              = get_post_meta( $location_id, '_state', true );
		$location->zip                = get_post_meta( $location_id, '_zip', true );
		$location->phone_number       = get_post_meta( $location_id, '_location_phone_number', true );
		$location->department_program = get_post_meta( $location_id, '_location_department_program', true );
		$location->needs_completion   = get_post_meta( $location_id, '_needs_completion', true );

		return $location;
	}

	/**
	 * Find a location post ID by its exact title/name.
	 *
	 * @param string $name The location name.
	 * @return int|null The location post ID if found, otherwise null.
	 */
	public function find_location_by_name( string $name ): ?int {
		return $this->find_post_id_by_exact_title( $this->location_post_type, $name );
	}

	/**
	 * List all locations.
	 *
	 * @param array $args Optional query args ('post_status', 'search', 'orderby', 'order').
	 * @return array Array of \stdClass location objects.
	 */
	public function list_locations( array $args = array() ): array {
		$query_args = array(
			'post_type'      => $this->location_post_type,
			'post_status'    => $args['post_status'] ?? 'publish',
			'posts_per_page' => isset( $args['per_page'] ) ? (int) $args['per_page'] : -1,
			'paged'          => isset( $args['page'] ) ? max( 1, (int) $args['page'] ) : 1,
			'orderby'        => isset( $args['orderby'] ) ? sanitize_key( $args['orderby'] ) : 'title',
			'order'          => ( isset( $args['order'] ) && 'DESC' === strtoupper( (string) $args['order'] ) ) ? 'DESC' : 'ASC',
			'fields'         => 'ids',
		);

		if ( ! empty( $args['search'] ) ) {
			$query_args['s'] = sanitize_text_field( (string) $args['search'] );
		}

		$query     = new \WP_Query( $query_args );
		$locations = array();

		foreach ( $query->posts as $post_id ) {
			$loc = $this->get_location( (int) $post_id );
			if ( $loc ) {
				$locations[] = $loc;
			}
		}

		return $locations;
	}

	/**
	 * Create a new location.
	 *
	 * @param array  $data  Location fields (requires 'name').
	 * @param string $actor Optional actor label.
	 * @return \stdClass|\WP_Error Created location object on success, WP_Error on failure.
	 */
	public function create_location( array $data, string $actor = '' ) {
		$name = isset( $data['name'] ) ? sanitize_text_field( (string) $data['name'] ) : '';
		if ( '' === $name ) {
			return new \WP_Error(
				'stackboost_directory_missing_name',
				__( 'Location name is required.', 'stackboost-for-supportcandy' )
			);
		}

		$post_id = wp_insert_post(
			array(
				'post_type'   => $this->location_post_type,
				'post_title'  => $name,
				'post_status' => ! empty( $data['post_status'] ) ? sanitize_key( (string) $data['post_status'] ) : 'publish',
			),
			true
		);

		if ( is_wp_error( $post_id ) ) {
			return $post_id;
		}

		$this->save_location_meta( $post_id, $data );
		$location = $this->get_location( $post_id );

		if ( function_exists( 'stackboost_log' ) ) {
			stackboost_log(
				sprintf( 'Created location #%d (%s) via DirectoryService.', $post_id, $name ),
				'directory'
			);
		}

		/**
		 * Fires after a directory location is created.
		 *
		 * @param int       $post_id  The created location post ID.
		 * @param \stdClass $location The structured location object.
		 * @param array     $data     The input data array.
		 * @param string    $actor    The actor identifier.
		 */
		do_action( 'stackboost_directory_location_created', $post_id, $location, $data, $actor );

		return $location;
	}

	/**
	 * Update an existing location (partial update).
	 *
	 * @param int    $location_id The location post ID.
	 * @param array  $data        Fields to update.
	 * @param string $actor       Optional actor label.
	 * @return \stdClass|\WP_Error Updated location object on success, WP_Error on failure.
	 */
	public function update_location( int $location_id, array $data, string $actor = '' ) {
		$post = get_post( $location_id );
		if ( ! $post || $post->post_type !== $this->location_post_type ) {
			return new \WP_Error(
				'stackboost_directory_location_not_found',
				__( 'Location not found.', 'stackboost-for-supportcandy' )
			);
		}

		if ( array_key_exists( 'name', $data ) ) {
			$name = sanitize_text_field( (string) $data['name'] );
			if ( '' === $name ) {
				return new \WP_Error(
					'stackboost_directory_missing_name',
					__( 'Location name cannot be empty.', 'stackboost-for-supportcandy' )
				);
			}
			$updated = wp_update_post(
				array(
					'ID'         => $location_id,
					'post_title' => $name,
				),
				true
			);
			if ( is_wp_error( $updated ) ) {
				return $updated;
			}
		}

		$this->save_location_meta( $location_id, $data );
		$location = $this->get_location( $location_id );

		if ( function_exists( 'stackboost_log' ) ) {
			stackboost_log(
				sprintf( 'Updated location #%d (%s) via DirectoryService.', $location_id, $location ? $location->name : '' ),
				'directory'
			);
		}

		/**
		 * Fires after a directory location is updated.
		 *
		 * @param int       $location_id The updated location post ID.
		 * @param \stdClass $location    The structured location object.
		 * @param array     $data        The input data array.
		 * @param string    $actor       The actor identifier.
		 */
		do_action( 'stackboost_directory_location_updated', $location_id, $location, $data, $actor );

		return $location;
	}

	/**
	 * Delete (trash or permanently remove) a location.
	 *
	 * @param int    $location_id  The location post ID.
	 * @param bool   $force_delete True to permanently delete, false to move to Trash.
	 * @param string $actor        Optional actor label.
	 * @return bool|\WP_Error True on success, WP_Error on failure.
	 */
	public function delete_location( int $location_id, bool $force_delete = false, string $actor = '' ) {
		$previous = $this->get_location( $location_id );
		if ( ! $previous ) {
			return new \WP_Error(
				'stackboost_directory_location_not_found',
				__( 'Location not found.', 'stackboost-for-supportcandy' )
			);
		}

		$result = $force_delete ? wp_delete_post( $location_id, true ) : wp_trash_post( $location_id );
		if ( ! $result ) {
			return new \WP_Error(
				'stackboost_directory_delete_failed',
				__( 'Failed to delete location.', 'stackboost-for-supportcandy' )
			);
		}

		if ( function_exists( 'stackboost_log' ) ) {
			stackboost_log(
				sprintf(
					'%s location #%d (%s) via DirectoryService.',
					$force_delete ? 'Permanently deleted' : 'Trashed',
					$location_id,
					$previous->name
				),
				'directory'
			);
		}

		/**
		 * Fires after a directory location is trashed or deleted.
		 *
		 * @param int       $location_id  The deleted location post ID.
		 * @param \stdClass $previous     Snapshot of the location prior to deletion.
		 * @param bool      $force_delete Whether it was permanently deleted.
		 * @param string    $actor        The actor identifier.
		 */
		do_action( 'stackboost_directory_location_deleted', $location_id, $previous, $force_delete, $actor );

		return true;
	}

	/*
	 * =========================================================================
	 * DEPARTMENT CRUD API
	 * =========================================================================
	 */

	/**
	 * Retrieve a structured department object by post ID.
	 *
	 * @param int $department_id The department post ID.
	 * @return \stdClass|null Structured department object or null if not found.
	 */
	public function get_department( int $department_id ): ?\stdClass {
		$post = get_post( $department_id );
		if ( ! $post || $post->post_type !== $this->department_post_type ) {
			return null;
		}

		$department       = new \stdClass();
		$department->id   = $department_id;
		$department->name = get_the_title( $department_id );

		return $department;
	}

	/**
	 * Find a department post ID by its exact title/name.
	 *
	 * @param string $name The department name.
	 * @return int|null The department post ID if found, otherwise null.
	 */
	public function find_department_by_name( string $name ): ?int {
		return $this->find_post_id_by_exact_title( $this->department_post_type, $name );
	}

	/**
	 * List all departments.
	 *
	 * @param array $args Optional query args ('post_status', 'search', 'orderby', 'order').
	 * @return array Array of \stdClass department objects.
	 */
	public function list_departments( array $args = array() ): array {
		$query_args = array(
			'post_type'      => $this->department_post_type,
			'post_status'    => $args['post_status'] ?? 'publish',
			'posts_per_page' => isset( $args['per_page'] ) ? (int) $args['per_page'] : -1,
			'paged'          => isset( $args['page'] ) ? max( 1, (int) $args['page'] ) : 1,
			'orderby'        => isset( $args['orderby'] ) ? sanitize_key( $args['orderby'] ) : 'title',
			'order'          => ( isset( $args['order'] ) && 'DESC' === strtoupper( (string) $args['order'] ) ) ? 'DESC' : 'ASC',
			'fields'         => 'ids',
		);

		if ( ! empty( $args['search'] ) ) {
			$query_args['s'] = sanitize_text_field( (string) $args['search'] );
		}

		$query       = new \WP_Query( $query_args );
		$departments = array();

		foreach ( $query->posts as $post_id ) {
			$dept = $this->get_department( (int) $post_id );
			if ( $dept ) {
				$departments[] = $dept;
			}
		}

		return $departments;
	}

	/**
	 * Create a new department.
	 *
	 * @param string $name  The department name.
	 * @param string $actor Optional actor label.
	 * @return \stdClass|\WP_Error Created department object on success, WP_Error on failure.
	 */
	public function create_department( string $name, string $actor = '' ) {
		$clean_name = sanitize_text_field( $name );
		if ( '' === $clean_name ) {
			return new \WP_Error(
				'stackboost_directory_missing_name',
				__( 'Department name is required.', 'stackboost-for-supportcandy' )
			);
		}

		if ( $this->find_department_by_name( $clean_name ) ) {
			return new \WP_Error(
				'stackboost_directory_duplicate_department',
				__( 'A department with this name already exists.', 'stackboost-for-supportcandy' )
			);
		}

		$post_id = wp_insert_post(
			array(
				'post_type'   => $this->department_post_type,
				'post_title'  => $clean_name,
				'post_status' => 'publish',
			),
			true
		);

		if ( is_wp_error( $post_id ) ) {
			return $post_id;
		}

		$department = $this->get_department( $post_id );

		if ( function_exists( 'stackboost_log' ) ) {
			stackboost_log(
				sprintf( 'Created department #%d (%s) via DirectoryService.', $post_id, $clean_name ),
				'directory'
			);
		}

		/**
		 * Fires after a directory department is created.
		 *
		 * @param int       $post_id    The created department post ID.
		 * @param \stdClass $department The structured department object.
		 * @param string    $actor      The actor identifier.
		 */
		do_action( 'stackboost_directory_department_created', $post_id, $department, $actor );

		return $department;
	}

	/**
	 * Retrieve an existing department by name, or create it if it does not exist.
	 *
	 * @param string $name  The department name.
	 * @param string $actor Optional actor label.
	 * @return \stdClass|\WP_Error Department object on success, WP_Error on failure.
	 */
	public function get_or_create_department( string $name, string $actor = '' ) {
		$clean_name = sanitize_text_field( $name );
		if ( '' === $clean_name ) {
			return new \WP_Error(
				'stackboost_directory_missing_name',
				__( 'Department name is required.', 'stackboost-for-supportcandy' )
			);
		}

		$existing_id = $this->find_department_by_name( $clean_name );
		if ( $existing_id ) {
			return $this->get_department( $existing_id );
		}

		return $this->create_department( $clean_name, $actor );
	}

	/**
	 * Update an existing department's name.
	 *
	 * @param int    $department_id The department post ID.
	 * @param string $name          The new department name.
	 * @param string $actor         Optional actor label.
	 * @return \stdClass|\WP_Error Updated department object on success, WP_Error on failure.
	 */
	public function update_department( int $department_id, string $name, string $actor = '' ) {
		$post = get_post( $department_id );
		if ( ! $post || $post->post_type !== $this->department_post_type ) {
			return new \WP_Error(
				'stackboost_directory_department_not_found',
				__( 'Department not found.', 'stackboost-for-supportcandy' )
			);
		}

		$clean_name = sanitize_text_field( $name );
		if ( '' === $clean_name ) {
			return new \WP_Error(
				'stackboost_directory_missing_name',
				__( 'Department name cannot be empty.', 'stackboost-for-supportcandy' )
			);
		}

		$updated = wp_update_post(
			array(
				'ID'         => $department_id,
				'post_title' => $clean_name,
			),
			true
		);

		if ( is_wp_error( $updated ) ) {
			return $updated;
		}

		$department = $this->get_department( $department_id );

		if ( function_exists( 'stackboost_log' ) ) {
			stackboost_log(
				sprintf( 'Updated department #%d (%s) via DirectoryService.', $department_id, $clean_name ),
				'directory'
			);
		}

		/**
		 * Fires after a directory department is updated.
		 *
		 * @param int       $department_id The updated department post ID.
		 * @param \stdClass $department    The structured department object.
		 * @param string    $actor         The actor identifier.
		 */
		do_action( 'stackboost_directory_department_updated', $department_id, $department, $actor );

		return $department;
	}

	/**
	 * Delete (trash or permanently remove) a department.
	 *
	 * @param int    $department_id The department post ID.
	 * @param bool   $force_delete  True to permanently delete, false to move to Trash.
	 * @param string $actor         Optional actor label.
	 * @return bool|\WP_Error True on success, WP_Error on failure.
	 */
	public function delete_department( int $department_id, bool $force_delete = false, string $actor = '' ) {
		$previous = $this->get_department( $department_id );
		if ( ! $previous ) {
			return new \WP_Error(
				'stackboost_directory_department_not_found',
				__( 'Department not found.', 'stackboost-for-supportcandy' )
			);
		}

		$result = $force_delete ? wp_delete_post( $department_id, true ) : wp_trash_post( $department_id );
		if ( ! $result ) {
			return new \WP_Error(
				'stackboost_directory_delete_failed',
				__( 'Failed to delete department.', 'stackboost-for-supportcandy' )
			);
		}

		if ( function_exists( 'stackboost_log' ) ) {
			stackboost_log(
				sprintf(
					'%s department #%d (%s) via DirectoryService.',
					$force_delete ? 'Permanently deleted' : 'Trashed',
					$department_id,
					$previous->name
				),
				'directory'
			);
		}

		/**
		 * Fires after a directory department is trashed or deleted.
		 *
		 * @param int       $department_id The deleted department post ID.
		 * @param \stdClass $previous      Snapshot of the department prior to deletion.
		 * @param bool      $force_delete  Whether it was permanently deleted.
		 * @param string    $actor         The actor identifier.
		 */
		do_action( 'stackboost_directory_department_deleted', $department_id, $previous, $force_delete, $actor );

		return true;
	}

	/*
	 * =========================================================================
	 * INTERNAL HELPERS
	 * =========================================================================
	 */

	/**
	 * Persist staff meta fields while enforcing directory invariants.
	 *
	 * @param int    $post_id The staff post ID.
	 * @param array  $data    Input data array.
	 * @param string $actor   Optional actor label for audit stamping.
	 * @param bool   $is_new  Whether this is a newly created record.
	 */
	private function save_staff_meta( int $post_id, array $data, string $actor, bool $is_new ): void {
		// Map friendly aliases to canonical meta keys.
		$text_field_map = array(
			'job_title'                  => '_stackboost_staff_job_title',
			'stackboost_staff_job_title' => '_stackboost_staff_job_title',
			'department_program'         => '_department_program',
			'department'                 => '_department_program',
			'extension'                  => '_extension',
			'room_number'                => '_room_number',
			'active_as_of_date'          => '_active_as_of_date',
			'planned_exit_date'          => '_planned_exit_date',
		);

		foreach ( $text_field_map as $input_key => $meta_key ) {
			if ( array_key_exists( $input_key, $data ) ) {
				update_post_meta( $post_id, $meta_key, sanitize_text_field( (string) $data[ $input_key ] ) );
			}
		}

		// Email (supports both 'email' and 'email_address').
		if ( array_key_exists( 'email', $data ) || array_key_exists( 'email_address', $data ) ) {
			$raw_email = array_key_exists( 'email', $data ) ? $data['email'] : $data['email_address'];
			update_post_meta( $post_id, '_email_address', sanitize_email( (string) $raw_email ) );
		}

		// Supervisor Name & Email.
		if ( array_key_exists( 'supervisor_name', $data ) ) {
			$supervisor_name = sanitize_text_field( (string) $data['supervisor_name'] );
			update_post_meta( $post_id, '_supervisor_name', $supervisor_name );

			// Auto-populate supervisor email from directory if matched and supervisor_email was not explicitly passed.
			if ( '' !== $supervisor_name && ! array_key_exists( 'supervisor_email', $data ) ) {
				$supervisor_post_id = $this->find_post_id_by_exact_title( $this->staff_post_type, $supervisor_name );
				if ( $supervisor_post_id && $supervisor_post_id !== $post_id ) {
					$matched_email = get_post_meta( $supervisor_post_id, '_email_address', true );
					if ( ! empty( $matched_email ) ) {
						update_post_meta( $post_id, '_supervisor_email', sanitize_email( (string) $matched_email ) );
					}
				}
			}
		}

		if ( array_key_exists( 'supervisor_email', $data ) ) {
			update_post_meta( $post_id, '_supervisor_email', sanitize_email( (string) $data['supervisor_email'] ) );
		}

		// Linked WordPress user ID.
		if ( array_key_exists( 'user_id', $data ) ) {
			$user_id = absint( $data['user_id'] );
			if ( $user_id > 0 ) {
				update_post_meta( $post_id, '_user_id', $user_id );
			} else {
				delete_post_meta( $post_id, '_user_id' );
			}
		}

		// Phone numbers (normalize 10/11-digit US numbers to raw 10 digits, matching MetaBoxes).
		foreach ( array( 'office_phone', 'mobile_phone' ) as $phone_field ) {
			if ( array_key_exists( $phone_field, $data ) ) {
				update_post_meta( $post_id, '_' . $phone_field, $this->normalize_phone_for_storage( (string) $data[ $phone_field ] ) );
			}
		}

		// Location resolution (accepts location_id, or location / location_name by exact title).
		if ( array_key_exists( 'location_id', $data ) ) {
			$location_id = absint( $data['location_id'] );
			if ( $location_id > 0 ) {
				$loc_post = get_post( $location_id );
				if ( $loc_post && $loc_post->post_type === $this->location_post_type ) {
					update_post_meta( $post_id, '_location_id', $location_id );
					update_post_meta( $post_id, '_location', $loc_post->post_title );
				}
			} else {
				update_post_meta( $post_id, '_location_id', '' );
				update_post_meta( $post_id, '_location', '' );
			}
		} elseif ( array_key_exists( 'location_name', $data ) || array_key_exists( 'location', $data ) ) {
			$raw_location = array_key_exists( 'location_name', $data ) ? $data['location_name'] : $data['location'];
			$loc_name     = sanitize_text_field( (string) $raw_location );
			if ( '' === $loc_name ) {
				update_post_meta( $post_id, '_location_id', '' );
				update_post_meta( $post_id, '_location', '' );
			} else {
				$resolved_id = $this->find_location_by_name( $loc_name );
				if ( $resolved_id ) {
					update_post_meta( $post_id, '_location_id', $resolved_id );
					update_post_meta( $post_id, '_location', get_the_title( $resolved_id ) );
				} else {
					update_post_meta( $post_id, '_location', $loc_name );
				}
			}
		}

		// Private status.
		if ( array_key_exists( 'private', $data ) || array_key_exists( 'private_status', $data ) ) {
			$raw_private = array_key_exists( 'private', $data ) ? $data['private'] : $data['private_status'];
			update_post_meta( $post_id, '_private', $this->normalize_yes_no( $raw_private ) );
		}

		// Active status + date-based overrides (matching MetaBoxes behavior).
		$touched_active = array_key_exists( 'active', $data )
			|| array_key_exists( 'active_status', $data )
			|| array_key_exists( 'active_as_of_date', $data )
			|| array_key_exists( 'planned_exit_date', $data );

		if ( $is_new || $touched_active ) {
			if ( array_key_exists( 'active', $data ) ) {
				$active_status = $this->normalize_yes_no( $data['active'] );
			} elseif ( array_key_exists( 'active_status', $data ) ) {
				$active_status = $this->normalize_yes_no( $data['active_status'] );
			} else {
				$current_active = get_post_meta( $post_id, '_active', true );
				$active_status  = ( '' !== $current_active ) ? $current_active : 'Yes';
			}

			$active_as_of_str = (string) get_post_meta( $post_id, '_active_as_of_date', true );
			$planned_exit_str = (string) get_post_meta( $post_id, '_planned_exit_date', true );
			$now_ts           = current_datetime()->getTimestamp();

			if ( '' !== $active_as_of_str ) {
				$active_as_of_ts = strtotime( $active_as_of_str );
				if ( $active_as_of_ts && $active_as_of_ts > $now_ts ) {
					$active_status = 'No';
				}
			}

			if ( '' !== $planned_exit_str ) {
				$planned_exit_ts = strtotime( $planned_exit_str );
				if ( $planned_exit_ts && $planned_exit_ts < $now_ts ) {
					$active_status = 'No';
				}
			}

			update_post_meta( $post_id, '_active', $active_status );
		}

		// Audit fields.
		$updated_by = sanitize_text_field( $actor );
		if ( '' === $updated_by ) {
			$current_user = wp_get_current_user();
			if ( $current_user && ! empty( $current_user->display_name ) ) {
				$updated_by = sanitize_text_field( $current_user->display_name );
			} else {
				$updated_by = __( 'System', 'stackboost-for-supportcandy' );
			}
		}

		update_post_meta( $post_id, '_last_updated_by', $updated_by );
		update_post_meta( $post_id, '_last_updated_on', wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) );
	}

	/**
	 * Persist location meta fields and recompute _needs_completion.
	 *
	 * @param int   $post_id The location post ID.
	 * @param array $data    Input data array.
	 */
	private function save_location_meta( int $post_id, array $data ): void {
		$field_map = array(
			'address_line1'      => '_address_line1',
			'city'               => '_city',
			'state'              => '_state',
			'zip'                => '_zip',
			'phone_number'       => '_location_phone_number',
			'department_program' => '_location_department_program',
		);

		foreach ( $field_map as $input_key => $meta_key ) {
			if ( array_key_exists( $input_key, $data ) ) {
				update_post_meta( $post_id, $meta_key, sanitize_text_field( (string) $data[ $input_key ] ) );
			}
		}

		$address_line1 = get_post_meta( $post_id, '_address_line1', true );
		$city          = get_post_meta( $post_id, '_city', true );
		$state         = get_post_meta( $post_id, '_state', true );
		$zip           = get_post_meta( $post_id, '_zip', true );

		$is_complete = ! empty( $address_line1 ) && ! empty( $city ) && ! empty( $state ) && ! empty( $zip );
		update_post_meta( $post_id, '_needs_completion', $is_complete ? 'no' : 'yes' );
	}

	/**
	 * Extract and validate optional email from a staff input array.
	 *
	 * @param array $data Input data array.
	 * @return string|\WP_Error Sanitized email string (possibly empty) or WP_Error if malformed.
	 */
	private function extract_email_from_data( array $data ) {
		if ( ! array_key_exists( 'email', $data ) && ! array_key_exists( 'email_address', $data ) ) {
			return '';
		}

		$raw = trim( (string) ( array_key_exists( 'email', $data ) ? $data['email'] : $data['email_address'] ) );
		if ( '' === $raw ) {
			return '';
		}

		$sanitized = sanitize_email( $raw );
		if ( ! is_email( $sanitized ) ) {
			return new \WP_Error(
				'stackboost_directory_invalid_email',
				__( 'Invalid email address format.', 'stackboost-for-supportcandy' )
			);
		}

		return $sanitized;
	}

	/**
	 * Extract and validate optional supervisor_email from a staff input array.
	 *
	 * @param array $data Input data array.
	 * @return string|\WP_Error Sanitized email string (possibly empty) or WP_Error if malformed.
	 */
	private function extract_supervisor_email_from_data( array $data ) {
		if ( ! array_key_exists( 'supervisor_email', $data ) ) {
			return '';
		}

		$raw = trim( (string) $data['supervisor_email'] );
		if ( '' === $raw ) {
			return '';
		}

		$sanitized = sanitize_email( $raw );
		if ( ! is_email( $sanitized ) ) {
			return new \WP_Error(
				'stackboost_directory_invalid_supervisor_email',
				__( 'Invalid supervisor email address format.', 'stackboost-for-supportcandy' )
			);
		}

		return $sanitized;
	}

	/**
	 * Normalize a boolean or string flag to 'Yes' or 'No'.
	 *
	 * @param mixed $value Input value.
	 * @return string 'Yes' or 'No'.
	 */
	private function normalize_yes_no( $value ): string {
		if ( is_bool( $value ) ) {
			return $value ? 'Yes' : 'No';
		}
		$normalized = strtolower( trim( (string) $value ) );
		return in_array( $normalized, array( 'yes', '1', 'true', 'on' ), true ) ? 'Yes' : 'No';
	}

	/**
	 * Normalize a phone number for storage (10-digit US digits or sanitized raw string).
	 *
	 * @param string $value Raw phone input.
	 * @return string Sanitized phone value for post meta.
	 */
	private function normalize_phone_for_storage( string $value ): string {
		$digits = preg_replace( '/\D/', '', $value );

		if ( 10 === strlen( $digits ) ) {
			return $digits;
		}
		if ( 11 === strlen( $digits ) && '1' === substr( $digits, 0, 1 ) ) {
			return substr( $digits, 1 );
		}

		return sanitize_text_field( $value );
	}

	/**
	 * Get the next sequential _unique_id for staff entries.
	 *
	 * @return int Next unique ID.
	 */
	private function get_next_unique_id(): int {
		if ( class_exists( '\StackBoost\ForSupportCandy\Integration\SupportCandyRepository' ) ) {
			$repo = new \StackBoost\ForSupportCandy\Integration\SupportCandyRepository();
			return $repo->get_next_directory_unique_id();
		}

		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Fallback when repository is unavailable.
		$max_id = $wpdb->get_var( "SELECT MAX(CAST(meta_value AS UNSIGNED)) FROM {$wpdb->postmeta} WHERE meta_key = '_unique_id'" );
		return $max_id ? (int) $max_id + 1 : 1;
	}

	/**
	 * Find a published post ID by exact title (case-insensitive) for a given CPT.
	 *
	 * @param string $post_type The post type slug.
	 * @param string $title     The title to match.
	 * @return int|null Post ID if found, otherwise null.
	 */
	private function find_post_id_by_exact_title( string $post_type, string $title ): ?int {
		$clean_title = sanitize_text_field( trim( $title ) );
		if ( '' === $clean_title ) {
			return null;
		}

		$query = new \WP_Query(
			array(
				'post_type'      => $post_type,
				'post_status'    => 'publish',
				'title'          => $clean_title,
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
			)
		);

		return ! empty( $query->posts ) ? (int) $query->posts[0] : null;
	}
}