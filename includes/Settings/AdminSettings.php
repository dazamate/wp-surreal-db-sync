<?php

namespace Dazamate\SurrealGraphSync\Settings;

if ( ! defined( 'ABSPATH' ) ) exit;

class AdminSettings {
    const MENU_SLUG = 'surreal-sync-settings';
    static private string $options_key = 'surreal_sync_options';

    static public function load_hooks() {
        add_action( 'admin_menu', [__CLASS__, 'surreal_sync_add_menu_item'] );
    }

    const PROTOCOLS = ['http', 'https', 'ws', 'wss'];

    const ENV_OVERRIDES = [
        'db_protocol' => 'SURREAL_SYNC_PROTOCOL',
        'db_address'  => 'SURREAL_SYNC_ADDRESS',
        'db_port'     => 'SURREAL_SYNC_PORT',
    ];

    const DEFAULTS = [
        'db_protocol'  => 'http',
        'db_address'   => '',
        'db_port'      => '',
        'db_username'  => '',
        'db_password'  => '',
        'db_namespace' => '',
        'db_name'      => '',
    ];

    static public function get_settings(): array {
        return wp_parse_args( get_option( self::$options_key ) ?: [], self::DEFAULTS );
    }

    /**
     * Read a non-empty environment variable or PHP constant override.
     * Environment variables take precedence over PHP constants.
     */
    static public function read_override( string $name ): ?string {
        $env = getenv( $name );
        if ( is_string( $env ) && trim( $env ) !== '' ) {
            return trim( $env );
        }

        if ( defined( $name ) ) {
            $val = constant( $name );
            if ( is_scalar( $val ) && trim( (string) $val ) !== '' ) {
                return trim( (string) $val );
            }
        }

        return null;
    }

    /**
     * Return active environment/constant overrides keyed by option key.
     *
     * @return array<string, array{name: string, value: string}>
     */
    static public function get_env_overrides(): array {
        $overrides = [];

        foreach ( self::ENV_OVERRIDES as $key => $name ) {
            $value = self::read_override( $name );
            if ( $value !== null ) {
                $overrides[ $key ] = [
                    'name'  => $name,
                    'value' => $value,
                ];
            }
        }

        return $overrides;
    }

    static public function surreal_sync_add_menu_item() {
        add_menu_page(
            page_title: 'Surreal Sync Settings',
            menu_title: 'Surreal Sync Settings',
            capability: 'manage_options', 
            menu_slug: self::MENU_SLUG,
            callback: [__CLASS__, 'surreal_sync_render_page'],
            icon_url: 'dashicons-update',
            position: null
        );

        add_submenu_page(
            parent_slug: self::MENU_SLUG,
            page_title: 'Node Info',
            menu_title: 'Node Info',
            capability:'manage_options',
            menu_slug: 'surreal-sync-node-info',
            callback: [GraphInfoPage::class, 'render'],
            position: null
        );

        add_submenu_page(
            parent_slug: self::MENU_SLUG,
            page_title: 'Migrations',
            menu_title: 'Migrations',
            capability: 'manage_options',
            menu_slug: 'surreal-sync-migrations',
            callback: [MigrationsPage::class, 'render'],
            position: null
        );
    }

    static public function surreal_sync_render_page() {
        // Must have proper capability
        if ( ! current_user_can( 'manage_options' ) ) return;
    
        // Retrieve existing options merged with defaults so every key is present.
        $surreal_sync_options = self::get_settings();
        $overrides = self::get_env_overrides();
    
        // If the form has been submitted, process and save the input
        if ( isset( $_POST['surreal_sync_submit'] ) && check_admin_referer( 'surreal_sync_settings_save', 'surreal_sync_nonce' ) ) {
            $submitted_protocol = sanitize_text_field( $_POST['db_protocol'] ?? '' );
            $surreal_sync_options['db_protocol']   = in_array( $submitted_protocol, self::PROTOCOLS, true ) ? $submitted_protocol : 'http';
            $surreal_sync_options['db_address']    = sanitize_text_field( $_POST['db_address'] ?? '' );
            $surreal_sync_options['db_port']       = sanitize_text_field( $_POST['db_port'] ?? '' );
            $surreal_sync_options['db_username']   = sanitize_text_field( $_POST['db_username'] ?? '' );
            $surreal_sync_options['db_password']   = sanitize_text_field( $_POST['db_password'] ?? '' );
            $surreal_sync_options['db_namespace']  = sanitize_text_field( $_POST['db_namespace'] ?? '' );
            $surreal_sync_options['db_name']       = sanitize_text_field( $_POST['db_name'] ?? '' );
    
            // Update the options in the database
            update_option( 'surreal_sync_options', $surreal_sync_options );

            ?>
            <div class="updated notice is-dismissible">
                <p>Surreal sync settings have been saved.</p>
            </div>
            <?php
        }
    
        // Render the form
        ?>
        <div class="wrap">
            <h1>Surreal Sync Settings</h1>

            <?php if ( ! empty( $overrides ) ) : ?>
                <div class="notice notice-info inline">
                    <p>
                        Some connection settings are currently overridden by environment variables or PHP constants and take precedence over the saved WordPress option values below.
                    </p>
                </div>
            <?php endif; ?>
    
            <form method="post" action="">
                <?php wp_nonce_field( 'surreal_sync_settings_save', 'surreal_sync_nonce' ); ?>
    
                <table class="form-table" role="presentation">
                    <tr>
                        <th scope="row"><label for="db_protocol">Protocol</label></th>
                        <td>
                            <select id="db_protocol" name="db_protocol">
                                <?php foreach ( self::PROTOCOLS as $protocol ) : ?>
                                    <option value="<?php echo esc_attr( $protocol ); ?>" <?php selected( $surreal_sync_options['db_protocol'], $protocol ); ?>>
                                        <?php echo esc_html( $protocol ); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <?php if ( isset( $overrides['db_protocol'] ) ) : ?>
                                <p class="description">
                                    Overridden by <code><?php echo esc_html( $overrides['db_protocol']['name'] ); ?></code>: <code><?php echo esc_html( $overrides['db_protocol']['value'] ); ?></code> (read-only; saved value above is ignored while set).
                                </p>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="db_address">Address</label></th>
                        <td>
                            <input type="text"
                                   id="db_address"
                                   name="db_address" 
                                   value="<?php echo esc_attr( $surreal_sync_options['db_address'] ); ?>" 
                                   class="regular-text" />
                            <?php if ( isset( $overrides['db_address'] ) ) : ?>
                                <p class="description">
                                    Overridden by <code><?php echo esc_html( $overrides['db_address']['name'] ); ?></code>: <code><?php echo esc_html( $overrides['db_address']['value'] ); ?></code> (read-only; saved value above is ignored while set).
                                </p>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="db_port">Port</label></th>
                        <td>
                            <input type="text" 
                                   id="db_port" 
                                   name="db_port" 
                                   value="<?php echo esc_attr( $surreal_sync_options['db_port'] ); ?>" 
                                   class="regular-text" />
                            <?php if ( isset( $overrides['db_port'] ) ) : ?>
                                <p class="description">
                                    Overridden by <code><?php echo esc_html( $overrides['db_port']['name'] ); ?></code>: <code><?php echo esc_html( $overrides['db_port']['value'] ); ?></code> (read-only; saved value above is ignored while set).
                                </p>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="db_username">Username</label></th>
                        <td>
                            <input type="text" 
                                   id="db_username" 
                                   name="db_username" 
                                   value="<?php echo esc_attr( $surreal_sync_options['db_username'] ); ?>" 
                                   class="regular-text" />
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="db_password">Password</label></th>
                        <td>
                            <input type="password" 
                                   id="db_password" 
                                   name="db_password" 
                                   value="<?php echo esc_attr( $surreal_sync_options['db_password'] ); ?>" 
                                   class="regular-text" />
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="db_namespace">Namespace</label></th>
                        <td>
                            <input type="text"
                                   id="db_namespace"
                                   name="db_namespace" 
                                   value="<?php echo esc_attr( $surreal_sync_options['db_namespace'] ); ?>" 
                                   class="regular-text" />
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="db_name">Database Name</label></th>
                        <td>
                            <input type="text" 
                                   id="db_name" 
                                   name="db_name" 
                                   value="<?php echo esc_attr( $surreal_sync_options['db_name'] ); ?>" 
                                   class="regular-text" />
                        </td>
                    </tr>
                </table>
    
                <?php submit_button( 'Save Settings', 'primary', 'surreal_sync_submit' ); ?>
            </form>
        </div>
        <?php
    }
};
