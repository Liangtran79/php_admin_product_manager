<div class="panel">
    <p>Sổ biến động kho chi tiết từng lần <strong>nhập (+) / xuất (-)</strong> đã được ghi sổ nguyên tử. Mọi biến động đều gắn liền với phiếu kho nội bộ.</p>
    <form method="get" action="/stock-movements" class="filter-form">
        <input name="keyword" placeholder="Tên sản phẩm, SKU, số phiếu hoặc mã lô" value="<?= e($filters['keyword'] ?? '') ?>">
        <select name="warehouse_id">
            <option value="0">Tất cả kho</option>
            <?php foreach ($warehouses as $warehouse): ?>
                <option value="<?= (int)$warehouse['id'] ?>" <?= (int)($filters['warehouse_id'] ?? 0)===(int)$warehouse['id']?'selected':'' ?>><?= e($warehouse['name']) ?></option>
            <?php endforeach; ?>
        </select>
        <input type="date" name="date_from" title="Từ ngày" value="<?= e($filters['date_from'] ?? '') ?>" placeholder="Từ ngày">
        <input type="date" name="date_to" title="Đến ngày" value="<?= e($filters['date_to'] ?? '') ?>" placeholder="Đến ngày">
        <button class="btn secondary">Lọc biến động</button>
    </form>
</div>

<div class="panel table-scroll">
    <p><strong>Tổng hợp biến động theo đơn vị tính:</strong>
    <?php foreach ($result['summary_by_unit'] as $unit): ?>
        <span class="badge muted">
            <strong><?= e($unit['unit_name']) ?>:</strong>
            Nhập: +<?= number_format((int)$unit['in_qty']) ?> |
            Xuất: -<?= number_format((int)$unit['out_qty']) ?> |
            Thay đổi ròng: <?= ((int)$unit['net_qty'] >= 0 ? '+' : '') . number_format((int)$unit['net_qty']) ?>
        </span>&nbsp;
    <?php endforeach; ?>
    <?php if (!$result['summary_by_unit']): ?>Chưa có phát sinh biến động.<?php endif; ?>
    </p>

    <table class="table">
        <thead>
            <tr>
                <th>Thời gian</th>
                <th>Số phiếu</th>
                <th>Loại phiếu</th>
                <th>Sản phẩm / SKU</th>
                <th>Kho / Vị trí</th>
                <th>Lô hàng</th>
                <th style="text-align: right;">Biến động</th>
                <th>Đơn vị</th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($result['items'] as $item): ?>
            <tr>
                <td><?= e($item['created_at']) ?></td>
                <td>
                    <a href="/documents/show?id=<?= (int)$item['document_id'] ?>"><strong><?= e($item['document_number']) ?></strong></a>
                    <small>Ngày: <?= date('d/m/Y H:i', strtotime($item['document_date'])) ?></small>
                </td>
                <td>
                    <?php if ($item['document_type'] === 'receipt'): ?>
                        <span class="badge success">Nhập kho</span>
                    <?php else: ?>
                        <span class="badge warning">Xuất kho</span>
                    <?php endif; ?>
                </td>
                <td>
                    <strong><?= e($item['product_name']) ?></strong>
                    <small><?= e($item['sku']) ?></small>
                </td>
                <td>
                    <?= e($item['warehouse_name']) ?>
                    <small><?= e($item['location_code']) ?></small>
                </td>
                <td><?= e($item['lot_code']) ?></td>
                <td style="text-align: right; font-weight: bold; color: <?= (int)$item['quantity'] > 0 ? '#166534' : '#991b1b' ?>;">
                    <?= ((int)$item['quantity'] > 0 ? '+' : '') . number_format((int)$item['quantity']) ?>
                </td>
                <td><?= e($item['unit_name']) ?></td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$result['items']): ?>
            <tr><td colspan="8" class="empty">Không tìm thấy biến động kho nào phù hợp.</td></tr>
        <?php endif; ?>
        </tbody>
    </table>
    <?= pagination_links($result, '/stock-movements', $filters) ?>
</div>
