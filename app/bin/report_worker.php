<?php
date_default_timezone_set('Asia/Ho_Chi_Minh');

require_once __DIR__ . '/../src/config.php';
require_once __DIR__ . '/../src/db.php';
require_once __DIR__ . '/../src/ai_service.php';

if (file_exists(__DIR__ . '/../vendor/autoload.php')) {
    require_once __DIR__ . '/../vendor/autoload.php';
}

echo "[Report Worker] Worker đã khởi động, chờ tác vụ...\n";

function worker_process_job(string $jobId): void {
    $job = ai_job_find($jobId);
    if (!$job) {
        echo "[Worker] Không tìm thấy job $jobId\n";
        return;
    }
    if ($job['status'] !== 'queued') {
        echo "[Worker] Job $jobId không ở trạng thái queued (hiện tại: {$job['status']})\n";
        return;
    }

    echo "[Worker] Bắt đầu xử lý job $jobId ({$job['job_type']})...\n";
    $pdo = db();
    $stmt = $pdo->prepare("UPDATE ai_jobs SET status='running', started_at=NOW() WHERE id=:id");
    $stmt->execute(['id' => $jobId]);

    try {
        if ($job['job_type'] === 'question') {
            worker_handle_question($jobId, $job);
        } elseif ($job['job_type'] === 'report') {
            worker_handle_report($jobId, $job);
        } else {
            throw new InvalidArgumentException("Loại tác vụ không hợp lệ: " . $job['job_type']);
        }
        echo "[Worker] Hoàn tất job $jobId thành công!\n";
    } catch (Throwable $e) {
        echo "[Worker] LỖI xử lý job $jobId: " . $e->getMessage() . "\n";
        $stmt = $pdo->prepare("UPDATE ai_jobs SET status='failed', error_message=:err, finished_at=NOW() WHERE id=:id");
        $stmt->execute([
            'err' => mb_substr($e->getMessage(), 0, 500),
            'id' => $jobId,
        ]);
    }
}

function worker_handle_question(string $jobId, array $job): void {
    $question = trim($job['payload']['question'] ?? '');
    if ($question === '') {
        throw new InvalidArgumentException("Câu hỏi trống.");
    }

    $schema = ai_retrieve_schema_context($question);
    $systemPrompt = "You are a professional MySQL data assistant for an inventory warehouse system.\n" .
        "Your task is to generate ONE standard MySQL 8 SELECT query to answer the user's question.\n" .
        "STRICT RULES:\n" .
        "- Output ONLY JSON: {\"sql\": \"SELECT ...\", \"explanation\": \"Tóm tắt câu trả lời bằng tiếng Việt cho quản lý kho\"}\n" .
        "- The 'explanation' field MUST be in natural Vietnamese (Tiếng Việt) summarizing what data was retrieved.\n" .
        "- Only generate SELECT queries. NO updates, inserts, deletes, drops, or comments.\n" .
        "- Only query allowed tables: categories, products, units, warehouses, warehouse_locations, product_lots, product_prices, inventory_documents, inventory_lines, stock_balances, stock_movements.\n" .
        "- For current stock, sum stock_balances.quantity.\n" .
        "- Always add LIMIT 200.\n" .
        "DATABASE SCHEMA & RULES:\n" . $schema;

    $ollamaRes = ai_ollama_json($question, $systemPrompt);
    $rawSql = $ollamaRes['sql'] ?? '';
    if (empty($rawSql)) {
        throw new RuntimeException("Ollama không sinh được câu lệnh SQL hợp lệ.");
    }

    $validatedSql = ai_validate_select($rawSql);
    $queryResult = ai_execute_read_query($validatedSql);

    $resultPayload = [
        'sql' => $validatedSql,
        'columns' => $queryResult['columns'],
        'rows' => $queryResult['rows'],
        'count' => $queryResult['count'],
        'explanation' => $ollamaRes['explanation'] ?? '',
    ];

    $stmt = db()->prepare("UPDATE ai_jobs SET status='succeeded', result_json=:res, finished_at=NOW() WHERE id=:id");
    $stmt->execute([
        'res' => json_encode($resultPayload, JSON_UNESCAPED_UNICODE),
        'id' => $jobId,
    ]);
}

function worker_handle_report(string $jobId, array $job): void {
    $slug = trim($job['payload']['template'] ?? 'ton_kho_theo_kho');
    if (!preg_match('/^[a-z0-9_-]+$/', $slug)) {
        throw new InvalidArgumentException("Tên mẫu báo cáo không hợp lệ.");
    }

    $templatePath = dirname(__DIR__, 2) . "/reports/templates/{$slug}.md";
    if (!file_exists($templatePath)) {
        throw new InvalidArgumentException("Không tìm thấy file mẫu báo cáo: {$slug}.md");
    }

    $templateContent = file_get_contents($templatePath);
    $generatedAt = date('d/m/Y H:i:s');
    $markdown = str_replace('{{generated_at}}', $generatedAt, $templateContent);

    // Tìm và xử lý tất cả các marker <!-- ai-query: ... -->
    $pattern = '/<!--\s*ai-query:\s*(.*?)\s*-->/s';
    if (preg_match_all($pattern, $markdown, $matches, PREG_SET_ORDER)) {
        $schema = ai_retrieve_schema_context("Báo cáo tổng hợp số liệu kho");
        $systemPrompt = "You are a MySQL report expert for an inventory system.\n" .
            "Generate ONE SELECT query in JSON format {\"sql\": \"SELECT ...\"} to satisfy the report requirement.\n" .
            "Only allowed tables: categories, products, units, warehouses, warehouse_locations, product_lots, product_prices, inventory_documents, inventory_lines, stock_balances, stock_movements.\n" .
            "- For stock summaries, join stock_balances, products, warehouses, warehouse_locations, units.\n" .
            "- Group cleanly with informative aliases in Vietnamese or English.\n" .
            "- Output valid JSON only.\n" .
            "SCHEMA:\n" . $schema;

        foreach ($matches as $match) {
            $fullMarker = $match[0];
            $queryPrompt = $match[1];

            try {
                $aiRes = ai_ollama_json($queryPrompt, $systemPrompt);
                $sql = ai_validate_select($aiRes['sql'] ?? '');
                $exec = ai_execute_read_query($sql);

                // Render bảng Markdown
                $mdTable = "```sql\n-- Truy vấn tự động:\n" . $sql . "\n```\n\n";
                if (empty($exec['rows'])) {
                    $mdTable .= "*Không có dữ liệu phát sinh.*\n";
                } else {
                    $cols = $exec['columns'];
                    $mdTable .= "| " . implode(" | ", $cols) . " |\n";
                    $mdTable .= "| " . implode(" | ", array_fill(0, count($cols), "---")) . " |\n";
                    foreach ($exec['rows'] as $row) {
                        $escapedRow = array_map(function($v) {
                            return str_replace(['|', "\n"], ['\\|', ' '], (string)($v ?? ''));
                        }, array_values($row));
                        $mdTable .= "| " . implode(" | ", $escapedRow) . " |\n";
                    }
                    $mdTable .= "\n*Tổng số dòng: " . count($exec['rows']) . "*\n";
                }

                $markdown = str_replace($fullMarker, $mdTable, $markdown);
            } catch (Throwable $ex) {
                $markdown = str_replace($fullMarker, "> [!WARNING]\n> Không thể truy vấn phần này: " . htmlspecialchars($ex->getMessage()), $markdown);
            }
        }
    }

    $exportDir = dirname(__DIR__, 2) . "/reports/exports";
    if (!is_dir($exportDir)) {
        mkdir($exportDir, 0777, true);
    }

    $mdFile = "{$exportDir}/{$jobId}.md";
    file_put_contents($mdFile, $markdown);

    // Sinh file PDF
    $pdfFile = "{$exportDir}/{$jobId}.pdf";
    worker_render_pdf($markdown, $pdfFile, "Báo cáo: {$slug}");

    $stmt = db()->prepare("UPDATE ai_jobs SET status='succeeded', result_markdown=:md, finished_at=NOW() WHERE id=:id");
    $stmt->execute([
        'md' => $markdown,
        'id' => $jobId,
    ]);
}

function worker_render_pdf(string $markdown, string $pdfFile, string $title): void {
    // Chuyển markdown sang HTML
    $htmlBody = "";
    if (class_exists('ParsedownExtra')) {
        $parsedown = new ParsedownExtra();
        $htmlBody = $parsedown->text($markdown);
    } elseif (class_exists('Parsedown')) {
        $parsedown = new Parsedown();
        $htmlBody = $parsedown->text($markdown);
    } else {
        // Fallback đơn giản chuyển đổi markdown sang HTML cơ bản
        $htmlBody = nl2br(htmlspecialchars($markdown));
    }

    $fullHtml = '<!DOCTYPE html><html><head><meta charset="UTF-8"><title>' . htmlspecialchars($title) . '</title>' .
        '<style>' .
        'body { font-family: "DejaVu Sans", sans-serif; font-size: 11pt; color: #1f2937; margin: 20px; line-height: 1.5; }' .
        'h1 { color: #1e40af; border-bottom: 2px solid #3b82f6; padding-bottom: 8px; }' .
        'h2 { color: #1e3a8a; margin-top: 24px; border-bottom: 1px solid #cbd5e1; padding-bottom: 4px; }' .
        'table { width: 100%; border-collapse: collapse; margin: 16px 0; }' .
        'th, td { border: 1px solid #cbd5e1; padding: 7px 10px; text-align: left; font-size: 10pt; }' .
        'th { background-color: #f1f5f9; font-weight: bold; }' .
        'tr:nth-child(even) { background-color: #f8fafc; }' .
        'pre, code { background: #f1f5f9; padding: 4px 6px; font-size: 9pt; border-radius: 4px; font-family: monospace; }' .
        'pre { padding: 10px; overflow-x: auto; white-space: pre-wrap; }' .
        '.footer { margin-top: 30px; font-size: 9pt; color: #64748b; border-top: 1px solid #e2e8f0; padding-top: 8px; }' .
        '</style></head><body>' .
        $htmlBody .
        '<div class="footer">Báo cáo kho tự động · Hệ thống Quản trị Kho PHP Admin</div>' .
        '</body></html>';

    if (class_exists('Dompdf\Dompdf')) {
        $dompdf = new \Dompdf\Dompdf([
            'isHtml5ParserEnabled' => true,
            'isRemoteEnabled' => true,
            'defaultFont' => 'DejaVu Sans'
        ]);
        $dompdf->loadHtml($fullHtml, 'UTF-8');
        $dompdf->setPaper('A4', 'landscape');
        $dompdf->render();
        file_put_contents($pdfFile, $dompdf->output());
    } else {
        // Fallback: lưu HTML file nếu chưa có Dompdf
        file_put_contents($pdfFile, $fullHtml);
    }
}

// Chế độ chạy liên tục của Worker
$config = require __DIR__ . '/../src/config.php';
$r = $config['rabbitmq'];

// Thử lắng nghe từ RabbitMQ nếu thư viện và kết nối sẵn sàng
$useRabbitMQ = false;
if (class_exists('PhpAmqpLib\Connection\AMQPStreamConnection')) {
    try {
        $connection = new \PhpAmqpLib\Connection\AMQPStreamConnection($r['host'], $r['port'], $r['user'], $r['password']);
        $channel = $connection->channel();
        $channel->queue_declare($r['queue'], false, true, false, false);
        $channel->basic_qos(null, 1, null);
        
        echo "[Report Worker] Đã kết nối RabbitMQ ({$r['host']}:{$r['port']}), queue: {$r['queue']}\n";
        $useRabbitMQ = true;

        $callback = function($msg) {
            $jobId = trim($msg->body);
            worker_process_job($jobId);
            $msg->ack();
        };

        $channel->basic_consume($r['queue'], '', false, false, false, false, $callback);
        while ($channel->is_consuming()) {
            $channel->wait();
        }
    } catch (Throwable $e) {
        echo "[Report Worker] Không thể kết nối RabbitMQ ({$e->getMessage()}). Chuyển sang chế độ DB Polling...\n";
    }
}

// Fallback: DB Polling loop nếu RabbitMQ chưa chạy
while (true) {
    try {
        $stmt = db()->query("SELECT id FROM ai_jobs WHERE status='queued' ORDER BY created_at ASC LIMIT 1");
        $row = $stmt->fetch();
        if ($row) {
            worker_process_job($row['id']);
        }
    } catch (Throwable $e) {
        echo "[Worker Polling Error] " . $e->getMessage() . "\n";
    }
    sleep(2);
}
