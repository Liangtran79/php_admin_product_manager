<?php
$statusLabels = [
    'queued' => ['label' => 'Đang chờ xử lý (Queue)', 'class' => 'warning'],
    'running' => ['label' => 'AI đang phân tích & truy vấn...', 'class' => 'warning'],
    'succeeded' => ['label' => 'Hoàn thành', 'class' => 'success'],
    'failed' => ['label' => 'Thất bại', 'class' => 'muted'],
];

$friendlyColumns = [
    'id' => 'ID',
    'name' => 'Tên',
    'code' => 'Mã',
    'warehouse_name' => 'Kho hàng',
    'warehouse_code' => 'Mã kho',
    'unit_name' => 'Đơn vị tính',
    'unit_code' => 'Mã ĐVT',
    'product_id' => 'Mã ID SP',
    'product_name' => 'Tên sản phẩm',
    'product_code' => 'Mã sản phẩm',
    'sku' => 'Mã SKU',
    'description' => 'Mô tả',
    'current_stock' => 'Số lượng tồn',
    'stock_quantity' => 'Số lượng tồn',
    'stock' => 'Số lượng tồn',
    'total_stock' => 'Tổng tồn kho',
    'quantity' => 'Số lượng',
    'min_stock' => 'Tồn tối thiểu',
    'category_name' => 'Danh mục',
    'location_label' => 'Vị trí kho',
    'location_code' => 'Mã vị trí',
    'lot_code' => 'Số lô',
    'expires_on' => 'Hạn sử dụng',
    'document_id' => 'ID Chứng từ',
    'document_number' => 'Số chứng từ',
    'number' => 'Số chứng từ',
    'document_type' => 'Loại phiếu',
    'document_date' => 'Ngày lập',
    'total_receipts' => 'Tổng nhập',
    'total_issues' => 'Tổng xuất',
    'total_documents' => 'Số dòng / chứng từ',
    'partner_name' => 'Đối tác / Khách hàng',
    'unit_price' => 'Đơn giá (VNĐ)',
    'total_amount' => 'Thành tiền (VNĐ)',
    'amount' => 'Mức giá',
    'price_type' => 'Loại giá',
    'valid_from' => 'Hiệu lực từ',
    'valid_to' => 'Hiệu lực đến',
    'status' => 'Trạng thái',
    'created_at' => 'Ngày tạo',
    'posted_at' => 'Ngày ghi sổ',
];

if (!function_exists('render_friendly_col')) {
    function render_friendly_col(string $col, array $map): string {
        return $map[$col] ?? ucwords(str_replace('_', ' ', $col));
    }
}
?>

<div class="panel">
    <h2><i class="fa-solid fa-robot" style="color: #2563eb; margin-right: 8px;"></i>Hỏi dữ liệu kho bằng AI (Ollama Local)</h2>
    <p>
        Sử dụng mô hình ngôn ngữ chạy cục bộ (Ollama) và cơ chế RAG dựa trên lược đồ cơ sở dữ liệu kho để chuyển câu hỏi tiếng Việt thành câu lệnh <code>SELECT</code> an toàn.
        Tác vụ được đưa vào hàng đợi <strong>RabbitMQ</strong> và thực thi qua tài khoản MySQL chỉ đọc (giới hạn tối đa 200 dòng).
    </p>

    <?php if (!empty($errors)): ?>
        <div class="alert error" role="alert">
            <?php foreach ($errors as $err): ?>
                <div><?= e($err) ?></div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <form method="POST" action="/ai" style="margin-top: 16px;">
        <?= csrf_field() ?>
        <div class="form-group">
            <label for="questionInput">Câu hỏi về dữ liệu kho:</label>
            <textarea id="questionInput" name="question" rows="3" required placeholder="Ví dụ: Cho biết số lượng tồn hiện tại của từng mặt hàng theo từng kho..."><?= e($_POST['question'] ?? '') ?></textarea>
        </div>

        <div style="margin-bottom: 16px;">
            <small style="color: #64748b; font-weight: bold; display: block; margin-bottom: 8px;"><i class="fa-solid fa-lightbulb" style="color: #f59e0b; margin-right: 5px;"></i>Gợi ý câu hỏi nhanh:</small>
            <div style="display: flex; flex-wrap: wrap; gap: 8px;">
                <button type="button" class="btn secondary small suggestion-btn" data-query="Tồn hiện tại theo kho và đơn vị"><i class="fa-solid fa-boxes-stacked" style="color: #2563eb; margin-right: 5px;"></i>Tồn hiện tại theo kho & đơn vị</button>
                <button type="button" class="btn secondary small suggestion-btn" data-query="Top 10 sản phẩm có số lượng tồn thấp nhất"><i class="fa-solid fa-triangle-exclamation" style="color: #f59e0b; margin-right: 5px;"></i>Top 10 sản phẩm tồn thấp nhất</button>
                <button type="button" class="btn secondary small suggestion-btn" data-query="Tổng số lượng nhập và xuất đã ghi sổ theo tháng này"><i class="fa-solid fa-chart-line" style="color: #10b981; margin-right: 5px;"></i>Tổng nhập xuất tháng này</button>
                <button type="button" class="btn secondary small suggestion-btn" data-query="Danh sách các mặt hàng đang áp dụng khoảng giá bán"><i class="fa-solid fa-tags" style="color: #8b5cf6; margin-right: 5px;"></i>Mặt hàng có giá bán áp dụng</button>
            </div>
        </div>

        <div class="actions">
            <button type="submit" class="btn primary"><i class="fa-solid fa-paper-plane" style="margin-right: 6px;"></i>Gửi câu hỏi tới AI (RabbitMQ Queue)</button>
            <button type="button" id="enableNotifyBtn" class="btn secondary"><i class="fa-solid fa-bell" style="margin-right: 6px;"></i>Bật thông báo trình duyệt</button>
        </div>
    </form>
</div>

<?php if ($currentJob): ?>
    <div class="panel" id="currentJobPanel" style="border: 2px solid #3b82f6; border-radius: 16px;">
        <?php
        $st = $currentJob['status'];
        $badge = $statusLabels[$st] ?? ['label' => $st, 'class' => 'muted'];
        ?>
        <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; margin-bottom: 14px; padding-bottom: 12px; border-bottom: 1px solid #e2e8f0;">
            <div>
                <h3 style="margin: 0; color: #1e40af; display: flex; align-items: center; gap: 8px;">
                    <i class="fa-solid fa-chart-simple" style="color: #2563eb;"></i>
                    Kết quả tra cứu dữ liệu
                </h3>
                <small style="color: #64748b; margin-top: 4px; display: inline-block;">
                    Phiên xử lý #<?= e(substr($currentJob['id'], 0, 8)) ?> · Tạo lúc <?= e($currentJob['created_at']) ?>
                </small>
            </div>
            <span id="jobStatusBadge" class="badge <?= e($badge['class']) ?>" style="font-size: 13px; padding: 6px 14px;">
                <i class="fa-solid <?= $st === 'succeeded' ? 'fa-circle-check' : ($st === 'failed' ? 'fa-circle-xmark' : 'fa-spinner fa-spin') ?>" style="margin-right: 5px;"></i>
                <?= e($badge['label']) ?>
            </span>
        </div>

        <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 10px; padding: 12px 16px; margin-bottom: 16px;">
            <div style="font-size: 12px; font-weight: 700; color: #64748b; text-transform: uppercase; letter-spacing: 0.5px;">Câu hỏi của bạn:</div>
            <div style="font-size: 15px; font-weight: 600; color: #0f172a; margin-top: 4px;"><?= e($currentJob['payload']['question'] ?? '') ?></div>
        </div>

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
                                    badge.innerHTML = '<i class="fa-solid fa-spinner fa-spin" style="margin-right: 5px;"></i>AI đang phân tích & truy vấn...';
                                }
                                if (statusText) {
                                    statusText.textContent = 'Worker đã nhận việc, Ollama đang sinh SQL & thực thi MySQL...';
                                }
                            } else if (data.status === 'succeeded' || data.status === 'failed') {
                                clearInterval(interval);
                                if ('Notification' in window && Notification.permission === 'granted') {
                                    new Notification(
                                        data.status === 'succeeded' ? 'AI đã xử lý xong câu hỏi' : 'Tác vụ AI thất bại',
                                        { body: data.status === 'succeeded' ? 'Kết quả truy vấn kho đã sẵn sàng.' : (data.error_message || 'Vui lòng kiểm tra chi tiết trên trang.') }
                                    );
                                }
                                window.location.reload();
                            }
                        } catch (e) {
                            console.error('Polling error:', e);
                        }
                    }, 1000);
                })();
            </script>
        <?php elseif ($st === 'failed'): ?>
            <div class="alert error" role="alert" style="margin-top: 10px;">
                <strong><i class="fa-solid fa-circle-exclamation" style="margin-right: 6px;"></i>Lỗi khi xử lý tác vụ:</strong>
                <p style="margin: 6px 0 0;"><?= e($currentJob['error_message'] ?: 'Đã có lỗi xảy ra trong quá trình sinh hoặc thực thi câu lệnh.') ?></p>
            </div>
        <?php elseif ($st === 'succeeded' && !empty($currentJob['result_json'])): ?>
            <?php
            $res = $currentJob['result_json'];
            $sql = $res['sql'] ?? '';
            $explanation = $res['explanation'] ?? '';
            $columns = $res['columns'] ?? [];
            $rows = $res['rows'] ?? [];
            $totalRows = count($rows);
            $count = (int)($res['count'] ?? $totalRows);

            $perPage = (int)($_GET['per_page'] ?? 20);
            if (!in_array($perPage, [10, 20, 50, 100], true)) {
                $perPage = 20;
            }
            $resultMeta = pagination_meta($totalRows, max(1, (int)($_GET['page'] ?? 1)), $perPage);
            $displayRows = array_slice($rows, $resultMeta['offset'], $resultMeta['per_page']);
            ?>

            <?php if (!empty($explanation)): ?>
                <div style="background: #f0fdf4; border: 1px solid #bbf7d0; border-radius: 10px; padding: 14px 16px; margin-bottom: 18px; color: #166534;">
                    <div style="font-weight: 700; display: flex; align-items: center; gap: 7px; margin-bottom: 5px; font-size: 14px;">
                        <i class="fa-solid fa-wand-magic-sparkles" style="color: #16a34a;"></i>
                        Tóm tắt phân tích từ AI:
                    </div>
                    <div style="font-size: 14px; line-height: 1.5; color: #14532d;"><?= e($explanation) ?></div>
                </div>
            <?php endif; ?>

            <div style="margin-top: 10px;">
                <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; margin-bottom: 10px;">
                    <h4 style="margin: 0; color: #0f172a; display: flex; align-items: center; gap: 6px;">
                        <i class="fa-solid fa-table-list" style="color: #64748b;"></i>
                        Bảng số liệu chi tiết (<?= $count ?> dòng · Hiển thị <?= count($displayRows) ?> dòng/trang)
                    </h4>
                    <div style="display: flex; align-items: center; gap: 8px;">
                        <small style="color: #64748b;">Số dòng/trang:</small>
                        <?php foreach ([10, 20, 50, 100] as $opt): ?>
                            <a class="btn small <?= $perPage === $opt ? 'primary' : 'secondary' ?>" href="/ai?<?= e(http_build_query(['job_id' => $currentJob['id'], 'page' => 1, 'per_page' => $opt])) ?>"><?= $opt ?></a>
                        <?php endforeach; ?>
                    </div>
                </div>

                <?php if (!empty($res['not_found']) || empty($displayRows)): ?>
                    <div class="hint">Không có trong dữ liệu truy vấn hoặc không tìm thấy dòng dữ liệu nào phù hợp với yêu cầu trên.</div>
                <?php else: ?>
                    <div class="table-scroll" style="max-height: 480px; overflow-y: auto; border: 1px solid #e2e8f0; border-radius: 10px; background: white;">
                        <table class="table" style="margin: 0;">
                            <thead style="position: sticky; top: 0; z-index: 1; background: #f8fafc;">
                                <tr style="background: #f8fafc;">
                                    <?php foreach ($columns as $col): ?>
                                        <th style="font-weight: 700; color: #334155; font-size: 13px;"><?= e(render_friendly_col($col, $friendlyColumns)) ?></th>
                                    <?php endforeach; ?>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($displayRows as $row): ?>
                                    <tr>
                                        <?php foreach ($columns as $col): ?>
                                            <td><?= e(isset($row[$col]) ? (string)$row[$col] : '') ?></td>
                                        <?php endforeach; ?>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php if ($resultMeta['pages'] > 1): ?>
                        <?= pagination_links($resultMeta, '/ai', ['job_id' => $currentJob['id']]) ?>
                    <?php endif; ?>
                <?php endif; ?>
            </div>

            <!-- Khối kỹ thuật được thu gọn để không làm phiền người dùng thông thường -->
            <details style="margin-top: 22px; border: 1px solid #e2e8f0; border-radius: 10px; padding: 12px 16px; background: #f8fafc;">
                <summary style="cursor: pointer; font-size: 13px; font-weight: 600; color: #64748b; user-select: none; outline: none;">
                    <i class="fa-solid fa-code" style="color: #6366f1; margin-right: 6px;"></i>Dành cho kỹ thuật viên / Kiểm toán viên: Xem chi tiết câu lệnh SQL đã chạy
                </summary>
                <div style="margin-top: 12px; padding-top: 12px; border-top: 1px solid #e2e8f0;">
                    <div style="font-size: 12px; color: #64748b; margin-bottom: 8px;">
                        <strong>Mã Job:</strong> <code><?= e($currentJob['id']) ?></code> · 
                        <strong>Hoàn tất:</strong> <?= e($currentJob['finished_at'] ?? 'Chưa rõ') ?>
                    </div>
                    <label style="font-weight: 600; font-size: 12px; color: #475569; display: block; margin-bottom: 6px;">
                        <i class="fa-solid fa-shield-halved" style="color: #10b981; margin-right: 4px;"></i>Câu lệnh MySQL SELECT (Chỉ đọc qua user ai_reader & giới hạn LIMIT 200):
                    </label>
                    <pre style="background: #0f172a; color: #38bdf8; padding: 12px 14px; border-radius: 8px; overflow-x: auto; font-family: monospace; font-size: 13px; line-height: 1.5; margin: 0;"><code><?= e($sql) ?></code></pre>
                </div>
            </details>
        <?php endif; ?>
    </div>
<?php endif; ?>

<div class="panel">
    <h2><i class="fa-solid fa-clock-rotate-left" style="color: #64748b; margin-right: 8px;"></i>Lịch sử các câu hỏi gần đây</h2>
    <?php if (empty($recentJobs)): ?>
        <p class="empty">Chưa có câu hỏi nào được thực hiện.</p>
    <?php else: ?>
        <div class="table-scroll">
            <table class="table">
                <thead>
                    <tr>
                        <th style="width: 130px;">Mã tác vụ</th>
                        <th>Câu hỏi</th>
                        <th style="width: 140px;">Trạng thái</th>
                        <th style="width: 170px;">Thời gian tạo</th>
                        <th style="width: 100px;">Thao tác</th>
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
                            <td><?= e($job['payload']['question'] ?? '') ?></td>
                            <td><span class="badge <?= e($badge['class']) ?>"><?= e($badge['label']) ?></span></td>
                            <td><small><?= e($job['created_at']) ?></small></td>
                            <td>
                                <a class="btn secondary small" href="/ai?job_id=<?= urlencode($job['id']) ?>">Xem</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<script>
document.querySelectorAll('.suggestion-btn').forEach(btn => {
    btn.addEventListener('click', function() {
        const query = this.getAttribute('data-query');
        const input = document.getElementById('questionInput');
        if (input) {
            input.value = query;
            input.focus();
        }
    });
});

const notifyBtn = document.getElementById('enableNotifyBtn');
if (notifyBtn) {
    function syncNotifyBtn() {
        if (!('Notification' in window)) {
            notifyBtn.disabled = true;
            notifyBtn.innerHTML = '<i class="fa-solid fa-bell-slash" style="margin-right: 6px;"></i>Trình duyệt không hỗ trợ';
            return;
        }
        if (Notification.permission === 'granted') {
            notifyBtn.innerHTML = '<i class="fa-solid fa-bell" style="color: #16a34a; margin-right: 6px;"></i>Đã bật thông báo';
        } else if (Notification.permission === 'denied') {
            notifyBtn.innerHTML = '<i class="fa-solid fa-bell-slash" style="color: #dc2626; margin-right: 6px;"></i>Thông báo bị chặn';
        }
    }
    syncNotifyBtn();
    notifyBtn.addEventListener('click', async () => {
        if ('Notification' in window) {
            await Notification.requestPermission();
            syncNotifyBtn();
        }
    });
}
</script>
