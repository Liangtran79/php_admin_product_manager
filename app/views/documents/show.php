<?php
$actorId = (int)($_SESSION['admin_id'] ?? 0);
$isCreator = ($actorId === (int)$document['created_by']);
$canPost = can(document_permission($document['document_type'], 'post'));
$canCreate = can(document_permission($document['document_type'], 'create'));
$revType = $document['document_type'] === 'receipt' ? 'issue' : 'receipt';
$canReverse = can(document_permission($revType, 'create'));
?>
<div class="panel">
    <div class="page-actions actions">
        <a class="btn secondary" href="/documents">Danh sách phiếu</a>

        <?php if ($document['status'] === 'draft' && $canCreate): ?>
            <form method="post" action="/documents/submit" class="inline" onsubmit="return confirm('Trình duyệt phiếu này sang trạng thái chờ duyệt?')">
                <?= csrf_field() ?>
                <input type="hidden" name="id" value="<?= (int)$document['id'] ?>">
                <button class="btn primary">Trình duyệt</button>
            </form>
            <form method="post" action="/documents/cancel" class="inline" onsubmit="return confirm('Hủy phiếu nháp này?')">
                <?= csrf_field() ?>
                <input type="hidden" name="id" value="<?= (int)$document['id'] ?>">
                <button class="btn danger">Hủy nháp</button>
            </form>
        <?php endif; ?>

        <?php if ($document['status'] === 'submitted'): ?>
            <?php if ($canPost): ?>
                <?php if (!$isCreator): ?>
                    <form method="post" action="/documents/post" class="inline" onsubmit="return confirm('Duyệt và ghi sổ phiếu này? Tồn kho sẽ được cập nhật nguyên tử.')">
                        <?= csrf_field() ?>
                        <input type="hidden" name="id" value="<?= (int)$document['id'] ?>">
                        <button class="btn primary">Duyệt & Ghi sổ</button>
                    </form>
                    <button type="button" class="btn secondary" onclick="document.getElementById('returnBox').style.display='block'">Trả lại nháp</button>
                <?php else: ?>
                    <span class="badge muted" title="Quy tắc Maker - Checker">Người lập không được tự duyệt phiếu</span>
                <?php endif; ?>
            <?php endif; ?>
            <?php if ($canCreate || $isCreator): ?>
                <form method="post" action="/documents/cancel" class="inline" onsubmit="return confirm('Hủy phiếu chờ duyệt này?')">
                    <?= csrf_field() ?>
                    <input type="hidden" name="id" value="<?= (int)$document['id'] ?>">
                    <button class="btn danger">Hủy phiếu</button>
                </form>
            <?php endif; ?>
        <?php endif; ?>

        <?php if ($document['status'] === 'posted'): ?>
            <?php if (can('documents.print')): ?>
                <a class="btn primary" href="/documents/print?id=<?= (int)$document['id'] ?>" target="_blank" rel="noopener">Bản in</a>
            <?php endif; ?>
            <?php if ($canReverse): ?>
                <form method="post" action="/documents/reverse" class="inline" onsubmit="return confirm('Tạo phiếu đảo / hoàn trả đối ứng với toàn bộ đơn giá gốc của phiếu này?')">
                    <?= csrf_field() ?>
                    <input type="hidden" name="id" value="<?= (int)$document['id'] ?>">
                    <button class="btn secondary">⇄ Lập phiếu đảo / Trả hàng</button>
                </form>
            <?php endif; ?>
        <?php endif; ?>
    </div>

    <!-- Hộp thoại nhập lý do trả lại -->
    <div id="returnBox" style="display:none; margin:16px 0; padding:16px; background:#fffbeb; border:1px solid #fde68a; border-radius:12px;">
        <form method="post" action="/documents/return">
            <?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= (int)$document['id'] ?>">
            <label for="return_reason"><strong>Lý do trả lại phiếu (yêu cầu người lập chỉnh sửa):</strong></label>
            <textarea id="return_reason" name="return_reason" required rows="2" style="margin-top:6px" placeholder="Ví dụ: Sai số lượng dòng 1 hoặc cần kiểm tra lại hóa đơn kèm theo..."></textarea>
            <div style="margin-top:10px; display:flex; gap:8px;">
                <button class="btn warning" type="submit">Xác nhận trả lại nháp</button>
                <button class="btn secondary" type="button" onclick="document.getElementById('returnBox').style.display='none'">Đóng</button>
            </div>
        </form>
    </div>

    <?php if (!empty($document['return_reason'])): ?>
        <div class="alert warning" style="margin-top:12px">
            <strong>Phiếu đã từng bị trả lại:</strong> <?= e($document['return_reason']) ?>
        </div>
    <?php endif; ?>

    <h2><?= e(document_type_label($document['document_type']) . ' · ' . $document['number']) ?></h2>
    <p>
        <span class="badge <?= $document['status']==='posted' ? 'success' : ($document['status']==='submitted' ? 'warning' : 'muted') ?>">
            <?= e(document_status_label($document['status'])) ?>
        </span>
        <?php if (!empty($document['reference_document_number'])): ?>
            &nbsp;·&nbsp; Chứng từ liên kết: 
            <a href="/documents/show?id=<?= (int)$document['reference_id'] ?>"><strong><?= e($document['reference_document_number']) ?></strong></a>
        <?php endif; ?>
    </p>

    <div class="grid-2">
        <p>Ngày chứng từ: <strong><?= e($document['document_date']) ?></strong></p>
        <p>Đối tác / người giao nhận: <strong><?= e($document['partner_name']) ?></strong></p>
        <p>Người lập: <strong><?= e($document['creator_name'] ?: $document['creator_username']) ?></strong></p>
        <p>Ghi sổ: <strong><?= e($document['posted_at'] ?? 'Chưa ghi sổ') ?></strong> <?= e($document['poster_name'] ?: ($document['poster_username'] ?? '')) ?></p>
    </div>

    <?php if ($document['status'] === 'draft'): ?>
        <p class="hint">Phiếu đang ở trạng thái <strong>Nháp</strong>. Hãy kiểm tra các dòng hàng, sau đó bấm <strong>Trình duyệt</strong> để chuyển sang bước kiểm duyệt (Maker - Checker).</p>
    <?php elseif ($document['status'] === 'submitted'): ?>
        <p class="hint">Phiếu đang <strong>Chờ duyệt</strong>. Theo quy tắc phân tách Maker - Checker (E2), người duyệt phải là tài khoản khác với người lập phiếu.</p>
    <?php elseif ($document['status'] === 'posted'): ?>
        <p class="hint">Phiếu đã được <strong>Ghi sổ</strong> nguyên tử. Dữ liệu dòng hàng và giá chụp là bất biến. Nếu cần hoàn trả hàng hoặc điều chỉnh, hãy bấm nút <strong>Lập phiếu đảo / Trả hàng</strong>.</p>
    <?php endif; ?>

    <div class="table-scroll"><?php require __DIR__ . '/table.php'; ?></div>
    <p>Ghi chú: <?= nl2br(e($document['note'])) ?></p>
</div>
