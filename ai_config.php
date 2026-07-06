<?php
declare(strict_types=1);

/**
 * 8D Tool - KI Konfiguration
 *
 * Sicherste Variante:
 * - API-Key als Server-Umgebungsvariable OPENAI_API_KEY setzen.
 *
 * Alternative für Shared Hosting:
 * - OPENAI_API_KEY unten eintragen.
 * - Diese Datei nicht öffentlich teilen und nicht in ein öffentliches Repository legen.
 */

if (!defined('OPENAI_API_KEY')) {
    define('OPENAI_API_KEY', getenv('OPENAI_API_KEY') ?: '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');
}

if (!defined('OPENAI_QM_MODEL')) {
    // Modell kann später bei Bedarf geändert werden.
    define('OPENAI_QM_MODEL', getenv('OPENAI_QM_MODEL') ?: 'gpt-5.2-mini');
}

if (!defined('OPENAI_QM_ENDPOINT')) {
    define('OPENAI_QM_ENDPOINT', 'https://api.openai.com/v1/responses');
}

if (!defined('OPENAI_QM_TIMEOUT')) {
    define('OPENAI_QM_TIMEOUT', 45);
}

/**
 * Datenschutzschalter:
 * true  = Partnername / Kundename wird vor API-Versand anonymisiert.
 * false = Partnername wird mitgesendet.
 */
if (!defined('OPENAI_QM_ANONYMIZE_PARTNER')) {
    define('OPENAI_QM_ANONYMIZE_PARTNER', true);
}
