<?php
/**
 * Classe de gestion des logs pour le plugin Keycloak WP Login
 */

if (!defined('ABSPATH')) {
    exit;
}

class KCWP_Logger {
    private const LOG_DIR = 'logs';
    private const LOG_FILE = 'keycloak-auth.log';
    private static ?KCWP_Logger $instance = null;
    private string $log_path;

    private function __construct() {
        $this->log_path = $this->get_log_path();
        $this->ensure_log_directory();
    }

    public static function getInstance(): KCWP_Logger {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Obtient le chemin complet du dossier des logs
     */
    private function get_log_path(): string {
        $plugin_dir = dirname(plugin_dir_path(__FILE__));
        return $plugin_dir . '/' . self::LOG_DIR;
    }

    /**
     * Crée le dossier des logs s'il n'existe pas
     */
    private function ensure_log_directory(): void {
        if (!is_dir($this->log_path)) {
            @mkdir($this->log_path, 0755, true);
        }
    }

    /**
     * Enregistre un message dans le fichier de log
     */
    public function log(string $level, string $message, array $context = []): void {
        $timestamp = gmdate('Y-m-d H:i:s', time() + (get_option('gmt_offset') * 3600));
        $log_file = $this->log_path . '/' . self::LOG_FILE;

        $formatted_message = $this->format_message($timestamp, $level, $message, $context);

        // Écrire dans le fichier log
        $this->write_to_file($log_file, $formatted_message);
    }

    /**
     * Formate un message de log
     */
    private function format_message(string $timestamp, string $level, string $message, array $context): string {
        $formatted = "[{$timestamp}] [{$level}] {$message}";

        if (!empty($context)) {
            $formatted .= ' | Context: ' . wp_json_encode($context);
        }

        return $formatted . PHP_EOL;
    }

    /**
     * Écrit un message dans le fichier de log
     */
    private function write_to_file(string $file, string $message): void {
        // Utiliser wp_remote_post pour écrire en tant que WordPress (thread-safe)
        $handle = @fopen($file, 'a');
        if ($handle) {
            fwrite($handle, $message);
            fclose($handle);
        }
    }

    /**
     * Enregistre un message d'information
     */
    public function info(string $message, array $context = []): void {
        $this->log('INFO', $message, $context);
    }

    /**
     * Enregistre un message d'erreur
     */
    public function error(string $message, array $context = []): void {
        $this->log('ERROR', $message, $context);
    }

    /**
     * Enregistre un message d'avertissement
     */
    public function warning(string $message, array $context = []): void {
        $this->log('WARNING', $message, $context);
    }

    /**
     * Enregistre un message de débogage
     */
    public function debug(string $message, array $context = []): void {
        if (defined('WP_DEBUG') && WP_DEBUG === true) {
            $this->log('DEBUG', $message, $context);
        }
    }

    /**
     * Obtient le chemin du fichier de log
     */
    public function get_log_file_path(): string {
        return $this->log_path . '/' . self::LOG_FILE;
    }

    /**
     * Vide le fichier de log
     */
    public function clear_logs(): bool {
        $log_file = $this->get_log_file_path();
        if (file_exists($log_file)) {
            return @unlink($log_file);
        }
        return true;
    }

    /**
     * Retourne les dernières N lignes du fichier de log
     */
    public function get_recent_logs(int $lines = 50): array {
        $log_file = $this->get_log_file_path();
        if (!file_exists($log_file)) {
            return [];
        }

        $file_content = file_get_contents($log_file);
        if ($file_content === false) {
            return [];
        }

        $all_lines = explode(PHP_EOL, trim($file_content));
        return array_slice($all_lines, -$lines);
    }
}
