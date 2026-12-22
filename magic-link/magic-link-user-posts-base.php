<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
} // Exit if accessed directly.

/**
 * Class Disciple_Tools_Magic_Links_Magic_User_Groups_App
 */
abstract class Disciple_Tools_Magic_Links_Magic_User_Posts_Base extends DT_Magic_Url_Base {

    public $page_title = 'User Post Updates';
    public $page_description = 'An update summary of assigned posts.';
    public $root = 'smart_links'; // @todo define the root of the url {yoursite}/root/type/key/action
    public $type = 'user_posts_updates'; // @todo define the type
    public $post_type = 'user';
    public $sub_post_type = 'posts';
    public $sub_post_type_display = 'Posts';
    private $post_field_settings = null;
    private $meta_key = '';

    public $meta = []; // Allows for instance specific data.
    public $translatable = [
        'query',
        'user',
        'group'
    ]; // Order of translatable flags to be checked. Translate on first hit..!

    public function __construct() {
        $this->sub_post_type_display = __( 'Posts', 'disciple_tools' );
        /**
         * As incoming requests could be for either valid wp users or contact
         * post records, ensure to adjust the $post_type accordingly; so as to
         * fall in line with extended class functionality!
         */
        $this->adjust_global_values_by_incoming_sys_type( $this->fetch_incoming_link_param( 'type' ) );

        $fields[] = [
            'id'    => 'comments',
            'label' => __( 'Comments', 'disciple_tools' ) // Special Case!
        ];

        /**
         * Specify metadata structure, specific to the processing of current
         * magic link type.
         *
         * - meta:              Magic link plugin related data.
         *      - app_type:     Flag indicating type to be processed by magic link plugin.
         *      - post_type     Magic link type post type.
         *      - contacts_only:    Boolean flag indicating how magic link type user assignments are to be handled within magic link plugin.
         *                          If True, lookup field to be provided within plugin for contacts only searching.
         *                          If false, Dropdown option to be provided for user, team or group selection.
         *      - fields:       List of fields to be displayed within magic link frontend form.
         *      - field_refreshes:  Support field label updating.
         */
        $this->meta = [
            'app_type'       => 'magic_link',
            'post_type'      => $this->post_type,
            'contacts_only'  => false,
            'supports_create' => true,
            'supports_logo'  => true,
            'fields'         => $fields,
            'fields_refresh' => [
                'enabled'    => true,
                'load_all'   => true,
                'post_type'  => $this->sub_post_type,
                'ignore_ids' => [ 'comments' ]
            ]
        ];

        /**
         * Once adjustments have been made, proceed with parent instantiation!
         */
        $this->meta_key = $this->root . '_' . $this->type . '_magic_key';
        parent::__construct();

        /**
         * user_app and module section
         */
        // add_filter( 'dt_settings_apps_list', [ $this, 'dt_settings_apps_list' ], 10, 1 );
    }

    public function register_front_end() {
        add_action( 'rest_api_init', [ $this, 'add_endpoints' ] );

        /**
         * tests if other URL
         */
        $url = dt_get_url_path();
        if ( strpos( $url, $this->root . '/' . $this->type ) === false ) {
            return;
        }
        /**
         * tests magic link parts are registered and have valid elements
         */
        if ( ! $this->check_parts_match() ) {
            return;
        }

        // load if valid url
        add_action( 'dt_blank_body', [ $this, 'body' ] );
        add_filter( 'dt_magic_url_base_allowed_css', [ $this, 'dt_magic_url_base_allowed_css' ], 10, 1 );
        add_filter( 'dt_magic_url_base_allowed_js', [ $this, 'dt_magic_url_base_allowed_js' ], 10, 1 );
        add_action( 'wp_enqueue_scripts', [ $this, 'wp_enqueue_scripts' ], 100 );
        add_filter( 'script_loader_tag', [ $this, 'add_type_attribute' ], 10, 2 );
    }
    private function set_script_type_module( $script ) {
        $re = '/type=[\'"](.*?)[\'"]/m';

        preg_match_all( $re, $script, $matches, PREG_SET_ORDER, 0 );

        if ( count( $matches ) > 0 ) {
            $script = str_replace( $matches[0][0], 'type="module"', $script );
        } else {
            $script = str_replace( '<script ', '<script type="module" ', $script );
        }

        return $script;
    }

    public function add_type_attribute( $tag, $handle ) {
        if ( !str_contains( $handle, 'dtwc' ) ) {
            return $tag;
        }

        // if script is a web component, we need to set the type to 'module' on the script tag
        return $this->set_script_type_module( $tag );
    }

    public function adjust_global_values_by_incoming_sys_type( $type ) {
        if ( ! empty( $type ) ) {
            switch ( $type ) {
                case 'wp_user':
                    $this->post_type = 'user';
                    break;
                case 'post':
                    $this->post_type = 'contacts';
                    break;
            }
        }
    }

    private function enqueue_web_component( $name, $rel_path ) {
        $path = '../assets/dtwc/dist/' . $rel_path;
        $css_path = '../assets/dtwc/src/styles/light.css';

        wp_enqueue_style( 'dtwc-light-css', plugin_dir_url( __FILE__ ) . $css_path, null, filemtime( plugin_dir_path( __FILE__ ) . $css_path ) );
        wp_enqueue_script( 'dtwc-' . $name, plugin_dir_url( __FILE__ ) . $path, null, filemtime( plugin_dir_path( __FILE__ ) . $path ) );
    }
    public function wp_enqueue_scripts() {
        // Support Geolocation APIs
        if ( DT_Mapbox_API::get_key() ) {
            DT_Mapbox_API::load_mapbox_header_scripts();
            DT_Mapbox_API::load_mapbox_search_widget();
        }

        // Support Typeahead APIs
        $path     = '/dt-core/dependencies/typeahead/dist/';
        $path_js  = $path . 'jquery.typeahead.min.js';
        $path_css = $path . 'jquery.typeahead.min.css';
        wp_enqueue_script( 'jquery-typeahead', get_template_directory_uri() . $path_js, [ 'jquery' ], filemtime( get_template_directory() . $path_js ) );
        wp_enqueue_style( 'jquery-typeahead-css', get_template_directory_uri() . $path_css, [], filemtime( get_template_directory() . $path_css ) );

        wp_enqueue_style( 'material-font-icons-css', 'https://cdn.jsdelivr.net/npm/@mdi/font@7.4.47/css/materialdesignicons.min.css', [], '7.4.47' );

        Disciple_Tools_Bulk_Magic_Link_Sender_API::enqueue_magic_link_utilities_script();

        $this->enqueue_web_component( 'form-components', 'index.js' );
    }

    public function dt_magic_url_base_allowed_js( $allowed_js ) {
        // @todo add or remove js files with this filter
        // example: $allowed_js[] = 'your-enqueue-handle';
        $allowed_js[] = 'mapbox-gl';
        $allowed_js[] = 'jquery-cookie';
        $allowed_js[] = 'mapbox-cookie';
        $allowed_js[] = 'mapbox-search-widget';
        $allowed_js[] = 'jquery-typeahead';
        $allowed_js[] = 'dtwc-form-components';
        $allowed_js[] = 'toastify-js';
        $allowed_js[] = Disciple_Tools_Bulk_Magic_Link_Sender_API::get_magic_link_utilities_script_handle();

        return $allowed_js;
    }

    public function dt_magic_url_base_allowed_css( $allowed_css ) {
        // @todo add or remove js files with this filter
        // example: $allowed_css[] = 'your-enqueue-handle';
        $allowed_css[] = 'mapbox-gl-css';
        $allowed_css[] = 'jquery-typeahead-css';
        $allowed_css[] = 'material-font-icons-css';
        $allowed_css[] = 'dtwc-light-css';
        $allowed_css[] = 'toastify-js-css';

        return $allowed_css;
    }

    /**
     * Builds magic link type settings payload:
     * - key:               Unique magic link type key; which is usually composed of root, type and _magic_key suffix.
     * - url_base:          URL path information to map with parent magic link type.
     * - label:             Magic link type name.
     * - description:       Magic link type description.
     * - settings_display:  Boolean flag which determines if magic link type is to be listed within frontend user profile settings.
     *
     * @param array $apps_list
     *
     * @return mixed
     */
    public function dt_settings_apps_list( $apps_list ) {
        $apps_list[ $this->meta_key ] = [
            'key'              => $this->meta_key,
            'url_base'         => $this->root . '/' . $this->type,
            'label'            => $this->page_title,
            'description'      => $this->page_description,
            'settings_display' => true
        ];

        return $apps_list;
    }

    /**
     * Writes custom styles to header
     *
     * @see DT_Magic_Url_Base()->header_style() for default state
     * @todo remove if not needed
     */
    public function header_style() {
        ?>
        <style>
            body {
                background-color: white;
                padding: 1em;
            }

            header {
                min-height: 30px;
                position: relative;
            }
            header .logo {
                max-height: 30px;
                position: absolute;
                left: 0;
            }
            header h2 {
                text-align: center;
            }

            .api-content-div-style {
                height: 300px;
                overflow-x: hidden;
                overflow-y: scroll;
                text-align: left;
            }

            .api-content-table tbody {
                border: none;
            }

            .api-content-table tr {
                cursor: pointer;
                background: #ffffff;
                padding: 0px;
            }

            .api-content-table tr:hover {
                background-color: #f5f5f5;
            }
        </style>
        <?php
    }

    /**
     * Writes javascript to the header
     *
     * @see DT_Magic_Url_Base()->header_javascript() for default state
     * @todo remove if not needed
     */
    public function header_javascript() {
        ?>
        <?php
    }

    private function localized_selected_field_settings( $post_type, $link_obj ) {
        $post_type_field_settings = DT_Posts::get_post_field_settings( $post_type, false );
        if ( !empty( $link_obj->type_fields ) ) {
            $localized_selected_field_settings = [];
            foreach ( $link_obj->type_fields as $link_obj_field ) {
                if ( isset( $link_obj_field->id, $link_obj_field->enabled, $post_type_field_settings[ $link_obj_field->id ] ) && $link_obj_field->enabled ) {
                    $localized_selected_field_settings[ $link_obj_field->id ] = $post_type_field_settings[ $link_obj_field->id ];
                }
            }
            return $localized_selected_field_settings;
        } else {
            return $post_type_field_settings;
        }
    }

    /**
     * Writes javascript to the footer
     *
     * @see DT_Magic_Url_Base()->footer_javascript() for default state
     * @todo remove if not needed
     */
    public function footer_javascript() {
        $link_obj = Disciple_Tools_Bulk_Magic_Link_Sender_API::fetch_option_link_obj( $this->fetch_incoming_link_param( 'id' ) );
        $sys_type = $this->fetch_incoming_link_param( 'type' );
        if ( empty( $sys_type ) ) {
            $sys_type = 'wp_user';
        }
        ?>
        <script>
            let jsObject = [<?php echo json_encode( [
                'map_key'        => DT_Mapbox_API::get_key(),
                'root'           => esc_url_raw( rest_url() ),
                'nonce'          => wp_create_nonce( 'wp_rest' ),
                'parts'          => $this->parts,
                'lang'           => $this->fetch_incoming_link_param( 'lang' ),
                'field_settings' => $this->localized_selected_field_settings( $this->sub_post_type, $link_obj ),
                'link_obj_id'    => DT_ML_Helper::link_obj_for_page( $link_obj ),
                'sys_type'       => $sys_type,
                'translations'   => [
                    'update_success' => __( 'Thank you for your successful submission. You may return to the form and re-submit if changes are needed.', 'disciple-tools-bulk-magic-link-sender' ),
                    'validation' => [
                        'number' => [
                            'out_of_range' => __( 'Value out of range!', 'disciple_tools' )
                        ]
                    ]
                ]
            ] ) ?>][0];

            /**
             * Fetch assigned groups
             */
            window.get_magic = () => {
                jQuery.ajax({
                    type: "GET",
                    data: {
                        action: 'get',
                        parts: jsObject.parts,
                        lang: jsObject.lang,
                    },
                    contentType: "application/json; charset=utf-8",
                    dataType: "json",
                    url: jsObject.root + jsObject.parts.root + '/v1/' + jsObject.parts.type,
                    beforeSend: function (xhr) {
                        xhr.setRequestHeader('X-WP-Nonce', jsObject.nonce);
                        xhr.setRequestHeader('Cache-Control', 'no-store');
                    }
                })
                    .done(function (data) {
                        window.load_magic(data)
                    })
                    .fail(function (e) {
                        console.log(e)
                        jQuery('#error').html(e)
                    })
            };

            /**
             * Display returned list of assigned groups
             */
            window.load_magic = (data) => {
                let table = jQuery('.api-content-table');
                let total = jQuery('#total');

                // Remove any previous entries
                table.find('tbody').empty()

                // Set total hits count
                total.html(data['total'] ? data['total'] : '0');

                // Iterate over returned posts
                if (data['posts']) {
                    data['posts'].forEach(v => {

                        let html = window.format_post_row(v);

                        table.find('tbody').append(html);

                    });
                }
            };

            /**
             * Fetch requested group details
             */
            window.get_post = (post_id) => {
                let comment_count = 2;

                jQuery('.form-content-table').fadeOut('fast', function () {

                    // Dispatch request call
                    jQuery.ajax({
                        type: "GET",
                        data: {
                            action: 'get',
                            parts: jsObject.parts,
                            lang: jsObject.lang,
                            sys_type: jsObject.sys_type,
                            post_id: post_id,
                            comment_count: comment_count,
                            ts: moment().unix() // Alter url shape, so as to force cache refresh!
                        },
                        contentType: "application/json; charset=utf-8",
                        dataType: "json",
                        url: jsObject.root + jsObject.parts.root + '/v1/' + jsObject.parts.type + '/post',
                        beforeSend: function (xhr) {
                            xhr.setRequestHeader('X-WP-Nonce', jsObject.nonce);
                            xhr.setRequestHeader('Cache-Control', 'no-store');
                        }

                    }).done(function (data) {

                        // Was our post fetch request successful...?
                        if (data['success'] && data['form_html']) {
                            if ( data['post'] ) {
                                jsObject.post = data['post'];
                            }

                            // Inject form HTML from response
                            jQuery('#form-content').replaceWith(data['form_html']);

                            // Display submit button
                            jQuery('#content_submit_but').fadeIn('fast');

                            // Display updated post fields
                            jQuery('.form-content-table').fadeIn('fast', function () {
                                window.activate_field_controls();
                            });

                            // Format comment mentions.
                            let comments = jQuery('.dt-comment-content');
                            if (comments) {
                                jQuery.each(comments, function (idx, comment) {
                                    let formatted_comment = window.SHAREDFUNCTIONS.formatComment(window.lodash.escape(jQuery(comment).html()));
                                    jQuery(comment).html(formatted_comment);
                                });
                            }

                        } else {
                            // TODO: Error Msg...!
                        }

                    }).fail(function (e) {
                        console.log(e);
                        jQuery('#error').html(e);
                    });
                });
            };

            /**
             * Determine if field has been enabled
             */
            window.is_field_enabled = (field_id) => {

                // Enabled by default
                let enabled = true;

                // Iterate over type field settings
                if (jsObject.link_obj_id['type_fields']) {
                    jsObject.link_obj_id['type_fields'].forEach(field => {

                        // Is matched field enabled...?
                        if (String(field['id']) === String(field_id)) {
                            enabled = field['enabled'];
                        }
                    });
                }

                return enabled;
            }

            /**
             * Handle fetch request for group details
             */
            window.get_assigned_post_details = (post_id, post_name) => {
                let name = jQuery('#post_name');

                // Update group name
                name.text(post_name);

                // Fetch requested group details
                window.get_post(post_id);
            };

            /**
             * Activate various field controls.
             */
            window.activate_field_controls = () => {
                jQuery('.form-content-table > tbody > tr').each(function (idx, tr) {

                    let field_id = jQuery(tr).find('.form_content_table_field_id').val();
                    let field_type = jQuery(tr).find('.form_content_table_field_type').val();
                    let field_meta = jQuery(tr).find('.form_content_table_field_meta');

                    switch (field_type) {
                        case 'communication_channel':

                            /**
                             * Add
                             */

                            jQuery(tr).find('button.add-button').on('click', evt => {
                                let field = jQuery(evt.currentTarget).data('list-class');
                                let list = jQuery(tr).find(`#edit-${field}`);

                                list.append(`
                                    <div class="input-group">
                                        <input type="text" data-field="${window.lodash.escape(field)}" class="dt-communication-channel input-group-field" dir="auto" />
                                        <div class="input-group-button">
                                            <button class="button alert input-height delete-button-style channel-delete-button delete-button new-${window.lodash.escape(field)}" data-key="new" data-field="${window.lodash.escape(field)}">&times;</button>
                                        </div>
                                    </div>`);
                            });

                            /**
                             * Remove
                             */

                            jQuery(document).on('click', '.channel-delete-button', evt => {
                                let field = jQuery(evt.currentTarget).data('field');
                                let key = jQuery(evt.currentTarget).data('key');

                                // If needed, keep a record of key for future api removal.
                                if (key !== 'new') {
                                    let deleted_keys = (field_meta.val()) ? JSON.parse(field_meta.val()) : [];
                                    deleted_keys.push(key);
                                    field_meta.val(JSON.stringify(deleted_keys));
                                }

                                // Final removal of input group
                                jQuery(evt.currentTarget).parent().parent().remove();
                            });

                            break;

                        case 'location_meta':

                            /**
                             * Load
                             */

                            jQuery(tr).find('#mapbox-wrapper').empty().append(`
                                <div id="location-grid-meta-results"></div>
                                <div class="reveal" id="mapping-modal" data-v-offset="0" data-reveal>
                                  <div id="mapping-modal-contents"></div>
                                  <button class="close-button" data-close aria-label="Close modal" type="button">
                                    <span aria-hidden="true">&times;</span>
                                  </button>
                                </div>
                            `);

                            // Display previously saved locations
                            let lgm_results = jQuery(tr).find('#location-grid-meta-results');
                            if (jsObject['post']['location_grid_meta'] !== undefined && jsObject['post']['location_grid_meta'].length !== 0) {
                                jQuery.each(jsObject['post']['location_grid_meta'], function (i, v) {
                                    if (v.grid_meta_id) {
                                        lgm_results.append(`<div class="input-group">
                                            <input type="text" class="active-location input-group-field" id="location-${window.lodash.escape(v.grid_meta_id)}" dir="auto" value="${window.lodash.escape(v.label)}" readonly />
                                            <div class="input-group-button">
                                              <button type="button" class="button success delete-button-style open-mapping-grid-modal" title="${window.lodash.escape(jsObject['mapbox']['translations']['open_modal'])}" data-id="${window.lodash.escape(v.grid_meta_id)}"><i class="fi-map"></i></button>
                                              <button type="button" class="button alert delete-button-style delete-button mapbox-delete-button" title="${window.lodash.escape(jsObject['mapbox']['translations']['delete_location'])}" data-id="${window.lodash.escape(v.grid_meta_id)}">&times;</button>
                                            </div>
                                          </div>`);
                                    } else {
                                        lgm_results.append(`<div class="input-group">
                                            <input type="text" class="dt-communication-channel input-group-field" id="${window.lodash.escape(v.key)}" value="${window.lodash.escape(v.label)}" dir="auto" data-field="contact_address" />
                                            <div class="input-group-button">
                                              <button type="button" class="button success delete-button-style open-mapping-address-modal"
                                                  title="${window.lodash.escape(jsObject['mapbox']['translation']['open_modal'])}"
                                                  data-id="${window.lodash.escape(v.key)}"
                                                  data-field="contact_address"
                                                  data-key="${window.lodash.escape(v.key)}">
                                                  <i class="fi-pencil"></i>
                                              </button>
                                              <button type="button" class="button alert input-height delete-button-style channel-delete-button delete-button" title="${window.lodash.escape(jsObject['mapbox']['translations']['delete_location'])}" data-id="${window.lodash.escape(v.key)}" data-field="contact_address" data-key="${window.lodash.escape(v.key)}">&times;</button>
                                            </div>
                                          </div>`);
                                    }
                                })
                            }

                            /**
                             * Add
                             */

                            jQuery(tr).find('#new-mapbox-search').on('click', evt => {

                                // Display search field with autosubmit disabled!
                                if (jQuery(tr).find('#mapbox-autocomplete').length === 0) {
                                    jQuery(tr).find('#mapbox-wrapper').prepend(`
                                    <div id="mapbox-autocomplete" class="mapbox-autocomplete input-group" data-autosubmit="false">
                                        <input id="mapbox-search" type="text" name="mapbox_search" placeholder="${window.lodash.escape(jsObject['mapbox']['translations']['search_location'])}" autocomplete="off" dir="auto" />
                                        <div class="input-group-button">
                                            <button id="mapbox-spinner-button" class="button hollow" style="display:none;"><span class="loading-spinner active"></span></button>
                                            <button id="mapbox-clear-autocomplete" class="button alert input-height delete-button-style mapbox-delete-button" type="button" title="${window.lodash.escape(jsObject['mapbox']['translations']['delete_location'])}" >&times;</button>
                                        </div>
                                        <div id="mapbox-autocomplete-list" class="mapbox-autocomplete-items"></div>
                                    </div>`);
                                }

                                // Switch over to standard workflow, with autosubmit disabled!
                                write_input_widget();
                            });

                            // Hide new button and default to single entry
                            jQuery(tr).find('#new-mapbox-search').hide();
                            jQuery(tr).find('#new-mapbox-search').trigger('click');

                            /**
                             * Remove
                             */

                            jQuery(document).on('click', '.mapbox-delete-button', evt => {
                                let id = jQuery(evt.currentTarget).data('id');

                                // If needed, keep a record of key for future api removal.
                                if (id !== undefined) {
                                    let deleted_ids = (field_meta.val()) ? JSON.parse(field_meta.val()) : [];
                                    deleted_ids.push(id);
                                    field_meta.val(JSON.stringify(deleted_ids));

                                    // Final removal of input group
                                    jQuery(evt.currentTarget).parent().parent().remove();

                                } else {

                                    // Remove global selected location
                                    window.selected_location_grid_meta = null;
                                }
                            });

                            /**
                             * Open Modal
                             */

                            jQuery(tr).find('.open-mapping-grid-modal').on('click', evt => {
                                let grid_meta_id = jQuery(evt.currentTarget).data('id');
                                let post_location_grid_meta = jsObject['post']['location_grid_meta'];

                                if (post_location_grid_meta !== undefined && post_location_grid_meta.length !== 0) {
                                    jQuery.each(post_location_grid_meta, function (i, v) {
                                        if (String(grid_meta_id) === String(v.grid_meta_id)) {
                                            return load_modal(v.lng, v.lat, v.level, v.label, v.grid_id);
                                        }
                                    });
                                }
                            });

                            break;
                    }
                });

            };

            /**
             * Adjust visuals, based on incoming sys_type
             */
            let assigned_posts_div = jQuery('#assigned_posts_div');
            switch (jsObject.sys_type) {
                case 'post':
                    // Bypass posts list and directly fetch requested post details
                    assigned_posts_div.fadeOut('fast');
                    window.get_post(jsObject.parts.post_id);
                    break;
                default: // wp_user
                    // Fetch assigned groups for incoming user
                    assigned_posts_div.fadeIn('fast');
                    window.get_magic();
                    break;
            }

            jQuery('#add_new').on('click', function () {
                jQuery('#post_name').html('');
                window.get_post(0);
            });

            /**
             * Submit group details
             */
            jQuery('#content_submit_but').on("click", function () {
                const alert_notice = jQuery('#alert_notice');
                const spinner = jQuery('.update-loading-spinner');
                const submit_but = jQuery('#content_submit_but');
                let id = jQuery('#post_id').val();
                let post_type = jQuery('#post_type').val();

                alert_notice.fadeOut('fast');

                // Reset error message field
                let error = jQuery('#error');
                error.html('');

                // Sanity check content prior to submission
                if (!id || String(id).trim().length === 0) {
                    error.html('Invalid post id detected!');

                } else {

                    // Build payload accordingly, based on enabled states
                    let payload = {
                        action: 'get',
                        parts: jsObject.parts,
                        sys_type: jsObject.sys_type,
                        post_id: id,
                        post_type: post_type,
                        fields: [],
                    }

                    // Iterate over form fields, capturing values accordingly.
                    jQuery('.form-content-table > tbody > tr').each(function (idx, tr) {

                        let field_id = jQuery(tr).find('.form_content_table_field_id').val();
                        let field_type = jQuery(tr).find('.form_content_table_field_type').val();
                        let field_meta = jQuery(tr).find('.form_content_table_field_meta');

                        let selector = '#' + field_id;
                        switch (field_type) {

                            case 'number':
                            case 'textarea':
                            case 'text':
                            case 'key_select':
                            case 'date':
                            case 'multi_select':
                            case 'tags':
                            case 'location':
                            case 'boolean':
                                payload['fields'].push({
                                    id: field_id,
                                    type: field_type,
                                    value: document.querySelector(selector).value,
                                });
                                break;

                            case 'communication_channel':
                                let values = [];
                                jQuery(tr).find('.input-group').each(function () {
                                    values.push({
                                        'key': jQuery(this).find('button').data('key'),
                                        'value': jQuery(this).find('input').val()
                                    });
                                });
                                payload['fields'].push({
                                    id: field_id,
                                    type: field_type,
                                    value: values,
                                    deleted: field_meta.val() ? JSON.parse(field_meta.val()) : []
                                });
                                break;

                            case 'connection':
                                payload['fields'].push({
                                    id: field_id,
                                    type: field_type,
                                    post_type: document.querySelector(selector).dataset.posttype,
                                    value: document.querySelector(selector).value,
                                });
                                break;

                            case 'location_meta':
                                payload['fields'].push({
                                    id: field_id,
                                    type: field_type,
                                    value: (window.selected_location_grid_meta !== undefined) ? window.selected_location_grid_meta : '',
                                    deletions: field_meta.val() ? JSON.parse(field_meta.val()) : []
                                });
                                break;

                            default:
                                break;
                        }
                    });

                    // Disable submission button during this process.
                    submit_but.prop('disabled', true);

                    // Final sanity check of submitted payload fields.
                    let validated = null;
                    if (typeof window.ml_utility_submit_field_validation_function === "function") {
                        validated = window.ml_utility_submit_field_validation_function(jsObject.field_settings, payload['fields'], {
                                'id': 'id',
                                'type': 'type',
                                'value': 'value'
                            },
                            jsObject.translations.validation);
                    }
                    if (validated && !validated['success']) {
                        alert_notice.find('#alert_notice_content').text(validated['message']);
                        alert_notice.fadeIn('slow', function () {
                            spinner.removeClass('active');
                            submit_but.prop('disabled', false);
                            document.documentElement.scrollTop = 0;
                        });
                    } else {
                        spinner.addClass('active');

                        // Submit data for post update
                        jQuery.ajax({
                            type: "POST",
                            data: JSON.stringify(payload),
                            contentType: "application/json; charset=utf-8",
                            dataType: "json",
                            url: jsObject.root + jsObject.parts.root + '/v1/' + jsObject.parts.type + '/update',
                            beforeSend: function (xhr) {
                                xhr.setRequestHeader('X-WP-Nonce', jsObject.nonce)
                            }

                        }).done(function (data) {
                            alert_notice.find('#alert_notice_content').text(data['success'] ? jsObject.translations.update_success : data['message']);
                            alert_notice.fadeIn('slow', function () {

                                // Reactivate submit button and scroll up to notice.
                                spinner.removeClass('active');
                                submit_but.prop('disabled', false);
                                document.documentElement.scrollTop = 0;

                                // Refresh any identified record ids.
                                if (data?.id > 0) {
                                    window.get_post(data['id']);
                                }
                            });

                        }).fail(function (e) {
                            console.log(e);
                            alert_notice.find('#alert_notice_content').text(e['responseJSON']['message']);
                            alert_notice.fadeIn('slow', function () {
                                spinner.removeClass('active');
                                submit_but.prop('disabled', false);
                                document.documentElement.scrollTop = 0;
                            });
                        });
                    }
                }
            });

            function loadOptions( detail, callback ) {
                jQuery.ajax({
                    type: "GET",
                    data: {
                        action: 'get',
                        parts: jsObject.parts,
                        lang: jsObject.lang,
                        sys_type: jsObject.sys_type,
                        field: detail.field,
                        filter: detail.filter,
                        query: detail.query,
                        link_obj_id: jsObject.link_obj_id['id'],
                        ts: moment().unix() // Alter url shape, so as to force cache refresh!
                    },
                    contentType: "application/json; charset=utf-8",
                    dataType: "json",
                    url: jsObject.root + jsObject.parts.root + '/v1/' + jsObject.parts.type + '/field-options',
                    beforeSend: function (xhr) {
                        xhr.setRequestHeader('X-WP-Nonce', jsObject.nonce);
                        xhr.setRequestHeader('Cache-Control', 'no-store');
                    }

                }).done(function (data) {
                    callback(data);
                }).fail(function (evt) {
                    detail.onError(evt);
                    console.log(evt);
                    jQuery('#error').html(evt);
                });
            }
            jQuery(document).on('load', 'dt-connection', function (e) {
                function done(data) {
                    // Was our post fetch request successful...?
                    if (data['success'] && data['options']) {
                        e.detail.onSuccess(data.options.posts.map(function (post) {
                            return {
                                id: post.ID.toString(),
                                label: post.name,
                                status: post.status,
                            };
                        }));
                    } else {
                        // TODO: Error Msg...!
                        e.detail.onError();
                    }
                }
                loadOptions(e.detail, done);
            });
            jQuery(document).on('load', 'dt-tags', function (e) {
                function done(data) {
                    // Was our post fetch request successful...?
                    if (data['success'] && data['options']) {
                        e.detail.onSuccess(data.options.map(function (tag) {
                            return {
                                id: tag,
                                label: tag,
                            };
                        }));
                    } else {
                        // TODO: Error Msg...!
                        e.detail.onError();
                    }
                }
                loadOptions(e.detail, done);
            });
            jQuery(document).on('load', 'dt-location', function (e) {
                function done(data) {
                    // Was our post fetch request successful...?
                    if (data['success'] && data['options']) {
                        e.detail.onSuccess(data.options.location_grid.map(function (location) {
                            return {
                                id: location.grid_id,
                                label: location.label,
                            };
                        }));
                    } else {
                        // TODO: Error Msg...!
                        e.detail.onError();
                    }
                }
                loadOptions(e.detail, done);
            });
        </script>
        <?php
        return true;
    }

    public function body() {
        // Revert back to dt translations
        $this->hard_switch_to_default_dt_text_domain();
        $link_obj = Disciple_Tools_Bulk_Magic_Link_Sender_API::fetch_option_link_obj( $this->fetch_incoming_link_param( 'id' ) );

        $display_logo = isset( $link_obj ) && property_exists( $link_obj, 'type_config' ) && property_exists( $link_obj->type_config, 'display_logo' ) && $link_obj->type_config->display_logo;
        $logo_url = get_template_directory_uri() . '/dt-assets/images/disciple-tools-logo-white.png';
        $custom_logo_url = get_option( 'custom_logo_url' );
        if ( !empty( $custom_logo_url ) ) {
            $logo_url = $custom_logo_url;
        }
        ?>
        <div id="custom-style"></div>
        <div id="wrapper">
            <header>
                <?php if ( $display_logo ): ?>
                    <img src="<?php echo esc_attr( $logo_url ) ?>" class="logo" />
                <?php endif; ?>
                <h2 id="title"><b><?php esc_html_e( 'Updates Needed', 'disciple_tools' ) ?></b></h2>
            </header>
            <hr>
            <div id="content">
                <div id="alert_notice" style="display: none; border-style: solid; border-width: 2px; border-color: var(--dt-checkmark-color); background-color: rgba(142,195,81,0.2); border-radius: 5px; padding: 2em; margin: 1em 0">
                    <div style="display: flex; grid-gap: 1em">
                        <div style="display: flex; align-items: center">
                            <img style="width: 2em; filter: invert(52%) sepia(77%) saturate(383%) hue-rotate(73deg) brightness(98%) contrast(83%);"
                                 src="<?php echo esc_url( plugin_dir_url( __FILE__ ) . 'exclamation-circle.svg' ); ?>" alt="Exclamation Circle"/>
                        </div>
                        <div id="alert_notice_content" style="display: flex; align-items: center"></div>
                    </div>
                </div>
                <div id="assigned_posts_div" style="display: none;">
                    <h3><?php echo esc_html( $this->sub_post_type_display ) ?> [ <span id="total">0</span> ]</h3>
                    <?php do_action( 'dt_magic_link_sender_after_heading', [ 'type' => $this->type ] ) ?>
                    <hr>
                    <div class="grid-x api-content-div-style" id="api-content">
                        <table class="api-content-table">
                            <tbody>
                            </tbody>
                        </table>
                    </div>
                    <br>

                    <?php if ( ( isset( $link_obj ) && property_exists( $link_obj, 'type_config' ) && property_exists( $link_obj->type_config, 'supports_create' ) && $link_obj->type_config->supports_create ) || ( ! property_exists( $link_obj, 'type_config' ) ) ): ?>
                        <button id="add_new" class="button select-button">
                            <?php esc_html_e( 'Add New', 'disciple_tools' ) ?>
                        </button>
                        <br><br>
                    <?php endif; ?>
                </div>

                <h3><span id="post_name"></span>
                </h3>
                <hr>
                <div class="grid-x" id="form-content">
                    <input id="post_id" type="hidden"/>
                    <?php
                    $field_settings = DT_Posts::get_post_field_settings( $this->sub_post_type, false );
                    ?>
                    <table style="display: none;" class="form-content-table">
                        <tbody>
                        <tr id="form_content_name_tr">
                            <td style="vertical-align: top;">
                                <b><?php echo esc_attr( $field_settings['name']['name'] ); ?></b></td>
                            <td id="form_content_name_td"></td>
                        </tr>
                        <tr id="form_content_comments_tr">
                            <td style="vertical-align: top;">
                                <b><?php esc_html_e( 'Comments', 'disciple_tools' ) ?></b>
                            </td>
                            <td id="form_content_comments_td"></td>
                        </tr>
                        </tbody>
                    </table>
                </div>
                <br>

                <!-- ERROR MESSAGES -->
                <span id="error" style="color: red;"></span>
                <br>
                <br>

                <!-- SUBMIT UPDATES -->
                <button id="content_submit_but" style="display: none; min-width: 100%;" class="button select-button">
                    <?php esc_html_e( 'Submit Update', 'disciple_tools' ) ?>
                    <span class="update-loading-spinner loading-spinner" style="height: 17px; width: 17px; vertical-align: text-bottom;"></span>
                </button>
            </div>
        </div>
        <?php
    }

    public function render_icon_slot( $field ) {
        if ( isset( $field['font-icon'] ) && !empty( $field['font-icon'] ) ): ?>
            <span slot="icon-start">
                <i class="dt-icon ' . esc_html( $field['font-icon'] ) . '"></i>
            </span>
        <?php endif;
    }

    private function assoc_to_array( $options ) {
        $keys = array_keys( $options );
        return array_map(function ( $key ) use ( $options ) {
            $options[$key]['id'] = $key;
            return $options[$key];
        }, $keys);
    }
    /**
     * Copied from theme to replace web component rendering. Can be removed if/when web-components are fully adopted in the theme.
     * @param string $field_key
     * @param array $fields
     * @param mixed $post
     * @param bool $show_extra_controls
     * @param bool $show_hidden
     * @param string $field_id_prefix
     */
    public function render_field_as_web_component( $field_key, $fields, $post, $show_extra_controls = false, $show_hidden = false, $field_id_prefix = '' ) {
        $disabled = 'disabled';
        if ( isset( $post['post_type'] ) && isset( $post['ID'] ) && $post['ID'] !== 0 ) {
            $can_update = DT_Posts::can_update( $post['post_type'], $post['ID'] );
        } else {
            $can_update = true;
        }
        if ( $can_update || ( isset( $post['assigned_to']['id'] ) && $post['assigned_to']['id'] == get_current_user_id() ) ) {
            $disabled = '';
        }
        $required_tag = ( isset( $fields[$field_key]['required'] ) && $fields[$field_key]['required'] === true ) ? 'required' : '';
        $field_type = isset( $fields[$field_key]['type'] ) ? $fields[$field_key]['type'] : null;
        $is_private = isset( $fields[$field_key]['private'] ) && $fields[$field_key]['private'] === true;
        $display_field_id = $field_key;
        if ( !empty( $field_id_prefix ) ) {
            $display_field_id = $field_id_prefix . $field_key;
        }
        if ( isset( $fields[$field_key]['type'] ) && empty( $fields[$field_key]['hidden'] ) ) {
            $allowed_types = apply_filters( 'dt_render_field_for_display_allowed_types', [ 'key_select', 'multi_select', 'date', 'datetime', 'text', 'textarea', 'number', 'connection', 'location', 'location_meta', 'communication_channel', 'tags', 'user_select' ] );
            if ( !in_array( $field_type, $allowed_types ) ){
                return;
            }
            if ( !dt_field_enabled_for_record_type( $fields[$field_key], $post ) ){
                return;
            }


            ?>
            <?php
            $icon = null;
            if ( isset( $fields[$field_key]['icon'] ) && !empty( $fields[$field_key]['icon'] ) ) {
                $icon = 'icon="' . esc_attr( $fields[$field_key]['icon'] ) . '"';
            }

            $shared_attributes = '
                  id="' . esc_attr( $display_field_id ) . '"
                  name="' . esc_attr( $field_key ) .'"
                  label="' . esc_attr( $fields[$field_key]['name'] ) . '"
                  ' . $icon . '
                  ' . esc_html( $required_tag ) . '
                  ' . esc_html( $disabled ) . '
                  ' . ( $is_private ? 'private privateLabel=' . esc_attr( _x( "Private Field: Only I can see it\'s content", 'disciple_tools' ) ) : null ) . '
            ';
            if ( $field_type === 'key_select' ) :
                ?>
                <dt-single-select class="select-field"
                                  <?php echo wp_kses_post( $shared_attributes ) ?>
                                  value="<?php echo esc_attr( key_exists( $field_key, $post ) ? $post[$field_key]['key'] : null ) ?>"
                                  options="<?php echo esc_attr( json_encode( $this->assoc_to_array( $fields[$field_key]['default'] ) ) ) ?>"
                              >
                    <?php $this->render_icon_slot( $fields[$field_key] ) ?>
                </dt-single-select>

            <?php elseif ( $field_type === 'tags' ) : ?>
                <?php $value = array_map(function ( $value ) {
                    return [
                        'id' => $value,
                        'label' => $value,
                    ];
                }, $post[$field_key] ?? []);
                ?>
                <dt-tags
                    <?php echo wp_kses_post( $shared_attributes ) ?>
                    value="<?php echo esc_attr( json_encode( $value ) ) ?>"
                    placeholder="<?php echo esc_html( sprintf( _x( 'Search %s', "Search 'something'", 'disciple_tools' ), $fields[$field_key]['name'] ) )?>"
                    allowAdd
                >
                    <?php $this->render_icon_slot( $fields[$field_key] ) ?>
                </dt-tags>

            <?php elseif ( $field_type === 'multi_select' ) : ?>
                <?php $options = array_map(function ( $key, $value ) {
                    return [
                        'id' => $key,
                        'label' => $value['label'],
                    ];
                }, array_keys( $fields[$field_key]['default'] ), $fields[$field_key]['default']);
                $value = isset( $post[$field_key] ) ? $post[$field_key] : [];
                ?>
                <dt-multi-select
                    <?php echo wp_kses_post( $shared_attributes ) ?>
                    value="<?php echo esc_attr( json_encode( $value ) ) ?>"
                    options="<?php echo esc_attr( json_encode( $options ) ) ?>"
                    placeholder="<?php echo esc_attr( sprintf( _x( 'Search %s', "Search 'something'", 'disciple_tools' ), $fields[$field_key]['name'] ) )?>"
                    display="<?php echo esc_attr( isset( $fields[$field_key]['display'] ) ? $fields[$field_key]['display'] : 'typeahead' ) ?>"
                >
                    <?php $this->render_icon_slot( $fields[$field_key] ) ?>
                </dt-multi-select>

            <?php elseif ( $field_type === 'text' ) :?>
                <dt-text
                    <?php echo wp_kses_post( $shared_attributes ) ?>
                    value="<?php echo esc_html( $post[$field_key] ?? '' ) ?>"
                >
                    <?php $this->render_icon_slot( $fields[$field_key] ) ?>
                </dt-text>
            <?php elseif ( $field_type === 'textarea' ) :?>
                <dt-textarea
                    <?php echo wp_kses_post( $shared_attributes ) ?>
                    value="<?php echo esc_html( $post[$field_key] ?? '' ) ?>"
                >
                    <?php $this->render_icon_slot( $fields[$field_key] ) ?>
                </dt-textarea>
            <?php elseif ( $field_type === 'number' ) :?>
                <dt-number
                    <?php echo wp_kses_post( $shared_attributes ) ?>
                    value="<?php echo esc_html( $post[$field_key] ?? '' ) ?>" <?php echo esc_html( $disabled ); ?>
                    <?php echo isset( $fields[$field_key]['min_option'] ) && is_numeric( $fields[$field_key]['min_option'] ) ? 'min="' . esc_html( $fields[$field_key]['min_option'] ?? '' ) . '"' : '' ?>
                    <?php echo isset( $fields[$field_key]['max_option'] ) && is_numeric( $fields[$field_key]['max_option'] ) ? 'max="' . esc_html( $fields[$field_key]['max_option'] ?? '' ) . '"' : '' ?>
                >
                    <?php $this->render_icon_slot( $fields[$field_key] ) ?>
                </dt-number>
            <?php elseif ( $field_type === 'date' ) :?>
                <dt-date
                    <?php echo wp_kses_post( $shared_attributes ) ?>
                    timestamp="<?php echo esc_html( $post[$field_key]['timestamp'] ?? '' ) ?>"
                >
                    <?php $this->render_icon_slot( $fields[$field_key] ) ?>
                </dt-date>

            <?php elseif ( $field_type === 'connection' ) :?>
                <?php $value = array_map(function ( $value ) {
                    return [
                        'id' => $value['ID'],
                        'label' => $value['post_title'],
                        'link' => $value['permalink'],
                        'status' => $value['status'],
                    ];
                }, $post[$field_key] ?? []);
                ?>
                <dt-connection
                    <?php echo wp_kses_post( $shared_attributes ) ?>
                    value="<?php echo esc_attr( json_encode( $value ) ) ?>"
                    data-posttype="<?php echo esc_attr( $fields[$field_key]['post_type'] ) ?>"
                    allowAdd
                >
                    <?php $this->render_icon_slot( $fields[$field_key] ) ?>
                </dt-connection>

            <?php elseif ( $field_type === 'location' ) :?>
                <?php $value = array_map(function ( $value ) {
                    return [
                        'id' => strval( $value['id'] ),
                        'label' => $value['label'],
                    ];
                }, $post[$field_key] ?? []);
                $filters = [
                [
                    'id' => 'focus',
                    'label' => __( 'Regions of Focus', 'disciple_tools' ),
                ],
                [
                    'id' => 'all',
                    'label' => __( 'All Locations', 'disciple_tools' )
                ]
                ];
                ?>
                <dt-location
                    <?php echo wp_kses_post( $shared_attributes ) ?>
                    value="<?php echo esc_attr( json_encode( $value ) ) ?>"
                    filters="<?php echo esc_attr( json_encode( $filters ) ) ?>"
                    placeholder="<?php echo esc_html( sprintf( _x( 'Search %s', "Search 'something'", 'disciple_tools' ), $fields[$field_key]['name'] ) )?>"
                >
                    <?php $this->render_icon_slot( $fields[$field_key] ) ?>
                </dt-location>

            <?php endif;
        }
    }

    public function post_form( $post, $fields, $post_settings, $connections_enabled ) {

        $post_tiles = DT_Posts::get_post_tiles( $this->sub_post_type );
        $this->post_field_settings = $post_settings['fields'];

        $wc_types = [ 'key_select', 'tags', 'multi_select', 'text', 'textarea', 'number', 'date', 'connection', 'location' ];
        if ( !empty( $fields ) && !empty( $this->post_field_settings ) ) {
            // Sort fields based on tile settings
            foreach ( $fields as &$field ) {
                $priority = 999;
                if ( !empty( $post_tiles ) && key_exists( $field['id'], $this->post_field_settings ) ) {
                    $field_setting = $this->post_field_settings[$field['id']];
                    if ( !empty( $field_setting['tile'] ) && key_exists( $field_setting['tile'], $post_tiles ) ) {
                        $tile = $post_tiles[$field_setting['tile']];
                        if ( !empty( $tile ) && isset( $tile['tile_priority'] ) && isset( $tile['order'] ) ) {
                            $field_order = array_search( $field['id'], $tile['order'] );
                            $priority = ( $tile['tile_priority'] * 10 ) + $field_order;
                        }
                    }
                }
                $field['priority'] = $priority;
            }
            unset( $field ); // https://stackoverflow.com/questions/7158741/why-php-iteration-by-reference-returns-a-duplicate-last-record

            usort( $fields, function( $a, $b ) {
                return $a['priority'] - $b['priority'];
            });
        }
        ?>
        <div class="grid-x" id="form-content">
            <input id="post_id" type="hidden"
                   value="<?php echo esc_html( ! empty( $post ) ? $post['ID'] : '' ); ?>"/>
            <input id="post_type" type="hidden"
                   value="<?php echo esc_html( ! empty( $post ) ? $post['post_type'] : '' ); ?>"/>
            <?php
            // Revert back to dt translations
            $this->hard_switch_to_default_dt_text_domain();
            ?>
            <table style="<?php echo( ! empty( $post ) ? '' : 'display: none;' ) ?>" class="form-content-table">
                <tbody>
                <?php

                /**
                 * If a valid post is present, then display fields accordingly,
                 * based on hidden flags!
                 */

                $this->post_field_settings = DT_Posts::get_post_field_settings( $post['post_type'], false );
                if ( ! empty( $post ) && ! empty( $this->post_field_settings ) && ! empty( $fields ) ) {

                    $excluded_fields = [ 'comments' ];
                    $show_comments = false;

                    // Display selected fields
                    foreach ( $fields as $field ) {
                        // Skip this field if it is a connection field but connection fields are disabled
                        if ( $field['type'] === 'connection' && !$connections_enabled ) {
                            continue;
                        }

                        $show_comments = $show_comments || ( $field['id'] === 'comments' && $field['enabled'] );
                        if ( $field['enabled'] && !in_array( $field['id'], $excluded_fields ) ) {

                            $post_field = $this->post_field_settings[ $field['id'] ];
                            $post_field_type = $post_field['type'];

                            // Generate hidden values to assist downstream processing
                            $hidden_values_html = '<input class="form_content_table_field_id" type="hidden" value="' . esc_attr( $field['id'] ) . '">';
                            $hidden_values_html .= '<input class="form_content_table_field_type" type="hidden" value="' . esc_attr( $post_field_type ) . '">';
                            $hidden_values_html .= '<input class="form_content_table_field_meta" type="hidden" value="">';

                            // Capture rendered field html
                            ob_start();
                            if ( in_array( $post_field_type, $wc_types ) ) {
                                $this->render_field_as_web_component( $field['id'], $this->post_field_settings, $post, true );
                            } else {
                                render_field_for_display( $field['id'], $this->post_field_settings, $post, true );
                            }
                            $rendered_field_html = ob_get_clean();


                            // Only display if valid html content has been generated
                            if ( ! empty( $rendered_field_html ) ) {
                                ?>
                                <tr>
                                    <?php
                                    // phpcs:disable
                                    echo $hidden_values_html;
                                    // phpcs:enable
                                    ?>
                                    <td>
                                        <?php
                                        // phpcs:disable
                                        echo $rendered_field_html;
                                        // phpcs:enable
                                        ?>
                                    </td>
                                </tr>
                                <?php
                            }
                        }
                    }

                    // If requested, display recent comments
                    if ( $show_comments && !empty( $post['ID'] ) ) {
                        ?>
                        <tr>
                            <input class="form_content_table_field_id" type="hidden" value="comments">
                            <input class="form_content_table_field_type" type="hidden" value="textarea">
                            <input class="form_content_table_field_meta" type="hidden" value="">
                            <td>
                                <div class="section-subheader"><?php esc_html_e( 'Comments', 'disciple_tools' ) ?></div>
                                <textarea id="comments"></textarea>
                            </td>
                        </tr>
                        <?php
                        $recent_comments = DT_Posts::get_post_comments( $post['post_type'], $post['ID'], false, 'all', [ 'number' => 2 ] );
                        foreach ( $recent_comments['comments'] ?? [] as $comment ) {
                            ?>
                            <tr class="dt-comment-tr">
                                <td>
                                    <div class="section-subheader dt-comment-subheader">
                                        <?php echo esc_html( $comment['comment_author'] . ' @ ' . $comment['comment_date'] ); ?>
                                    </div>
                                    <span class="dt-comment-content"><?php echo esc_html( $comment['comment_content'] ); ?></span>
                                </td>
                            </tr>
                            <?php
                        }
                    }
                }
                ?>
                </tbody>
            </table>
        </div>
        <?php
    }

    /**
     * Register REST Endpoints
     * @link https://github.com/DiscipleTools/disciple-tools-theme/wiki/Site-to-Site-Link for outside of wordpress authentication
     */
    public function add_endpoints() {
        $namespace = $this->root . '/v1';
        register_rest_route(
            $namespace, '/' . $this->type, [
                [
                    'methods'             => 'GET',
                    'callback'            => [ $this, 'endpoint_get' ],
                    'permission_callback' => function ( WP_REST_Request $request ) {
                        $magic = new DT_Magic_URL( $this->root );

                        return $magic->verify_rest_endpoint_permissions_on_post( $request );
                    },
                ],
            ]
        );
        register_rest_route(
            $namespace, '/' . $this->type . '/post', [
                [
                    'methods'             => 'GET',
                    'callback'            => [ $this, 'get_post' ],
                    'permission_callback' => function ( WP_REST_Request $request ) {
                        $magic = new DT_Magic_URL( $this->root );

                        /**
                         * Adjust global values accordingly, so as to accommodate both wp_user
                         * and post requests.
                         */
                        $this->adjust_global_values_by_incoming_sys_type( $request->get_params()['sys_type'] );

                        return $magic->verify_rest_endpoint_permissions_on_post( $request );
                    },
                ],
            ]
        );
        register_rest_route(
            $namespace, '/' . $this->type . '/update', [
                [
                    'methods'             => 'POST',
                    'callback'            => [ $this, 'update_record' ],
                    'permission_callback' => function ( WP_REST_Request $request ) {
                        $magic = new DT_Magic_URL( $this->root );

                        /**
                         * Adjust global values accordingly, so as to accommodate both wp_user
                         * and post requests.
                         */
                        $this->adjust_global_values_by_incoming_sys_type( $request->get_params()['sys_type'] );

                        return $magic->verify_rest_endpoint_permissions_on_post( $request );
                    },
                ],
            ]
        );
        register_rest_route(
            $namespace, '/' . $this->type . '/field-options', [
                [
                    'methods'             => 'GET',
                    'callback'            => [ $this, 'get_field_options' ],
                    'permission_callback' => function ( WP_REST_Request $request ) {
                        $magic = new DT_Magic_URL( $this->root );

                        /**
                         * Adjust global values accordingly, so as to accommodate both wp_user
                         * and post requests.
                         */
                        $this->adjust_global_values_by_incoming_sys_type( $request->get_params()['sys_type'] );

                        return $magic->verify_rest_endpoint_permissions_on_post( $request );
                    },
                ],
            ]
        );
    }

    public function endpoint_get( WP_REST_Request $request ) {
        $params = $request->get_params();
        if ( ! isset( $params['parts'], $params['action'] ) ) {
            return new WP_Error( __METHOD__, 'Missing parameters', [ 'status' => 400 ] );
        }

        // Sanitize and fetch user id
        $params  = dt_recursive_sanitize_array( $params );
        $user_id = DT_ML_Helper::verified_link_user_id( $request, $this->root );

        // Fetch all assigned posts
        $data = [];
        if ( ! empty( $user_id ) ) {

            // Update logged-in user state as required
            $original_user = wp_get_current_user();
            wp_set_current_user( $user_id );

            // Fetch all assigned posts
            $posts = DT_Posts::list_posts( $this->sub_post_type, $this->listed_posts_query_options( $params ) );

            $this->determine_language_locale( $params['parts'] );

            // Revert to original user
            if ( ! empty( $original_user ) && isset( $original_user->ID ) ) {
                wp_set_current_user( $original_user->ID );
            }

            // Iterate and return valid posts
            if ( ! empty( $posts ) && isset( $posts['posts'], $posts['total'] ) ) {
                $data['total'] = $posts['total'];
                foreach ( $posts['posts'] ?? [] as $post ) {
                    $post['id'] = $post['ID'];
                    unset( $post['ID'] );
                    $data['posts'][] = (object) $post;
                }
            }
        }

        return $data;
    }

    /**
     * The list query of this app for the current user; it also bounds which records /post and /update may touch.
     */
    private function listed_posts_query_options( $params ): array {
        $options = [
            'limit'  => 1000,
            'fields' => [
                [
                    'assigned_to' => [ 'me' ]
                ],
            ]
        ];

        // deprecated: prefer passing type as an arg
        $options = apply_filters( 'dt_bulk_magic_link_sender_' . $this->type . '_posts_query', $options );
        $options = apply_filters( 'dt_bulk_magic_link_sender_posts_query', $options, [
            'type' => $this->type,
            'params' => $params,
        ] );

        return $options;
    }

    private function is_listed_post( $post_id, $params ): bool {
        $posts = DT_Posts::list_posts( $this->sub_post_type, $this->listed_posts_query_options( $params ) );
        return ! is_wp_error( $posts ) && in_array( (int) $post_id, array_map( 'intval', array_column( $posts['posts'] ?? [], 'ID' ) ), true );
    }

    /**
     * The form fields a request's link shows and whether its connection fields are on: the link object's settings,
     * or the app's default fields for keys without one.
     */
    private function link_form_settings( WP_REST_Request $request, $params ): array {
        // Source type fields accordingly, based on the verified instance_id.
        $type_fields = [];
        $connections_enabled = false;
        $link_obj = DT_ML_Helper::verified_link_obj( $request, $this->root );
        if ( ! empty( $link_obj ) ) {
            $type_fields = ! empty( $link_obj->type_fields ) ? $link_obj->type_fields : [];
            $connections_enabled = isset( $link_obj->type_config->enable_connection_fields ) && $link_obj->type_config->enable_connection_fields;
        }

        // Fetch directly from source, if link_obj instance lookup has failed to produce the goods!
        if ( empty( $type_fields ) ) {
            $connections_enabled = true;
            $magic_link_types = Disciple_Tools_Bulk_Magic_Link_Sender_API::fetch_magic_link_types();
            foreach ( $magic_link_types as $magic_link_type ) {
                if ( isset( $magic_link_type['meta_key'], $params['parts']['meta_key'] ) && ( $magic_link_type['meta_key'] === $params['parts']['meta_key'] ) ) {

                    // Reshape identified type fields.
                    foreach ( $magic_link_type['meta']['fields'] ?? [] as $meta_field ) {
                        if ( isset( $meta_field['id'], $meta_field['field_type'] ) ) {
                            $type_fields[] = [
                                'id' => $meta_field['id'],
                                'type' => $meta_field['field_type'],
                                'label' => $meta_field['label'] ?? '',
                                'enabled' => true
                            ];
                        }
                    }
                }
            }
        }

        $type_fields = json_decode( json_encode( $type_fields ), true );
        $enabled_fields = [];
        foreach ( $type_fields as $type_field ) {
            if ( isset( $type_field['id'] ) && ! empty( $type_field['enabled'] ) && ( ( $type_field['type'] ?? '' ) !== 'connection' || $connections_enabled ) ) {
                $enabled_fields[] = $type_field['id'];
            }
        }

        return [
            'link_obj' => $link_obj,
            'type_fields' => $type_fields,
            'enabled_fields' => $enabled_fields,
            'connections_enabled' => $connections_enabled,
        ];
    }

    public function get_post( WP_REST_Request $request ) {
        $params = $request->get_params();
        if ( ! isset( $params['post_id'], $params['parts'], $params['action'], $params['comment_count'], $params['sys_type'] ) ) {
            return new WP_Error( __METHOD__, 'Missing parameters', [ 'status' => 400 ] );
        }

        // Sanitize and fetch user/post id
        $params = dt_recursive_sanitize_array( $params );

        // Update logged-in user state if required accordingly, based on their sys_type
        if ( ! is_user_logged_in() ) {
            $link_user_id = DT_ML_Helper::verified_link_user_id( $request, $this->root );
            $this->update_user_logged_in_state( $link_user_id ? 'wp_user' : 'post', $link_user_id );
        }

        $this->determine_language_locale( $params['parts'] );

        $form_settings = $this->link_form_settings( $request, $params );
        $type_fields = $form_settings['type_fields'];
        $connections_enabled = $form_settings['connections_enabled'];

        if ( $params['post_id'] > 0 && ! $this->is_listed_post( $params['post_id'], $params ) ) {
            return [ 'success' => false ];
        }

        // Fetch corresponding groups post record
        $response = [];
        if ( $params['post_id'] > 0 ) {
            $post = DT_Posts::get_post( $this->sub_post_type, $params['post_id'], false );
        } else {
            $post = [
                'ID' => 0,
                'post_type' => $this->sub_post_type,
            ];
        }
        if ( ! empty( $post ) && ! is_wp_error( $post ) ) {
            $post_settings = DT_Posts::get_post_settings( $this->sub_post_type );
            $fields = json_decode( json_encode( $type_fields ), true );

            // start output buffer to capture markup output
            ob_start();
            $this->post_form( $post, $fields, $post_settings, $connections_enabled );
            $response['form_html'] = ob_get_clean();

            $response['success']  = true;
            $enabled_fields = $form_settings['enabled_fields'];
            if ( array_intersect( [ 'location_grid', 'location_grid_meta' ], $enabled_fields ) ) {
                $enabled_fields[] = 'location_grid_meta';
            }
            $comment_count = min( max( 0, (int) $params['comment_count'] ), 2 );

            $response['post']     = array_intersect_key( $post, array_flip( array_merge( [ 'ID', 'post_type', 'name' ], $enabled_fields ) ) );
            $response['comments'] = ( !empty( $params['post_id'] ) && $comment_count > 0 && in_array( 'comments', $enabled_fields, true ) ) ? DT_Posts::get_post_comments( $this->sub_post_type, $params['post_id'], false, 'all', [ 'number' => $comment_count ] ) : null;
        } else {
            $response['success'] = false;
        }

        return $response;
    }

    public function update_record( WP_REST_Request $request ) {
        $params = $request->get_params();
        if ( ! isset( $params['post_id'], $params['parts'], $params['action'], $params['sys_type'] ) ) {
            return new WP_Error( __METHOD__, 'Missing core parameters', [ 'status' => 400 ] );
        }

        // Sanitize and fetch user id
        $params = dt_recursive_sanitize_array( $params );

        // Update logged-in user state if required accordingly, based on their sys_type
        if ( ! is_user_logged_in() ) {
            $link_user_id = DT_ML_Helper::verified_link_user_id( $request, $this->root );
            $this->update_user_logged_in_state( $link_user_id ? 'wp_user' : 'post', $link_user_id );
        }

        $updates = [];
        $comments = [];
        $form_settings = $this->link_form_settings( $request, $params );
        $field_settings = DT_Posts::get_post_field_settings( $this->sub_post_type );

        // First, capture and package incoming DT field values
        foreach ( $params['fields'] ?? [] as $field ) {
            // Only the fields the link's form shows, with their own field type
            if ( ! is_array( $field ) || ! isset( $field['id'] ) || ! in_array( $field['id'], $form_settings['enabled_fields'], true ) ) {
                continue;
            }
            if ( $field['id'] !== 'comments' ) {
                if ( ! isset( $field_settings[ $field['id'] ] ) ) {
                    continue;
                }
                $field['type'] = $field_settings[ $field['id'] ]['type'];
            }

            // Comments are handled separately, so pull them out and handle later
            if ( $field['id'] == 'comments' ) {
                $comments[] = $field['value'];
                continue;
            }

            switch ( $field['type'] ) {
                case 'number':
                case 'textarea':
                case 'text':
                case 'key_select':
                case 'date':
                case 'boolean':
                    $updates[ $field['id'] ] = $field['value'] ?? '';
                    break;

                case 'communication_channel':
                    $updates[ $field['id'] ] = [];

                    // First, capture additions and updates
                    foreach ( $field['value'] ?? [] as $value ) {
                        $comm          = [];
                        $comm['value'] = $value['value'];

                        if ( isset( $value['key'] ) && $value['key'] !== 'new' ) {
                            $comm['key'] = $value['key'];
                        }

                        $updates[ $field['id'] ][] = $comm;
                    }

                    // Next, capture deletions
                    foreach ( $field['deleted'] ?? [] as $delete_key ) {
                        $updates[ $field['id'] ][] = [
                            'delete' => true,
                            'key'    => $delete_key
                        ];
                    }
                    break;

                case 'connection':
                    $options = [];
                    foreach ( $field['value'] ?? [] as $connection ) {
                        $entry = [];
                        $entry['value'] = $connection['id'];
                        if ( isset( $connection['delete'] ) ) {
                            $entry['delete'] = true;
                        }
                        // if this is a new post
                        if ( empty( $entry['value'] ) ) {
                            $new_post = DT_Posts::create_post( $field_settings[ $field['id'] ]['post_type'], [
                                'name' => $connection['label'],
                            ], true );
                            if ( !empty( $new_post ) && key_exists( 'ID', $new_post ) ) {
                                $entry['value'] = $new_post['ID'];
                            }
                        }
                        if ( !empty( $entry['value'] ) ) {
                            $options[] = $entry;
                        }
                    }
                    if ( ! empty( $options ) ) {
                        $updates[ $field['id'] ] = [
                            'values' => $options
                        ];
                    }
                    break;

                case 'multi_select':
                    $options = [];
                    foreach ( $field['value'] ?? [] as $option ) {
                        $entry          = [];
                        $entry['value'] = $option;
                        if ( strpos( $option, '-' ) === 0 ) {
                            $entry['value'] = substr( $option, 1 );
                            $entry['delete'] = true;
                        }
                        $options[] = $entry;
                    }
                    if ( ! empty( $options ) ) {
                        $updates[ $field['id'] ] = [
                            'values' => $options
                        ];
                    }
                    break;

                case 'location_meta':
                    $locations = [];

                    // Capture selected location, if available; or prepare shape
                    if ( ! empty( $field['value'] ) && isset( $field['value'][ $field['id'] ] ) ) {
                        $locations[ $field['id'] ] = $field['value'][ $field['id'] ];

                    } else {
                        $locations[ $field['id'] ] = [
                            'values' => []
                        ];
                    }

                    // Capture any incoming deletions
                    foreach ( $field['deletions'] ?? [] as $id ) {
                        $entry                                 = [];
                        $entry['grid_meta_id']                 = $id;
                        $entry['delete']                       = true;
                        $locations[ $field['id'] ]['values'][] = $entry;
                    }

                    // Package and append to global updates
                    if ( ! empty( $locations[ $field['id'] ]['values'] ) ) {
                        $updates[ $field['id'] ] = $locations[ $field['id'] ];
                    }
                    break;

                case 'location':
                case 'tags':
                    $tags = [];
                    foreach ( $field['value'] ?? [] as $tag ) {
                        $entry = [];
                        $entry['value'] = $tag['id'] ?: $tag['label'];
                        if ( isset( $tag['delete'] ) ) {
                            $entry['delete'] = true;
                        }
                        if ( !empty( $entry['value'] ) ) {
                            $tags[] = $entry;
                        }
                    }
                    if ( ! empty( $tags ) ) {
                        $updates[ $field['id'] ] = [
                            'values' => $tags
                        ];
                    }
                    break;
            }
        }

        // Update specified post record
        if ( empty( $params['post_id'] ) ) {
            if ( ! DT_ML_Helper::link_obj_supports_create( $form_settings['link_obj'] ) ) {
                return [
                    'id' => 0,
                    'success' => false,
                    'message' => 'Unable to update record details!'
                ];
            }

            // if ID is empty ("0", 0, or generally falsy), create a new post
            // Assign new item to parent post record.
            if ( isset( $params['parts']['post_id'] ) ) {
                $updates['assigned_to'] = $params['parts']['post_id'];
            }

            $updated_post = DT_Posts::create_post( $this->sub_post_type, $updates );
        } else if ( $this->is_listed_post( $params['post_id'], $params ) ) {
            $updated_post = DT_Posts::update_post( $this->sub_post_type, $params['post_id'], $updates );
        }
        if ( empty( $updated_post ) || is_wp_error( $updated_post ) ) {
            if ( isset( $updated_post ) && is_wp_error( $updated_post ) ) {
                dt_write_log( $updated_post );
            }
            return [
                'id' => 0,
                'success' => false,
                'message' => 'Unable to update record details!'
            ];
        }

        // Add any available comments
        if ( !empty( $comments ) ) {
            foreach ( $comments as $comment ) {
                if ( !empty( $comment ) ) {
                    $updated_comment = DT_Posts::add_post_comment( $updated_post['post_type'], $updated_post['ID'], $comment );
                    if ( empty( $updated_comment ) || is_wp_error( $updated_comment ) ) {
                        return [
                            'id' => $updated_post['ID'],
                            'success' => false,
                            'message' => 'Unable to add comment to record details!'
                        ];
                    }
                }
            }
        }

        // Finally, return successful response
        return [
            'id' => $updated_post['ID'],
            'success' => true,
            'message' => ''
        ];
    }

    public function get_field_options( WP_REST_Request $request ) {
        $params = $request->get_params();
        if ( ! isset( $params['parts'], $params['action'], $params['field'], $params['sys_type'] ) ) {
            return new WP_Error( __METHOD__, 'Missing parameters', [ 'status' => 400 ] );
        }

        // Sanitize and fetch user/post id
        $params = dt_recursive_sanitize_array( $params );

        // Update logged-in user state if required accordingly, based on their sys_type
        if ( ! is_user_logged_in() ) {
            $link_user_id = DT_ML_Helper::verified_link_user_id( $request, $this->root );
            $this->update_user_logged_in_state( $link_user_id ? 'wp_user' : 'post', $link_user_id );
        }

        $this->determine_language_locale( $params['parts'] );

        // Fetch parent link object.
        $link_obj = DT_ML_Helper::verified_link_obj( $request, $this->root );

        // get available post options for current field
        $options = [];
        $field = $params['field'];
        $query = isset( $params['query'] ) ? $params['query'] : '';
        $post_settings = DT_Posts::get_post_settings( $this->sub_post_type );
        if ( key_exists( $field, $post_settings['fields'] ) ) {
            $field_settings = $post_settings['fields'][$field];

            if ( $field_settings['type'] === 'connection' ) {
                if ( empty( $link_obj ) || ( isset( $link_obj->type_config->enable_connection_fields ) && $link_obj->type_config->enable_connection_fields ) ) {
                    $options = DT_Posts::get_viewable_compact( $field_settings['post_type'], $query ?? '' );
                }
            } else if ( $field_settings['type'] === 'tags' ) {
                $options = DT_Posts::get_multi_select_options( $this->sub_post_type, $field, $query );
            } else if ( $field_settings['type'] === 'location' ) {
                $options = Disciple_Tools_Mapping_Queries::search_location_grid_by_name( [
                    'search_query' => $query ?? '',
                    'filter' => isset( $params['filter'] ) ? $params['filter'] : 'all',
                ] );
            }
        }

        // Fetch corresponding groups post record
        $response = [];
        if ( !is_wp_error( $options ) ) {
            $response['options'] = $options;
            $response['success']  = true;
        } else {
            $response['success'] = false;
        }

        return $response;
    }

    public function update_user_logged_in_state( $sys_type, $user_id ) {
        switch ( strtolower( trim( $sys_type ) ) ) {
            case 'post':
                wp_set_current_user( 0 );
                $current_user = wp_get_current_user();
                $current_user->add_cap( 'magic_link' );
                $current_user->display_name = sprintf( __( '%s Submission', 'disciple_tools' ), apply_filters( 'dt_magic_link_global_name', __( 'Magic Link', 'disciple_tools' ) ) );
                break;
            default: // wp_user
                wp_set_current_user( $user_id );
                break;

        }
    }
}
