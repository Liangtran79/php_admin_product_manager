<?php
date_default_timezone_set('Asia/Ho_Chi_Minh');
require_once __DIR__ . '/../src/report_service.php';

function report_scheduler_run_due(): void {
    $pdo = db();
    $ids = $pdo->query("SELECT id FROM report_schedules WHERE is_active=1 AND next_run_at<=NOW() ORDER BY next_run_at LIMIT 20")
        ->fetchAll(PDO::FETCH_COLUMN);

    foreach ($ids as $scheduleId) {
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare('SELECT * FROM report_schedules WHERE id=? FOR UPDATE');
            $stmt->execute([(int)$scheduleId]);
            $schedule = $stmt->fetch();
            if (!$schedule || !(int)$schedule['is_active'] || strtotime($schedule['next_run_at']) > time()) {
                $pdo->commit();
                continue;
            }
            if (!permission_for_user((int)$schedule['user_id'], 'reports.view')) {
                $pdo->prepare('UPDATE report_schedules SET is_active=0 WHERE id=?')->execute([(int)$scheduleId]);
                $pdo->commit();
                echo "[Report Scheduler] Tạm dừng lịch {$scheduleId}: chủ lịch không còn quyền reports.view.\n";
                continue;
            }

            $filters = json_decode($schedule['filters'] ?? '{}', true) ?: [];
            $today = new DateTimeImmutable('today');
            $filters['date_from'] = $today->modify('first day of last month')->format('Y-m-d');
            $filters['date_to'] = $today->modify('last day of last month')->format('Y-m-d');
            $recipients = json_decode($schedule['recipients'] ?? '[]', true) ?: [];
            $recipients = array_values(array_filter(array_map('intval', $recipients), static fn($id) =>
                $id > 0 && permission_for_user($id, 'reports.view')
            ));
            $payload = [
                'template' => $schedule['template_slug'],
                'filters' => report_filters_normalize($filters),
                'recipients' => $recipients,
                'scheduled' => true,
            ];
            $jobId = ai_job_create((int)$schedule['user_id'], 'report', $payload);
            $nextRun = report_next_monthly_run((int)$schedule['run_day']);
            $pdo->prepare('UPDATE report_schedules SET last_run_at=NOW(), next_run_at=? WHERE id=?')
                ->execute([$nextRun->format('Y-m-d H:i:s'), (int)$scheduleId]);
            $pdo->commit();
            ai_queue_publish($jobId);
            echo "[Report Scheduler] Đã xếp lịch {$scheduleId}, job {$jobId}.\n";
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            echo "[Report Scheduler] Lỗi lịch {$scheduleId}: {$e->getMessage()}\n";
        }
    }
}

function report_scheduler_cleanup_expired(): void {
    $config = require __DIR__ . '/../src/config.php';
    $days = max(1, (int)$config['reports']['retention_days']);
    $stmt = db()->prepare("SELECT id FROM ai_jobs WHERE job_type='report' AND created_at < DATE_SUB(NOW(), INTERVAL {$days} DAY)");
    $stmt->execute();
    $ids = $stmt->fetchAll(PDO::FETCH_COLUMN);
    $dir = rtrim($config['reports']['dir'], '/\\');
    foreach ($ids as $id) {
        foreach (['pdf','md','csv'] as $extension) {
            $path = $dir . '/' . basename((string)$id) . '.' . $extension;
            if (is_file($path)) @unlink($path);
        }
    }
    if ($ids) {
        db()->prepare("UPDATE ai_jobs SET result_markdown=NULL,result_json=NULL WHERE job_type='report' AND created_at < DATE_SUB(NOW(), INTERVAL {$days} DAY)")
            ->execute();
        echo '[Report Scheduler] Đã xóa tệp và nội dung của ' . count($ids) . " báo cáo hết hạn.\n";
    }
}

echo "[Report Scheduler] Đang chạy, kiểm tra lịch mỗi 30 giây.\n";
$lastCleanup = 0;
while (true) {
    try {
        report_scheduler_run_due();
        if (time() - $lastCleanup >= 3600) {
            report_scheduler_cleanup_expired();
            $lastCleanup = time();
        }
    } catch (Throwable $e) {
        echo '[Report Scheduler] Lỗi: ' . $e->getMessage() . "\n";
    }
    sleep(30);
}
