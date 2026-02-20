<?php
/**
 * Plugin Name: Keycloak WP Login (Email/Password)
 * Description: Authentifie les utilisateurs WordPress via Keycloak en utilisant le formulaire de connexion standard (email + mot de passe).
 * Version: 1.1.0
 * Author: Abondance360
 */

if (!defined('ABSPATH')) {
    exit;
}

// Inclure les classes requises
require_once plugin_dir_path(__FILE__) . 'includes/Logger.php';
require_once plugin_dir_path(__FILE__) . 'includes/Keycloak_API.php';

class Keycloak_WP_Login {
    private const OPTION_KEY = 'kcwp_settings';

    /**
     * Stockage temporaire du mot de passe en clair avant hashage.
     */
    private static ?string $pending_plain_password = null;

    public static function init(): void {
        add_action('admin_menu', [__CLASS__, 'add_settings_page']);
        add_action('admin_init', [__CLASS__, 'register_settings']);

        // Filtre d'authentification WordPress
        add_filter('authenticate', [__CLASS__, 'authenticate_with_keycloak'], 20, 3);

        // Capture du mot de passe en clair AVANT le hashage
        add_action('check_passwords', [__CLASS__, 'capture_plain_password'], 10, 3);

        // Synchronisation du mot de passe vers Keycloak
        add_action('profile_update', [__CLASS__, 'on_profile_update'], 10, 2);
        add_action('after_password_reset', [__CLASS__, 'on_password_reset'], 10, 2);
    }

    public static function add_settings_page(): void {
        add_options_page(
            'Keycloak WP Login',
            'Keycloak WP Login',
            'manage_options',
            'kcwp-login',
            [__CLASS__, 'render_settings_page']
        );
    }

    public static function register_settings(): void {
        register_setting('kcwp_settings_group', self::OPTION_KEY, [__CLASS__, 'sanitize_settings']);

        add_settings_section(
            'kcwp_main_section',
            'Configuration Keycloak',
            '__return_false',
            'kcwp-login'
        );

        add_settings_field('base_url', 'Base URL Keycloak', [__CLASS__, 'render_field'], 'kcwp-login', 'kcwp_main_section', [
            'label_for' => 'base_url',
            'type' => 'text',
            'placeholder' => 'https://keycloak.exemple.com',
        ]);

        add_settings_field('realm', 'Realm', [__CLASS__, 'render_field'], 'kcwp-login', 'kcwp_main_section', [
            'label_for' => 'realm',
            'type' => 'text',
            'placeholder' => 'mon-realm',
        ]);

        add_settings_field('client_id', 'Client ID', [__CLASS__, 'render_field'], 'kcwp-login', 'kcwp_main_section', [
            'label_for' => 'client_id',
            'type' => 'text',
            'placeholder' => 'wp-login',
        ]);

        add_settings_field('client_secret', 'Client Secret (optionnel)', [__CLASS__, 'render_field'], 'kcwp-login', 'kcwp_main_section', [
            'label_for' => 'client_secret',
            'type' => 'password',
            'placeholder' => '',
        ]);

        add_settings_field('admin_client_id', 'Admin Client ID (service account)', [__CLASS__, 'render_field'], 'kcwp-login', 'kcwp_main_section', [
            'label_for' => 'admin_client_id',
            'type' => 'text',
            'placeholder' => 'admin-cli',
        ]);

        add_settings_field('admin_client_secret', 'Admin Client Secret', [__CLASS__, 'render_field'], 'kcwp-login', 'kcwp_main_section', [
            'label_for' => 'admin_client_secret',
            'type' => 'password',
            'placeholder' => '',
        ]);

        add_settings_field('admin_realm', 'Admin Realm (realm du service account)', [__CLASS__, 'render_field'], 'kcwp-login', 'kcwp_main_section', [
            'label_for' => 'admin_realm',
            'type' => 'text',
            'placeholder' => 'master',
        ]);

        add_settings_field('enabled', 'Activer l’authentification Keycloak', [__CLASS__, 'render_field'], 'kcwp-login', 'kcwp_main_section', [
            'label_for' => 'enabled',
            'type' => 'checkbox',
        ]);
    }

    public static function sanitize_settings(array $input): array {
        return [
            'base_url' => isset($input['base_url']) ? esc_url_raw(trim($input['base_url'])) : '',
            'realm' => isset($input['realm']) ? sanitize_text_field($input['realm']) : '',
            'client_id' => isset($input['client_id']) ? sanitize_text_field($input['client_id']) : '',
            'client_secret' => isset($input['client_secret']) ? sanitize_text_field($input['client_secret']) : '',
            'admin_client_id' => isset($input['admin_client_id']) ? sanitize_text_field($input['admin_client_id']) : '',
            'admin_client_secret' => isset($input['admin_client_secret']) ? sanitize_text_field($input['admin_client_secret']) : '',
            'admin_realm' => isset($input['admin_realm']) ? sanitize_text_field($input['admin_realm']) : 'master',
            'enabled' => !empty($input['enabled']) ? '1' : '0',
        ];
    }

    public static function render_field(array $args): void {
        $settings = get_option(self::OPTION_KEY, []);
        $key = $args['label_for'];
        $type = $args['type'] ?? 'text';
        $value = $settings[$key] ?? '';

        if ($type === 'checkbox') {
            printf(
                '<input type="checkbox" id="%1$s" name="%2$s[%1$s]" value="1" %3$s />',
                esc_attr($key),
                esc_attr(self::OPTION_KEY),
                checked($value, '1', false)
            );
            return;
        }

        printf(
            '<input type="%1$s" id="%2$s" name="%3$s[%2$s]" value="%4$s" class="regular-text" placeholder="%5$s" />',
            esc_attr($type),
            esc_attr($key),
            esc_attr(self::OPTION_KEY),
            esc_attr($value),
            esc_attr($args['placeholder'] ?? '')
        );
    }

    public static function render_settings_page(): void {
        if (!current_user_can('manage_options')) {
            return;
        }

        echo '<div class="wrap">';
        echo '<h1>Keycloak WP Login</h1>';
        echo '<form method="post" action="options.php">';
        settings_fields('kcwp_settings_group');
        do_settings_sections('kcwp-login');
        submit_button();
        echo '</form>';
        echo '</div>';
    }

    public static function authenticate_with_keycloak($user, $username, $password) {
        $logger = KCWP_Logger::getInstance();

        if (empty($username) || empty($password)) {
            return $user;
        }

        $settings = get_option(self::OPTION_KEY, []);

        // Si le plugin n'est pas activé, on provisionne l'utilisateur dans Keycloak si nécessaire
        if (empty($settings['enabled']) || $settings['enabled'] !== '1') {
            self::ensure_user_exists_in_keycloak($username, $password, $settings);
            return $user;
        }

        $base_url = rtrim($settings['base_url'] ?? '', '/');
        $realm = $settings['realm'] ?? '';
        $client_id = $settings['client_id'] ?? '';
        $client_secret = $settings['client_secret'] ?? '';

        if (empty($base_url) || empty($realm) || empty($client_id)) {
            $logger->error('Configuration Keycloak incomplète');
            return new WP_Error('kcwp_config_missing', 'Configuration Keycloak incomplète.');
        }

        // Validation des identifiants via le flux Resource Owner Password Credentials
        $api = new KCWP_Keycloak_API($base_url, $realm, $client_id, $client_secret);
        $token = $api->validate_credentials($username, $password);

        if (!$token) {
            $logger->warning('Identifiants invalides', ['username' => $username]);
            return new WP_Error('kcwp_invalid_credentials', 'Identifiants invalides dans Keycloak.');
        }

        // Connexion WordPress si l'utilisateur existe déjà
        $wp_user = get_user_by('email', $username);
        if (!$wp_user) {
            $wp_user = get_user_by('login', $username);
        }

        if (!$wp_user) {
            $logger->warning('Utilisateur WordPress introuvable', ['username' => $username]);
            return new WP_Error('kcwp_wp_user_missing', 'Utilisateur WordPress introuvable.');
        }

        $logger->info('Authentification réussie', [
            'user_id' => $wp_user->ID,
            'email' => $wp_user->user_email,
        ]);

        return $wp_user;
    }

    /**
     * Vérifie si l'utilisateur existe dans Keycloak, sinon le crée.
     */
    private static function ensure_user_exists_in_keycloak(string $username, string $password, array $settings): void {
        $logger = KCWP_Logger::getInstance();
        $base_url = rtrim($settings['base_url'] ?? '', '/');
        $realm = $settings['realm'] ?? '';
        $admin_client_id = $settings['admin_client_id'] ?? '';
        $admin_client_secret = $settings['admin_client_secret'] ?? '';
        $admin_realm = !empty($settings['admin_realm']) ? $settings['admin_realm'] : 'master';

        if (empty($base_url) || empty($realm) || empty($admin_client_id) || empty($admin_client_secret)) {
            $logger->warning('Configuration admin Keycloak incomplète pour le provisionnement');
            return;
        }

        // Trouver l'utilisateur WordPress
        $wp_user = get_user_by('email', $username);
        if (!$wp_user) {
            $wp_user = get_user_by('login', $username);
        }
        if (!$wp_user) {
            $logger->debug('Utilisateur WordPress introuvable pour provisionnement', ['username' => $username]);
            return;
        }

        // Obtenir un token admin
        $api = new KCWP_Keycloak_API($base_url, $realm, '', '');
        $admin_token = $api->get_service_account_token($admin_realm, $admin_client_id, $admin_client_secret);
        if (!$admin_token) {
            $logger->error('Impossible d\'obtenir le token admin pour le provisionnement');
            return;
        }

        // Vérifier si l'utilisateur existe déjà dans Keycloak
        $kc_user_id = $api->find_user_by_email($admin_token, $wp_user->user_email);
        if ($kc_user_id) {
            $logger->debug('Utilisateur existe déjà dans Keycloak', [
                'email' => $wp_user->user_email,
            ]);
            return;
        }

        // Créer l'utilisateur dans Keycloak
        if ($api->create_user($admin_token, $wp_user, $password)) {
            $logger->info('Utilisateur provisionné dans Keycloak', [
                'email' => $wp_user->user_email,
            ]);
        } else {
            $logger->error('Échec du provisionnement de l\'utilisateur', [
                'email' => $wp_user->user_email,
            ]);
        }
    }

    /**
     * Capture le mot de passe en clair avant que WordPress ne le hashe.
     * Le hook check_passwords est appelé avec (&$login, &$pass1, &$pass2).
     */
    public static function capture_plain_password(string $login, string &$pass1, string &$pass2): void {
        if (!empty($pass1)) {
            self::$pending_plain_password = $pass1;
        }
    }

    /**
     * Appelé lors de la mise à jour du profil (changement de mot de passe depuis le profil).
     */
    public static function on_profile_update(int $user_id, \WP_User $old_user_data): void {
        // Priorité : mot de passe capturé via check_passwords, sinon $_POST['pass1']
        $plain_password = self::$pending_plain_password;
        if (empty($plain_password) && !empty($_POST['pass1'])) {
            $plain_password = $_POST['pass1'];
        }

        if (empty($plain_password)) {
            return;
        }

        $user = get_user_by('ID', $user_id);
        if (!$user) {
            return;
        }

        self::sync_password_to_keycloak($user, $plain_password);

        // Nettoyer après usage
        self::$pending_plain_password = null;
    }

    /**
     * Appelé après un reset de mot de passe (mot de passe oublié).
     */
    public static function on_password_reset(\WP_User $user, string $new_password): void {
        self::sync_password_to_keycloak($user, $new_password);
    }

    /**
     * Synchronise le nouveau mot de passe vers Keycloak.
     */
    private static function sync_password_to_keycloak(\WP_User $user, string $new_password): void {
        $logger = KCWP_Logger::getInstance();
        $settings = get_option(self::OPTION_KEY, []);

        if (empty($settings['enabled']) || $settings['enabled'] !== '1') {
            return;
        }

        $base_url = rtrim($settings['base_url'] ?? '', '/');
        $realm = $settings['realm'] ?? '';
        $admin_client_id = $settings['admin_client_id'] ?? '';
        $admin_client_secret = $settings['admin_client_secret'] ?? '';
        $admin_realm = !empty($settings['admin_realm']) ? $settings['admin_realm'] : 'master';

        if (empty($base_url) || empty($realm) || empty($admin_client_id) || empty($admin_client_secret)) {
            return;
        }

        // Initialiser l'API Keycloak
        $api = new KCWP_Keycloak_API($base_url, $realm, '', '');

        // 1) Obtenir un token admin
        $admin_token = $api->get_service_account_token($admin_realm, $admin_client_id, $admin_client_secret);
        if (!$admin_token) {
            $logger->error('Impossible d\'obtenir le token admin pour la synchronisation du mot de passe');
            return;
        }

        // 2) Rechercher l'utilisateur Keycloak par email
        $kc_user_id = $api->find_user_by_email($admin_token, $user->user_email);
        if (!$kc_user_id) {
            $logger->warning('Utilisateur Keycloak introuvable pour synchronisation', [
                'email' => $user->user_email,
            ]);
            return;
        }

        // 3) Mettre à jour le mot de passe dans Keycloak
        if ($api->reset_password($admin_token, $kc_user_id, $new_password)) {
            $logger->info('Mot de passe synchronisé avec Keycloak', [
                'email' => $user->user_email,
            ]);
        } else {
            $logger->error('Échec de la synchronisation du mot de passe', [
                'email' => $user->user_email,
            ]);
        }
    }

}

Keycloak_WP_Login::init();
