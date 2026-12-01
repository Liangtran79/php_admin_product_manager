<?php
require_once __DIR__ . '/permission_repository.php';
require_once __DIR__ . '/ai_service.php';

function report_filter_options(): array {
    return [
        'warehouses' => db()->query('SELECT id,code,name FROM warehouses ORDER BY name')->fetchAll(),
        'categories' => db()->query('SELECT id,name FROM categories WHERE status=1 ORDER BY name')->fetchAll(),
        'units' => db()->query('SELECT id,code,name FROM units ORDER BY name')->fetchAll(),
    ];
}

function report_filters_normalize(array $input): array {
    $filters = [];
    foreach (['warehouse_id'=>'warehouses','category_id'=>'categories','unit_id'=>'units'] as $key=>$table) {
        $value = trim((string)($input[$key] ?? ''));
        if ($value === '' || $value === '0') {
            $filters[$key] = 0;
            continue;
        }
        $id = filter_var($value, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
        if ($id === false) throw new InvalidArgumentException('Bộ lọc báo cáo không hợp lệ.');
        $check = db()->prepare("SELECT 1 FROM {$table} WHERE id=?");
        $check->execute([$id]);
        if (!$check->fetchColumn()) throw new InvalidArgumentException('Giá trị bộ lọc không còn tồn tại.');
        $filters[$key] = (int)$id;
    }

    $from = trim((string)($input['date_from'] ?? ''));
    $to = trim((string)($input['date_to'] ?? ''));
    $today = new DateTimeImmutable('today');
    if ($from === '') $from = $today->modify('first day of this month')->format('Y-m-d');
    if ($to === '') $to = $today->format('Y-m-d');
    foreach (['date_from'=>$from,'date_to'=>$to] as $name=>$value) {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        if (!$date || $date->format('Y-m-d') !== $value) throw new InvalidArgumentException('Khoảng ngày báo cáo không hợp lệ.');
    }
    if ($from > $to) throw new InvalidArgumentException('Ngày bắt đầu phải trước hoặc bằng ngày kết thúc.');
    $days = (int)(new DateTimeImmutable($from))->diff(new DateTimeImmutable($to))->days;
    if ($days > 365) throw new InvalidArgumentException('Khoảng ngày báo cáo tối đa là 366 ngày.');
    $filters['date_from'] = $from;
    $filters['date_to'] = $to;
    $filters['compare_period'] = !empty($input['compare_period']) && (string)$input['compare_period'] !== '0';
    return $filters;
}

function report_recipients_normalize($values, int $ownerId): array {
    if (!is_array($values)) throw new InvalidArgumentException('Danh sách người nhận không hợp lệ.');
    $recipients = [];
    foreach ($values as $value) {
        $id = filter_var($value, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
        if ($id === false) throw new InvalidArgumentException('Tài khoản nhận báo cáo không hợp lệ.');
        if ($id === $ownerId) continue;
        if (!permission_for_user((int)$id, 'reports.view')) {
            throw new InvalidArgumentException('Chỉ có thể chia sẻ báo cáo với tài khoản đang có quyền xem báo cáo.');
        }
        $recipients[] = (int)$id;
    }
    return array_values(array_unique($recipients));
}

function report_users_with_access(int $excludeUserId = 0): array {
    $users = db()->query('SELECT id,username,full_name,email FROM admins ORDER BY full_name,username')->fetchAll();
    return array_values(array_filter($users, static fn($user) =>
        (int)$user['id'] !== $excludeUserId && permission_for_user((int)$user['id'], 'reports.view')
    ));
}

function report_job_visible_to_user(array $job, int $userId): bool {
    if ((int)$job['user_id'] === $userId) return true;
    if (($job['job_type'] ?? '') !== 'report' || !permission_for_user($userId, 'reports.view')) return false;
    $recipients = $job['payload']['recipients'] ?? [];
    return in_array($userId, array_map('intval', is_array($recipients) ? $recipients : []), true);
}

function report_jobs_for_user(int $userId, int $limit = 30): array {
    $limit = max(1, min(100, $limit));
    $stmt = db()->prepare("SELECT * FROM ai_jobs WHERE job_type='report'
        AND (user_id=:owner OR JSON_CONTAINS(payload, CAST(:recipient AS JSON), '$.recipients'))
        ORDER BY created_at DESC LIMIT {$limit}");
    $stmt->execute(['owner'=>$userId, 'recipient'=>(string)$userId]);
    $jobs = $stmt->fetchAll();
    foreach ($jobs as &$job) {
        $job['payload'] = json_decode($job['payload'] ?? '{}', true) ?: [];
        $job['result_json'] = json_decode($job['result_json'] ?? '{}', true) ?: null;
    }
    unset($job);
    return array_values(array_filter($jobs, static fn($job) => report_job_visible_to_user($job, $userId)));
}

function report_schedules_for_user(int $userId): array {
    $stmt = db()->prepare('SELECT * FROM report_schedules WHERE user_id=? ORDER BY created_at DESC');
    $stmt->execute([$userId]);
    $schedules = $stmt->fetchAll();
    foreach ($schedules as &$schedule) {
        $schedule['filters'] = json_decode($schedule['filters'] ?? '{}', true) ?: [];
        $schedule['recipients'] = json_decode($schedule['recipients'] ?? '[]', true) ?: [];
    }
    unset($schedule);
    return $schedules;
}

function report_next_monthly_run(int $day, ?DateTimeImmutable $from = null): DateTimeImmutable {
    $from = $from ?? new DateTimeImmutable('now');
    $next = $from->modify('first day of next month')->setTime(8, 0);
    return $next->setDate((int)$next->format('Y'), (int)$next->format('m'), min(28, max(1, $day)));
}

function report_schedule_create(int $userId, string $template, array $filters, array $recipients, int $day): int {
    if (!in_array($template, ['ton_kho_theo_kho','xuat_nhap_thang'], true)) {
        throw new InvalidArgumentException('Mẫu báo cáo định kỳ không hợp lệ.');
    }
    if ($day < 1 || $day > 28) throw new InvalidArgumentException('Ngày chạy định kỳ phải từ 1 đến 28.');
    $nextRun = report_next_monthly_run($day);
    $stmt = db()->prepare('INSERT INTO report_schedules(user_id,template_slug,cadence,run_day,filters,recipients,next_run_at,is_active,created_at)
        VALUES(?,?,\'monthly\',?,?,?,?,1,NOW())');
    $stmt->execute([
        $userId, $template, $day,
        json_encode($filters, JSON_UNESCAPED_UNICODE),
        json_encode($recipients, JSON_UNESCAPED_UNICODE),
        $nextRun->format('Y-m-d H:i:s'),
    ]);
    return (int)db()->lastInsertId();
}

function report_schedule_delete(int $scheduleId, int $userId): void {
    $stmt = db()->prepare('DELETE FROM report_schedules WHERE id=? AND user_id=?');
    $stmt->execute([$scheduleId, $userId]);
    if ($stmt->rowCount() !== 1) throw new InvalidArgumentException('Không tìm thấy lịch báo cáo của bạn.');
}
