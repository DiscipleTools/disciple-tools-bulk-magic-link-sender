<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
} // Exit if accessed directly.

class Disciple_Tools_Magic_Links_Helper
{
    // region Web Components
    /**
     * @param $field
     * @return void
     */
    public static function render_icon_slot( $field ) {
        if ( isset( $field['font-icon'] ) && !empty( $field['font-icon'] ) ): ?>
            <span slot="icon-start">
                <i class="dt-icon ' . esc_html( $field['font-icon'] ) . '"></i>
            </span>
        <?php endif;
    }

    /**
     * @param $options
     * @return array
     */
    private static function assoc_to_array( $options ): array
    {
        $keys = array_keys( $options );
        return array_map(function ( $key ) use ( $options ) {
            $options[$key]['id'] = $key;
            return $options[$key];
        }, $keys);
    }

    public static function localized_template_selected_field_settings( $template, $post_type = null ) {
        $post_type_field_settings = DT_Posts::get_post_field_settings( $post_type ?? $template['post_type'], false );
        if ( !empty( $template['fields'] ) ) {

            $localized_selected_field_settings = [];
            foreach ( $template['fields'] as $template_field ) {
                if ( isset( $template_field['id'], $template_field['type'], $template_field['enabled'] ) ) {
                    if ( $template_field['enabled'] && ( $template_field['type'] === 'dt' ) && isset( $post_type_field_settings[ $template_field['id'] ] ) ) {
                        $localized_selected_field_settings[ $template_field['id'] ] = $post_type_field_settings[ $template_field['id'] ];
                    }
                }
            }
            return $localized_selected_field_settings;
        } else {
            return [];
        }
    }

    public static function localized_post_selected_field_settings( $post, $localised_fields, $inc_post_fields ) {
        $localized_post = [];
        foreach ( $post ?? [] as $post_key => $post_value ) {
            if ( array_key_exists( $post_key, $localised_fields ) || in_array( $post_key, $inc_post_fields ) ) {
                $localized_post[ $post_key ] = $post_value;
            }
        }
        return $localized_post;
    }

    /**
     * The parts of a link object a magic link page needs; recipients, schedule and message stay server-side.
     */
    public static function link_obj_for_page( $link_obj ) {
        if ( empty( (array) $link_obj ) ) {
            return (object) [];
        }
        return (object) [
            'id'          => $link_obj->id ?? null,
            'type_fields' => $link_obj->type_fields ?? [],
            'type_config' => $link_obj->type_config ?? null,
        ];
    }

    /**
     * How many comments a template link may read: the template's show_recent_comments setting (true means 2).
     */
    public static function template_comment_count( $template ): int {
        $setting = $template['show_recent_comments'] ?? false;
        return is_bool( $setting ) ? ( $setting ? 2 : 0 ) : max( 0, intval( $setting ) );
    }

    /**
     * Reduces each record of a list_posts() result to the template's fields plus what the list view shows.
     */
    public static function localized_list_selected_field_settings( $list, $template, $post_type ) {
        if ( !is_array( $list ) || empty( $list['posts'] ) ) {
            return $list;
        }
        $localised_fields = self::localized_template_selected_field_settings( $template, $post_type );
        foreach ( $list['posts'] as &$list_post ) {
            $list_post = self::localized_post_selected_field_settings( $list_post, $localised_fields, [ 'ID', 'post_type', 'name', 'post_title', 'last_modified', 'meta', 'permalink' ] );
        }
        return $list;
    }

    /**
     * Field settings of the template's enabled, non-readonly dt fields: the only fields a link holder may write.
     */
    public static function template_editable_field_settings( $template, $post_type ): array {
        $post_type_field_settings = DT_Posts::get_post_field_settings( $post_type, false );
        $editable_field_settings = [];
        foreach ( $template['fields'] ?? [] as $template_field ) {
            if ( isset( $template_field['id'], $template_field['type'] ) && ( $template_field['type'] === 'dt' ) && !empty( $template_field['enabled'] ) && empty( $template_field['readonly'] ) && isset( $post_type_field_settings[ $template_field['id'] ] ) ) {
                $editable_field_settings[ $template_field['id'] ] = $post_type_field_settings[ $template_field['id'] ];
            }
        }
        return $editable_field_settings;
    }

    /**
     * The template's enabled custom field with this id, or null.
     */
    public static function template_custom_field( $template, $field_id ) {
        foreach ( $template['fields'] ?? [] as $template_field ) {
            if ( isset( $template_field['id'], $template_field['type'] ) && $template_field['type'] === 'custom' && !empty( $template_field['enabled'] ) && is_scalar( $field_id ) && (string) $template_field['id'] === (string) $field_id ) {
                return $template_field;
            }
        }
        return null;
    }

    /**
     * Drops channel keys, link meta ids and location grid meta ids the record does not already hold for this field,
     * since the theme acts on those ids without checking which record or field they belong to.
     */
    public static function scope_field_row_ids( $post_type, $post_id, string $field_key, string $id_key, $values ): array {
        if ( is_array( $values ) && isset( $values['values'] ) ) {
            $values = $values['values'];
        }
        $post = !empty( $post_id ) ? DT_Posts::get_post( $post_type, (int) $post_id, false, false ) : [];
        $known_ids = ( !is_wp_error( $post ) && is_array( $post[ $field_key ] ?? null ) ) ? array_map( 'strval', array_column( $post[ $field_key ], $id_key ) ) : [];

        $scoped = [];
        foreach ( is_array( $values ) ? $values : [] as $value ) {
            if ( !is_array( $value ) ) {
                continue;
            }
            $id = $value[ $id_key ] ?? null;
            if ( !empty( $id ) && !in_array( (string) $id, $known_ids, true ) ) {
                if ( !empty( $value['delete'] ) ) {
                    continue;
                }
                unset( $value[ $id_key ] );
            }
            $scoped[] = $value;
        }
        return $scoped;
    }

    /**
     * The user a contact belongs to, only when the user's corresponds_to_contact option points back at it,
     * since the contact's corresponds_to_user meta is editable by anyone who can update the contact.
     */
    public static function contact_user_id( $contact_id ): int {
        $user_id = (int) get_post_meta( (int) $contact_id, 'corresponds_to_user', true );
        if ( $user_id && (int) get_user_option( 'corresponds_to_contact', $user_id ) === (int) $contact_id ) {
            return $user_id;
        }
        return 0;
    }

    /**
     * The WP user a magic link request's key resolved to; 0 when the key belongs to a post or does not verify.
     */
    public static function verified_link_user_id( WP_REST_Request $request, string $root ): int {
        $parts = ( new DT_Magic_URL( $root ) )->verify_rest_endpoint_permissions_on_post( $request, true );
        if ( empty( $parts ) || !is_array( $parts ) || ( $parts['post_type'] ?? '' ) !== 'user' ) {
            return 0;
        }
        return (int) $parts['post_id'];
    }

    /**
     * The link object a user-app key was issued under, from the verified parts; null for keys without one.
     */
    public static function verified_link_obj( WP_REST_Request $request, string $root ) {
        $parts = ( new DT_Magic_URL( $root ) )->verify_rest_endpoint_permissions_on_post( $request, true );
        $instance_id = is_array( $parts ) ? ( $parts['instance_id'] ?? '' ) : '';
        if ( empty( $instance_id ) ) {
            return null;
        }
        $link_obj = Disciple_Tools_Bulk_Magic_Link_Sender_API::fetch_option_link_obj( $instance_id );
        return empty( (array) $link_obj ) ? null : $link_obj;
    }

    /**
     * Whether a link lets its holder create records, matching the app pages' "Add New" button.
     */
    public static function link_obj_supports_create( $link_obj ): bool {
        if ( empty( $link_obj ) || !isset( $link_obj->type_config ) ) {
            return true;
        }
        return !empty( $link_obj->type_config->supports_create );
    }

    public static function update_user_logged_in_state() {
        wp_set_current_user( 0 );
        $current_user = wp_get_current_user();
        $current_user->add_cap( 'magic_link' );
        $current_user->display_name = sprintf( __( '%s Submission', 'disciple_tools' ), apply_filters( 'dt_magic_link_global_name', __( 'Magic Link', 'disciple_tools' ) ) );
    }
}
