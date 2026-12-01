<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/auth.php';

// Tải composer autoloader nếu có
if (file_exists(__DIR__ . '/../vendor/autoload.php')) {
    require_once __DIR__ . '/../vendor/autoload.php';
}

function ai_db(): PDO {
    static $pdo = null;
    if ($pdo !== null) {
        if (PHP_SAPI === 'cli') {
            try {
                $pdo->query('SELECT 1');
            } catch (Throwable $e) {
                $pdo = null;
            }
        }
        if ($pdo !== null) return $pdo;
    }
    $config = require __DIR__ . '/config.php';
    $d = $config['ai_db'];
    $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $d['host'], $d['port'], $d['database']);
    $pdo = new PDO($dsn, $d['username'], $d['password'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4",
    ]);
    $pdo->exec("SET time_zone = '+07:00'");
    return $pdo;
}

function ai_uuid(): string {
    $data = random_bytes(16);
    $data[6] = chr(ord($data[6]) & 0x0f | 0x40);
    $data[8] = chr(ord($data[8]) & 0x3f | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
}

function ai_job_create(int $userId, string $type, array $payload): string {
    $id = ai_uuid();
    $stmt = db()->prepare("INSERT INTO ai_jobs(id, user_id, job_type, status, payload, created_at) VALUES(:id, :user_id, :type, 'queued', :payload, NOW())");
    $stmt->execute([
        'id' => $id,
        'user_id' => $userId,
        'type' => $type,
        'payload' => json_encode($payload, JSON_UNESCAPED_UNICODE),
    ]);
    return $id;
}

function ai_job_find(string $id, ?int $userId = null): ?array {
    $sql = "SELECT j.*, a.full_name AS user_name, a.username FROM ai_jobs j JOIN admins a ON a.id = j.user_id WHERE j.id = :id";
    $params = ['id' => $id];
    if ($userId !== null) {
        $sql .= " AND j.user_id = :user_id";
        $params['user_id'] = $userId;
    }
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    $job = $stmt->fetch();
    if (!$job) return null;
    $job['payload'] = json_decode($job['payload'] ?? '{}', true) ?: [];
    $job['result_json'] = json_decode($job['result_json'] ?? '{}', true) ?: null;
    return $job;
}

function ai_jobs_for_user(int $userId, ?string $type = null, int $limit = 20): array {
    $sql = "SELECT * FROM ai_jobs WHERE user_id = :user_id";
    $params = ['user_id' => $userId];
    if ($type !== null) {
        $sql .= " AND job_type = :type";
        $params['type'] = $type;
    }
    $sql .= " ORDER BY created_at DESC LIMIT " . (int)$limit;
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    $items = $stmt->fetchAll();
    foreach ($items as &$item) {
        $item['payload'] = json_decode($item['payload'] ?? '{}', true) ?: [];
        $item['result_json'] = json_decode($item['result_json'] ?? '{}', true) ?: null;
    }
    unset($item);
    return $items;
}

function ai_queue_publish(string $jobId): void {
    $config = require __DIR__ . '/config.php';
    $r = $config['rabbitmq'];
    
    if (class_exists('PhpAmqpLib\Connection\AMQPStreamConnection') && class_exists('PhpAmqpLib\Message\AMQPMessage')) {
        try {
            $connection = new \PhpAmqpLib\Connection\AMQPStreamConnection($r['host'], $r['port'], $r['user'], $r['password']);
            $channel = $connection->channel();
            $channel->queue_declare($r['queue'], false, true, false, false);
            
            $msg = new \PhpAmqpLib\Message\AMQPMessage($jobId, [
                'delivery_mode' => \PhpAmqpLib\Message\AMQPMessage::DELIVERY_MODE_PERSISTENT
            ]);
            $channel->basic_publish($msg, '', $r['queue']);
            $channel->close();
            $connection->close();
            return;
        } catch (Throwable $e) {
            error_log("RabbitMQ publish error: " . $e->getMessage());
        }
    }
}

function ai_retrieve_schema_context(string $question): string {
    $schemaPath = __DIR__ . '/ai/schema_context.md';
    if (!file_exists($schemaPath)) {
        return "Allowed tables: categories, products, units, warehouses, warehouse_locations, product_lots, product_prices, inventory_documents, inventory_lines, stock_balances, stock_movements.";
    }
    return file_get_contents($schemaPath);
}

function ai_ollama_json(string $prompt, string $systemPrompt): array {
    $config = require __DIR__ . '/config.php';
    $ollama = $config['ollama'];
    $url = rtrim($ollama['url'], '/') . '/api/chat';
    
    $data = [
        'model' => $ollama['model'],
        'messages' => [
            ['role' => 'system', 'content' => $systemPrompt],
            ['role' => 'user', 'content' => $prompt],
        ],
        'format' => 'json',
        'stream' => false,
        'keep_alive' => '10m',
        'options' => [
            'temperature' => 0.1,
            'repeat_penalty' => 1.15,
            'num_predict' => 1024,
        ]
    ];
    
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($data),
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 240,
    ]);
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    
    if ($err) throw new RuntimeException("Lỗi kết nối Ollama: " . $err);

    $res = json_decode($response ?: '', true);
    if ($httpCode !== 200 || !$response) {
        $detail = $res['error'] ?? '';
        if ($httpCode === 404) {
            throw new RuntimeException("Mô hình AI '{$ollama['model']}' chưa được tải vào Ollama (" . ($detail ?: "HTTP 404") . "). Vui lòng chạy lệnh: docker compose exec ollama ollama pull " . $ollama['model']);
        }
        throw new RuntimeException("Ollama trả về mã lỗi HTTP " . $httpCode . ($detail ? ": " . $detail : ""));
    }
    $content = $res['message']['content'] ?? '';
    $parsed = json_decode($content, true);
    if (!is_array($parsed)) {
        if (preg_match('/\{.*\}/s', $content, $m)) {
            $parsed = json_decode($m[0], true);
        }
    }
    if (!is_array($parsed)) {
        throw new RuntimeException("Ollama không trả lời đúng định dạng JSON: " . mb_substr($content, 0, 200));
    }
    return $parsed;
}

function ai_sanitize_hallucinated_status(string $sql): string {
    $noStatus = '(?:w|wl|u|sb|warehouses|warehouse_locations|units|stock_balances)\.status';
    $cond = $noStatus . '\s*=\s*(?:\d+|\'[^\']*\'|"[^"]*")';
    $sql = preg_replace('/\bAND\s+' . $cond . '/i', '', $sql);
    $sql = preg_replace('/\bWHERE\s+' . $cond . '\s+AND\b/i', 'WHERE', $sql);
    $sql = preg_replace('/\bWHERE\s+' . $cond . '(?=\s*(?:GROUP|ORDER|HAVING|LIMIT|$))/i', '', $sql);
    return trim((string)preg_replace('/\s{2,}/', ' ', $sql));
}

function ai_validate_select(string $sql): string {
    $sql = ai_sanitize_hallucinated_status(trim($sql));
    $sql = rtrim($sql, ';');
    
    // Ngăn chặn nhiều câu lệnh (multi-statement)
    if (strpos($sql, ';') !== false) {
        throw new InvalidArgumentException("Chỉ cho phép một câu lệnh SELECT duy nhất.");
    }

    // Ngăn chặn ghi chú comment và biến hệ thống/session
    if (preg_match('/(--|#|\/\*|\*\/)/', $sql)) {
        throw new InvalidArgumentException("SQL không được chứa chú thích (comments).");
    }
    if (preg_match('/@@|@[a-zA-Z_]/', preg_replace("/'[^']*'/", '', $sql))) {
        throw new InvalidArgumentException("SQL không được chứa biến session hoặc biến hệ thống.");
    }
    
    // Bắt buộc bắt đầu bằng SELECT
    if (!preg_match('/^\s*SELECT\b/i', $sql)) {
        throw new InvalidArgumentException("Chỉ cho phép câu lệnh truy vấn SELECT.");
    }
    
    // Ngăn chặn các lệnh thay đổi dữ liệu hoặc khóa
    $banned = ['INSERT', 'UPDATE', 'DELETE', 'DROP', 'ALTER', 'TRUNCATE', 'REPLACE', 'CREATE', 'GRANT', 'REVOKE',
               'INTO OUTFILE', 'INTO DUMPFILE', 'LOAD_FILE', 'SLEEP', 'BENCHMARK', 'GET_LOCK', 'FOR UPDATE', 'LOCK IN SHARE MODE'];
    foreach ($banned as $b) {
        if (preg_match('/\b' . preg_quote($b, '/') . '\b/i', $sql)) {
            throw new InvalidArgumentException("SQL chứa từ khóa hoặc hàm bị cấm: " . $b);
        }
    }
    
    // Cấm truy vấn các bảng hệ thống và bảng tài khoản/phân quyền
    $forbiddenTables = ['admins', 'roles', 'permissions', 'user_roles', 'role_permissions', 'user_permissions', 'ai_jobs', 'information_schema', 'performance_schema', 'mysql', 'sys'];
    foreach ($forbiddenTables as $tab) {
        if (preg_match('/\b' . preg_quote($tab, '/') . '\b/i', $sql)) {
            throw new InvalidArgumentException("Không được phép truy vấn bảng hệ thống hoặc bảo mật: " . $tab);
        }
    }
    
    // Áp giới hạn LIMIT tối đa 200 dòng
    if (preg_match('/\bLIMIT\s+(\d+)/i', $sql, $m)) {
        $limit = (int)$m[1];
        if ($limit > 200) {
            $sql = preg_replace('/\bLIMIT\s+\d+/i', 'LIMIT 200', $sql);
        }
    } else {
        $sql .= " LIMIT 200";
    }
    
    return $sql;
}

function ai_execute_read_query(string $sql): array {
    $pdo = ai_db();
    try {
        $pdo->exec("SET TRANSACTION READ ONLY");
        $pdo->beginTransaction();
        $pdo->exec("SET SESSION max_execution_time=5000");
        $stmt = $pdo->prepare($sql);
        $stmt->execute();
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $pdo->commit();
        
        $columns = [];
        if (!empty($rows)) {
            $columns = array_keys($rows[0]);
        }
        return [
            'columns' => $columns,
            'rows' => $rows,
            'count' => count($rows),
        ];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw new RuntimeException("Lỗi thực thi SQL chỉ đọc: " . $e->getMessage());
    }
}
