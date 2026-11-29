<?php
$statusLabels = [
    'queued' => ['label' => 'Đang chờ xử lý (Queue)', 'class' => 'warning'],
    'running' => ['label' => 'Đang truy vấn AI & tạo PDF...', 'class' => 'warning'],
    'succeeded' => ['label' => 'Hoàn thành', 'class' => 'success'],
    'failed' => ['label' => 'Thất bại', 'class' => 'muted'],
];
?>

<div class="panel">
    <h2><i class="fa-solid fa-file-pdf" style="color: #dc2626; margin-right: 8px;"></i>Báo cáo tự động & Xuất PDF</h2>
    <p>
        Hệ thống tạo báo cáo tự động từ các mẫu Markdown định sẵn kết hợp với mô hình AI cục bộ để sinh dữ liệu bảng tương ứng với các thẻ <code>&lt;!-- ai-query: ... --&gt;</code>.
        Tác vụ được xử lý nền qua <strong>RabbitMQ</strong> và biên dịch thành tệp PDF khổ ngang A4 cùng tệp Markdown tải về.
    </p>

    <?php if (!empty($errors)): ?>
        <div class="alert error" role="alert">
            <?php foreach ($errors as $err): ?>
                <div><?= e($err) ?></div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <form method="POST" action="/reports" style="margin-top: 20px;">
        <?= csrf_field() ?>
        <label style="font-weight: bold; display: block; margin-bottom: 12px;"><i class="fa-solid fa-list-check" style="color: #2563eb; margin-right: 6px;"></i>Chọn mẫu báo cáo cần lập:</label>

        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 16px; margin-bottom: 20px;">
            <?php foreach ($templates as $idx => $tmpl): ?>
                <label style="display: flex; gap: 12px; align-items: flex-start; padding: 16px; border: 2px solid #cbd5e1; border-radius: 12px; cursor: pointer; background: #fff; transition: border-color .2s;" class="template-card">
                    <input type="radio" name="template" value="<?= e($tmpl['slug']) ?>" <?= $idx === 0 ? 'checked' : '' ?> style="margin-top: 3px; width: auto;">
                    <div>
                        <strong style="color: #1e40af; display: block; margin-bottom: 4px;"><i class="fa-regular fa-file-lines" style="margin-right: 5px;"></i><?= e($tmpl['title']) ?></strong>
                        <small style="color: #64748b; line-height: 1.4; display: block;"><?= e($tmpl['description']) ?></small>
                        <code style="display: inline-block; margin-top: 8px; font-size: 11px; background: #f1f5f9; padding: 2px 6px; border-radius: 4px;">reports/templates/<?= e($tmpl['slug']) ?>.md</code>
                    </div>
                </label>
            <?php endforeach; ?>
        </div>

        <div class="actions">
            <button type="submit" class="btn primary"><i class="fa-solid fa-file-export" style="margin-right: 6px;"></i>Tạo báo cáo (Gửi vào RabbitMQ Queue)</button>
        </div>
    </form>
</div>

<?php if ($currentJob): ?>
    <div class="panel" id="currentJobPanel" style="border: 2px solid #3b82f6;">
        <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; margin-bottom: 14px;">
            <h3 style="margin: 0; color: #1e40af;">
                Tác vụ báo cáo: <code><?= e($currentJob['id']) ?></code>
            </h3>
            <?php
            $st = $currentJob['status'];
            $badge = $statusLabels[$st] ?? ['label' => $st, 'class' => 'muted'];
            ?>
            <span id="jobStatusBadge" class="badge <?= e($badge['class']) ?>" style="font-size: 13px; padding: 6px 12px;">
                <?= e($badge['label']) ?>
            </span>
        </div>

        <p style="margin-bottom: 12px;">
            <strong>Mẫu báo cáo:</strong> <code><?= e($currentJob['payload']['template'] ?? '') ?>.md</code> ·
            <strong>Thời gian tạo:</strong> <?= e($currentJob['created_at']) ?>
        </p>

        <?php if ($st === 'queued' || $st === 'running'): ?>
            <div id="pollingStatusBox" class="hint" style="background: #eff6ff; border-left: 4px solid #3b82f6; padding: 14px; margin-bottom: 16px;">
                <div style="display: flex; align-items: center; gap: 10px;">
                    <span style="display: inline-block; width: 14px; height: 14px; border: 2px solid #3b82f6; border-top-color: transparent; border-radius: 50%; animation: spin 0.8s linear infinite;"></span>
                    <span id="pollingStatusText">Đang trong hàng đợi xử lý... Hệ thống đang tự động cập nhật kết quả (polling 2.5s).</span>
                </div>
            </div>
            <style>
                @keyframes spin { to { transform: rotate(360deg); } }
            </style>
            <script>
                (function() {
                    const jobId = <?= json_encode($currentJob['id']) ?>;
                    const statusText = document.getElementById('pollingStatusText');
                    const badge = document.getElementById('jobStatusBadge');
                    
                    const interval = setInterval(async () => {
                        try {
                            const res = await fetch('/ai/status?id=' + encodeURIComponent(jobId));
                            if (!res.ok) return;
                            const data = await res.json();
                            if (data.status === 'running') {
                                if (badge) {
                                    badge.className = 'badge warning';
                                    badge.textContent = 'Đang truy vấn AI & tạo PDF...';
                                }
                                if (statusText) {
                                    statusText.textContent = 'Worker đang xử lý các marker AI, trích xuất dữ liệu và biên dịch PDF...';
                                }
                            } else if (data.status === 'succeeded' || data.status === 'failed') {
                                clearInterval(interval);
                                window.location.reload();
                            }
                        } catch (e) {
                            console.error('Polling error:', e);
                        }
                    }, 2500);
                })();
            </script>
        <?php elseif ($st === 'failed'): ?>
            <div class="alert error" role="alert" style="margin-top: 10px;">
                <strong>Lỗi khi xử lý báo cáo:</strong>
                <p style="margin: 6px 0 0;"><?= e($currentJob['error_message'] ?: 'Đã có lỗi xảy ra trong quá trình xuất báo cáo.') ?></p>
            </div>
        <?php elseif ($st === 'succeeded'): ?>
            <div class="alert success" role="status" style="margin-bottom: 16px;">
                Báo cáo đã được tạo và biên dịch thành công! Bạn có thể xem hoặc tải về bên dưới.
            </div>

            <div style="display: flex; gap: 12px; flex-wrap: wrap; margin-bottom: 20px;">
                <a class="btn primary" href="/reports/download?id=<?= urlencode($currentJob['id']) ?>&format=pdf" target="_blank">
                    <i class="fa-solid fa-file-pdf" style="margin-right: 6px;"></i>Tải về tệp PDF (Khổ ngang A4)
                </a>
                <a class="btn secondary" href="/reports/download?id=<?= urlencode($currentJob['id']) ?>&format=md" target="_blank">
                    <i class="fa-solid fa-file-lines" style="margin-right: 6px;"></i>Tải về tệp Markdown (.md)
                </a>
            </div>

            <?php if (!empty($currentJob['result_markdown'])): ?>
                <div style="margin-top: 20px;">
                    <label style="font-weight: bold; display: block; margin-bottom: 8px;"><i class="fa-solid fa-magnifying-glass" style="margin-right: 5px;"></i>Nội dung tóm tắt Markdown:</label>
                    <pre style="background: #f8fafc; border: 1px solid #cbd5e1; padding: 16px; border-radius: 8px; overflow-x: auto; font-size: 13px; line-height: 1.5; white-space: pre-wrap; max-height: 400px;"><?= e($currentJob['result_markdown']) ?></pre>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>
<?php endif; ?>

<div class="panel">
    <h2><i class="fa-solid fa-clock-rotate-left" style="color: #64748b; margin-right: 8px;"></i>Lịch sử các báo cáo đã tạo</h2>
    <?php if (empty($recentJobs)): ?>
        <p class="empty">Chưa có báo cáo nào được tạo.</p>
    <?php else: ?>
        <div class="table-scroll">
            <table class="table">
                <thead>
                    <tr>
                        <th style="width: 130px;">Mã tác vụ</th>
                        <th>Mẫu báo cáo</th>
                        <th style="width: 140px;">Trạng thái</th>
                        <th style="width: 170px;">Thời gian tạo</th>
                        <th style="width: 220px;">Tải về / Chi tiết</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($recentJobs as $job): ?>
                        <?php
                        $st = $job['status'];
                        $badge = $statusLabels[$st] ?? ['label' => $st, 'class' => 'muted'];
                        $isCurrent = $currentJob && $currentJob['id'] === $job['id'];
                        ?>
                        <tr style="<?= $isCurrent ? 'background: #eff6ff;' : '' ?>">
                            <td><code><?= e(substr($job['id'], 0, 8)) ?>...</code></td>
                            <td><strong><?= e($job['payload']['template'] ?? 'Báo cáo') ?></strong></td>
                            <td><span class="badge <?= e($badge['class']) ?>"><?= e($badge['label']) ?></span></td>
                            <td><small><?= e($job['created_at']) ?></small></td>
                            <td>
                                <a class="btn secondary small" href="/reports?job_id=<?= urlencode($job['id']) ?>"><i class="fa-solid fa-eye" style="margin-right: 3px;"></i>Xem</a>
                                <?php if ($st === 'succeeded'): ?>
                                    <a class="btn primary small" href="/reports/download?id=<?= urlencode($job['id']) ?>&format=pdf" target="_blank"><i class="fa-solid fa-file-pdf" style="margin-right: 3px;"></i>PDF</a>
                                    <a class="btn secondary small" href="/reports/download?id=<?= urlencode($job['id']) ?>&format=md" target="_blank"><i class="fa-solid fa-file-lines" style="margin-right: 3px;"></i>MD</a>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
