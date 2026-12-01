<?php
date_default_timezone_set('Asia/Ho_Chi_Minh');

require_once __DIR__ . '/../src/config.php';
require_once __DIR__ . '/../src/db.php';
require_once __DIR__ . '/../src/ai_service.php';
require_once __DIR__ . '/../src/report_service.php';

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
        "- If the question CANNOT be answered using the allowed inventory tables/columns (e.g., out-of-scope topics, missing tables/columns, or non-inventory requests), output ONLY JSON: {\"sql\": \"\", \"not_found\": true, \"explanation\": \"Không có thông tin này trong dữ liệu truy vấn của hệ thống kho.\"}\n" .
        "- The 'explanation' field MUST be in natural Vietnamese (Tiếng Việt) summarizing what data was retrieved.\n" .
        "- Only generate SELECT queries. NO updates, inserts, deletes, drops, or comments.\n" .
        "- Only query allowed tables: categories, products, units, warehouses, warehouse_locations, product_lots, product_prices, inventory_documents, inventory_lines, stock_balances, stock_movements.\n" .
        "- For current stock, sum stock_balances.quantity.\n" .
        "- Table 'warehouses' has NO 'status' column. NEVER use or filter by w.status.\n" .
        "- Keep SELECT queries clean, concise, and do not repeat column names.\n" .
        "- If the user asks for a specific top N (e.g. Top 10), use that LIMIT (e.g. LIMIT 10); otherwise add LIMIT 200 (never exceed 200).\n" .
        "DATABASE SCHEMA & RULES:\n" . $schema;

    $ollamaRes = ai_ollama_json($question, $systemPrompt);
    $rawSql = trim((string)($ollamaRes['sql'] ?? ''));
    if (!empty($ollamaRes['not_found']) || $rawSql === '') {
        $resultPayload = [
            'sql' => '',
            'columns' => [],
            'rows' => [],
            'count' => 0,
            'not_found' => true,
            'explanation' => $ollamaRes['explanation'] ?? 'Không có thông tin này trong dữ liệu truy vấn của hệ thống kho.',
        ];
        $stmt = db()->prepare("UPDATE ai_jobs SET status='succeeded', result_json=:res, finished_at=NOW() WHERE id=:id");
        $stmt->execute([
            'res' => json_encode($resultPayload, JSON_UNESCAPED_UNICODE),
            'id' => $jobId,
        ]);
        return;
    }

    $validatedSql = ai_validate_select($rawSql);
    try {
        $queryResult = ai_execute_read_query($validatedSql);
    } catch (RuntimeException $sqlErr) {
        echo "[Worker] Job $jobId SQL lỗi ({$sqlErr->getMessage()}), đang nhờ AI sửa lại...\n";
        $fixPrompt = "Original question: $question\n" .
            "Your previous SQL failed:\n$validatedSql\n" .
            "MySQL error: {$sqlErr->getMessage()}\n" .
            "Fix the SQL query using ONLY exact column names and table aliases from the schema. If the question cannot be answered from the schema, return {\"sql\": \"\", \"not_found\": true, \"explanation\": \"Không có thông tin này trong dữ liệu truy vấn của hệ thống kho.\"}.";
        $ollamaRes = ai_ollama_json($fixPrompt, $systemPrompt);
        $rawSql = trim((string)($ollamaRes['sql'] ?? ''));
        if (!empty($ollamaRes['not_found']) || $rawSql === '') {
            $resultPayload = [
                'sql' => '',
                'columns' => [],
                'rows' => [],
                'count' => 0,
                'not_found' => true,
                'explanation' => $ollamaRes['explanation'] ?? 'Không có thông tin này trong dữ liệu truy vấn của hệ thống kho.',
            ];
            $stmt = db()->prepare("UPDATE ai_jobs SET status='succeeded', result_json=:res, finished_at=NOW() WHERE id=:id");
            $stmt->execute([
                'res' => json_encode($resultPayload, JSON_UNESCAPED_UNICODE),
                'id' => $jobId,
            ]);
            return;
        }
        $validatedSql = ai_validate_select($rawSql);
        try {
            $queryResult = ai_execute_read_query($validatedSql);
        } catch (RuntimeException $retryErr) {
            echo "[Worker] Job $jobId vẫn lỗi sau khi sửa ({$retryErr->getMessage()}), trả về thông báo không có trong truy vấn.\n";
            $resultPayload = [
                'sql' => $validatedSql,
                'columns' => [],
                'rows' => [],
                'count' => 0,
                'not_found' => true,
                'explanation' => 'Không có dữ liệu phù hợp trong truy vấn hoặc hệ thống chưa hỗ trợ câu hỏi này.',
            ];
            $stmt = db()->prepare("UPDATE ai_jobs SET status='succeeded', result_json=:res, finished_at=NOW() WHERE id=:id");
            $stmt->execute([
                'res' => json_encode($resultPayload, JSON_UNESCAPED_UNICODE),
                'id' => $jobId,
            ]);
            return;
        }
    }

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

function worker_report_chart(array $rows, string $labelColumn, string $valueColumn, int $limit = 6): string {
    if (!$rows) return "*Chưa có dữ liệu để vẽ biểu đồ.*\n";
    $max = max(array_map(static fn($row) => (float)($row[$valueColumn] ?? 0), $rows));
    if ($max <= 0) return "*Chưa có dữ liệu để vẽ biểu đồ.*\n";
    $lines = [];
    foreach (array_slice($rows, 0, $limit) as $row) {
        $value = (float)($row[$valueColumn] ?? 0);
        $barLength = max(1, (int)round(($value / $max) * 12));
        $label = trim((string)($row[$labelColumn] ?? ''));
        $label = str_replace(['|', "\r", "\n"], ['/', ' ', ' '], $label);
        $lines[] = '- **' . $label . '** · ' . str_repeat('▰', $barLength) . ' ' . number_format($value, 0, ',', '.');
    }
    return implode("\n", $lines) . "\n";
}

function worker_report_comparison_chart(array $rows, int $limit = 3): string {
    if (!$rows) return "*Chưa có dữ liệu để vẽ biểu đồ.*\n";
    $max = 0.0;
    foreach ($rows as $row) $max = max($max, (float)$row['current_quantity'], (float)$row['previous_quantity']);
    if ($max <= 0) return "*Chưa có dữ liệu để vẽ biểu đồ.*\n";
    $lines = [];
    foreach (array_slice($rows, 0, $limit) as $row) {
        $label = str_replace(['|', "\r", "\n"], ['/', ' ', ' '], $row['document_type'] . ' · ' . $row['unit_name']);
        $currentBar = str_repeat('▰', max(0, (int)round(((float)$row['current_quantity'] / $max) * 10)));
        $previousBar = str_repeat('▰', max(0, (int)round(((float)$row['previous_quantity'] / $max) * 10)));
        $lines[] = '- **' . $label . '** · Kỳ này ' . ($currentBar ?: '—') . ' ' . number_format((float)$row['current_quantity'], 0, ',', '.') .
            ' · Kỳ trước ' . ($previousBar ?: '—') . ' ' . number_format((float)$row['previous_quantity'], 0, ',', '.');
    }
    return implode("\n", $lines) . "\n";
}

function worker_write_report_csv(string $path, array $columns, array $rows, array $labels): void {
    $handle = fopen($path, 'wb');
    if (!$handle) throw new RuntimeException('Không thể tạo tệp CSV báo cáo.');
    fwrite($handle, "\xEF\xBB\xBF");
    fputcsv($handle, array_map(static fn($column) => $labels[$column] ?? $column, $columns), ',', '"', '\\');
    foreach ($rows as $row) {
        $values = array_map(static function($column) use ($row) {
            $value = $row[$column] ?? '';
            if (is_string($value) && preg_match('/^[=+@\\-\t\r]/', $value)) $value = "'" . $value;
            return $value;
        }, $columns);
        fputcsv($handle, $values, ',', '"', '\\');
    }
    fclose($handle);
}

function worker_report_query_set(string $slug, array $rawFilters): array {
    $filters = report_filters_normalize($rawFilters);
    $stockConditions = ['sb.quantity > 0'];
    $movementConditions = ["idoc.status = 'posted'"];
    $lowStockBalanceConditions = [];
    foreach ([['warehouse_id','wl.warehouse_id'],['category_id','p.category_id'],['unit_id','p.unit_id']] as [$key,$column]) {
        $id = (int)($filters[$key] ?? 0);
        if (!$id) continue;
        $stockConditions[] = $column . ' = ' . $id;
        if ($key === 'warehouse_id') $lowStockBalanceConditions[] = 'wl.warehouse_id = ' . $id;
        if ($key === 'unit_id') $movementConditions[] = 'il.unit_id = ' . $id;
        elseif ($key === 'category_id') $movementConditions[] = 'p.category_id = ' . $id;
        else $movementConditions[] = 'wl.warehouse_id = ' . $id;
    }
    $start = $filters['date_from'] . ' 00:00:00';
    $end = (new DateTimeImmutable($filters['date_to']))->modify('+1 day')->format('Y-m-d') . ' 00:00:00';
    $movementConditions[] = "idoc.document_date >= '{$start}'";
    $movementConditions[] = "idoc.document_date < '{$end}'";

    $stock = "SELECT w.code AS warehouse_code, w.name AS warehouse_name, u.code AS unit_code, u.name AS unit_name, COUNT(DISTINCT p.id) AS product_count, SUM(sb.quantity) AS total_quantity\n" .
        "FROM stock_balances sb JOIN products p ON p.id=sb.product_id JOIN units u ON u.id=p.unit_id\n" .
        "JOIN warehouse_locations wl ON wl.id=sb.location_id JOIN warehouses w ON w.id=wl.warehouse_id\n" .
        'WHERE ' . implode(' AND ', $stockConditions) . "\n" .
        "GROUP BY w.id,w.code,w.name,u.id,u.code,u.name ORDER BY w.name,u.name LIMIT 200";

    $movementFrom = "FROM inventory_documents idoc JOIN inventory_lines il ON il.document_id=idoc.id\n" .
        "JOIN products p ON p.id=il.product_id JOIN warehouse_locations wl ON wl.id=il.location_id\n";
    $movement = "SELECT DATE(idoc.document_date) AS report_date, CASE idoc.document_type WHEN 'receipt' THEN 'Nhập' ELSE 'Xuất' END AS document_type, il.unit_name AS unit_name, COUNT(DISTINCT idoc.id) AS document_count, SUM(il.quantity) AS total_quantity\n" .
        $movementFrom . 'WHERE ' . implode(' AND ', $movementConditions) . "\n" .
        "GROUP BY DATE(idoc.document_date),idoc.document_type,il.unit_name ORDER BY DATE(idoc.document_date),idoc.document_type,il.unit_name LIMIT 200";

    $summaryConditions = $movementConditions;
    $summary = "SELECT CASE idoc.document_type WHEN 'receipt' THEN 'Nhập' ELSE 'Xuất' END AS document_type, il.unit_name AS unit_name, COUNT(DISTINCT idoc.id) AS document_count, SUM(il.quantity) AS total_quantity\n" .
        $movementFrom . 'WHERE ' . implode(' AND ', $summaryConditions) . "\n" .
        "GROUP BY idoc.document_type,il.unit_name ORDER BY idoc.document_type,il.unit_name LIMIT 200";

    $duration = (int)(new DateTimeImmutable($filters['date_from']))->diff(new DateTimeImmutable($filters['date_to']))->days + 1;
    $previousStart = (new DateTimeImmutable($filters['date_from']))->modify('-' . $duration . ' days')->format('Y-m-d') . ' 00:00:00';
    $previousEnd = $start;
    $comparisonConditions = ["idoc.status='posted'", "idoc.document_date >= '{$previousStart}'", "idoc.document_date < '{$end}'"];
    foreach ([['warehouse_id','wl.warehouse_id'],['category_id','p.category_id'],['unit_id','il.unit_id']] as [$key,$column]) {
        $id = (int)($filters[$key] ?? 0);
        if ($id) $comparisonConditions[] = $column . ' = ' . $id;
    }
    $comparison = "SELECT CASE idoc.document_type WHEN 'receipt' THEN 'Nhập' ELSE 'Xuất' END AS document_type, il.unit_name AS unit_name,\n" .
        "COUNT(DISTINCT CASE WHEN idoc.document_date >= '{$start}' AND idoc.document_date < '{$end}' THEN idoc.id END) AS current_documents,\n" .
        "SUM(CASE WHEN idoc.document_date >= '{$start}' AND idoc.document_date < '{$end}' THEN il.quantity ELSE 0 END) AS current_quantity,\n" .
        "COUNT(DISTINCT CASE WHEN idoc.document_date >= '{$previousStart}' AND idoc.document_date < '{$previousEnd}' THEN idoc.id END) AS previous_documents,\n" .
        "SUM(CASE WHEN idoc.document_date >= '{$previousStart}' AND idoc.document_date < '{$previousEnd}' THEN il.quantity ELSE 0 END) AS previous_quantity\n" .
        $movementFrom . 'WHERE ' . implode(' AND ', $comparisonConditions) . "\n" .
        "GROUP BY idoc.document_type,il.unit_name ORDER BY idoc.document_type,il.unit_name LIMIT 200";

    $lowStock = "SELECT p.sku,p.name AS product_name,u.name AS unit_name,p.min_stock,COALESCE(b.current_quantity,0) AS stock_quantity\n" .
        "FROM products p JOIN units u ON u.id=p.unit_id\n" .
        "LEFT JOIN (SELECT sb.product_id,SUM(sb.quantity) AS current_quantity FROM stock_balances sb\n" .
        "JOIN warehouse_locations wl ON wl.id=sb.location_id";
    if ($lowStockBalanceConditions) $lowStock .= ' WHERE ' . implode(' AND ', $lowStockBalanceConditions);
    $lowStock .= " GROUP BY sb.product_id) b ON b.product_id=p.id\n";
    $lowStockConditions = ['p.status=1'];
    foreach ([['category_id','p.category_id'],['unit_id','p.unit_id']] as [$key,$column]) {
        $id = (int)($filters[$key] ?? 0);
        if ($id) $lowStockConditions[] = $column . '=' . $id;
    }
    $lowStock .= 'WHERE ' . implode(' AND ', $lowStockConditions) . "\n";
    $lowStock .= "AND COALESCE(b.current_quantity,0)<=p.min_stock ORDER BY current_quantity,p.name LIMIT 10";

    return [
        'filters'=>$filters,
        'main'=>$slug === 'ton_kho_theo_kho' ? $stock : $movement,
        'summary'=>$summary,
        'comparison'=>$comparison,
        'low_stock'=>$lowStock,
    ];
}

function worker_email_report_recipients(array $job, string $pdfFile, string $title): void {
    $recipientIds = array_values(array_unique(array_filter(array_map('intval', $job['payload']['recipients'] ?? []))));
    if (!empty($job['payload']['scheduled'])) $recipientIds[] = (int)$job['user_id'];
    $recipientIds = array_values(array_unique($recipientIds));
    if (!$recipientIds) return;
    $config = require __DIR__ . '/../src/config.php';
    $mailConfig = $config['mail'];
    if (empty($mailConfig['host']) || empty($mailConfig['from_email'])) {
        echo "[Report Worker] Chưa cấu hình SMTP; báo cáo được chia sẻ trong ứng dụng nhưng chưa gửi email.\n";
        return;
    }
    if (!class_exists('PHPMailer\\PHPMailer\\PHPMailer')) {
        echo "[Report Worker] Không có PHPMailer; bỏ qua email báo cáo.\n";
        return;
    }

    $placeholders = implode(',', array_fill(0, count($recipientIds), '?'));
    $stmt = db()->prepare("SELECT id,email,full_name FROM admins WHERE id IN ({$placeholders})");
    $stmt->execute($recipientIds);
    foreach ($stmt->fetchAll() as $recipient) {
        if (!permission_for_user((int)$recipient['id'], 'reports.view')) continue;
        try {
            $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
            $mail->isSMTP();
            $mail->Host = $mailConfig['host'];
            $mail->Port = (int)$mailConfig['port'];
            $mail->SMTPAuth = $mailConfig['username'] !== '';
            if ($mail->SMTPAuth) {
                $mail->Username = $mailConfig['username'];
                $mail->Password = $mailConfig['password'];
            }
            if (in_array($mailConfig['encryption'], ['tls','ssl'], true)) $mail->SMTPSecure = $mailConfig['encryption'];
            $mail->CharSet = 'UTF-8';
            $mail->setFrom($mailConfig['from_email'], $mailConfig['from_name']);
            $mail->addAddress($recipient['email'], $recipient['full_name'] ?: $recipient['email']);
            $mail->Subject = $title;
            $mail->Body = "Báo cáo kho định kỳ đã sẵn sàng. Tệp PDF được đính kèm; bạn cũng có thể đăng nhập ứng dụng để xem PDF, Markdown và CSV.";
            $mail->addAttachment($pdfFile, basename($pdfFile));
            $mail->send();
        } catch (Throwable $e) {
            echo '[Report Worker] Không gửi được email cho user ' . (int)$recipient['id'] . ': ' . $e->getMessage() . "\n";
        }
    }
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
    $pdfMarkdown = $markdown;

    $querySet = worker_report_query_set($slug, $job['payload']['filters'] ?? []);
    $filters = $querySet['filters'];
    $exec = ai_execute_read_query(ai_validate_select($querySet['main']));
    $comparisonExec = !empty($filters['compare_period']) && $slug === 'xuat_nhap_thang'
        ? ai_execute_read_query(ai_validate_select($querySet['comparison'])) : null;
    if ($comparisonExec) {
        foreach ($comparisonExec['rows'] as &$comparisonRow) {
            $current = (float)$comparisonRow['current_quantity'];
            $previous = (float)$comparisonRow['previous_quantity'];
            $comparisonRow['delta_quantity'] = $current - $previous;
            $comparisonRow['change_percent'] = $previous > 0
                ? number_format((($current - $previous) / $previous) * 100, 1, ',', '.') . '%'
                : ($current > 0 ? 'Mới' : '0%');
        }
        unset($comparisonRow);
        if ($comparisonExec['rows']) {
            $comparisonExec['columns'][] = 'delta_quantity';
            $comparisonExec['columns'][] = 'change_percent';
        }
    }
    $pdfExec = $slug === 'xuat_nhap_thang'
        ? ai_execute_read_query(ai_validate_select($querySet['summary']))
        : $exec;
    $labels = [
        'warehouse_code'=>'Mã kho','warehouse_name'=>'Kho','unit_code'=>'Mã đơn vị','unit_name'=>'Đơn vị',
        'product_count'=>'Số mặt hàng','total_quantity'=>$slug === 'ton_kho_theo_kho' ? 'Tổng tồn' : 'Tổng số lượng',
        'report_date'=>'Ngày','document_type'=>'Loại phiếu','document_count'=>'Số phiếu',
        'current_documents'=>'Số phiếu kỳ này','current_quantity'=>'Số lượng kỳ này',
        'previous_documents'=>'Số phiếu kỳ trước','previous_quantity'=>'Số lượng kỳ trước',
        'delta_quantity'=>'Chênh lệch','change_percent'=>'Thay đổi',
        'sku'=>'Mã hàng','product_name'=>'Sản phẩm','min_stock'=>'Mức cảnh báo','stock_quantity'=>'Tồn hiện tại',
    ];
    $renderTable = static function(array $result, ?int $rowLimit = null) use ($labels): string {
        if (empty($result['rows'])) return "*Không có dữ liệu trong kỳ báo cáo.*\n";
        $columns = $result['columns'];
        $table = '| ' . implode(' | ', array_map(static fn($column) => $labels[$column] ?? $column, $columns)) . " |\n";
        $table .= '| ' . implode(' | ', array_fill(0, count($columns), '---')) . " |\n";
        foreach ($result['rows'] as $rowIndex=>$row) {
            if ($rowLimit !== null && $rowIndex >= $rowLimit) break;
            $cells = [];
            foreach ($columns as $column) {
                $value = $row[$column] ?? '';
                if (is_numeric($value) && !in_array($column, ['sku','warehouse_code','unit_code'], true)) {
                    $value = number_format((float)$value, 0, ',', '.');
                } elseif ($column === 'report_date' && $value !== '') {
                    $date = DateTime::createFromFormat('Y-m-d', (string)$value);
                    $value = $date ? $date->format('d/m/Y') : $value;
                }
                $cells[] = str_replace(["\\", '|', "\r", "\n"], ["\\\\", '\\|', ' ', ' '], (string)$value);
            }
            $table .= '| ' . implode(' | ', $cells) . " |\n";
        }
        if ($rowLimit !== null && count($result['rows']) > $rowLimit) {
            $table .= "\n*PDF chỉ hiển thị {$rowLimit} dòng đầu; tải Markdown hoặc CSV để xem toàn bộ kết quả.*\n";
        }
        return $table;
    };

    $filterSummary = [];
    foreach ([['warehouse_id','Kho','warehouses'],['category_id','Nhóm hàng','categories'],['unit_id','Đơn vị','units']] as [$key,$label,$table]) {
        if (empty($filters[$key])) continue;
        $stmt = db()->prepare("SELECT " . ($table === 'categories' ? 'name' : "CONCAT(code,' · ',name)") . " FROM {$table} WHERE id=?");
        $stmt->execute([(int)$filters[$key]]);
        $filterSummary[] = $label . ': ' . (string)$stmt->fetchColumn();
    }
    $filterSummary[] = $slug === 'xuat_nhap_thang'
        ? 'Kỳ: ' . $filters['date_from'] . ' – ' . $filters['date_to']
        : 'Tồn tại thời điểm tạo báo cáo';
    $filterText = implode(' · ', $filterSummary);
    $markdown = str_replace('{{filters_summary}}', $filterText, $markdown);
    $pdfMarkdown = str_replace('{{filters_summary}}', $filterText, $pdfMarkdown);
    $markdown = preg_replace('/<!--\s*ai-query:.*?-->/', $renderTable($exec), $markdown, 1);
    $pdfMarkdown = preg_replace('/<!--\s*ai-query:.*?-->/', $renderTable($pdfExec, 12), $pdfMarkdown, 1);

    if ($slug === 'ton_kho_theo_kho') {
        $chartRows = array_map(static function($row) {
            $row['chart_label'] = $row['warehouse_name'] . ' · ' . $row['unit_name'];
            return $row;
        }, $exec['rows']);
        $chart = worker_report_chart($chartRows, 'chart_label', 'total_quantity');
        $markdown = str_replace('<!-- report-chart -->', $chart, $markdown);
        $pdfMarkdown = str_replace('<!-- report-chart -->', worker_report_chart($chartRows, 'chart_label', 'total_quantity', 4), $pdfMarkdown);
        $lowStockExec = ai_execute_read_query(ai_validate_select($querySet['low_stock']));
        $lowStockTable = $renderTable($lowStockExec, 10);
        $markdown = str_replace('<!-- report-low-stock -->', $lowStockTable, $markdown);
        $pdfMarkdown = str_replace('<!-- report-low-stock -->', $renderTable($lowStockExec, 5), $pdfMarkdown);
    } else {
        $comparisonTable = $comparisonExec ? $renderTable($comparisonExec) : '*Bật tùy chọn so sánh kỳ để xem đối chiếu.*' . "\n";
        $pdfComparisonTable = $comparisonExec ? $renderTable($comparisonExec, 8) : $comparisonTable;
        $markdown = str_replace('<!-- report-comparison -->', $comparisonTable, $markdown);
        $pdfMarkdown = str_replace('<!-- report-comparison -->', $pdfComparisonTable, $pdfMarkdown);
        $chartSource = $comparisonExec ?? $pdfExec;
        $chartRows = [];
        foreach ($chartSource['rows'] as $row) {
            $row['chart_label'] = ($row['document_type'] ?? '') . ' · ' . ($row['unit_name'] ?? '');
            $row['chart_value'] = (float)($row['current_quantity'] ?? $row['total_quantity'] ?? 0);
            $chartRows[] = $row;
        }
        $chart = $comparisonExec
            ? worker_report_comparison_chart($comparisonExec['rows'])
            : worker_report_chart($chartRows, 'chart_label', 'chart_value', 4);
        $markdown = str_replace('<!-- report-chart -->', $chart, $markdown);
        $pdfChart = $comparisonExec ? worker_report_comparison_chart($comparisonExec['rows'], 2) : $chart;
        $pdfMarkdown = str_replace('<!-- report-chart -->', $pdfChart, $pdfMarkdown);
    }

    $config = require __DIR__ . '/../src/config.php';
    $exportDir = rtrim($config['reports']['dir'] ?? dirname(__DIR__, 2) . '/reports/exports', '/\\');
    if (!is_dir($exportDir)) {
        mkdir($exportDir, 0777, true);
    }

    $mdFile = "{$exportDir}/{$jobId}.md";
    if (file_put_contents($mdFile, $markdown) === false) {
        throw new RuntimeException('Không thể ghi báo cáo Markdown vào thư mục export.');
    }
    $csvFile = "{$exportDir}/{$jobId}.csv";
    worker_write_report_csv($csvFile, $exec['columns'], $exec['rows'], $labels);

    // Sinh file PDF
    $pdfFile = "{$exportDir}/{$jobId}.pdf";
    $titles = [
        'ton_kho_theo_kho' => 'Báo cáo tồn kho theo kho',
        'xuat_nhap_thang' => 'Báo cáo nhập xuất theo kỳ',
    ];
    if ($slug === 'xuat_nhap_thang') {
        $pdfMarkdown = str_replace(
            '## Chi tiết theo ngày, loại phiếu và đơn vị',
            '## Tổng hợp trong kỳ theo loại phiếu và đơn vị',
            $pdfMarkdown
        );
    }
    worker_render_pdf($pdfMarkdown, $pdfFile, $titles[$slug] ?? 'Báo cáo kho', $generatedAt);

    $stmt = db()->prepare("UPDATE ai_jobs SET status='succeeded', result_markdown=:md, finished_at=NOW() WHERE id=:id");
    $stmt->execute([
        'md' => $markdown,
        'id' => $jobId,
    ]);
    worker_email_report_recipients($job, $pdfFile, $titles[$slug] ?? 'Báo cáo kho');
}

function worker_render_pdf(string $markdown, string $pdfFile, string $title, string $generatedAt = ''): void {
    if (!class_exists('Dompdf\\Dompdf')) {
        throw new RuntimeException('Không có Dompdf. Hãy cài dependency bằng Composer rồi khởi động lại worker.');
    }
    // Chuyển markdown sang HTML
    $htmlBody = "";
    if (class_exists('ParsedownExtra')) {
        $parsedown = new ParsedownExtra();
        $parsedown->setSafeMode(true);
        $htmlBody = $parsedown->text($markdown);
    } elseif (class_exists('Parsedown')) {
        $parsedown = new Parsedown();
        $parsedown->setSafeMode(true);
        $htmlBody = $parsedown->text($markdown);
    } else {
        // Fallback đơn giản chuyển đổi markdown sang HTML cơ bản
        $htmlBody = nl2br(htmlspecialchars($markdown));
    }

    $fullHtml = '<!DOCTYPE html><html><head><meta charset="UTF-8"><title>' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '</title>' .
        '<style>' .
        '@page { size: A4 landscape; margin: 12mm 12mm 16mm; }' .
        'body { font-family: "DejaVu Sans", sans-serif; font-size: 8.5pt; color: #172033; line-height: 1.35; margin: 0; }' .
        '.report-top { border-bottom: 2px solid #2563eb; padding: 0 0 6px; margin-bottom: 12px; }' .
        '.brand { color: #64748b; font-size: 7pt; font-weight: bold; letter-spacing: 1px; text-transform: uppercase; }' .
        '.report-type { float: right; color: #1d4ed8; font-size: 7pt; font-weight: bold; }' .
        'h1 { color: #123b7a; font-size: 17pt; margin: 0 0 5px; padding: 0 0 5px; border-bottom: 1px solid #dbe5f2; page-break-after: avoid; }' .
        'h2 { color: #1d4ed8; font-size: 11pt; margin: 11px 0 5px; padding-bottom: 3px; border-bottom: 1px solid #dbe5f2; }' .
        'h3 { color: #334155; font-size: 9pt; margin: 8px 0 4px; }' .
        'p { margin: 3px 0 6px; }' .
        'table { width: 100%; border-collapse: collapse; margin: 7px 0 9px; }' .
        'thead { display: table-header-group; }' .
        'th, td { border: 1px solid #d5deea; padding: 4px 6px; text-align: left; font-size: 7.5pt; word-wrap: break-word; }' .
        'th { background-color: #eaf1fb; color: #123b7a; font-weight: bold; }' .
        'tr { page-break-inside: avoid; }' .
        'tr:nth-child(even) td { background-color: #f7f9fc; }' .
        'ul { margin: 4px 0 7px; padding-left: 18px; page-break-inside: avoid; }' .
        'li { margin: 2px 0; }' .
        'blockquote { margin: 6px 0; padding: 5px 8px; background: #fff7ed; border-left: 3px solid #f59e0b; color: #7c2d12; }' .
        '.report-top { page-break-inside: avoid; }' .
        '</style></head><body>' .
        '<div class="report-top"><span class="report-type">BÁO CÁO NỘI BỘ</span><div class="brand">PHP Admin · Quản trị kho</div></div>' .
        $htmlBody .
        '</body></html>';

    $dompdf = new \Dompdf\Dompdf([
            'isHtml5ParserEnabled' => true,
            'isRemoteEnabled' => false,
            'defaultFont' => 'DejaVu Sans'
        ]);
    $dompdf->loadHtml($fullHtml, 'UTF-8');
    $dompdf->setPaper('A4', 'landscape');
    $dompdf->render();
    $font = $dompdf->getFontMetrics()->getFont('DejaVu Sans', 'normal');
    $dompdf->getCanvas()->page_text(40, 570, 'Tạo lúc ' . $generatedAt . ' · Tài liệu nội bộ', $font, 8, [100, 116, 139]);
    $dompdf->getCanvas()->page_text(740, 570, 'Trang {PAGE_NUM}/{PAGE_COUNT}', $font, 8, [100, 116, 139]);
    $pdf = $dompdf->output();
    if (strncmp($pdf, '%PDF-', 5) !== 0) {
        throw new RuntimeException('Dompdf không tạo được nội dung PDF hợp lệ.');
    }
    if (file_put_contents($pdfFile, $pdf) === false) {
        throw new RuntimeException('Không thể ghi tệp PDF vào thư mục export.');
    }
}

// Chế độ chạy liên tục của Worker
$config = require __DIR__ . '/../src/config.php';
$r = $config['rabbitmq'];

function worker_drain_queued_db(): void {
    try {
        while (true) {
            $stmt = db()->query("SELECT id FROM ai_jobs WHERE status='queued' ORDER BY created_at ASC LIMIT 1");
            $row = $stmt->fetch();
            if (!$row) break;
            worker_process_job($row['id']);
        }
    } catch (Throwable $e) {
        echo "[Worker Polling Error] " . $e->getMessage() . "\n";
    }
}

while (true) {
    // Xử lý các job tồn đọng trong DB trước khi lắng nghe queue
    worker_drain_queued_db();

    if (class_exists('PhpAmqpLib\Connection\AMQPStreamConnection')) {
        try {
            $connection = new \PhpAmqpLib\Connection\AMQPStreamConnection($r['host'], $r['port'], $r['user'], $r['password']);
            $channel = $connection->channel();
            $channel->queue_declare($r['queue'], false, true, false, false);
            $channel->basic_qos(null, 1, null);

            echo "[Report Worker] Đã kết nối RabbitMQ ({$r['host']}:{$r['port']}), queue: {$r['queue']}\n";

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
            echo "[Report Worker] Mất kết nối RabbitMQ ({$e->getMessage()}). Thử lại sau 3s...\n";
        }
    }
    sleep(3);
}
