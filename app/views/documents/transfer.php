<?php $old = $old ?? []; $lines = $old['lines'] ?? [['quantity'=>1]]; ?>
<div class="panel">
    <h2>Lập phiếu chuyển kho nội bộ</h2>
    <p>Hệ thống sẽ tự động tạo một cặp phiếu liên kết: <strong>Phiếu xuất kho nguồn</strong> và <strong>Phiếu nhập kho đích</strong>. Tồn kho chỉ được dịch chuyển khi cả hai hoặc phiếu được duyệt ghi sổ.</p>
    <?php foreach (($errors ?? []) as $error): ?><div class="alert error"><?= e($error) ?></div><?php endforeach; ?>
    <form method="post" action="/documents/transfer" id="transferForm">
        <?= csrf_field() ?>
        <div class="grid-2">
            <div class="form-group">
                <label for="document_date">Ngày chuyển kho</label>
                <input id="document_date" type="datetime-local" name="document_date" required max="<?= date('Y-m-d\TH:i') ?>" value="<?= e($old['document_date'] ?? date('Y-m-d\TH:i')) ?>">
            </div>
            <div class="form-group">
                <label for="partner_name">Người vận chuyển / Đơn vị tiếp nhận</label>
                <input id="partner_name" name="partner_name" maxlength="200" required value="<?= e($old['partner_name'] ?? 'Nội bộ công ty') ?>">
            </div>
        </div>

        <div class="grid-2">
            <div class="form-group">
                <label for="source_location_id">Vị trí kho XUẤT (Nguồn)</label>
                <select id="source_location_id" name="source_location_id" required>
                    <option value="">-- Chọn vị trí xuất hàng --</option>
                    <?php foreach ($options['locations'] as $loc): ?>
                        <option value="<?= (int)$loc['id'] ?>" <?= (int)($old['source_location_id'] ?? 0)===(int)$loc['id'] ? 'selected' : '' ?>><?= e($loc['label']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label for="destination_location_id">Vị trí kho NHẬP (Đích)</label>
                <select id="destination_location_id" name="destination_location_id" required>
                    <option value="">-- Chọn vị trí nhận hàng --</option>
                    <?php foreach ($options['locations'] as $loc): ?>
                        <option value="<?= (int)$loc['id'] ?>" <?= (int)($old['destination_location_id'] ?? 0)===(int)$loc['id'] ? 'selected' : '' ?>><?= e($loc['label']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <div class="table-scroll">
            <table class="table">
                <thead>
                    <tr>
                        <th>Sản phẩm / Đơn vị</th>
                        <th>Lô hàng</th>
                        <th>Số lượng chuyển</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody id="transferLines">
                <?php foreach (array_values($lines) as $index => $line): ?>
                    <tr class="document-line">
                        <td>
                            <select name="lines[<?= $index ?>][product_id]" required data-product>
                                <option value="">Chọn sản phẩm</option>
                                <?php foreach ($options['products'] as $product): ?>
                                    <option value="<?= (int)$product['id'] ?>" <?= (int)($line['product_id'] ?? 0)===(int)$product['id'] ? 'selected' : '' ?>><?= e($product['name'] . ' · ' . $product['unit_name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </td>
                        <td>
                            <select name="lines[<?= $index ?>][lot_id]" required data-lot>
                                <option value="">Chọn lô</option>
                                <?php foreach ($options['lots'] as $lot): ?>
                                    <option data-product-id="<?= (int)$lot['product_id'] ?>" value="<?= (int)$lot['id'] ?>" <?= (int)($line['lot_id'] ?? 0)===(int)$lot['id'] ? 'selected' : '' ?>><?= e($lot['code'] . ' · ' . $lot['product_name'] . ($lot['expires_on'] ? ' · HSD ' . $lot['expires_on'] : '')) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </td>
                        <td>
                            <input aria-label="Số lượng" type="number" min="1" max="1000000" step="1" name="lines[<?= $index ?>][quantity]" value="<?= e((string)($line['quantity'] ?? 1)) ?>" required>
                        </td>
                        <td>
                            <button type="button" class="btn small danger" data-remove-line>Xóa</button>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <p class="help">Lô phải thuộc đúng sản phẩm đã chọn. Số lượng chuyển phải có sẵn tại vị trí xuất nguồn khi duyệt phiếu.</p>
        <button type="button" class="btn secondary" id="addTransferLine">+ Thêm mặt hàng chuyển</button>

        <div class="form-group" style="margin-top:18px">
            <label for="document_note">Ghi chú / Lý do điều chuyển</label>
            <textarea id="document_note" name="note" maxlength="5000" rows="3"><?= e($old['note'] ?? '') ?></textarea>
        </div>

        <div class="actions">
            <button class="btn primary">Tạo cặp phiếu chuyển kho nháp</button>
            <a class="btn secondary" href="/documents">Quay lại</a>
        </div>
    </form>
</div>

<script>
(() => {
    const body = document.getElementById('transferLines');
    let next = body.children.length;
    const filterLots = row => {
        const product = row.querySelector('[data-product]').value;
        const select = row.querySelector('[data-lot]');
        [...select.options].forEach(option => {
            option.hidden = !!option.value && option.dataset.productId !== product;
            option.disabled = option.hidden;
        });
        if (select.selectedOptions[0]?.disabled) select.value = '';
    };
    body.querySelectorAll('tr').forEach(filterLots);
    body.addEventListener('change', event => { if (event.target.matches('[data-product]')) filterLots(event.target.closest('tr')); });
    body.addEventListener('click', event => {
        if (event.target.matches('[data-remove-line]') && body.children.length > 1) event.target.closest('tr').remove();
    });
    document.getElementById('addTransferLine').addEventListener('click', () => {
        if (body.children.length >= 100) return;
        const row = body.firstElementChild.cloneNode(true);
        row.querySelectorAll('[name]').forEach(field => {
            field.name = field.name.replace(/lines\[\d+\]/, 'lines[' + next + ']');
            field.value = field.tagName === 'INPUT' ? '1' : '';
        });
        next++;
        body.appendChild(row);
        filterLots(row);
    });
})();
</script>
