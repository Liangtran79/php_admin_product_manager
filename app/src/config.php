<?php
if (!function_exists('env_value')) {
function env_value(string $key, string $default = ""): string {
    $value = getenv($key);
    return $value !== false ? $value : $default;
}
}
return [
    "app" => [
        "name" => env_value("APP_NAME", "PHP Admin Product Manager"),
        "url" => env_value("APP_URL", "http://localhost:8090"),
        "session_name" => env_value("SESSION_NAME", "ADMIN_PRODUCT_SESSION"),
        "upload_max_size" => (int) env_value("UPLOAD_MAX_SIZE", "2097152"),
    ],
    "db" => [
        "host" => env_value("DB_HOST", "mysql"),
        "port" => env_value("DB_PORT", "3306"),
        "database" => env_value("DB_DATABASE", "admin_product_db"),
        "username" => env_value("DB_USERNAME", "admin_user"),
        "password" => env_value("DB_PASSWORD", "admin_password"),
    ],
    "ai_db" => [
        "host" => env_value("AI_DB_HOST", "mysql"),
        "port" => env_value("AI_DB_PORT", "3306"),
        "database" => env_value("AI_DB_DATABASE", "admin_product_db"),
        "username" => env_value("AI_DB_USERNAME", "ai_reader"),
        "password" => env_value("AI_DB_PASSWORD", "12345678"),
    ],
    "ollama" => [
        "url" => env_value("OLLAMA_URL", "http://ollama:11434"),
        "model" => env_value("OLLAMA_MODEL", "qwen2.5:3b"),
    ],
    "rabbitmq" => [
        "host" => env_value("RABBITMQ_HOST", "rabbitmq"),
        "port" => (int) env_value("RABBITMQ_PORT", "5672"),
        "user" => env_value("RABBITMQ_USER", "report_worker"),
        "password" => env_value("RABBITMQ_PASSWORD", "12345678"),
        "queue" => env_value("RABBITMQ_QUEUE", "ai_jobs"),
    ],
    "reports" => [
        "dir" => env_value("REPORT_DIR", dirname(__DIR__, 2) . "/reports/exports"),
        "retention_days" => max(1, (int)env_value("REPORT_RETENTION_DAYS", "30")),
    ],
    "mail" => [
        "host" => env_value("SMTP_HOST"),
        "port" => (int)env_value("SMTP_PORT", "587"),
        "username" => env_value("SMTP_USERNAME"),
        "password" => env_value("SMTP_PASSWORD"),
        "from_email" => env_value("SMTP_FROM_EMAIL"),
        "from_name" => env_value("SMTP_FROM_NAME", "PHP Admin · Báo cáo kho"),
        "encryption" => env_value("SMTP_ENCRYPTION", "tls"),
    ],
];
