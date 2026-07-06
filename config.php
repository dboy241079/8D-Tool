<?php
declare(strict_types=1);

// Datenbank-Konfiguration
// Hinweis: Bei IONOS/hosting-data.io ist "Beschreibung" nicht immer der echte Datenbankname.
// Falls die Verbindung mit "Unknown database" fehlschlägt, hier bitte den echten DB-Namen aus dem Hosting-Panel eintragen.
const DB_HOST = 'db5020714900.hosting-data.io';
const DB_PORT = 3306;
const DB_NAME = 'dbs15796179';
const DB_USER = 'dbu3212475';
const DB_PASS = 'Mikesch241079!';
const DB_CHARSET = 'utf8mb4';

const APP_NAME = '8D Reklamationstool';
const APP_UPLOAD_DIR = __DIR__ . '/uploads/claims';
const APP_UPLOAD_URL = 'uploads/claims';

// Für den ersten Test true lassen. Wenn alles läuft, auf false setzen.
const APP_DEBUG = true;

// Absender für einfache E-Mail-Erinnerungen. Bitte auf eine echte Domain-Mailadresse ändern.
const MAIL_FROM_EMAIL = 'noreply@deine-domain.de';
const MAIL_FROM_NAME = '8D Reklamationstool';
