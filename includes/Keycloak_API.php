<?php
/**
 * Classe pour gérer les appels API Keycloak
 */

if (!defined('ABSPATH')) {
    exit;
}

class KCWP_Keycloak_API {
    private string $base_url;
    private string $realm;
    private string $client_id;
    private string $client_secret;
    private KCWP_Logger $logger;

    public function __construct(
        string $base_url,
        string $realm,
        string $client_id,
        string $client_secret = ''
    ) {
        $this->base_url = rtrim($base_url, '/');
        $this->realm = $realm;
        $this->client_id = $client_id;
        $this->client_secret = $client_secret;
        $this->logger = KCWP_Logger::getInstance();
    }

    /**
     * Valide les identifiants via le flux Resource Owner Password Credentials
     */
    public function validate_credentials(string $username, string $password): ?string {
        $token_url = $this->base_url . '/realms/' . rawurlencode($this->realm) . '/protocol/openid-connect/token';

        $body = [
            'grant_type' => 'password',
            'client_id' => $this->client_id,
            'username' => $username,
            'password' => $password,
        ];

        if (!empty($this->client_secret)) {
            $body['client_secret'] = $this->client_secret;
        }

        $response = wp_remote_post($token_url, [
            'body' => $body,
            'timeout' => 15,
            'sslverify' => false,
        ]);

        if (is_wp_error($response)) {
            $this->logger->error('Erreur validation credentials', [
                'error' => $response->get_error_message(),
                'username' => $username,
            ]);
            return null;
        }

        $data = json_decode(wp_remote_retrieve_body($response), true);
        if (!is_array($data) || empty($data['access_token'])) {
            $this->logger->debug('Identifiants invalides', ['username' => $username]);
            return null;
        }

        return $data['access_token'];
    }

    /**
     * Obtient un token via le flux client_credentials (service account)
     */
    public function get_service_account_token(string $realm, string $admin_client_id, string $admin_client_secret): ?string {
        $token_url = $this->base_url . '/realms/' . rawurlencode($realm) . '/protocol/openid-connect/token';

        $response = wp_remote_post($token_url, [
            'body' => [
                'grant_type' => 'client_credentials',
                'client_id' => $admin_client_id,
                'client_secret' => $admin_client_secret,
            ],
            'timeout' => 15,
            'sslverify' => false,
        ]);

        if (is_wp_error($response)) {
            $this->logger->error('Erreur obtention token admin', [
                'error' => $response->get_error_message(),
            ]);
            return null;
        }

        $data = json_decode(wp_remote_retrieve_body($response), true);
        if (!is_array($data) || empty($data['access_token'])) {
            $this->logger->error('Token admin invalide');
            return null;
        }

        return $data['access_token'];
    }

    /**
     * Recherche un utilisateur Keycloak par email
     */
    public function find_user_by_email(string $admin_token, string $email): ?string {
        $url = $this->base_url . '/admin/realms/' . rawurlencode($this->realm) . '/users?' . http_build_query([
            'email' => $email,
            'exact' => 'true',
        ]);

        $response = wp_remote_get($url, [
            'headers' => ['Authorization' => 'Bearer ' . $admin_token],
            'timeout' => 15,
            'sslverify' => false,
        ]);

        if (is_wp_error($response)) {
            $this->logger->error('Erreur recherche utilisateur', [
                'error' => $response->get_error_message(),
                'email' => $email,
            ]);
            return null;
        }

        $code = wp_remote_retrieve_response_code($response);
        if ($code !== 200) {
            $this->logger->warning('Recherche utilisateur HTTP ' . $code, [
                'email' => $email,
                'response' => wp_remote_retrieve_body($response),
            ]);
            return null;
        }

        $data = json_decode(wp_remote_retrieve_body($response), true);
        if (!is_array($data) || empty($data[0]['id'])) {
            return null;
        }

        return $data[0]['id'];
    }

    /**
     * Crée un utilisateur dans Keycloak
     */
    public function create_user(string $admin_token, \WP_User $wp_user, string $password): bool {
        $url = $this->base_url . '/admin/realms/' . rawurlencode($this->realm) . '/users';

        $user_data = [
            'username' => $wp_user->user_login,
            'email' => $wp_user->user_email,
            'firstName' => $wp_user->first_name ?: $wp_user->display_name,
            'lastName' => $wp_user->last_name ?: '',
            'enabled' => true,
            'emailVerified' => true,
            'credentials' => [
                [
                    'type' => 'password',
                    'value' => $password,
                    'temporary' => false,
                ],
            ],
        ];

        $response = wp_remote_post($url, [
            'headers' => [
                'Authorization' => 'Bearer ' . $admin_token,
                'Content-Type' => 'application/json',
            ],
            'body' => wp_json_encode($user_data),
            'timeout' => 15,
            'sslverify' => false,
        ]);

        if (is_wp_error($response)) {
            $this->logger->error('Erreur création utilisateur Keycloak', [
                'error' => $response->get_error_message(),
                'email' => $wp_user->user_email,
            ]);
            return false;
        }

        $code = wp_remote_retrieve_response_code($response);
        if ($code !== 201) {
            $this->logger->error('Création utilisateur Keycloak HTTP ' . $code, [
                'email' => $wp_user->user_email,
                'response' => wp_remote_retrieve_body($response),
            ]);
            return false;
        }

        $this->logger->info('Utilisateur créé dans Keycloak', [
            'email' => $wp_user->user_email,
        ]);
        return true;
    }

    /**
     * Réinitialise le mot de passe d'un utilisateur Keycloak
     */
    public function reset_password(string $admin_token, string $user_id, string $new_password): bool {
        $url = $this->base_url . '/admin/realms/' . rawurlencode($this->realm) . '/users/' . rawurlencode($user_id) . '/reset-password';

        $response = wp_remote_request($url, [
            'method' => 'PUT',
            'headers' => [
                'Authorization' => 'Bearer ' . $admin_token,
                'Content-Type' => 'application/json',
            ],
            'body' => wp_json_encode([
                'type' => 'password',
                'value' => $new_password,
                'temporary' => false,
            ]),
            'timeout' => 15,
            'sslverify' => false,
        ]);

        if (is_wp_error($response)) {
            $this->logger->error('Erreur réinitialisation mot de passe', [
                'error' => $response->get_error_message(),
                'user_id' => $user_id,
            ]);
            return false;
        }

        $code = wp_remote_retrieve_response_code($response);
        if ($code < 200 || $code >= 300) {
            $this->logger->error('Réinitialisation mot de passe HTTP ' . $code, [
                'user_id' => $user_id,
                'response' => wp_remote_retrieve_body($response),
            ]);
            return false;
        }

        return true;
    }
}
